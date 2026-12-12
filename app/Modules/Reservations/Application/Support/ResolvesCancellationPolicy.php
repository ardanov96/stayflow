<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Application\Support;

use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Catalog\Domain\Policy\PolicyType;
use App\Modules\Inventory\Contracts\PricingService;
use App\Modules\Reservations\Domain\CancellationPolicy;
use App\Modules\Reservations\Domain\Reservation;

/**
 * Resolves the effective cancellation policy for a reservation.
 *
 * Checks the cancellation policy linked to the reservation's rate plan first,
 * then falls back to the property's active cancellation policy, and finally
 * to a zero-fee policy when none is configured.
 */
trait ResolvesCancellationPolicy
{
    /**
     * @return array{0: int|null, 1: CancellationPolicy}
     */
    private function resolvePolicy(
        Reservation $reservation,
        PricingService $pricingService,
        CatalogService $catalogService,
    ): array {
        $rooms = $reservation->rooms();
        $ratePlanId = $rooms[0]->ratePlanId ?? null;

        if ($ratePlanId !== null) {
            $ratePlan = $pricingService->findRatePlan($ratePlanId);

            if ($ratePlan !== null && $ratePlan->cancellationPolicyId !== null) {
                $policyDto = $catalogService->getPolicy($ratePlan->cancellationPolicyId);

                if ($policyDto !== null && $policyDto->isActive) {
                    return [
                        $policyDto->id,
                        CancellationPolicy::fromStructuredTerms($policyDto->structuredTerms),
                    ];
                }
            }
        }

        $fallback = $catalogService->getActivePolicyForProperty(
            $reservation->propertyId,
            PolicyType::Cancellation,
        );

        if ($fallback !== null) {
            return [
                $fallback->id,
                CancellationPolicy::fromStructuredTerms($fallback->structuredTerms),
            ];
        }

        return [null, CancellationPolicy::free()];
    }
}
