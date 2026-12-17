<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Contracts\DTOs;

/**
 * Out-of-order range representation (task P2-12).
 */
final readonly class OutOfOrderRangeDTO
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $propertyId,
        public int $roomUnitId,
        public int $roomTypeId,
        public ?int $inventoryBlockId,
        public string $startDate,
        public string $endDate,
        public string $reason,
        public string $status,
        public ?int $createdBy,
        public ?int $releasedBy,
        public ?string $releasedAt,
        public string $createdAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organizationId,
            'property_id' => $this->propertyId,
            'room_unit_id' => $this->roomUnitId,
            'room_type_id' => $this->roomTypeId,
            'inventory_block_id' => $this->inventoryBlockId,
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
            'reason' => $this->reason,
            'status' => $this->status,
            'created_by' => $this->createdBy,
            'released_by' => $this->releasedBy,
            'released_at' => $this->releasedAt,
            'created_at' => $this->createdAt,
        ];
    }
}
