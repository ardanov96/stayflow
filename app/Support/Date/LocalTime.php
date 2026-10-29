<?php

declare(strict_types=1);

namespace App\Support\Date;

use InvalidArgumentException;
use Stringable;

/**
 * A time of day: the hour and the minute a hotel opens its desk.
 *
 * It is **not** an instant. `14:00` is the check-in time of every day of
 * every year, and it means the time **of the property**. The moment it is
 * compared with is turned into the time of the property first (see
 * {@see PropertyClock::localTime()}): the staff of a hotel in Bali must
 * not be told that a guest who arrived at 23:00 UTC arrived early.
 */
final readonly class LocalTime implements Stringable
{
    private function __construct(
        public int $hour,
        public int $minute,
    ) {}

    /**
     * Parse a stored time of day.
     *
     * The string is `HH:MM` (the form a property stores) or `HH:MM:SS`
     * (the form PHP likes). A time that does not exist (`25:00`) is
     * refused instead of being rolled over.
     */
    public static function fromString(string $time): self
    {
        if (preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $time, $matches) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'A local time must be in the HH:MM format, got "%s".',
                $time,
            ));
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];

        if ($hour > 23 || $minute > 59) {
            throw new InvalidArgumentException(sprintf(
                'A local time must be between 00:00 and 23:59, got "%s".',
                $time,
            ));
        }

        return new self($hour, $minute);
    }

    /**
     * The time as it is stored.
     */
    public function toString(): string
    {
        return sprintf('%02d:%02d', $this->hour, $this->minute);
    }

    public function isBefore(self $other): bool
    {
        return $this->compare($other) < 0;
    }

    public function isAfter(self $other): bool
    {
        return $this->compare($other) > 0;
    }

    public function equals(self $other): bool
    {
        return $this->compare($other) === 0;
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    private function compare(self $other): int
    {
        return [$this->hour, $this->minute] <=> [$other->hour, $other->minute];
    }
}
