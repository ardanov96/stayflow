<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Services;

use App\Modules\Folio\Application\Actions\IssueInvoiceAction;
use App\Modules\Folio\Application\Actions\SendInvoiceEmailAction;
use App\Modules\Folio\Contracts\DTOs\InvoiceDTO;
use App\Modules\Folio\Contracts\InvoiceRepository;
use App\Modules\Folio\Contracts\InvoiceService;
use App\Modules\Folio\Domain\Exceptions\InvoiceNotFoundException;
use App\Modules\Platform\Contracts\MediaStorage;
use App\Modules\Platform\Contracts\OrganizationContext;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

final readonly class EloquentInvoiceService implements InvoiceService
{
    public function __construct(
        private IssueInvoiceAction $issueAction,
        private SendInvoiceEmailAction $sendEmailAction,
        private InvoiceRepository $invoices,
        private MediaStorage $storage,
        private OrganizationContext $organizationContext,
    ) {}

    public function issue(
        int $reservationId,
        string $locale = 'en',
        ?string $propertyName = null,
        ?string $guestName = null,
        ?string $recipientEmail = null,
        ?int $userId = null,
        ?DateTimeImmutable $issuedAt = null,
    ): InvoiceDTO {
        return $this->withOrganization(
            fn (int $organizationId): InvoiceDTO => $this->issueAction->execute(
                organizationId: $organizationId,
                reservationId: $reservationId,
                locale: $locale,
                propertyName: $propertyName,
                guestName: $guestName,
                recipientEmail: $recipientEmail,
                actorId: $userId,
                issuedAt: $issuedAt,
            ),
        );
    }

    public function find(int $invoiceId): ?InvoiceDTO
    {
        return $this->withOrganization(
            fn (int $organizationId): ?InvoiceDTO => $this->invoices->find($organizationId, $invoiceId),
        );
    }

    public function listForReservation(int $reservationId): array
    {
        return $this->withOrganization(
            fn (int $organizationId): array => $this->invoices->listForReservation($organizationId, $reservationId),
        );
    }

    public function downloadUrl(int $invoiceId, int $ttlMinutes = 15): string
    {
        $invoice = $this->find($invoiceId);

        if ($invoice === null) {
            throw InvoiceNotFoundException::forId($invoiceId);
        }

        return $this->storage->privateUrl($invoice->pdfPath, $ttlMinutes);
    }

    public function downloadPdf(int $invoiceId): string
    {
        $invoice = $this->find($invoiceId);

        if ($invoice === null) {
            throw InvoiceNotFoundException::forId($invoiceId);
        }

        $bytes = $this->storage->getPrivate($invoice->pdfPath);

        if ($bytes === null) {
            throw new RuntimeException("PDF artifact missing for invoice {$invoice->number}.");
        }

        return $bytes;
    }

    public function sendEmail(int $invoiceId, string $recipientEmail, ?string $locale = null): bool
    {
        return $this->withOrganization(
            fn (int $organizationId): bool => $this->sendEmailAction->execute(
                organizationId: $organizationId,
                invoiceId: $invoiceId,
                recipientEmail: $recipientEmail,
                locale: $locale,
            ),
        );
    }

    /**
     * @template T
     *
     * @param  callable(int): T  $callback
     * @return T
     */
    private function withOrganization(callable $callback): mixed
    {
        $organizationId = $this->organizationContext->current()?->organizationId;

        if ($organizationId === null) {
            throw new InvalidArgumentException(
                'A tenant context is required to work with invoices of the organization.'
            );
        }

        return $callback($organizationId);
    }
}
