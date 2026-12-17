<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts;

use App\Modules\Folio\Contracts\DTOs\NightAuditReportDTO;
use App\Modules\Folio\Domain\FolioEntry;

/**
 * Persistence contract for night audit runs and property-day ledger reads (task P2-13).
 */
interface NightAuditRepository
{
    public function findForPropertyAndDate(
        int $organizationId,
        int $propertyId,
        string $businessDate,
    ): ?NightAuditReportDTO;

    /**
     * @return list<NightAuditReportDTO>
     */
    public function listForProperty(int $organizationId, int $propertyId, int $limit = 30): array;

    public function latestClosedBusinessDate(int $organizationId, int $propertyId): ?string;

    /**
     * Read all ledger entries posted on a property's business date.
     *
     * @return list<FolioEntry>
     */
    public function entriesForPropertyOnDate(
        int $organizationId,
        int $propertyId,
        string $businessDate,
    ): array;

    /**
     * Snapshot count and total balance (minor units) of currently open folios for a property.
     *
     * @return array{count: int, balance_minor: int}
     */
    public function openFolioTotals(int $organizationId, int $propertyId): array;

    /**
     * Persist a completed night audit run.
     *
     * @param  array<string, mixed>  $reportSnapshot
     */
    public function recordRun(
        int $organizationId,
        int $propertyId,
        string $businessDate,
        string $nextBusinessDate,
        string $currency,
        int $inHouseCount,
        int $roomChargesPostedCount,
        int $roomChargesSkippedCount,
        int $roomChargesPostedMinor,
        int $totalRoomChargesMinor,
        int $totalTaxesMinor,
        int $totalOtherChargesMinor,
        int $totalPaymentsMinor,
        int $totalRefundsMinor,
        int $netFolioMovementMinor,
        int $openFoliosCount,
        int $openFoliosBalanceMinor,
        array $reportSnapshot,
        ?int $runBy = null,
    ): NightAuditReportDTO;
}
