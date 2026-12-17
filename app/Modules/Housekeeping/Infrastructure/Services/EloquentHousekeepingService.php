<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Infrastructure\Services;

use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Housekeeping\Application\Actions\AssignHousekeepingTaskAction;
use App\Modules\Housekeeping\Application\Actions\CreateHousekeepingTaskAction;
use App\Modules\Housekeeping\Application\Actions\GetHousekeepingBoardAction;
use App\Modules\Housekeeping\Application\Actions\MarkRoomOutOfOrderAction;
use App\Modules\Housekeeping\Application\Actions\ReleaseOutOfOrderAction;
use App\Modules\Housekeeping\Application\Actions\TransitionHousekeepingTaskAction;
use App\Modules\Housekeeping\Application\Actions\UpdateRoomCleanlinessAction;
use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingBoardDTO;
use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingTaskDTO;
use App\Modules\Housekeeping\Contracts\DTOs\OutOfOrderRangeDTO;
use App\Modules\Housekeeping\Contracts\HousekeepingRepository;
use App\Modules\Housekeeping\Contracts\HousekeepingService;
use App\Modules\Housekeeping\Domain\TaskPriority;
use App\Modules\Housekeeping\Domain\TaskStatus;
use App\Modules\Housekeeping\Domain\TaskType;
use App\Modules\Platform\Contracts\OrganizationContext;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Tenant-scoped Housekeeping service (task P2-12).
 */
final readonly class EloquentHousekeepingService implements HousekeepingService
{
    public function __construct(
        private GetHousekeepingBoardAction $getBoard,
        private UpdateRoomCleanlinessAction $updateRoomCleanliness,
        private CreateHousekeepingTaskAction $createTask,
        private AssignHousekeepingTaskAction $assignTask,
        private TransitionHousekeepingTaskAction $transitionTask,
        private MarkRoomOutOfOrderAction $markOutOfOrder,
        private ReleaseOutOfOrderAction $releaseOutOfOrder,
        private HousekeepingRepository $repository,
        private OrganizationContext $organizationContext,
    ) {}

    public function board(
        int $propertyId,
        ?string $statusFilter = null,
        ?string $floorFilter = null,
        ?DateTimeImmutable $at = null,
    ): HousekeepingBoardDTO {
        return $this->getBoard->execute(
            organizationId: $this->organizationId(),
            propertyId: $propertyId,
            statusFilter: $statusFilter,
            floorFilter: $floorFilter,
            at: $at,
        );
    }

    public function updateRoomStatus(
        int $roomUnitId,
        RoomUnitStatus $status,
        ?int $actorId = null,
        ?DateTimeImmutable $at = null,
    ): void {
        $this->updateRoomCleanliness->execute(
            organizationId: $this->organizationId(),
            roomUnitId: $roomUnitId,
            status: $status,
            actorId: $actorId,
            at: $at,
        );
    }

    /**
     * @return list<HousekeepingTaskDTO>
     */
    public function listTasks(
        int $propertyId,
        ?string $dueOn = null,
        ?string $status = null,
        ?int $assignedTo = null,
    ): array {
        return $this->repository->listTasksForProperty(
            organizationId: $this->organizationId(),
            propertyId: $propertyId,
            dueOn: $dueOn,
            status: $status,
            assignedTo: $assignedTo,
        );
    }

    public function createTask(
        int $roomUnitId,
        TaskType $type,
        string $dueOn,
        TaskPriority $priority = TaskPriority::Normal,
        ?int $assignedTo = null,
        ?string $notes = null,
        ?int $actorId = null,
    ): HousekeepingTaskDTO {
        return $this->createTask->execute(
            organizationId: $this->organizationId(),
            roomUnitId: $roomUnitId,
            type: $type,
            dueOn: $dueOn,
            priority: $priority,
            assignedTo: $assignedTo,
            notes: $notes,
            actorId: $actorId,
        );
    }

    public function assignTask(
        int $taskId,
        ?int $assignedTo,
        ?int $actorId = null,
    ): HousekeepingTaskDTO {
        return $this->assignTask->execute(
            organizationId: $this->organizationId(),
            taskId: $taskId,
            assignedTo: $assignedTo,
            actorId: $actorId,
        );
    }

    public function transitionTask(
        int $taskId,
        TaskStatus $status,
        ?int $actorId = null,
    ): HousekeepingTaskDTO {
        return $this->transitionTask->execute(
            organizationId: $this->organizationId(),
            taskId: $taskId,
            nextStatus: $status,
            actorId: $actorId,
        );
    }

    public function markOutOfOrder(
        int $roomUnitId,
        string $startDate,
        string $endDate,
        string $reason,
        ?int $actorId = null,
        ?DateTimeImmutable $at = null,
    ): OutOfOrderRangeDTO {
        return $this->markOutOfOrder->execute(
            organizationId: $this->organizationId(),
            roomUnitId: $roomUnitId,
            startDate: $startDate,
            endDate: $endDate,
            reason: $reason,
            actorId: $actorId,
            at: $at,
        );
    }

    public function releaseOutOfOrder(
        int $rangeId,
        ?int $actorId = null,
        ?DateTimeImmutable $at = null,
    ): OutOfOrderRangeDTO {
        return $this->releaseOutOfOrder->execute(
            organizationId: $this->organizationId(),
            rangeId: $rangeId,
            actorId: $actorId,
            at: $at,
        );
    }

    private function organizationId(): int
    {
        $organizationId = $this->organizationContext->current()?->organizationId;

        if ($organizationId === null) {
            throw new InvalidArgumentException(
                'A tenant context is required to work with housekeeping.'
            );
        }

        return $organizationId;
    }
}
