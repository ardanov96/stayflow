<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Guests\Infrastructure\Models\Guest;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Membership;
use App\Modules\Platform\Infrastructure\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * HTTP API tests for Reporting endpoints, RBAC, CSV export, validation, and tenancy (task P2-14).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->org = Organization::factory()->create();
    $this->otherOrg = Organization::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Sanur Beach Resort',
            'currency' => 'IDR',
            'timezone' => 'Asia/Makassar',
        ]),
    );

    $this->frontDesk = User::factory()->create();
    $this->housekeeping = User::factory()->create();
    $this->revenue = User::factory()->create();
    $this->otherOwner = User::factory()->create();

    Membership::factory()->create([
        'user_id' => $this->frontDesk->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);
    Membership::factory()->create([
        'user_id' => $this->housekeeping->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Housekeeping,
    ]);
    Membership::factory()->create([
        'user_id' => $this->revenue->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Revenue,
    ]);
    Membership::factory()->create([
        'user_id' => $this->otherOwner->id,
        'organization_id' => $this->otherOrg->id,
        'property_id' => null,
        'role' => Role::Owner,
    ]);
});

it('forbids roles without reports.read permission from accessing reporting endpoints', function (): void {
    $endpoints = [
        '/api/reporting/properties/'.$this->property->id.'/kpi?start_date=2026-11-10&end_date=2026-11-11',
        '/api/reporting/properties/'.$this->property->id.'/revenue?start_date=2026-11-10&end_date=2026-11-11',
        '/api/reporting/properties/'.$this->property->id.'/arrivals?start_date=2026-11-10&end_date=2026-11-11',
        '/api/reporting/properties/'.$this->property->id.'/departures?start_date=2026-11-10&end_date=2026-11-11',
        '/api/reporting/properties/'.$this->property->id.'/in-house?business_date=2026-11-10',
        '/api/reporting/properties/'.$this->property->id.'/cancellations?start_date=2026-11-10&end_date=2026-11-11',
    ];

    foreach ([$this->frontDesk, $this->housekeeping] as $unauthorizedUser) {
        foreach ($endpoints as $url) {
            $this->actingAs($unauthorizedUser)
                ->withHeader('X-Organization-Id', (string) $this->org->id)
                ->getJson($url)
                ->assertForbidden();
        }
    }
});

it('serves JSON and sanitized CSV downloads for all reporting endpoints to authorized roles', function (): void {
    // Seed one arrival with a formula-injection payload in the guest name
    $guest = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Guest::query()->create([
            'organization_id' => $this->org->id,
            'first_name' => '=CMD|calc',
            'last_name' => 'Guest',
        ]),
    );

    DB::table('reservations')->insert([
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'code' => 'SF-CSV-1',
        'status' => 'confirmed',
        'source' => 'direct',
        'guest_id' => $guest->id,
        'arrival' => '2026-11-10',
        'departure' => '2026-11-12',
        'adults' => 2,
        'children' => 0,
        'total_minor' => 2_000_000,
        'currency' => 'IDR',
        'created_at' => '2026-11-10 10:00:00',
        'updated_at' => '2026-11-10 10:00:00',
    ]);

    // JSON KPI
    $this->actingAs($this->revenue)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reporting/properties/'.$this->property->id.'/kpi?start_date=2026-11-10&end_date=2026-11-11')
        ->assertOk()
        ->assertJsonPath('property_id', $this->property->id)
        ->assertJsonPath('currency', 'IDR')
        ->assertJsonCount(2, 'daily');

    // CSV KPI via query param
    $kpiCsv = $this->actingAs($this->revenue)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->get('/api/reporting/properties/'.$this->property->id.'/kpi?start_date=2026-11-10&end_date=2026-11-11&format=csv')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    expect($kpiCsv->getContent())->toContain('date,currency,available_room_nights')
        ->and($kpiCsv->getContent())->toContain('TOTAL,IDR,');

    // CSV Arrivals via Accept header with formula injection neutralized
    $arrivalsCsv = $this->actingAs($this->revenue)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('Accept', 'text/csv')
        ->get('/api/reporting/properties/'.$this->property->id.'/arrivals?start_date=2026-11-10&end_date=2026-11-10')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    expect($arrivalsCsv->getContent())->toContain('SF-CSV-1')
        ->and($arrivalsCsv->getContent())->toContain("'=CMD|calc Guest");

    // JSON Revenue, Departures, In-House, Cancellations
    $this->actingAs($this->revenue)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reporting/properties/'.$this->property->id.'/revenue?start_date=2026-11-10&end_date=2026-11-11')
        ->assertOk()
        ->assertJsonPath('totals.currency', 'IDR');

    $this->actingAs($this->revenue)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reporting/properties/'.$this->property->id.'/departures?start_date=2026-11-10&end_date=2026-11-12')
        ->assertOk()
        ->assertJsonPath('count', 1);

    $this->actingAs($this->revenue)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reporting/properties/'.$this->property->id.'/in-house?business_date=2026-11-10')
        ->assertOk()
        ->assertJsonPath('report_type', 'in_house');

    $this->actingAs($this->revenue)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reporting/properties/'.$this->property->id.'/cancellations?start_date=2026-11-10&end_date=2026-11-11')
        ->assertOk()
        ->assertJsonPath('count', 0);
});

it('validates date parameters and enforces cross-tenant isolation', function (): void {
    // Inverted range -> 422
    $this->actingAs($this->revenue)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reporting/properties/'.$this->property->id.'/kpi?start_date=2026-11-12&end_date=2026-11-10')
        ->assertUnprocessable();

    // Oversized range (> 366 days) -> 422
    $this->actingAs($this->revenue)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reporting/properties/'.$this->property->id.'/kpi?start_date=2026-01-01&end_date=2027-02-01')
        ->assertUnprocessable();

    // Cross-tenant property access -> 404
    $this->actingAs($this->otherOwner)
        ->withHeader('X-Organization-Id', (string) $this->otherOrg->id)
        ->getJson('/api/reporting/properties/'.$this->property->id.'/kpi?start_date=2026-11-10&end_date=2026-11-11')
        ->assertNotFound();
});
