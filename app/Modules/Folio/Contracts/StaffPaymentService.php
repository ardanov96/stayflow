<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts;

use App\Models\User;
use App\Modules\Folio\Contracts\DTOs\PaymentDTO;

/**
 * Staff-recorded payments, deposits, and refund approvals (task P2-11).
 *
 * Enforces folio accounting rules, tender method validation (cash, bank_transfer,
 * offline_card — never raw card data), idempotency, RBAC refund permission checks,
 * and audit logging.
 */
interface StaffPaymentService
{
    public function recordPayment(
        int $reservationId,
        int $amountMinor,
        string $method,
        string $idempotencyKey,
        string $businessDate,
        ?string $reference = null,
        ?string $notes = null,
        ?int $userId = null,
    ): PaymentDTO;

    public function recordDeposit(
        int $reservationId,
        int $amountMinor,
        string $method,
        string $idempotencyKey,
        string $businessDate,
        ?string $reference = null,
        ?string $notes = null,
        ?int $userId = null,
    ): PaymentDTO;

    /**
     * Request a refund that awaits manager/owner approval before touching the ledger.
     */
    public function requestRefund(
        int $reservationId,
        int $amountMinor,
        string $method,
        string $idempotencyKey,
        string $businessDate,
        ?int $originalPaymentId = null,
        ?string $reference = null,
        ?string $notes = null,
        ?int $userId = null,
    ): PaymentDTO;

    /**
     * Issue a refund directly. Requires folio.refund + payments.refund permissions
     * and writes an audit log entry.
     */
    public function issueRefund(
        int $reservationId,
        int $amountMinor,
        string $method,
        string $idempotencyKey,
        string $businessDate,
        User $actor,
        ?int $originalPaymentId = null,
        ?string $reference = null,
        ?string $notes = null,
    ): PaymentDTO;

    /**
     * Approve a pending refund request and post it to the folio ledger.
     * Requires folio.refund + payments.refund permissions and writes an audit entry.
     */
    public function approveRefund(
        int $paymentId,
        User $approver,
        ?string $businessDate = null,
    ): PaymentDTO;

    /**
     * Reject a pending refund request without modifying the folio ledger.
     * Requires folio.refund + payments.refund permissions and writes an audit entry.
     */
    public function rejectRefund(
        int $paymentId,
        User $rejector,
        string $reason,
    ): PaymentDTO;

    /**
     * @return list<PaymentDTO>
     */
    public function listForReservation(int $reservationId): array;

    public function find(int $paymentId): ?PaymentDTO;
}
