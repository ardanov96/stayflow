<?php

declare(strict_types=1);

namespace App\Modules\Guests\Domain\Exceptions;

use RuntimeException;

final class GuestMergeException extends RuntimeException
{
    public static function sameGuest(int $guestId): self
    {
        return new self("Cannot merge guest {$guestId} into itself.");
    }

    public static function alreadyMerged(int $guestId, int $mergedIntoId): self
    {
        return new self("Guest {$guestId} has already been merged into guest {$mergedIntoId}.");
    }
}
