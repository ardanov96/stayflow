<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts;

use App\Modules\Folio\Contracts\DTOs\InvoiceDTO;
use DateTimeImmutable;

/**
 * Public contract for issuing, downloading, and emailing folio invoices (task P2-10).
 */
interface InvoiceService
{
    /**
     * Issue a new gapless invoice for a reservation's folio, render and privately
     * store its locale-aware PDF, and optionally email it after commit.
     */
    public function issue(
        int $reservationId,
        string $locale = 'en',
        ?string $propertyName = null,
        ?string $guestName = null,
        ?string $recipientEmail = null,
        ?int $userId = null,
        ?DateTimeImmutable $issuedAt = null,
    ): InvoiceDTO;

    public function find(int $invoiceId): ?InvoiceDTO;

    /**
     * @return list<InvoiceDTO>
     */
    public function listForReservation(int $reservationId): array;

    /**
     * Signed temporary URL for downloading the private PDF.
     */
    public function downloadUrl(int $invoiceId, int $ttlMinutes = 15): string;

    /**
     * Raw PDF bytes from private storage.
     */
    public function downloadPdf(int $invoiceId): string;

    /**
     * Email an already-issued invoice PDF to a recipient via NotificationDispatcher.
     */
    public function sendEmail(int $invoiceId, string $recipientEmail, ?string $locale = null): bool;
}
