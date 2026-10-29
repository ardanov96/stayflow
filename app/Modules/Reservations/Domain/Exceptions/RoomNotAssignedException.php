<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Domain\Exceptions;

use RuntimeException;

/**
 * A reservation whose guest arrives with no physical room assigned.
 */
final class RoomNotAssignedException extends RuntimeException
{
    public static function forReservation(int $reservationId): self
    {
        return new self(sprintf(
            'The reservation %d has no physical room assigned: the guest cannot check in.',
            $reservationId,
        ));
    }
}
