<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain;

use App\Support\Money\Money;

/**
 * Immutable financial snapshot of a folio at the moment an invoice is issued.
 */
final readonly class InvoiceSummary
{
    /**
     * @param  list<array{date: string, type: string, source: string, amount_minor: int, currency: string}>  $lineItems
     * @param  list<array{label: string, kind: string, amount_minor: int, currency: string}>  $taxBreakdown
     */
    public function __construct(
        public string $currency,
        public Money $subtotal,
        public Money $taxTotal,
        public Money $serviceChargeTotal,
        public Money $grandTotal,
        public Money $paymentsTotal,
        public Money $balanceDue,
        public array $lineItems,
        public array $taxBreakdown,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toSnapshot(): array
    {
        return [
            'currency' => $this->currency,
            'subtotal_minor' => $this->subtotal->amountMinor,
            'tax_total_minor' => $this->taxTotal->amountMinor,
            'service_charge_total_minor' => $this->serviceChargeTotal->amountMinor,
            'grand_total_minor' => $this->grandTotal->amountMinor,
            'payments_total_minor' => $this->paymentsTotal->amountMinor,
            'balance_due_minor' => $this->balanceDue->amountMinor,
            'line_items' => $this->lineItems,
            'tax_breakdown' => $this->taxBreakdown,
        ];
    }
}
