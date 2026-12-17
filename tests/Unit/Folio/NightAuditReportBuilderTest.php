<?php

declare(strict_types=1);

use App\Modules\Folio\Domain\Exceptions\UnbalancedFolioException;
use App\Modules\Folio\Domain\FolioEntry;
use App\Modules\Folio\Domain\FolioEntryType;
use App\Modules\Folio\Domain\NightAuditReportBuilder;
use App\Support\Money\Money;

/**
 * Pure domain tests for NightAuditReportBuilder (task P2-13).
 */
it('aggregates daily room charges, taxes, other charges, payments, deposits, and refunds with exact integer math', function (): void {
    $entries = [
        new FolioEntry(1, 10, FolioEntryType::Charge, Money::ofMinor(1_000_000, 'IDR'), '2026-11-10', null, 'room'),
        new FolioEntry(2, 11, FolioEntryType::Charge, Money::ofMinor(750_000, 'IDR'), '2026-11-10', null, 'night_audit_room'),
        new FolioEntry(3, 10, FolioEntryType::Charge, Money::ofMinor(150_000, 'IDR'), '2026-11-10', null, 'minibar'),
        new FolioEntry(4, 10, FolioEntryType::Tax, Money::ofMinor(175_000, 'IDR'), '2026-11-10', null, 'pb1'),
        new FolioEntry(5, 10, FolioEntryType::Reversal, Money::ofMinor(-50_000, 'IDR'), '2026-11-10', 3, 'reversal'),
        new FolioEntry(6, 10, FolioEntryType::Payment, Money::ofMinor(-600_000, 'IDR'), '2026-11-10', null, 'cash'),
        new FolioEntry(7, 11, FolioEntryType::Deposit, Money::ofMinor(-300_000, 'IDR'), '2026-11-10', null, 'deposit:bank_transfer'),
        new FolioEntry(8, 11, FolioEntryType::Refund, Money::ofMinor(100_000, 'IDR'), '2026-11-10', null, 'refund:cash'),
    ];

    $summary = (new NightAuditReportBuilder)->build('IDR', $entries);

    // Room charges: 1,000,000 + 750,000 = 1,750,000
    // Taxes: 175,000
    // Other charges (minibar + reversal): 150,000 - 50,000 = 100,000
    // Payments (payment + deposit): 600,000 + 300,000 = 900,000
    // Refunds: 100,000
    // Net folio movement: 1,750,000 + 175,000 + 100,000 - 900,000 + 100,000 = 1,225,000
    expect($summary->totalRoomCharges->amountMinor)->toBe(1_750_000)
        ->and($summary->totalTaxes->amountMinor)->toBe(175_000)
        ->and($summary->totalOtherCharges->amountMinor)->toBe(100_000)
        ->and($summary->totalPayments->amountMinor)->toBe(900_000)
        ->and($summary->totalRefunds->amountMinor)->toBe(100_000)
        ->and($summary->netFolioMovement->amountMinor)->toBe(1_225_000)
        ->and($summary->entriesCount)->toBe(8);
});

it('rejects cross-currency folio entries during night audit aggregation', function (): void {
    $entries = [
        new FolioEntry(1, 10, FolioEntryType::Charge, Money::ofMinor(500_000, 'IDR'), '2026-11-10', null, 'room'),
        new FolioEntry(2, 11, FolioEntryType::Charge, Money::ofMinor(10_000, 'USD'), '2026-11-10', null, 'room'),
    ];

    expect(fn () => (new NightAuditReportBuilder)->build('IDR', $entries))
        ->toThrow(UnbalancedFolioException::class);
});
