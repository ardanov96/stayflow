<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Catalog\Infrastructure\Models\RoomUnit;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Domain\Events\InventoryChanged;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Membership;
use App\Modules\Platform\Infrastructure\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

/**
 * HTTP API and Inertia board tests for Housekeeping (task P2-12).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-10 10:00:00', 'Asia/Makassar'));

    $this->org = Organization::factory()->create();
    $this->marketing = User::factory()->create();
    $this->frontDesk = User::factory()->create();
    $this->housekeeper = User::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create([
            'organization_id' => $this->org->id,
            'timezone' => 'Asia/Makassar',
        ]),
    );

    Membership::factory()->create([
        'user_id' => $this->marketing->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Marketing,
    ]);
    Membership::factory()->create([
        'user_id' => $this->frontDesk->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);
    Membership::factory()->create([
        'user_id' => $this->housekeeper->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Housekeeping,
    ]);

    $this->roomType = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'total_units' => 2,
            'base_occupancy' => 2,
        ]),
    );

    $this->roomUnit = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'number' => '201',
            'floor' => '2',
            'status' => RoomUnitStatus::Dirty,
            'is_active' => true,
        ]),
    );

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => app(InventoryService::class)->materializeDays($this->property->id, '2026-11-10', '2026-11-15'),
    );
});

it('enforces RBAC permissions on housekeeping read and manage endpoints', function (): void {
    // Marketing has neither housekeeping.read nor housekeeping.manage.
    $this->actingAs($this->marketing)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/housekeeping/properties/'.$this->property->id.'/board')
        ->assertForbidden();

    $this->actingAs($this->marketing)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->get('/housekeeping')
        ->assertForbidden();

    // FrontDesk can read board (200), but cannot mutate room status or mark OOO (403).
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/housekeeping/properties/'.$this->property->id.'/board')
        ->assertOk()
        ->assertJsonPath('summary.total', 1);

    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->patchJson('/api/housekeeping/room-units/'.$this->roomUnit->id.'/status', ['status' => 'clean'])
        ->assertForbidden();

    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/housekeeping/room-units/'.$this->roomUnit->id.'/out-of-order', [
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-11',
            'reason' => 'Painting',
        ])
        ->assertForbidden();
});

it('supports full housekeeping board, task, out-of-order API, Inertia page, and cross-tenant isolation', function (): void {
    /** @var list<InventoryChanged> $events */
    $events = [];
    Event::listen(InventoryChanged::class, function (InventoryChanged $event) use (&$events): void {
        $events[] = $event;
    });

    // 1. Mobile-friendly Inertia page renders for Housekeeping staff.
    $this->actingAs($this->housekeeper)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->withHeader('X-Property-Id', (string) $this->property->id)
        ->get('/housekeeping')
        ->assertOk();

    // 2. Direct out_of_order via status endpoint is refused with 422.
    $this->actingAs($this->housekeeper)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->patchJson('/api/housekeeping/room-units/'.$this->roomUnit->id.'/status', ['status' => 'out_of_order'])
        ->assertUnprocessable()
        ->assertJsonPath('error', 'refused');

    // 3. Create, assign, and complete a task.
    $taskId = (int) $this->actingAs($this->housekeeper)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/housekeeping/tasks', [
            'room_unit_id' => $this->roomUnit->id,
            'type' => 'checkout_clean',
            'due_on' => '2026-11-10',
            'priority' => 'high',
            'notes' => 'Sanitize balcony',
        ])
        ->assertCreated()
        ->assertJsonPath('status', 'pending')
        ->json('id');

    $this->actingAs($this->housekeeper)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->patchJson('/api/housekeeping/tasks/'.$taskId.'/assign', [
            'assigned_to' => $this->housekeeper->id,
        ])
        ->assertOk()
        ->assertJsonPath('assigned_to', $this->housekeeper->id);

    $this->actingAs($this->housekeeper)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->patchJson('/api/housekeeping/tasks/'.$taskId.'/status', ['status' => 'completed'])
        ->assertOk()
        ->assertJsonPath('status', 'completed');

    $this->actingAs($this->housekeeper)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/housekeeping/properties/'.$this->property->id.'/tasks?status=completed')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // 4. Mark out-of-order via API -> blocks inventory & emits InventoryChanged.
    $rangeId = (int) $this->actingAs($this->housekeeper)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/housekeeping/room-units/'.$this->roomUnit->id.'/out-of-order', [
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-11',
            'reason' => 'Aircon service',
        ])
        ->assertCreated()
        ->assertJsonPath('status', 'active')
        ->json('id');

    expect($events)->toHaveCount(1)
        ->and($events[0]->reason)->toBe('block');

    // 5. Release out-of-order via API -> restores inventory & emits InventoryChanged.
    $this->actingAs($this->housekeeper)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->deleteJson('/api/housekeeping/out-of-order/'.$rangeId)
        ->assertOk()
        ->assertJsonPath('status', 'released');

    expect($events)->toHaveCount(2)
        ->and($events[1]->reason)->toBe('unblock');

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
        ->getJson('/api/housekeeping/properties/'.$this->property->id.'/board')
        ->assertNotFound();

    $this->actingAs($otherOwner)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->postJson('/api/housekeeping/room-units/'.$this->roomUnit->id.'/out-of-order', [
            'start_date' => '2026-11-12',
            'end_date' => '2026-11-13',
            'reason' => 'Cross tenant attempt',
        ])
        ->assertNotFound();

    $this->actingAs($otherOwner)
        ->withHeader('X-Organization-Id', (string) $otherOrg->id)
        ->patchJson('/api/housekeeping/tasks/'.$taskId.'/assign', ['assigned_to' => $otherOwner->id])
        ->assertNotFound();
});
