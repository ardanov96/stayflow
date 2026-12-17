<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Catalog\Infrastructure\Models\RoomUnit;
use App\Modules\Housekeeping\Contracts\HousekeepingService;
use App\Modules\Housekeeping\Domain\Exceptions\InvalidTaskTransitionException;
use App\Modules\Housekeeping\Domain\Exceptions\OutOfOrderConflictException;
use App\Modules\Housekeeping\Domain\TaskPriority;
use App\Modules\Housekeeping\Domain\TaskStatus;
use App\Modules\Housekeeping\Domain\TaskType;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Domain\Events\InventoryChanged;
use App\Modules\Inventory\Domain\Exceptions\InsufficientInventoryException;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Feature tests for Housekeeping room states, tasks, assignment, and out-of-order
 * inventory blocking (task P2-12).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-10 10:00:00', 'Asia/Makassar'));

    $this->org = Organization::factory()->create();
    $this->staff = User::factory()->create();
    $this->attendant = User::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create([
            'organization_id' => $this->org->id,
            'timezone' => 'Asia/Makassar',
        ]),
    );

    $this->roomType = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'name' => 'Deluxe Pool Villa',
            'total_units' => 2,
            'base_occupancy' => 2,
        ]),
    );

    $this->room101 = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'number' => '101',
            'floor' => '1',
            'status' => RoomUnitStatus::Dirty,
            'is_active' => true,
        ]),
    );

    $this->room102 = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'number' => '102',
            'floor' => '1',
            'status' => RoomUnitStatus::Clean,
            'is_active' => true,
        ]),
    );

    $this->inventory = app(InventoryService::class);
    $this->housekeeping = app(HousekeepingService::class);

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->inventory->materializeDays($this->property->id, '2026-11-10', '2026-11-15'),
    );
});

it('marks a room out-of-order, blocks inventory across the range, emits InventoryChanged, and restores on release', function (): void {
    /** @var list<InventoryChanged> $published */
    $published = [];
    Event::listen(InventoryChanged::class, function (InventoryChanged $event) use (&$published): void {
        $published[] = $event;
    });

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function () use (&$published): void {
            $range = $this->housekeeping->markOutOfOrder(
                roomUnitId: $this->room101->id,
                startDate: '2026-11-10',
                endDate: '2026-11-12',
                reason: 'Bathroom waterproofing repair',
                actorId: $this->staff->id,
            );

            expect($range->status)->toBe('active')
                ->and($range->inventoryBlockId)->not->toBeNull()
                ->and($range->roomUnitId)->toBe($this->room101->id);

            // Inventory availability dropped from 2 -> 1 (blocked = 1) on 10, 11, 12; untouched on 13.
            $days = $this->inventory->getAvailability($this->property->id, $this->roomType->id, '2026-11-10', '2026-11-13');
            expect($days)->toHaveCount(4)
                ->and($days[0]->blockedUnits)->toBe(1)
                ->and($days[0]->availableUnits)->toBe(1)
                ->and($days[1]->blockedUnits)->toBe(1)
                ->and($days[2]->blockedUnits)->toBe(1)
                ->and($days[3]->blockedUnits)->toBe(0)
                ->and($days[3]->availableUnits)->toBe(2);

            // Room status became out_of_order because range covers today (2026-11-10).
            $board = $this->housekeeping->board($this->property->id);
            expect($board->summary['out_of_order'])->toBe(1)
                ->and($board->rooms[0]->status)->toBe('out_of_order');

            // InventoryChanged was dispatched after commit with reason = 'block'.
            expect($published)->toHaveCount(1)
                ->and($published[0]->organizationId)->toBe($this->org->id)
                ->and($published[0]->propertyId)->toBe($this->property->id)
                ->and($published[0]->roomTypeIds)->toBe([$this->roomType->id])
                ->and($published[0]->startDate)->toBe('2026-11-10')
                ->and($published[0]->endDate)->toBe('2026-11-12')
                ->and($published[0]->reason)->toBe('block');

            // Overlapping OOO range for the same room is refused.
            expect(fn () => $this->housekeeping->markOutOfOrder(
                roomUnitId: $this->room101->id,
                startDate: '2026-11-12',
                endDate: '2026-11-14',
                reason: 'Second repair',
                actorId: $this->staff->id,
            ))->toThrow(OutOfOrderConflictException::class);

            // Cannot manually override cleanliness while today is covered by active OOO.
            expect(fn () => $this->housekeeping->updateRoomStatus(
                roomUnitId: $this->room101->id,
                status: RoomUnitStatus::Clean,
                actorId: $this->staff->id,
            ))->toThrow(OutOfOrderConflictException::class);

            // Releasing OOO restores inventory, emits InventoryChanged (unblock), and returns room to dirty.
            $released = $this->housekeeping->releaseOutOfOrder($range->id, $this->staff->id);

            expect($released->status)->toBe('released')
                ->and($released->releasedBy)->toBe($this->staff->id);

            $daysAfter = $this->inventory->getAvailability($this->property->id, $this->roomType->id, '2026-11-10', '2026-11-12');
            expect($daysAfter[0]->blockedUnits)->toBe(0)
                ->and($daysAfter[0]->availableUnits)->toBe(2)
                ->and($published)->toHaveCount(2)
                ->and($published[1]->reason)->toBe('unblock');

            $boardAfter = $this->housekeeping->board($this->property->id);
            expect($boardAfter->summary['out_of_order'])->toBe(0)
                ->and($boardAfter->rooms[0]->status)->toBe('dirty');
        },
    );
});

