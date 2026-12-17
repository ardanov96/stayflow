<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Domain;

use App\Support\Date\StayDate;
use InvalidArgumentException;

/**
 * Pure domain value object representing an inclusive out-of-order date range
 * for a physical room unit (task P2-12).
 */
final readonly class OutOfOrderRangePolicy
{
    public StayDate $startDate;

    public StayDate $endDate;

    public string $reason;

    public function __construct(string $startDate, string $endDate, string $reason)
    {
        $start = StayDate::fromString($startDate);
        $end = StayDate::fromString($endDate);

        if ($start->isAfter($end)) {
            throw new InvalidArgumentException("Out-of-order start date {$startDate} cannot be after end date {$endDate}.");
        }

        $trimmedReason = trim($reason);

        if ($trimmedReason === '' || strlen($trimmedReason) > 255) {
            throw new InvalidArgumentException('Out-of-order reason must be between 1 and 255 characters.');
        }

        $this->startDate = $start;
        $this->endDate = $end;
        $this->reason = $trimmedReason;
    }

    /**
     * Whether this inclusive range overlaps another inclusive range [otherStart, otherEnd].
     */
    public function overlaps(StayDate $otherStart, StayDate $otherEnd): bool
    {
        return ! $this->endDate->isBefore($otherStart) && ! $this->startDate->isAfter($otherEnd);
    }

    /**
     * Whether a given property business date falls inside [startDate, endDate] inclusive.
     */
    public function coversDate(StayDate $date): bool
    {
        return ! $date->isBefore($this->startDate) && ! $date->isAfter($this->endDate);
    }
}
