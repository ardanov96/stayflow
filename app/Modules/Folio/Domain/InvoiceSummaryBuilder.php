<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain;

use App\Support\Money\Money;

/**
 * Builds an {@see InvoiceSummary} from a {@see Folio} using exact integer minor units.
 *
 * Guarantees that `grandTotal - paymentsTotal === balanceDue === folio.balance`
 * (invariant 3 of docs/DOMAIN_MODEL.md §3).
 */
final class InvoiceSummaryBuilder
{
    public function build(Folio $folio): InvoiceSummary
    {
        $currency = $folio->currency();

        $subtotal = Money::zero($currency);
        $taxTotal = Money::zero($currency);
        $serviceChargeTotal = Money::zero($currency);
        $paymentsSigned = Money::zero($currency);

        $lineItems = [];
        /** @var array<string, array{label: string, kind: string, amount: Money}> $taxGroups */
        $taxGroups = [];

        foreach ($folio->entries() as $entry) {
            $source = $entry->source ?? $entry->type->value;

            $lineItems[] = [
                'date' => $entry->businessDate,
                'type' => $entry->type->value,
                'source' => $source,
                'amount_minor' => $entry->amount->amountMinor,
                'currency' => $currency,
            ];

            match ($entry->type) {
                FolioEntryType::Charge, FolioEntryType::Adjustment, FolioEntryType::Reversal => $subtotal = $subtotal->plus($entry->amount),
                FolioEntryType::Payment, FolioEntryType::Deposit, FolioEntryType::Refund => $paymentsSigned = $paymentsSigned->plus($entry->amount),
                FolioEntryType::Tax => $this->accumulateTax(
                    entry: $entry,
                    currency: $currency,
                    taxTotal: $taxTotal,
                    serviceChargeTotal: $serviceChargeTotal,
                    taxGroups: $taxGroups,
                ),
            };
        }

        $grandTotal = $subtotal->plus($taxTotal)->plus($serviceChargeTotal);
        $paymentsTotal = $paymentsSigned->negate();
        $balanceDue = $grandTotal->minus($paymentsTotal);

        $taxBreakdown = [];
        foreach ($taxGroups as $group) {
            $taxBreakdown[] = [
                'label' => $group['label'],
                'kind' => $group['kind'],
                'amount_minor' => $group['amount']->amountMinor,
                'currency' => $currency,
            ];
        }

        return new InvoiceSummary(
            currency: $currency,
            subtotal: $subtotal,
            taxTotal: $taxTotal,
            serviceChargeTotal: $serviceChargeTotal,
            grandTotal: $grandTotal,
            paymentsTotal: $paymentsTotal,
            balanceDue: $balanceDue,
            lineItems: $lineItems,
            taxBreakdown: $taxBreakdown,
        );
    }

    /**
     * @param  array<string, array{label: string, kind: string, amount: Money}>  $taxGroups
     */
    private function accumulateTax(
        FolioEntry $entry,
        string $currency,
        Money &$taxTotal,
        Money &$serviceChargeTotal,
        array &$taxGroups,
    ): void {
        $snapshot = $entry->taxSnapshot ?? [];
        $kind = isset($snapshot['kind'])
            ? (string) $snapshot['kind']
            : ($entry->source === 'service_charge' ? 'service_charge' : 'tax');

        $label = isset($snapshot['name']) && (string) $snapshot['name'] !== ''
            ? (string) $snapshot['name']
            : ($entry->source ?? ($kind === 'service_charge' ? 'service_charge' : 'tax'));

        if ($kind === 'service_charge') {
            $serviceChargeTotal = $serviceChargeTotal->plus($entry->amount);
        } else {
            $taxTotal = $taxTotal->plus($entry->amount);
        }

        $key = $kind.':'.$label;
        if (! isset($taxGroups[$key])) {
            $taxGroups[$key] = [
                'label' => $label,
                'kind' => $kind,
                'amount' => Money::zero($currency),
            ];
        }

        $taxGroups[$key]['amount'] = $taxGroups[$key]['amount']->plus($entry->amount);
    }
}
