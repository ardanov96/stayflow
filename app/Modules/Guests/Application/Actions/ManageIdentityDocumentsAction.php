<?php

declare(strict_types=1);

namespace App\Modules\Guests\Application\Actions;

use App\Modules\Guests\Contracts\DTOs\IdentityDocumentDTO;
use App\Modules\Guests\Contracts\GuestRepository;
use App\Modules\Guests\Domain\Exceptions\GuestNotFoundException;
use App\Modules\Guests\Domain\GuestContactNormalizer;
use App\Modules\Guests\Domain\IdentityDocumentType;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Support\Date\StayDate;
use InvalidArgumentException;

/**
 * Adds and views encrypted guest identity documents.
 *
 * Every read of identity documents writes an audit entry
 * (`guest.identity_documents.viewed`) without ever logging raw document numbers.
 */
final readonly class ManageIdentityDocumentsAction
{
    public function __construct(
        private GuestRepository $guests,
        private Auditor $auditor,
    ) {}

    public function add(
        int $organizationId,
        int $guestId,
        IdentityDocumentType $type,
        string $number,
        ?string $country = null,
        ?string $expiry = null,
        ?int $actorId = null,
    ): IdentityDocumentDTO {
        $guest = $this->guests->find($organizationId, $guestId);

        if ($guest === null) {
            throw GuestNotFoundException::forId($guestId);
        }

        $cleanNumber = trim($number);
        if ($cleanNumber === '') {
            throw new InvalidArgumentException('An identity document number cannot be empty.');
        }

        $cleanExpiry = null;
        if ($expiry !== null && trim($expiry) !== '') {
            $cleanExpiry = StayDate::fromString(trim($expiry))->toString();
        }

        $document = $this->guests->addIdentityDocument(
            organizationId: $organizationId,
            guestId: $guestId,
            type: $type,
            number: $cleanNumber,
            country: GuestContactNormalizer::normalizeCountry($country),
            expiry: $cleanExpiry,
        );

        $this->auditor->recordCustom(
            'guest.identity_document.added',
            new SubjectChange(
                subjectId: $guestId,
                subjectType: 'Guest',
                oldValues: null,
                newValues: [
                    'document_id' => $document->id,
                    'type' => $document->type,
                    'country' => $document->country,
                    'expiry' => $document->expiry,
                ],
                metadata: ['actor_id' => $actorId],
            ),
            new TenantHint(organizationId: $organizationId),
        );

        return $document;
    }

    /**
     * @return list<IdentityDocumentDTO>
     */
    public function view(
        int $organizationId,
        int $guestId,
        ?int $actorId = null,
    ): array {
        $guest = $this->guests->find($organizationId, $guestId);

        if ($guest === null) {
            throw GuestNotFoundException::forId($guestId);
        }

        $documents = $this->guests->identityDocumentsFor($organizationId, $guestId);

        $this->auditor->recordCustom(
            'guest.identity_documents.viewed',
            new SubjectChange(
                subjectId: $guestId,
                subjectType: 'Guest',
                oldValues: null,
                newValues: [
                    'document_ids' => array_map(
                        static fn (IdentityDocumentDTO $doc): int => $doc->id,
                        $documents,
                    ),
                    'document_count' => count($documents),
                ],
                metadata: ['actor_id' => $actorId],
            ),
            new TenantHint(organizationId: $organizationId),
        );

        return $documents;
    }
}
