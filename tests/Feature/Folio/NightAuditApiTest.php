<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Membership;
use App\Modules\Platform\Infrastructure\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

/**
 * HTTP API tests for Night Audit and Business Date Close (task P2-13).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-10 23:30:00', 'Asia/Makassar'));

    $this->org = Organization::factory()->create();
    $this->housekeeping = User::factory()->create();
    $this->frontDesk = User::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create([
            'organization_id' => $this->org->id,
            'timezone' => 'Asia/Makassar',
            'currency' => 'IDR',
        ]),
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
});

it('forbids users without folio permissions from running or viewing night audit', function (): void {
    $this->actingAs($this->housekeeping)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/properties/'.$this->property->id.'/night-audit', [
            'business_date' => '2026-11-10',
        ])
        ->assertForbidden();

    $this->actingAs($this->housekeeping)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/properties/'.$this->property->id.'/night-audit')
        ->assertForbidden();

    $this->actingAs($this->housekeeping)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/properties/'.$this->property->id.'/business-date')
        ->assertForbidden();
});

it('runs night audit idempotently, exposes reports and business-date status, and enforces cross-tenant isolation via API', function (): void {
    // 1. Before close, current business date is property's local today (2026-11-10).
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/properties/'.$this->property->id.'/business-date')
        ->assertOk()
        ->assertJsonPath('current_business_date', '2026-11-10')
        ->assertJsonPath('last_closed_business_date', null)
        ->assertJsonPath('is_current_date_closed', false);

    // 2. First run returns 201 with already_closed = false.
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/properties/'.$this->property->id.'/night-audit', [
            'business_date' => '2026-11-10',
        ])
        ->assertCreated()
        ->assertJsonPath('business_date', '2026-11-10')
        ->assertJsonPath('next_business_date', '2026-11-11')
        ->assertJsonPath('already_closed', false);

    // 3. Second run returns 200 with already_closed = true (idempotent).
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/folio/properties/'.$this->property->id.'/night-audit', [
            'business_date' => '2026-11-10',
        ])
        ->assertOk()
        ->assertJsonPath('already_closed', true);

    // 4. Business date status advances to 2026-11-11.
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/properties/'.$this->property->id.'/business-date')
        ->assertOk()
        ->assertJsonPath('current_business_date', '2026-11-11')
        ->assertJsonPath('last_closed_business_date', '2026-11-10');

    // 5. List and show reports.
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/properties/'.$this->property->id.'/night-audit')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/folio/properties/'.$this->property->id.'/night-audit/2026-11-10')
        ->assertOk()
        ->assertJsonPath('business_date', '2026-11-10');

    // 6. Cross-tenant isolation returns 404.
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
        ->postJson('/api/folio/properties/'.$this->property->id.'/night-audit', [
            'business_date' => '2026-11-11',
        ])
        ->assertNotFound();

    $this->actingAs($otherOwner)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->getJson('/api/folio/properties/'.$this->property->id.'/night-audit/2026-11-10')
        ->assertNotFound();

    $this->actingAs($otherOwner)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->getJson('/api/folio/properties/'.$this->property->id.'/business-date')
        ->assertNotFound();
});
