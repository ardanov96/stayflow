<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Domain\Exceptions;

use RuntimeException;

/**
 * Thrown when a requested property for the Tape Chart does not exist in the caller's organization.
 */
final class TapeChartPropertyNotFoundException extends RuntimeException
{
    public static function forProperty(int $propertyId): self
    {
        return new self("Property #{$propertyId} was not found in the active organization.");
    }
}
