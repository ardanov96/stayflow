<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Contracts;

use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingTaskDTO;
use App\Modules\Housekeeping\Contracts\DTOs\OutOfOrderRangeDTO;
use App\Modules\Housekeeping\Domain\TaskPriority;
use App\Modules\Housekeeping\Domain\TaskStatus;
use App\Modules\Housekeeping\Domain\TaskType;

/**
 * Persistence contract for housekeeping tasks and out-of-order ranges (task P2-12).
 */
interface HousekeepingRepository
{
    public function findTask(int $organizationId, int $taskId): ?HousekeepingTaskDTO;

    /**
     * @return list<HousekeepingTaskDTO>
     */
    public function listTasksForProperty(
        int $organizationId,
        int $propertyId,
        ?string $dueOn = null,
        ?string $status = null,
        ?int $assignedTo = null,
    ): array;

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
    ): HousekeepingTaskDTO;

    public function assignTask(int $organizationId, int $taskId, ?int $assignedTo): HousekeepingTaskDTO;

    public function transitionTask(int $organizationId, int $taskId, TaskStatus $status): HousekeepingTaskDTO;

    public function findOutOfOrder(int $organizationId, int $rangeId): ?OutOfOrderRangeDTO;

    /**
     * @return list<OutOfOrderRangeDTO>
     */
    public function listActiveOutOfOrderForProperty(int $organizationId, int $propertyId): array;

    /**
     * @return list<OutOfOrderRangeDTO>
     */
    public function listActiveOutOfOrderForRoomUnit(int $organizationId, int $roomUnitId): array;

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
    ): OutOfOrderRangeDTO;

    public function markOutOfOrderReleased(
        int $organizationId,
        int $rangeId,
        ?int $releasedBy = null,
    ): OutOfOrderRangeDTO;
}
