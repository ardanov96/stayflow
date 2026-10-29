<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Room;

/**
 * Whether a physical room is occupied.
 *
 * The cleanliness of the room is a separate thing
 * ({@see RoomUnitStatus}): a room can be occupied and still be clean.
 */
enum OccupancyState: string
{
    case Vacant = 'vacant';

    case Occupied = 'occupied';

    /**
     * The state a room goes back to when the guest leaves.
     */
    public function afterCheckout(): self
    {
        return self::Vacant;
    }
}
