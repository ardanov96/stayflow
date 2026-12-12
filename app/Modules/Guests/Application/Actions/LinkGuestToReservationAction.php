<?php

declare(strict_types=1);

namespace App\Modules\Guests\Application\Actions;

use App\Modules\Guests\Contracts\GuestRepository;
use App\Modules\Guests\Contracts\GuestReservationLink;
use App\Modules\Guests\Domain\Exceptions\GuestNotFoundException;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;

final readonly class LinkGuestToReservationAction
{
    public function __construct(
        private GuestRepository $guests,
        private GuestReservationLink $reservationLinks,
        private Auditor $auditor,
    ) {}

    /**
     * @param  'primary'|'companion'  $role
     * @return list<int>
     */
    public function execute(
        int $organizationId,
        int $guestId,
        int $reservationId,
        string $role = 'companion',
        ?int $actorId = null,
    ): array {
        $guest = $this->guests->find($organizationId, $guestId);

        if ($guest === null) {
            throw GuestNotFoundException::forId($guestId);
        }

        $this->reservationLinks->linkGuestToReservation(
            organizationId: $organizationId,
            reservationId: $reservationId,
            guestId: $guestId,
            role: $role,
        );

        $this->auditor->recordCustom(
            'guest.reservation.linked',
            new SubjectChange(
                subjectId: $guestId,
                subjectType: 'Guest',
                oldValues: null,
                newValues: [
                    'reservation_id' => $reservationId,
                    'role' => $role,
                ],
                metadata: ['actor_id' => $actorId],
            ),
            new TenantHint(organizationId: $organizationId),
        );

        return $this->reservationLinks->reservationIdsForGuest($organizationId, $guestId);
    }
}
