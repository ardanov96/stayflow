<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Domain\Exceptions;

use DomainException;

final class OutOfOrderConflictException extends DomainException
{
    public static function overlappingRange(int $roomUnitId, string $startDate, string $endDate): self
    {
        return new self(
            "Room unit {$roomUnitId} already has an active out-of-order range overlapping {$startDate}..{$endDate}."
        );
    }

    public static function requiresOutOfOrderRange(): self
    {
        return new self(
            'Cannot set a room directly to out_of_order without creating an out-of-order range that blocks inventory.'
        );
    }

    public static function activeOutOfOrderMustBeReleasedFirst(int $roomUnitId): self
    {
        return new self(
            "Room unit {$roomUnitId} has an active out-of-order range covering today; release the out-of-order range first."
        );
    }

    public static function alreadyReleased(int $rangeId): self
    {
        return new self("Out-of-order range {$rangeId} has already been released.");
    }
}
