<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Domain;

use App\Modules\Reporting\Domain\Exceptions\InvalidReportRangeException;
use App\Support\Date\StayDate;
use InvalidArgumentException;

/**
 * Inclusive business-date range for property reports (task P2-14).
 *
 * Reports use business dates (never wall-clock timestamps), per docs/DOMAIN_MODEL.md §4.
 */
final readonly class ReportDateRange
{
    public const DEFAULT_MAX_DAYS = 366;

    private function __construct(
        public StayDate $start,
        public StayDate $end,
    ) {}

    public static function fromStrings(
        string $startDate,
        string $endDate,
        int $maxDays = self::DEFAULT_MAX_DAYS,
    ): self {
        try {
            $start = StayDate::fromString($startDate);
        } catch (InvalidArgumentException) {
            throw InvalidReportRangeException::invalidDate($startDate);
        }

        try {
            $end = StayDate::fromString($endDate);
        } catch (InvalidArgumentException) {
            throw InvalidReportRangeException::invalidDate($endDate);
        }

        if ($start->isAfter($end)) {
            throw InvalidReportRangeException::inverted($start->toString(), $end->toString());
        }

        $dayCount = $start->nightsUntil($end) + 1;

        if ($dayCount > $maxDays) {
            throw InvalidReportRangeException::exceedsMaxDays($dayCount, $maxDays);
        }

        return new self($start, $end);
    }

    public static function singleDay(string $businessDate): self
    {
        return self::fromStrings($businessDate, $businessDate);
    }

    public function startDate(): string
    {
        return $this->start->toString();
    }

    public function endDate(): string
    {
        return $this->end->toString();
    }

    public function dayCount(): int
    {
        return $this->start->nightsUntil($this->end) + 1;
    }

    /**
     * Inclusive list of every business date in `[start, end]` as `Y-m-d` strings.
     *
     * @return list<string>
     */
    public function dates(): array
    {
        $exclusiveEnd = $this->end->plusDays(1);

        return array_map(
            static fn (StayDate $date): string => $date->toString(),
            $this->start->range($exclusiveEnd),
        );
    }
}
