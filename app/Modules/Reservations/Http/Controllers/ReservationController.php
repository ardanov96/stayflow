<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers;

use App\Modules\Reservations\Contracts\ReservationService;
use App\Modules\Reservations\Domain\Exceptions\InvalidReservationTransition;
use App\Modules\Reservations\Domain\Exceptions\ReservationNotAvailableException;
use App\Modules\Reservations\Domain\Exceptions\ReservationNotFoundException;
use App\Modules\Reservations\Domain\Exceptions\RoomNotAssignedException;
use App\Modules\Reservations\Domain\Exceptions\RoomUnitNotAvailableException;
use App\Modules\Reservations\Domain\Exceptions\UnresolvedBalanceException;
use App\Modules\Reservations\Http\Requests\AssignRoomUnitRequest;
use App\Modules\Reservations\Http\Requests\CancelReservationRequest;
use App\Modules\Reservations\Http\Requests\CheckOutReservationRequest;
use App\Modules\Reservations\Http\Requests\CreateReservationRequest;
use App\Modules\Reservations\Http\Requests\MarkNoShowRequest;
use App\Modules\Reservations\Http\Requests\ModifyReservationRequest;
use App\Modules\Reservations\Http\Requests\MoveRoomUnitRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use RuntimeException;

/**
 * The reservations of the PMS.
 */
final class ReservationController
{
    public function __construct(
        private readonly ReservationService $reservations,
    ) {}

