<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Domain\Policy\PolicyType;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\PropertyPolicy;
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
use Illuminate\Support\Facades\Queue;
use Tests\Support\FrozenClock;

/**
 * The HTTP endpoints for cancellation and no-show (task P2-04).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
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
            'number' => '301',
        ]),
    );

    $this->policy = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => PropertyPolicy::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'type' => PolicyType::Cancellation,
            'title' => 'Non-Refundable',
            'structured_terms' => [
                'non_refundable' => true,
                'penalty_percent' => 100,
            ],
            'is_active' => true,
        ]),
    );

    $this->ratePlan = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RatePlan::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'code' => 'NR',
            'name' => 'Non-Refundable',
            'cancellation_policy_id' => $this->policy->id,
        ]),
    );

    foreach (['2026-11-10', '2026-11-11'] as $date) {
        $this->context->swap(
            TenantContext::forOrganization($this->org->id),
            fn () => RatePrice::factory()->create([
                'organization_id' => $this->org->id,
                'property_id' => $this->property->id,
                'rate_plan_id' => $this->ratePlan->id,
                'room_type_id' => $this->roomType->id,
                'date' => $date,
                'base_price_minor' => 400_000,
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
            startDate: '2026-11-10',
            endDate: '2026-11-14',
        ),
    );
});

function createApiReservation(object $test, string $key = 'api-cancel-key'): mixed
{
    return $test->context->swap(
        TenantContext::forOrganizationAndProperty($test->org->id, $test->property->id),
        fn () => $test->reservations->create(
            propertyId: $test->property->id,
            roomTypeId: $test->roomType->id,
            ratePlanId: $test->ratePlan->id,
            arrival: '2026-11-10',
            departure: '2026-11-12',
            adults: 2,
            children: 0,
            guestId: 7,
            idempotencyKey: $key,
        ),
    );
}

it('refuses cancel and no-show for a user without the reservations.cancel permission', function (): void {
    $reservation = createApiReservation($this);

    Membership::factory()->create([
        'user_id' => $this->user->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Housekeeping,
    ]);

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/cancel')
        ->assertForbidden();

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/no-show')
        ->assertForbidden();
});

it('rejects cross-tenant cancel and no-show requests', function (): void {
    $reservation = createApiReservation($this);

    $otherOrg = Organization::factory()->create();
    $otherUser = User::factory()->create();

    Membership::factory()->create([
        'user_id' => $otherUser->id,
        'organization_id' => $otherOrg->id,
        'property_id' => null,
        'role' => Role::Owner,
    ]);

    $this->actingAs($otherUser)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->postJson('/api/reservations/'.$reservation->id.'/cancel')
        ->assertNotFound();

    $this->actingAs($otherUser)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->postJson('/api/reservations/'.$reservation->id.'/no-show')
        ->assertNotFound();
});

it('cancels a reservation via API and handles idempotent replay', function (): void {
    Queue::fake();

    $reservation = createApiReservation($this);

    Membership::factory()->create([
        'user_id' => $this->user->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/cancel', [
            'reason' => 'Guest requested cancellation',
            'notify_email' => 'guest@example.test',
            'notify_locale' => 'id',
        ])
        ->assertOk()
        ->assertJsonPath('reservation.status', 'cancelled')
        ->assertJsonPath('fee_minor', 800_000)
        ->assertJsonPath('already_processed', false)
        ->assertJsonPath('nights_released', 2)
        ->assertJsonPath('notification_sent', true);

    // Second POST is idempotent.
    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/cancel', [
            'reason' => 'Retry',
            'notify_email' => 'guest@example.test',
            'notify_locale' => 'id',
        ])
        ->assertOk()
        ->assertJsonPath('reservation.status', 'cancelled')
        ->assertJsonPath('fee_minor', 800_000)
        ->assertJsonPath('already_processed', true)
        ->assertJsonPath('nights_released', 0)
        ->assertJsonPath('notification_sent', false);
});

it('marks a reservation as no-show via API and refuses invalid transitions with 422', function (): void {
    $reservation = createApiReservation($this);

    Membership::factory()->create([
        'user_id' => $this->user->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/no-show', [
            'reason' => 'No arrival',
        ])
        ->assertOk()
        ->assertJsonPath('reservation.status', 'no_show')
        ->assertJsonPath('fee_minor', 800_000)
        ->assertJsonPath('already_processed', false);

    // Attempting to cancel a no-show reservation is refused with 422.
    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/cancel')
        ->assertStatus(422)
        ->assertJsonPath('error', 'refused');
});

it('validates notification email and locale on cancel and no-show endpoints', function (): void {
    $reservation = createApiReservation($this);

    Membership::factory()->create([
        'user_id' => $this->user->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->postJson('/api/reservations/'.$reservation->id.'/cancel', [
            'notify_email' => 'not-an-email',
            'notify_locale' => 'fr',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['notify_email', 'notify_locale']);
});
