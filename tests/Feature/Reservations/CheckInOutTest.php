<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Catalog\Infrastructure\Models\RoomUnit;
use App\Modules\Folio\Contracts\FolioService;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Membership;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Reservations\Contracts\ReservationService;
use App\Modules\Reservations\Domain\Exceptions\InvalidReservationTransition;
use App\Modules\Reservations\Domain\Exceptions\RoomNotAssignedException;
use App\Modules\Reservations\Domain\Exceptions\UnresolvedBalanceException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FrozenClock;

/**
 * The guest arrives and leaves (task P2-08).
 */
uses(RefreshDatabase::class);

/**
 * An instant, written in the time of the hotel.
 *
 * The hotel of the test is eight hours ahead of UTC: the staff of a
 * hotel in Bali read the clock of Bali, never the clock of the server.
 */
function atHotel(string $moment): DateTimeImmutable
{
    return new DateTimeImmutable($moment, new DateTimeZone('Asia/Makassar'));
}

beforeEach(function (): void {
    // The stay dates of this test are literals of November 2026. The
    // clock is frozen so they are always in the future of the hotel:
    // a test that books a stay must not expire with the calendar.
    FrozenClock::freeze();

    $this->org = Organization::factory()->create();
    $this->user = User::factory()->create();
    $this->context = app(OrganizationContext::class);
    $this->inventory = app(InventoryService::class);
    $this->reservations = app(ReservationService::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create([
            'organization_id' => $this->org->id,
            'timezone' => 'Asia/Makassar',
            'check_in_time' => '14:00',
            'check_out_time' => '11:00',
        ]),
    );

    $this->roomType = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'total_units' => 2,
            'base_occupancy' => 2,
        ]),
    );

    $this->unit = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'number' => '201',
        ]),
    );

    $this->ratePlan = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RatePlan::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'code' => 'BAR',
            'name' => 'Best Available Rate',
        ]),
    );

    foreach (['2026-11-01', '2026-11-02', '2026-11-03'] as $date) {
        $this->context->swap(
            TenantContext::forOrganization($this->org->id),
            fn () => RatePrice::factory()->create([
                'organization_id' => $this->org->id,
                'property_id' => $this->property->id,
                'rate_plan_id' => $this->ratePlan->id,
                'room_type_id' => $this->roomType->id,
                'date' => $date,
                'base_price_minor' => 500_000,
                'currency' => 'IDR',
                'extra_adult_price_minor' => 0,
                'extra_child_price_minor' => 0,
            ]),
        );
    }

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->inventory->materializeDays(
            propertyId: $this->property->id,
            startDate: '2026-11-01',
            endDate: '2026-11-04',
        ),
    );
});

/**
 * A confirmed reservation of two nights, with a physical room.
 */
function aReservationWithARoom(object $test): mixed
{
    $reservation = $test->context->swap(
        TenantContext::forOrganizationAndProperty($test->org->id, $test->property->id),
        fn () => $test->reservations->create(
            propertyId: $test->property->id,
            roomTypeId: $test->roomType->id,
            ratePlanId: $test->ratePlan->id,
            arrival: '2026-11-01',
            departure: '2026-11-03',
            adults: 2,
            children: 0,
            guestId: 7,
            idempotencyKey: 'stay-key-'.$test->org->id,
        ),
    );

    $test->context->swap(
        TenantContext::forOrganizationAndProperty($test->org->id, $test->property->id),
        fn () => $test->reservations->assignRoomUnit(
            reservationId: $reservation->id,
            roomTypeId: $test->roomType->id,
            roomUnitId: $test->unit->id,
        ),
    );

    return $reservation;
}

it('checks the guest in: the reservation moves, the room is occupied and the nights are charged', function (): void {
    $reservation = aReservationWithARoom($this);

    $flow = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn(
            reservationId: $reservation->id,
            userId: $this->user->id,
            at: atHotel('2026-11-01 16:00'),
        ),
    );

    expect($flow->reservation->status)->toBe('checked_in')
        ->and($flow->early)->toBeFalse()
        // One charge per night, on the business date of that night.
        ->and($flow->balanceMinor)->toBe(1_000_000);

    $unit = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::query()->find($this->unit->id),
    );

    expect($unit?->occupancy_state->value)->toBe('occupied');

    $charges = DB::table('folio_entries')
        ->where('type', 'charge')
        ->get();

    expect($charges)->toHaveCount(2)
        ->and($charges->pluck('business_date')->sort()->values()->all())->toBe(['2026-11-01', '2026-11-02']);
});

it('leaves the cleanliness of the room to the housekeeping when the guest arrives', function (): void {
    $reservation = aReservationWithARoom($this);

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn(
            reservationId: $reservation->id,
            userId: $this->user->id,
            at: atHotel('2026-11-01 16:00'),
        ),
    );

    $unit = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::query()->find($this->unit->id),
    );

    // The room was cleaned before the guest arrived: the check-in says
    // the room is occupied, not that it is dirty.
    expect($unit?->status->value)->toBe('clean')
        ->and($unit?->occupancy_state->value)->toBe('occupied');
});

it('tells the staff that the guest arrived early', function (): void {
    $reservation = aReservationWithARoom($this);

    $flow = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn(
            reservationId: $reservation->id,
            userId: $this->user->id,
            at: atHotel('2026-11-01 09:00'),
        ),
    );

    expect($flow->early)->toBeTrue();
});

it('reads the clock of the hotel, not the clock of the server', function (): void {
    $reservation = aReservationWithARoom($this);

    // 23:00 UTC is 07:00 of the next day in Bali: the guest arrives
    // before the desk opens, even though 23:00 is past 14:00.
    $flow = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn(
            reservationId: $reservation->id,
            userId: $this->user->id,
            at: new DateTimeImmutable('2026-11-01 23:00:00', new DateTimeZone('UTC')),
        ),
    );

    expect($flow->early)->toBeTrue();
});

