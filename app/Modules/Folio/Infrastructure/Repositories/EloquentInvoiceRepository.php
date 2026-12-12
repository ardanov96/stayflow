<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Repositories;

use App\Modules\Folio\Contracts\DTOs\InvoiceDTO;
use App\Modules\Folio\Contracts\InvoiceRepository;
use App\Modules\Folio\Domain\InvoiceNumber;
use App\Support\Date\UtcTimestamp;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Eloquent / query-builder repository for invoices and gapless sequences.
 *
 * Gapless per-property numbering (invariant 5):
 * 1. `insertOrIgnore` ensures the `(property_id, year)` sequence row exists
 *    without gap-lock collisions on the first invoice of the year.
 * 2. `SELECT ... FOR UPDATE` locks the exact sequence row inside the caller's
 *    transaction.
 * 3. Incrementing `last_number` and writing the `invoices` row commit or roll
 *    back together, so a failed issuance never leaves a gap.
 */
final class EloquentInvoiceRepository implements InvoiceRepository
{
    public function nextNumberForProperty(int $organizationId, int $propertyId, int $year): InvoiceNumber
    {
        $now = now();

        DB::table('invoice_sequences')->insertOrIgnore([
            'organization_id' => $organizationId,
            'property_id' => $propertyId,
            'year' => $year,
            'last_number' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $row = DB::table('invoice_sequences')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if ($row === null) {
            throw new RuntimeException(
                "Could not acquire invoice sequence lock for property {$propertyId} year {$year}."
            );
        }

        $next = (int) $row->last_number + 1;

        DB::table('invoice_sequences')
            ->where('id', $row->id)
            ->update([
                'last_number' => $next,
                'updated_at' => $now,
            ]);

        return new InvoiceNumber($year, $next);
    }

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
    ): InvoiceDTO {
        $now = now();
        $issuedAtUtc = UtcTimestamp::of($issuedAt);

        $id = DB::table('invoices')->insertGetId([
            'organization_id' => $organizationId,
            'property_id' => $propertyId,
            'folio_id' => $folioId,
            'reservation_id' => $reservationId,
            'number' => $number->toString(),
            'sequence_year' => $number->year,
            'sequence_number' => $number->sequence,
            'locale' => $locale,
            'currency' => $currency,
            'subtotal_minor' => $subtotalMinor,
            'tax_total_minor' => $taxTotalMinor,
            'service_charge_total_minor' => $serviceChargeTotalMinor,
            'payments_total_minor' => $paymentsTotalMinor,
            'balance_due_minor' => $balanceDueMinor,
            'totals_snapshot' => json_encode($totalsSnapshot),
            'pdf_path' => $pdfPath,
            'issued_at' => $issuedAtUtc,
            'issued_by' => $issuedBy,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $stored = $this->find($organizationId, (int) $id);

        if ($stored === null) {
            throw new RuntimeException("Invoice {$id} could not be read back after insert.");
        }

        return $stored;
    }

    public function find(int $organizationId, int $invoiceId): ?InvoiceDTO
    {
        $row = DB::table('invoices')
            ->where('organization_id', $organizationId)
            ->where('id', $invoiceId)
            ->first();

        return $row === null ? null : $this->toDto($row);
    }

    /**
     * @return list<InvoiceDTO>
     */
    public function listForReservation(int $organizationId, int $reservationId): array
    {
        return DB::table('invoices')
            ->where('organization_id', $organizationId)
            ->where('reservation_id', $reservationId)
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): InvoiceDTO => $this->toDto($row))
            ->all();
    }

    private function toDto(object $row): InvoiceDTO
    {
        /** @var array<string, mixed> $snapshot */
        $snapshot = json_decode((string) $row->totals_snapshot, true) ?: [];

        return new InvoiceDTO(
            id: (int) $row->id,
            organizationId: (int) $row->organization_id,
            propertyId: (int) $row->property_id,
            folioId: (int) $row->folio_id,
            reservationId: (int) $row->reservation_id,
            number: (string) $row->number,
            sequenceYear: (int) $row->sequence_year,
            sequenceNumber: (int) $row->sequence_number,
            locale: (string) $row->locale,
            currency: (string) $row->currency,
            subtotalMinor: (int) $row->subtotal_minor,
            taxTotalMinor: (int) $row->tax_total_minor,
            serviceChargeTotalMinor: (int) $row->service_charge_total_minor,
            paymentsTotalMinor: (int) $row->payments_total_minor,
            balanceDueMinor: (int) $row->balance_due_minor,
            totalsSnapshot: $snapshot,
            pdfPath: (string) $row->pdf_path,
            issuedAt: (string) $row->issued_at,
            issuedBy: $row->issued_by !== null ? (int) $row->issued_by : null,
        );
    }
}
