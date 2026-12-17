<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain;

use App\Support\Money\Money;

/**
 * Pure domain summary of all folio movements on a property business date (task P2-13).
 *
 * Guarantees exact reconciliation in integer minor units:
 * `netFolioMovement === totalRoomCharges + totalTaxes + totalOtherCharges - totalPayments + totalRefunds`.
 */
final readonly class NightAuditSummary
{
    public function __construct(
        public string $currency,
        public Money $totalRoomCharges,
        public Money $totalTaxes,
        public Money $totalOtherCharges,
        public Money $totalPayments,
        public Money $totalRefunds,
        public Money $netFolioMovement,
        public int $entriesCount,
    ) {}
}
