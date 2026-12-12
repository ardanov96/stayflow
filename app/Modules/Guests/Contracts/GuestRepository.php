<?php

declare(strict_types=1);

namespace App\Modules\Guests\Contracts;

use App\Modules\Guests\Contracts\DTOs\GuestDTO;
use App\Modules\Guests\Contracts\DTOs\IdentityDocumentDTO;
use App\Modules\Guests\Domain\IdentityDocumentType;

/**
 * Persistence contract for guests and their encrypted identity documents.
 */
interface GuestRepository
{
    public function find(int $organizationId, int $guestId): ?GuestDTO;

    /**
     * @param  array{
     *     first_name: string,
     *     last_name: string,
     *     email: string|null,
     *     email_normalized: string|null,
     *     phone: string|null,
     *     phone_e164: string|null,
     *     country: string|null,
     *     language: string,
     *     notes: string|null
     * }  $data
     */
    public function create(int $organizationId, array $data): GuestDTO;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(int $organizationId, int $guestId, array $data): GuestDTO;

    /**
     * Search active (non-merged) guests by name, normalized email, or normalized phone.
     *
     * Never searches encrypted columns (`notes` or identity document numbers).
     *
     * @return list<GuestDTO>
     */
    public function search(int $organizationId, string $query, int $limit = 25): array;

    public function addIdentityDocument(
        int $organizationId,
        int $guestId,
        IdentityDocumentType $type,
        string $number,
        ?string $country,
        ?string $expiry,
    ): IdentityDocumentDTO;

    /**
     * @return list<IdentityDocumentDTO>
     */
    public function identityDocumentsFor(int $organizationId, int $guestId): array;

    /**
     * Reassign all identity documents from one guest to another within the same organization.
     *
     * @return int Number of documents moved.
     */
    public function reassignIdentityDocuments(int $organizationId, int $fromGuestId, int $toGuestId): int;

    public function markMerged(int $organizationId, int $sourceGuestId, int $targetGuestId): void;
}
