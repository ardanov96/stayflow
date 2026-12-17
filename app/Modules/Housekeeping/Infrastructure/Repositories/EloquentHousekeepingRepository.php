<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Infrastructure\Repositories;

use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingTaskDTO;
use App\Modules\Housekeeping\Contracts\DTOs\OutOfOrderRangeDTO;
use App\Modules\Housekeeping\Contracts\HousekeepingRepository;
use App\Modules\Housekeeping\Domain\Exceptions\HousekeepingTaskNotFoundException;
use App\Modules\Housekeeping\Domain\Exceptions\OutOfOrderNotFoundException;
use App\Modules\Housekeeping\Domain\OutOfOrderStatus;
use App\Modules\Housekeeping\Domain\TaskPriority;
use App\Modules\Housekeeping\Domain\TaskStatus;
use App\Modules\Housekeeping\Domain\TaskType;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Database repository for housekeeping tasks and out-of-order ranges (task P2-12).
 */
final class EloquentHousekeepingRepository implements HousekeepingRepository
{
    public function findTask(int $organizationId, int $taskId): ?HousekeepingTaskDTO
    {
        $row = DB::table('housekeeping_tasks')
            ->where('organization_id', $organizationId)
            ->where('id', $taskId)
            ->first();

        return $row === null ? null : $this->toTaskDto($row);
    }

    /**
     * @return list<HousekeepingTaskDTO>
     */
    public function listTasksForProperty(
        int $organizationId,
        int $propertyId,
        ?string $dueOn = null,
        ?string $status = null,
        ?int $assignedTo = null,
    ): array {
        $query = DB::table('housekeeping_tasks')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId);

        if ($dueOn !== null) {
            $query->where('due_on', $dueOn);
        }

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($assignedTo !== null) {
            $query->where('assigned_to', $assignedTo);
        }

