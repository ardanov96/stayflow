<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Infrastructure\Queries;

use App\Modules\Reporting\Contracts\DTOs\CancellationReportDTO;
use App\Modules\Reporting\Contracts\DTOs\CancellationReportRowDTO;
use App\Modules\Reporting\Contracts\DTOs\OperationalListReportDTO;
use App\Modules\Reporting\Contracts\DTOs\OperationalReservationRowDTO;
use App\Modules\Reporting\Domain\ReportDateRange;
use App\Support\Date\StayDate;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Index-backed read-only operational lists: arrivals, departures, in-house, and cancellations (task P2-14).
 */
final class OperationalListsQuery
{
    private const ARRIVAL_STATUSES = ['pending_payment', 'confirmed', 'checked_in', 'checked_out'];

    private const DEPARTURE_STATUSES = ['confirmed', 'checked_in', 'checked_out'];

    private const CANCELLATION_STATUSES = ['cancelled', 'no_show'];

    public function arrivals(ReportingPropertyContext $property, ReportDateRange $range): OperationalListReportDTO
    {
        $rows = $this->arrivalsQuery($property->organizationId, $property->id, $range)->get()->all();

        return $this->hydrateOperationalList('arrivals', $property, $range, $rows);
    }

    public function departures(ReportingPropertyContext $property, ReportDateRange $range): OperationalListReportDTO
    {
        $rows = $this->departuresQuery($property->organizationId, $property->id, $range)->get()->all();

        return $this->hydrateOperationalList('departures', $property, $range, $rows);
    }

    public function inHouse(ReportingPropertyContext $property, ReportDateRange $singleDayRange): OperationalListReportDTO
    {
        $rows = $this->inHouseQuery($property->organizationId, $property->id, $singleDayRange->startDate())->get()->all();

        return $this->hydrateOperationalList('in_house', $property, $singleDayRange, $rows);
    }

    public function cancellations(ReportingPropertyContext $property, ReportDateRange $range): CancellationReportDTO
    {
        $rows = $this->cancellationsQuery($property->organizationId, $property->id, $range)->get()->all();

        if ($rows === []) {
            return new CancellationReportDTO(
                propertyId: $property->id,
                propertyName: $property->name,
                currency: $property->currency,
                startDate: $range->startDate(),
                endDate: $range->endDate(),
                count: 0,
                cancelledCount: 0,
                noShowCount: 0,
                totalLostRevenueMinor: 0,
                totalFeesMinor: 0,
                rows: [],
            );
        }

        $reservationIds = array_map(static fn (object $row): int => (int) $row->id, $rows);
        $guestIds = array_values(array_unique(array_map(static fn (object $row): int => (int) $row->guest_id, $rows)));

        $guestNames = $this->guestNamesById($property->organizationId, $guestIds);
        $eventsByReservation = $this->latestCancellationEvents($property->organizationId, $reservationIds);

        $cancelledCount = 0;
        $noShowCount = 0;
        $totalLost = 0;
        $totalFees = 0;
        $dtos = [];

        foreach ($rows as $row) {
            $resId = (int) $row->id;
            $status = (string) $row->status;
            $arrival = (string) $row->arrival;
            $departure = (string) $row->departure;
            $nights = max(0, StayDate::fromString($arrival)->nightsUntil(StayDate::fromString($departure)));
            $originalTotal = (int) $row->total_minor;

            $eventData = $eventsByReservation[$resId] ?? null;
            $feeMinor = $eventData !== null ? $eventData['fee_minor'] : 0;
            $reason = $eventData !== null ? $eventData['reason'] : null;
            $cancelledAt = $eventData !== null ? $eventData['at'] : null;

            if ($status === 'no_show') {
                $noShowCount++;
            } else {
                $cancelledCount++;
            }

            $totalLost += $originalTotal;
            $totalFees += $feeMinor;

            $dtos[] = new CancellationReportRowDTO(
                reservationId: $resId,
                code: (string) $row->code,
                status: $status,
                source: (string) $row->source,
                guestId: (int) $row->guest_id,
                guestName: $guestNames[(int) $row->guest_id] ?? 'Guest #'.((int) $row->guest_id),
                arrival: $arrival,
                departure: $departure,
                nights: $nights,
                originalTotalMinor: $originalTotal,
                feeMinor: $feeMinor,
                currency: (string) $row->currency,
                reason: $reason,
                cancelledAt: $cancelledAt,
            );
        }

        return new CancellationReportDTO(
            propertyId: $property->id,
            propertyName: $property->name,
            currency: $property->currency,
            startDate: $range->startDate(),
            endDate: $range->endDate(),
            count: count($dtos),
            cancelledCount: $cancelledCount,
            noShowCount: $noShowCount,
            totalLostRevenueMinor: $totalLost,
            totalFeesMinor: $totalFees,
            rows: $dtos,
        );
    }

