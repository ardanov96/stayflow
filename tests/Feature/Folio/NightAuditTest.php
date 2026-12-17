<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Catalog\Infrastructure\Models\RoomUnit;
use App\Modules\Folio\Contracts\FolioService;
use App\Modules\Folio\Contracts\NightAuditService;
use App\Modules\Folio\Domain\Events\BusinessDateClosed;
use App\Modules\Folio\Domain\Exceptions\ClosedBusinessDateException;
use App\Modules\Folio\Infrastructure\Jobs\RunNightAuditJob;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Reservations\Contracts\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

/**
 * Feature tests for Night Audit and Business Date Close (task P2-13).
 *
 * Covers:
 *  - Posting nightly room charges for in-house guests (and skipping already-posted check-in charges).
 *  - Idempotency: running twice posts once and emits BusinessDateClosed once.
 *  - Business date lock: closed date rejects new folio entries while next business date accepts them.
 *  - Daily audit report reconciliation, audit log, and queued job execution/failure handling.
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-10 23:30:00', 'Asia/Makassar'));

    $this->org = Organization::factory()->create();
    $this->auditorUser = User::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create([
            'organization_id' => $this->org->id,
            'timezone' => 'Asia/Makassar',
            'currency' => 'IDR',
        ]),
    );

    $this->roomType = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'total_units' => 5,
            'base_occupancy' => 2,
        ]),
    );

    $this->room101 = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'number' => '101',
            'is_active' => true,
        ]),
    );

    $this->ratePlan = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RatePlan::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
        ]),
    );

    $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        function (): void {
            foreach (['2026-11-10', '2026-11-11'] as $date) {
                RatePrice::factory()->create([
                    'organization_id' => $this->org->id,
                    'property_id' => $this->property->id,
                    'rate_plan_id' => $this->ratePlan->id,
                    'room_type_id' => $this->roomType->id,
                    'date' => $date,
                    'base_price_minor' => 500_000,
                    'currency' => 'IDR',
                    'extra_adult_price_minor' => 0,
                    'extra_child_price_minor' => 0,
                ]);
            }
        },
    );

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => app(InventoryService::class)->materializeDays($this->property->id, '2026-11-10', '2026-11-14'),
    );

    $this->reservations = app(ReservationService::class);
    $this->folios = app(FolioService::class);
    $this->nightAudit = app(NightAuditService::class);
});

it('posts missing room charges for in-house guests, skips already posted charges, runs idempotently, and locks the closed business date', function (): void {
    /** @var list<BusinessDateClosed> $closedEvents */
    $closedEvents = [];
    Event::listen(BusinessDateClosed::class, function (BusinessDateClosed $event) use (&$closedEvents): void {
        $closedEvents[] = $event;
    });

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function () use (&$closedEvents): void {
            // Guest A: checked in through normal flow (room charge for 2026-11-10 already posted at check-in).
            $resA = $this->reservations->create(
                propertyId: $this->property->id,
                roomTypeId: $this->roomType->id,
                ratePlanId: $this->ratePlan->id,
                arrival: '2026-11-10',
                departure: '2026-11-12',
                adults: 2,
                children: 0,
                guestId: 10,
                idempotencyKey: 'na-res-a',
            );
            $this->reservations->assignRoomUnit($resA->id, $this->roomType->id, $this->room101->id);
            $this->reservations->checkIn($resA->id, $this->auditorUser->id);

            // Guest B: in-house (`checked_in`) without room charge posted yet (e.g. imported/extended in-house stay).
            $resB = $this->reservations->create(
                propertyId: $this->property->id,
                roomTypeId: $this->roomType->id,
                ratePlanId: $this->ratePlan->id,
                arrival: '2026-11-10',
                departure: '2026-11-12',
                adults: 2,
                children: 0,
                guestId: 11,
                idempotencyKey: 'na-res-b',
            );
            DB::table('reservations')->where('id', $resB->id)->update(['status' => 'checked_in']);

            // Guest C: confirmed (NOT checked in) — must NOT be charged by night audit.
            $resC = $this->reservations->create(
                propertyId: $this->property->id,
                roomTypeId: $this->roomType->id,
                ratePlanId: $this->ratePlan->id,
                arrival: '2026-11-10',
                departure: '2026-11-12',
                adults: 2,
                children: 0,
                guestId: 12,
                idempotencyKey: 'na-res-c',
            );

            // Record a partial cash payment on Guest A on 2026-11-10 before close.
            $this->folios->payment($resA->id, 200_000, 'cash', 'na-pay-a', '2026-11-10', null, $this->auditorUser->id);

            // 1. Run night audit for 2026-11-10.
            $first = $this->nightAudit->run($this->property->id, '2026-11-10', $this->auditorUser->id);

            expect($first->alreadyClosed)->toBeFalse()
                ->and($first->businessDate)->toBe('2026-11-10')
                ->and($first->nextBusinessDate)->toBe('2026-11-11')
                ->and($first->inHouseCount)->toBe(2)
                ->and($first->roomChargesPostedCount)->toBe(1) // Guest B posted
                ->and($first->roomChargesSkippedCount)->toBe(1) // Guest A already had 2026-11-10 room charge
                ->and($first->roomChargesPostedMinor)->toBe(500_000)
                ->and($first->totalRoomChargesMinor)->toBe(1_000_000) // Guest A (500k) + Guest B (500k) on 2026-11-10
                ->and($first->totalPaymentsMinor)->toBe(200_000)
                ->and($first->netFolioMovementMinor)->toBe(800_000)
                ->and($this->folios->balance($resB->id))->toBe(500_000)
                ->and(DB::table('folios')->where('reservation_id', $resC->id)->exists())->toBeFalse()
                ->and($closedEvents)->toHaveCount(1)
                ->and($closedEvents[0]->businessDate)->toBe('2026-11-10')
                ->and($closedEvents[0]->nextBusinessDate)->toBe('2026-11-11');

            $entriesAfterFirst = DB::table('folio_entries')->count();

            // 2. Re-running night audit for the same business date posts NOTHING again (idempotent).
            $second = $this->nightAudit->run($this->property->id, '2026-11-10', $this->auditorUser->id);

            expect($second->alreadyClosed)->toBeTrue()
                ->and($second->id)->toBe($first->id)
                ->and($second->roomChargesPostedMinor)->toBe(500_000)
                ->and($this->folios->balance($resB->id))->toBe(500_000)
                ->and(DB::table('folio_entries')->count())->toBe($entriesAfterFirst)
                ->and($closedEvents)->toHaveCount(1);

            // 3. Closed business date (2026-11-10) rejects every new entry type.
            expect(fn () => $this->folios->charge($resB->id, 100_000, '2026-11-10', 'minibar'))
                ->toThrow(ClosedBusinessDateException::class)
                ->and(fn () => $this->folios->postTax($resB->id, 10_000, '2026-11-10', 'pb1'))
                ->toThrow(ClosedBusinessDateException::class)
                ->and(fn () => $this->folios->payment($resB->id, 100_000, 'cash', 'pay-closed', '2026-11-10'))
                ->toThrow(ClosedBusinessDateException::class)
                ->and(fn () => $this->folios->adjust($resB->id, 10_000, '2026-11-10'))
                ->toThrow(ClosedBusinessDateException::class);

            // 4. Next open business date (2026-11-11) accepts new entries cleanly.
            $status = $this->nightAudit->businessDateStatus($this->property->id);
            expect($status->lastClosedBusinessDate)->toBe('2026-11-10')
                ->and($status->currentBusinessDate)->toBe('2026-11-11')
                ->and($status->isCurrentDateClosed)->toBeFalse();

            $this->folios->charge($resB->id, 100_000, '2026-11-11', 'minibar');
            expect($this->folios->balance($resB->id))->toBe(600_000);

            // 5. Audit log recorded the night audit completion.
            $auditExists = DB::table('audit_logs')
                ->where('organization_id', $this->org->id)
                ->where('event', 'folio.night_audit.completed')
                ->exists();
            expect($auditExists)->toBeTrue();
        },
    );
});

it('executes RunNightAuditJob idempotently with tenant propagation and logs failures cleanly', function (): void {
    // Run the job synchronously via dispatchSync (runs middleware including PropagatesTenantContext).
    RunNightAuditJob::dispatchSync($this->org->id, $this->property->id, '2026-11-10', $this->auditorUser->id);
    RunNightAuditJob::dispatchSync($this->org->id, $this->property->id, '2026-11-10', $this->auditorUser->id);

    expect(DB::table('night_audit_runs')->where('property_id', $this->property->id)->count())->toBe(1)
        ->and(DB::table('business_date_closures')->where('property_id', $this->property->id)->count())->toBe(1);

    // Verify failure handler logs structured error without throwing.
    Log::spy();
    $job = new RunNightAuditJob($this->org->id, $this->property->id, '2026-11-11');
    $job->failed(new RuntimeException('Simulated outage'));

    Log::shouldHaveReceived('error')->once();
});
