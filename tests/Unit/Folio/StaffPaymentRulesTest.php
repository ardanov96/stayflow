<?php

declare(strict_types=1);

use App\Modules\Folio\Domain\Exceptions\ClosedFolioException;
use App\Modules\Folio\Domain\Exceptions\PaymentRuleViolationException;
use App\Modules\Folio\Domain\Exceptions\UnbalancedFolioException;
use App\Modules\Folio\Domain\Folio;
use App\Modules\Folio\Domain\InvoiceSummaryBuilder;
use App\Modules\Folio\Domain\PaymentMethod;
use App\Support\Money\Money;

/**
 * Pure domain tests for staff-recorded payments, deposits, and refunds (task P2-11).
 */
it('accepts offline staff methods and rejects gateway or unknown methods', function (): void {
    expect(PaymentMethod::fromStaffInput('cash'))->toBe(PaymentMethod::Cash)
        ->and(PaymentMethod::fromStaffInput('bank_transfer'))->toBe(PaymentMethod::BankTransfer)
        ->and(PaymentMethod::fromStaffInput('offline_card'))->toBe(PaymentMethod::OfflineCard)
        ->and(PaymentMethod::Gateway->isStaffOffline())->toBeFalse();

    expect(fn () => PaymentMethod::fromStaffInput('gateway'))
        ->toThrow(PaymentRuleViolationException::class)
        ->and(fn () => PaymentMethod::fromStaffInput('crypto'))
        ->toThrow(PaymentRuleViolationException::class);
});

it('enforces that regular payments cannot exceed the outstanding folio balance', function (): void {
    $folio = new Folio(1, 10, 100, 'IDR');
    $folio->postCharge(Money::ofMinor(1_000_000, 'IDR'), '2026-11-10', 'room', 1);

    // Partial and exact settlement are allowed.
    $folio->assertCanAcceptPayment(Money::ofMinor(600_000, 'IDR'));
    $folio->postPayment(Money::ofMinor(600_000, 'IDR'), '2026-11-10', 'cash', 1);

    $folio->assertCanAcceptPayment(Money::ofMinor(400_000, 'IDR'));

    // 1 minor unit above remaining balance is refused.
    expect(fn () => $folio->assertCanAcceptPayment(Money::ofMinor(400_001, 'IDR')))
        ->toThrow(PaymentRuleViolationException::class);

    // Zero or negative amounts are refused.
    expect(fn () => $folio->assertCanAcceptPayment(Money::ofMinor(0, 'IDR')))
        ->toThrow(PaymentRuleViolationException::class)
        ->and(fn () => $folio->assertCanAcceptPayment(Money::ofMinor(-100, 'IDR')))
        ->toThrow(PaymentRuleViolationException::class);

    // After full settlement, any further regular payment is refused.
    $folio->postPayment(Money::ofMinor(400_000, 'IDR'), '2026-11-10', 'bank_transfer', 1);
    expect($folio->balance()->amountMinor)->toBe(0)
        ->and(fn () => $folio->assertCanAcceptPayment(Money::ofMinor(1, 'IDR')))
        ->toThrow(PaymentRuleViolationException::class);
});

it('allows advance deposits up to stay or charge total and blocks over-depositing', function (): void {
    $folio = new Folio(1, 10, 100, 'IDR');
    $stayTotal = Money::ofMinor(2_000_000, 'IDR');

    // Collect 50% deposit before any room charges are posted.
    $folio->assertCanAcceptDeposit(Money::ofMinor(1_000_000, 'IDR'), $stayTotal);
    $folio->postDeposit(Money::ofMinor(1_000_000, 'IDR'), '2026-11-01', 'deposit:bank_transfer', 1);

    expect($folio->balance()->amountMinor)->toBe(-1_000_000)
        ->and($folio->netPaid()->amountMinor)->toBe(1_000_000);

    // Second deposit up to the remaining 1,000,000 is allowed, 1,000,001 is refused.
    $folio->assertCanAcceptDeposit(Money::ofMinor(1_000_000, 'IDR'), $stayTotal);

    expect(fn () => $folio->assertCanAcceptDeposit(Money::ofMinor(1_000_001, 'IDR'), $stayTotal))
        ->toThrow(PaymentRuleViolationException::class);
});

it('enforces refund cap against net paid and reconciles deposit, refund, and invoice summary math', function (): void {
    $folio = new Folio(1, 10, 100, 'IDR');
    $folio->postCharge(Money::ofMinor(1_000_000, 'IDR'), '2026-11-10', 'room', 1);
    $folio->postDeposit(Money::ofMinor(400_000, 'IDR'), '2026-11-05', 'deposit:bank_transfer', 1);
    $folio->postPayment(Money::ofMinor(600_000, 'IDR'), '2026-11-10', 'offline_card', 1);

    expect($folio->netPaid()->amountMinor)->toBe(1_000_000)
        ->and($folio->balance()->amountMinor)->toBe(0);

    // Refund 300,000 back to guest -> netPaid becomes 700,000, balance becomes +300,000.
    $folio->assertCanRefund(Money::ofMinor(300_000, 'IDR'));
    $folio->postRefund(Money::ofMinor(300_000, 'IDR'), '2026-11-11', 'refund:cash', 2);

    expect($folio->netPaid()->amountMinor)->toBe(700_000)
        ->and($folio->balance()->amountMinor)->toBe(300_000)
        ->and($folio->isBalanced())->toBeTrue();

    // InvoiceSummaryBuilder must reconcile identically with the folio balance.
    $summary = (new InvoiceSummaryBuilder)->build($folio);

    expect($summary->grandTotal->amountMinor)->toBe(1_000_000)
        ->and($summary->paymentsTotal->amountMinor)->toBe(700_000)
        ->and($summary->balanceDue->amountMinor)->toBe(300_000)
        ->and($summary->balanceDue->amountMinor)->toBe($folio->balance()->amountMinor);

    // Cannot refund more than remaining 700,000 net paid.
    expect(fn () => $folio->assertCanRefund(Money::ofMinor(700_001, 'IDR')))
        ->toThrow(PaymentRuleViolationException::class);
});

it('rejects payments, deposits, and refunds on closed folios or mismatched currencies', function (): void {
    $folio = new Folio(1, 10, 100, 'IDR');
    $folio->postCharge(Money::ofMinor(500_000, 'IDR'), '2026-11-10', 'room', 1);

    expect(fn () => $folio->assertCanAcceptPayment(Money::ofMinor(100, 'USD')))
        ->toThrow(UnbalancedFolioException::class)
        ->and(fn () => $folio->assertCanAcceptDeposit(Money::ofMinor(100, 'USD')))
        ->toThrow(UnbalancedFolioException::class)
        ->and(fn () => $folio->assertCanRefund(Money::ofMinor(100, 'USD')))
        ->toThrow(UnbalancedFolioException::class);

    $folio->close();

    expect(fn () => $folio->assertCanAcceptPayment(Money::ofMinor(100, 'IDR')))
        ->toThrow(ClosedFolioException::class)
        ->and(fn () => $folio->assertCanAcceptDeposit(Money::ofMinor(100, 'IDR')))
        ->toThrow(ClosedFolioException::class)
        ->and(fn () => $folio->assertCanRefund(Money::ofMinor(100, 'IDR')))
        ->toThrow(ClosedFolioException::class);
});
