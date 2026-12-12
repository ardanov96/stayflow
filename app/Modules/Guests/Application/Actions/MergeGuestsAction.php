<?php

declare(strict_types=1);

namespace App\Modules\Guests\Application\Actions;

use App\Modules\Guests\Contracts\DTOs\GuestMergeDTO;
use App\Modules\Guests\Contracts\GuestRepository;
use App\Modules\Guests\Contracts\GuestReservationLink;
use App\Modules\Guests\Domain\Events\GuestMerged;
use App\Modules\Guests\Domain\Exceptions\GuestMergeException;
use App\Modules\Guests\Domain\Exceptions\GuestNotFoundException;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use Illuminate\Support\Facades\DB;

/**
 * Merges a duplicate guest profile (`source`) into a surviving profile (`target`).
 *
 * Inside a single transaction:
 * - fills missing contact/country/notes fields on the survivor from the source,
 * - moves all encrypted identity documents to the survivor,
 * - reassigns all reservation links (primary & companion) to the survivor,
 * - marks the source guest as merged (`merged_into_id = target`),
 * - records an audit entry (`guest.merged`) and dispatches `GuestMerged` after commit.
 */
final readonly class MergeGuestsAction
{
    public function __construct(
        private GuestRepository $guests,
        private GuestReservationLink $reservationLinks,
        private Auditor $auditor,
    ) {}

    public function execute(
        int $organizationId,
        int $sourceGuestId,
        int $targetGuestId,
        ?int $actorId = null,
    ): GuestMergeDTO {
        if ($sourceGuestId === $targetGuestId) {
            throw GuestMergeException::sameGuest($sourceGuestId);
        }

        return DB::transaction(function () use ($organizationId, $sourceGuestId, $targetGuestId, $actorId): GuestMergeDTO {
            $source = $this->guests->find($organizationId, $sourceGuestId);
            if ($source === null) {
                throw GuestNotFoundException::forId($sourceGuestId);
            }

            $target = $this->guests->find($organizationId, $targetGuestId);
            if ($target === null) {
                throw GuestNotFoundException::forId($targetGuestId);
            }

            if ($source->mergedIntoId !== null) {
                throw GuestMergeException::alreadyMerged($source->id, $source->mergedIntoId);
            }

            if ($target->mergedIntoId !== null) {
                throw GuestMergeException::alreadyMerged($target->id, $target->mergedIntoId);
            }

            // Fill missing fields on the survivor from the source guest.
            $backfill = [];

            if ($target->email === null && $source->email !== null) {
                $backfill['email'] = $source->email;
                $backfill['email_normalized'] = $source->emailNormalized;
            }

            if ($target->phone === null && $source->phone !== null) {
                $backfill['phone'] = $source->phone;
                $backfill['phone_e164'] = $source->phoneE164;
            }

            if ($target->country === null && $source->country !== null) {
                $backfill['country'] = $source->country;
            }

            if (($target->notes === null || $target->notes === '') && $source->notes !== null && $source->notes !== '') {
                $backfill['notes'] = $source->notes;
            }

            $survivor = $backfill !== []
                ? $this->guests->update($organizationId, $target->id, $backfill)
                : $target;

            $documentsMoved = $this->guests->reassignIdentityDocuments($organizationId, $source->id, $target->id);
            $reservationsReassigned = $this->reservationLinks->reassignGuest($organizationId, $source->id, $target->id);

            $this->guests->markMerged($organizationId, $source->id, $target->id);

            $this->auditor->recordCustom(
                'guest.merged',
                new SubjectChange(
                    subjectId: $target->id,
                    subjectType: 'Guest',
                    oldValues: ['source_guest_id' => $source->id],
                    newValues: [
                        'target_guest_id' => $target->id,
                        'documents_moved' => $documentsMoved,
                        'reservations_reassigned' => $reservationsReassigned,
                    ],
                    metadata: ['actor_id' => $actorId],
                ),
                new TenantHint(organizationId: $organizationId),
            );

            event(new GuestMerged(
                organizationId: $organizationId,
                sourceGuestId: $source->id,
                targetGuestId: $target->id,
                documentsMoved: $documentsMoved,
                reservationsReassigned: $reservationsReassigned,
            ));

            return new GuestMergeDTO(
                survivor: $survivor,
                mergedGuestId: $source->id,
                documentsMoved: $documentsMoved,
                reservationsReassigned: $reservationsReassigned,
            );
        });
    }
}
