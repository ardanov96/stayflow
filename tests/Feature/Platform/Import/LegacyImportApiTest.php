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
use Illuminate\Http\UploadedFile;

/**
 * HTTP API tests for Legacy CSV data import (task P2-16).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->org = Organization::factory()->create();
    $this->owner = User::factory()->create();
    $this->frontDesk = User::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create(['organization_id' => $this->org->id]),
    );

    Membership::factory()->create([
        'user_id' => $this->owner->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Owner,
    ]);
    Membership::factory()->create([
        'user_id' => $this->frontDesk->id,
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'role' => Role::FrontDesk,
    ]);
});

it('forbids users without settings.manage from downloading templates or running imports', function (): void {
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->get('/api/platform/imports/templates/guests')
        ->assertForbidden();

    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/platform/imports/guests', [
            'property_id' => $this->property->id,
            'csv' => "first_name,last_name\nA,B\n",
        ])
        ->assertForbidden();
});

it('serves generic CSV templates, executes dry-run and uploaded CSV imports, and enforces cross-tenant isolation', function (): void {
    // 1. Download template.
    $template = $this->actingAs($this->owner)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->get('/api/platform/imports/templates/room_types')
        ->assertOk();

    expect((string) $template->getContent())->toContain('code,name,base_occupancy,max_adults');

    // 2. Dry-run uploaded CSV file.
    $csvContent = "code,name,base_occupancy,max_adults,max_children,total_units,status\nSUITE,Ocean Suite,2,4,2,3,active\n";
    $file = UploadedFile::fake()->createWithContent('room-types.csv', $csvContent);

    $this->actingAs($this->owner)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->post('/api/platform/imports/room_types', [
            'property_id' => $this->property->id,
            'dry_run' => true,
            'file' => $file,
        ])
        ->assertOk()
        ->assertJsonPath('dry_run', true)
        ->assertJsonPath('created_count', 1)
        ->assertJsonPath('error_count', 0);

    // 3. Live apply via uploaded CSV file.
    $file2 = UploadedFile::fake()->createWithContent('room-types.csv', $csvContent);

    $this->actingAs($this->owner)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->post('/api/platform/imports/room_types', [
            'property_id' => $this->property->id,
            'dry_run' => false,
            'file' => $file2,
        ])
        ->assertCreated()
        ->assertJsonPath('dry_run', false)
        ->assertJsonPath('created_count', 1);

    // 4. Cross-tenant property returns 404.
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
        ->postJson('/api/platform/imports/guests', [
            'property_id' => $this->property->id,
            'csv' => "first_name,last_name\nCross,Tenant\n",
        ])
        ->assertNotFound();
});
