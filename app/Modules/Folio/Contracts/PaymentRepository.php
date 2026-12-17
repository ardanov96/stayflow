<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts;

use App\Modules\Folio\Contracts\DTOs\PaymentDTO;
use App\Modules\Folio\Domain\PaymentKind;
use App\Modules\Folio\Domain\PaymentMethod;
use App\Modules\Folio\Domain\PaymentStatus;
use App\Support\Money\Money;

/**
 * Persistence contract for folio payments, deposits, and refund records (task P2-11).
 */
interface PaymentRepository
{
    public function find(int $organizationId, int $paymentId): ?PaymentDTO;

    public function findByIdempotencyKey(int $organizationId, string $idempotencyKey): ?PaymentDTO;

    /**
     * @return list<PaymentDTO>
     */
    public function listForFolio(int $organizationId, int $folioId): array;

    /**
     * Acquire a row lock on the folio inside the current transaction so
     * concurrent payment/deposit/refund writes serialize cleanly.
     */
    public function lockFolioRow(int $organizationId, int $folioId): void;

    /**
     * Total minor units already refunded (approved) or pending approval against
     * a specific original payment/deposit.
     */
    public function sumCommittedRefundsForOriginalPayment(
        int $organizationId,
        int $originalPaymentId,
        ?int $excludePaymentId = null,
    ): int;

    public function create(
        int $organizationId,
        int $folioId,
        PaymentKind $kind,
        PaymentMethod $method,
        Money $amount,
        PaymentStatus $status,
        string $idempotencyKey,
        string $businessDate,
        ?int $folioEntryId = null,
        ?int $originalPaymentId = null,
        ?string $reference = null,
        ?string $notes = null,
        ?int $recordedBy = null,
        ?int $approvedBy = null,
        bool $markApprovedNow = false,
    ): PaymentDTO;

    public function markRefundApproved(
        int $organizationId,
        int $paymentId,
        int $folioEntryId,
        string $businessDate,
        int $approvedBy,
    ): PaymentDTO;

    public function markRefundRejected(
        int $organizationId,
        int $paymentId,
        int $rejectedBy,
        string $reason,
    ): PaymentDTO;
}
