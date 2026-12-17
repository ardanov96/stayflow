<?php

declare(strict_types=1);

namespace App\Modules\Platform\Contracts\DTOs;

/**
 * Staff invitation summary (never includes token_hash or plaintext token) (task P2-15).
 */
final readonly class StaffInvitationDTO
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public ?int $propertyId,
        public string $email,
        public string $role,
        public string $status,
        public ?int $invitedBy,
        public string $expiresAt,
        public ?string $acceptedAt,
        public ?string $revokedAt,
        public string $createdAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organizationId,
            'property_id' => $this->propertyId,
            'email' => $this->email,
            'role' => $this->role,
            'status' => $this->status,
            'invited_by' => $this->invitedBy,
            'expires_at' => $this->expiresAt,
            'accepted_at' => $this->acceptedAt,
            'revoked_at' => $this->revokedAt,
            'created_at' => $this->createdAt,
        ];
    }
}
