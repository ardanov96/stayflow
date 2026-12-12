<?php

declare(strict_types=1);

namespace App\Modules\Guests\Domain;

/**
 * Pure domain normalizer for searchable guest contact fields.
 */
final class GuestContactNormalizer
{
    public static function normalizeEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($email));

        return $normalized === '' ? null : $normalized;
    }

    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $trimmed = trim($phone);
        if ($trimmed === '') {
            return null;
        }

        $hasLeadingPlus = str_starts_with($trimmed, '+');
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';

        if ($digits === '') {
            return null;
        }

        if ($hasLeadingPlus) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '00') && strlen($digits) > 2) {
            return '+'.substr($digits, 2);
        }

        return '+'.$digits;
    }

    public static function normalizeCountry(?string $country): ?string
    {
        if ($country === null) {
            return null;
        }

        $normalized = strtoupper(trim($country));

        return $normalized === '' ? null : $normalized;
    }
}
