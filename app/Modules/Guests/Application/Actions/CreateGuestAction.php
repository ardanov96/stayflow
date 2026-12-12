<?php

declare(strict_types=1);

namespace App\Modules\Guests\Application\Actions;

use App\Modules\Guests\Contracts\DTOs\GuestDTO;
use App\Modules\Guests\Contracts\GuestRepository;
use App\Modules\Guests\Domain\GuestContactNormalizer;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use InvalidArgumentException;

final readonly class CreateGuestAction
{
    public function __construct(
        private GuestRepository $guests,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        string $firstName,
        string $lastName,
        ?string $email = null,
        ?string $phone = null,
        ?string $country = null,
        string $language = 'en',
        ?string $notes = null,
        ?int $actorId = null,
    ): GuestDTO {
        $first = trim($firstName);
        $last = trim($lastName);

        if ($first === '' || $last === '') {
            throw new InvalidArgumentException('A guest requires both a first name and a last name.');
        }

        $guest = $this->guests->create($organizationId, [
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email !== null && trim($email) !== '' ? trim($email) : null,
            'email_normalized' => GuestContactNormalizer::normalizeEmail($email),
            'phone' => $phone !== null && trim($phone) !== '' ? trim($phone) : null,
            'phone_e164' => GuestContactNormalizer::normalizePhone($phone),
            'country' => GuestContactNormalizer::normalizeCountry($country),
            'language' => trim($language) !== '' ? trim($language) : 'en',
            'notes' => $notes,
        ]);

        $this->auditor->recordCustom(
            'guest.created',
            new SubjectChange(
                subjectId: $guest->id,
                subjectType: 'Guest',
                oldValues: null,
                newValues: [
                    'country' => $guest->country,
                    'language' => $guest->language,
                    'has_notes' => $guest->notes !== null && $guest->notes !== '',
                ],
                metadata: ['actor_id' => $actorId],
            ),
            new TenantHint(organizationId: $organizationId),
        );

        return $guest;
    }
}
