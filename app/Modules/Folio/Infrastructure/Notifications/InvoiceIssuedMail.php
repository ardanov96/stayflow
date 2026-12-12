<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Notifications;

use App\Modules\Platform\Contracts\MediaStorage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Locale-aware invoice email with the privately stored PDF attached.
 *
 * Queued on the `emails` queue per docs/ARCHITECTURE.md §13. Reads the PDF
 * from {@see MediaStorage} at send time so binary PDF bytes are never
 * serialized onto the queue payload.
 */
class InvoiceIssuedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $invoiceNumber,
        public string $propertyName,
        public string $grandTotalDisplay,
        public string $balanceDueDisplay,
        public string $pdfPath,
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('email.invoice_issued_subject', [
                'number' => $this->invoiceNumber,
                'property' => $this->propertyName,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.folio.invoice-issued',
            with: [
                'invoiceNumber' => $this->invoiceNumber,
                'propertyName' => $this->propertyName,
                'grandTotalDisplay' => $this->grandTotalDisplay,
                'balanceDueDisplay' => $this->balanceDueDisplay,
            ],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $pdfBytes = app(MediaStorage::class)->getPrivate($this->pdfPath);

        if ($pdfBytes === null) {
            return [];
        }

        return [
            Attachment::fromData(
                static fn (): string => $pdfBytes,
                $this->invoiceNumber.'.pdf',
            )->withMime('application/pdf'),
        ];
    }
}
