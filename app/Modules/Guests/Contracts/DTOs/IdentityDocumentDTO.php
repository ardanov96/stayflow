<?php

declare(strict_types=1);

namespace App\Modules\Guests\Contracts\DTOs;

/**
 * Decrypted guest identity document returned only through audited reads.
 */
final readonly class IdentityDocumentDTO
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $guestId,
        public string $type,
        public string $number,
        public ?string $country,
        public ?string $expiry,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organizationId,
            'guest_id' => $this->guestId,
            'type' => $this->type,
            'number' => $this->number,
            'country' => $this->country,
            'expiry' => $this->expiry,
        ];
    }
}
