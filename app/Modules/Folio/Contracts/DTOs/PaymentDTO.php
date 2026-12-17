<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts\DTOs;

/**
 * Staff payment, deposit, or refund record as seen across module boundaries (task P2-11).
 */
final readonly class PaymentDTO
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $folioId,
        public string $kind,
        public ?int $folioEntryId,
        public ?int $originalPaymentId,
        public string $method,
        public int $amountMinor,
        public string $currency,
        public ?string $businessDate,
        public string $status,
        public ?string $reference,
        public ?string $notes,
        public string $idempotencyKey,
        public ?int $recordedBy,
        public ?int $approvedBy,
        public ?string $approvedAt,
        public ?int $rejectedBy,
        public ?string $rejectedAt,
        public ?string $rejectionReason,
        public string $createdAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organizationId,
            'folio_id' => $this->folioId,
            'kind' => $this->kind,
            'folio_entry_id' => $this->folioEntryId,
            'original_payment_id' => $this->originalPaymentId,
            'method' => $this->method,
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'business_date' => $this->businessDate,
            'status' => $this->status,
            'reference' => $this->reference,
            'notes' => $this->notes,
            'idempotency_key' => $this->idempotencyKey,
            'recorded_by' => $this->recordedBy,
            'approved_by' => $this->approvedBy,
            'approved_at' => $this->approvedAt,
            'rejected_by' => $this->rejectedBy,
            'rejected_at' => $this->rejectedAt,
            'rejection_reason' => $this->rejectionReason,
            'created_at' => $this->createdAt,
        ];
    }
}
