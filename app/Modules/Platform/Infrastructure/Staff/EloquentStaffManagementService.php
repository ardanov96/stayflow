<?php

declare(strict_types=1);

namespace App\Modules\Platform\Infrastructure\Staff;

use App\Models\User;
use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Modules\Platform\Application\Identity\AssignRole;
use App\Modules\Platform\Application\Identity\RevokeRole;
use App\Modules\Platform\Application\Notifications\Notification;
use App\Modules\Platform\Application\Notifications\NotificationDispatcher;
use App\Modules\Platform\Contracts\DTOs\ActivityFeedEntryDTO;
use App\Modules\Platform\Contracts\DTOs\IssuedInvitationDTO;
use App\Modules\Platform\Contracts\DTOs\StaffInvitationDTO;
use App\Modules\Platform\Contracts\DTOs\StaffMemberDTO;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Contracts\StaffManagementService;
use App\Modules\Platform\Contracts\StaffRepository;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Staff\Exceptions\StaffInvitationException;
use App\Modules\Platform\Domain\Staff\Exceptions\StaffInvitationNotFoundException;
use App\Modules\Platform\Domain\Staff\InvitationStatus;
use App\Modules\Platform\Domain\Staff\StaffInvitationPolicy;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Platform\Infrastructure\Notifications\StaffInvitationMail;
use App\Support\Date\UtcTimestamp;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use RuntimeException;

/**
 * Staff invitations, per-property role assignment, and audit activity feed service (task P2-15).
 */
