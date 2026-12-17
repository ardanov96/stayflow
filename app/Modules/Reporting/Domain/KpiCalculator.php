<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Domain;

use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Pure domain calculator for hotel KPI formulas per docs/DOMAIN_MODEL.md §4 (task P2-14):
 *
 *  - **Available room-nights** = units × nights in range − out-of-order nights.
 *  - **Occupancy %** (basis points) = sold room-nights / available room-nights × 10,000 (HALF_EVEN).
 *  - **ADR** = room revenue / sold room-nights (HALF_EVEN, minor units).
 *  - **RevPAR** = room revenue / available room-nights (HALF_EVEN, minor units).
 *
 * Uses integer minor-unit {@see Money} and arbitrary-precision {@see BigDecimal}; never floats.
 */
final class KpiCalculator
{
    public function calculate(
        string $currency,
        int $availableRoomNights,
        int $soldRoomNights,
        int $outOfOrderNights,
        int $roomRevenueMinor,
    ): KpiMetrics {
        if ($availableRoomNights < 0 || $soldRoomNights < 0 || $outOfOrderNights < 0) {
            throw new InvalidArgumentException('Room-night counters must be non-negative.');
        }

        // Validate ISO 4217 currency through Money.
        $roomRevenue = Money::ofMinor($roomRevenueMinor, $currency);

        $occupancyBps = $availableRoomNights === 0
            ? 0
            : BigDecimal::of($soldRoomNights)
                ->multipliedBy(10000)
                ->dividedBy($availableRoomNights, 0, RoundingMode::HALF_EVEN)
                ->toInt();

        $adrMinor = $soldRoomNights === 0
            ? 0
            : $roomRevenue->dividedBy($soldRoomNights, RoundingMode::HALF_EVEN)->amountMinor;

        $revparMinor = $availableRoomNights === 0
            ? 0
            : $roomRevenue->dividedBy($availableRoomNights, RoundingMode::HALF_EVEN)->amountMinor;

        return new KpiMetrics(
            currency: $roomRevenue->currencyCode,
            availableRoomNights: $availableRoomNights,
            soldRoomNights: $soldRoomNights,
            outOfOrderNights: $outOfOrderNights,
            roomRevenueMinor: $roomRevenue->amountMinor,
            occupancyBps: $occupancyBps,
            adrMinor: $adrMinor,
            revparMinor: $revparMinor,
        );
    }

    /**
     * Exact integer allocation of a signed minor-unit total across weighted buckets
     * (preserving the exact sum with zero rounding loss).
     *
     * @param  non-empty-list<int>  $weights  Non-negative integer weights (if all zero, split equally)
     * @return non-empty-list<int>
     */
    public function allocateWeighted(int $amountMinor, string $currency, array $weights): array
    {
        $count = count($weights);

        if ($count === 1) {
            return [$amountMinor];
        }

        $totalWeight = array_sum($weights);

        if ($totalWeight <= 0) {
            $weights = array_fill(0, $count, 1);
        }

        // BrickMoney::allocate() expects positive integer ratios; filter out zero-weight buckets
        // and keep them at 0 so they never steal remainder units.
        $nonZeroIndices = [];
        $ratios = [];

        foreach ($weights as $index => $weight) {
            if ($weight > 0) {
                $nonZeroIndices[] = $index;
                $ratios[] = $weight;
            }
        }

        $result = array_fill(0, $count, 0);

        if ($nonZeroIndices === []) {
            $nonZeroIndices = range(0, $count - 1);
            $ratios = array_fill(0, $count, 1);
        }

        $sign = $amountMinor < 0 ? -1 : 1;
        $absMoney = Money::ofMinor(abs($amountMinor), $currency);
        $allocated = $absMoney->toBrick()->allocate(...$ratios);

        foreach ($allocated as $pos => $part) {
            $targetIndex = $nonZeroIndices[$pos];
            $partMinor = Money::of($part->getAmount()->__toString(), $currency)->amountMinor;
            $result[$targetIndex] = $sign * $partMinor;
        }

        return $result;
    }
}
