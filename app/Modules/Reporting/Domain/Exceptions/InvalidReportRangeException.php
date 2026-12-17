<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Domain\Exceptions;

use InvalidArgumentException;

/**
 * Thrown when a reporting date range is inverted, invalid, or exceeds the allowed window.
 */
final class InvalidReportRangeException extends InvalidArgumentException
{
    public static function inverted(string $startDate, string $endDate): self
    {
        return new self("Report start date ({$startDate}) must be on or before end date ({$endDate}).");
    }

    public static function exceedsMaxDays(int $dayCount, int $maxDays): self
    {
        return new self("Report date range spans {$dayCount} days, exceeding the maximum allowed {$maxDays} days.");
    }

    public static function invalidDate(string $value): self
    {
        return new self("Invalid report business date: \"{$value}\". Expected YYYY-MM-DD.");
    }
}
