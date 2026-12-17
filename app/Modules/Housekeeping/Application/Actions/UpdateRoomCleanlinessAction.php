<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Application\Actions;

use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Housekeeping\Contracts\HousekeepingRepository;
use App\Modules\Housekeeping\Domain\Exceptions\OutOfOrderConflictException;
use App\Modules\Housekeeping\Domain\Exceptions\RoomUnitNotFoundException;
use App\Modules\Housekeeping\Domain\OutOfOrderRangePolicy;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Support\Date\PropertyClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Update the cleanliness state of a physical room unit (dirty, clean, inspected) (task P2-12).
 *
 * Refuses direct transitions to `out_of_order` (must use {@see MarkRoomOutOfOrderAction}
 * so Inventory is blocked) and refuses overwriting a room covered by an active today-OOO range.
 */
final readonly class UpdateRoomCleanlinessAction
{
    public function __construct(
        private CatalogService $catalog,
        private HousekeepingRepository $repository,
        private PropertyClock $clock,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $roomUnitId,
        RoomUnitStatus $status,
        ?int $actorId = null,
        ?DateTimeImmutable $at = null,
    ): void {
        if ($status === RoomUnitStatus::OutOfOrder) {
            throw OutOfOrderConflictException::requiresOutOfOrderRange();
        }

        $unit = $this->catalog->getRoomUnit($roomUnitId);

        if ($unit === null || $unit->organizationId !== $organizationId) {
            throw RoomUnitNotFoundException::forId($roomUnitId);
        }

        $property = $this->catalog->getProperty($unit->propertyId);
        $today = $this->clock->today($property !== null ? $property->timezone : 'UTC', $at);

        foreach ($this->repository->listActiveOutOfOrderForRoomUnit($organizationId, $roomUnitId) as $range) {
            $policy = new OutOfOrderRangePolicy($range->startDate, $range->endDate, $range->reason);

            if ($policy->coversDate($today)) {
                throw OutOfOrderConflictException::activeOutOfOrderMustBeReleasedFirst($roomUnitId);
            }
        }

        DB::transaction(function () use ($organizationId, $unit, $status, $actorId): void {
            $previousStatus = $unit->status;

            $this->catalog->updateRoomState($unit->id, status: $status);

            $this->auditor->recordCustom(
                event: 'housekeeping.room_status.updated',
                change: SubjectChange::custom(
                    subjectId: $unit->id,
                    subjectType: 'room_unit',
                    metadata: [
                        'room_unit_id' => $unit->id,
                        'room_number' => $unit->number,
                        'previous_status' => $previousStatus,
                        'new_status' => $status->value,
                        'actor_id' => $actorId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $unit->propertyId),
            );
        });
    }
}
