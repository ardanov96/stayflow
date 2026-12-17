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
use Illuminate\Support\Facades\DB;
use Tests\Support\FrozenClock;

/**
 * HTTP API tests for staff-recorded payments, deposits, and refund approvals (task P2-11).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    FrozenClock::freeze();

    $this->org = Organization::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->housekeeping = User::factory()->create();
    $this->frontDesk = User::factory()->create();
    $this->manager = User::factory()->create();

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create(['organization_id' => $this->org->id]),
    );

    Membership::factory()->create([
        'user_id' => $this->housekeeping->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Housekeeping,
    ]);
    Membership::factory()->create([
        'user_id' => $this->frontDesk->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);
    Membership::factory()->create([
        'user_id' => $this->manager->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Manager,
    ]);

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
            'base_price_minor' => 800_000,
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
            guestId: 22,
            idempotencyKey: 'pay-api-res',
        ),
    );

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function (): void {
            $folios = app(FolioService::class);
            $folios->openForReservation($this->property->id, $this->reservation->id, 'IDR');
            $folios->charge($this->reservation->id, 800_000, '2026-11-10', 'room', $this->frontDesk->id);
        },
    );
});

it('enforces RBAC permissions on payments, deposits, and refunds', function (): void {
    // Housekeeping cannot read or record payments.
    $this->actingAs($this->housekeeping)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/reservations/'.$this->reservation->id.'/payments')
        ->assertForbidden();

    $this->actingAs($this->housekeeping)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/reservations/'.$this->reservation->id.'/payments', [
            'amount_minor' => 100_000,
            'method' => 'cash',
            'idempotency_key' => 'hk-forbid',
            'business_date' => '2026-11-10',
        ])
        ->assertForbidden();

    // FrontDesk cannot directly issue refunds (403).
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/reservations/'.$this->reservation->id.'/refunds', [
            'amount_minor' => 100_000,
            'method' => 'cash',
            'idempotency_key' => 'fd-refund-forbid',
            'business_date' => '2026-11-10',
        ])
        ->assertForbidden();
});

it('rejects raw card fields (PCI SAQ-A) and payments exceeding folio balance with 422', function (): void {
    // Raw card number is explicitly prohibited.
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/reservations/'.$this->reservation->id.'/payments', [
            'amount_minor' => 200_000,
            'method' => 'offline_card',
            'idempotency_key' => 'pci-reject',
            'business_date' => '2026-11-10',
            'card_number' => '4111111111111111',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['card_number']);

    // Payment exceeding 800,000 folio balance is refused with 422.
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/reservations/'.$this->reservation->id.'/payments', [
            'amount_minor' => 800_001,
            'method' => 'cash',
            'idempotency_key' => 'overpay-1',
            'business_date' => '2026-11-10',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error', 'refused');
});

it('executes end-to-end payment, deposit, refund request/approval, direct refund, and cross-tenant isolation via API', function (): void {
    // 1. FrontDesk records deposit.
    $depositId = (int) $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/reservations/'.$this->reservation->id.'/deposits', [
            'amount_minor' => 300_000,
            'method' => 'bank_transfer',
            'idempotency_key' => 'api-dep-1',
            'business_date' => '2026-11-10',
            'reference' => 'TRF-101',
        ])
        ->assertCreated()
        ->assertJsonPath('kind', 'deposit')
        ->assertJsonPath('status', 'paid')
        ->json('id');

    // 2. FrontDesk settles remaining 500,000 via offline card terminal.
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/reservations/'.$this->reservation->id.'/payments', [
            'amount_minor' => 500_000,
            'method' => 'offline_card',
            'idempotency_key' => 'api-pay-1',
            'business_date' => '2026-11-10',
            'reference' => 'EDC-8821',
        ])
        ->assertCreated()
        ->assertJsonPath('kind', 'payment')
        ->assertJsonPath('method', 'offline_card')
        ->assertJsonPath('status', 'paid');

    // 3. FrontDesk requests a 200,000 refund against the deposit.
    $refundRequestId = (int) $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/reservations/'.$this->reservation->id.'/refund-requests', [
            'amount_minor' => 200_000,
            'method' => 'bank_transfer',
            'idempotency_key' => 'api-ref-req-1',
            'business_date' => '2026-11-10',
            'original_payment_id' => $depositId,
            'notes' => 'Service recovery refund',
        ])
        ->assertCreated()
        ->assertJsonPath('kind', 'refund')
        ->assertJsonPath('status', 'pending_approval')
        ->json('id');

    // FrontDesk cannot approve or reject (403).
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/payments/'.$refundRequestId.'/approve')
        ->assertForbidden();

    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/payments/'.$refundRequestId.'/reject', ['reason' => 'No'])
        ->assertForbidden();

    // 4. Manager approves the refund request.
    $this->actingAs($this->manager)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/payments/'.$refundRequestId.'/approve', [
            'business_date' => '2026-11-11',
        ])
        ->assertOk()
        ->assertJsonPath('status', 'refunded')
        ->assertJsonPath('approved_by', $this->manager->id);

    // 5. Manager directly issues another 100,000 refund.
    $this->actingAs($this->manager)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/reservations/'.$this->reservation->id.'/refunds', [
            'amount_minor' => 100_000,
            'method' => 'cash',
            'idempotency_key' => 'api-ref-direct-1',
            'business_date' => '2026-11-11',
            'original_payment_id' => $depositId,
            'notes' => 'Remaining deposit returned in cash',
        ])
        ->assertCreated()
        ->assertJsonPath('status', 'refunded')
        ->assertJsonPath('approved_by', $this->manager->id);

    // 6. List and show payments.
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/reservations/'.$this->reservation->id.'/payments')
        ->assertOk()
        ->assertJsonCount(4, 'data');

    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/payments/'.$refundRequestId)
        ->assertOk()
        ->assertJsonPath('id', $refundRequestId);

    // 7. Audit logs contain refund approval and issuance events.
    $refundAudits = DB::table('audit_logs')
        ->where('organization_id', $this->org->id)
        ->whereIn('event', ['folio.refund.approved', 'folio.refund.issued'])
        ->count();
    expect($refundAudits)->toBe(2);

    // 8. Cross-tenant isolation returns 404.
    $otherOrg = Organization::factory()->create();
    $otherOwner = User::factory()->create();
    Membership::factory()->create([
        'user_id' => $otherOwner->id,
        'organization_id' => $otherOrg->id,
        'property_id' => null,
        'role' => Role::Owner,
    ]);

    $this->actingAs($otherOwner)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->getJson('/api/folio/payments/'.$depositId)
        ->assertNotFound();

    $this->actingAs($otherOwner)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->postJson('/api/folio/payments/'.$refundRequestId.'/approve')
        ->assertNotFound();

    $this->actingAs($otherOwner)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->postJson('/api/folio/reservations/'.$this->reservation->id.'/payments', [
            'amount_minor' => 100_000,
            'method' => 'cash',
            'idempotency_key' => 'cross-tenant-pay',
            'business_date' => '2026-11-10',
        ])
        ->assertNotFound();
});
