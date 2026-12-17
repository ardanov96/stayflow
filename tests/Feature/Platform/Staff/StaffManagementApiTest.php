<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Contracts\StaffManagementService;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Membership;
use App\Modules\Platform\Infrastructure\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * HTTP API tests for staff invitations, role assignment, and audit activity feed (task P2-15).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-10 10:00:00', 'UTC'));

    $this->org = Organization::factory()->create();
    $this->owner = User::factory()->create();
    $this->manager = User::factory()->create();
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
        'user_id' => $this->manager->id,
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'role' => Role::Manager,
    ]);
    Membership::factory()->create([
        'user_id' => $this->frontDesk->id,
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'role' => Role::FrontDesk,
    ]);
});

it('enforces RBAC on staff management and restricts activity feed to Owner (audit.read)', function (): void {
    // FrontDesk cannot list staff, invite, assign roles, or read activity feed.
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/platform/staff')
        ->assertForbidden();

    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/platform/staff/invitations', [
            'email' => 'new@example.test',
            'role' => 'housekeeping',
            'property_id' => $this->property->id,
        ])
        ->assertForbidden();

    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/platform/activity-feed')
        ->assertForbidden();

    // Manager lacks audit.read -> 403 on activity feed (per docs/RBAC.md).
    $this->actingAs($this->manager)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/platform/activity-feed')
        ->assertForbidden();
});

it('supports inviting, accepting, role changes, activity feed filtering, expiry refusal, and cross-tenant isolation via API', function (): void {
    Mail::fake();

    // 1. Owner invites new staff via API (token is never returned in response JSON).
    $invitationId = (int) $this->actingAs($this->owner)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/platform/staff/invitations', [
            'email' => 'komang@example.test',
            'role' => 'housekeeping',
            'property_id' => $this->property->id,
            'ttl_hours' => 12,
            'locale' => 'en',
        ])
        ->assertCreated()
        ->assertJsonPath('status', 'pending')
        ->assertJsonMissing(['token_hash'])
        ->json('id');

    $this->actingAs($this->owner)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/platform/staff/invitations')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // 2. Public acceptance with an expired token fails with 422.
    $issued = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => app(StaffManagementService::class)->invite(
            actor: $this->owner,
            email: 'expired-api@example.test',
            role: Role::FrontDesk,
            propertyId: $this->property->id,
            ttlHours: 1,
        ),
    );

    Carbon::setTestNow(Carbon::parse('2026-11-10 11:01:00', 'UTC'));

    $this->postJson('/api/platform/invitations/accept', [
        'token' => $issued->plainToken,
        'name' => 'Expired User',
        'password' => 'StrongPassword123!',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error', 'refused');

    // 3. Owner changes FrontDesk user's role to Revenue on property -> audited.
    $this->actingAs($this->owner)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/platform/staff/roles', [
            'user_id' => $this->frontDesk->id,
            'role' => 'revenue',
            'property_id' => $this->property->id,
        ])
        ->assertOk()
        ->assertJsonPath('assignments.0.role', 'revenue');

    // 4. Owner lists staff and inspects activity feed.
    $this->actingAs($this->owner)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/platform/staff?property_id='.$this->property->id)
        ->assertOk()
        ->assertJsonCount(3, 'data');

    $this->actingAs($this->owner)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/platform/activity-feed?event=member.role.changed')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.new_values.role', 'revenue');

    // 5. Cross-tenant isolation: another org's Owner cannot revoke this org's invitation or view its audit logs.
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
        ->deleteJson('/api/platform/staff/invitations/'.$invitationId)
        ->assertNotFound();

    $this->actingAs($otherOwner)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->getJson('/api/platform/activity-feed?event=member.role.changed')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    /** @var list<array<string, mixed>> $otherFeed */
    $otherFeed = $this->actingAs($otherOwner)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->getJson('/api/platform/activity-feed')
        ->assertOk()
        ->json('data');

    foreach ($otherFeed as $entry) {
        expect($entry['organization_id'])->toBe($otherOrg->id);
    }
});
