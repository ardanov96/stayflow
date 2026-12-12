<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Catalog\Infrastructure\Models\RoomUnit;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Membership;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Reservations\Contracts\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FrozenClock;

/**
 * The endpoints of the check-in and the check-out (task P2-08).
 */
uses(RefreshDatabase::class);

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

    foreach (['2026-11-01', '2026-11-02'] as $date) {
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
function aReservationWithARoomForTheApi(object $test): mixed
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
            idempotencyKey: 'api-stay-key',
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

it('refuses a check-in from a user without the permission', function (): void {
    $reservation = aReservationWithARoomForTheApi($this);

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/check-in')
        ->assertForbidden();
});

it('refuses a check-out from a user without the permission', function (): void {
    $reservation = aReservationWithARoomForTheApi($this);

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/check-out')
        ->assertForbidden();
});

it('checks the guest in through the endpoint', function (): void {
    $reservation = aReservationWithARoomForTheApi($this);

    Membership::factory()->create([
        'user_id' => $this->user->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/check-in')
        ->assertOk()
        ->assertJsonPath('reservation.status', 'checked_in')
        ->assertJsonPath('balance_minor', 1_000_000);
});

it('tells the staff that the guest cannot leave with an unsettled balance', function (): void {
    $reservation = aReservationWithARoomForTheApi($this);

    Membership::factory()->create([
        'user_id' => $this->user->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/check-in')
        ->assertOk();

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/check-out')
        ->assertStatus(422)
        ->assertJsonPath('error', 'refused');
});

it('refuses a check-in of a guest without a physical room', function (): void {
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
            idempotencyKey: 'api-no-room-key',
        ),
    );

    Membership::factory()->create([
        'user_id' => $this->user->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/check-in')
        ->assertStatus(422)
        ->assertJsonPath('error', 'refused');
});
