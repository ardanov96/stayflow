<?php

declare(strict_types=1);

namespace App\Modules\Folio\Application\Actions;

use App\Modules\Folio\Application\Ports\InvoicePdfRenderer;
use App\Modules\Folio\Contracts\DTOs\InvoiceDTO;
use App\Modules\Folio\Contracts\FolioRepository;
use App\Modules\Folio\Contracts\InvoiceRepository;
use App\Modules\Folio\Domain\Exceptions\FolioNotFoundException;
use App\Modules\Folio\Domain\InvoiceSummary;
use App\Modules\Folio\Domain\InvoiceSummaryBuilder;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Modules\Platform\Contracts\MediaStorage;
use App\Modules\Reservations\Contracts\ReservationService;
use App\Support\Date\DateFormatter;
use App\Support\Date\PropertyClock;
use App\Support\Money\Money;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Issues a gapless invoice for a reservation's folio, renders its locale-aware
 * PDF, stores it privately via {@see MediaStorage}, audits issuance, and
 * optionally dispatches an invoice email after commit.
 */
final readonly class IssueInvoiceAction
{
    public function __construct(
        private FolioRepository $folios,
        private InvoiceRepository $invoices,
        private ReservationService $reservations,
        private InvoiceSummaryBuilder $summaryBuilder,
        private InvoicePdfRenderer $pdfRenderer,
        private MediaStorage $storage,
        private SendInvoiceEmailAction $sendEmail,
        private Auditor $auditor,
        private PropertyClock $clock,
    ) {}

    public function execute(
        int $organizationId,
        int $reservationId,
        string $locale = 'en',
        ?string $propertyName = null,
        ?string $guestName = null,
        ?string $recipientEmail = null,
        ?int $actorId = null,
        ?DateTimeImmutable $issuedAt = null,
    ): InvoiceDTO {
        $issuedAt ??= new DateTimeImmutable;
        $normalizedLocale = in_array($locale, ['en', 'id', 'zh'], true) ? $locale : 'en';

        $reservation = $this->reservations->find($reservationId);
        $reservationCode = $reservation !== null ? $reservation->code : 'RSV-'.$reservationId;
        $stayPeriod = $reservation !== null
            ? $reservation->arrival.' — '.$reservation->departure
            : '';

        $resolvedPropertyName = ($propertyName !== null && trim($propertyName) !== '')
            ? trim($propertyName)
            : 'Stayflow Property #'.($reservation !== null ? $reservation->propertyId : 0);

        $resolvedGuestName = ($guestName !== null && trim($guestName) !== '')
            ? trim($guestName)
            : 'Guest #'.($reservation !== null ? $reservation->guestId : 0);

        $issuedStayDate = $this->clock->today('UTC', $issuedAt);
        $year = $issuedStayDate->year;
        $issuedDateDisplay = (new DateFormatter($normalizedLocale))->date($issuedStayDate);

        // Retry up to 3 times on deadlock/lock-wait contention when issuing concurrently.
        $invoice = DB::transaction(function () use (
            $organizationId,
            $reservationId,
            $normalizedLocale,
            $resolvedPropertyName,
            $resolvedGuestName,
            $reservationCode,
            $stayPeriod,
            $issuedDateDisplay,
            $year,
            $issuedAt,
            $actorId,
        ): InvoiceDTO {
            $folio = $this->folios->findForReservation($organizationId, $reservationId);

            if ($folio === null) {
                throw FolioNotFoundException::forReservation($reservationId);
            }

            $summary = $this->summaryBuilder->build($folio);
            $number = $this->invoices->nextNumberForProperty($organizationId, $folio->propertyId, $year);

            $viewData = $this->buildViewData(
                invoiceNumber: $number->toString(),
                issuedDateDisplay: $issuedDateDisplay,
                propertyName: $resolvedPropertyName,
                guestName: $resolvedGuestName,
                reservationCode: $reservationCode,
                stayPeriod: $stayPeriod,
                summary: $summary,
            );

            $pdfBytes = $this->pdfRenderer->renderPdf($viewData, $normalizedLocale);
            $relativePath = sprintf(
                'invoices/org-%d/prop-%d/%s.pdf',
                $organizationId,
                $folio->propertyId,
                $number->toString(),
            );

            $storedPath = $this->storage->putPrivate($relativePath, $pdfBytes);

            $snapshot = $summary->toSnapshot() + [
                'property_name' => $resolvedPropertyName,
                'guest_name' => $resolvedGuestName,
                'reservation_code' => $reservationCode,
                'stay_period' => $stayPeriod,
                'issued_date_display' => $issuedDateDisplay,
            ];

            $invoice = $this->invoices->create(
                organizationId: $organizationId,
                propertyId: $folio->propertyId,
                folioId: (int) $folio->id,
                reservationId: $reservationId,
                number: $number,
                locale: $normalizedLocale,
                currency: $summary->currency,
                subtotalMinor: $summary->subtotal->amountMinor,
                taxTotalMinor: $summary->taxTotal->amountMinor,
                serviceChargeTotalMinor: $summary->serviceChargeTotal->amountMinor,
                paymentsTotalMinor: $summary->paymentsTotal->amountMinor,
                balanceDueMinor: $summary->balanceDue->amountMinor,
                totalsSnapshot: $snapshot,
                pdfPath: $storedPath,
                issuedAt: $issuedAt,
                issuedBy: $actorId,
            );

            $this->auditor->recordCustom(
                'folio.invoice.issued',
                new SubjectChange(
                    subjectId: $invoice->id,
                    subjectType: 'Invoice',
                    oldValues: null,
                    newValues: [
                        'number' => $invoice->number,
                        'folio_id' => $invoice->folioId,
                        'reservation_id' => $invoice->reservationId,
                        'locale' => $invoice->locale,
                        'balance_due_minor' => $invoice->balanceDueMinor,
                        'currency' => $invoice->currency,
                    ],
                    metadata: ['actor_id' => $actorId],
                ),
                new TenantHint(
                    organizationId: $organizationId,
                    propertyId: $folio->propertyId,
                ),
            );

            return $invoice;
        }, 3);

        if ($recipientEmail !== null && trim($recipientEmail) !== '') {
            $this->sendEmail->execute(
                organizationId: $organizationId,
                invoiceId: $invoice->id,
                recipientEmail: trim($recipientEmail),
                locale: $normalizedLocale,
            );
        }

        return $invoice;
    }

    /**
     * Build template view data for both PDF rendering and snapshot testing.
     *
     * @return array<string, mixed>
     */
    public function buildViewData(
        string $invoiceNumber,
        string $issuedDateDisplay,
        string $propertyName,
        string $guestName,
        string $reservationCode,
        string $stayPeriod,
        InvoiceSummary $summary,
    ): array {
        $lineItems = array_map(
            static fn (array $item): array => $item + [
                'amount_display' => (string) Money::ofMinor((int) $item['amount_minor'], (string) $item['currency']),
            ],
            $summary->lineItems,
        );

        $taxBreakdown = array_map(
            static fn (array $tax): array => $tax + [
                'amount_display' => (string) Money::ofMinor((int) $tax['amount_minor'], (string) $tax['currency']),
            ],
            $summary->taxBreakdown,
        );

        return [
            'invoiceNumber' => $invoiceNumber,
            'issuedDateDisplay' => $issuedDateDisplay,
            'propertyName' => $propertyName,
            'guestName' => $guestName,
            'reservationCode' => $reservationCode,
            'stayPeriod' => $stayPeriod,
            'lineItems' => $lineItems,
            'taxBreakdown' => $taxBreakdown,
            'subtotalDisplay' => (string) $summary->subtotal,
            'serviceChargeDisplay' => (string) $summary->serviceChargeTotal,
            'taxTotalDisplay' => (string) $summary->taxTotal,
            'grandTotalDisplay' => (string) $summary->grandTotal,
            'paymentsDisplay' => (string) $summary->paymentsTotal,
            'balanceDueDisplay' => (string) $summary->balanceDue,
        ];
    }
}
