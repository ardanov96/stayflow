<?php

declare(strict_types=1);

namespace App\Modules\Guests\Domain\Exceptions;

use RuntimeException;

final class GuestNotFoundException extends RuntimeException
{
    public static function forId(int $guestId): self
    {
        return new self("The guest {$guestId} does not exist.");
    }
}
