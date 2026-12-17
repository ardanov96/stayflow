<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain\Exceptions;

use DomainException;

/**
 * Raised when a staff payment, deposit, or refund violates folio accounting
 * or approval rules (task P2-11).
 */
final class PaymentRuleViolationException extends DomainException
{
    public static function invalidAmount(int $amountMinor): self
    {
        return new self("Payment amount must be strictly positive; got {$amountMinor}.");
    }

    public static function unsupportedStaffMethod(string $method): self
    {
        return new self("Payment method '{$method}' is not allowed for staff-recorded transactions.");
    }

    public static function paymentExceedsBalance(int $amountMinor, int $balanceMinor, string $currency): self
    {
        return new self(
            "Payment of {$amountMinor} {$currency} exceeds the outstanding folio balance of {$balanceMinor} {$currency}."
        );
    }

    public static function depositExceedsLimit(int $attemptedTotalPaidMinor, int $limitMinor, string $currency): self
    {
        return new self(
            "Deposit would bring total collected funds to {$attemptedTotalPaidMinor} {$currency}, exceeding the folio limit of {$limitMinor} {$currency}."
        );
    }

    public static function refundExceedsPaidAmount(int $amountMinor, int $netPaidMinor, string $currency): self
    {
        return new self(
            "Refund of {$amountMinor} {$currency} exceeds the net paid amount of {$netPaidMinor} {$currency} on this folio."
        );
    }

    public static function refundExceedsOriginalPayment(
        int $paymentId,
        int $amountMinor,
        int $remainingMinor,
        string $currency,
    ): self {
        return new self(
            "Refund of {$amountMinor} {$currency} exceeds the remaining refundable amount of {$remainingMinor} {$currency} on payment {$paymentId}."
        );
    }

    public static function invalidOriginalPayment(int $paymentId): self
    {
        return new self(
            "Original payment {$paymentId} does not belong to this folio or is not a settled payment/deposit."
        );
    }

    public static function invalidRefundState(int $paymentId, string $status): self
    {
        return new self(
            "Payment {$paymentId} cannot be approved or rejected from status '{$status}'."
        );
    }

    public static function idempotencyConflict(string $idempotencyKey): self
    {
        return new self(
            "Idempotency key '{$idempotencyKey}' was already used with a different payment payload."
        );
    }

    public static function refundPermissionRequired(): self
    {
        return new self(
            'Refunding a folio payment requires folio.refund and payments.refund permissions.'
        );
    }
}
