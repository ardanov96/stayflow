<?php

declare(strict_types=1);

namespace App\Modules\Folio\Application\Actions;

use App\Models\User;
use App\Modules\Folio\Contracts\DTOs\PaymentDTO;
use App\Modules\Folio\Contracts\FolioRepository;
use App\Modules\Folio\Contracts\PaymentRepository;
use App\Modules\Folio\Domain\Exceptions\FolioNotFoundException;
use App\Modules\Folio\Domain\Exceptions\PaymentRuleViolationException;
use App\Modules\Folio\Domain\PaymentKind;
use App\Modules\Folio\Domain\PaymentMethod;
use App\Modules\Folio\Domain\PaymentStatus;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Modules\Platform\Application\Identity\Ports\RoleChecker;
use App\Modules\Platform\Domain\Identity\Permission;
use App\Support\Date\StayDate;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Directly issue an approved staff refund (task P2-11).
 *
 * Enforces RBAC permission checks (`folio.refund` AND `payments.refund`) even
 * when invoked outside HTTP, validates folio and original-payment refund caps,
 * appends the refund entry to the folio ledger, and writes an audit log row.
 */
final readonly class IssueRefundAction
{
    public function __construct(
        private FolioRepository $folios,
        private PaymentRepository $payments,
        private RoleChecker $roleChecker,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $reservationId,
        int $amountMinor,
        string $methodInput,
        string $idempotencyKey,
        string $businessDate,
        User $actor,
        ?int $originalPaymentId = null,
        ?string $reference = null,
        ?string $notes = null,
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
            $actor,
            $originalPaymentId,
            $reference,
            $notes,
        ): PaymentDTO {
            $folio = $this->folios->findForReservation($organizationId, $reservationId);

            if ($folio === null) {
                throw FolioNotFoundException::forReservation($reservationId);
            }

            if (! $this->canRefund($actor, $organizationId, $folio->propertyId)) {
                throw PaymentRuleViolationException::refundPermissionRequired();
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

            $actorId = (int) $actor->getAuthIdentifier();

            $entry = $folio->postRefund(
                amount: $money,
                businessDate: $normalizedDate,
                source: 'refund:'.$method->value,
                actorId: $actorId,
            );

            $this->folios->save($folio);
            $persistedEntry = $this->folios->appendEntry($folio, $entry);
            $folio->assignEntryId(count($folio->entries()) - 1, $persistedEntry->id);

            $refund = $this->payments->create(
                organizationId: $organizationId,
                folioId: (int) $folio->id,
                kind: PaymentKind::Refund,
                method: $method,
                amount: $money,
                status: PaymentStatus::Refunded,
                idempotencyKey: $normalizedKey,
                businessDate: $normalizedDate,
                folioEntryId: $persistedEntry->id,
                originalPaymentId: $originalPaymentId,
                reference: $reference,
                notes: $notes,
                recordedBy: $actorId,
                approvedBy: $actorId,
                markApprovedNow: true,
            );

            $this->auditor->recordCustom(
                event: 'folio.refund.issued',
                change: SubjectChange::custom(
                    subjectId: $refund->id,
                    subjectType: 'folio_payment',
                    metadata: [
                        'folio_id' => $folio->id,
                        'reservation_id' => $reservationId,
                        'folio_entry_id' => $persistedEntry->id,
                        'original_payment_id' => $originalPaymentId,
                        'method' => $method->value,
                        'amount_minor' => $amountMinor,
                        'currency' => $folio->currency(),
                        'business_date' => $normalizedDate,
                        'reference' => $reference,
                        'notes' => $notes,
                        'approved_by' => $actorId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $folio->propertyId),
            );

            return $refund;
        });
    }

    private function canRefund(User $actor, int $organizationId, int $propertyId): bool
    {
        return $this->roleChecker->hasPermission($actor, $organizationId, $propertyId, Permission::FolioRefund)
            && $this->roleChecker->hasPermission($actor, $organizationId, $propertyId, Permission::PaymentsRefund);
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
