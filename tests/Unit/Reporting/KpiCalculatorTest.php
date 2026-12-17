<?php

declare(strict_types=1);

use App\Modules\Reporting\Domain\CsvReportExporter;
use App\Modules\Reporting\Domain\Exceptions\InvalidReportRangeException;
use App\Modules\Reporting\Domain\KpiCalculator;
use App\Modules\Reporting\Domain\ReportDateRange;

/**
 * Pure domain tests for Reporting KPI formulas, date ranges, and CSV export (task P2-14).
 */
it('computes exact Occupancy, ADR, and RevPAR using integer math and HALF_EVEN rounding', function (): void {
    $calculator = new KpiCalculator;

    // 4 available, 3 sold, 1 OOO, IDR 3,500,000 net room revenue
    $metrics = $calculator->calculate(
        currency: 'IDR',
        availableRoomNights: 4,
        soldRoomNights: 3,
        outOfOrderNights: 1,
        roomRevenueMinor: 3_500_000,
    );

    expect($metrics->availableRoomNights)->toBe(4)
        ->and($metrics->soldRoomNights)->toBe(3)
        ->and($metrics->outOfOrderNights)->toBe(1)
        ->and($metrics->occupancyBps)->toBe(7500)
        ->and($metrics->occupancyPercent())->toBe('75.00')
        ->and($metrics->adrMinor)->toBe(1_166_667) // 3,500,000 / 3 = 1,166,666.666...
        ->and($metrics->revparMinor)->toBe(875_000); // 3,500,000 / 4 = 875,000

    // Half-even tie breaking on ADR: 5 / 2 = 2.5 -> rounds to 2 (even); 7 / 2 = 3.5 -> rounds to 4 (even)
    $tieDown = $calculator->calculate('USD', 2, 2, 0, 5);
    $tieUp = $calculator->calculate('USD', 2, 2, 0, 7);

    expect($tieDown->adrMinor)->toBe(2)
        ->and($tieDown->revparMinor)->toBe(2)
        ->and($tieUp->adrMinor)->toBe(4)
        ->and($tieUp->revparMinor)->toBe(4);

    // Half-even tie breaking on occupancy bps:
    // 1 / 20000 = 0.5 bps -> 0 (even); 3 / 20000 = 1.5 bps -> 2 (even)
    $occEvenDown = $calculator->calculate('IDR', 20_000, 1, 0, 0);
    $occEvenUp = $calculator->calculate('IDR', 20_000, 3, 0, 0);

    expect($occEvenDown->occupancyBps)->toBe(0)
        ->and($occEvenUp->occupancyBps)->toBe(2);
});

it('handles zero denominators safely without division by zero', function (): void {
    $calculator = new KpiCalculator;

    $zeroSold = $calculator->calculate('IDR', 10, 0, 0, 0);
    expect($zeroSold->occupancyBps)->toBe(0)
        ->and($zeroSold->occupancyPercent())->toBe('0.00')
        ->and($zeroSold->adrMinor)->toBe(0)
        ->and($zeroSold->revparMinor)->toBe(0);

    $allOutOfOrder = $calculator->calculate('IDR', 0, 0, 10, 0);
    expect($allOutOfOrder->occupancyBps)->toBe(0)
        ->and($allOutOfOrder->adrMinor)->toBe(0)
        ->and($allOutOfOrder->revparMinor)->toBe(0);
});

it('rejects negative room-night counters', function (): void {
    $calculator = new KpiCalculator;

    expect(fn () => $calculator->calculate('IDR', -1, 0, 0, 0))
        ->toThrow(InvalidArgumentException::class);
});

it('allocates weighted minor units with zero rounding loss for positive and negative totals', function (): void {
    $calculator = new KpiCalculator;

    $parts = $calculator->allocateWeighted(100, 'IDR', [1, 1, 1]);
    expect($parts)->toBe([34, 33, 33])
        ->and(array_sum($parts))->toBe(100);

    $negParts = $calculator->allocateWeighted(-100, 'IDR', [1, 1, 1]);
    expect($negParts)->toBe([-34, -33, -33])
        ->and(array_sum($negParts))->toBe(-100);

    // Zero-weight buckets never steal remainder minor units.
    $withZero = $calculator->allocateWeighted(100, 'IDR', [0, 1, 2]);
    expect($withZero)->toBe([0, 34, 66])
        ->and(array_sum($withZero))->toBe(100);
});

it('validates report date ranges and enumerates inclusive business dates', function (): void {
    $range = ReportDateRange::fromStrings('2026-11-10', '2026-11-12');

    expect($range->dayCount())->toBe(3)
        ->and($range->dates())->toBe(['2026-11-10', '2026-11-11', '2026-11-12']);

    expect(fn () => ReportDateRange::fromStrings('2026-11-12', '2026-11-10'))
        ->toThrow(InvalidReportRangeException::class);

    expect(fn () => ReportDateRange::fromStrings('2026-02-30', '2026-03-01'))
        ->toThrow(InvalidReportRangeException::class);

    expect(fn () => ReportDateRange::fromStrings('2026-01-01', '2027-01-05'))
        ->toThrow(InvalidReportRangeException::class);
});

it('exports RFC 4180 CSV and neutralizes spreadsheet formula injection while preserving numbers', function (): void {
    $csv = CsvReportExporter::export(
        ['guest', 'amount', 'rate', 'note'],
        [
            ["=CMD|' /C calc'!A0", -500_000, '75.00', '+1+1'],
            ['@SUM(A1:A2)', 1_250_000, '0.00', '-1+2'],
            ['Jane, "VIP" Doe', 0, '100.00', "\tinjected"],
        ],
    );

    $lines = preg_split('/\r\n|\n/', trim($csv));

    expect($lines)->toHaveCount(4)
        ->and($lines[0])->toBe('guest,amount,rate,note')
        ->and($lines[1])->toBe("\"'=CMD|' /C calc'!A0\",-500000,75.00,'+1+1")
        ->and($lines[2])->toBe("'@SUM(A1:A2),1250000,0.00,'-1+2")
        ->and($lines[3])->toBe('"Jane, ""VIP"" Doe",0,100.00,"\''."\t".'injected"');
});
