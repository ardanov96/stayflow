<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FrozenClock;

/**
 * HTTP API tests for Folio invoices (task P2-10).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    FrozenClock::freeze();

    Storage::fake((string) config('media.private_disk'));
    Storage::fake((string) config('media.public_disk'));

    $this->org = Organization::factory()->create();
    $this->user = User::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create(['organization_id' => $this->org->id]),
    );
    $this->roomType = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'total_units' => 3,
            'base_occupancy' => 2,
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
        fn () => RatePrice::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'rate_plan_id' => $this->ratePlan->id,
            'room_type_id' => $this->roomType->id,
            'date' => '2026-11-10',
            'base_price_minor' => 500_000,
            'currency' => 'IDR',
            'extra_adult_price_minor' => 0,
            'extra_child_price_minor' => 0,
        ]),
    );
    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => app(InventoryService::class)->materializeDays($this->property->id, '2026-11-10', '2026-11-12'),
    );

    $this->reservation = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => app(ReservationService::class)->create(
            propertyId: $this->property->id,
            roomTypeId: $this->roomType->id,
            ratePlanId: $this->ratePlan->id,
            arrival: '2026-11-10',
            departure: '2026-11-11',
            adults: 2,
            children: 0,
            guestId: 7,
            idempotencyKey: 'inv-api-res',
        ),
    );

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function (): void {
            $folios = app(FolioService::class);
            $folios->openForReservation($this->property->id, $this->reservation->id, 'IDR');
            $folios->charge($this->reservation->id, 500_000, '2026-11-10', 'room', $this->user->id);
            $folios->postTax($this->reservation->id, 50_000, '2026-11-10', 'PB1 10%', $this->user->id);
        },
    );
});

it('forbids users without folio permissions from issuing or viewing invoices', function (): void {
    Membership::factory()->create([
        'user_id' => $this->user->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Housekeeping,
    ]);

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/reservations/'.$this->reservation->id.'/invoices')
        ->assertForbidden();

    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/reservations/'.$this->reservation->id.'/invoices')
        ->assertForbidden();
});

it('supports issuing, listing, showing, downloading PDF, emailing, and cross-tenant isolation via API', function (): void {
    Queue::fake();

    Membership::factory()->create([
        'user_id' => $this->user->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);

    // Issue invoice via POST.
    $invoiceId = (int) $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/reservations/'.$this->reservation->id.'/invoices', [
            'locale' => 'id',
            'property_name' => 'Villa Seminyak',
            'guest_name' => 'Wayan Putu',
        ])
        ->assertCreated()
        ->assertJsonPath('number', 'INV-2026-000001')
        ->assertJsonPath('locale', 'id')
        ->assertJsonPath('subtotal_minor', 500_000)
        ->assertJsonPath('tax_total_minor', 50_000)
        ->assertJsonPath('balance_due_minor', 550_000)
        ->assertJsonStructure(['download_url'])
        ->json('id');

    // List invoices for reservation.
    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/reservations/'.$this->reservation->id.'/invoices')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // Show invoice metadata.
    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/invoices/'.$invoiceId)
        ->assertOk()
        ->assertJsonPath('number', 'INV-2026-000001');

    // Download PDF bytes.
    $pdfResponse = $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->get('/api/folio/invoices/'.$invoiceId.'/pdf')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect(str_starts_with((string) $pdfResponse->getContent(), '%PDF-'))->toBeTrue();

    // Email invoice.
    $this->actingAs($this->user)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/invoices/'.$invoiceId.'/email', [
            'recipient_email' => 'guest@example.test',
            'locale' => 'en',
        ])
        ->assertOk()
        ->assertJsonPath('sent', true);

    // Cross-tenant access returns 404.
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
        ->getJson('/api/folio/invoices/'.$invoiceId)
        ->assertNotFound();

    $this->actingAs($otherUser)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->get('/api/folio/invoices/'.$invoiceId.'/pdf')
        ->assertNotFound();

    $this->actingAs($otherUser)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->postJson('/api/folio/invoices/'.$invoiceId.'/email', [
            'recipient_email' => 'attacker@example.test',
        ])
        ->assertNotFound();
});
