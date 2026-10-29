<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Contracts;

/**
 * The ledger of what the guest owes for a stay.
 *
 * The Reservations module needs three things from the ledger of a stay:
 * to open it when the guest arrives, to post the charge of a night, and
 * to know what is still owed when the guest leaves.
 *
 * The contract lives **here**, in the module that needs it, and the Folio
 * module implements it. `docs/ARCHITECTURE.md` §3 allows the Folio to
 * depend on the Reservations and forbids the other way round, so this
 * is the only way the two modules can meet: the Folio answers a question
 * the Reservations asked, and neither of them knows the other.
 */
interface StayLedger
{
    /**
     * Open the ledger of a stay, when it does not exist yet.
     *
     * Opening it twice is not an error: the ledger of a stay is opened
     * once and stays open.
     */
    public function open(int $propertyId, int $reservationId, string $currency): void;

    /**
     * Post the charge of a night.
     *
     * @param  int  $amountMinor  the amount, in minor units
     * @param  string  $businessDate  the day the charge belongs to (Y-m-d)
     * @param  string  $source  what posted it (`room`, `extra`, …)
     */
    public function charge(
        int $reservationId,
        int $amountMinor,
        string $businessDate,
        string $source,
        ?int $userId = null,
    ): void;

    /**
     * What the guest still owes, in minor units.
     */
    public function balance(int $reservationId): int;
}
