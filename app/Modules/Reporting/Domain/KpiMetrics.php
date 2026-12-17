<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Domain;

/**
 * Immutable KPI metrics snapshot (task P2-14).
 *
 * All money values are integer minor units in `$currency` (zero floats).
 * Occupancy is stored as integer basis points (`10000` = `100.00%`).
 */
final readonly class KpiMetrics
{
    public function __construct(
        public string $currency,
        public int $availableRoomNights,
        public int $soldRoomNights,
        public int $outOfOrderNights,
        public int $roomRevenueMinor,
        public int $occupancyBps,
        public int $adrMinor,
        public int $revparMinor,
    ) {}

    /**
     * Pure integer rendering of basis points as a two-decimal percentage string (e.g. `7500` -> `"75.00"`).
     */
    public function occupancyPercent(): string
    {
        $sign = $this->occupancyBps < 0 ? '-' : '';
        $abs = abs($this->occupancyBps);
        $whole = intdiv($abs, 100);
        $frac = $abs % 100;

        return sprintf('%s%d.%02d', $sign, $whole, $frac);
    }

    /**
     * @return array{
     *     currency: string,
     *     available_room_nights: int,
     *     sold_room_nights: int,
     *     out_of_order_nights: int,
     *     room_revenue_minor: int,
     *     occupancy_bps: int,
     *     occupancy_percent: string,
     *     adr_minor: int,
     *     revpar_minor: int
     * }
     */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'available_room_nights' => $this->availableRoomNights,
            'sold_room_nights' => $this->soldRoomNights,
            'out_of_order_nights' => $this->outOfOrderNights,
            'room_revenue_minor' => $this->roomRevenueMinor,
            'occupancy_bps' => $this->occupancyBps,
            'occupancy_percent' => $this->occupancyPercent(),
            'adr_minor' => $this->adrMinor,
            'revpar_minor' => $this->revparMinor,
        ];
    }
}
