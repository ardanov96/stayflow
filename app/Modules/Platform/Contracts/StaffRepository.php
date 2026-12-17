<?php

declare(strict_types=1);

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Contracts\DTOs\ActivityFeedEntryDTO;
use App\Modules\Platform\Contracts\DTOs\StaffInvitationDTO;
use App\Modules\Platform\Contracts\DTOs\StaffMemberDTO;
use App\Modules\Platform\Domain\Identity\Role;
use DateTimeImmutable;

/**
 * Persistence contract for staff members, invitations, and audit activity feed (task P2-15).
 */
interface StaffRepository
{
    /**
     * @return list<StaffMemberDTO>
     */
    public function listStaff(int $organizationId, ?int $propertyId = null): array;

    public function findStaffMember(int $organizationId, int $userId): ?StaffMemberDTO;

    public function propertyBelongsToOrganization(int $organizationId, int $propertyId): bool;

    public function createInvitation(
        int $organizationId,
        ?int $propertyId,
        string $email,
        Role $role,
        string $tokenHash,
        int $invitedBy,
        DateTimeImmutable $expiresAt,
    ): StaffInvitationDTO;

    public function findInvitation(int $organizationId, int $invitationId): ?StaffInvitationDTO;

    public function findInvitationByTokenHash(string $tokenHash): ?StaffInvitationDTO;

    /**
     * @return list<StaffInvitationDTO>
     */
    public function listInvitations(int $organizationId, ?string $status = null): array;

    public function markInvitationAccepted(int $invitationId, DateTimeImmutable $acceptedAt): StaffInvitationDTO;

    public function markInvitationRevoked(int $organizationId, int $invitationId, DateTimeImmutable $revokedAt): StaffInvitationDTO;

    /**
     * @return array{data: list<ActivityFeedEntryDTO>, next_before_id: int|null}
     */
    public function queryActivityFeed(
        int $organizationId,
        ?int $propertyId = null,
        ?string $event = null,
        ?int $actorId = null,
        ?string $subjectType = null,
        int $limit = 50,
        ?int $beforeId = null,
    ): array;
}
