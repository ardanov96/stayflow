<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain\Exceptions;

use RuntimeException;

final class NightAuditNotFoundException extends RuntimeException
{
    public static function forPropertyAndDate(int $propertyId, string $businessDate): self
    {
        return new self("No night audit report exists for property {$propertyId} on {$businessDate}.");
    }
}