it('refuses to check a guest in without a physical room', function (): void {
    $reservation = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->create(
            propertyId: $this->property->id,
            roomTypeId: $this->roomType->id,
            ratePlanId: $this->ratePlan->id,
            arrival: '2026-11-01',
            departure: '2026-11-03',
            adults: 2,
            children: 0,
            guestId: 7,
            idempotencyKey: 'no-room-key',
        ),
    );

    expect(fn (): mixed => $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn($reservation->id, $this->user->id),
    ))->toThrow(RoomNotAssignedException::class);
});

it('refuses to check the same guest in twice', function (): void {
    $reservation = aReservationWithARoom($this);

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn(
            reservationId: $reservation->id,
            userId: $this->user->id,
            at: atHotel('2026-11-01 16:00'),
        ),
    );

    expect(fn (): mixed => $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn(
            reservationId: $reservation->id,
            userId: $this->user->id,
            at: atHotel('2026-11-01 17:00'),
        ),
    ))->toThrow(InvalidReservationTransition::class);
});

it('does not let a stay that has begun be modified', function (): void {
    $reservation = aReservationWithARoom($this);

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn(
            reservationId: $reservation->id,
            userId: $this->user->id,
            at: atHotel('2026-11-01 16:00'),
        ),
    );

    // The room charges of the nights are already on the ledger of the
    // stay: the stay cannot change under them.
    expect(fn (): mixed => $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->modify(
            reservationId: $reservation->id,
            departure: '2026-11-04',
        ),
    ))->toThrow(InvalidReservationTransition::class);
});

it('checks the guest out when the folio is settled', function (): void {
    $reservation = aReservationWithARoom($this);

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function () use ($reservation): void {
            $this->reservations->checkIn(
                reservationId: $reservation->id,
                userId: $this->user->id,
                at: atHotel('2026-11-01 16:00'),
            );

            app(FolioService::class)->payment(
                $reservation->id,
                1_000_000,
                'cash',
                'pay-1',
                '2026-11-01',
            );
        },
    );

    $flow = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkOut(
            reservationId: $reservation->id,
            override: false,
            overrideBy: null,
            userId: $this->user->id,
            at: atHotel('2026-11-03 10:00'),
        ),
    );

    expect($flow->reservation->status)->toBe('checked_out')
        ->and($flow->balanceMinor)->toBe(0)
        ->and($flow->late)->toBeFalse();

    $unit = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::query()->find($this->unit->id),
    );

    // The room is free again, and it needs cleaning.
    expect($unit?->occupancy_state->value)->toBe('vacant')
        ->and($unit?->status->value)->toBe('dirty');
});

it('tells the staff that the guest left late', function (): void {
    $reservation = aReservationWithARoom($this);

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function () use ($reservation): void {
            $this->reservations->checkIn(
                reservationId: $reservation->id,
                userId: $this->user->id,
                at: atHotel('2026-11-01 16:00'),
            );

            app(FolioService::class)->payment(
                $reservation->id,
                1_000_000,
                'cash',
                'pay-1',
                '2026-11-01',
            );
        },
    );

    $flow = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkOut(
            reservationId: $reservation->id,
            override: false,
            overrideBy: null,
            userId: $this->user->id,
            at: atHotel('2026-11-03 13:00'),
        ),
    );

    expect($flow->late)->toBeTrue();
});

it('refuses to check a guest out with an unsettled balance', function (): void {
    $reservation = aReservationWithARoom($this);

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn(
            reservationId: $reservation->id,
            userId: $this->user->id,
            at: atHotel('2026-11-01 16:00'),
        ),
    );

    expect(fn (): mixed => $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkOut(
            reservationId: $reservation->id,
            override: false,
            overrideBy: null,
            userId: $this->user->id,
            at: atHotel('2026-11-03 10:00'),
        ),
    ))->toThrow(UnresolvedBalanceException::class);
});

it('lets a manager check the guest out with an unsettled balance, and audits it', function (): void {
    $reservation = aReservationWithARoom($this);

    $manager = User::factory()->create();

    Membership::factory()->create([
        'user_id' => $manager->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Manager,
    ]);

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn(
            reservationId: $reservation->id,
            userId: $this->user->id,
            at: atHotel('2026-11-01 16:00'),
        ),
    );

    $flow = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkOut(
            reservationId: $reservation->id,
            override: true,
            overrideBy: $manager,
            userId: $manager->id,
            at: atHotel('2026-11-03 10:00'),
        ),
    );

    expect($flow->reservation->status)->toBe('checked_out')
        ->and($flow->overridden)->toBeTrue()
        ->and($flow->balanceMinor)->toBe(1_000_000);

    $audit = DB::table('audit_logs')
        ->where('event', 'reservation.checked_out_with_balance')
        ->first();

    expect($audit)->not->toBeNull()
        ->and(json_decode((string) $audit->metadata, true)['override_by'] ?? null)->toBe($manager->id);
});

it('refuses the override to a user who is not a manager', function (): void {
    $reservation = aReservationWithARoom($this);

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn(
            reservationId: $reservation->id,
            userId: $this->user->id,
            at: atHotel('2026-11-01 16:00'),
        ),
    );

    expect(fn (): mixed => $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkOut(
            reservationId: $reservation->id,
            override: true,
            overrideBy: $this->user,
            userId: $this->user->id,
            at: atHotel('2026-11-03 10:00'),
        ),
    ))->toThrow(UnresolvedBalanceException::class);
});
