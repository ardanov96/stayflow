<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Contracts\DTOs;

use App\Modules\Reporting\Domain\CsvReportExporter;

final readonly class OperationalListReportDTO
{
    /**
     * @param  list<OperationalReservationRowDTO>  $rows
     */
    public function __construct(
        public string $reportType,
        public int $propertyId,
        public string $propertyName,
        public string $currency,
        public string $startDate,
        public string $endDate,
        public int $count,
        public int $totalRooms,
        public array $rows,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'report_type' => $this->reportType,
            'property_id' => $this->propertyId,
            'property_name' => $this->propertyName,
            'currency' => $this->currency,
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
            'count' => $this->count,
            'total_rooms' => $this->totalRooms,
            'rows' => array_map(
                static fn (OperationalReservationRowDTO $row): array => $row->toArray(),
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
            'adults',
            'children',
            'room_count',
            'room_types',
            'room_units',
            'total_minor',
            'folio_balance_minor',
            'currency',
        ];

        $rows = array_map(
            static fn (OperationalReservationRowDTO $row): array => [
                $row->reservationId,
                $row->code,
                $row->status,
                $row->source,
                $row->guestName,
                $row->arrival,
                $row->departure,
                $row->nights,
                $row->adults,
                $row->children,
                $row->roomCount,
                implode('; ', $row->roomTypes),
                implode('; ', $row->roomUnits),
                $row->totalMinor,
                $row->folioBalanceMinor,
                $row->currency,
            ],
            $this->rows,
        );

        return CsvReportExporter::export($headers, $rows);
    }
}
