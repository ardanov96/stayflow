<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Domain\Exceptions;

use RuntimeException;

/**
 * Thrown when a requested property does not exist in the caller's organization.
 */
final class ReportingPropertyNotFoundException extends RuntimeException
{
    public static function forProperty(int $propertyId): self
    {
        return new self("Property #{$propertyId} was not found in the active organization.");
    }
}
