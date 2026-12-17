<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts\DTOs;

/**
 * Completed night audit run report (task P2-13).
 */
final readonly class NightAuditReportDTO
{
    /**
     * @param  array<string, mixed>  $reportSnapshot
     */
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $propertyId,
        public string $businessDate,
        public string $nextBusinessDate,
        public string $currency,
        public string $status,
        public int $inHouseCount,
        public int $roomChargesPostedCount,
        public int $roomChargesSkippedCount,
        public int $roomChargesPostedMinor,
        public int $totalRoomChargesMinor,
        public int $totalTaxesMinor,
        public int $totalOtherChargesMinor,
        public int $totalPaymentsMinor,
        public int $totalRefundsMinor,
        public int $netFolioMovementMinor,
        public int $openFoliosCount,
        public int $openFoliosBalanceMinor,
        public array $reportSnapshot,
        public ?int $runBy,
        public string $completedAt,
        public bool $alreadyClosed = false,
    ) {}

    public function withAlreadyClosed(bool $alreadyClosed): self
    {
        return new self(
            id: $this->id,
            organizationId: $this->organizationId,
            propertyId: $this->propertyId,
            businessDate: $this->businessDate,
            nextBusinessDate: $this->nextBusinessDate,
            currency: $this->currency,
            status: $this->status,
            inHouseCount: $this->inHouseCount,
            roomChargesPostedCount: $this->roomChargesPostedCount,
            roomChargesSkippedCount: $this->roomChargesSkippedCount,
            roomChargesPostedMinor: $this->roomChargesPostedMinor,
            totalRoomChargesMinor: $this->totalRoomChargesMinor,
            totalTaxesMinor: $this->totalTaxesMinor,
            totalOtherChargesMinor: $this->totalOtherChargesMinor,
            totalPaymentsMinor: $this->totalPaymentsMinor,
            totalRefundsMinor: $this->totalRefundsMinor,
            netFolioMovementMinor: $this->netFolioMovementMinor,
            openFoliosCount: $this->openFoliosCount,
            openFoliosBalanceMinor: $this->openFoliosBalanceMinor,
            reportSnapshot: $this->reportSnapshot,
            runBy: $this->runBy,
            completedAt: $this->completedAt,
            alreadyClosed: $alreadyClosed,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organizationId,
            'property_id' => $this->propertyId,
            'business_date' => $this->businessDate,
            'next_business_date' => $this->nextBusinessDate,
            'currency' => $this->currency,
            'status' => $this->status,
            'already_closed' => $this->alreadyClosed,
            'in_house_count' => $this->inHouseCount,
            'room_charges_posted_count' => $this->roomChargesPostedCount,
            'room_charges_skipped_count' => $this->roomChargesSkippedCount,
            'room_charges_posted_minor' => $this->roomChargesPostedMinor,
            'total_room_charges_minor' => $this->totalRoomChargesMinor,
            'total_taxes_minor' => $this->totalTaxesMinor,
            'total_other_charges_minor' => $this->totalOtherChargesMinor,
            'total_payments_minor' => $this->totalPaymentsMinor,
            'total_refunds_minor' => $this->totalRefundsMinor,
            'net_folio_movement_minor' => $this->netFolioMovementMinor,
            'open_folios_count' => $this->openFoliosCount,
            'open_folios_balance_minor' => $this->openFoliosBalanceMinor,
            'report_snapshot' => $this->reportSnapshot,
            'run_by' => $this->runBy,
            'completed_at' => $this->completedAt,
        ];
    }
}
