<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Application\Actions;

use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingTaskDTO;
use App\Modules\Housekeeping\Contracts\HousekeepingRepository;
use App\Modules\Housekeeping\Domain\Exceptions\HousekeepingTaskNotFoundException;
use App\Modules\Housekeeping\Domain\Exceptions\InvalidTaskTransitionException;
use App\Modules\Housekeeping\Domain\TaskStatus;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use Illuminate\Support\Facades\DB;

/**
 * Assign or unassign a housekeeping task to a staff member (task P2-12).
 */
final readonly class AssignHousekeepingTaskAction
{
    public function __construct(
        private HousekeepingRepository $repository,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $taskId,
        ?int $assignedTo,
        ?int $actorId = null,
    ): HousekeepingTaskDTO {
        $existing = $this->repository->findTask($organizationId, $taskId);

        if ($existing === null) {
            throw HousekeepingTaskNotFoundException::forId($taskId);
        }

        $currentStatus = TaskStatus::from($existing->status);

        if ($currentStatus->isTerminal()) {
            throw InvalidTaskTransitionException::cannotAssignTerminalTask($taskId, $existing->status);
        }

        return DB::transaction(function () use ($organizationId, $existing, $assignedTo, $actorId): HousekeepingTaskDTO {
            $updated = $this->repository->assignTask($organizationId, $existing->id, $assignedTo);

            $this->auditor->recordCustom(
                event: 'housekeeping.task.assigned',
                change: SubjectChange::custom(
                    subjectId: $updated->id,
                    subjectType: 'housekeeping_task',
                    metadata: [
                        'room_unit_id' => $updated->roomUnitId,
                        'previous_assigned_to' => $existing->assignedTo,
                        'assigned_to' => $assignedTo,
                        'actor_id' => $actorId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $updated->propertyId),
            );

            return $updated;
        });
    }
}
