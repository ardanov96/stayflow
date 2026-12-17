<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts\DTOs;

/**
 * Current business date state of a property (task P2-13).
 */
final readonly class BusinessDateStatusDTO
{
    public function __construct(
        public int $propertyId,
        public string $currentBusinessDate,
        public ?string $lastClosedBusinessDate,
        public bool $isCurrentDateClosed,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'property_id' => $this->propertyId,
            'current_business_date' => $this->currentBusinessDate,
            'last_closed_business_date' => $this->lastClosedBusinessDate,
            'is_current_date_closed' => $this->isCurrentDateClosed,
        ];
    }
}
