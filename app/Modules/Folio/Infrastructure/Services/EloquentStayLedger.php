<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Services;

use App\Modules\Folio\Contracts\FolioService;
use App\Modules\Reservations\Contracts\StayLedger;

/**
 * The ledger of a stay, seen by the Reservations module.
 *
 * The Folio module knows how to keep a ledger; the Reservations module
 * knows when a guest arrives and when the guest leaves. This adapter is
 * the seam between the two: the Reservations module asks for what it
 * needs through {@see StayLedger} and never learns that the Folio is the
 * one that answers.
 *
 * The dependency runs from here to the Reservations module and never the
 * other way round (`docs/ARCHITECTURE.md` §3).
 */
final readonly class EloquentStayLedger implements StayLedger
{
    public function __construct(private FolioService $folios) {}

    public function open(int $propertyId, int $reservationId, string $currency): void
    {
        $this->folios->openForReservation($propertyId, $reservationId, $currency);
    }

    public function charge(
        int $reservationId,
        int $amountMinor,
        string $businessDate,
        string $source,
        ?int $userId = null,
    ): void {
        $this->folios->charge($reservationId, $amountMinor, $businessDate, $source, $userId);
    }

    public function balance(int $reservationId): int
    {
        return $this->folios->balance($reservationId);
    }
}
