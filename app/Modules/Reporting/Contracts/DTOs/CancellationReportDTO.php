<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Contracts\DTOs;

use App\Modules\Reporting\Domain\CsvReportExporter;

final readonly class CancellationReportDTO
{
    /**
     * @param  list<CancellationReportRowDTO>  $rows
     */
    public function __construct(
        public int $propertyId,
        public string $propertyName,
        public string $currency,
        public string $startDate,
        public string $endDate,
        public int $count,
        public int $cancelledCount,
        public int $noShowCount,
        public int $totalLostRevenueMinor,
        public int $totalFeesMinor,
        public array $rows,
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
            'count' => $this->count,
            'cancelled_count' => $this->cancelledCount,
            'no_show_count' => $this->noShowCount,
            'total_lost_revenue_minor' => $this->totalLostRevenueMinor,
            'total_fees_minor' => $this->totalFeesMinor,
            'rows' => array_map(
                static fn (CancellationReportRowDTO $row): array => $row->toArray(),
                $this->rows,
            ),
        ];
    }

    public function toCsv(): string
    {
        $headers = [
            'reservation_id',
            'code',
            'status',
            'source',
            'guest_name',
            'arrival',
            'departure',
            'nights',
            'original_total_minor',
            'fee_minor',
            'currency',
            'reason',
            'cancelled_at',
        ];

        $rows = array_map(
            static fn (CancellationReportRowDTO $row): array => [
                $row->reservationId,
                $row->code,
                $row->status,
                $row->source,
                $row->guestName,
                $row->arrival,
                $row->departure,
                $row->nights,
                $row->originalTotalMinor,
                $row->feeMinor,
                $row->currency,
                $row->reason,
                $row->cancelledAt,
            ],
            $this->rows,
        );

        return CsvReportExporter::export($headers, $rows);
    }
}
