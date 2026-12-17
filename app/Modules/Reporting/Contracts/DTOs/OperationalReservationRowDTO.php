<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Contracts\DTOs;

final readonly class OperationalReservationRowDTO
{
    /**
     * @param  list<string>  $roomTypes
     * @param  list<string>  $roomUnits
     */
    public function __construct(
        public int $reservationId,
        public string $code,
        public string $status,
        public string $source,
        public int $guestId,
        public string $guestName,
        public string $arrival,
        public string $departure,
        public int $nights,
        public int $adults,
        public int $children,
        public int $roomCount,
        public array $roomTypes,
        public array $roomUnits,
        public int $totalMinor,
        public int $folioBalanceMinor,
        public string $currency,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'reservation_id' => $this->reservationId,
            'code' => $this->code,
            'status' => $this->status,
            'source' => $this->source,
            'guest_id' => $this->guestId,
            'guest_name' => $this->guestName,
            'arrival' => $this->arrival,
            'departure' => $this->departure,
            'nights' => $this->nights,
            'adults' => $this->adults,
            'children' => $this->children,
            'room_count' => $this->roomCount,
            'room_types' => $this->roomTypes,
            'room_units' => $this->roomUnits,
            'total_minor' => $this->totalMinor,
            'folio_balance_minor' => $this->folioBalanceMinor,
            'currency' => $this->currency,
        ];
    }
}
