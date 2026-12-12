<?php

declare(strict_types=1);

use App\Modules\Folio\Contracts\FolioService;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Reservations\Contracts\ReservationService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Invariant 5 (docs/DOMAIN_MODEL.md §3): invoice numbers are unique and
 * gapless per property (task P2-10).
 *
 * Spawns parallel PHP processes issuing invoices for the same property at
 * the same time against MySQL 8 and asserts the issued numbers form an exact,
 * duplicate-free, gap-free sequence `INV-2026-000001..INV-2026-000016`.
 */
it('issues unique and gapless invoice numbers per property under concurrency', function (): void {
    $workers = 16;

    $roomType = $this->createRoomType($workers);

    $ratePlan = $this->context->swap(
        TenantContext::forOrganization($this->organization->id),
        fn () => RatePlan::factory()->create([
            'organization_id' => $this->organization->id,
            'property_id' => $this->property->id,
            'code' => 'BAR',
            'name' => 'Best Available Rate',
        ]),
    );

    $this->context->swap(
        TenantContext::forOrganization($this->organization->id),
        fn () => RatePrice::factory()->create([
            'organization_id' => $this->organization->id,
            'property_id' => $this->property->id,
            'rate_plan_id' => $ratePlan->id,
            'room_type_id' => $roomType->id,
            'date' => '2026-11-10',
            'base_price_minor' => 500_000,
            'currency' => 'IDR',
            'extra_adult_price_minor' => 0,
            'extra_child_price_minor' => 0,
        ]),
    );

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->organization->id, $this->property->id),
        fn () => $this->inventoryService->materializeDays(
            propertyId: $this->property->id,
            startDate: '2026-11-10',
            endDate: '2026-11-12',
        ),
    );

    $reservationIds = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->organization->id, $this->property->id),
        function () use ($workers, $roomType, $ratePlan): array {
            $ids = [];

            for ($i = 1; $i <= $workers; $i++) {
                $reservation = app(ReservationService::class)->create(
                    propertyId: $this->property->id,
                    roomTypeId: $roomType->id,
                    ratePlanId: $ratePlan->id,
                    arrival: '2026-11-10',
                    departure: '2026-11-11',
                    adults: 2,
                    children: 0,
                    guestId: 7,
                    idempotencyKey: 'concurrent-inv-'.$i,
                );

                app(FolioService::class)->openForReservation($this->property->id, $reservation->id, 'IDR');
                app(FolioService::class)->charge($reservation->id, 500_000, '2026-11-10', 'room');

                $ids[] = $reservation->id;
            }

            return $ids;
        },
    );

    $processes = [];

    foreach ($reservationIds as $reservationId) {
        $process = new Process([
            PHP_BINARY,
            base_path('tests/Fixtures/issue-invoice.php'),
            (string) $this->organization->id,
            (string) $reservationId,
        ]);

        $process->start();
        $processes[] = $process;
    }

    foreach ($processes as $process) {
        $process->wait();
    }

    $succeeded = 0;

    foreach ($processes as $process) {
        if ($process->isSuccessful()) {
            $succeeded++;
        }
    }

    expect($succeeded)->toBe($workers);

    $numbers = DB::table('invoices')
        ->where('property_id', $this->property->id)
        ->orderBy('sequence_number')
        ->pluck('number')
        ->all();

    $expected = array_map(
        static fn (int $n): string => sprintf('INV-2026-%06d', $n),
        range(1, $workers),
    );

    expect($numbers)->toBe($expected);
});
