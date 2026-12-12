<?php

declare(strict_types=1);

use App\Modules\Reservations\Domain\CancellationFeeCalculator;
use App\Modules\Reservations\Domain\CancellationPenaltyType;
use App\Modules\Reservations\Domain\CancellationPolicy;
use App\Modules\Reservations\Domain\Reservation;
use App\Modules\Reservations\Domain\ReservationRoom;
use App\Modules\Reservations\Domain\ReservationSource;

/**
 * Pure domain tests for policy-based cancellation and no-show fee calculation (task P2-04).
 */
function sampleReservation(array $nights = [
    ['date' => '2026-11-10', 'price_minor' => 500_000],
    ['date' => '2026-11-11', 'price_minor' => 600_000],
    ['date' => '2026-11-12', 'price_minor' => 700_000],
], string $currency = 'IDR'): Reservation
{
    $total = 0;
    foreach ($nights as $night) {
        $total += (int) $night['price_minor'];
    }

    return Reservation::confirmed(
        organizationId: 1,
        propertyId: 10,
        code: 'RSV-20261101-0001',
        source: ReservationSource::pms(),
        channelRef: null,
        guestId: 7,
        arrival: '2026-11-10',
        departure: '2026-11-13',
        adults: 2,
        children: 0,
        totalMinor: $total,
        currency: $currency,
        rooms: [new ReservationRoom(
            roomTypeId: 5,
            ratePlanId: 2,
            roomUnitId: null,
            nights: $nights,
        )],
    );
}

it('calculates cancellation fees matching policy fixtures', function (
    array $terms,
    string $cancelledAtIso,
    int $expectedFeeMinor,
): void {
    $calculator = new CancellationFeeCalculator;
    $policy = CancellationPolicy::fromStructuredTerms($terms);
    $reservation = sampleReservation();

    // Property in Bali (Asia/Makassar = UTC+8), check-in 14:00 -> 2026-11-10 14:00+08:00.
    // 48h before check-in is 2026-11-08 14:00+08:00 (2026-11-08 06:00 UTC).
    $fee = $calculator->calculateCancellationFee(
        reservation: $reservation,
        policy: $policy,
        propertyTimezone: 'Asia/Makassar',
        checkInTime: '14:00',
        cancelledAt: new DateTimeImmutable($cancelledAtIso),
    );

    expect($fee->amountMinor)->toBe($expectedFeeMinor)
        ->and($fee->currencyCode)->toBe('IDR');
})->with([
    'flexible 48h — cancelled 72h ahead is free' => [
        ['free_cancellation_hours' => 48, 'penalty_percent' => 100],
        '2026-11-07T14:00:00+08:00',
        0,
    ],
    'flexible 48h — cancelled at exact 48h boundary is free' => [
        ['free_cancellation_hours' => 48, 'penalty_percent' => 100],
        '2026-11-08T14:00:00+08:00',
        0,
    ],
    'flexible 48h — cancelled 1 second after cutoff charges 100%' => [
        ['free_cancellation_hours' => 48, 'penalty_percent' => 100],
        '2026-11-08T14:00:01+08:00',
        1_800_000,
    ],
    'flexible 48h — timezone boundary verified in UTC (06:00Z = 14:00 WITA free)' => [
        ['free_cancellation_hours' => 48, 'penalty_percent' => 100],
        '2026-11-08T06:00:00+00:00',
        0,
    ],
    'flexible 48h — timezone boundary verified in UTC (06:01Z = 14:01 WITA penalized)' => [
        ['free_cancellation_hours' => 48, 'penalty_percent' => 100],
        '2026-11-08T06:01:00+00:00',
        1_800_000,
    ],
    'flexible 48h with 50% penalty after cutoff' => [
        ['free_cancellation_hours' => 48, 'penalty_percent' => 50],
        '2026-11-09T10:00:00+08:00',
        900_000,
    ],
    'non-refundable charges 100% even 30 days ahead' => [
        ['non_refundable' => true, 'penalty_percent' => 100],
        '2026-10-10T10:00:00+08:00',
        1_800_000,
    ],
    'first-night penalty uses earliest night price' => [
        ['free_cancellation_hours' => 24, 'penalty_type' => 'nights', 'penalty_nights' => 1],
        '2026-11-10T09:00:00+08:00',
        500_000,
    ],
    'two-night penalty sums first two nights' => [
        ['free_cancellation_hours' => 24, 'penalty_nights' => 2],
        '2026-11-10T09:00:00+08:00',
        1_100_000,
    ],
    'nights penalty exceeding stay length is capped at stay total' => [
        ['non_refundable' => true, 'penalty_nights' => 10],
        '2026-11-01T10:00:00+08:00',
        1_800_000,
    ],
    'fixed penalty amount applies after cutoff' => [
        ['free_cancellation_hours' => 72, 'penalty_minor' => 250_000],
        '2026-11-09T10:00:00+08:00',
        250_000,
    ],
    'fixed penalty exceeding stay total is capped at stay total' => [
        ['non_refundable' => true, 'penalty_minor' => 5_000_000],
        '2026-11-01T10:00:00+08:00',
        1_800_000,
    ],
    'empty policy charges zero' => [
        [],
        '2026-11-10T15:00:00+08:00',
        0,
    ],
]);

