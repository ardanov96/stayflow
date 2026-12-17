<?php

declare(strict_types=1);

namespace App\Modules\Platform\Contracts;

use App\Models\User;
use App\Modules\Platform\Contracts\DTOs\ActivityFeedEntryDTO;
use App\Modules\Platform\Contracts\DTOs\IssuedInvitationDTO;
use App\Modules\Platform\Contracts\DTOs\StaffInvitationDTO;
use App\Modules\Platform\Contracts\DTOs\StaffMemberDTO;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Staff\StaffInvitationPolicy;

/**
 * Staff invitations, per-property role assignment, and audit activity feed (task P2-15).
 */
interface StaffManagementService
{
    /**
     * @return list<StaffMemberDTO>
     */
    public function listStaff(?int $propertyId = null): array;

    /**
     * @return list<StaffInvitationDTO>
     */
    public function listInvitations(?string $status = null): array;

    public function invite(
        User $actor,
        string $email,
        Role $role,
        ?int $propertyId = null,
        int $ttlHours = StaffInvitationPolicy::DEFAULT_TTL_HOURS,
        string $locale = 'en',
    ): IssuedInvitationDTO;

    public function revokeInvitation(User $actor, int $invitationId): StaffInvitationDTO;

    public function acceptInvitation(
        string $plainToken,
        ?string $name = null,
        ?string $password = null,
    ): StaffMemberDTO;

    public function assignRole(
        User $actor,
        int $subjectUserId,
        Role $role,
        ?int $propertyId = null,
    ): StaffMemberDTO;

    public function revokeRole(
        User $actor,
        int $subjectUserId,
        ?int $propertyId = null,
    ): bool;

    /**
     * @return array{data: list<ActivityFeedEntryDTO>, next_before_id: int|null}
     */
    public function activityFeed(
        ?int $propertyId = null,
        ?string $event = null,
        ?int $actorId = null,
        ?string $subjectType = null,
        int $limit = 50,
        ?int $beforeId = null,
    ): array;
}
