<?php

declare(strict_types=1);

namespace App\Modules\Platform\Domain\Import;

/**
 * Deterministic idempotency key builder for CSV reservation imports (task P2-16).
 *
 * Fits well within the 64-character `inventory_holds.idempotency_key` limit so
 * re-importing the same CSV file replays existing reservations without
 * double-booking or consuming inventory a second time.
 */
final class ImportIdempotencyKey
{
    public static function forReservation(int $propertyId, string $externalRef): string
    {
        $normalized = strtolower(trim($externalRef));
        $digest = substr(hash('sha256', $propertyId.':'.$normalized), 0, 40);

        return 'imp-'.$propertyId.'-'.$digest;
    }
}
