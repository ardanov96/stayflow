<?php

declare(strict_types=1);

namespace App\Support\Bridges;

use App\Modules\Housekeeping\Contracts\RoomInventoryBlocker;
use App\Modules\Inventory\Contracts\InventoryService;

/**
 * Composition-root adapter connecting Housekeeping's {@see RoomInventoryBlocker}
 * port to {@see InventoryService} without creating a direct Housekeeping -> Inventory
 * module import (docs/ARCHITECTURE.md §3, AGENTS.md §3 rule 1).
 */
final readonly class InventoryRoomBlocker implements RoomInventoryBlocker
{
    public function __construct(
        private InventoryService $inventory,
    ) {}

    public function blockOutOfOrder(
        int $propertyId,
        int $roomTypeId,
        string $startDate,
        string $endDate,
        string $reason,
        ?int $userId = null,
    ): int {
        $block = $this->inventory->block(
            propertyId: $propertyId,
            roomTypeId: $roomTypeId,
            startDate: $startDate,
            endDate: $endDate,
            units: 1,
            reason: $reason,
            userId: $userId,
        );

        return $block->id;
    }

    public function unblockOutOfOrder(int $inventoryBlockId, ?int $userId = null): void
    {
        $this->inventory->unblock(
            blockId: $inventoryBlockId,
            userId: $userId,
        );
    }
}
