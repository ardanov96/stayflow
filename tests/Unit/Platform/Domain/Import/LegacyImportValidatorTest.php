<?php

declare(strict_types=1);

use App\Modules\Platform\Domain\Import\CsvStreamReader;
use App\Modules\Platform\Domain\Import\Exceptions\ImportValidationException;
use App\Modules\Platform\Domain\Import\ImportEntityType;
use App\Modules\Platform\Domain\Import\ImportIdempotencyKey;
use App\Modules\Platform\Domain\Import\ImportRowValidator;

/**
 * Pure domain tests for CSV stream reading, row validation, and idempotency keys (task P2-16).
 */
it('strips UTF-8 BOM, skips blank lines, and rejects missing required CSV columns', function (): void {
    $reader = new CsvStreamReader;

    $bomCsv = "\xEF\xBB\xBFCode,Name,Base_Occupancy,Max_Adults,Total_Units\n\nDLX,Deluxe,2,3,5\n   , , , , \nSTD,Standard,2,2,8\n";
    $stream = fopen('php://temp', 'r+b');
    fwrite($stream, $bomCsv);
    rewind($stream);

    $rows = iterator_to_array($reader->stream($stream, ImportEntityType::RoomTypes->requiredColumns()));
    fclose($stream);

    expect($rows)->toHaveCount(2)
        ->and($rows[3]['code'])->toBe('DLX')
        ->and($rows[5]['code'])->toBe('STD');

    $badStream = fopen('php://temp', 'r+b');
    fwrite($badStream, "code,name\nDLX,Deluxe\n");
    rewind($badStream);

    expect(fn () => iterator_to_array($reader->stream($badStream, ImportEntityType::RoomTypes->requiredColumns())))
        ->toThrow(ImportValidationException::class);
    fclose($badStream);
});

it('validates all four legacy CSV templates and reports structured row errors', function (): void {
    $validator = new ImportRowValidator;

    // RoomType: valid & invalid occupancy.
    $okRoom = $validator->validate(ImportEntityType::RoomTypes, 2, [
        'code' => 'dlx-k',
        'name' => 'Deluxe King',
        'base_occupancy' => '2',
        'max_adults' => '3',
        'max_children' => '1',
        'total_units' => '10',
        'status' => 'active',
    ]);
    expect($okRoom['errors'])->toBeEmpty()
        ->and($okRoom['data']['code'])->toBe('DLX-K');

    $badRoom = $validator->validate(ImportEntityType::RoomTypes, 3, [
        'code' => '',
        'name' => 'Bad Room',
        'base_occupancy' => '3',
        'max_adults' => '2',
        'total_units' => '-1',
        'status' => 'archived',
    ]);
    expect($badRoom['data'])->toBeNull()
        ->and(count($badRoom['errors']))->toBeGreaterThanOrEqual(4);

    // RatePlan: invalid meal plan.
    $badPlan = $validator->validate(ImportEntityType::RatePlans, 2, [
        'code' => 'BAR',
        'name' => 'Best Rate',
        'meal_plan' => 'unlimited_buffet',
        'is_active' => 'maybe',
    ]);
    expect($badPlan['data'])->toBeNull()
        ->and($badPlan['errors'])->toHaveCount(2);

    // Guest: invalid email & country.
    $badGuest = $validator->validate(ImportEntityType::Guests, 2, [
        'first_name' => 'Wayan',
        'last_name' => 'Putu',
        'email' => 'not-an-email',
        'country' => 'INDONESIA',
        'language' => 'fr',
    ]);
    expect($badGuest['data'])->toBeNull()
        ->and($badGuest['errors'])->toHaveCount(3);

    // Reservation: departure <= arrival rejected.
    $badRes = $validator->validate(ImportEntityType::Reservations, 2, [
        'external_ref' => 'EXT-1',
        'room_type_code' => 'DLX',
        'rate_plan_code' => 'BAR',
        'arrival' => '2026-11-12',
        'departure' => '2026-11-12',
        'adults' => '2',
        'guest_first_name' => 'Wayan',
        'guest_last_name' => 'Putu',
    ]);
    expect($badRes['data'])->toBeNull()
        ->and($badRes['errors'])->toHaveCount(1)
        ->and($badRes['errors'][0]->field)->toBe('departure');
});

it('builds deterministic reservation import idempotency keys within the 64-char limit', function (): void {
    $k1 = ImportIdempotencyKey::forReservation(42, 'LEGACY-RES-2026-999999999999');
    $k2 = ImportIdempotencyKey::forReservation(42, '  legacy-res-2026-999999999999 ');
    $k3 = ImportIdempotencyKey::forReservation(43, 'LEGACY-RES-2026-999999999999');

    expect($k1)->toBe($k2)
        ->and($k1)->not->toBe($k3)
        ->and(strlen($k1))->toBeLessThanOrEqual(64);
});
