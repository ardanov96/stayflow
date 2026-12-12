<?php

declare(strict_types=1);

namespace App\Modules\Guests\Contracts;

/**
 * Port owned by the Guests module for linking and reassigning reservation records.
 *
 * Implemented by the Reservations module so Guests depends only on Platform
 * (per docs/ARCHITECTURE.md §3).
 */
interface GuestReservationLink
{
    /**
     * Reservation identifiers linked to the guest (as primary or companion).
     *
     * @return list<int>
     */
    public function reservationIdsForGuest(int $organizationId, int $guestId): array;

    /**
     * Link a guest to a reservation within the same organization.
     *
     * @param  'primary'|'companion'  $role
     */
    public function linkGuestToReservation(
        int $organizationId,
        int $reservationId,
        int $guestId,
        string $role = 'companion',
    ): void;

    /**
     * Reassign all reservation references from a merged guest to the survivor guest.
     *
     * @return int Number of reservation links updated.
     */
    public function reassignGuest(int $organizationId, int $fromGuestId, int $toGuestId): int;
}
