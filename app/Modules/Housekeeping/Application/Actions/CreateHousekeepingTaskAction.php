<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Application\Actions;

use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingTaskDTO;
use App\Modules\Housekeeping\Contracts\HousekeepingRepository;
use App\Modules\Housekeeping\Domain\Exceptions\RoomUnitNotFoundException;
use App\Modules\Housekeeping\Domain\TaskPriority;
use App\Modules\Housekeeping\Domain\TaskType;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Support\Date\StayDate;
use Illuminate\Support\Facades\DB;

/**
 * Create a housekeeping task for a physical room unit (task P2-12).
 */
final readonly class CreateHousekeepingTaskAction
{
    public function __construct(
        private CatalogService $catalog,
        private HousekeepingRepository $repository,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $roomUnitId,
        TaskType $type,
        string $dueOn,
        TaskPriority $priority = TaskPriority::Normal,
        ?int $assignedTo = null,
        ?string $notes = null,
        ?int $actorId = null,
    ): HousekeepingTaskDTO {
        $unit = $this->catalog->getRoomUnit($roomUnitId);

        if ($unit === null || $unit->organizationId !== $organizationId) {
            throw RoomUnitNotFoundException::forId($roomUnitId);
        }

        $normalizedDueOn = StayDate::fromString($dueOn)->toString();

        return DB::transaction(function () use (
            $organizationId,
            $unit,
            $type,
            $priority,
            $normalizedDueOn,
            $assignedTo,
            $notes,
            $actorId,
        ): HousekeepingTaskDTO {
            $task = $this->repository->createTask(
                organizationId: $organizationId,
                propertyId: $unit->propertyId,
                roomUnitId: $unit->id,
                type: $type,
                priority: $priority,
                dueOn: $normalizedDueOn,
                assignedTo: $assignedTo,
                notes: $notes,
                createdBy: $actorId,
            );

            $this->auditor->recordCustom(
                event: 'housekeeping.task.created',
                change: SubjectChange::custom(
                    subjectId: $task->id,
                    subjectType: 'housekeeping_task',
                    metadata: [
                        'room_unit_id' => $unit->id,
                        'type' => $type->value,
                        'priority' => $priority->value,
                        'due_on' => $normalizedDueOn,
                        'assigned_to' => $assignedTo,
                        'actor_id' => $actorId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $unit->propertyId),
            );

            return $task;
        });
    }
}
