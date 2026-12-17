<?php

declare(strict_types=1);

namespace App\Modules\Folio\Application\Actions;

use App\Modules\Folio\Contracts\DTOs\PaymentDTO;
use App\Modules\Folio\Contracts\FolioRepository;
use App\Modules\Folio\Contracts\PaymentRepository;
use App\Modules\Folio\Domain\Exceptions\FolioNotFoundException;
use App\Modules\Folio\Domain\Exceptions\PaymentRuleViolationException;
use App\Modules\Folio\Domain\Folio;
use App\Modules\Folio\Domain\PaymentKind;
use App\Modules\Folio\Domain\PaymentMethod;
use App\Modules\Folio\Domain\PaymentStatus;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Modules\Reservations\Contracts\ReservationRepository;
use App\Support\Date\StayDate;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Record a staff-collected payment or advance deposit (cash, bank transfer,
 * or offline card terminal) against a reservation folio (task P2-11).
 *
 * Enforces:
 *  - Only offline staff methods (cash, bank_transfer, offline_card).
 *  - Idempotency per (organization_id, idempotency_key) with payload check.
 *  - Folio accounting rules (regular payments cannot exceed outstanding balance;
 *    deposits cannot exceed max(charges, reservation total)).
 *  - Atomic ledger append + payment row + audit log inside one transaction.
 */
final readonly class RecordStaffPaymentAction
{
    public function __construct(
        private FolioRepository $folios,
        private PaymentRepository $payments,
        private ReservationRepository $reservations,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $reservationId,
        PaymentKind $kind,
        int $amountMinor,
        string $methodInput,
        string $idempotencyKey,
        string $businessDate,
        ?string $reference = null,
        ?string $notes = null,
        ?int $actorId = null,
    ): PaymentDTO {
        if ($kind !== PaymentKind::Payment && $kind !== PaymentKind::Deposit) {
            throw new InvalidArgumentException('RecordStaffPaymentAction only supports payment and deposit kinds.');
        }

        $method = PaymentMethod::fromStaffInput($methodInput);
        $normalizedKey = $this->normalizeIdempotencyKey($idempotencyKey);
        $normalizedDate = StayDate::fromString($businessDate)->toString();

        if ($amountMinor <= 0) {
            throw PaymentRuleViolationException::invalidAmount($amountMinor);
        }

        return DB::transaction(function () use (
            $organizationId,
            $reservationId,
            $kind,
            $amountMinor,
            $method,
            $normalizedKey,
            $normalizedDate,
            $reference,
            $notes,
            $actorId,
        ): PaymentDTO {
            $folio = $this->resolveFolio($organizationId, $reservationId, $kind);

            $this->payments->lockFolioRow($organizationId, (int) $folio->id);
            $folio = $this->folios->find($organizationId, (int) $folio->id)
                ?? throw FolioNotFoundException::forReservation($reservationId);

            $existing = $this->payments->findByIdempotencyKey($organizationId, $normalizedKey);

            if ($existing !== null) {
                $this->assertIdempotencyMatch($existing, (int) $folio->id, $kind, $method, $amountMinor, $normalizedDate);

                return $existing;
            }

            $money = Money::ofMinor($amountMinor, $folio->currency());

            if ($kind === PaymentKind::Payment) {
                $folio->assertCanAcceptPayment($money);
                $entry = $folio->postPayment(
                    amount: $money,
                    businessDate: $normalizedDate,
                    source: $method->value,
                    actorId: $actorId,
                );
            } else {
                $reservation = $this->reservations->find($organizationId, $reservationId);
                $reservationTotal = $reservation !== null
                    ? Money::ofMinor($reservation->totalMinor, $reservation->currency)
                    : null;

                $folio->assertCanAcceptDeposit($money, $reservationTotal);
                $entry = $folio->postDeposit(
                    amount: $money,
                    businessDate: $normalizedDate,
                    source: 'deposit:'.$method->value,
                    actorId: $actorId,
                );
            }

            $this->folios->save($folio);
            $persistedEntry = $this->folios->appendEntry($folio, $entry);
            $folio->assignEntryId(count($folio->entries()) - 1, $persistedEntry->id);

            $payment = $this->payments->create(
                organizationId: $organizationId,
                folioId: (int) $folio->id,
                kind: $kind,
                method: $method,
                amount: $money,
                status: PaymentStatus::Paid,
                idempotencyKey: $normalizedKey,
                businessDate: $normalizedDate,
                folioEntryId: $persistedEntry->id,
                originalPaymentId: null,
                reference: $reference,
                notes: $notes,
                recordedBy: $actorId,
            );

            $eventName = $kind === PaymentKind::Deposit
                ? 'folio.deposit.recorded'
                : 'folio.payment.recorded';

            $this->auditor->recordCustom(
                event: $eventName,
                change: SubjectChange::custom(
                    subjectId: $payment->id,
                    subjectType: 'folio_payment',
                    metadata: [
                        'folio_id' => $folio->id,
                        'reservation_id' => $reservationId,
                        'folio_entry_id' => $persistedEntry->id,
                        'kind' => $kind->value,
                        'method' => $method->value,
                        'amount_minor' => $amountMinor,
                        'currency' => $folio->currency(),
                        'business_date' => $normalizedDate,
                        'reference' => $reference,
                        'recorded_by' => $actorId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $folio->propertyId),
            );

            return $payment;
        });
    }

    private function resolveFolio(int $organizationId, int $reservationId, PaymentKind $kind): Folio
    {
        $folio = $this->folios->findForReservation($organizationId, $reservationId);

        if ($folio !== null) {
            return $folio;
        }

        // Advance deposits may be collected on a confirmed reservation before check-in opens the folio.
        if ($kind === PaymentKind::Deposit) {
            $reservation = $this->reservations->find($organizationId, $reservationId);

            if ($reservation !== null) {
                return $this->folios->open(
                    organizationId: $organizationId,
                    propertyId: $reservation->propertyId,
                    reservationId: $reservationId,
                    currency: $reservation->currency,
                );
            }
        }

        throw FolioNotFoundException::forReservation($reservationId);
    }

    private function normalizeIdempotencyKey(string $key): string
    {
        $trimmed = trim($key);

        if ($trimmed === '' || strlen($trimmed) > 64) {
            throw new InvalidArgumentException('Idempotency key must be between 1 and 64 characters.');
        }

        return $trimmed;
    }

    private function assertIdempotencyMatch(
        PaymentDTO $existing,
        int $folioId,
        PaymentKind $kind,
        PaymentMethod $method,
        int $amountMinor,
        string $businessDate,
    ): void {
        if (
            $existing->folioId !== $folioId
            || $existing->kind !== $kind->value
            || $existing->method !== $method->value
            || $existing->amountMinor !== $amountMinor
            || $existing->businessDate !== $businessDate
        ) {
            throw PaymentRuleViolationException::idempotencyConflict($existing->idempotencyKey);
        }
    }
}
