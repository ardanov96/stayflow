<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Domain;

/**
 * Priority of a housekeeping task (task P2-12).
 */
enum TaskPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
