<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Contracts\DTOs;

use App\Modules\Reporting\Domain\CsvReportExporter;
use App\Modules\Reporting\Domain\KpiMetrics;

final readonly class KpiReportDTO
{
    /**
     * @param  list<DailyKpiRowDTO>  $daily
     */
    public function __construct(
        public int $propertyId,
        public string $propertyName,
        public string $currency,
        public string $startDate,
        public string $endDate,
        public KpiMetrics $totals,
        public array $daily,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'property_id' => $this->propertyId,
            'property_name' => $this->propertyName,
            'currency' => $this->currency,
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
            'totals' => $this->totals->toArray(),
            'daily' => array_map(
                static fn (DailyKpiRowDTO $row): array => $row->toArray(),
                $this->daily,
            ),
        ];
    }

    public function toCsv(): string
    {
        $headers = [
            'date',
            'currency',
            'available_room_nights',
            'sold_room_nights',
            'out_of_order_nights',
            'occupancy_bps',
            'occupancy_percent',
            'room_revenue_minor',
            'adr_minor',
            'revpar_minor',
        ];

        $rows = [];

        foreach ($this->daily as $day) {
            $m = $day->metrics;
            $rows[] = [
                $day->date,
                $m->currency,
                $m->availableRoomNights,
                $m->soldRoomNights,
                $m->outOfOrderNights,
                $m->occupancyBps,
                $m->occupancyPercent(),
                $m->roomRevenueMinor,
                $m->adrMinor,
                $m->revparMinor,
            ];
        }

        $t = $this->totals;
        $rows[] = [
            'TOTAL',
            $t->currency,
            $t->availableRoomNights,
            $t->soldRoomNights,
            $t->outOfOrderNights,
            $t->occupancyBps,
            $t->occupancyPercent(),
            $t->roomRevenueMinor,
            $t->adrMinor,
            $t->revparMinor,
        ];

        return CsvReportExporter::export($headers, $rows);
    }
}
