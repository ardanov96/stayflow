<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts\DTOs;

/**
 * Issued invoice representation transferred across module boundaries and APIs.
 */
final readonly class InvoiceDTO
{
    /**
     * @param  array<string, mixed>  $totalsSnapshot
     */
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $propertyId,
        public int $folioId,
        public int $reservationId,
        public string $number,
        public int $sequenceYear,
        public int $sequenceNumber,
        public string $locale,
        public string $currency,
        public int $subtotalMinor,
        public int $taxTotalMinor,
        public int $serviceChargeTotalMinor,
        public int $paymentsTotalMinor,
        public int $balanceDueMinor,
        public array $totalsSnapshot,
        public string $pdfPath,
        public string $issuedAt,
        public ?int $issuedBy,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organizationId,
            'property_id' => $this->propertyId,
            'folio_id' => $this->folioId,
            'reservation_id' => $this->reservationId,
            'number' => $this->number,
            'sequence_year' => $this->sequenceYear,
            'sequence_number' => $this->sequenceNumber,
            'locale' => $this->locale,
            'currency' => $this->currency,
            'subtotal_minor' => $this->subtotalMinor,
            'tax_total_minor' => $this->taxTotalMinor,
            'service_charge_total_minor' => $this->serviceChargeTotalMinor,
            'payments_total_minor' => $this->paymentsTotalMinor,
            'balance_due_minor' => $this->balanceDueMinor,
            'totals_snapshot' => $this->totalsSnapshot,
            'pdf_path' => $this->pdfPath,
            'issued_at' => $this->issuedAt,
            'issued_by' => $this->issuedBy,
        ];
    }
}
