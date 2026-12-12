<?php

declare(strict_types=1);

namespace App\Modules\Guests\Contracts;

use App\Modules\Guests\Contracts\DTOs\GuestDTO;
use App\Modules\Guests\Contracts\DTOs\GuestMergeDTO;
use App\Modules\Guests\Contracts\DTOs\IdentityDocumentDTO;
use App\Modules\Guests\Domain\IdentityDocumentType;

/**
 * Public contract for the Guests module (PMS guest profiles & CRM foundation).
 */
interface GuestService
{
    public function create(
        string $firstName,
        string $lastName,
        ?string $email = null,
        ?string $phone = null,
        ?string $country = null,
        string $language = 'en',
        ?string $notes = null,
        ?int $userId = null,
    ): GuestDTO;

    public function update(
        int $guestId,
        ?string $firstName = null,
        ?string $lastName = null,
        ?string $email = null,
        ?string $phone = null,
        ?string $country = null,
        ?string $language = null,
        ?string $notes = null,
        ?int $userId = null,
    ): GuestDTO;

    public function find(int $guestId): ?GuestDTO;

    /**
     * @return list<GuestDTO>
     */
    public function search(string $query, int $limit = 25): array;

    public function addIdentityDocument(
        int $guestId,
        IdentityDocumentType $type,
        string $number,
        ?string $country = null,
        ?string $expiry = null,
        ?int $userId = null,
    ): IdentityDocumentDTO;

    /**
     * View a guest's decrypted identity documents.
     *
     * Every call records an audit entry (`guest.identity_documents.viewed`)
     * without logging raw document numbers.
     *
     * @return list<IdentityDocumentDTO>
     */
    public function viewIdentityDocuments(int $guestId, ?int $userId = null): array;

    /**
     * Link a guest to a reservation in the current organization.
     *
     * @param  'primary'|'companion'  $role
     * @return list<int> Updated reservation IDs linked to this guest.
     */
    public function linkToReservation(
        int $guestId,
        int $reservationId,
        string $role = 'companion',
        ?int $userId = null,
    ): array;

    /**
     * @return list<int>
     */
    public function reservationsFor(int $guestId): array;

    /**
     * Merge a duplicate guest profile into a survivor guest profile.
     */
    public function merge(int $sourceGuestId, int $targetGuestId, ?int $userId = null): GuestMergeDTO;
}
