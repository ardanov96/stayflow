<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Contracts\DTOs;

/**
 * Immutable read-model snapshot for the PMS Tape Chart grid (task P2-06).
 */
final readonly class TapeChartDTO
{
    /**
     * @param  list<string>  $dates
     * @param  list<array{id: int, code: string, name: string, total_units: int}>  $roomTypes
     * @param  list<array{id: int, code: string, name: string}>  $ratePlans
     * @param  list<array{
     *     room_unit_id: int,
     *     room_type_id: int,
     *     room_type_code: string,
     *     room_type_name: string,
     *     number: string,
     *     floor: ?string,
     *     status: string,
     *     occupancy_state: string
     * }>  $rooms
     * @param  list<array{
     *     reservation_id: int,
     *     code: string,
     *     status: string,
     *     source: string,
     *     guest_id: int,
     *     guest_name: string,
     *     arrival: string,
     *     departure: string,
     *     adults: int,
     *     children: int,
     *     room_type_id: int,
     *     rate_plan_id: ?int,
     *     room_unit_id: ?int,
     *     total_minor: int,
     *     currency: string,
     *     version: int
     * }>  $bookings
     * @param  list<array{
     *     reservation_id: int,
     *     code: string,
     *     status: string,
     *     source: string,
     *     guest_id: int,
     *     guest_name: string,
     *     arrival: string,
     *     departure: string,
     *     adults: int,
     *     children: int,
     *     room_type_id: int,
     *     rate_plan_id: ?int,
     *     room_unit_id: ?int,
     *     total_minor: int,
     *     currency: string,
     *     version: int
     * }>  $unassigned
     * @param  list<array{id: int, name: string, email: ?string}>  $guests
     */
    public function __construct(
        public int $propertyId,
        public string $propertyName,
        public string $currency,
        public string $timezone,
        public string $businessDate,
        public string $startDate,
        public string $endDate,
        public array $dates,
        public array $roomTypes,
        public array $ratePlans,
        public array $rooms,
        public array $bookings,
        public array $unassigned,
        public array $guests,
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
            'timezone' => $this->timezone,
            'business_date' => $this->businessDate,
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
            'dates' => $this->dates,
            'room_types' => $this->roomTypes,
            'rate_plans' => $this->ratePlans,
            'rooms' => $this->rooms,
            'bookings' => $this->bookings,
            'unassigned' => $this->unassigned,
            'guests' => $this->guests,
        ];
    }
}
