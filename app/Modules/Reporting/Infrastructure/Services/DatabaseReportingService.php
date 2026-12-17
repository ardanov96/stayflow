<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Infrastructure\Services;

use App\Modules\Reporting\Contracts\DTOs\CancellationReportDTO;
use App\Modules\Reporting\Contracts\DTOs\KpiReportDTO;
use App\Modules\Reporting\Contracts\DTOs\OperationalListReportDTO;
use App\Modules\Reporting\Contracts\DTOs\RevenueBreakdownDTO;
use App\Modules\Reporting\Contracts\ReportingService;
use App\Modules\Reporting\Domain\ReportDateRange;
use App\Modules\Reporting\Infrastructure\Queries\OperationalListsQuery;
use App\Modules\Reporting\Infrastructure\Queries\PropertyKpiQuery;
use App\Modules\Reporting\Infrastructure\Queries\ReportingPropertyLookup;
use App\Modules\Reporting\Infrastructure\Queries\RevenueBreakdownQuery;

/**
 * Read-only database-backed implementation of {@see ReportingService} (task P2-14).
 */
final readonly class DatabaseReportingService implements ReportingService
{
    public function __construct(
        private ReportingPropertyLookup $properties,
        private PropertyKpiQuery $kpiQuery,
        private RevenueBreakdownQuery $revenueQuery,
        private OperationalListsQuery $operationalQuery,
    ) {}

    public function kpi(
        int $organizationId,
        int $propertyId,
        string $startDate,
        string $endDate,
    ): KpiReportDTO {
        $range = ReportDateRange::fromStrings($startDate, $endDate);
        $property = $this->properties->findOrFail($organizationId, $propertyId);

        return $this->kpiQuery->execute($property, $range);
    }

    public function revenueBreakdown(
        int $organizationId,
        int $propertyId,
        string $startDate,
        string $endDate,
    ): RevenueBreakdownDTO {
        $range = ReportDateRange::fromStrings($startDate, $endDate);
        $property = $this->properties->findOrFail($organizationId, $propertyId);

        return $this->revenueQuery->execute($property, $range);
    }

    public function arrivals(
        int $organizationId,
        int $propertyId,
        string $startDate,
        string $endDate,
    ): OperationalListReportDTO {
        $range = ReportDateRange::fromStrings($startDate, $endDate);
        $property = $this->properties->findOrFail($organizationId, $propertyId);

        return $this->operationalQuery->arrivals($property, $range);
    }

    public function departures(
        int $organizationId,
        int $propertyId,
        string $startDate,
        string $endDate,
    ): OperationalListReportDTO {
        $range = ReportDateRange::fromStrings($startDate, $endDate);
        $property = $this->properties->findOrFail($organizationId, $propertyId);

        return $this->operationalQuery->departures($property, $range);
    }

    public function inHouse(
        int $organizationId,
        int $propertyId,
        string $businessDate,
    ): OperationalListReportDTO {
        $range = ReportDateRange::singleDay($businessDate);
        $property = $this->properties->findOrFail($organizationId, $propertyId);

        return $this->operationalQuery->inHouse($property, $range);
    }

    public function cancellations(
        int $organizationId,
        int $propertyId,
        string $startDate,
        string $endDate,
    ): CancellationReportDTO {
        $range = ReportDateRange::fromStrings($startDate, $endDate);
        $property = $this->properties->findOrFail($organizationId, $propertyId);

        return $this->operationalQuery->cancellations($property, $range);
    }
}
