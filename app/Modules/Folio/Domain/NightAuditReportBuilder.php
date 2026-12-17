<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain;

use App\Modules\Folio\Domain\Exceptions\UnbalancedFolioException;
use App\Support\Money\Money;

/**
 * Pure domain aggregator for a property's daily night audit totals (task P2-13).
 *
 * Uses exact integer {@see Money} arithmetic (never floats) and enforces
 * single-currency consistency (invariant 9 of docs/DOMAIN_MODEL.md §3).
 */
final class NightAuditReportBuilder
{
    /**
     * Room-charge sources recognized as nightly room revenue.
     */
    private const ROOM_CHARGE_SOURCES = ['room', 'night_audit_room'];

    /**
     * @param  list<FolioEntry>  $entries
     */
    public function build(string $currency, array $entries): NightAuditSummary
    {
        $roomCharges = Money::zero($currency);
        $taxes = Money::zero($currency);
        $otherCharges = Money::zero($currency);
        $payments = Money::zero($currency);
        $refunds = Money::zero($currency);
        $netMovement = Money::zero($currency);

        foreach ($entries as $entry) {
            $entryCurrency = $entry->amount->getCurrency()->getCurrencyCode();

            if ($entryCurrency !== $currency) {
                throw UnbalancedFolioException::currencyMismatch($currency, $entryCurrency);
            }

            $netMovement = $netMovement->plus($entry->amount);

            match ($entry->type) {
                FolioEntryType::Charge => $this->isRoomCharge($entry)
                    ? $roomCharges = $roomCharges->plus($entry->amount)
                    : $otherCharges = $otherCharges->plus($entry->amount),
                FolioEntryType::Tax => $taxes = $taxes->plus($entry->amount),
                FolioEntryType::Adjustment, FolioEntryType::Reversal => $otherCharges = $otherCharges->plus($entry->amount),
                FolioEntryType::Payment, FolioEntryType::Deposit => $payments = $payments->plus($entry->amount->negate()),
                FolioEntryType::Refund => $refunds = $refunds->plus($entry->amount),
            };
        }

        return new NightAuditSummary(
            currency: $currency,
            totalRoomCharges: $roomCharges,
            totalTaxes: $taxes,
            totalOtherCharges: $otherCharges,
            totalPayments: $payments,
            totalRefunds: $refunds,
            netFolioMovement: $netMovement,
            entriesCount: count($entries),
        );
    }

    public static function isRoomCharge(FolioEntry $entry): bool
    {
        return $entry->type === FolioEntryType::Charge
            && in_array($entry->source, self::ROOM_CHARGE_SOURCES, true);
    }
}
