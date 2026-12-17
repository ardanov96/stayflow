<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Infrastructure\Queries;

use App\Modules\Reporting\Contracts\DTOs\DailyKpiRowDTO;
use App\Modules\Reporting\Contracts\DTOs\KpiReportDTO;
use App\Modules\Reporting\Domain\KpiCalculator;
use App\Modules\Reporting\Domain\ReportDateRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Index-backed read-only query for Occupancy, ADR, and RevPAR (task P2-14).
 *
 * Formulas per docs/DOMAIN_MODEL.md §4:
 *  - Room revenue: room charges (`source IN ('room', 'night_audit_room')`) plus
 *    reversals of room charges, net of tax, service charge, and add-ons.
 *  - Available room-nights: `units × nights − out_of_order_nights`, read from
 *    `inventory_days` (`total_units - blocked_units`) with fallback to active
 *    `room_types.total_units` for unmaterialized dates.
 *  - Occupancy % = sold room-nights / available room-nights.
 *  - ADR = room revenue / sold room-nights.
 *  - RevPAR = room revenue / available room-nights.
 */
final readonly class PropertyKpiQuery
{
    private const ROOM_CHARGE_SOURCES = ['room', 'night_audit_room'];

    public function __construct(
        private KpiCalculator $calculator,
    ) {}

    public function execute(ReportingPropertyContext $property, ReportDateRange $range): KpiReportDTO
    {
        $inventoryRows = $this->inventoryByDateQuery($property->organizationId, $property->id, $range)->get();
        $revenueRows = $this->roomRevenueByDateQuery($property->organizationId, $property->id, $range)->get();
        $fallbackTotalUnits = (int) $this->activeRoomTypeUnitsQuery($property->organizationId, $property->id)->sum('total_units');

        /** @var array<string, array{total: int, sold: int, blocked: int}> $inventoryByDate */
        $inventoryByDate = [];

        foreach ($inventoryRows as $row) {
            $date = (string) $row->date;
            $inventoryByDate[$date] = [
                'total' => (int) $row->total_units,
                'sold' => (int) $row->sold_units,
                'blocked' => (int) $row->blocked_units,
            ];
        }

        /** @var array<string, int> $revenueByDate */
        $revenueByDate = [];

        foreach ($revenueRows as $row) {
            $revenueByDate[(string) $row->business_date] = (int) $row->room_revenue_minor;
        }

        $daily = [];
        $totalAvailable = 0;
        $totalSold = 0;
        $totalOoo = 0;
        $totalRevenue = 0;

        foreach ($range->dates() as $date) {
            if (isset($inventoryByDate[$date])) {
                $totalUnits = $inventoryByDate[$date]['total'];
                $sold = $inventoryByDate[$date]['sold'];
                $ooo = $inventoryByDate[$date]['blocked'];
                $available = max(0, $totalUnits - $ooo);
            } else {
                $available = max(0, $fallbackTotalUnits);
                $sold = 0;
                $ooo = 0;
            }

            $revenueMinor = $revenueByDate[$date] ?? 0;

            $metrics = $this->calculator->calculate(
                currency: $property->currency,
                availableRoomNights: $available,
                soldRoomNights: $sold,
                outOfOrderNights: $ooo,
                roomRevenueMinor: $revenueMinor,
            );

            $daily[] = new DailyKpiRowDTO(date: $date, metrics: $metrics);

            $totalAvailable += $available;
            $totalSold += $sold;
            $totalOoo += $ooo;
            $totalRevenue += $revenueMinor;
        }

        $totals = $this->calculator->calculate(
            currency: $property->currency,
            availableRoomNights: $totalAvailable,
            soldRoomNights: $totalSold,
            outOfOrderNights: $totalOoo,
            roomRevenueMinor: $totalRevenue,
        );

        return new KpiReportDTO(
            propertyId: $property->id,
            propertyName: $property->name,
            currency: $property->currency,
            startDate: $range->startDate(),
            endDate: $range->endDate(),
            totals: $totals,
            daily: $daily,
        );
    }

    /**
     * Backed by `inventory_days_org_prop_date_idx (organization_id, property_id, date)`.
     */
    public function inventoryByDateQuery(int $organizationId, int $propertyId, ReportDateRange $range): Builder
    {
        return DB::table('inventory_days')
            ->selectRaw('date, SUM(total_units) as total_units, SUM(sold_units) as sold_units, SUM(blocked_units) as blocked_units')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->whereBetween('date', [$range->startDate(), $range->endDate()])
            ->groupBy('date');
    }

    /**
     * Backed by `room_types_organization_id_property_id_index (organization_id, property_id)`.
     */
    public function activeRoomTypeUnitsQuery(int $organizationId, int $propertyId): Builder
    {
        return DB::table('room_types')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->where('status', 'active')
            ->whereNull('deleted_at');
    }

    /**
     * Backed by `folio_entries_org_bdate_type_idx (organization_id, business_date, type, folio_id)`
     * plus primary-key joins on `folios` and reversed `folio_entries`.
     */
    public function roomRevenueByDateQuery(int $organizationId, int $propertyId, ReportDateRange $range): Builder
    {
        return DB::table('folio_entries as fe')
            ->join('folios as f', 'f.id', '=', 'fe.folio_id')
            ->leftJoin('folio_entries as orig', 'orig.id', '=', 'fe.reversal_of_id')
            ->selectRaw('fe.business_date, SUM(fe.amount_minor) as room_revenue_minor')
            ->where('fe.organization_id', $organizationId)
            ->where('f.organization_id', $organizationId)
            ->where('f.property_id', $propertyId)
            ->whereBetween('fe.business_date', [$range->startDate(), $range->endDate()])
            ->whereIn('fe.type', ['charge', 'reversal'])
            ->where(static function (Builder $query): void {
                $query->where(static function (Builder $charge): void {
                    $charge->where('fe.type', 'charge')
                        ->whereIn('fe.source', self::ROOM_CHARGE_SOURCES);
                })->orWhere(static function (Builder $reversal): void {
                    $reversal->where('fe.type', 'reversal')
                        ->where('orig.type', 'charge')
                        ->whereIn('orig.source', self::ROOM_CHARGE_SOURCES);
                });
            })
            ->groupBy('fe.business_date');
    }
}
