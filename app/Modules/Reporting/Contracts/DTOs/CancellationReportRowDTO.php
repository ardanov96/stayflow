<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Contracts\DTOs;

final readonly class CancellationReportRowDTO
{
    public function __construct(
        public int $reservationId,
        public string $code,
        public string $status,
        public string $source,
        public int $guestId,
        public string $guestName,
        public string $arrival,
        public string $departure,
        public int $nights,
        public int $originalTotalMinor,
        public int $feeMinor,
        public string $currency,
        public ?string $reason,
        public ?string $cancelledAt,
    ) {}

    /**
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return [
            'reservation_id' => $this->reservationId,
            'code' => $this->code,
            'status' => $this->status,
            'source' => $this->source,
            'guest_id' => $this->guestId,
            'guest_name' => $this->guestName,
            'arrival' => $this->arrival,
            'departure' => $this->departure,
            'nights' => $this->nights,
            'original_total_minor' => $this->originalTotalMinor,
            'fee_minor' => $this->feeMinor,
            'currency' => $this->currency,
            'reason' => $this->reason,
            'cancelled_at' => $this->cancelledAt,
        ];
    }
}
