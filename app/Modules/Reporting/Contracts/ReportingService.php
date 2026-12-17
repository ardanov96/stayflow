<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Contracts;

use App\Modules\Reporting\Contracts\DTOs\CancellationReportDTO;
use App\Modules\Reporting\Contracts\DTOs\KpiReportDTO;
use App\Modules\Reporting\Contracts\DTOs\OperationalListReportDTO;
use App\Modules\Reporting\Contracts\DTOs\RevenueBreakdownDTO;

/**
 * Public read-only contract of the Reporting module (task P2-14).
 *
 * All reports are scoped strictly by `$organizationId` and `$propertyId` and
 * operate on business dates (never wall-clock timestamps) per docs/DOMAIN_MODEL.md §4.
 */
interface ReportingService
{
    public function kpi(
        int $organizationId,
        int $propertyId,
        string $startDate,
        string $endDate,
    ): KpiReportDTO;

    public function revenueBreakdown(
        int $organizationId,
        int $propertyId,
        string $startDate,
        string $endDate,
    ): RevenueBreakdownDTO;

    public function arrivals(
        int $organizationId,
        int $propertyId,
        string $startDate,
        string $endDate,
    ): OperationalListReportDTO;

    public function departures(
        int $organizationId,
        int $propertyId,
        string $startDate,
        string $endDate,
    ): OperationalListReportDTO;

    public function inHouse(
        int $organizationId,
        int $propertyId,
        string $businessDate,
    ): OperationalListReportDTO;

    public function cancellations(
        int $organizationId,
        int $propertyId,
        string $startDate,
        string $endDate,
    ): CancellationReportDTO;
}
