<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Application\Actions;

use App\Models\User;
use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Catalog\Contracts\DTOs\PropertyDTO;
use App\Modules\Catalog\Domain\Room\OccupancyState;
use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Modules\Platform\Application\Identity\Ports\RoleChecker;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Reservations\Application\Support\ResolvesReservationAggregate;
use App\Modules\Reservations\Contracts\DTOs\StayFlowDTO;
use App\Modules\Reservations\Contracts\ReservationRepository;
use App\Modules\Reservations\Contracts\StayLedger;
use App\Modules\Reservations\Domain\Exceptions\ReservationNotFoundException;
use App\Modules\Reservations\Domain\Exceptions\RoomNotAssignedException;
use App\Modules\Reservations\Domain\Exceptions\UnresolvedBalanceException;
use App\Modules\Reservations\Domain\ReservationRoom;
use App\Support\Date\LocalTime;
use App\Support\Date\PropertyClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The guest leaves.
 *
 * The guest may only leave when the ledger of the stay is settled. A
 * manager may override it, and the override is **audited**: the name of
 * the manager and the amount that was left open are in the audit log.
 */
final readonly class CheckOutReservationAction
{
    use ResolvesReservationAggregate;

    public function __construct(
        private ReservationRepository $reservations,
        private StayLedger $ledger,
        private CatalogService $catalogService,
        private RoleChecker $roleChecker,
        private Auditor $auditor,
        private PropertyClock $clock,
    ) {}

    public function execute(
        int $organizationId,
        int $reservationId,
        bool $override = false,
        ?User $overrideBy = null,
        ?DateTimeImmutable $at = null,
        ?int $actorId = null,
    ): StayFlowDTO {
        $stored = $this->reservations->find($organizationId, $reservationId);

        if ($stored === null) {
            throw ReservationNotFoundException::forId($reservationId);
        }

        $reservation = $this->aggregate($stored);
        $room = $this->assignedRoom($reservation->rooms(), $reservationId);

        $property = $this->catalogService->getProperty($reservation->propertyId);
        $at ??= new DateTimeImmutable;

        return DB::transaction(function () use (
            $organizationId,
            $reservationId,
            $reservation,
            $room,
            $property,
            $at,
            $actorId,
            $override,
            $overrideBy,
        ): StayFlowDTO {
            // The balance is read inside the transaction: a payment that
            // lands while the guest is at the desk is a payment that
            // counts.
            $balance = $this->ledger->balance($reservationId);

            if ($balance !== 0) {
                if (! $override) {
                    throw UnresolvedBalanceException::forReservation($reservationId, $balance);
                }

                if (! $this->mayOverride($overrideBy, $organizationId, $reservation->propertyId)) {
                    throw UnresolvedBalanceException::overrideNotAllowed();
                }
            }

            // The guest leaves: the reservation moves to `checked_out`.
            $reservation->checkOut();

            // The room is free again, and it needs cleaning.
            $this->catalogService->updateRoomState(
                $room->roomUnitId ?? 0,
                RoomUnitStatus::Dirty,
                OccupancyState::Vacant,
            );

            $this->reservations->save($reservation);
            $this->reservations->saveRooms($reservation);

            foreach ($reservation->pullEvents() as $event) {
                $this->reservations->appendEvent(
                    organizationId: $organizationId,
                    reservationId: $reservationId,
                    type: 'checked_out',
                    payload: ['room_unit_id' => $room->roomUnitId],
                    actorId: $actorId,
                );

                event($event);
            }

            if ($override && $balance !== 0) {
                $this->auditor->recordCustom(
                    'reservation.checked_out_with_balance',
                    new SubjectChange(
                        subjectId: $reservationId,
                        subjectType: 'Reservation',
                        oldValues: ['balance_minor' => $balance],
                        newValues: ['balance_minor' => 0],
                        metadata: [
                            'override_by' => $overrideBy?->id,
                            'balance_minor' => $balance,
                        ],
                    ),
                    new TenantHint(
                        organizationId: $organizationId,
                        propertyId: $reservation->propertyId,
                    ),
                );
            }

            return new StayFlowDTO(
                reservation: $this->reservations->find($organizationId, $reservationId)
                    ?? throw ReservationNotFoundException::forId($reservationId),
                late: $this->leftLate($property, $at),
                balanceMinor: $balance,
                overridden: $override && $balance !== 0,
            );
        });
    }

    /**
     * Whether the guest left after the desk of the hotel closed.
     *
     * The hour is the hour **of the property**: the clock of the server
     * has nothing to say about it.
     */
    private function leftLate(?PropertyDTO $property, DateTimeImmutable $at): bool
    {
        if ($property === null) {
            return false;
        }

        $departure = $this->clock->localTime($property->timezone, $at);

        return $departure->isAfter(LocalTime::fromString($property->checkOutTime));
    }

    /**
     * Only a manager may let a guest leave with an unsettled balance.
     */
    private function mayOverride(?User $user, int $organizationId, int $propertyId): bool
    {
        if ($user === null) {
            return false;
        }

        return $this->roleChecker->hasRole($user, $organizationId, $propertyId, Role::Manager)
            || $this->roleChecker->hasRole($user, $organizationId, $propertyId, Role::Owner);
    }

    /**
     * The physical room of the reservation.
     *
     * @param  list<ReservationRoom>  $rooms
     */
    private function assignedRoom(array $rooms, int $reservationId): ReservationRoom
    {
        foreach ($rooms as $room) {
            if ($room->roomUnitId !== null) {
                return $room;
            }
        }

        throw RoomNotAssignedException::forReservation($reservationId);
    }
}