    /**
     * Backed by `reservations_org_prop_arrival_idx (organization_id, property_id, arrival, status)`.
     */
    public function arrivalsQuery(int $organizationId, int $propertyId, ReportDateRange $range): Builder
    {
        return $this->baseReservationSelect($organizationId, $propertyId)
            ->whereBetween('arrival', [$range->startDate(), $range->endDate()])
            ->whereIn('status', self::ARRIVAL_STATUSES)
            ->orderBy('arrival')
            ->orderBy('code');
    }

    /**
     * Backed by `reservations_org_prop_departure_idx (organization_id, property_id, departure, status)`.
     */
    public function departuresQuery(int $organizationId, int $propertyId, ReportDateRange $range): Builder
    {
        return $this->baseReservationSelect($organizationId, $propertyId)
            ->whereBetween('departure', [$range->startDate(), $range->endDate()])
            ->whereIn('status', self::DEPARTURE_STATUSES)
            ->orderBy('departure')
            ->orderBy('code');
    }

    /**
     * Backed by `reservations_org_prop_status_dates_idx (organization_id, property_id, status, arrival, departure)`.
     */
    public function inHouseQuery(int $organizationId, int $propertyId, string $businessDate): Builder
    {
        return $this->baseReservationSelect($organizationId, $propertyId)
            ->where('status', 'checked_in')
            ->where('arrival', '<=', $businessDate)
            ->where('departure', '>', $businessDate)
            ->orderBy('arrival')
            ->orderBy('code');
    }

    /**
     * Backed by `reservations_org_prop_status_dates_idx (organization_id, property_id, status, arrival, departure)`.
     */
    public function cancellationsQuery(int $organizationId, int $propertyId, ReportDateRange $range): Builder
    {
        return $this->baseReservationSelect($organizationId, $propertyId)
            ->whereIn('status', self::CANCELLATION_STATUSES)
            ->whereBetween('arrival', [$range->startDate(), $range->endDate()])
            ->orderBy('arrival')
            ->orderBy('code');
    }

