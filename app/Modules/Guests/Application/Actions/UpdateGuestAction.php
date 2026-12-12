<?php

declare(strict_types=1);

namespace App\Modules\Guests\Application\Actions;

use App\Modules\Guests\Contracts\DTOs\GuestDTO;
use App\Modules\Guests\Contracts\GuestRepository;
use App\Modules\Guests\Domain\Exceptions\GuestNotFoundException;
use App\Modules\Guests\Domain\GuestContactNormalizer;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;

final readonly class UpdateGuestAction
{
    public function __construct(
        private GuestRepository $guests,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $guestId,
        ?string $firstName = null,
        ?string $lastName = null,
        ?string $email = null,
        ?string $phone = null,
        ?string $country = null,
        ?string $language = null,
        ?string $notes = null,
        ?int $actorId = null,
    ): GuestDTO {
        $existing = $this->guests->find($organizationId, $guestId);

        if ($existing === null) {
            throw GuestNotFoundException::forId($guestId);
        }

        $changes = [];

        if ($firstName !== null) {
            $changes['first_name'] = trim($firstName);
        }

        if ($lastName !== null) {
            $changes['last_name'] = trim($lastName);
        }

        if ($email !== null) {
            $trimmed = trim($email);
            $changes['email'] = $trimmed !== '' ? $trimmed : null;
            $changes['email_normalized'] = GuestContactNormalizer::normalizeEmail($trimmed);
        }

        if ($phone !== null) {
            $trimmed = trim($phone);
            $changes['phone'] = $trimmed !== '' ? $trimmed : null;
            $changes['phone_e164'] = GuestContactNormalizer::normalizePhone($trimmed);
        }

        if ($country !== null) {
            $changes['country'] = GuestContactNormalizer::normalizeCountry($country);
        }

        if ($language !== null) {
            $changes['language'] = trim($language);
        }

        if ($notes !== null) {
            $changes['notes'] = $notes;
        }

        if ($changes === []) {
            return $existing;
        }

        $updated = $this->guests->update($organizationId, $guestId, $changes);

        $this->auditor->recordCustom(
            'guest.updated',
            new SubjectChange(
                subjectId: $guestId,
                subjectType: 'Guest',
                oldValues: [
                    'country' => $existing->country,
                    'language' => $existing->language,
                ],
                newValues: [
                    'country' => $updated->country,
                    'language' => $updated->language,
                    'fields_changed' => array_keys($changes),
                ],
                metadata: ['actor_id' => $actorId],
            ),
            new TenantHint(organizationId: $organizationId),
        );

        return $updated;
    }
}
