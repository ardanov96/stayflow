<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Application\Actions;

use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Housekeeping\Contracts\DTOs\OutOfOrderRangeDTO;
use App\Modules\Housekeeping\Contracts\HousekeepingRepository;
use App\Modules\Housekeeping\Contracts\RoomInventoryBlocker;
use App\Modules\Housekeeping\Domain\Exceptions\OutOfOrderConflictException;
use App\Modules\Housekeeping\Domain\Exceptions\OutOfOrderNotFoundException;
use App\Modules\Housekeeping\Domain\OutOfOrderRangePolicy;
use App\Modules\Housekeeping\Domain\OutOfOrderStatus;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Support\Date\PropertyClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Release an active out-of-order range, unblocking the associated Inventory block
 * (which emits InventoryChanged after commit) and returning the room to `dirty`
 * so housekeeping cleans/inspects it before sale (task P2-12).
 */
final readonly class ReleaseOutOfOrderAction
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
        int $rangeId,
        ?int $actorId = null,
        ?DateTimeImmutable $at = null,
    ): OutOfOrderRangeDTO {
        $existing = $this->repository->findOutOfOrder($organizationId, $rangeId);

        if ($existing === null) {
            throw OutOfOrderNotFoundException::forId($rangeId);
        }

        if ($existing->status !== OutOfOrderStatus::Active->value) {
            throw OutOfOrderConflictException::alreadyReleased($rangeId);
        }

        $property = $this->catalog->getProperty($existing->propertyId);
        $today = $this->clock->today($property !== null ? $property->timezone : 'UTC', $at);

        return DB::transaction(function () use ($organizationId, $existing, $today, $actorId): OutOfOrderRangeDTO {
            if ($existing->inventoryBlockId !== null) {
                $this->inventoryBlocker->unblockOutOfOrder($existing->inventoryBlockId, $actorId);
            }

            $released = $this->repository->markOutOfOrderReleased(
                organizationId: $organizationId,
                rangeId: $existing->id,
                releasedBy: $actorId,
            );

            $stillOutOfOrderToday = false;
            foreach ($this->repository->listActiveOutOfOrderForRoomUnit($organizationId, $existing->roomUnitId) as $other) {
                $policy = new OutOfOrderRangePolicy($other->startDate, $other->endDate, $other->reason);
                if ($policy->coversDate($today)) {
                    $stillOutOfOrderToday = true;
                    break;
                }
            }

            if (! $stillOutOfOrderToday) {
                $unit = $this->catalog->getRoomUnit($existing->roomUnitId);
                if ($unit !== null && $unit->status === RoomUnitStatus::OutOfOrder->value) {
                    $this->catalog->updateRoomState($unit->id, status: RoomUnitStatus::Dirty);
                }
            }

            $this->auditor->recordCustom(
                event: 'housekeeping.out_of_order.released',
                change: SubjectChange::custom(
                    subjectId: $released->id,
                    subjectType: 'room_out_of_order_range',
                    metadata: [
                        'room_unit_id' => $released->roomUnitId,
                        'inventory_block_id' => $released->inventoryBlockId,
                        'start_date' => $released->startDate,
                        'end_date' => $released->endDate,
                        'actor_id' => $actorId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $released->propertyId),
            );

            return $released;
        });
    }
}
