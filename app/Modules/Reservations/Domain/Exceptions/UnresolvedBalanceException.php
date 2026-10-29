<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Domain\Exceptions;

use RuntimeException;

/**
 * A guest who leaves with a balance that was not settled.
 */
final class UnresolvedBalanceException extends RuntimeException
{
    public static function forReservation(int $reservationId, int $balanceMinor): self
    {
        return new self(sprintf(
            'The reservation %d still owes %d: the guest cannot check out.',
            $reservationId,
            $balanceMinor,
        ));
    }

    public static function overrideNotAllowed(): self
    {
        return new self(
            'Only a manager may check a guest out with an unsettled balance.'
        );
    }
}
