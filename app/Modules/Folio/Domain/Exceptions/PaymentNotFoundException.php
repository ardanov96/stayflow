<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain\Exceptions;

use RuntimeException;

/**
 * Raised when a payment record cannot be found within the active organization.
 */
final class PaymentNotFoundException extends RuntimeException
{
    public static function forId(int $paymentId): self
    {
        return new self("Payment {$paymentId} was not found.");
    }
}