    private function baseReservationSelect(int $organizationId, int $propertyId): Builder
    {
        return DB::table('reservations')
            ->select([
                'id',
                'code',
                'status',
                'source',
                'guest_id',
                'arrival',
                'departure',
                'adults',
                'children',
                'total_minor',
                'currency',
            ])
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId);
    }

    /**
     * @param  list<object>  $rows
     */
    private function hydrateOperationalList(
        string $reportType,
        ReportingPropertyContext $property,
        ReportDateRange $range,
        array $rows,
    ): OperationalListReportDTO {
        if ($rows === []) {
            return new OperationalListReportDTO(
                reportType: $reportType,
                propertyId: $property->id,
                propertyName: $property->name,
                currency: $property->currency,
                startDate: $range->startDate(),
                endDate: $range->endDate(),
                count: 0,
                totalRooms: 0,
                rows: [],
            );
        }

        $reservationIds = array_map(static fn (object $row): int => (int) $row->id, $rows);
        $guestIds = array_values(array_unique(array_map(static fn (object $row): int => (int) $row->guest_id, $rows)));

        $guestNames = $this->guestNamesById($property->organizationId, $guestIds);
        $roomsByReservation = $this->roomsByReservationId($property->organizationId, $reservationIds);
        $balancesByReservation = $this->folioBalancesByReservationId(
            $property->organizationId,
            $property->id,
            $reservationIds,
        );

        $dtos = [];
        $totalRooms = 0;

        foreach ($rows as $row) {
            $resId = (int) $row->id;
            $arrival = (string) $row->arrival;
            $departure = (string) $row->departure;
            $nights = max(0, StayDate::fromString($arrival)->nightsUntil(StayDate::fromString($departure)));
            $roomMeta = $roomsByReservation[$resId] ?? ['count' => 0, 'types' => [], 'units' => []];
            $totalRooms += $roomMeta['count'];

            $dtos[] = new OperationalReservationRowDTO(
                reservationId: $resId,
                code: (string) $row->code,
                status: (string) $row->status,
                source: (string) $row->source,
                guestId: (int) $row->guest_id,
                guestName: $guestNames[(int) $row->guest_id] ?? 'Guest #'.((int) $row->guest_id),
                arrival: $arrival,
                departure: $departure,
                nights: $nights,
                adults: (int) $row->adults,
                children: (int) $row->children,
                roomCount: $roomMeta['count'],
                roomTypes: $roomMeta['types'],
                roomUnits: $roomMeta['units'],
                totalMinor: (int) $row->total_minor,
                folioBalanceMinor: $balancesByReservation[$resId] ?? 0,
                currency: (string) $row->currency,
            );
        }

        return new OperationalListReportDTO(
            reportType: $reportType,
            propertyId: $property->id,
            propertyName: $property->name,
            currency: $property->currency,
            startDate: $range->startDate(),
            endDate: $range->endDate(),
            count: count($dtos),
            totalRooms: $totalRooms,
            rows: $dtos,
        );
    }

    /**
     * @param  list<int>  $guestIds
     * @return array<int, string>
     */
    private function guestNamesById(int $organizationId, array $guestIds): array
    {
        if ($guestIds === []) {
            return [];
        }

        $rows = DB::table('guests')
            ->select(['id', 'first_name', 'last_name'])
            ->where('organization_id', $organizationId)
            ->whereIn('id', $guestIds)
            ->get();

        $map = [];

        foreach ($rows as $row) {
            $full = trim(((string) $row->first_name).' '.((string) $row->last_name));
            $map[(int) $row->id] = $full !== '' ? $full : 'Guest #'.((int) $row->id);
        }

        return $map;
    }

    /**
     * @param  list<int>  $reservationIds
     * @return array<int, array{count: int, types: list<string>, units: list<string>}>
     */
    private function roomsByReservationId(int $organizationId, array $reservationIds): array
    {
        $rows = DB::table('reservation_rooms as rr')
            ->leftJoin('room_types as rt', 'rt.id', '=', 'rr.room_type_id')
            ->leftJoin('room_units as ru', 'ru.id', '=', 'rr.room_unit_id')
            ->select([
                'rr.reservation_id',
                'rt.code as room_type_code',
                'rt.name as room_type_name',
                'ru.number as room_unit_number',
            ])
            ->where('rr.organization_id', $organizationId)
            ->whereIn('rr.reservation_id', $reservationIds)
            ->orderBy('rr.id')
            ->get();

        $map = [];

        foreach ($rows as $row) {
            $resId = (int) $row->reservation_id;

            if (! isset($map[$resId])) {
                $map[$resId] = ['count' => 0, 'types' => [], 'units' => []];
            }

            $map[$resId]['count']++;

            if ($row->room_type_code !== null) {
                $typeLabel = (string) $row->room_type_code;

                if (! in_array($typeLabel, $map[$resId]['types'], true)) {
                    $map[$resId]['types'][] = $typeLabel;
                }
            }

            if ($row->room_unit_number !== null) {
                $unitLabel = (string) $row->room_unit_number;

                if (! in_array($unitLabel, $map[$resId]['units'], true)) {
                    $map[$resId]['units'][] = $unitLabel;
                }
            }
        }

        return $map;
    }

    /**
     * @param  list<int>  $reservationIds
     * @return array<int, int>
     */
    private function folioBalancesByReservationId(int $organizationId, int $propertyId, array $reservationIds): array
    {
        $rows = DB::table('folios')
            ->select(['reservation_id', 'balance_minor'])
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->whereIn('reservation_id', $reservationIds)
            ->get();

        $map = [];

        foreach ($rows as $row) {
            $map[(int) $row->reservation_id] = (int) $row->balance_minor;
        }

        return $map;
    }

    /**
     * Backed by `reservation_events_org_res_type_idx (organization_id, reservation_id, type)`.
     *
     * @param  list<int>  $reservationIds
     * @return array<int, array{fee_minor: int, reason: ?string, at: ?string}>
     */
    private function latestCancellationEvents(int $organizationId, array $reservationIds): array
    {
        $rows = DB::table('reservation_events')
            ->select(['id', 'reservation_id', 'type', 'payload', 'at'])
            ->where('organization_id', $organizationId)
            ->whereIn('reservation_id', $reservationIds)
            ->whereIn('type', self::CANCELLATION_STATUSES)
            ->orderBy('id')
            ->get();

        $map = [];

        foreach ($rows as $row) {
            $payload = [];

            if (is_string($row->payload) && $row->payload !== '') {
                $decoded = json_decode($row->payload, true);

                if (is_array($decoded)) {
                    $payload = $decoded;
                }
            }

            $feeMinor = isset($payload['fee_minor']) && is_numeric($payload['fee_minor'])
                ? (int) $payload['fee_minor']
                : 0;
            $reason = isset($payload['reason']) && is_string($payload['reason']) && $payload['reason'] !== ''
                ? $payload['reason']
                : null;

            $map[(int) $row->reservation_id] = [
                'fee_minor' => $feeMinor,
                'reason' => $reason,
                'at' => $row->at !== null ? (string) $row->at : null,
            ];
        }

        return $map;
    }
}
