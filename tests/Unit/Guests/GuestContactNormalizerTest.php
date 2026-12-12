<?php

declare(strict_types=1);

use App\Modules\Guests\Domain\GuestContactNormalizer;
use App\Modules\Guests\Domain\IdentityDocumentType;

/**
 * Pure domain tests for guest contact normalization and document types (task P2-07).
 */
it('normalizes email addresses consistently', function (?string $input, ?string $expected): void {
    expect(GuestContactNormalizer::normalizeEmail($input))->toBe($expected);
})->with([
    'mixed case with spaces' => ['  Wayan.Putu@Example.COM  ', 'wayan.putu@example.com'],
    'blank string becomes null' => ['   ', null],
    'null stays null' => [null, null],
]);

it('normalizes phone numbers to E.164-like digit strings', function (?string $input, ?string $expected): void {
    expect(GuestContactNormalizer::normalizePhone($input))->toBe($expected);
})->with([
    'international with spaces and dashes' => ['+62 812-3456-7890', '+6281234567890'],
    'double-zero international prefix' => ['0062 (812) 3456.7890', '+6281234567890'],
    'digits without plus' => ['6281234567890', '+6281234567890'],
    'non-digits only becomes null' => ['--- ()', null],
    'null stays null' => [null, null],
]);

it('normalizes ISO country codes to uppercase', function (): void {
    expect(GuestContactNormalizer::normalizeCountry(' id '))->toBe('ID')
        ->and(GuestContactNormalizer::normalizeCountry(''))->toBeNull()
        ->and(GuestContactNormalizer::normalizeCountry(null))->toBeNull();
});

it('exposes the closed set of identity document types', function (): void {
    expect(IdentityDocumentType::values())->toBe([
        'passport',
        'national_id',
        'driving_license',
        'residence_permit',
    ]);
});
