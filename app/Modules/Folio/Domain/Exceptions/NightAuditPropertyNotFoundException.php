<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain\Exceptions;

use RuntimeException;

final class NightAuditPropertyNotFoundException extends RuntimeException
{
    public static function forProperty(int $propertyId): self
    {
        return new self("Property {$propertyId} was not found for night audit.");
    }
}
