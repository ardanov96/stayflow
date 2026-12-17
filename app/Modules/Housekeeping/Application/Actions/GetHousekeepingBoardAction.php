<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Application\Actions;

use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Catalog\Domain\Room\OccupancyState;
use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingBoardDTO;
use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingBoardRoomDTO;
use App\Modules\Housekeeping\Contracts\DTOs\HousekeepingTaskDTO;
use App\Modules\Housekeeping\Contracts\DTOs\OutOfOrderRangeDTO;
use App\Modules\Housekeeping\Contracts\HousekeepingRepository;
use App\Modules\Housekeeping\Domain\TaskStatus;
use App\Support\Date\PropertyClock;
use DateTimeImmutable;
use RuntimeException;

/**
 * Assemble the operational housekeeping board for a property (task P2-12).
 */
final readonly class GetHousekeepingBoardAction
{
    public function __construct(
        private CatalogService $catalog,
        private HousekeepingRepository $repository,
        private PropertyClock $clock,
    ) {}

    public function execute(
        int $organizationId,
        int $propertyId,
        ?string $statusFilter = null,
        ?string $floorFilter = null,
        ?DateTimeImmutable $at = null,
    ): HousekeepingBoardDTO {
        $property = $this->catalog->getProperty($propertyId);

        if ($property === null || $property->organizationId !== $organizationId) {
            throw new RuntimeException("Property {$propertyId} was not found.");
        }

        $businessDate = $this->clock->today($property->timezone, $at)->toString();

        $roomTypeNames = [];
        foreach ($this->catalog->getRoomTypesForProperty($propertyId) as $roomType) {
            $roomTypeNames[$roomType->id] = $roomType->name;
        }

        $units = $this->catalog->getRoomUnitsForProperty($propertyId);
        $tasks = $this->repository->listTasksForProperty($organizationId, $propertyId);
        $oooRanges = $this->repository->listActiveOutOfOrderForProperty($organizationId, $propertyId);

        /** @var array<int, list<HousekeepingTaskDTO>> $tasksByRoom */
        $tasksByRoom = [];
        $openTaskCount = 0;

        foreach ($tasks as $task) {
            $taskStatus = TaskStatus::from($task->status);
            if (! $taskStatus->isTerminal()) {
                $openTaskCount++;
                $tasksByRoom[$task->roomUnitId][] = $task;
            }
        }

        /** @var array<int, list<OutOfOrderRangeDTO>> $oooByRoom */
        $oooByRoom = [];
        foreach ($oooRanges as $range) {
            $oooByRoom[$range->roomUnitId][] = $range;
        }

        $summary = [
            'total' => count($units),
            'dirty' => 0,
            'clean' => 0,
            'inspected' => 0,
            'out_of_order' => 0,
            'occupied' => 0,
            'vacant' => 0,
            'open_tasks' => $openTaskCount,
        ];

        $rooms = [];

        foreach ($units as $unit) {
            match ($unit->status) {
                RoomUnitStatus::Dirty->value => $summary['dirty']++,
                RoomUnitStatus::Clean->value => $summary['clean']++,
                RoomUnitStatus::Inspected->value => $summary['inspected']++,
                RoomUnitStatus::OutOfOrder->value => $summary['out_of_order']++,
                default => null,
            };

            if ($unit->occupancyState === OccupancyState::Occupied->value) {
                $summary['occupied']++;
            } else {
                $summary['vacant']++;
            }

            if ($statusFilter !== null && $statusFilter !== '' && $unit->status !== $statusFilter) {
                continue;
            }

            if ($floorFilter !== null && $floorFilter !== '' && ($unit->floor ?? '') !== $floorFilter) {
                continue;
            }

            $rooms[] = new HousekeepingBoardRoomDTO(
                roomUnitId: $unit->id,
                roomTypeId: $unit->roomTypeId,
                roomTypeName: $roomTypeNames[$unit->roomTypeId] ?? '',
                number: $unit->number,
                floor: $unit->floor,
                status: $unit->status,
                occupancyState: $unit->occupancyState,
                tasks: $tasksByRoom[$unit->id] ?? [],
                outOfOrderRanges: $oooByRoom[$unit->id] ?? [],
            );
        }

        return new HousekeepingBoardDTO(
            propertyId: $property->id,
            propertyName: $property->name,
            businessDate: $businessDate,
            summary: $summary,
            rooms: $rooms,
        );
    }
}
