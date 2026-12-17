<?php

declare(strict_types=1);

namespace App\Modules\Platform\Domain\Import;

use InvalidArgumentException;

/**
 * Supported generic CSV import entities (task P2-16, OQ-04).
 */
enum ImportEntityType: string
{
    case RoomTypes = 'room_types';
    case RatePlans = 'rate_plans';
    case Guests = 'guests';
    case Reservations = 'reservations';

    public static function fromString(string $value): self
    {
        return self::tryFrom($value) ?? throw new InvalidArgumentException(
            "Unsupported import entity '{$value}'. Expected one of: room_types, rate_plans, guests, reservations."
        );
    }

    /**
     * Columns that must exist in the CSV header row.
     *
     * @return list<string>
     */
    public function requiredColumns(): array
    {
        return match ($this) {
            self::RoomTypes => ['code', 'name', 'base_occupancy', 'max_adults', 'total_units'],
            self::RatePlans => ['code', 'name'],
            self::Guests => ['first_name', 'last_name'],
            self::Reservations => [
                'external_ref',
                'room_type_code',
                'rate_plan_code',
                'arrival',
                'departure',
                'adults',
                'guest_first_name',
                'guest_last_name',
            ],
        };
    }

    /**
     * Full ordered columns for downloadable generic CSV templates.
     *
     * @return list<string>
     */
    public function templateColumns(): array
    {
        return match ($this) {
            self::RoomTypes => [
                'code',
                'name',
                'base_occupancy',
                'max_adults',
                'max_children',
                'total_units',
                'status',
            ],
            self::RatePlans => [
                'code',
                'name',
                'meal_plan',
                'is_active',
                'sort_order',
            ],
            self::Guests => [
                'first_name',
                'last_name',
                'email',
                'phone',
                'country',
                'language',
            ],
            self::Reservations => [
                'external_ref',
                'room_type_code',
                'rate_plan_code',
                'arrival',
                'departure',
                'adults',
                'children',
                'guest_email',
                'guest_first_name',
                'guest_last_name',
                'guest_phone',
            ],
        };
    }

    public function templateCsv(): string
    {
        $header = implode(',', $this->templateColumns());

        $sample = match ($this) {
            self::RoomTypes => 'DLX-K,Deluxe King,2,3,1,10,active',
            self::RatePlans => 'BAR,Best Available Rate,breakfast,true,1',
            self::Guests => 'Wayan,Putu,wayan@example.com,+6281234567890,ID,id',
            self::Reservations => 'LEG-2026-001,DLX-K,BAR,2026-12-20,2026-12-22,2,0,wayan@example.com,Wayan,Putu,+6281234567890',
        };

        return $header."\n".$sample."\n";
    }
}
