<?php

declare(strict_types=1);

use App\Modules\Folio\Domain\Folio;
use App\Modules\Folio\Domain\InvoiceNumber;
use App\Modules\Folio\Domain\InvoiceSummaryBuilder;
use App\Support\Money\Money;

/**
 * Pure domain tests for invoice numbering and folio invoice summary math (task P2-10).
 */
it('formats gapless invoice numbers consistently and rejects invalid values', function (): void {
    expect((new InvoiceNumber(2026, 1))->toString())->toBe('INV-2026-000001')
        ->and((new InvoiceNumber(2026, 42))->toString())->toBe('INV-2026-000042')
        ->and((new InvoiceNumber(2026, 123456))->toString())->toBe('INV-2026-123456');

    expect(fn () => new InvoiceNumber(2026, 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new InvoiceNumber(1999, 1))->toThrow(InvalidArgumentException::class);
});

it('builds an exact invoice summary with tax and service charge breakdown reconciling with the folio balance', function (): void {
    $folio = new Folio(1, 10, 99, 'IDR');

    $charge = $folio->postCharge(Money::ofMinor(1_000_000, 'IDR'), '2026-11-10', 'room', 5);
    $folio->assignEntryId(0, 1);

    $folio->postTax(
        Money::ofMinor(100_000, 'IDR'),
        '2026-11-10',
        'service_charge',
        5,
        ['name' => 'Service Charge 10%', 'kind' => 'service_charge', 'rate_bps' => 1000],
    );
    $folio->assignEntryId(1, 2);

    $folio->postTax(
        Money::ofMinor(110_000, 'IDR'),
        '2026-11-10',
        'pb1',
        5,
        ['name' => 'PB1 Hotel Tax 10%', 'kind' => 'tax', 'rate_bps' => 1000],
    );
    $folio->assignEntryId(2, 3);

    $folio->postPayment(Money::ofMinor(500_000, 'IDR'), '2026-11-10', 'bank_transfer', 5);
    $folio->assignEntryId(3, 4);

    $folio->reverse($charge, Money::ofMinor(200_000, 'IDR'), '2026-11-10', 'discount_correction', 5);
    $folio->assignEntryId(4, 5);

    $summary = (new InvoiceSummaryBuilder)->build($folio);

    // Net subtotal: 1,000,000 - 200,000 reversal = 800,000
    // Service charge: 100,000; Tax: 110,000 -> Grand total = 1,010,000
    // Payments received: 500,000 -> Balance due = 510,000 === folio.balance
    expect($summary->subtotal->amountMinor)->toBe(800_000)
        ->and($summary->serviceChargeTotal->amountMinor)->toBe(100_000)
        ->and($summary->taxTotal->amountMinor)->toBe(110_000)
        ->and($summary->grandTotal->amountMinor)->toBe(1_010_000)
        ->and($summary->paymentsTotal->amountMinor)->toBe(500_000)
        ->and($summary->balanceDue->amountMinor)->toBe(510_000)
        ->and($summary->balanceDue->amountMinor)->toBe($folio->balance()->amountMinor)
        ->and($summary->lineItems)->toHaveCount(5)
        ->and($summary->taxBreakdown)->toBe([
            [
                'label' => 'Service Charge 10%',
                'kind' => 'service_charge',
                'amount_minor' => 100_000,
                'currency' => 'IDR',
            ],
            [
                'label' => 'PB1 Hotel Tax 10%',
                'kind' => 'tax',
                'amount_minor' => 110_000,
                'currency' => 'IDR',
            ],
        ]);
});
