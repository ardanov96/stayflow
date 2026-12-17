<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Domain;

use App\Modules\Catalog\Domain\Room\RoomUnitStatus;

/**
 * Operational housekeeping task categories (task P2-12).
 */
enum TaskType: string
{
    case CheckoutClean = 'checkout_clean';
    case StayoverClean = 'stayover_clean';
    case DeepClean = 'deep_clean';
    case Inspection = 'inspection';
    case Maintenance = 'maintenance';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /**
     * Target room cleanliness state automatically applied when this task completes,
     * or null when completion does not directly change cleanliness.
     */
    public function roomStatusOnCompletion(): ?RoomUnitStatus
    {
        return match ($this) {
            self::CheckoutClean, self::StayoverClean, self::DeepClean => RoomUnitStatus::Clean,
            self::Inspection => RoomUnitStatus::Inspected,
            self::Maintenance => null,
        };
    }
}
