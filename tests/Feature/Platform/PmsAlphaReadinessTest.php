<?php

declare(strict_types=1);

use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Folio\Contracts\NightAuditService;
use App\Modules\Housekeeping\Contracts\HousekeepingService;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Reporting\Contracts\ReportingService;
use App\Modules\Reservations\Contracts\TapeChartService;
use App\Support\Date\PropertyClock;
use Database\Seeders\StayflowAlphaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FrozenClock;

/**
 * Gate M2 — PMS alpha readiness verification on the realistic pilot dataset (task P2-17).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    FrozenClock::freeze();
    Storage::fake('local');
});

it('seeds a realistic multi-property PMS pilot dataset idempotently with all invariants reconciled', function (): void {
    // 1. Seed once and re-run to verify 100% idempotency
    $this->seed(StayflowAlphaSeeder::class);

    $snapshotCounts = [
        'organizations' => DB::table('organizations')->count(),
        'properties' => DB::table('properties')->count(),
        'users' => DB::table('users')->count(),
        'room_units' => DB::table('room_units')->count(),
        'reservations' => DB::table('reservations')->count(),
        'folios' => DB::table('folios')->count(),
        'folio_entries' => DB::table('folio_entries')->count(),
        'payments' => DB::table('payments')->count(),
        'invoices' => DB::table('invoices')->count(),
        'night_audit_runs' => DB::table('night_audit_runs')->count(),
        'housekeeping_tasks' => DB::table('housekeeping_tasks')->count(),
        'room_out_of_order_ranges' => DB::table('room_out_of_order_ranges')->count(),
    ];

    $this->seed(StayflowAlphaSeeder::class);

    foreach ($snapshotCounts as $table => $expectedCount) {
        expect(DB::table($table)->count())->toBe($expectedCount, "Table [{$table}] duplicated on re-seed.");
    }

    expect($snapshotCounts['organizations'])->toBe(1)
        ->and($snapshotCounts['properties'])->toBe(2)
        ->and($snapshotCounts['users'])->toBe(6)
        ->and($snapshotCounts['room_units'])->toBe(18)
        ->and($snapshotCounts['reservations'])->toBe(8)
        ->and($snapshotCounts['invoices'])->toBe(2)
        ->and($snapshotCounts['night_audit_runs'])->toBe(1)
        ->and($snapshotCounts['housekeeping_tasks'])->toBe(2)
        ->and($snapshotCounts['room_out_of_order_ranges'])->toBe(1);

    // 2. Invariant 1: inventory_days held + sold + blocked <= total and all >= 0
    $inventoryViolations = DB::table('inventory_days')
        ->whereRaw('(held_units + sold_units + blocked_units) > total_units')
        ->orWhere('held_units', '<', 0)
        ->orWhere('sold_units', '<', 0)
        ->orWhere('blocked_units', '<', 0)
        ->count();

    expect($inventoryViolations)->toBe(0);

    // 3. Invariant 3: every folio's balance_minor equals the exact sum of its folio_entries
    $folios = DB::table('folios')->get();
    expect($folios->count())->toBeGreaterThanOrEqual(4);

    foreach ($folios as $folio) {
        $entrySum = (int) DB::table('folio_entries')
            ->where('folio_id', $folio->id)
            ->sum('amount_minor');

        expect((int) $folio->balance_minor)->toBe(
            $entrySum,
            "Folio #{$folio->id} balance drift: stored={$folio->balance_minor}, entries={$entrySum}",
        );
    }

    // 4. Invariant 5: gapless invoice sequence per property (1, 2)
    $org = Organization::query()->where('slug', StayflowAlphaSeeder::ORG_SLUG)->firstOrFail();
    $context = app(OrganizationContext::class);

    $hotel = $context->swap(
        TenantContext::forOrganization($org->id),
        fn () => Property::query()->where('slug', StayflowAlphaSeeder::HOTEL_SLUG)->firstOrFail(),
    );

    $invoiceSequences = DB::table('invoices')
        ->where('property_id', $hotel->id)
        ->orderBy('sequence_number')
        ->pluck('sequence_number')
        ->all();

    expect($invoiceSequences)->toBe([1, 2]);

    // 5. Cross-module Gate M2 smoke: Night Audit, Tape Chart, Housekeeping, Reporting
    $today = app(PropertyClock::class)->businessDate($hotel->timezone)->toString();
    $yesterday = app(PropertyClock::class)->businessDate($hotel->timezone)->minusDays(1)->toString();

    $context->swap(
        TenantContext::forOrganizationAndProperty($org->id, $hotel->id),
        function () use ($org, $hotel, $today, $yesterday): void {
            // Night Audit closed yesterday; current business date is today
            $dateStatus = app(NightAuditService::class)->businessDateStatus($hotel->id);
            expect($dateStatus->lastClosedBusinessDate)->toBe($yesterday)
                ->and($dateStatus->currentBusinessDate)->toBe($today);

            // Tape Chart renders 12 rooms, assigned stays, and 1 unassigned stay
            $chart = app(TapeChartService::class)->load($hotel->id, $today);
            expect($chart->rooms)->toHaveCount(12)
                ->and($chart->bookings)->not->toBeEmpty()
                ->and($chart->unassigned)->toHaveCount(1);

            // Housekeeping board shows OOO room 106, dirty room 101, and 2 tasks
            $board = app(HousekeepingService::class)->board($hotel->id);
            expect($board->rooms)->toHaveCount(12)
                ->and($board->summary['out_of_order'])->toBe(1)
                ->and($board->summary['dirty'])->toBeGreaterThanOrEqual(1);

            // Reporting KPIs, revenue breakdown, in-house, and cancellations reconcile
            $reporting = app(ReportingService::class);
            $kpi = $reporting->kpi($org->id, $hotel->id, $today, $today);
            $rev = $reporting->revenueBreakdown($org->id, $hotel->id, $today, $today);
            $inHouse = $reporting->inHouse($org->id, $hotel->id, $today);
            $cancellations = $reporting->cancellations(
                $org->id,
                $hotel->id,
                $today,
                app(PropertyClock::class)->businessDate($hotel->timezone)->plusDays(7)->toString(),
            );

            expect($kpi->totals->availableRoomNights)->toBe(11) // 12 units - 1 OOO
                ->and($kpi->totals->outOfOrderNights)->toBe(1)
                ->and($kpi->totals->roomRevenueMinor)->toBeGreaterThan(0)
                ->and($rev->totalRoomRevenueMinor)->toBe($kpi->totals->roomRevenueMinor)
                ->and(collect($rev->bySource)->sum('totalRevenueMinor'))->toBe($rev->totalRevenueMinor)
                ->and(collect($rev->byRatePlan)->sum('totalRevenueMinor'))->toBe($rev->totalRevenueMinor)
                ->and($inHouse->count)->toBe(2)
                ->and($cancellations->count)->toBe(1);
        },
    );
});
