<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Infrastructure\Services;

use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Guests\Contracts\GuestService;
use App\Modules\Inventory\Contracts\PricingService;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Reservations\Contracts\DTOs\TapeChartDTO;
use App\Modules\Reservations\Contracts\TapeChartService;
use App\Modules\Reservations\Domain\Exceptions\TapeChartPropertyNotFoundException;
use App\Modules\Reservations\Infrastructure\Models\Reservation;
use App\Modules\Reservations\Infrastructure\Models\ReservationRoom;
use App\Support\Date\PropertyClock;
use App\Support\Date\StayDate;
use InvalidArgumentException;

/**
 * Tenant-scoped read-only loader for the PMS Tape Chart (task P2-06).
 *
 * Uses Catalog, Inventory, and Guests strictly through their public contracts
 * and fetches overlapping reservations in a single indexed query so 100 rooms ×
 * 60 days loads in a few milliseconds.
 */
final readonly class EloquentTapeChartService implements TapeChartService
{
    private const VISIBLE_STATUSES = [
        'pending_payment',
        'confirmed',
        'checked_in',
        'checked_out',
    ];

    public function __construct(
        private CatalogService $catalog,
        private PricingService $pricing,
        private GuestService $guests,
        private OrganizationContext $organizationContext,
        private PropertyClock $clock,
    ) {}

    public function load(
        int $propertyId,
        ?string $startDate = null,
        ?string $endDate = null,
    ): TapeChartDTO {
        $organizationId = $this->organizationId();
        $property = $this->catalog->getProperty($propertyId);

        if ($property === null || $property->organizationId !== $organizationId) {
            throw TapeChartPropertyNotFoundException::forProperty($propertyId);
        }

        $today = $this->clock->businessDate($property->timezone);

        $start = $startDate !== null && $startDate !== ''
            ? StayDate::fromString($startDate)
            : $today;
        $end = $endDate !== null && $endDate !== ''
            ? StayDate::fromString($endDate)
            : $start->plusDays(self::DEFAULT_WINDOW_DAYS - 1);

        if ($start->isAfter($end)) {
            throw new InvalidArgumentException(
                "Tape chart start date ({$start->toString()}) must be on or before end date ({$end->toString()})."
            );
        }

        $dayCount = $start->nightsUntil($end) + 1;

        if ($dayCount > self::MAX_WINDOW_DAYS) {
            throw new InvalidArgumentException(
                "Tape chart range spans {$dayCount} days, exceeding the maximum window of ".self::MAX_WINDOW_DAYS.' days.'
            );
        }

        $dates = array_map(
            static fn (StayDate $date): string => $date->toString(),
            $start->range($end->plusDays(1)),
        );

        $roomTypeDtos = $this->catalog->getRoomTypesForProperty($property->id);
        $roomTypeById = [];
        $roomTypes = [];

        foreach ($roomTypeDtos as $rt) {
            $roomTypeById[$rt->id] = $rt;
            $roomTypes[] = [
                'id' => $rt->id,
                'code' => $rt->code,
                'name' => $rt->name,
                'total_units' => $rt->totalUnits,
            ];
        }

        $ratePlanDtos = $this->pricing->getRatePlansForProperty($property->id);
        $ratePlans = [];

        foreach ($ratePlanDtos as $rp) {
            if (! $rp->isActive) {
                continue;
            }

            $ratePlans[] = [
                'id' => $rp->id,
                'code' => $rp->code,
                'name' => $rp->name,
            ];
        }

        $roomUnitDtos = $this->catalog->getRoomUnitsForProperty($property->id);
        $rooms = [];

        foreach ($roomUnitDtos as $unit) {
            $rt = $roomTypeById[$unit->roomTypeId] ?? null;

            $rooms[] = [
                'room_unit_id' => $unit->id,
                'room_type_id' => $unit->roomTypeId,
                'room_type_code' => $rt !== null ? $rt->code : '',
                'room_type_name' => $rt !== null ? $rt->name : '',
                'number' => $unit->number,
                'floor' => $unit->floor,
                'status' => $unit->status,
                'occupancy_state' => $unit->occupancyState,
            ];
        }

        $guestDtos = $this->guests->search('', 50);
        /** @var array<int, string> $guestNameMap */
        $guestNameMap = [];
        $guestOptions = [];

        foreach ($guestDtos as $g) {
            $fullName = trim($g->firstName.' '.$g->lastName);
            $displayName = $fullName !== '' ? $fullName : 'Guest #'.$g->id;
            $guestNameMap[$g->id] = $displayName;
            $guestOptions[] = [
                'id' => $g->id,
                'name' => $displayName,
                'email' => $g->email,
            ];
        }

        // Single indexed query for all active reservations overlapping [start, end].
        // A stay covers nights [arrival, departure), so it overlaps [start, end] iff
        // arrival <= end AND departure > start.
        $models = Reservation::query()
            ->with('rooms')
            ->where('organization_id', $organizationId)
            ->where('property_id', $property->id)
            ->whereIn('status', self::VISIBLE_STATUSES)
            ->where('arrival', '<=', $end->toString())
            ->where('departure', '>', $start->toString())
            ->orderBy('arrival')
            ->orderBy('code')
            ->get();

        $bookings = [];
        $unassigned = [];

        foreach ($models as $model) {
            $guestId = (int) $model->guest_id;

            if (! isset($guestNameMap[$guestId])) {
                $foundGuest = $this->guests->find($guestId);

                if ($foundGuest !== null) {
                    $fullName = trim($foundGuest->firstName.' '.$foundGuest->lastName);
                    $guestNameMap[$guestId] = $fullName !== '' ? $fullName : 'Guest #'.$guestId;
                } else {
                    $guestNameMap[$guestId] = 'Guest #'.$guestId;
                }
            }

            foreach ($model->rooms as $room) {
                if (! $room instanceof ReservationRoom) {
                    continue;
                }

                $item = [
                    'reservation_id' => (int) $model->id,
                    'code' => (string) $model->code,
                    'status' => (string) $model->status,
                    'source' => (string) $model->source,
                    'guest_id' => $guestId,
                    'guest_name' => $guestNameMap[$guestId],
                    'arrival' => (string) $model->getRawOriginal('arrival'),
                    'departure' => (string) $model->getRawOriginal('departure'),
                    'adults' => (int) $model->adults,
                    'children' => (int) $model->children,
                    'room_type_id' => (int) $room->room_type_id,
                    'rate_plan_id' => $room->rate_plan_id !== null ? (int) $room->rate_plan_id : null,
                    'room_unit_id' => $room->room_unit_id !== null ? (int) $room->room_unit_id : null,
                    'total_minor' => (int) $model->total_minor,
                    'currency' => (string) $model->currency,
                    'version' => (int) $model->version,
                ];

                if ($item['room_unit_id'] !== null) {
                    $bookings[] = $item;
                } else {
                    $unassigned[] = $item;
                }
            }
        }

        return new TapeChartDTO(
            propertyId: $property->id,
            propertyName: $property->name,
            currency: $property->currency,
            timezone: $property->timezone,
            businessDate: $today->toString(),
            startDate: $start->toString(),
            endDate: $end->toString(),
            dates: $dates,
            roomTypes: $roomTypes,
            ratePlans: $ratePlans,
            rooms: $rooms,
            bookings: $bookings,
            unassigned: $unassigned,
            guests: $guestOptions,
        );
    }

    private function organizationId(): int
    {
        $organizationId = $this->organizationContext->current()?->organizationId;

        if ($organizationId === null) {
            throw new InvalidArgumentException('An active organization context is required for the tape chart.');
        }

        return $organizationId;
    }
}
