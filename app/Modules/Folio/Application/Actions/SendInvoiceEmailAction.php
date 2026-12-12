<?php

declare(strict_types=1);

namespace App\Modules\Folio\Application\Actions;

use App\Modules\Folio\Contracts\InvoiceRepository;
use App\Modules\Folio\Domain\Exceptions\InvoiceNotFoundException;
use App\Modules\Folio\Infrastructure\Notifications\InvoiceIssuedMail;
use App\Modules\Platform\Application\Notifications\Notification;
use App\Modules\Platform\Application\Notifications\NotificationDispatcher;
use App\Support\Money\Money;

/**
 * Dispatches an issued invoice PDF email via {@see NotificationDispatcher}.
 */
final readonly class SendInvoiceEmailAction
{
    public function __construct(
        private InvoiceRepository $invoices,
        private NotificationDispatcher $notifications,
    ) {}

    public function execute(
        int $organizationId,
        int $invoiceId,
        string $recipientEmail,
        ?string $locale = null,
    ): bool {
        $invoice = $this->invoices->find($organizationId, $invoiceId);

        if ($invoice === null) {
            throw InvoiceNotFoundException::forId($invoiceId);
        }

        $targetLocale = ($locale !== null && in_array($locale, ['en', 'id', 'zh'], true))
            ? $locale
            : $invoice->locale;

        $grandTotalMinor = (int) ($invoice->totalsSnapshot['grand_total_minor']
            ?? ($invoice->subtotalMinor + $invoice->taxTotalMinor + $invoice->serviceChargeTotalMinor));

        $propertyName = isset($invoice->totalsSnapshot['property_name']) && (string) $invoice->totalsSnapshot['property_name'] !== ''
            ? (string) $invoice->totalsSnapshot['property_name']
            : 'Stayflow';

        $deliveries = $this->notifications->dispatch(new Notification(
            organizationId: $organizationId,
            propertyId: $invoice->propertyId,
            channel: 'mail',
            mailable: InvoiceIssuedMail::class,
            locale: $targetLocale,
            arguments: [
                'invoiceNumber' => $invoice->number,
                'propertyName' => $propertyName,
                'grandTotalDisplay' => (string) Money::ofMinor($grandTotalMinor, $invoice->currency),
                'balanceDueDisplay' => (string) Money::ofMinor($invoice->balanceDueMinor, $invoice->currency),
                'pdfPath' => $invoice->pdfPath,
            ],
            recipients: [trim($recipientEmail)],
        ));

        return $deliveries !== [] && $deliveries[0]->status === 'sent';
    }
}
