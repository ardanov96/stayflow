<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain\Exceptions;

use RuntimeException;

/**
 * A reservation whose folio was never opened.
 */
final class FolioNotFoundException extends RuntimeException
{
    public static function forReservation(int $reservationId): self
    {
        return new self(sprintf(
            'The reservation %d has no folio yet: open it before posting an entry.',
            $reservationId,
        ));
    }
}
