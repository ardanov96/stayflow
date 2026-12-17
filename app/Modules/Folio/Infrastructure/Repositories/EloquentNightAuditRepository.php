<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Repositories;

use App\Modules\Folio\Contracts\DTOs\NightAuditReportDTO;
use App\Modules\Folio\Contracts\NightAuditRepository;
use App\Modules\Folio\Domain\FolioEntry;
use App\Modules\Folio\Domain\FolioEntryType;
use App\Modules\Folio\Domain\FolioStatus;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Database repository for night audit runs and property-day ledger reads (task P2-13).
 */
final class EloquentNightAuditRepository implements NightAuditRepository
{
    public function findForPropertyAndDate(
        int $organizationId,
        int $propertyId,
        string $businessDate,
    ): ?NightAuditReportDTO {
        $row = DB::table('night_audit_runs')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->where('business_date', $businessDate)
            ->first();

        return $row === null ? null : $this->toDto($row);
    }

    /**
     * @return list<NightAuditReportDTO>
     */
    public function listForProperty(int $organizationId, int $propertyId, int $limit = 30): array
    {
        return DB::table('night_audit_runs')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->orderByDesc('business_date')
            ->limit(max(1, min(365, $limit)))
            ->get()
            ->map(fn (object $row): NightAuditReportDTO => $this->toDto($row))
            ->values()
            ->all();
    }

    public function latestClosedBusinessDate(int $organizationId, int $propertyId): ?string
    {
        $date = DB::table('business_date_closures')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->max('date');

        return is_string($date) && $date !== '' ? substr($date, 0, 10) : null;
    }

    /**
     * @return list<FolioEntry>
     */
    public function entriesForPropertyOnDate(
        int $organizationId,
        int $propertyId,
        string $businessDate,
    ): array {
        return DB::table('folio_entries')
            ->join('folios', 'folios.id', '=', 'folio_entries.folio_id')
            ->where('folio_entries.organization_id', $organizationId)
            ->where('folios.organization_id', $organizationId)
            ->where('folios.property_id', $propertyId)
            ->where('folio_entries.business_date', $businessDate)
            ->orderBy('folio_entries.id')
            ->select([
                'folio_entries.id',
                'folio_entries.folio_id',
                'folio_entries.type',
                'folio_entries.amount_minor',
                'folio_entries.currency',
                'folio_entries.business_date',
                'folio_entries.reversal_of_id',
                'folio_entries.source',
                'folio_entries.tax_snapshot',
                'folio_entries.created_by',
            ])
            ->get()
            ->map(static fn (object $entry): FolioEntry => new FolioEntry(
                id: (int) $entry->id,
                folioId: (int) $entry->folio_id,
                type: FolioEntryType::from((string) $entry->type),
                amount: Money::ofMinor((int) $entry->amount_minor, (string) $entry->currency),
                businessDate: substr((string) $entry->business_date, 0, 10),
                reversalOfId: $entry->reversal_of_id !== null ? (int) $entry->reversal_of_id : null,
                source: $entry->source !== null ? (string) $entry->source : null,
                taxSnapshot: $entry->tax_snapshot !== null ? (array) json_decode((string) $entry->tax_snapshot, true) : null,
                createdBy: $entry->created_by !== null ? (int) $entry->created_by : null,
            ))
            ->values()
            ->all();
    }

    /**
     * @return array{count: int, balance_minor: int}
     */
    public function openFolioTotals(int $organizationId, int $propertyId): array
    {
        $row = DB::table('folios')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->where('status', FolioStatus::Open->value)
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(balance_minor), 0) as total_balance')
            ->first();

        return [
            'count' => (int) ($row->cnt ?? 0),
            'balance_minor' => (int) ($row->total_balance ?? 0),
        ];
    }

    /**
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
    ): NightAuditReportDTO {
        $now = now();

        DB::table('night_audit_runs')->insert([
            'organization_id' => $organizationId,
            'property_id' => $propertyId,
            'business_date' => $businessDate,
            'next_business_date' => $nextBusinessDate,
            'currency' => $currency,
            'status' => 'completed',
            'in_house_count' => $inHouseCount,
            'room_charges_posted_count' => $roomChargesPostedCount,
            'room_charges_skipped_count' => $roomChargesSkippedCount,
            'room_charges_posted_minor' => $roomChargesPostedMinor,
            'total_room_charges_minor' => $totalRoomChargesMinor,
            'total_taxes_minor' => $totalTaxesMinor,
            'total_other_charges_minor' => $totalOtherChargesMinor,
            'total_payments_minor' => $totalPaymentsMinor,
            'total_refunds_minor' => $totalRefundsMinor,
            'net_folio_movement_minor' => $netFolioMovementMinor,
            'open_folios_count' => $openFoliosCount,
            'open_folios_balance_minor' => $openFoliosBalanceMinor,
            'report_snapshot' => json_encode($reportSnapshot),
            'run_by' => $runBy,
            'completed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->findForPropertyAndDate($organizationId, $propertyId, $businessDate)
            ?? throw new RuntimeException('The night audit run could not be read back.');
    }

    private function toDto(object $row): NightAuditReportDTO
    {
        $decoded = is_string($row->report_snapshot)
            ? json_decode($row->report_snapshot, true)
            : $row->report_snapshot;

        /** @var array<string, mixed> $snapshot */
        $snapshot = is_array($decoded) ? $decoded : [];

        return new NightAuditReportDTO(
            id: (int) $row->id,
            organizationId: (int) $row->organization_id,
            propertyId: (int) $row->property_id,
            businessDate: substr((string) $row->business_date, 0, 10),
            nextBusinessDate: substr((string) $row->next_business_date, 0, 10),
            currency: (string) $row->currency,
            status: (string) $row->status,
            inHouseCount: (int) $row->in_house_count,
            roomChargesPostedCount: (int) $row->room_charges_posted_count,
            roomChargesSkippedCount: (int) $row->room_charges_skipped_count,
            roomChargesPostedMinor: (int) $row->room_charges_posted_minor,
            totalRoomChargesMinor: (int) $row->total_room_charges_minor,
            totalTaxesMinor: (int) $row->total_taxes_minor,
            totalOtherChargesMinor: (int) $row->total_other_charges_minor,
            totalPaymentsMinor: (int) $row->total_payments_minor,
            totalRefundsMinor: (int) $row->total_refunds_minor,
            netFolioMovementMinor: (int) $row->net_folio_movement_minor,
            openFoliosCount: (int) $row->open_folios_count,
            openFoliosBalanceMinor: (int) $row->open_folios_balance_minor,
            reportSnapshot: $snapshot,
            runBy: $row->run_by !== null ? (int) $row->run_by : null,
            completedAt: (string) $row->completed_at,
            alreadyClosed: false,
        );
    }
}
