<?php

declare(strict_types=1);

use App\Support\Date\LocalTime;
use App\Support\Date\PropertyClock;

/**
 * The time of day of a hotel: the hour the desk opens.
 */
it('parses the time a property stores', function (): void {
    $time = LocalTime::fromString('14:00');

    expect($time->hour)->toBe(14)
        ->and($time->minute)->toBe(0)
        ->and($time->toString())->toBe('14:00')
        ->and((string) $time)->toBe('14:00');
});

it('parses a time with seconds', function (): void {
    expect(LocalTime::fromString('09:30:00')->toString())->toBe('09:30');
});

it('refuses a time that does not exist', function (): void {
    expect(fn (): LocalTime => LocalTime::fromString('25:00'))->toThrow(InvalidArgumentException::class)
        ->and(fn (): LocalTime => LocalTime::fromString('14:60'))->toThrow(InvalidArgumentException::class)
        ->and(fn (): LocalTime => LocalTime::fromString('2:00'))->toThrow(InvalidArgumentException::class)
        ->and(fn (): LocalTime => LocalTime::fromString('noon'))->toThrow(InvalidArgumentException::class);
});

it('orders two times of day', function (): void {
    $deskOpens = LocalTime::fromString('14:00');
    $deskCloses = LocalTime::fromString('11:00');

    expect($deskOpens->isAfter($deskCloses))->toBeTrue()
        ->and($deskCloses->isBefore($deskOpens))->toBeTrue()
        ->and($deskOpens->equals(LocalTime::fromString('14:00')))->toBeTrue()
        ->and($deskOpens->isBefore($deskOpens))->toBeFalse();
});

it('gives the time of the property, not the time of the server', function (): void {
    // 23:00 UTC is 07:00 of the next day in Bali.
    $now = new DateTimeImmutable('2026-10-27 23:00:00', new DateTimeZone('UTC'));

    $clock = new PropertyClock;

    expect($clock->localTime('Asia/Makassar', $now)->toString())->toBe('07:00')
        ->and($clock->localTime('UTC', $now)->toString())->toBe('23:00');
});