    /**
     * Create a reservation.
     */
    public function store(CreateReservationRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $reservation = $this->reservations->create(
                propertyId: (int) $validated['property_id'],
                roomTypeId: (int) $validated['room_type_id'],
                ratePlanId: (int) $validated['rate_plan_id'],
                arrival: (string) $validated['arrival'],
                departure: (string) $validated['departure'],
                adults: (int) $validated['adults'],
                children: (int) $validated['children'],
                guestId: (int) $validated['guest_id'],
                companionGuestIds: array_map('intval', (array) ($validated['companion_guest_ids'] ?? [])),
                idempotencyKey: (string) $validated['idempotency_key'],
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (ReservationNotAvailableException|InvalidArgumentException $reason) {
            return response()->json([
                'message' => $reason->getMessage(),
                'error' => 'refused',
            ], 422);
        }

        return response()->json($reservation->toArray(), 201);
    }

    /**
     * Modify a reservation.
     */
    public function update(ModifyReservationRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $modification = $this->reservations->modify(
                reservationId: $id,
                arrival: isset($validated['arrival']) ? (string) $validated['arrival'] : null,
                departure: isset($validated['departure']) ? (string) $validated['departure'] : null,
                roomTypeId: isset($validated['room_type_id']) ? (int) $validated['room_type_id'] : null,
                ratePlanId: isset($validated['rate_plan_id']) ? (int) $validated['rate_plan_id'] : null,
                adults: isset($validated['adults']) ? (int) $validated['adults'] : null,
                children: isset($validated['children']) ? (int) $validated['children'] : null,
                guestId: isset($validated['guest_id']) ? (int) $validated['guest_id'] : null,
                companionGuestIds: array_map('intval', (array) ($validated['companion_guest_ids'] ?? [])),
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (ReservationNotFoundException $reason) {
            return response()->json([
                'message' => $reason->getMessage(),
                'error' => 'not_found',
            ], 404);
        } catch (ReservationNotAvailableException|InvalidReservationTransition|InvalidArgumentException $reason) {
            return response()->json([
                'message' => $reason->getMessage(),
                'error' => 'refused',
            ], 422);
        }

        return response()->json($modification->toArray());
    }

    /**
     * The guest arrives.
     */
    public function checkIn(Request $request, int $id): JsonResponse
    {
        try {
            $flow = $this->reservations->checkIn(
                reservationId: $id,
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (RoomNotAssignedException|InvalidReservationTransition $reason) {
            return $this->refusal($reason);
        }

        return response()->json($flow->toArray());
    }

    /**
     * The guest leaves.
     */
    public function checkOut(CheckOutReservationRequest $request, int $id): JsonResponse
    {
        try {
            $flow = $this->reservations->checkOut(
                reservationId: $id,
                override: $request->boolean('override'),
                overrideBy: Auth::user(),
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (UnresolvedBalanceException|RoomNotAssignedException|InvalidReservationTransition $reason) {
            return $this->refusal($reason);
        }

        return response()->json($flow->toArray());
    }

    /**
     * Cancel a reservation.
     */
    public function cancel(CancelReservationRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $outcome = $this->reservations->cancel(
                reservationId: $id,
                reason: isset($validated['reason']) ? (string) $validated['reason'] : null,
                notifyEmail: isset($validated['notify_email']) ? (string) $validated['notify_email'] : null,
                notifyLocale: isset($validated['notify_locale']) ? (string) $validated['notify_locale'] : 'en',
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (ReservationNotFoundException $reason) {
            return response()->json([
                'message' => $reason->getMessage(),
                'error' => 'not_found',
            ], 404);
        } catch (InvalidReservationTransition $reason) {
            return $this->refusal($reason);
        }

        return response()->json($outcome->toArray());
    }

    /**
     * Mark a confirmed reservation as no-show.
     */
    public function noShow(MarkNoShowRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $outcome = $this->reservations->markNoShow(
                reservationId: $id,
                reason: isset($validated['reason']) ? (string) $validated['reason'] : null,
                notifyEmail: isset($validated['notify_email']) ? (string) $validated['notify_email'] : null,
                notifyLocale: isset($validated['notify_locale']) ? (string) $validated['notify_locale'] : 'en',
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (ReservationNotFoundException $reason) {
            return response()->json([
                'message' => $reason->getMessage(),
                'error' => 'not_found',
            ], 404);
        } catch (InvalidReservationTransition $reason) {
            return $this->refusal($reason);
        }

        return response()->json($outcome->toArray());
    }

    /**
     * A rule of the domain refused the action.
     *
     * The staff is told what happened: a guest who still owes money is
     * a refused check-out, not a broken server.
     */
    private function refusal(RuntimeException $reason): JsonResponse
    {
        return response()->json([
            'message' => $reason->getMessage(),
            'error' => 'refused',
        ], 422);
    }

    /**
     * Assign a physical room to one of the rooms of the reservation.
     */
    public function assignRoomUnit(AssignRoomUnitRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $reservation = $this->reservations->assignRoomUnit(
                reservationId: $id,
                roomTypeId: (int) $validated['room_type_id'],
                roomUnitId: (int) $validated['room_unit_id'],
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (ReservationNotFoundException $reason) {
            return response()->json([
                'message' => $reason->getMessage(),
                'error' => 'not_found',
            ], 404);
        } catch (RoomUnitNotAvailableException|InvalidReservationTransition|InvalidArgumentException $reason) {
            return response()->json([
                'message' => $reason->getMessage(),
                'error' => 'refused',
            ], 422);
        }

        return response()->json($reservation->toArray());
    }

    /**
     * Move the reservation to another physical room of the same type.
     */
    public function moveRoomUnit(MoveRoomUnitRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $reservation = $this->reservations->moveRoomUnit(
                reservationId: $id,
                roomTypeId: (int) $validated['from_room_type_id'],
                newRoomUnitId: (int) $validated['room_unit_id'],
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (ReservationNotFoundException $reason) {
            return response()->json([
                'message' => $reason->getMessage(),
                'error' => 'not_found',
            ], 404);
        } catch (RoomUnitNotAvailableException|RoomNotAssignedException|InvalidReservationTransition|InvalidArgumentException $reason) {
            return response()->json([
                'message' => $reason->getMessage(),
                'error' => 'refused',
            ], 422);
        }

        return response()->json($reservation->toArray());
    }

    /**
     * Take the physical room away.
     */
    public function unassignRoomUnit(int $id, int $roomTypeId): JsonResponse
    {
        try {
            $reservation = $this->reservations->unassignRoomUnit(
                reservationId: $id,
                roomTypeId: $roomTypeId,
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (ReservationNotFoundException $reason) {
            return response()->json([
                'message' => $reason->getMessage(),
                'error' => 'not_found',
            ], 404);
        } catch (RoomNotAssignedException|InvalidReservationTransition|InvalidArgumentException $reason) {
            return response()->json([
                'message' => $reason->getMessage(),
                'error' => 'refused',
            ], 422);
        }

        return response()->json($reservation->toArray());
    }

    /**
     * The physical rooms that are free for the nights of the reservation.
     */
    public function suggestRoomUnits(Request $request, int $id): JsonResponse
    {
        /** @var array{room_type_id: int} $validated */
        $validated = $request->validate([
            'room_type_id' => ['required', 'integer', 'min:1'],
        ]);

        $units = $this->reservations->suggestRoomUnits(
            reservationId: $id,
            roomTypeId: (int) $validated['room_type_id'],
        );

        return response()->json([
            'data' => array_map(
                static fn (object $unit): array => [
                    'id' => $unit->id,
                    'number' => $unit->number,
                    'floor' => $unit->floor,
                    'status' => $unit->status,
                ],
                $units,
            ),
        ]);
    }
}