        return $query
            ->orderBy('due_on')
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): HousekeepingTaskDTO => $this->toTaskDto($row))
            ->values()
            ->all();
    }

    public function createTask(
        int $organizationId,
        int $propertyId,
        int $roomUnitId,
        TaskType $type,
        TaskPriority $priority,
        string $dueOn,
        ?int $assignedTo = null,
        ?string $notes = null,
        ?int $createdBy = null,
    ): HousekeepingTaskDTO {
        $now = now();

        $id = DB::table('housekeeping_tasks')->insertGetId([
            'organization_id' => $organizationId,
            'property_id' => $propertyId,
            'room_unit_id' => $roomUnitId,
            'type' => $type->value,
            'status' => TaskStatus::Pending->value,
            'priority' => $priority->value,
            'assigned_to' => $assignedTo,
            'due_on' => $dueOn,
            'notes' => $notes,
            'started_at' => null,
            'completed_at' => null,
            'created_by' => $createdBy,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->findTask($organizationId, (int) $id)
            ?? throw new RuntimeException('The housekeeping task could not be read back.');
    }

    public function assignTask(int $organizationId, int $taskId, ?int $assignedTo): HousekeepingTaskDTO
    {
        $updated = DB::table('housekeeping_tasks')
            ->where('organization_id', $organizationId)
            ->where('id', $taskId)
            ->update([
                'assigned_to' => $assignedTo,
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            throw HousekeepingTaskNotFoundException::forId($taskId);
        }

        return $this->findTask($organizationId, $taskId)
            ?? throw HousekeepingTaskNotFoundException::forId($taskId);
    }

    public function transitionTask(int $organizationId, int $taskId, TaskStatus $status): HousekeepingTaskDTO
    {
        $now = now();
        $values = [
            'status' => $status->value,
            'updated_at' => $now,
        ];

        if ($status === TaskStatus::InProgress) {
            $values['started_at'] = $now;
        }

        if ($status === TaskStatus::Completed) {
            $values['completed_at'] = $now;
        }

        $updated = DB::table('housekeeping_tasks')
            ->where('organization_id', $organizationId)
            ->where('id', $taskId)
            ->update($values);

        if ($updated === 0) {
            throw HousekeepingTaskNotFoundException::forId($taskId);
        }

        return $this->findTask($organizationId, $taskId)
            ?? throw HousekeepingTaskNotFoundException::forId($taskId);
    }

    public function findOutOfOrder(int $organizationId, int $rangeId): ?OutOfOrderRangeDTO
    {
        $row = DB::table('room_out_of_order_ranges')
            ->where('organization_id', $organizationId)
            ->where('id', $rangeId)
            ->first();

        return $row === null ? null : $this->toOutOfOrderDto($row);
    }

    /**
     * @return list<OutOfOrderRangeDTO>
     */
    public function listActiveOutOfOrderForProperty(int $organizationId, int $propertyId): array
    {
        return DB::table('room_out_of_order_ranges')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->where('status', OutOfOrderStatus::Active->value)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): OutOfOrderRangeDTO => $this->toOutOfOrderDto($row))
            ->values()
            ->all();
    }

    /**
     * @return list<OutOfOrderRangeDTO>
     */
    public function listActiveOutOfOrderForRoomUnit(int $organizationId, int $roomUnitId): array
    {
        return DB::table('room_out_of_order_ranges')
            ->where('organization_id', $organizationId)
            ->where('room_unit_id', $roomUnitId)
            ->where('status', OutOfOrderStatus::Active->value)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): OutOfOrderRangeDTO => $this->toOutOfOrderDto($row))
            ->values()
            ->all();
    }

    public function createOutOfOrder(
        int $organizationId,
        int $propertyId,
        int $roomUnitId,
        int $roomTypeId,
        int $inventoryBlockId,
        string $startDate,
        string $endDate,
        string $reason,
        ?int $createdBy = null,
    ): OutOfOrderRangeDTO {
        $now = now();

        $id = DB::table('room_out_of_order_ranges')->insertGetId([
            'organization_id' => $organizationId,
            'property_id' => $propertyId,
            'room_unit_id' => $roomUnitId,
            'room_type_id' => $roomTypeId,
            'inventory_block_id' => $inventoryBlockId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'reason' => $reason,
            'status' => OutOfOrderStatus::Active->value,
            'created_by' => $createdBy,
            'released_by' => null,
            'released_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->findOutOfOrder($organizationId, (int) $id)
            ?? throw new RuntimeException('The out-of-order range could not be read back.');
    }

    public function markOutOfOrderReleased(
        int $organizationId,
        int $rangeId,
        ?int $releasedBy = null,
    ): OutOfOrderRangeDTO {
        $now = now();

        $updated = DB::table('room_out_of_order_ranges')
            ->where('organization_id', $organizationId)
            ->where('id', $rangeId)
            ->where('status', OutOfOrderStatus::Active->value)
            ->update([
                'status' => OutOfOrderStatus::Released->value,
                'released_by' => $releasedBy,
                'released_at' => $now,
                'updated_at' => $now,
            ]);

        if ($updated === 0) {
            throw OutOfOrderNotFoundException::forId($rangeId);
        }

        return $this->findOutOfOrder($organizationId, $rangeId)
            ?? throw OutOfOrderNotFoundException::forId($rangeId);
    }

    private function toTaskDto(object $row): HousekeepingTaskDTO
    {
        return new HousekeepingTaskDTO(
            id: (int) $row->id,
            organizationId: (int) $row->organization_id,
            propertyId: (int) $row->property_id,
            roomUnitId: (int) $row->room_unit_id,
            type: (string) $row->type,
            status: (string) $row->status,
            priority: (string) $row->priority,
            assignedTo: $row->assigned_to !== null ? (int) $row->assigned_to : null,
            dueOn: substr((string) $row->due_on, 0, 10),
            notes: $row->notes !== null ? (string) $row->notes : null,
            startedAt: $row->started_at !== null ? (string) $row->started_at : null,
            completedAt: $row->completed_at !== null ? (string) $row->completed_at : null,
            createdBy: $row->created_by !== null ? (int) $row->created_by : null,
            createdAt: (string) $row->created_at,
        );
    }

    private function toOutOfOrderDto(object $row): OutOfOrderRangeDTO
    {
        return new OutOfOrderRangeDTO(
            id: (int) $row->id,
            organizationId: (int) $row->organization_id,
            propertyId: (int) $row->property_id,
            roomUnitId: (int) $row->room_unit_id,
            roomTypeId: (int) $row->room_type_id,
            inventoryBlockId: $row->inventory_block_id !== null ? (int) $row->inventory_block_id : null,
            startDate: substr((string) $row->start_date, 0, 10),
            endDate: substr((string) $row->end_date, 0, 10),
            reason: (string) $row->reason,
            status: (string) $row->status,
            createdBy: $row->created_by !== null ? (int) $row->created_by : null,
            releasedBy: $row->released_by !== null ? (int) $row->released_by : null,
            releasedAt: $row->released_at !== null ? (string) $row->released_at : null,
            createdAt: (string) $row->created_at,
        );
    }
}
