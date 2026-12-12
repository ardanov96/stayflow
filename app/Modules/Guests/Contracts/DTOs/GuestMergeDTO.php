<?php

declare(strict_types=1);

namespace App\Modules\Guests\Contracts\DTOs;

/**
 * Result of merging a duplicate guest profile into a survivor profile.
 */
final readonly class GuestMergeDTO
{
    public function __construct(
        public GuestDTO $survivor,
        public int $mergedGuestId,
        public int $documentsMoved,
        public int $reservationsReassigned,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'survivor' => $this->survivor->toArray(),
            'merged_guest_id' => $this->mergedGuestId,
            'documents_moved' => $this->documentsMoved,
            'reservations_reassigned' => $this->reservationsReassigned,
        ];
    }
}
