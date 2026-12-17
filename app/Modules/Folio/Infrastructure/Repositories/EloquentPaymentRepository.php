<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Repositories;

use App\Modules\Folio\Contracts\DTOs\PaymentDTO;
use App\Modules\Folio\Contracts\PaymentRepository;
use App\Modules\Folio\Domain\Exceptions\PaymentNotFoundException;
use App\Modules\Folio\Domain\PaymentKind;
use App\Modules\Folio\Domain\PaymentMethod;
use App\Modules\Folio\Domain\PaymentStatus;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Database persistence for folio staff payments, deposits, and refunds (task P2-11).
 */
final class EloquentPaymentRepository implements PaymentRepository
{
    public function find(int $organizationId, int $paymentId): ?PaymentDTO
    {
        $row = DB::table('payments')
            ->where('organization_id', $organizationId)
            ->where('id', $paymentId)
            ->first();

        return $row === null ? null : $this->toDto($row);
    }

    public function findByIdempotencyKey(int $organizationId, string $idempotencyKey): ?PaymentDTO
    {
        $row = DB::table('payments')
            ->where('organization_id', $organizationId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        return $row === null ? null : $this->toDto($row);
    }

    /**
     * @return list<PaymentDTO>
     */
    public function listForFolio(int $organizationId, int $folioId): array
    {
        return DB::table('payments')
            ->where('organization_id', $organizationId)
            ->where('folio_id', $folioId)
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): PaymentDTO => $this->toDto($row))
            ->values()
            ->all();
    }

    public function lockFolioRow(int $organizationId, int $folioId): void
    {
        DB::table('folios')
            ->where('organization_id', $organizationId)
            ->where('id', $folioId)
            ->lockForUpdate()
            ->first();
    }

    public function sumCommittedRefundsForOriginalPayment(
        int $organizationId,
        int $originalPaymentId,
        ?int $excludePaymentId = null,
    ): int {
        $query = DB::table('payments')
            ->where('organization_id', $organizationId)
            ->where('original_payment_id', $originalPaymentId)
            ->where('kind', PaymentKind::Refund->value)
            ->whereIn('status', [
                PaymentStatus::Refunded->value,
                PaymentStatus::PendingApproval->value,
            ]);

        if ($excludePaymentId !== null) {
            $query->where('id', '!=', $excludePaymentId);
        }

        return (int) $query->sum('amount_minor');
    }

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
    ): PaymentDTO {
        $now = now();

        $id = DB::table('payments')->insertGetId([
            'organization_id' => $organizationId,
            'folio_id' => $folioId,
            'kind' => $kind->value,
            'folio_entry_id' => $folioEntryId,
            'original_payment_id' => $originalPaymentId,
            'method' => $method->value,
            'amount_minor' => $amount->amountMinor,
            'currency' => $amount->getCurrency()->getCurrencyCode(),
            'business_date' => $businessDate,
            'status' => $status->value,
            'gateway_ref' => null,
            'reference' => $reference,
            'notes' => $notes,
            'idempotency_key' => $idempotencyKey,
            'recorded_by' => $recordedBy,
            'approved_by' => $approvedBy,
            'approved_at' => $markApprovedNow ? $now : null,
            'rejected_by' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->find($organizationId, (int) $id)
            ?? throw new RuntimeException('The payment record could not be read back.');
    }

    public function markRefundApproved(
        int $organizationId,
        int $paymentId,
        int $folioEntryId,
        string $businessDate,
        int $approvedBy,
    ): PaymentDTO {
        $now = now();

        $updated = DB::table('payments')
            ->where('organization_id', $organizationId)
            ->where('id', $paymentId)
            ->where('status', PaymentStatus::PendingApproval->value)
            ->update([
                'folio_entry_id' => $folioEntryId,
                'business_date' => $businessDate,
                'status' => PaymentStatus::Refunded->value,
                'approved_by' => $approvedBy,
                'approved_at' => $now,
                'updated_at' => $now,
            ]);

        if ($updated === 0) {
            throw PaymentNotFoundException::forId($paymentId);
        }

        return $this->find($organizationId, $paymentId)
            ?? throw PaymentNotFoundException::forId($paymentId);
    }

    public function markRefundRejected(
        int $organizationId,
        int $paymentId,
        int $rejectedBy,
        string $reason,
    ): PaymentDTO {
        $now = now();

        $updated = DB::table('payments')
            ->where('organization_id', $organizationId)
            ->where('id', $paymentId)
            ->where('status', PaymentStatus::PendingApproval->value)
            ->update([
                'status' => PaymentStatus::Rejected->value,
                'rejected_by' => $rejectedBy,
                'rejected_at' => $now,
                'rejection_reason' => $reason,
                'updated_at' => $now,
            ]);

        if ($updated === 0) {
            throw PaymentNotFoundException::forId($paymentId);
        }

        return $this->find($organizationId, $paymentId)
            ?? throw PaymentNotFoundException::forId($paymentId);
    }

    private function toDto(object $row): PaymentDTO
    {
        return new PaymentDTO(
            id: (int) $row->id,
            organizationId: (int) $row->organization_id,
            folioId: (int) $row->folio_id,
            kind: (string) ($row->kind ?? PaymentKind::Payment->value),
            folioEntryId: $row->folio_entry_id !== null ? (int) $row->folio_entry_id : null,
            originalPaymentId: $row->original_payment_id !== null ? (int) $row->original_payment_id : null,
            method: (string) $row->method,
            amountMinor: (int) $row->amount_minor,
            currency: (string) $row->currency,
            businessDate: $row->business_date !== null ? substr((string) $row->business_date, 0, 10) : null,
            status: (string) $row->status,
            reference: $row->reference !== null ? (string) $row->reference : null,
            notes: $row->notes !== null ? (string) $row->notes : null,
            idempotencyKey: (string) $row->idempotency_key,
            recordedBy: $row->recorded_by !== null ? (int) $row->recorded_by : null,
            approvedBy: $row->approved_by !== null ? (int) $row->approved_by : null,
            approvedAt: $row->approved_at !== null ? (string) $row->approved_at : null,
            rejectedBy: $row->rejected_by !== null ? (int) $row->rejected_by : null,
            rejectedAt: $row->rejected_at !== null ? (string) $row->rejected_at : null,
            rejectionReason: $row->rejection_reason !== null ? (string) $row->rejection_reason : null,
            createdAt: (string) $row->created_at,
        );
    }
}