final readonly class EloquentStaffManagementService implements StaffManagementService
{
    public function __construct(
        private StaffRepository $staff,
        private AssignRole $assignRoleAction,
        private RevokeRole $revokeRoleAction,
        private NotificationDispatcher $notifications,
        private Auditor $auditor,
        private OrganizationContext $organizationContext,
    ) {}

    /**
     * @return list<StaffMemberDTO>
     */
    public function listStaff(?int $propertyId = null): array
    {
        return $this->staff->listStaff($this->organizationId(), $propertyId);
    }

    /**
     * @return list<StaffInvitationDTO>
     */
    public function listInvitations(?string $status = null): array
    {
        return $this->staff->listInvitations($this->organizationId(), $status);
    }

    public function invite(
        User $actor,
        string $email,
        Role $role,
        ?int $propertyId = null,
        int $ttlHours = StaffInvitationPolicy::DEFAULT_TTL_HOURS,
        string $locale = 'en',
    ): IssuedInvitationDTO {
        $organizationId = $this->organizationId();
        $organization = Organization::query()->find($organizationId)
            ?? throw new RuntimeException("Organization {$organizationId} not found.");

        $normalizedEmail = StaffInvitationPolicy::normalizeEmail($email);
        $validTtl = StaffInvitationPolicy::validateTtlHours($ttlHours);
        StaffInvitationPolicy::validateRoleScope($role, $propertyId);

        if ($propertyId !== null && ! $this->staff->propertyBelongsToOrganization($organizationId, $propertyId)) {
            throw new InvalidArgumentException("Property {$propertyId} does not belong to this organization.");
        }

        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $expiresAt = Date::now('UTC')->toImmutable()->modify("+{$validTtl} hours");

        $invitation = DB::transaction(function () use (
            $organizationId,
            $propertyId,
            $normalizedEmail,
            $role,
            $tokenHash,
            $actor,
            $expiresAt,
        ): StaffInvitationDTO {
            $created = $this->staff->createInvitation(
                organizationId: $organizationId,
                propertyId: $propertyId,
                email: $normalizedEmail,
                role: $role,
                tokenHash: $tokenHash,
                invitedBy: (int) $actor->getAuthIdentifier(),
                expiresAt: $expiresAt,
            );

            // Never record the plaintext token or token hash in the audit log.
            $this->auditor->recordCustom(
                event: 'staff.invitation.created',
                change: SubjectChange::custom(
                    subjectId: $created->id,
                    subjectType: 'staff_invitation',
                    metadata: [
                        'property_id' => $propertyId,
                        'role' => $role->value,
                        'expires_at' => $created->expiresAt,
                        'invited_by' => (int) $actor->getAuthIdentifier(),
                    ],
                ),
                tenant: new TenantHint($organizationId, $propertyId),
            );

            return $created;
        });

        $acceptUrl = rtrim((string) config('app.url'), '/').'/invitations/accept?token='.$plainToken;

        $this->notifications->dispatch(new Notification(
            organizationId: $organizationId,
            propertyId: $propertyId,
            channel: 'mail',
            mailable: StaffInvitationMail::class,
            locale: $locale,
            arguments: [
                'organizationName' => (string) $organization->name,
                'roleLabel' => $role->label(),
                'acceptUrl' => $acceptUrl,
                'expiresAtDisplay' => UtcTimestamp::of($expiresAt).' UTC',
            ],
            recipients: [$normalizedEmail],
        ));

        return new IssuedInvitationDTO($invitation, $plainToken);
    }

    public function revokeInvitation(User $actor, int $invitationId): StaffInvitationDTO
    {
        $organizationId = $this->organizationId();
        $existing = $this->staff->findInvitation($organizationId, $invitationId);

        if ($existing === null) {
            throw StaffInvitationNotFoundException::forId($invitationId);
        }

        if ($existing->status === InvitationStatus::Accepted->value) {
            throw StaffInvitationException::alreadyAccepted();
        }

        if ($existing->status === InvitationStatus::Revoked->value) {
            throw StaffInvitationException::revoked();
        }

        return DB::transaction(function () use ($organizationId, $existing, $actor): StaffInvitationDTO {
            $revoked = $this->staff->markInvitationRevoked(
                organizationId: $organizationId,
                invitationId: $existing->id,
                revokedAt: Date::now('UTC')->toImmutable(),
            );

            $this->auditor->recordCustom(
                event: 'staff.invitation.revoked',
                change: SubjectChange::custom(
                    subjectId: $revoked->id,
                    subjectType: 'staff_invitation',
                    metadata: [
                        'property_id' => $revoked->propertyId,
                        'role' => $revoked->role,
                        'revoked_by' => (int) $actor->getAuthIdentifier(),
                    ],
                ),
                tenant: new TenantHint($organizationId, $revoked->propertyId),
            );

            return $revoked;
        });
    }

    public function acceptInvitation(
        string $plainToken,
        ?string $name = null,
        ?string $password = null,
    ): StaffMemberDTO {
        $trimmed = trim($plainToken);

        if ($trimmed === '') {
            throw StaffInvitationException::invalidToken();
        }

        $tokenHash = hash('sha256', $trimmed);
        $invitation = $this->staff->findInvitationByTokenHash($tokenHash);

        if ($invitation === null) {
            throw StaffInvitationException::invalidToken();
        }

        $utc = new DateTimeZone('UTC');
        $now = Date::now('UTC')->toImmutable();

        StaffInvitationPolicy::assertAcceptable(
            expiresAt: new DateTimeImmutable($invitation->expiresAt, $utc),
            acceptedAt: $invitation->acceptedAt !== null ? new DateTimeImmutable($invitation->acceptedAt, $utc) : null,
            revokedAt: $invitation->revokedAt !== null ? new DateTimeImmutable($invitation->revokedAt, $utc) : null,
            now: $now,
        );

        $organization = Organization::query()->find($invitation->organizationId)
            ?? throw new RuntimeException("Organization {$invitation->organizationId} not found.");

        return DB::transaction(function () use ($invitation, $organization, $name, $password, $now): StaffMemberDTO {
            $user = User::query()->where('email', $invitation->email)->first();

            if ($user === null) {
                $cleanName = trim((string) $name);
                if ($cleanName === '' || $password === null || strlen($password) < 8) {
                    throw StaffInvitationException::passwordRequiredForNewAccount();
                }

                $user = User::query()->create([
                    'name' => $cleanName,
                    'email' => $invitation->email,
                    'password' => Hash::make($password),
                    'email_verified_at' => $now,
                ]);
            }

            $actor = $invitation->invitedBy !== null
                ? (User::query()->find($invitation->invitedBy) ?? $user)
                : $user;

            $this->assignRoleAction->execute(
                actor: $actor,
                subject: $user,
                organization: $organization,
                propertyId: $invitation->propertyId,
                role: Role::from($invitation->role),
            );

            $this->staff->markInvitationAccepted($invitation->id, $now);

            $this->auditor->recordCustom(
                event: 'staff.invitation.accepted',
                change: SubjectChange::custom(
                    subjectId: $invitation->id,
                    subjectType: 'staff_invitation',
                    metadata: [
                        'user_id' => $user->id,
                        'property_id' => $invitation->propertyId,
                        'role' => $invitation->role,
                    ],
                ),
                tenant: new TenantHint($invitation->organizationId, $invitation->propertyId),
            );

            return $this->staff->findStaffMember($invitation->organizationId, (int) $user->id)
                ?? throw new RuntimeException('Accepted staff member could not be loaded.');
        });
    }

    public function assignRole(
        User $actor,
        int $subjectUserId,
        Role $role,
        ?int $propertyId = null,
    ): StaffMemberDTO {
        $organizationId = $this->organizationId();
        StaffInvitationPolicy::validateRoleScope($role, $propertyId);

        if ($propertyId !== null && ! $this->staff->propertyBelongsToOrganization($organizationId, $propertyId)) {
            throw new InvalidArgumentException("Property {$propertyId} does not belong to this organization.");
        }

        // Only existing members of this organization can have roles assigned/changed directly
        // via this endpoint; new staff onboard through invitations.
        if ($this->staff->findStaffMember($organizationId, $subjectUserId) === null) {
            throw StaffInvitationException::userNotInOrganization($subjectUserId);
        }

        $organization = Organization::query()->find($organizationId)
            ?? throw new RuntimeException("Organization {$organizationId} not found.");
        $subject = User::query()->find($subjectUserId)
            ?? throw StaffInvitationException::userNotInOrganization($subjectUserId);

        return DB::transaction(function () use ($actor, $subject, $organization, $propertyId, $role, $organizationId, $subjectUserId): StaffMemberDTO {
            $this->assignRoleAction->execute(
                actor: $actor,
                subject: $subject,
                organization: $organization,
                propertyId: $propertyId,
                role: $role,
            );

            return $this->staff->findStaffMember($organizationId, $subjectUserId)
                ?? throw new RuntimeException('Updated staff member could not be loaded.');
        });
    }

    public function revokeRole(
        User $actor,
        int $subjectUserId,
        ?int $propertyId = null,
    ): bool {
        $organizationId = $this->organizationId();

        if ($this->staff->findStaffMember($organizationId, $subjectUserId) === null) {
            throw StaffInvitationException::userNotInOrganization($subjectUserId);
        }

        $organization = Organization::query()->find($organizationId)
            ?? throw new RuntimeException("Organization {$organizationId} not found.");
        $subject = User::query()->find($subjectUserId)
            ?? throw StaffInvitationException::userNotInOrganization($subjectUserId);

        return DB::transaction(fn (): bool => $this->revokeRoleAction->execute(
            actor: $actor,
            subject: $subject,
            organization: $organization,
            propertyId: $propertyId,
        ));
    }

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
    ): array {
        return $this->staff->queryActivityFeed(
            organizationId: $this->organizationId(),
            propertyId: $propertyId,
            event: $event,
            actorId: $actorId,
            subjectType: $subjectType,
            limit: $limit,
            beforeId: $beforeId,
        );
    }

    private function organizationId(): int
    {
        $organizationId = $this->organizationContext->current()?->organizationId;

        if ($organizationId === null) {
            throw new InvalidArgumentException(
                'A tenant context is required for staff management.'
            );
        }

        return $organizationId;
    }
}