it('calculates no-show fees using dedicated no-show terms or fallback penalty', function (
    array $terms,
    int $expectedFeeMinor,
): void {
    $calculator = new CancellationFeeCalculator;
    $policy = CancellationPolicy::fromStructuredTerms($terms);
    $reservation = sampleReservation();

    $fee = $calculator->calculateNoShowFee($reservation, $policy);

    expect($fee->amountMinor)->toBe($expectedFeeMinor)
        ->and($fee->currencyCode)->toBe('IDR');
})->with([
    'inherits late-cancellation percent penalty when no dedicated no-show term exists' => [
        ['free_cancellation_hours' => 48, 'penalty_percent' => 100],
        1_800_000,
    ],
    'uses dedicated no-show first-night penalty when configured' => [
        [
            'free_cancellation_hours' => 48,
            'penalty_percent' => 50,
            'no_show_penalty_type' => 'nights',
            'no_show_penalty_nights' => 1,
        ],
        500_000,
    ],
    'uses dedicated no-show fixed penalty when configured' => [
        [
            'free_cancellation_hours' => 48,
            'penalty_percent' => 0,
            'no_show_penalty_minor' => 300_000,
        ],
        300_000,
    ],
    'uses dedicated no-show percent penalty when configured' => [
        [
            'free_cancellation_hours' => 48,
            'penalty_percent' => 25,
            'no_show_penalty_percent' => 100,
        ],
        1_800_000,
    ],
    'empty policy charges zero on no-show' => [
        [],
        0,
    ],
]);

it('uses exact integer Money rounding (HALF_EVEN) without floats for fractional percentages', function (): void {
    $calculator = new CancellationFeeCalculator;
    $reservation = sampleReservation(
        nights: [
            ['date' => '2026-11-10', 'price_minor' => 111],
            ['date' => '2026-11-11', 'price_minor' => 111],
            ['date' => '2026-11-12', 'price_minor' => 111],
        ],
        currency: 'USD',
    );
    $policy = new CancellationPolicy(
        nonRefundable: true,
        penaltyType: CancellationPenaltyType::PercentOfTotal,
        penaltyPercent: 50,
    );

    // 333 * 50 / 100 = 166.5 -> HALF_EVEN rounds to 166 minor units.
    $fee = $calculator->calculateCancellationFee(
        reservation: $reservation,
        policy: $policy,
        propertyTimezone: 'UTC',
        checkInTime: '14:00',
        cancelledAt: new DateTimeImmutable('2026-11-01T00:00:00+00:00'),
    );

    expect($fee->amountMinor)->toBe(166)
        ->and($fee->currencyCode)->toBe('USD');
});

it('rejects malformed cancellation policy terms', function (callable $factory): void {
    expect($factory)->toThrow(InvalidArgumentException::class);
})->with([
    'negative free hours' => [fn () => new CancellationPolicy(freeCancellationHours: -1)],
    'percent over 100' => [fn () => new CancellationPolicy(penaltyPercent: 101)],
    'negative percent' => [fn () => new CancellationPolicy(penaltyPercent: -5)],
    'negative nights' => [fn () => new CancellationPolicy(penaltyNights: -1)],
    'negative fixed minor' => [fn () => new CancellationPolicy(penaltyMinor: -100)],
    'no-show percent over 100' => [fn () => new CancellationPolicy(noShowPenaltyPercent: 150)],
]);