it('rolls back out-of-order range and does not emit InventoryChanged when inventory is unavailable', function (): void {
    /** @var list<InventoryChanged> $published */
    $published = [];
    Event::listen(InventoryChanged::class, function (InventoryChanged $event) use (&$published): void {
        $published[] = $event;
    });

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function () use (&$published): void {
            // Exhaust both available units first via InventoryService.
            $this->inventory->block(
                propertyId: $this->property->id,
                roomTypeId: $this->roomType->id,
                startDate: '2026-11-10',
                endDate: '2026-11-10',
                units: 2,
                reason: 'Full renovation',
                userId: $this->staff->id,
            );

            $published = [];

            expect(fn () => $this->housekeeping->markOutOfOrder(
                roomUnitId: $this->room101->id,
                startDate: '2026-11-10',
                endDate: '2026-11-10',
                reason: 'Broken lock',
                actorId: $this->staff->id,
            ))->toThrow(InsufficientInventoryException::class);

            // Transaction rolled back: zero OOO rows written and zero InventoryChanged emitted.
            expect(DB::table('room_out_of_order_ranges')->count())->toBe(0)
                ->and($published)->toHaveCount(0);
        },
    );
});

it('manages room cleanliness states, tasks, assignment, completion propagation, and audit trail', function (): void {
    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function (): void {
            // Direct out_of_order status without an inventory-blocking range is refused.
            expect(fn () => $this->housekeeping->updateRoomStatus(
                roomUnitId: $this->room101->id,
                status: RoomUnitStatus::OutOfOrder,
                actorId: $this->staff->id,
            ))->toThrow(OutOfOrderConflictException::class);

            // Create and assign a checkout cleaning task for dirty room 101.
            $task = $this->housekeeping->createTask(
                roomUnitId: $this->room101->id,
                type: TaskType::CheckoutClean,
                dueOn: '2026-11-10',
                priority: TaskPriority::High,
                assignedTo: null,
                notes: 'VIP arrival at 14:00',
                actorId: $this->staff->id,
            );

            expect($task->status)->toBe('pending')
                ->and($task->assignedTo)->toBeNull();

            $assigned = $this->housekeeping->assignTask($task->id, $this->attendant->id, $this->staff->id);
            expect($assigned->assignedTo)->toBe($this->attendant->id);

            $started = $this->housekeeping->transitionTask($task->id, TaskStatus::InProgress, $this->attendant->id);
            expect($started->status)->toBe('in_progress')
                ->and($started->startedAt)->not->toBeNull();

            // Completing CheckoutClean automatically marks room 101 as `clean`.
            $completed = $this->housekeeping->transitionTask($task->id, TaskStatus::Completed, $this->attendant->id);
            expect($completed->status)->toBe('completed')
                ->and($completed->completedAt)->not->toBeNull();

            $board = $this->housekeeping->board($this->property->id);
            expect($board->rooms[0]->status)->toBe('clean')
                ->and($board->summary['dirty'])->toBe(0)
                ->and($board->summary['clean'])->toBe(2);

            // Terminal task cannot be reassigned or transitioned again.
            expect(fn () => $this->housekeeping->assignTask($task->id, $this->staff->id, $this->staff->id))
                ->toThrow(InvalidTaskTransitionException::class)
                ->and(fn () => $this->housekeeping->transitionTask($task->id, TaskStatus::InProgress, $this->staff->id))
                ->toThrow(InvalidTaskTransitionException::class);

            // Manual inspection update works and is audited.
            $this->housekeeping->updateRoomStatus($this->room101->id, RoomUnitStatus::Inspected, $this->staff->id);
            expect($this->housekeeping->board($this->property->id)->summary['inspected'])->toBe(1);

            $events = DB::table('audit_logs')
                ->where('organization_id', $this->org->id)
                ->pluck('event')
                ->all();

            expect($events)->toContain(
                'housekeeping.task.created',
                'housekeeping.task.assigned',
                'housekeeping.task.transitioned',
                'housekeeping.room_status.updated',
            );
        },
    );
});
