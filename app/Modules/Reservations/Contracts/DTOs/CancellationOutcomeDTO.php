<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Contracts\DTOs;

/**
 * The result of cancelling a reservation or marking it as no-show.
 */
final readonly class CancellationOutcomeDTO
{
    public function __construct(
        public ReservationDTO $reservation,
        public int $feeMinor,
        public string $currency,
        public bool $alreadyProcessed = false,
        public int $nightsReleased = 0,
        public bool $notificationSent = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'reservation' => $this->reservation->toArray(),
            'fee_minor' => $this->feeMinor,
            'currency' => $this->currency,
            'already_processed' => $this->alreadyProcessed,
            'nights_released' => $this->nightsReleased,
            'notification_sent' => $this->notificationSent,
        ];
    }
}
