<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Contracts\DTOs;

/**
 * Single room row on the Housekeeping Board (task P2-12).
 */
final readonly class HousekeepingBoardRoomDTO
{
    /**
     * @param  list<HousekeepingTaskDTO>  $tasks
     * @param  list<OutOfOrderRangeDTO>  $outOfOrderRanges
     */
    public function __construct(
        public int $roomUnitId,
        public int $roomTypeId,
        public string $roomTypeName,
        public string $number,
        public ?string $floor,
        public string $status,
        public string $occupancyState,
        public array $tasks,
        public array $outOfOrderRanges,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'room_unit_id' => $this->roomUnitId,
            'room_type_id' => $this->roomTypeId,
            'room_type_name' => $this->roomTypeName,
            'number' => $this->number,
            'floor' => $this->floor,
            'status' => $this->status,
            'occupancy_state' => $this->occupancyState,
            'tasks' => array_map(static fn (HousekeepingTaskDTO $t): array => $t->toArray(), $this->tasks),
            'out_of_order_ranges' => array_map(
                static fn (OutOfOrderRangeDTO $r): array => $r->toArray(),
                $this->outOfOrderRanges,
            ),
        ];
    }
}
