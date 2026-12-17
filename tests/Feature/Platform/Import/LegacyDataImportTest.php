<?php

declare(strict_types=1);

use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Contracts\LegacyImportService;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FrozenClock;

/**
 * Feature tests for Legacy CSV data import (task P2-16, OQ-04).
 *
 * Proves:
 *  - Generic CSV import for room_types, rate_plans, guests, and future reservations.
 *  - Dry-run reports exact counts & errors while writing zero rows.
 *  - Idempotent re-import produces zero duplicates and zero double-booked inventory.
 *  - A bad reservation row never partially applies a reservation or leaks held/sold units.
 *  - 10,000-row CSV import completes cleanly within budget and re-imports idempotently.
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    FrozenClock::freeze();

    $this->org = Organization::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create(['organization_id' => $this->org->id]),
    );

    $this->imports = app(LegacyImportService::class);
    $this->inventory = app(InventoryService::class);
});

it('imports room types, rate plans, and guests with dry-run validation and idempotent re-import', function (): void {
    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function (): void {
            $roomCsv = implode("\n", [
                'code,name,base_occupancy,max_adults,max_children,total_units,status',
                'DLX-K,Deluxe King,2,3,1,4,active',
                'STD-T,Standard Twin,2,2,0,6,active',
                'BAD,Broken Room,3,2,0,-5,active',
            ]);

            // Dry-run writes zero rows and reports the invalid row.
            $dryRoom = $this->imports->importFromString('room_types', $this->property->id, $roomCsv, dryRun: true);
            expect($dryRoom->dryRun)->toBeTrue()
                ->and($dryRoom->totalRows)->toBe(3)
                ->and($dryRoom->createdCount)->toBe(2)
                ->and($dryRoom->errorCount)->toBeGreaterThanOrEqual(2)
                ->and(DB::table('room_types')->where('property_id', $this->property->id)->count())->toBe(0);

            // Live import writes the 2 valid rows and skips the invalid row.
            $liveRoom = $this->imports->importFromString('room_types', $this->property->id, $roomCsv, dryRun: false);
            expect($liveRoom->createdCount)->toBe(2)
                ->and(DB::table('room_types')->where('property_id', $this->property->id)->count())->toBe(2);

            // Idempotent re-import updates existing codes without creating duplicates.
            $reimportRoom = $this->imports->importFromString('room_types', $this->property->id, $roomCsv, dryRun: false);
            expect($reimportRoom->createdCount)->toBe(0)
                ->and($reimportRoom->updatedCount)->toBe(2)
                ->and(DB::table('room_types')->where('property_id', $this->property->id)->count())->toBe(2);

            // Rate plans import & idempotent re-import.
            $ratePlanCsv = implode("\n", [
                'code,name,meal_plan,is_active,sort_order',
                'BAR,Best Available Rate,breakfast,true,1',
                'NRF,Non Refundable,room_only,true,2',
            ]);

            $livePlan = $this->imports->importFromString('rate_plans', $this->property->id, $ratePlanCsv);
            $reimportPlan = $this->imports->importFromString('rate_plans', $this->property->id, $ratePlanCsv);

            expect($livePlan->createdCount)->toBe(2)
                ->and($reimportPlan->createdCount)->toBe(0)
                ->and($reimportPlan->updatedCount)->toBe(2)
                ->and(DB::table('rate_plans')->where('property_id', $this->property->id)->count())->toBe(2);

            // Guests import & idempotent re-import by normalized email/phone.
            $guestCsv = implode("\n", [
                'first_name,last_name,email,phone,country,language',
                'Wayan,Putu,Wayan@Example.Test,+62 812-3456-7890,id,id',
                'Made,Sari,made@example.test,+628111111111,ID,en',
            ]);

            $liveGuests = $this->imports->importFromString('guests', $this->property->id, $guestCsv);
            $reimportGuests = $this->imports->importFromString('guests', $this->property->id, $guestCsv);

            expect($liveGuests->createdCount)->toBe(2)
                ->and($reimportGuests->createdCount)->toBe(0)
                ->and($reimportGuests->updatedCount)->toBe(2)
                ->and(DB::table('guests')->where('organization_id', $this->org->id)->count())->toBe(2);
        },
    );
});

it('imports future reservations atomically and never partially applies a bad row', function (): void {
    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function (): void {
            // Seed 1 room type with ONLY 1 total unit + 1 rate plan + prices + inventory days.
            $this->imports->importFromString(
                'room_types',
                $this->property->id,
                "code,name,base_occupancy,max_adults,max_children,total_units,status\nVILLA-1,One-Bed Villa,2,2,0,1,active\n",
            );
            $this->imports->importFromString(
                'rate_plans',
                $this->property->id,
                "code,name,meal_plan,is_active,sort_order\nBAR,Best Available,breakfast,true,1\n",
            );

            $roomTypeId = (int) DB::table('room_types')->where('property_id', $this->property->id)->value('id');
            $ratePlanId = (int) DB::table('rate_plans')->where('property_id', $this->property->id)->value('id');

            foreach (['2026-11-20', '2026-11-21', '2026-11-22'] as $date) {
                RatePrice::factory()->create([
                    'organization_id' => $this->org->id,
                    'property_id' => $this->property->id,
                    'rate_plan_id' => $ratePlanId,
                    'room_type_id' => $roomTypeId,
                    'date' => $date,
                    'base_price_minor' => 1_200_000,
                    'currency' => 'IDR',
                    'extra_adult_price_minor' => 0,
                    'extra_child_price_minor' => 0,
                ]);
            }

            $this->inventory->materializeDays($this->property->id, '2026-11-20', '2026-11-24');

            // CSV has:
            //  Row 2: VALID booking (takes the 1 available unit on 20-21 Nov)
            //  Row 3: OVERBOOKED on same dates (must roll back completely — including guest creation!)
            //  Row 4: UNKNOWN room_type_code (must fail cleanly)
            //  Row 5: INVALID dates departure <= arrival (must fail validation)
            $resCsv = implode("\n", [
                'external_ref,room_type_code,rate_plan_code,arrival,departure,adults,children,guest_email,guest_first_name,guest_last_name,guest_phone',
                'LEG-001,VILLA-1,BAR,2026-11-20,2026-11-22,2,0,alice@example.test,Alice,Good,+628111000111',
                'LEG-002,VILLA-1,BAR,2026-11-20,2026-11-22,2,0,bob-rollback@example.test,Bob,Overbooked,+628111000222',
                'LEG-003,NO-SUCH-ROOM,BAR,2026-11-20,2026-11-22,2,0,charlie@example.test,Charlie,Missing,+628111000333',
                'LEG-004,VILLA-1,BAR,2026-11-22,2026-11-20,2,0,dave@example.test,Dave,BadDates,+628111000444',
            ]);

            // Dry-run touches zero rows.
            $dry = $this->imports->importFromString('reservations', $this->property->id, $resCsv, dryRun: true);
            expect($dry->errorCount)->toBe(2) // Row 4 (unknown room) & Row 5 (bad dates)
                ->and(DB::table('reservations')->count())->toBe(0)
                ->and(DB::table('guests')->count())->toBe(0);

            // Live apply: ONLY Row 2 succeeds; Row 3 rolls back cleanly (zero partial reservation/guest/hold!).
            $live = $this->imports->importFromString('reservations', $this->property->id, $resCsv, dryRun: false);

            expect($live->createdCount)->toBe(1)
                ->and($live->errorCount)->toBe(3)
                ->and(DB::table('reservations')->count())->toBe(1)
                ->and(DB::table('reservation_rooms')->count())->toBe(1)
                ->and(DB::table('guests')->where('email_normalized', 'alice@example.test')->exists())->toBeTrue()
                ->and(DB::table('guests')->where('email_normalized', 'bob-rollback@example.test')->exists())->toBeFalse();

            // Inventory counters: sold=1, held=0, available=0 on 20-21 Nov (zero leaked holds!).
            $days = $this->inventory->getAvailability($this->property->id, $roomTypeId, '2026-11-20', '2026-11-21');
            expect($days[0]->soldUnits)->toBe(1)
                ->and($days[0]->heldUnits)->toBe(0)
                ->and($days[0]->availableUnits)->toBe(0);

            // Re-importing the exact same CSV skips LEG-001 idempotently without double-booking.
            $reimport = $this->imports->importFromString('reservations', $this->property->id, $resCsv, dryRun: false);
            expect($reimport->createdCount)->toBe(0)
                ->and($reimport->skippedCount)->toBe(1)
                ->and(DB::table('reservations')->count())->toBe(1);
        },
    );
});

it('imports 10,000 guest rows within budget and re-imports idempotently', function (): void {
    $lines = ['first_name,last_name,email,phone,country,language'];
    for ($i = 1; $i <= 10_000; $i++) {
        $lines[] = sprintf('Guest%d,Batch,guest%d@import.test,+6281%08d,ID,en', $i, $i, $i);
    }
    $csv = implode("\n", $lines)."\n";

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function () use ($csv): void {
            $first = $this->imports->importFromString('guests', $this->property->id, $csv, dryRun: false);

            expect($first->totalRows)->toBe(10_000)
                ->and($first->createdCount)->toBe(10_000)
                ->and($first->errorCount)->toBe(0)
                ->and($first->durationMs)->toBeLessThan(15_000)
                ->and(DB::table('guests')->where('organization_id', $this->org->id)->count())->toBe(10_000);

            // Dry-run re-import confirms all 10,000 rows are recognized as updates (0 new rows).
            $recheck = $this->imports->importFromString('guests', $this->property->id, $csv, dryRun: true);
            expect($recheck->createdCount)->toBe(0)
                ->and($recheck->updatedCount)->toBe(10_000)
                ->and($recheck->errorCount)->toBe(0);
        },
    );
});
