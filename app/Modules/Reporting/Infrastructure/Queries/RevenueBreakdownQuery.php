<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Infrastructure\Queries;

use App\Modules\Reporting\Contracts\DTOs\RevenueBreakdownDTO;
use App\Modules\Reporting\Contracts\DTOs\RevenueBucketDTO;
use App\Modules\Reporting\Domain\KpiCalculator;
use App\Modules\Reporting\Domain\ReportDateRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Index-backed read-only revenue breakdown by reservation source and rate plan (task P2-14).
 *
 * Preserves exact integer minor-unit totals across both dimensions:
 * `sum(bySource) === totals === sum(byRatePlan)`.
 */
final readonly class RevenueBreakdownQuery
{
    private const ROOM_CHARGE_SOURCES = ['room', 'night_audit_room'];

    private const NON_REVENUE_ORIGINAL_TYPES = ['payment', 'deposit', 'refund'];

    public function __construct(
        private KpiCalculator $calculator,
    ) {}

    public function execute(ReportingPropertyContext $property, ReportDateRange $range): RevenueBreakdownDTO
    {
        $entries = $this->revenueEntriesQuery($property->organizationId, $property->id, $range)->get();

        /** @var array<int, array{source: string, room: int, tax: int, other: int}> $byReservation */
        $byReservation = [];

        foreach ($entries as $entry) {
            $type = (string) $entry->type;
            $entrySource = $entry->entry_source !== null ? (string) $entry->entry_source : null;
            $originalType = $entry->original_type !== null ? (string) $entry->original_type : null;
            $originalSource = $entry->original_source !== null ? (string) $entry->original_source : null;
            $amountMinor = (int) $entry->amount_minor;

            if ($type === 'reversal' && in_array($originalType, self::NON_REVENUE_ORIGINAL_TYPES, true)) {
                continue;
            }

            $reservationId = (int) $entry->reservation_id;
            $reservationSource = (string) $entry->reservation_source;

            if (! isset($byReservation[$reservationId])) {
                $byReservation[$reservationId] = [
                    'source' => $reservationSource,
                    'room' => 0,
                    'tax' => 0,
                    'other' => 0,
                ];
            }

            if (
                ($type === 'charge' && in_array($entrySource, self::ROOM_CHARGE_SOURCES, true))
                || ($type === 'reversal' && $originalType === 'charge' && in_array($originalSource, self::ROOM_CHARGE_SOURCES, true))
            ) {
                $byReservation[$reservationId]['room'] += $amountMinor;
            } elseif (
                $type === 'tax'
                || ($type === 'reversal' && $originalType === 'tax')
            ) {
                $byReservation[$reservationId]['tax'] += $amountMinor;
            } else {
                $byReservation[$reservationId]['other'] += $amountMinor;
            }
        }

        $totalRoom = 0;
        $totalTax = 0;
        $totalOther = 0;

        /** @var array<string, array{label: string, room: int, tax: int, other: int, reservations: array<int, true>}> $sourceBuckets */
        $sourceBuckets = [];

        foreach ($byReservation as $reservationId => $resTotals) {
            $totalRoom += $resTotals['room'];
            $totalTax += $resTotals['tax'];
            $totalOther += $resTotals['other'];

            $sourceKey = $resTotals['source'];

            if (! isset($sourceBuckets[$sourceKey])) {
                $sourceBuckets[$sourceKey] = [
                    'label' => $this->sourceLabel($sourceKey),
                    'room' => 0,
                    'tax' => 0,
                    'other' => 0,
                    'reservations' => [],
                ];
            }

            $sourceBuckets[$sourceKey]['room'] += $resTotals['room'];
            $sourceBuckets[$sourceKey]['tax'] += $resTotals['tax'];
            $sourceBuckets[$sourceKey]['other'] += $resTotals['other'];
            $sourceBuckets[$sourceKey]['reservations'][$reservationId] = true;
        }

        $ratePlanBuckets = $this->buildRatePlanBuckets(
            $property->organizationId,
            $property->currency,
            $byReservation,
        );

        return new RevenueBreakdownDTO(
            propertyId: $property->id,
            propertyName: $property->name,
            currency: $property->currency,
            startDate: $range->startDate(),
            endDate: $range->endDate(),
            totalRoomRevenueMinor: $totalRoom,
            totalTaxMinor: $totalTax,
            totalOtherRevenueMinor: $totalOther,
            totalRevenueMinor: $totalRoom + $totalTax + $totalOther,
            bySource: $this->toSortedBucketDtos($sourceBuckets, $property->currency),
            byRatePlan: $this->toSortedBucketDtos($ratePlanBuckets, $property->currency),
        );
    }

    /**
     * Backed by `folio_entries_org_bdate_type_idx (organization_id, business_date, type, folio_id)`
     * plus primary-key joins on `folios`, `reservations`, and reversed `folio_entries`.
     */
    public function revenueEntriesQuery(int $organizationId, int $propertyId, ReportDateRange $range): Builder
    {
        return DB::table('folio_entries as fe')
            ->join('folios as f', 'f.id', '=', 'fe.folio_id')
            ->join('reservations as r', 'r.id', '=', 'f.reservation_id')
            ->leftJoin('folio_entries as orig', 'orig.id', '=', 'fe.reversal_of_id')
            ->select([
                'r.id as reservation_id',
                'r.source as reservation_source',
                'fe.type',
                'fe.source as entry_source',
                'fe.amount_minor',
                'orig.type as original_type',
                'orig.source as original_source',
            ])
            ->where('fe.organization_id', $organizationId)
            ->where('f.organization_id', $organizationId)
            ->where('f.property_id', $propertyId)
            ->where('r.organization_id', $organizationId)
            ->whereBetween('fe.business_date', [$range->startDate(), $range->endDate()])
            ->whereIn('fe.type', ['charge', 'tax', 'adjustment', 'reversal']);
    }

    /**
     * @param  array<int, array{source: string, room: int, tax: int, other: int}>  $byReservation
     * @return array<string, array{label: string, room: int, tax: int, other: int, reservations: array<int, true>}>
     */
    private function buildRatePlanBuckets(int $organizationId, string $currency, array $byReservation): array
    {
        if ($byReservation === []) {
            return [];
        }

        $reservationIds = array_keys($byReservation);

        $roomRows = DB::table('reservation_rooms as rr')
            ->leftJoin('rate_plans as rp', 'rp.id', '=', 'rr.rate_plan_id')
            ->select([
                'rr.reservation_id',
                'rr.rate_plan_id',
                'rr.total_minor',
                'rp.code as rate_plan_code',
                'rp.name as rate_plan_name',
            ])
            ->where('rr.organization_id', $organizationId)
            ->whereIn('rr.reservation_id', $reservationIds)
            ->orderBy('rr.id')
            ->get();

        /** @var array<int, array<string, array{label: string, weight: int}>> $plansByReservation */
        $plansByReservation = [];

        foreach ($roomRows as $row) {
            $resId = (int) $row->reservation_id;
            $key = $row->rate_plan_code !== null ? (string) $row->rate_plan_code : 'unassigned';
            $label = $row->rate_plan_name !== null ? (string) $row->rate_plan_name : 'Unassigned Rate Plan';
            $weight = max(0, (int) $row->total_minor);

            if (! isset($plansByReservation[$resId][$key])) {
                $plansByReservation[$resId][$key] = [
                    'label' => $label,
                    'weight' => 0,
                ];
            }

            $plansByReservation[$resId][$key]['weight'] += $weight;
        }

        /** @var array<string, array{label: string, room: int, tax: int, other: int, reservations: array<int, true>}> $buckets */
        $buckets = [];

        foreach ($byReservation as $reservationId => $resTotals) {
            $plans = $plansByReservation[$reservationId] ?? [
                'unassigned' => ['label' => 'Unassigned Rate Plan', 'weight' => 1],
            ];

            /** @var non-empty-list<string> $keys */
            $keys = array_keys($plans);
            /** @var non-empty-list<int> $weights */
            $weights = array_values(array_map(
                static fn (array $plan): int => $plan['weight'],
                $plans,
            ));

            $roomParts = $this->calculator->allocateWeighted($resTotals['room'], $currency, $weights);
            $taxParts = $this->calculator->allocateWeighted($resTotals['tax'], $currency, $weights);
            $otherParts = $this->calculator->allocateWeighted($resTotals['other'], $currency, $weights);

            foreach ($keys as $idx => $key) {
                if (! isset($buckets[$key])) {
                    $buckets[$key] = [
                        'label' => $plans[$key]['label'],
                        'room' => 0,
                        'tax' => 0,
                        'other' => 0,
                        'reservations' => [],
                    ];
                }

                $buckets[$key]['room'] += $roomParts[$idx];
                $buckets[$key]['tax'] += $taxParts[$idx];
                $buckets[$key]['other'] += $otherParts[$idx];
                $buckets[$key]['reservations'][$reservationId] = true;
            }
        }

        return $buckets;
    }

    /**
     * @param  array<string, array{label: string, room: int, tax: int, other: int, reservations: array<int, true>}>  $buckets
     * @return list<RevenueBucketDTO>
     */
    private function toSortedBucketDtos(array $buckets, string $currency): array
    {
        $dtos = [];

        foreach ($buckets as $key => $data) {
            $dtos[] = new RevenueBucketDTO(
                key: $key,
                label: $data['label'],
                roomRevenueMinor: $data['room'],
                taxMinor: $data['tax'],
                otherRevenueMinor: $data['other'],
                totalRevenueMinor: $data['room'] + $data['tax'] + $data['other'],
                reservationCount: count($data['reservations']),
                currency: $currency,
            );
        }

        usort(
            $dtos,
            static fn (RevenueBucketDTO $a, RevenueBucketDTO $b): int => ($b->roomRevenueMinor <=> $a->roomRevenueMinor)
                ?: strcmp($a->key, $b->key),
        );

        return $dtos;
    }

    private function sourceLabel(string $source): string
    {
        return match ($source) {
            'pms' => 'PMS (Walk-in / Desk)',
            'direct' => 'Direct Booking Engine',
            default => str_starts_with($source, 'ota:')
                ? 'OTA: '.ucfirst(substr($source, 4))
                : ucfirst($source),
        };
    }
}
