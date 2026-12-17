<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Contracts;

use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingBoardDTO;
use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingTaskDTO;
use App\Modules\Housekeeping\Contracts\DTOs\OutOfOrderRangeDTO;
use App\Modules\Housekeeping\Domain\TaskPriority;
use App\Modules\Housekeeping\Domain\TaskStatus;
use App\Modules\Housekeeping\Domain\TaskType;
use DateTimeImmutable;

/**
 * Public service contract for the Housekeeping module (task P2-12).
 */
interface HousekeepingService
{
    public function board(
        int $propertyId,
        ?string $statusFilter = null,
        ?string $floorFilter = null,
        ?DateTimeImmutable $at = null,
    ): HousekeepingBoardDTO;

    public function updateRoomStatus(
        int $roomUnitId,
        RoomUnitStatus $status,
        ?int $actorId = null,
        ?DateTimeImmutable $at = null,
    ): void;

    /**
     * @return list<HousekeepingTaskDTO>
     */
    public function listTasks(
        int $propertyId,
        ?string $dueOn = null,
        ?string $status = null,
        ?int $assignedTo = null,
    ): array;

    public function createTask(
        int $roomUnitId,
        TaskType $type,
        string $dueOn,
        TaskPriority $priority = TaskPriority::Normal,
        ?int $assignedTo = null,
        ?string $notes = null,
        ?int $actorId = null,
    ): HousekeepingTaskDTO;

    public function assignTask(
        int $taskId,
        ?int $assignedTo,
        ?int $actorId = null,
    ): HousekeepingTaskDTO;

    public function transitionTask(
        int $taskId,
        TaskStatus $status,
        ?int $actorId = null,
    ): HousekeepingTaskDTO;

    public function markOutOfOrder(
        int $roomUnitId,
        string $startDate,
        string $endDate,
        string $reason,
        ?int $actorId = null,
        ?DateTimeImmutable $at = null,
    ): OutOfOrderRangeDTO;

    public function releaseOutOfOrder(
        int $rangeId,
        ?int $actorId = null,
        ?DateTimeImmutable $at = null,
    ): OutOfOrderRangeDTO;
}
