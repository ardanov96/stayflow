<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Contracts\DTOs;

final readonly class RevenueBucketDTO
{
    public function __construct(
        public string $key,
        public string $label,
        public int $roomRevenueMinor,
        public int $taxMinor,
        public int $otherRevenueMinor,
        public int $totalRevenueMinor,
        public int $reservationCount,
        public string $currency,
    ) {}

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'room_revenue_minor' => $this->roomRevenueMinor,
            'tax_minor' => $this->taxMinor,
            'other_revenue_minor' => $this->otherRevenueMinor,
            'total_revenue_minor' => $this->totalRevenueMinor,
            'reservation_count' => $this->reservationCount,
            'currency' => $this->currency,
        ];
    }
}
