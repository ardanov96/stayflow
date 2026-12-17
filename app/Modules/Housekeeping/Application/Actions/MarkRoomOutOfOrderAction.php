<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Application\Actions;

use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Housekeeping\Contracts\DTOs\OutOfOrderRangeDTO;
use App\Modules\Housekeeping\Contracts\HousekeepingRepository;
use App\Modules\Housekeeping\Contracts\RoomInventoryBlocker;
use App\Modules\Housekeeping\Domain\Exceptions\OutOfOrderConflictException;
use App\Modules\Housekeeping\Domain\Exceptions\RoomUnitNotFoundException;
use App\Modules\Housekeeping\Domain\OutOfOrderRangePolicy;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Support\Date\PropertyClock;
use App\Support\Date\StayDate;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Mark a physical room unit out-of-order for an inclusive date range (task P2-12).
 *
 * Atomically:
 *  1. Rejects overlapping active out-of-order ranges on the same room unit.
 *  2. Blocks 1 unit of the room's RoomType through {@see RoomInventoryBlocker}
 *     (which calls InventoryService::block() and emits InventoryChanged after commit).
 *  3. Persists the out-of-order range linked to the created inventory_block_id.
 *  4. Sets the room unit status to `out_of_order` when the range covers the property's today.
 *  5. Records an audit log entry.
 */
final readonly class MarkRoomOutOfOrderAction
{
    public function __construct(
        private CatalogService $catalog,
        private HousekeepingRepository $repository,
        private RoomInventoryBlocker $inventoryBlocker,
        private PropertyClock $clock,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $roomUnitId,
        string $startDate,
        string $endDate,
        string $reason,
        ?int $actorId = null,
        ?DateTimeImmutable $at = null,
    ): OutOfOrderRangeDTO {
        $policy = new OutOfOrderRangePolicy($startDate, $endDate, $reason);

        $unit = $this->catalog->getRoomUnit($roomUnitId);

        if ($unit === null || $unit->organizationId !== $organizationId) {
            throw RoomUnitNotFoundException::forId($roomUnitId);
        }

        $property = $this->catalog->getProperty($unit->propertyId);
        $today = $this->clock->today($property !== null ? $property->timezone : 'UTC', $at);

        return DB::transaction(function () use ($organizationId, $unit, $policy, $today, $actorId): OutOfOrderRangeDTO {
            foreach ($this->repository->listActiveOutOfOrderForRoomUnit($organizationId, $unit->id) as $existing) {
                $existingStart = StayDate::fromString($existing->startDate);
                $existingEnd = StayDate::fromString($existing->endDate);

                if ($policy->overlaps($existingStart, $existingEnd)) {
                    throw OutOfOrderConflictException::overlappingRange(
                        $unit->id,
                        $policy->startDate->toString(),
                        $policy->endDate->toString(),
                    );
                }
            }

            $blockId = $this->inventoryBlocker->blockOutOfOrder(
                propertyId: $unit->propertyId,
                roomTypeId: $unit->roomTypeId,
                startDate: $policy->startDate->toString(),
                endDate: $policy->endDate->toString(),
                reason: 'OOO Room '.$unit->number.': '.$policy->reason,
                userId: $actorId,
            );

            $range = $this->repository->createOutOfOrder(
                organizationId: $organizationId,
                propertyId: $unit->propertyId,
                roomUnitId: $unit->id,
                roomTypeId: $unit->roomTypeId,
                inventoryBlockId: $blockId,
                startDate: $policy->startDate->toString(),
                endDate: $policy->endDate->toString(),
                reason: $policy->reason,
                createdBy: $actorId,
            );

            if ($policy->coversDate($today)) {
                $this->catalog->updateRoomState($unit->id, status: RoomUnitStatus::OutOfOrder);
            }

            $this->auditor->recordCustom(
                event: 'housekeeping.out_of_order.created',
                change: SubjectChange::custom(
                    subjectId: $range->id,
                    subjectType: 'room_out_of_order_range',
                    metadata: [
                        'room_unit_id' => $unit->id,
                        'room_type_id' => $unit->roomTypeId,
                        'inventory_block_id' => $blockId,
                        'start_date' => $policy->startDate->toString(),
                        'end_date' => $policy->endDate->toString(),
                        'reason' => $policy->reason,
                        'actor_id' => $actorId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $unit->propertyId),
            );

            return $range;
        });
    }
}
