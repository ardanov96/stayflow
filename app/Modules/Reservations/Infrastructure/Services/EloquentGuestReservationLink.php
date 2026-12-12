<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Infrastructure\Services;

use App\Modules\Guests\Contracts\GuestReservationLink;
use App\Modules\Guests\Domain\Exceptions\ReservationLinkTargetNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Reservations-owned adapter implementing {@see GuestReservationLink}.
 *
 * The dependency runs from Reservations to Guests (allowed by
 * docs/ARCHITECTURE.md §3), keeping the Guests module free of Reservations
 * imports.
 */
final class EloquentGuestReservationLink implements GuestReservationLink
{
    /**
     * @return list<int>
     */
    public function reservationIdsForGuest(int $organizationId, int $guestId): array
    {
        $primaryIds = DB::table('reservations')
            ->where('organization_id', $organizationId)
            ->where('guest_id', $guestId)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $pivotIds = DB::table('reservation_guests')
            ->where('organization_id', $organizationId)
            ->where('guest_id', $guestId)
            ->pluck('reservation_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $merged = array_values(array_unique(array_merge($primaryIds, $pivotIds)));
        sort($merged);

        return $merged;
    }

    public function linkGuestToReservation(
        int $organizationId,
        int $reservationId,
        int $guestId,
        string $role = 'companion',
    ): void {
        $exists = DB::table('reservations')
            ->where('organization_id', $organizationId)
            ->where('id', $reservationId)
            ->exists();

        if (! $exists) {
            throw ReservationLinkTargetNotFoundException::forReservation($reservationId);
        }

        if ($role === 'primary') {
            DB::table('reservations')
                ->where('organization_id', $organizationId)
                ->where('id', $reservationId)
                ->update([
                    'guest_id' => $guestId,
                    'updated_at' => now(),
                ]);

            DB::table('reservation_guests')
                ->where('organization_id', $organizationId)
                ->where('reservation_id', $reservationId)
                ->where('role', 'primary')
                ->where('guest_id', '!=', $guestId)
                ->update([
                    'role' => 'companion',
                    'updated_at' => now(),
                ]);
        }

        $existingPivot = DB::table('reservation_guests')
            ->where('organization_id', $organizationId)
            ->where('reservation_id', $reservationId)
            ->where('guest_id', $guestId)
            ->first();

        if ($existingPivot === null) {
            DB::table('reservation_guests')->insert([
                'organization_id' => $organizationId,
                'reservation_id' => $reservationId,
                'guest_id' => $guestId,
                'role' => $role,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } elseif ($role === 'primary' && $existingPivot->role !== 'primary') {
            DB::table('reservation_guests')
                ->where('id', $existingPivot->id)
                ->update([
                    'role' => 'primary',
                    'updated_at' => now(),
                ]);
        }
    }

    public function reassignGuest(int $organizationId, int $fromGuestId, int $toGuestId): int
    {
        $affectedReservationIds = [];

        $primaryReservations = DB::table('reservations')
            ->where('organization_id', $organizationId)
            ->where('guest_id', $fromGuestId)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($primaryReservations !== []) {
            DB::table('reservations')
                ->where('organization_id', $organizationId)
                ->whereIn('id', $primaryReservations)
                ->update([
                    'guest_id' => $toGuestId,
                    'updated_at' => now(),
                ]);

            $affectedReservationIds = array_merge($affectedReservationIds, $primaryReservations);
        }

        $pivotRows = DB::table('reservation_guests')
            ->where('organization_id', $organizationId)
            ->where('guest_id', $fromGuestId)
            ->get();

        foreach ($pivotRows as $row) {
            $reservationId = (int) $row->reservation_id;
            $affectedReservationIds[] = $reservationId;

            $targetRow = DB::table('reservation_guests')
                ->where('organization_id', $organizationId)
                ->where('reservation_id', $reservationId)
                ->where('guest_id', $toGuestId)
                ->first();

            if ($targetRow !== null) {
                if ($row->role === 'primary' && $targetRow->role !== 'primary') {
                    DB::table('reservation_guests')
                        ->where('id', $targetRow->id)
                        ->update([
                            'role' => 'primary',
                            'updated_at' => now(),
                        ]);
                }

                DB::table('reservation_guests')
                    ->where('id', $row->id)
                    ->delete();
            } else {
                DB::table('reservation_guests')
                    ->where('id', $row->id)
                    ->update([
                        'guest_id' => $toGuestId,
                        'updated_at' => now(),
                    ]);
            }
        }

        return count(array_unique($affectedReservationIds));
    }
}
