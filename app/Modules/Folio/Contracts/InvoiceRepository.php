<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts;

use App\Modules\Folio\Contracts\DTOs\InvoiceDTO;
use App\Modules\Folio\Domain\InvoiceNumber;
use DateTimeImmutable;

/**
 * Persistence contract for invoices and row-locked gapless per-property sequences.
 */
interface InvoiceRepository
{
    /**
     * Reserve and return the next gapless invoice number for a property and year.
     *
     * MUST be called inside an active database transaction so a rollback
     * also rolls back the counter increment (invariant 5).
     */
    public function nextNumberForProperty(int $organizationId, int $propertyId, int $year): InvoiceNumber;

    /**
     * @param  array<string, mixed>  $totalsSnapshot
     */
    public function create(
        int $organizationId,
        int $propertyId,
        int $folioId,
        int $reservationId,
        InvoiceNumber $number,
        string $locale,
        string $currency,
        int $subtotalMinor,
        int $taxTotalMinor,
        int $serviceChargeTotalMinor,
        int $paymentsTotalMinor,
        int $balanceDueMinor,
        array $totalsSnapshot,
        string $pdfPath,
        DateTimeImmutable $issuedAt,
        ?int $issuedBy,
    ): InvoiceDTO;

    public function find(int $organizationId, int $invoiceId): ?InvoiceDTO;

    /**
     * @return list<InvoiceDTO>
     */
    public function listForReservation(int $organizationId, int $reservationId): array;
}
