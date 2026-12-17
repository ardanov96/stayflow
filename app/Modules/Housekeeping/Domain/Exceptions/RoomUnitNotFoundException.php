<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Domain\Exceptions;

use RuntimeException;

final class RoomUnitNotFoundException extends RuntimeException
{
    public static function forId(int $roomUnitId): self
    {
        return new self("Room unit {$roomUnitId} was not found.");
    }
}
