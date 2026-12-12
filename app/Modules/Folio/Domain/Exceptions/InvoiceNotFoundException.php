<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain\Exceptions;

use RuntimeException;

final class InvoiceNotFoundException extends RuntimeException
{
    public static function forId(int $invoiceId): self
    {
        return new self("The invoice {$invoiceId} does not exist.");
    }
}
