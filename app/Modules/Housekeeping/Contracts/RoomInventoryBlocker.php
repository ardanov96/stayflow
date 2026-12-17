<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Contracts;

/**
 * Port declared by Housekeeping to block/unblock room-type inventory when a
 * physical room unit is marked out-of-order (task P2-12).
 *
 * Bound at the application composition root to InventoryService so Housekeeping
 * stays decoupled from Inventory per docs/ARCHITECTURE.md §3 while guaranteeing
 * all availability changes flow strictly through the Inventory contract.
 */
interface RoomInventoryBlocker
{
    /**
     * Block 1 unit of the given room type for [startDate, endDate] inclusive.
     *
     * @return int The created inventory block identifier.
     */
    public function blockOutOfOrder(
        int $propertyId,
        int $roomTypeId,
        string $startDate,
        string $endDate,
        string $reason,
        ?int $userId = null,
    ): int;

    /**
     * Release a previously created out-of-order inventory block.
     */
    public function unblockOutOfOrder(int $inventoryBlockId, ?int $userId = null): void;
}
