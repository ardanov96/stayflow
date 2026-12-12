<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Domain;

use InvalidArgumentException;

/**
 * Cancellation and no-show terms parsed from a property policy.
 *
 * Pure domain value object: no persistence, no framework.
 */
final readonly class CancellationPolicy
{
    public function __construct(
        public bool $nonRefundable = false,
        public int $freeCancellationHours = 0,
        public CancellationPenaltyType $penaltyType = CancellationPenaltyType::PercentOfTotal,
        public int $penaltyPercent = 0,
        public int $penaltyNights = 0,
        public int $penaltyMinor = 0,
        public ?CancellationPenaltyType $noShowPenaltyType = null,
        public ?int $noShowPenaltyPercent = null,
        public ?int $noShowPenaltyNights = null,
        public ?int $noShowPenaltyMinor = null,
    ) {
        if ($this->freeCancellationHours < 0) {
            throw new InvalidArgumentException('Free cancellation hours cannot be negative.');
        }

        if ($this->penaltyPercent < 0 || $this->penaltyPercent > 100) {
            throw new InvalidArgumentException('Penalty percent must be between 0 and 100.');
        }

        if ($this->penaltyNights < 0) {
            throw new InvalidArgumentException('Penalty nights cannot be negative.');
        }

        if ($this->penaltyMinor < 0) {
            throw new InvalidArgumentException('Fixed penalty amount cannot be negative.');
        }

        if ($this->noShowPenaltyPercent !== null && ($this->noShowPenaltyPercent < 0 || $this->noShowPenaltyPercent > 100)) {
            throw new InvalidArgumentException('No-show penalty percent must be between 0 and 100.');
        }

        if ($this->noShowPenaltyNights !== null && $this->noShowPenaltyNights < 0) {
            throw new InvalidArgumentException('No-show penalty nights cannot be negative.');
        }

        if ($this->noShowPenaltyMinor !== null && $this->noShowPenaltyMinor < 0) {
            throw new InvalidArgumentException('No-show fixed penalty amount cannot be negative.');
        }
    }

    /**
     * A policy that charges no fee on cancellation or no-show.
     */
    public static function free(): self
    {
        return new self;
    }

    /**
     * Build a cancellation policy from the structured_terms JSON of a PropertyPolicy.
     *
     * @param  array<string, mixed>|null  $terms
     */
    public static function fromStructuredTerms(?array $terms): self
    {
        if ($terms === null || $terms === []) {
            return self::free();
        }

        $penaltyType = self::resolvePenaltyType(
            explicit: isset($terms['penalty_type']) ? (string) $terms['penalty_type'] : null,
            hasNights: isset($terms['penalty_nights']),
            hasMinor: isset($terms['penalty_minor']),
        );

        $noShowPenaltyType = null;
        if (
            isset($terms['no_show_penalty_type'])
            || isset($terms['no_show_penalty_percent'])
            || isset($terms['no_show_penalty_nights'])
            || isset($terms['no_show_penalty_minor'])
        ) {
            $noShowPenaltyType = self::resolvePenaltyType(
                explicit: isset($terms['no_show_penalty_type']) ? (string) $terms['no_show_penalty_type'] : null,
                hasNights: isset($terms['no_show_penalty_nights']),
                hasMinor: isset($terms['no_show_penalty_minor']),
            );
        }

        return new self(
            nonRefundable: (bool) ($terms['non_refundable'] ?? false),
            freeCancellationHours: (int) ($terms['free_cancellation_hours'] ?? 0),
            penaltyType: $penaltyType,
            penaltyPercent: (int) ($terms['penalty_percent'] ?? 0),
            penaltyNights: (int) ($terms['penalty_nights'] ?? 0),
            penaltyMinor: (int) ($terms['penalty_minor'] ?? 0),
            noShowPenaltyType: $noShowPenaltyType,
            noShowPenaltyPercent: isset($terms['no_show_penalty_percent']) ? (int) $terms['no_show_penalty_percent'] : null,
            noShowPenaltyNights: isset($terms['no_show_penalty_nights']) ? (int) $terms['no_show_penalty_nights'] : null,
            noShowPenaltyMinor: isset($terms['no_show_penalty_minor']) ? (int) $terms['no_show_penalty_minor'] : null,
        );
    }

    private static function resolvePenaltyType(?string $explicit, bool $hasNights, bool $hasMinor): CancellationPenaltyType
    {
        if ($explicit !== null) {
            return CancellationPenaltyType::from($explicit);
        }

        if ($hasNights) {
            return CancellationPenaltyType::Nights;
        }

        if ($hasMinor) {
            return CancellationPenaltyType::Fixed;
        }

        return CancellationPenaltyType::PercentOfTotal;
    }
}
