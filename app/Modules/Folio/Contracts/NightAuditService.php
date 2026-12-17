<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts;

use App\Modules\Folio\Contracts\DTOs\BusinessDateStatusDTO;
use App\Modules\Folio\Contracts\DTOs\NightAuditReportDTO;
use DateTimeImmutable;

/**
 * Public service contract for Night Audit and Business Date Close (task P2-13).
 */
interface NightAuditService
{
    /**
     * Run night audit for a property and business date:
     *  1. Post missing nightly room charges for in-house guests.
     *  2. Close and lock the business date (`business_date_closures`).
     *  3. Produce and persist the daily audit report.
     *
     * Safe to re-run: running twice posts once and returns the persisted report
     * with `alreadyClosed = true`.
     */
    public function run(
        int $propertyId,
        string $businessDate,
        ?int $userId = null,
    ): NightAuditReportDTO;

    public function findReport(int $propertyId, string $businessDate): ?NightAuditReportDTO;

    /**
     * @return list<NightAuditReportDTO>
     */
    public function listReports(int $propertyId, int $limit = 30): array;

    public function businessDateStatus(int $propertyId, ?DateTimeImmutable $at = null): BusinessDateStatusDTO;
}
