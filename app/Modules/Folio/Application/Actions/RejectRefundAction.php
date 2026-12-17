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
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reject a pending refund request without modifying the folio ledger (task P2-11).
 */
final readonly class RejectRefundAction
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
        User $rejector,
        string $reason,
    ): PaymentDTO {
        $trimmedReason = trim($reason);

        if ($trimmedReason === '') {
            throw new InvalidArgumentException('A rejection reason is required.');
        }

        return DB::transaction(function () use ($organizationId, $paymentId, $rejector, $trimmedReason): PaymentDTO {
            $pending = $this->payments->find($organizationId, $paymentId);

            if ($pending === null) {
                throw PaymentNotFoundException::forId($paymentId);
            }

            if ($pending->kind !== PaymentKind::Refund->value || $pending->status !== PaymentStatus::PendingApproval->value) {
                throw PaymentRuleViolationException::invalidRefundState($paymentId, $pending->status);
            }

            $folio = $this->folios->find($organizationId, $pending->folioId);

            if ($folio === null) {
                throw FolioNotFoundException::forReservation(0);
            }

            if (! $this->canReject($rejector, $organizationId, $folio->propertyId)) {
                throw PaymentRuleViolationException::refundPermissionRequired();
            }

            $rejectorId = (int) $rejector->getAuthIdentifier();

            $rejected = $this->payments->markRefundRejected(
                organizationId: $organizationId,
                paymentId: $pending->id,
                rejectedBy: $rejectorId,
                reason: $trimmedReason,
            );

            $this->auditor->recordCustom(
                event: 'folio.refund.rejected',
                change: SubjectChange::custom(
                    subjectId: $rejected->id,
                    subjectType: 'folio_payment',
                    metadata: [
                        'folio_id' => $folio->id,
                        'reservation_id' => $folio->reservationId,
                        'amount_minor' => $rejected->amountMinor,
                        'currency' => $folio->currency(),
                        'requested_by' => $rejected->recordedBy,
                        'rejected_by' => $rejectorId,
                        'reason' => $trimmedReason,
                    ],
                ),
                tenant: new TenantHint($organizationId, $folio->propertyId),
            );

            return $rejected;
        });
    }

    private function canReject(User $rejector, int $organizationId, int $propertyId): bool
    {
        return $this->roleChecker->hasPermission($rejector, $organizationId, $propertyId, Permission::FolioRefund)
            && $this->roleChecker->hasPermission($rejector, $organizationId, $propertyId, Permission::PaymentsRefund);
    }
}
