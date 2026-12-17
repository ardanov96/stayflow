<?php

declare(strict_types=1);

namespace App\Modules\Folio\Application\Actions;

use App\Modules\Folio\Contracts\DTOs\BusinessDateStatusDTO;
use App\Modules\Folio\Contracts\FolioPropertyLookup;
use App\Modules\Folio\Contracts\FolioRepository;
use App\Modules\Folio\Contracts\NightAuditRepository;
use App\Modules\Folio\Domain\Exceptions\NightAuditPropertyNotFoundException;
use App\Support\Date\PropertyClock;
use App\Support\Date\StayDate;
use DateTimeImmutable;

/**
 * Resolve a property's current open business date and last closed date (task P2-13).
 */
final readonly class GetBusinessDateStatusAction
{
    public function __construct(
        private FolioPropertyLookup $properties,
        private FolioRepository $folios,
        private NightAuditRepository $nightAudits,
        private PropertyClock $clock,
    ) {}

    public function execute(
        int $organizationId,
        int $propertyId,
        ?DateTimeImmutable $at = null,
    ): BusinessDateStatusDTO {
        $property = $this->properties->find($propertyId);

        if ($property === null || $property->organizationId !== $organizationId) {
            throw NightAuditPropertyNotFoundException::forProperty($propertyId);
        }

        $lastClosed = $this->nightAudits->latestClosedBusinessDate($organizationId, $property->id);
        $currentDate = $lastClosed !== null
            ? StayDate::fromString($lastClosed)->plusDays(1)->toString()
            : $this->clock->today($property->timezone, $at)->toString();

        return new BusinessDateStatusDTO(
            propertyId: $property->id,
            currentBusinessDate: $currentDate,
            lastClosedBusinessDate: $lastClosed,
            isCurrentDateClosed: $this->folios->businessDateIsClosed($organizationId, $property->id, $currentDate),
        );
    }
}
