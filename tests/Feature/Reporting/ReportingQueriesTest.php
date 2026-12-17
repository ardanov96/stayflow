<?php

declare(strict_types=1);

use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Catalog\Infrastructure\Models\RoomUnit;
use App\Modules\Guests\Infrastructure\Models\Guest;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Reporting\Contracts\ReportingService;
use App\Modules\Reporting\Domain\Exceptions\ReportingPropertyNotFoundException;
use App\Modules\Reporting\Domain\ReportDateRange;
use App\Modules\Reporting\Infrastructure\Queries\OperationalListsQuery;
use App\Modules\Reporting\Infrastructure\Queries\PropertyKpiQuery;
use App\Modules\Reporting\Infrastructure\Queries\RevenueBreakdownQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * Hand-calculated fixture verification and EXPLAIN QUERY PLAN index proofs (task P2-14).
 */
uses(RefreshDatabase::class);

/**
 * Helper: runs SQLite EXPLAIN QUERY PLAN on an exact query builder and asserts
 * zero full table SCANs and presence of one of the documented indexes.
 *
 * @param  string|list<string>  $expectedIndexes
 */
function assertIndexBackedPlan(Builder $query, string|array $expectedIndexes): void
{
    $sql = $query->toSql();
    $bindings = $query->getBindings();

    /** @var list<object> $planRows */
    $planRows = DB::select('EXPLAIN QUERY PLAN '.$sql, $bindings);
    $details = array_map(
        static fn (object $row): string => (string) ($row->detail ?? ''),
        $planRows,
    );
    $joined = implode("\n", $details);

    $candidates = is_array($expectedIndexes) ? $expectedIndexes : [$expectedIndexes];
    $matched = false;

    foreach ($candidates as $indexName) {
        if (str_contains($joined, $indexName)) {
            $matched = true;
            break;
        }
    }

    expect($matched)->toBeTrue(
        'Expected one of ['.implode(', ', $candidates)."] in query plan:\n{$joined}",
    );

    foreach ($details as $line) {
        // Temporary B-tree for GROUP BY / ORDER BY is fine; raw table SCAN is forbidden.
        expect(preg_match('/^SCAN\s+(?:TABLE\s+)?[a-z_]+/i', $line))
            ->toBe(0, "Unexpected full table SCAN in query plan:\n{$joined}");
    }
}

