<?php

declare(strict_types=1);

namespace App\Modules\Guests\Infrastructure\Services;

use App\Modules\Guests\Application\Actions\CreateGuestAction;
use App\Modules\Guests\Application\Actions\LinkGuestToReservationAction;
use App\Modules\Guests\Application\Actions\ManageIdentityDocumentsAction;
use App\Modules\Guests\Application\Actions\MergeGuestsAction;
use App\Modules\Guests\Application\Actions\UpdateGuestAction;
use App\Modules\Guests\Contracts\DTOs\GuestDTO;
use App\Modules\Guests\Contracts\DTOs\GuestMergeDTO;
use App\Modules\Guests\Contracts\DTOs\IdentityDocumentDTO;
use App\Modules\Guests\Contracts\GuestRepository;
use App\Modules\Guests\Contracts\GuestReservationLink;
use App\Modules\Guests\Contracts\GuestService;
use App\Modules\Guests\Domain\IdentityDocumentType;
use App\Modules\Platform\Contracts\OrganizationContext;
use InvalidArgumentException;

final readonly class EloquentGuestService implements GuestService
{
    public function __construct(
        private CreateGuestAction $createAction,
        private UpdateGuestAction $updateAction,
        private ManageIdentityDocumentsAction $documentsAction,
        private LinkGuestToReservationAction $linkAction,
        private MergeGuestsAction $mergeAction,
        private GuestRepository $repository,
        private GuestReservationLink $reservationLinks,
        private OrganizationContext $organizationContext,
    ) {}

    public function create(
        string $firstName,
        string $lastName,
        ?string $email = null,
        ?string $phone = null,
        ?string $country = null,
        string $language = 'en',
        ?string $notes = null,
        ?int $userId = null,
    ): GuestDTO {
        return $this->withOrganization(
            fn (int $organizationId): GuestDTO => $this->createAction->execute(
                organizationId: $organizationId,
                firstName: $firstName,
                lastName: $lastName,
                email: $email,
                phone: $phone,
                country: $country,
                language: $language,
                notes: $notes,
                actorId: $userId,
            ),
        );
    }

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
    ): GuestDTO {
        return $this->withOrganization(
            fn (int $organizationId): GuestDTO => $this->updateAction->execute(
                organizationId: $organizationId,
                guestId: $guestId,
                firstName: $firstName,
                lastName: $lastName,
                email: $email,
                phone: $phone,
                country: $country,
                language: $language,
                notes: $notes,
                actorId: $userId,
            ),
        );
    }

    public function find(int $guestId): ?GuestDTO
    {
        return $this->withOrganization(
            fn (int $organizationId): ?GuestDTO => $this->repository->find($organizationId, $guestId),
        );
    }

    public function search(string $query, int $limit = 25): array
    {
        return $this->withOrganization(
            fn (int $organizationId): array => $this->repository->search($organizationId, $query, $limit),
        );
    }

    public function addIdentityDocument(
        int $guestId,
        IdentityDocumentType $type,
        string $number,
        ?string $country = null,
        ?string $expiry = null,
        ?int $userId = null,
    ): IdentityDocumentDTO {
        return $this->withOrganization(
            fn (int $organizationId): IdentityDocumentDTO => $this->documentsAction->add(
                organizationId: $organizationId,
                guestId: $guestId,
                type: $type,
                number: $number,
                country: $country,
                expiry: $expiry,
                actorId: $userId,
            ),
        );
    }

    public function viewIdentityDocuments(int $guestId, ?int $userId = null): array
    {
        return $this->withOrganization(
            fn (int $organizationId): array => $this->documentsAction->view(
                organizationId: $organizationId,
                guestId: $guestId,
                actorId: $userId,
            ),
        );
    }

    public function linkToReservation(
        int $guestId,
        int $reservationId,
        string $role = 'companion',
        ?int $userId = null,
    ): array {
        return $this->withOrganization(
            fn (int $organizationId): array => $this->linkAction->execute(
                organizationId: $organizationId,
                guestId: $guestId,
                reservationId: $reservationId,
                role: $role,
                actorId: $userId,
            ),
        );
    }

    public function reservationsFor(int $guestId): array
    {
        return $this->withOrganization(
            fn (int $organizationId): array => $this->reservationLinks->reservationIdsForGuest($organizationId, $guestId),
        );
    }

    public function merge(int $sourceGuestId, int $targetGuestId, ?int $userId = null): GuestMergeDTO
    {
        return $this->withOrganization(
            fn (int $organizationId): GuestMergeDTO => $this->mergeAction->execute(
                organizationId: $organizationId,
                sourceGuestId: $sourceGuestId,
                targetGuestId: $targetGuestId,
                actorId: $userId,
            ),
        );
    }

    /**
     * @template T
     *
     * @param  callable(int): T  $callback
     * @return T
     */
    private function withOrganization(callable $callback): mixed
    {
        $organizationId = $this->organizationContext->current()?->organizationId;

        if ($organizationId === null) {
            throw new InvalidArgumentException(
                'A tenant context is required to work with guests of the organization.'
            );
        }

        return $callback($organizationId);
    }
}
