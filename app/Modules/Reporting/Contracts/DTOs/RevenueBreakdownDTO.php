<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Contracts\DTOs;

use App\Modules\Reporting\Domain\CsvReportExporter;

final readonly class RevenueBreakdownDTO
{
    /**
     * @param  list<RevenueBucketDTO>  $bySource
     * @param  list<RevenueBucketDTO>  $byRatePlan
     */
    public function __construct(
        public int $propertyId,
        public string $propertyName,
        public string $currency,
        public string $startDate,
        public string $endDate,
        public int $totalRoomRevenueMinor,
        public int $totalTaxMinor,
        public int $totalOtherRevenueMinor,
        public int $totalRevenueMinor,
        public array $bySource,
        public array $byRatePlan,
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
            'totals' => [
                'room_revenue_minor' => $this->totalRoomRevenueMinor,
                'tax_minor' => $this->totalTaxMinor,
                'other_revenue_minor' => $this->totalOtherRevenueMinor,
                'total_revenue_minor' => $this->totalRevenueMinor,
                'currency' => $this->currency,
            ],
            'by_source' => array_map(
                static fn (RevenueBucketDTO $bucket): array => $bucket->toArray(),
                $this->bySource,
            ),
            'by_rate_plan' => array_map(
                static fn (RevenueBucketDTO $bucket): array => $bucket->toArray(),
                $this->byRatePlan,
            ),
        ];
    }

    public function toCsv(string $groupBy = 'all'): string
    {
        $headers = [
            'dimension',
            'key',
            'label',
            'currency',
            'room_revenue_minor',
            'tax_minor',
            'other_revenue_minor',
            'total_revenue_minor',
            'reservation_count',
        ];

        $rows = [];

        if ($groupBy === 'all' || $groupBy === 'source') {
            foreach ($this->bySource as $bucket) {
                $rows[] = [
                    'source',
                    $bucket->key,
                    $bucket->label,
                    $bucket->currency,
                    $bucket->roomRevenueMinor,
                    $bucket->taxMinor,
                    $bucket->otherRevenueMinor,
                    $bucket->totalRevenueMinor,
                    $bucket->reservationCount,
                ];
            }
        }

        if ($groupBy === 'all' || $groupBy === 'rate_plan') {
            foreach ($this->byRatePlan as $bucket) {
                $rows[] = [
                    'rate_plan',
                    $bucket->key,
                    $bucket->label,
                    $bucket->currency,
                    $bucket->roomRevenueMinor,
                    $bucket->taxMinor,
                    $bucket->otherRevenueMinor,
                    $bucket->totalRevenueMinor,
                    $bucket->reservationCount,
                ];
            }
        }

        return CsvReportExporter::export($headers, $rows);
    }
}
