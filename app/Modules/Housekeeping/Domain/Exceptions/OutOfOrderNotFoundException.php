<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Domain\Exceptions;

use RuntimeException;

final class OutOfOrderNotFoundException extends RuntimeException
{
    public static function forId(int $rangeId): self
    {
        return new self("Out-of-order range {$rangeId} was not found.");
    }
}
