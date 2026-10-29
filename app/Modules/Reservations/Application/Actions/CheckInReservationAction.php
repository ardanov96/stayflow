<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Application\Actions;

use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Catalog\Contracts\DTOs\PropertyDTO;
use App\Modules\Catalog\Domain\Room\OccupancyState;
use App\Modules\Reservations\Application\Support\ResolvesReservationAggregate;
use App\Modules\Reservations\Contracts\DTOs\StayFlowDTO;
use App\Modules\Reservations\Contracts\ReservationRepository;
use App\Modules\Reservations\Contracts\StayLedger;
use App\Modules\Reservations\Domain\Exceptions\ReservationNotFoundException;
use App\Modules\Reservations\Domain\Exceptions\RoomNotAssignedException;
use App\Modules\Reservations\Domain\ReservationRoom;
use App\Support\Date\LocalTime;
use App\Support\Date\PropertyClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The guest arrives.
 *
 * The reservation moves to `checked_in`, the physical room becomes
 * occupied, the ledger of the stay is opened, and the room charge of
 * every night is posted on the business date of that night.
 */
final readonly class CheckInReservationAction
{
    use ResolvesReservationAggregate;

    public function __construct(
        private ReservationRepository $reservations,
        private StayLedger $ledger,
        private CatalogService $catalogService,
        private PropertyClock $clock,
    ) {}

    public function execute(
        int $organizationId,
        int $reservationId,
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

        // The guest arrives: the reservation moves to `checked_in`.
        $reservation->checkIn();

        return DB::transaction(function () use (
            $organizationId,
            $reservationId,
            $reservation,
            $room,
            $property,
            $at,
            $actorId,
        ): StayFlowDTO {
            // The room is occupied by the guest. The cleanliness of the
            // room is the housekeeping's business: it was cleaned before
            // the guest arrived.
            $this->catalogService->updateRoomState(
                $room->roomUnitId ?? 0,
                null,
                OccupancyState::Occupied,
            );

            // The ledger of the stay is opened, and the room charge of
            // every night is posted on the business date of that night.
            $this->ledger->open(
                $reservation->propertyId,
                $reservationId,
                $reservation->currency(),
            );

            foreach ($room->nights as $night) {
                $this->ledger->charge(
                    $reservationId,
                    (int) $night['price_minor'],
                    (string) $night['date'],
                    'room',
                    $actorId,
                );
            }

            $this->reservations->save($reservation);
            $this->reservations->saveRooms($reservation);

            foreach ($reservation->pullEvents() as $event) {
                $this->reservations->appendEvent(
                    organizationId: $organizationId,
                    reservationId: $reservationId,
                    type: 'checked_in',
                    payload: ['room_unit_id' => $room->roomUnitId],
                    actorId: $actorId,
                );

                event($event);
            }

            return new StayFlowDTO(
                reservation: $this->reservations->find($organizationId, $reservationId)
                    ?? throw ReservationNotFoundException::forId($reservationId),
                early: $this->arrivedEarly($property, $at),
                balanceMinor: $this->ledger->balance($reservationId),
            );
        });
    }

    /**
     * Whether the guest arrived before the desk of the hotel opened.
     *
     * The hour is the hour **of the property**: the clock of the server
     * has nothing to say about it.
     */
    private function arrivedEarly(?PropertyDTO $property, DateTimeImmutable $at): bool
    {
        if ($property === null) {
            return false;
        }

        $arrival = $this->clock->localTime($property->timezone, $at);

        return $arrival->isBefore(LocalTime::fromString($property->checkInTime));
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