beforeEach(function (): void {
    $this->org = Organization::factory()->create();
    $this->otherOrg = Organization::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Villa Kuta Sanctuary',
            'currency' => 'IDR',
            'timezone' => 'Asia/Makassar',
        ]),
    );

    $this->otherProperty = $this->context->swap(
        TenantContext::forOrganization($this->otherOrg->id),
        fn () => Property::factory()->create([
            'organization_id' => $this->otherOrg->id,
            'name' => 'Other Tenant Resort',
            'currency' => 'IDR',
            'timezone' => 'Asia/Makassar',
        ]),
    );

    // Room types: DLX (3 units) + VILLA (2 units) = 5 units/night
    $this->dlx = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'code' => 'DLX',
            'name' => 'Deluxe King',
            'total_units' => 3,
            'status' => 'active',
        ]),
    );

    $this->villa = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'code' => 'VILLA',
            'name' => 'Pool Villa',
            'total_units' => 2,
            'status' => 'active',
        ]),
    );

    $this->unit101 = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->dlx->id,
            'number' => '101',
        ]),
    );

    $this->unit201 = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->villa->id,
            'number' => '201',
        ]),
    );

    $this->barPlan = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RatePlan::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'code' => 'BAR',
            'name' => 'Best Available Rate',
        ]),
    );

    $this->promoPlan = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RatePlan::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'code' => 'PROMO',
            'name' => 'Early Bird Promo',
        ]),
    );

    // Guests
    $this->guestA = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Guest::query()->create([
            'organization_id' => $this->org->id,
            'first_name' => 'Putu',
            'last_name' => 'Wijaya',
        ]),
    );
    $this->guestB = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Guest::query()->create([
            'organization_id' => $this->org->id,
            'first_name' => 'Maya',
            'last_name' => 'Santoso',
        ]),
    );
    $this->guestC = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Guest::query()->create([
            'organization_id' => $this->org->id,
            'first_name' => 'Budi',
            'last_name' => 'Pratama',
        ]),
    );

    $now = '2026-11-10 10:00:00';

    // Inventory days for 2026-11-10 (1 DLX blocked OOO) and 2026-11-11 (0 blocked)
    DB::table('inventory_days')->insert([
        // 2026-11-10: DLX 3 total, 2 sold, 1 blocked -> available = 2; VILLA 2 total, 1 sold, 0 blocked -> available = 2
        // Day 1 totals: available = 4, sold = 3, OOO = 1
        [
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->dlx->id,
            'date' => '2026-11-10',
            'total_units' => 3,
            'held_units' => 0,
            'sold_units' => 2,
            'blocked_units' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ],
        [
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->villa->id,
            'date' => '2026-11-10',
            'total_units' => 2,
            'held_units' => 0,
            'sold_units' => 1,
            'blocked_units' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ],
        // 2026-11-11: DLX 3 total, 1 sold, 0 blocked; VILLA 2 total, 1 sold, 0 blocked
        // Day 2 totals: available = 5, sold = 2, OOO = 0
        [
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->dlx->id,
            'date' => '2026-11-11',
            'total_units' => 3,
            'held_units' => 0,
            'sold_units' => 1,
            'blocked_units' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ],
        [
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->villa->id,
            'date' => '2026-11-11',
            'total_units' => 2,
            'held_units' => 0,
            'sold_units' => 1,
            'blocked_units' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ],
    ]);

    // Reservations
    // Res A: direct / BAR, checked_in, 2026-11-10 -> 2026-11-12 (2 nights)
    $resAId = DB::table('reservations')->insertGetId([
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'code' => 'SF-1001',
        'status' => 'checked_in',
        'source' => 'direct',
        'guest_id' => $this->guestA->id,
        'arrival' => '2026-11-10',
        'departure' => '2026-11-12',
        'adults' => 2,
        'children' => 0,
        'total_minor' => 2_000_000,
        'currency' => 'IDR',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // Res B: ota:booking / PROMO, checked_in, 2026-11-10 -> 2026-11-12 (2 nights)
    $resBId = DB::table('reservations')->insertGetId([
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'code' => 'SF-1002',
        'status' => 'checked_in',
        'source' => 'ota:booking',
        'guest_id' => $this->guestB->id,
        'arrival' => '2026-11-10',
        'departure' => '2026-11-12',
        'adults' => 2,
        'children' => 1,
        'total_minor' => 3_000_000,
        'currency' => 'IDR',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // Res C: pms / BAR, checked_out, 2026-11-10 -> 2026-11-11 (1 night)
    $resCId = DB::table('reservations')->insertGetId([
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'code' => 'SF-1003',
        'status' => 'checked_out',
        'source' => 'pms',
        'guest_id' => $this->guestC->id,
        'arrival' => '2026-11-10',
        'departure' => '2026-11-11',
        'adults' => 1,
        'children' => 0,
        'total_minor' => 1_200_000,
        'currency' => 'IDR',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // Res D: cancelled arrival on 2026-11-10 (excluded from arrivals, included in cancellations)
    $resDId = DB::table('reservations')->insertGetId([
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'code' => 'SF-1004',
        'status' => 'cancelled',
        'source' => 'direct',
        'guest_id' => $this->guestA->id,
        'arrival' => '2026-11-10',
        'departure' => '2026-11-12',
        'adults' => 2,
        'children' => 0,
        'total_minor' => 2_200_000,
        'currency' => 'IDR',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // Res E: no_show arrival on 2026-11-11 (included in cancellations)
    $resEId = DB::table('reservations')->insertGetId([
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'code' => 'SF-1005',
        'status' => 'no_show',
        'source' => 'ota:agoda',
        'guest_id' => $this->guestB->id,
        'arrival' => '2026-11-11',
        'departure' => '2026-11-12',
        'adults' => 1,
        'children' => 0,
        'total_minor' => 1_000_000,
        'currency' => 'IDR',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // Reservation rooms
    DB::table('reservation_rooms')->insert([
        [
            'organization_id' => $this->org->id,
            'reservation_id' => $resAId,
            'property_id' => $this->property->id,
            'room_type_id' => $this->dlx->id,
            'rate_plan_id' => $this->barPlan->id,
            'room_unit_id' => $this->unit101->id,
            'nights' => json_encode([]),
            'total_minor' => 2_000_000,
            'currency' => 'IDR',
            'created_at' => $now,
            'updated_at' => $now,
        ],
        [
            'organization_id' => $this->org->id,
            'reservation_id' => $resBId,
            'property_id' => $this->property->id,
            'room_type_id' => $this->villa->id,
            'rate_plan_id' => $this->promoPlan->id,
            'room_unit_id' => $this->unit201->id,
            'nights' => json_encode([]),
            'total_minor' => 3_000_000,
            'currency' => 'IDR',
            'created_at' => $now,
            'updated_at' => $now,
        ],
        [
            'organization_id' => $this->org->id,
            'reservation_id' => $resCId,
            'property_id' => $this->property->id,
            'room_type_id' => $this->dlx->id,
            'rate_plan_id' => $this->barPlan->id,
            'room_unit_id' => null,
            'nights' => json_encode([]),
            'total_minor' => 1_200_000,
            'currency' => 'IDR',
            'created_at' => $now,
            'updated_at' => $now,
        ],
    ]);

    // Cancellation & No-Show events
    DB::table('reservation_events')->insert([
        [
            'organization_id' => $this->org->id,
            'reservation_id' => $resDId,
            'type' => 'cancelled',
            'payload' => json_encode(['fee_minor' => 500_000, 'reason' => 'Flight changed']),
            'at' => '2026-11-09 08:00:00',
            'created_at' => $now,
            'updated_at' => $now,
        ],
        [
            'organization_id' => $this->org->id,
            'reservation_id' => $resEId,
            'type' => 'no_show',
            'payload' => json_encode(['fee_minor' => 1_000_000, 'reason' => 'Did not arrive']),
            'at' => '2026-11-11 23:00:00',
            'created_at' => $now,
            'updated_at' => $now,
        ],
    ]);

    // Folios & Folio Entries
    $folioAId = DB::table('folios')->insertGetId([
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'reservation_id' => $resAId,
        'status' => 'open',
        'currency' => 'IDR',
        'balance_minor' => 1_210_000,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $folioBId = DB::table('folios')->insertGetId([
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'reservation_id' => $resBId,
        'status' => 'open',
        'currency' => 'IDR',
        'balance_minor' => 3_630_000,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $folioCId = DB::table('folios')->insertGetId([
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'reservation_id' => $resCId,
        'status' => 'closed',
        'currency' => 'IDR',
        'balance_minor' => 0,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    // Res C room charge on 2026-11-10 (1,200,000) + partial reversal (-200,000) -> net 1,000,000
    $resCRoomEntryId = DB::table('folio_entries')->insertGetId([
        'organization_id' => $this->org->id,
        'folio_id' => $folioCId,
        'type' => 'charge',
        'amount_minor' => 1_200_000,
        'currency' => 'IDR',
        'business_date' => '2026-11-10',
        'posted_at' => $now,
        'source' => 'night_audit_room',
        'created_at' => $now,
    ]);

    DB::table('folio_entries')->insert([
        // Reversal of Res C room charge (-200,000)
        [
            'organization_id' => $this->org->id,
            'folio_id' => $folioCId,
            'type' => 'reversal',
            'amount_minor' => -200_000,
            'currency' => 'IDR',
            'business_date' => '2026-11-10',
            'posted_at' => $now,
            'reversal_of_id' => $resCRoomEntryId,
            'source' => 'folio',
            'created_at' => $now,
        ],
        // Res A Day 1: room 1,000,000 + tax 210,000 + addon 150,000 + payment -1,360,000
        [
            'organization_id' => $this->org->id,
            'folio_id' => $folioAId,
            'type' => 'charge',
            'amount_minor' => 1_000_000,
            'currency' => 'IDR',
            'business_date' => '2026-11-10',
            'posted_at' => $now,
            'reversal_of_id' => null,
            'source' => 'room',
            'created_at' => $now,
        ],
        [
            'organization_id' => $this->org->id,
            'folio_id' => $folioAId,
            'type' => 'tax',
            'amount_minor' => 210_000,
            'currency' => 'IDR',
            'business_date' => '2026-11-10',
            'posted_at' => $now,
            'reversal_of_id' => null,
            'source' => 'tax',
            'created_at' => $now,
        ],
        [
            'organization_id' => $this->org->id,
            'folio_id' => $folioAId,
            'type' => 'charge',
            'amount_minor' => 150_000,
            'currency' => 'IDR',
            'business_date' => '2026-11-10',
            'posted_at' => $now,
            'reversal_of_id' => null,
            'source' => 'addon',
            'created_at' => $now,
        ],
        [
            'organization_id' => $this->org->id,
            'folio_id' => $folioAId,
            'type' => 'payment',
            'amount_minor' => -1_360_000,
            'currency' => 'IDR',
            'business_date' => '2026-11-10',
            'posted_at' => $now,
            'reversal_of_id' => null,
            'source' => 'cash',
            'created_at' => $now,
        ],
        // Res B Day 1: room 1,500,000 + tax 315,000
        [
            'organization_id' => $this->org->id,
            'folio_id' => $folioBId,
            'type' => 'charge',
            'amount_minor' => 1_500_000,
            'currency' => 'IDR',
            'business_date' => '2026-11-10',
            'posted_at' => $now,
            'reversal_of_id' => null,
            'source' => 'room',
            'created_at' => $now,
        ],
        [
            'organization_id' => $this->org->id,
            'folio_id' => $folioBId,
            'type' => 'tax',
            'amount_minor' => 315_000,
            'currency' => 'IDR',
            'business_date' => '2026-11-10',
            'posted_at' => $now,
            'reversal_of_id' => null,
            'source' => 'tax',
            'created_at' => $now,
        ],
        // Res A Day 2: night_audit_room 1,000,000 + tax 210,000
        [
            'organization_id' => $this->org->id,
            'folio_id' => $folioAId,
            'type' => 'charge',
            'amount_minor' => 1_000_000,
            'currency' => 'IDR',
            'business_date' => '2026-11-11',
            'posted_at' => $now,
            'reversal_of_id' => null,
            'source' => 'night_audit_room',
            'created_at' => $now,
        ],
        [
            'organization_id' => $this->org->id,
            'folio_id' => $folioAId,
            'type' => 'tax',
            'amount_minor' => 210_000,
            'currency' => 'IDR',
            'business_date' => '2026-11-11',
            'posted_at' => $now,
            'reversal_of_id' => null,
            'source' => 'tax',
            'created_at' => $now,
        ],
        // Res B Day 2: night_audit_room 1,500,000 + tax 315,000
        [
            'organization_id' => $this->org->id,
            'folio_id' => $folioBId,
            'type' => 'charge',
            'amount_minor' => 1_500_000,
            'currency' => 'IDR',
            'business_date' => '2026-11-11',
            'posted_at' => $now,
            'reversal_of_id' => null,
            'source' => 'night_audit_room',
            'created_at' => $now,
        ],
        [
            'organization_id' => $this->org->id,
            'folio_id' => $folioBId,
            'type' => 'tax',
            'amount_minor' => 315_000,
            'currency' => 'IDR',
            'business_date' => '2026-11-11',
            'posted_at' => $now,
            'reversal_of_id' => null,
            'source' => 'tax',
            'created_at' => $now,
        ],
    ]);

    // Noise data in a second organization on the exact same dates to prove strict tenant isolation
    $otherResId = DB::table('reservations')->insertGetId([
        'organization_id' => $this->otherOrg->id,
        'property_id' => $this->otherProperty->id,
        'code' => 'OTH-999',
        'status' => 'checked_in',
        'source' => 'direct',
        'guest_id' => 999_999,
        'arrival' => '2026-11-10',
        'departure' => '2026-11-12',
        'adults' => 2,
        'children' => 0,
        'total_minor' => 99_000_000,
        'currency' => 'IDR',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $otherFolioId = DB::table('folios')->insertGetId([
        'organization_id' => $this->otherOrg->id,
        'property_id' => $this->otherProperty->id,
        'reservation_id' => $otherResId,
        'status' => 'open',
        'currency' => 'IDR',
        'balance_minor' => 99_000_000,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    DB::table('folio_entries')->insert([
        'organization_id' => $this->otherOrg->id,
        'folio_id' => $otherFolioId,
        'type' => 'charge',
        'amount_minor' => 99_000_000,
        'currency' => 'IDR',
        'business_date' => '2026-11-10',
        'posted_at' => $now,
        'source' => 'room',
        'created_at' => $now,
    ]);
});

it('matches hand-calculated Occupancy, ADR, and RevPAR fixtures per day and weighted period total', function (): void {
    /** @var ReportingService $reporting */
    $reporting = app(ReportingService::class);

    $report = $reporting->kpi($this->org->id, $this->property->id, '2026-11-10', '2026-11-11');

    expect($report->currency)->toBe('IDR')
        ->and($report->daily)->toHaveCount(2);

    // Day 1 (2026-11-10): available=4, sold=3, OOO=1, net room rev=3,500,000
    $day1 = $report->daily[0];
    expect($day1->date)->toBe('2026-11-10')
        ->and($day1->metrics->availableRoomNights)->toBe(4)
        ->and($day1->metrics->soldRoomNights)->toBe(3)
        ->and($day1->metrics->outOfOrderNights)->toBe(1)
        ->and($day1->metrics->roomRevenueMinor)->toBe(3_500_000)
        ->and($day1->metrics->occupancyBps)->toBe(7500)
        ->and($day1->metrics->occupancyPercent())->toBe('75.00')
        ->and($day1->metrics->adrMinor)->toBe(1_166_667)
        ->and($day1->metrics->revparMinor)->toBe(875_000);

    // Day 2 (2026-11-11): available=5, sold=2, OOO=0, net room rev=2,500,000
    $day2 = $report->daily[1];
    expect($day2->date)->toBe('2026-11-11')
        ->and($day2->metrics->availableRoomNights)->toBe(5)
        ->and($day2->metrics->soldRoomNights)->toBe(2)
        ->and($day2->metrics->outOfOrderNights)->toBe(0)
        ->and($day2->metrics->roomRevenueMinor)->toBe(2_500_000)
        ->and($day2->metrics->occupancyBps)->toBe(4000)
        ->and($day2->metrics->occupancyPercent())->toBe('40.00')
        ->and($day2->metrics->adrMinor)->toBe(1_250_000)
        ->and($day2->metrics->revparMinor)->toBe(500_000);

    // Period totals (weighted): available=9, sold=5, OOO=1, room rev=6,000,000
    expect($report->totals->availableRoomNights)->toBe(9)
        ->and($report->totals->soldRoomNights)->toBe(5)
        ->and($report->totals->outOfOrderNights)->toBe(1)
        ->and($report->totals->roomRevenueMinor)->toBe(6_000_000)
        ->and($report->totals->occupancyBps)->toBe(5556)
        ->and($report->totals->occupancyPercent())->toBe('55.56')
        ->and($report->totals->adrMinor)->toBe(1_200_000)
        ->and($report->totals->revparMinor)->toBe(666_667);

    // CSV export includes daily rows + TOTAL row
    $csv = $report->toCsv();
    expect($csv)->toContain('2026-11-10,IDR,4,3,1,7500,75.00,3500000,1166667,875000')
        ->and($csv)->toContain('TOTAL,IDR,9,5,1,5556,55.56,6000000,1200000,666667');
});

it('matches hand-calculated revenue breakdown by source and by rate plan with exact sum reconciliation', function (): void {
    /** @var ReportingService $reporting */
    $reporting = app(ReportingService::class);

    $report = $reporting->revenueBreakdown($this->org->id, $this->property->id, '2026-11-10', '2026-11-11');

    expect($report->totalRoomRevenueMinor)->toBe(6_000_000)
        ->and($report->totalTaxMinor)->toBe(1_050_000)
        ->and($report->totalOtherRevenueMinor)->toBe(150_000)
        ->and($report->totalRevenueMinor)->toBe(7_200_000);

    $bySource = collect($report->bySource)->keyBy('key');
    expect($bySource->get('ota:booking')->roomRevenueMinor)->toBe(3_000_000)
        ->and($bySource->get('ota:booking')->taxMinor)->toBe(630_000)
        ->and($bySource->get('ota:booking')->otherRevenueMinor)->toBe(0)
        ->and($bySource->get('ota:booking')->reservationCount)->toBe(1)
        ->and($bySource->get('direct')->roomRevenueMinor)->toBe(2_000_000)
        ->and($bySource->get('direct')->taxMinor)->toBe(420_000)
        ->and($bySource->get('direct')->otherRevenueMinor)->toBe(150_000)
        ->and($bySource->get('direct')->reservationCount)->toBe(1)
        ->and($bySource->get('pms')->roomRevenueMinor)->toBe(1_000_000)
        ->and($bySource->get('pms')->taxMinor)->toBe(0)
        ->and($bySource->get('pms')->reservationCount)->toBe(1);

    $byRatePlan = collect($report->byRatePlan)->keyBy('key');
    expect($byRatePlan->get('BAR')->roomRevenueMinor)->toBe(3_000_000)
        ->and($byRatePlan->get('BAR')->taxMinor)->toBe(420_000)
        ->and($byRatePlan->get('BAR')->otherRevenueMinor)->toBe(150_000)
        ->and($byRatePlan->get('BAR')->reservationCount)->toBe(2)
        ->and($byRatePlan->get('PROMO')->roomRevenueMinor)->toBe(3_000_000)
        ->and($byRatePlan->get('PROMO')->taxMinor)->toBe(630_000)
        ->and($byRatePlan->get('PROMO')->otherRevenueMinor)->toBe(0)
        ->and($byRatePlan->get('PROMO')->reservationCount)->toBe(1);

    // Reconciliation invariant: sum(bySource) === totals === sum(byRatePlan)
    expect(collect($report->bySource)->sum('roomRevenueMinor'))->toBe($report->totalRoomRevenueMinor)
        ->and(collect($report->byRatePlan)->sum('roomRevenueMinor'))->toBe($report->totalRoomRevenueMinor)
        ->and(collect($report->bySource)->sum('totalRevenueMinor'))->toBe($report->totalRevenueMinor)
        ->and(collect($report->byRatePlan)->sum('totalRevenueMinor'))->toBe($report->totalRevenueMinor);
});

it('returns accurate arrivals, departures, in-house, and cancellations lists', function (): void {
    /** @var ReportingService $reporting */
    $reporting = app(ReportingService::class);

    // Arrivals on 2026-11-10: SF-1001, SF-1002, SF-1003 (SF-1004 cancelled excluded)
    $arrivals = $reporting->arrivals($this->org->id, $this->property->id, '2026-11-10', '2026-11-10');
    expect($arrivals->count)->toBe(3)
        ->and($arrivals->totalRooms)->toBe(3)
        ->and(array_map(static fn ($r): string => $r->code, $arrivals->rows))
        ->toBe(['SF-1001', 'SF-1002', 'SF-1003'])
        ->and($arrivals->rows[0]->guestName)->toBe('Putu Wijaya')
        ->and($arrivals->rows[0]->roomTypes)->toBe(['DLX'])
        ->and($arrivals->rows[0]->roomUnits)->toBe(['101'])
        ->and($arrivals->rows[0]->folioBalanceMinor)->toBe(1_210_000);

    // Departures on 2026-11-11: SF-1003 only
    $departures = $reporting->departures($this->org->id, $this->property->id, '2026-11-11', '2026-11-11');
    expect($departures->count)->toBe(1)
        ->and($departures->rows[0]->code)->toBe('SF-1003')
        ->and($departures->rows[0]->nights)->toBe(1);

    // In-house on 2026-11-10: checked_in reservations covering 2026-11-10 -> SF-1001 & SF-1002 (not checked_out SF-1003)
    $inHouse = $reporting->inHouse($this->org->id, $this->property->id, '2026-11-10');
    expect($inHouse->count)->toBe(2)
        ->and(array_map(static fn ($r): string => $r->code, $inHouse->rows))
        ->toBe(['SF-1001', 'SF-1002']);

    // Cancellations in 2026-11-10..2026-11-11: SF-1004 (cancelled, fee 500k) + SF-1005 (no_show, fee 1,000k)
    $cancellations = $reporting->cancellations($this->org->id, $this->property->id, '2026-11-10', '2026-11-11');
    expect($cancellations->count)->toBe(2)
        ->and($cancellations->cancelledCount)->toBe(1)
        ->and($cancellations->noShowCount)->toBe(1)
        ->and($cancellations->totalLostRevenueMinor)->toBe(3_200_000)
        ->and($cancellations->totalFeesMinor)->toBe(1_500_000)
        ->and($cancellations->rows[0]->code)->toBe('SF-1004')
        ->and($cancellations->rows[0]->reason)->toBe('Flight changed')
        ->and($cancellations->rows[1]->code)->toBe('SF-1005')
        ->and($cancellations->rows[1]->feeMinor)->toBe(1_000_000);
});

it('rejects cross-tenant property lookups', function (): void {
    /** @var ReportingService $reporting */
    $reporting = app(ReportingService::class);

    expect(fn () => $reporting->kpi($this->otherOrg->id, $this->property->id, '2026-11-10', '2026-11-11'))
        ->toThrow(ReportingPropertyNotFoundException::class);
});

it('executes every reporting query via composite indexes with zero full table scans (EXPLAIN QUERY PLAN)', function (): void {
    $range = ReportDateRange::fromStrings('2026-11-10', '2026-11-11');

    /** @var PropertyKpiQuery $kpiQuery */
    $kpiQuery = app(PropertyKpiQuery::class);
    /** @var RevenueBreakdownQuery $revenueQuery */
    $revenueQuery = app(RevenueBreakdownQuery::class);
    /** @var OperationalListsQuery $opsQuery */
    $opsQuery = app(OperationalListsQuery::class);

    assertIndexBackedPlan(
        $kpiQuery->inventoryByDateQuery($this->org->id, $this->property->id, $range),
        'inventory_days_org_prop_date_idx',
    );
    assertIndexBackedPlan(
        $kpiQuery->activeRoomTypeUnitsQuery($this->org->id, $this->property->id),
        'room_types_organization_id_property_id_index',
    );
    assertIndexBackedPlan(
        $kpiQuery->roomRevenueByDateQuery($this->org->id, $this->property->id, $range),
        'folio_entries_org_bdate_type_idx',
    );
    assertIndexBackedPlan(
        $revenueQuery->revenueEntriesQuery($this->org->id, $this->property->id, $range),
        'folio_entries_org_bdate_type_idx',
    );
    assertIndexBackedPlan(
        $opsQuery->arrivalsQuery($this->org->id, $this->property->id, $range),
        ['reservations_org_prop_arrival_idx', 'reservations_org_arrival_index'],
    );
    assertIndexBackedPlan(
        $opsQuery->departuresQuery($this->org->id, $this->property->id, $range),
        'reservations_org_prop_departure_idx',
    );
    assertIndexBackedPlan(
        $opsQuery->inHouseQuery($this->org->id, $this->property->id, '2026-11-10'),
        'reservations_org_prop_status_dates_idx',
    );
    assertIndexBackedPlan(
        $opsQuery->cancellationsQuery($this->org->id, $this->property->id, $range),
        ['reservations_org_prop_status_dates_idx', 'reservations_org_prop_arrival_idx', 'reservations_org_arrival_index'],
    );
});
