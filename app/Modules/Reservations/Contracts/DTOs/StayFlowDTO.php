<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Contracts\DTOs;

/**
 * The result of a check-in or a check-out.
 *
 * It carries the warnings the staff needs: an arrival before the
 * check-in time, a departure after the check-out time, and what the
 * guest still owes.
 */
final readonly class StayFlowDTO
{
    public function __construct(
        public ReservationDTO $reservation,
        public bool $early = false,
        public bool $late = false,
        public int $balanceMinor = 0,
        public bool $overridden = false,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'reservation' => $this->reservation->toArray(),
            'early' => $this->early,
            'late' => $this->late,
            'balance_minor' => $this->balanceMinor,
            'currency' => $this->reservation->currency,
            'overridden' => $this->overridden,
        ];
    }
}
