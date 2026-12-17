<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Services;

use App\Models\User;
use App\Modules\Folio\Application\Actions\ApproveRefundAction;
use App\Modules\Folio\Application\Actions\IssueRefundAction;
use App\Modules\Folio\Application\Actions\RecordStaffPaymentAction;
use App\Modules\Folio\Application\Actions\RejectRefundAction;
use App\Modules\Folio\Application\Actions\RequestRefundAction;
use App\Modules\Folio\Contracts\DTOs\PaymentDTO;
use App\Modules\Folio\Contracts\FolioRepository;
use App\Modules\Folio\Contracts\PaymentRepository;
use App\Modules\Folio\Contracts\StaffPaymentService;
use App\Modules\Folio\Domain\PaymentKind;
use App\Modules\Platform\Contracts\OrganizationContext;
use InvalidArgumentException;

/**
 * Staff-recorded payments, deposits, and refund approvals service (task P2-11).
 */
final readonly class EloquentStaffPaymentService implements StaffPaymentService
{
    public function __construct(
        private RecordStaffPaymentAction $recordStaffPayment,
        private RequestRefundAction $requestRefund,
        private IssueRefundAction $issueRefund,
        private ApproveRefundAction $approveRefund,
        private RejectRefundAction $rejectRefund,
        private FolioRepository $folios,
        private PaymentRepository $payments,
        private OrganizationContext $organizationContext,
    ) {}

    public function recordPayment(
        int $reservationId,
        int $amountMinor,
        string $method,
        string $idempotencyKey,
        string $businessDate,
        ?string $reference = null,
        ?string $notes = null,
        ?int $userId = null,
    ): PaymentDTO {
        return $this->recordStaffPayment->execute(
            organizationId: $this->organizationId(),
            reservationId: $reservationId,
            kind: PaymentKind::Payment,
            amountMinor: $amountMinor,
            methodInput: $method,
            idempotencyKey: $idempotencyKey,
            businessDate: $businessDate,
            reference: $reference,
            notes: $notes,
            actorId: $userId,
        );
    }

    public function recordDeposit(
        int $reservationId,
        int $amountMinor,
        string $method,
        string $idempotencyKey,
        string $businessDate,
        ?string $reference = null,
        ?string $notes = null,
        ?int $userId = null,
    ): PaymentDTO {
        return $this->recordStaffPayment->execute(
            organizationId: $this->organizationId(),
            reservationId: $reservationId,
            kind: PaymentKind::Deposit,
            amountMinor: $amountMinor,
            methodInput: $method,
            idempotencyKey: $idempotencyKey,
            businessDate: $businessDate,
            reference: $reference,
            notes: $notes,
            actorId: $userId,
        );
    }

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
    ): PaymentDTO {
        return $this->requestRefund->execute(
            organizationId: $this->organizationId(),
            reservationId: $reservationId,
            amountMinor: $amountMinor,
            methodInput: $method,
            idempotencyKey: $idempotencyKey,
            businessDate: $businessDate,
            originalPaymentId: $originalPaymentId,
            reference: $reference,
            notes: $notes,
            actorId: $userId,
        );
    }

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
    ): PaymentDTO {
        return $this->issueRefund->execute(
            organizationId: $this->organizationId(),
            reservationId: $reservationId,
            amountMinor: $amountMinor,
            methodInput: $method,
            idempotencyKey: $idempotencyKey,
            businessDate: $businessDate,
            actor: $actor,
            originalPaymentId: $originalPaymentId,
            reference: $reference,
            notes: $notes,
        );
    }

    public function approveRefund(
        int $paymentId,
        User $approver,
        ?string $businessDate = null,
    ): PaymentDTO {
        return $this->approveRefund->execute(
            organizationId: $this->organizationId(),
            paymentId: $paymentId,
            approver: $approver,
            businessDate: $businessDate,
        );
    }

    public function rejectRefund(
        int $paymentId,
        User $rejector,
        string $reason,
    ): PaymentDTO {
        return $this->rejectRefund->execute(
            organizationId: $this->organizationId(),
            paymentId: $paymentId,
            rejector: $rejector,
            reason: $reason,
        );
    }

    /**
     * @return list<PaymentDTO>
     */
    public function listForReservation(int $reservationId): array
    {
        $organizationId = $this->organizationId();
        $folio = $this->folios->findForReservation($organizationId, $reservationId);

        if ($folio === null) {
            return [];
        }

        return $this->payments->listForFolio($organizationId, (int) $folio->id);
    }

    public function find(int $paymentId): ?PaymentDTO
    {
        return $this->payments->find($this->organizationId(), $paymentId);
    }

    private function organizationId(): int
    {
        $organizationId = $this->organizationContext->current()?->organizationId;

        if ($organizationId === null) {
            throw new InvalidArgumentException(
                'A tenant context is required to work with folio payments.'
            );
        }

        return $organizationId;
    }
}
