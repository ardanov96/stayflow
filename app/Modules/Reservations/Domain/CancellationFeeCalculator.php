<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Domain;

use App\Support\Date\LocalTime;
use App\Support\Date\StayDate;
use App\Support\Money\Money;
use DateTimeImmutable;

/**
 * Calculates cancellation and no-show fees from a policy and a reservation.
 *
 * Every amount is computed with integer minor units via {@see Money} (never
 * floats), and the free-cancellation deadline is always anchored to the
 * property's arrival date and check-in time in the property's timezone.
 */
final class CancellationFeeCalculator
{
    /**
     * Calculate the fee due when a reservation is cancelled at a given instant.
     */
    public function calculateCancellationFee(
        Reservation $reservation,
        CancellationPolicy $policy,
        string $propertyTimezone,
        string $checkInTime,
        DateTimeImmutable $cancelledAt,
    ): Money {
        if (! $policy->nonRefundable) {
            $cutoff = $this->freeCancellationCutoff(
                arrival: $reservation->arrival,
                propertyTimezone: $propertyTimezone,
                checkInTime: $checkInTime,
                freeCancellationHours: $policy->freeCancellationHours,
            );

            if ($cancelledAt->getTimestamp() <= $cutoff->getTimestamp()) {
                return Money::zero($reservation->currency);
            }
        }

        return $this->computePenalty(
            reservation: $reservation,
            type: $policy->penaltyType,
            percent: $policy->penaltyPercent,
            nights: $policy->penaltyNights,
            fixedMinor: $policy->penaltyMinor,
        );
    }

    /**
     * Calculate the fee due when a reservation is marked as no-show.
     *
     * A no-show guest missed arrival, so the free-cancellation window never
     * waives the fee. When the policy declares dedicated no-show terms, those
     * are applied; otherwise the policy's late-cancellation penalty applies.
     */
    public function calculateNoShowFee(
        Reservation $reservation,
        CancellationPolicy $policy,
    ): Money {
        if ($policy->noShowPenaltyType !== null) {
            return $this->computePenalty(
                reservation: $reservation,
                type: $policy->noShowPenaltyType,
                percent: $policy->noShowPenaltyPercent ?? 0,
                nights: $policy->noShowPenaltyNights ?? 0,
                fixedMinor: $policy->noShowPenaltyMinor ?? 0,
            );
        }

        return $this->computePenalty(
            reservation: $reservation,
            type: $policy->penaltyType,
            percent: $policy->penaltyPercent,
            nights: $policy->penaltyNights,
            fixedMinor: $policy->penaltyMinor,
        );
    }

    /**
     * The last instant at which cancellation is still free, in the property timezone.
     */
    public function freeCancellationCutoff(
        string $arrival,
        string $propertyTimezone,
        string $checkInTime,
        int $freeCancellationHours,
    ): DateTimeImmutable {
        $localTime = LocalTime::fromString($checkInTime);
        $checkInMoment = StayDate::fromString($arrival)
            ->toDateTimeImmutable($propertyTimezone)
            ->setTime($localTime->hour, $localTime->minute, 0);

        if ($freeCancellationHours === 0) {
            return $checkInMoment;
        }

        return $checkInMoment->modify(sprintf('-%d hours', $freeCancellationHours));
    }

    private function computePenalty(
        Reservation $reservation,
        CancellationPenaltyType $type,
        int $percent,
        int $nights,
        int $fixedMinor,
    ): Money {
        $total = Money::ofMinor($reservation->totalMinor, $reservation->currency);

        if ($total->isZero()) {
            return Money::zero($reservation->currency);
        }

        return match ($type) {
            CancellationPenaltyType::PercentOfTotal => $this->percentPenalty($total, $percent),
            CancellationPenaltyType::Nights => $this->nightsPenalty($reservation, $nights),
            CancellationPenaltyType::Fixed => $this->fixedPenalty($total, $fixedMinor),
        };
    }

    private function percentPenalty(Money $total, int $percent): Money
    {
        if ($percent <= 0) {
            return Money::zero($total->currencyCode);
        }

        if ($percent >= 100) {
            return $total;
        }

        return $total->multipliedBy($percent)->dividedBy(100);
    }

    private function nightsPenalty(Reservation $reservation, int $nights): Money
    {
        if ($nights <= 0) {
            return Money::zero($reservation->currency);
        }

        $sumMinor = 0;

        foreach ($reservation->rooms() as $room) {
            $sortedNights = $room->nights;
            usort(
                $sortedNights,
                static fn (array $a, array $b): int => strcmp((string) $a['date'], (string) $b['date']),
            );

            $counted = 0;
            foreach ($sortedNights as $night) {
                if ($counted >= $nights) {
                    break;
                }

                $sumMinor += (int) $night['price_minor'];
                $counted++;
            }
        }

        return Money::ofMinor(min($sumMinor, $reservation->totalMinor), $reservation->currency);
    }

    private function fixedPenalty(Money $total, int $fixedMinor): Money
    {
        if ($fixedMinor <= 0) {
            return Money::zero($total->currencyCode);
        }

        return Money::ofMinor(min($fixedMinor, $total->amountMinor), $total->currencyCode);
    }
}
