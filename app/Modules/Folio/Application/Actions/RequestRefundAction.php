<?php

declare(strict_types=1);

namespace App\Modules\Folio\Application\Actions;

use App\Modules\Folio\Contracts\DTOs\PaymentDTO;
use App\Modules\Folio\Contracts\FolioRepository;
use App\Modules\Folio\Contracts\PaymentRepository;
use App\Modules\Folio\Domain\Exceptions\ClosedBusinessDateException;
use App\Modules\Folio\Domain\Exceptions\FolioNotFoundException;
use App\Modules\Folio\Domain\Exceptions\PaymentRuleViolationException;
use App\Modules\Folio\Domain\PaymentKind;
use App\Modules\Folio\Domain\PaymentMethod;
use App\Modules\Folio\Domain\PaymentStatus;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Support\Date\StayDate;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Create a refund request awaiting manager/owner approval (task P2-11).
 *
 * The folio ledger is NOT modified until an authorized approver executes
 * {@see ApproveRefundAction}. Rules are pre-validated here so invalid requests
 * fail fast, and re-validated inside the lock upon approval.
 */
final readonly class RequestRefundAction
{
    public function __construct(
        private FolioRepository $folios,
        private PaymentRepository $payments,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $reservationId,
        int $amountMinor,
        string $methodInput,
        string $idempotencyKey,
        string $businessDate,
        ?int $originalPaymentId = null,
        ?string $reference = null,
        ?string $notes = null,
        ?int $actorId = null,
    ): PaymentDTO {
        $method = PaymentMethod::fromStaffInput($methodInput);
        $normalizedKey = trim($idempotencyKey);

        if ($normalizedKey === '' || strlen($normalizedKey) > 64) {
            throw new InvalidArgumentException('Idempotency key must be between 1 and 64 characters.');
        }

        if ($amountMinor <= 0) {
            throw PaymentRuleViolationException::invalidAmount($amountMinor);
        }

        $normalizedDate = StayDate::fromString($businessDate)->toString();

        return DB::transaction(function () use (
            $organizationId,
            $reservationId,
            $amountMinor,
            $method,
            $normalizedKey,
            $normalizedDate,
            $originalPaymentId,
            $reference,
            $notes,
            $actorId,
        ): PaymentDTO {
            $folio = $this->folios->findForReservation($organizationId, $reservationId);

            if ($folio === null) {
                throw FolioNotFoundException::forReservation($reservationId);
            }

            $this->payments->lockFolioRow($organizationId, (int) $folio->id);
            $folio = $this->folios->find($organizationId, (int) $folio->id)
                ?? throw FolioNotFoundException::forReservation($reservationId);

            $existing = $this->payments->findByIdempotencyKey($organizationId, $normalizedKey);

            if ($existing !== null) {
                if (
                    $existing->folioId !== (int) $folio->id
                    || $existing->kind !== PaymentKind::Refund->value
                    || $existing->method !== $method->value
                    || $existing->amountMinor !== $amountMinor
                    || $existing->businessDate !== $normalizedDate
                    || $existing->originalPaymentId !== $originalPaymentId
                ) {
                    throw PaymentRuleViolationException::idempotencyConflict($normalizedKey);
                }

                return $existing;
            }

            if ($folio->isBusinessDateClosed($normalizedDate)) {
                throw ClosedBusinessDateException::forDate($normalizedDate);
            }

            $money = Money::ofMinor($amountMinor, $folio->currency());
            $folio->assertCanRefund($money);

            if ($originalPaymentId !== null) {
                $this->assertOriginalPaymentRefundable(
                    organizationId: $organizationId,
                    folioId: (int) $folio->id,
                    originalPaymentId: $originalPaymentId,
                    amountMinor: $amountMinor,
                    currency: $folio->currency(),
                );
            }

            $request = $this->payments->create(
                organizationId: $organizationId,
                folioId: (int) $folio->id,
                kind: PaymentKind::Refund,
                method: $method,
                amount: $money,
                status: PaymentStatus::PendingApproval,
                idempotencyKey: $normalizedKey,
                businessDate: $normalizedDate,
                folioEntryId: null,
                originalPaymentId: $originalPaymentId,
                reference: $reference,
                notes: $notes,
                recordedBy: $actorId,
            );

            $this->auditor->recordCustom(
                event: 'folio.refund.requested',
                change: SubjectChange::custom(
                    subjectId: $request->id,
                    subjectType: 'folio_payment',
                    metadata: [
                        'folio_id' => $folio->id,
                        'reservation_id' => $reservationId,
                        'original_payment_id' => $originalPaymentId,
                        'method' => $method->value,
                        'amount_minor' => $amountMinor,
                        'currency' => $folio->currency(),
                        'business_date' => $normalizedDate,
                        'notes' => $notes,
                        'requested_by' => $actorId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $folio->propertyId),
            );

            return $request;
        });
    }

    private function assertOriginalPaymentRefundable(
        int $organizationId,
        int $folioId,
        int $originalPaymentId,
        int $amountMinor,
        string $currency,
    ): void {
        $original = $this->payments->find($organizationId, $originalPaymentId);

        if (
            $original === null
            || $original->folioId !== $folioId
            || $original->status !== PaymentStatus::Paid->value
            || ! in_array($original->kind, [PaymentKind::Payment->value, PaymentKind::Deposit->value], true)
        ) {
            throw PaymentRuleViolationException::invalidOriginalPayment($originalPaymentId);
        }

        $alreadyCommitted = $this->payments->sumCommittedRefundsForOriginalPayment($organizationId, $originalPaymentId);
        $remaining = max(0, $original->amountMinor - $alreadyCommitted);

        if ($amountMinor > $remaining) {
            throw PaymentRuleViolationException::refundExceedsOriginalPayment(
                $originalPaymentId,
                $amountMinor,
                $remaining,
                $currency,
            );
        }
    }
}
