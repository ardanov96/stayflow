<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Guests\Contracts\GuestService;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Contracts\SubscriptionRepository;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Subscription\Subscription;
use App\Modules\Platform\Domain\Subscription\SubscriptionStatus;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Membership;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Reservations\Contracts\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FrozenClock;

/**
 * HTTP API tests for PMS guest profiles (task P2-07).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    FrozenClock::freeze();

    $this->org = Organization::factory()->create();
    $this->user = User::factory()->create();
    $this->context = app(OrganizationContext::class);
    $this->guests = app(GuestService::class);

    // Enable the `guests` module via the CRM plan (config/plans.php).
    app(SubscriptionRepository::class)->save(new Subscription(
        organizationId: $this->org->id,
        plan: 'crm',
        status: SubscriptionStatus::Active,
        trialEndsAt: null,
        gateway: 'xendit',
        gatewayReference: 'org-'.$this->org->id,
    ));
});

it('forbids access when the user lacks guests.read or guests.write permissions', function (): void {
    Membership::factory()->create([
        'user_id' => $this->user->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Housekeeping,
    ]);

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/guests')
        ->assertForbidden();

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/guests', [
            'first_name' => 'Ketut',
            'last_name' => 'Wijaya',
        ])
        ->assertForbidden();
});

it('isolates guest endpoints across tenants', function (): void {
    $guest = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->create('Ketut', 'Wijaya', 'ketut@example.test'),
    );

    $otherOrg = Organization::factory()->create();
    $otherUser = User::factory()->create();
    app(SubscriptionRepository::class)->save(new Subscription(
        organizationId: $otherOrg->id,
        plan: 'crm',
        status: SubscriptionStatus::Active,
        trialEndsAt: null,
        gateway: 'xendit',
        gatewayReference: 'org-'.$otherOrg->id,
    ));
    Membership::factory()->create([
        'user_id' => $otherUser->id,
        'organization_id' => $otherOrg->id,
        'property_id' => null,
        'role' => Role::Owner,
    ]);

    $this->actingAs($otherUser)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->getJson('/api/guests/'.$guest->id)
        ->assertNotFound();

    $this->actingAs($otherUser)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->getJson('/api/guests/'.$guest->id.'/identity-documents')
        ->assertNotFound();

    $this->actingAs($otherUser)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->patchJson('/api/guests/'.$guest->id, ['first_name' => 'Hacked'])
        ->assertNotFound();
});

it('supports full guest CRUD, search, encrypted identity document viewing with audit, reservation linking, and merge via API', function (): void {
    Membership::factory()->create([
        'user_id' => $this->user->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);

    // Create two guests.
    $firstId = (int) $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/guests', [
            'first_name' => 'Putu',
            'last_name' => 'Mahendra',
            'email' => 'Putu@Hotel.test',
            'phone' => '+62 812-0000-1111',
            'country' => 'ID',
            'language' => 'id',
            'notes' => 'Quiet room requested',
        ])
        ->assertCreated()
        ->assertJsonPath('email_normalized', 'putu@hotel.test')
        ->assertJsonPath('phone_e164', '+6281200001111')
        ->json('id');

    $secondId = (int) $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/guests', [
            'first_name' => 'Putu',
            'last_name' => 'Mahendra',
            'email' => 'putu.alt@hotel.test',
        ])
        ->assertCreated()
        ->json('id');

    // Edit guest.
    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->patchJson('/api/guests/'.$firstId, [
            'language' => 'en',
        ])
        ->assertOk()
        ->assertJsonPath('language', 'en');

    // Search by phone.
    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/guests?q=0000-1111')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $firstId);

    // Add and view identity document (audited).
    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/guests/'.$secondId.'/identity-documents', [
            'type' => 'passport',
            'number' => 'IDN998877',
            'country' => 'ID',
            'expiry' => '2032-08-01',
        ])
        ->assertCreated()
        ->assertJsonPath('type', 'passport');

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/guests/'.$secondId.'/identity-documents')
        ->assertOk()
        ->assertJsonPath('data.0.number', 'IDN998877');

    expect(DB::table('audit_logs')
        ->where('organization_id', $this->org->id)
        ->where('event', 'guest.identity_documents.viewed')
        ->where('subject_id', $secondId)
        ->exists())->toBeTrue();

    // Create a reservation and link guest via API.
    $property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create(['organization_id' => $this->org->id]),
    );
    $roomType = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $property->id,
            'total_units' => 2,
            'base_occupancy' => 2,
        ]),
    );
    $ratePlan = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RatePlan::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $property->id,
        ]),
    );
    $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RatePrice::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $property->id,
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
        TenantContext::forOrganizationAndProperty($this->org->id, $property->id),
        fn () => app(InventoryService::class)->materializeDays($property->id, '2026-11-10', '2026-11-12'),
    );
    $reservation = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $property->id),
        fn () => app(ReservationService::class)->create(
            propertyId: $property->id,
            roomTypeId: $roomType->id,
            ratePlanId: $ratePlan->id,
            arrival: '2026-11-10',
            departure: '2026-11-11',
            adults: 1,
            children: 0,
            guestId: $firstId,
            idempotencyKey: 'guest-api-link-res',
        ),
    );

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/guests/'.$secondId.'/reservations', [
            'reservation_id' => $reservation->id,
            'role' => 'companion',
        ])
        ->assertOk()
        ->assertJsonPath('reservation_ids.0', $reservation->id);

    // Merge second -> first via API.
    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/guests/'.$secondId.'/merge', [
            'target_guest_id' => $firstId,
        ])
        ->assertOk()
        ->assertJsonPath('survivor.id', $firstId)
        ->assertJsonPath('documents_moved', 1)
        ->assertJsonPath('reservations_reassigned', 1);

    // Self-merge refused with 422.
    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/guests/'.$firstId.'/merge', [
            'target_guest_id' => $firstId,
        ])
        ->assertStatus(422)
        ->assertJsonPath('error', 'refused');
});
