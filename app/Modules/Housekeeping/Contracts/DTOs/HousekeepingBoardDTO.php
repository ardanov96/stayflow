<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Contracts\DTOs;

/**
 * Property housekeeping board snapshot (task P2-12).
 */
final readonly class HousekeepingBoardDTO
{
    /**
     * @param  list<HousekeepingBoardRoomDTO>  $rooms
     * @param  array{total: int, dirty: int, clean: int, inspected: int, out_of_order: int, occupied: int, vacant: int, open_tasks: int}  $summary
     */
    public function __construct(
        public int $propertyId,
        public string $propertyName,
        public string $businessDate,
        public array $summary,
        public array $rooms,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'property_id' => $this->propertyId,
            'property_name' => $this->propertyName,
            'business_date' => $this->businessDate,
            'summary' => $this->summary,
            'rooms' => array_map(static fn (HousekeepingBoardRoomDTO $r): array => $r->toArray(), $this->rooms),
        ];
    }
}
