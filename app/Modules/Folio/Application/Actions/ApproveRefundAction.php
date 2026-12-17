<?php

declare(strict_types=1);

namespace App\Modules\Folio\Application\Actions;

use App\Models\User;
use App\Modules\Folio\Contracts\DTOs\PaymentDTO;
use App\Modules\Folio\Contracts\FolioRepository;
use App\Modules\Folio\Contracts\PaymentRepository;
use App\Modules\Folio\Domain\Exceptions\FolioNotFoundException;
use App\Modules\Folio\Domain\Exceptions\PaymentNotFoundException;
use App\Modules\Folio\Domain\Exceptions\PaymentRuleViolationException;
use App\Modules\Folio\Domain\PaymentKind;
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
 * Approve a pending refund request, post it to the append-only folio ledger,
 * and write a mandatory audit log entry (task P2-11).
 */
final readonly class ApproveRefundAction
{
    public function __construct(
        private FolioRepository $folios,
        private PaymentRepository $payments,
        private RoleChecker $roleChecker,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $paymentId,
        User $approver,
        ?string $businessDate = null,
    ): PaymentDTO {
        return DB::transaction(function () use ($organizationId, $paymentId, $approver, $businessDate): PaymentDTO {
            $pending = $this->payments->find($organizationId, $paymentId);

            if ($pending === null) {
                throw PaymentNotFoundException::forId($paymentId);
            }

            if ($pending->kind !== PaymentKind::Refund->value || $pending->status !== PaymentStatus::PendingApproval->value) {
                throw PaymentRuleViolationException::invalidRefundState($paymentId, $pending->status);
            }

            $this->payments->lockFolioRow($organizationId, $pending->folioId);

            // Re-read inside the folio lock to guard against concurrent approvals.
            $pending = $this->payments->find($organizationId, $paymentId);

            if ($pending === null) {
                throw PaymentNotFoundException::forId($paymentId);
            }

            if ($pending->status !== PaymentStatus::PendingApproval->value) {
                throw PaymentRuleViolationException::invalidRefundState($paymentId, $pending->status);
            }

            $folio = $this->folios->find($organizationId, $pending->folioId);

            if ($folio === null) {
                throw FolioNotFoundException::forReservation(0);
            }

            if (! $this->canApprove($approver, $organizationId, $folio->propertyId)) {
                throw PaymentRuleViolationException::refundPermissionRequired();
            }

            $postingDate = StayDate::fromString(
                $businessDate ?? $pending->businessDate ?? throw new InvalidArgumentException('Refund business date is required.')
            )->toString();

            $money = Money::ofMinor($pending->amountMinor, $folio->currency());
            $folio->assertCanRefund($money);

            if ($pending->originalPaymentId !== null) {
                $original = $this->payments->find($organizationId, $pending->originalPaymentId);

                if (
                    $original === null
                    || $original->folioId !== (int) $folio->id
                    || $original->status !== PaymentStatus::Paid->value
                ) {
                    throw PaymentRuleViolationException::invalidOriginalPayment($pending->originalPaymentId);
                }

                $otherCommitted = $this->payments->sumCommittedRefundsForOriginalPayment(
                    organizationId: $organizationId,
                    originalPaymentId: $pending->originalPaymentId,
                    excludePaymentId: $pending->id,
                );
                $remaining = max(0, $original->amountMinor - $otherCommitted);

                if ($pending->amountMinor > $remaining) {
                    throw PaymentRuleViolationException::refundExceedsOriginalPayment(
                        $pending->originalPaymentId,
                        $pending->amountMinor,
                        $remaining,
                        $folio->currency(),
                    );
                }
            }

            $approverId = (int) $approver->getAuthIdentifier();

            $entry = $folio->postRefund(
                amount: $money,
                businessDate: $postingDate,
                source: 'refund:'.$pending->method,
                actorId: $approverId,
            );

            $this->folios->save($folio);
            $persistedEntry = $this->folios->appendEntry($folio, $entry);
            $folio->assignEntryId(count($folio->entries()) - 1, $persistedEntry->id);

            $approved = $this->payments->markRefundApproved(
                organizationId: $organizationId,
                paymentId: $pending->id,
                folioEntryId: $persistedEntry->id,
                businessDate: $postingDate,
                approvedBy: $approverId,
            );

            $this->auditor->recordCustom(
                event: 'folio.refund.approved',
                change: SubjectChange::custom(
                    subjectId: $approved->id,
                    subjectType: 'folio_payment',
                    metadata: [
                        'folio_id' => $folio->id,
                        'reservation_id' => $folio->reservationId,
                        'folio_entry_id' => $persistedEntry->id,
                        'original_payment_id' => $approved->originalPaymentId,
                        'method' => $approved->method,
                        'amount_minor' => $approved->amountMinor,
                        'currency' => $folio->currency(),
                        'business_date' => $postingDate,
                        'requested_by' => $approved->recordedBy,
                        'approved_by' => $approverId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $folio->propertyId),
            );

            return $approved;
        });
    }

    private function canApprove(User $approver, int $organizationId, int $propertyId): bool
    {
        return $this->roleChecker->hasPermission($approver, $organizationId, $propertyId, Permission::FolioRefund)
            && $this->roleChecker->hasPermission($approver, $organizationId, $propertyId, Permission::PaymentsRefund);
    }
}
