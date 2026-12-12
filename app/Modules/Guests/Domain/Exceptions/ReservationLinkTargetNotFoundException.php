<?php

declare(strict_types=1);

namespace App\Modules\Guests\Domain\Exceptions;

use RuntimeException;

final class ReservationLinkTargetNotFoundException extends RuntimeException
{
    public static function forReservation(int $reservationId): self
    {
        return new self("The reservation {$reservationId} does not exist in this organization.");
    }
}
