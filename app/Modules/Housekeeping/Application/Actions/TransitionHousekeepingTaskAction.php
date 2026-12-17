<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Application\Actions;

use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingTaskDTO;
use App\Modules\Housekeeping\Contracts\HousekeepingRepository;
use App\Modules\Housekeeping\Domain\Exceptions\HousekeepingTaskNotFoundException;
use App\Modules\Housekeeping\Domain\Exceptions\InvalidTaskTransitionException;
use App\Modules\Housekeeping\Domain\TaskStatus;
use App\Modules\Housekeeping\Domain\TaskType;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use Illuminate\Support\Facades\DB;

/**
 * Transition a housekeeping task along its state machine and propagate room
 * cleanliness on completion when applicable (task P2-12).
 */
final readonly class TransitionHousekeepingTaskAction
{
    public function __construct(
        private HousekeepingRepository $repository,
        private CatalogService $catalog,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $taskId,
        TaskStatus $nextStatus,
        ?int $actorId = null,
    ): HousekeepingTaskDTO {
        $existing = $this->repository->findTask($organizationId, $taskId);

        if ($existing === null) {
            throw HousekeepingTaskNotFoundException::forId($taskId);
        }

        $currentStatus = TaskStatus::from($existing->status);

        if (! $currentStatus->canTransitionTo($nextStatus)) {
            throw InvalidTaskTransitionException::between($existing->status, $nextStatus->value);
        }

        return DB::transaction(function () use ($organizationId, $existing, $nextStatus, $actorId): HousekeepingTaskDTO {
            $updated = $this->repository->transitionTask($organizationId, $existing->id, $nextStatus);

            if ($nextStatus === TaskStatus::Completed) {
                $targetStatus = TaskType::from($existing->type)->roomStatusOnCompletion();

                if ($targetStatus !== null) {
                    $unit = $this->catalog->getRoomUnit($existing->roomUnitId);

                    if ($unit !== null && $unit->status !== RoomUnitStatus::OutOfOrder->value) {
                        $this->catalog->updateRoomState($unit->id, status: $targetStatus);
                    }
                }
            }

            $this->auditor->recordCustom(
                event: 'housekeeping.task.transitioned',
                change: SubjectChange::custom(
                    subjectId: $updated->id,
                    subjectType: 'housekeeping_task',
                    metadata: [
                        'room_unit_id' => $updated->roomUnitId,
                        'previous_status' => $existing->status,
                        'new_status' => $nextStatus->value,
                        'actor_id' => $actorId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $updated->propertyId),
            );

            return $updated;
        });
    }
}
