<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain;

use InvalidArgumentException;
use Stringable;

/**
 * A gapless per-property invoice number (e.g. `INV-2026-000001`).
 */
final readonly class InvoiceNumber implements Stringable
{
    public function __construct(
        public int $year,
        public int $sequence,
    ) {
        if ($this->year < 2000 || $this->year > 9999) {
            throw new InvalidArgumentException("Invoice year must be a 4-digit year, got {$this->year}.");
        }

        if ($this->sequence < 1) {
            throw new InvalidArgumentException("Invoice sequence must be positive, got {$this->sequence}.");
        }
    }

    public function toString(): string
    {
        return sprintf('INV-%04d-%06d', $this->year, $this->sequence);
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
