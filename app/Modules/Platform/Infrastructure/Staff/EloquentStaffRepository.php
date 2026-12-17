<?php

declare(strict_types=1);

namespace App\Modules\Platform\Infrastructure\Staff;

use App\Modules\Platform\Contracts\DTOs\ActivityFeedEntryDTO;
use App\Modules\Platform\Contracts\DTOs\StaffInvitationDTO;
use App\Modules\Platform\Contracts\DTOs\StaffMemberDTO;
use App\Modules\Platform\Contracts\StaffRepository;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Staff\Exceptions\StaffInvitationNotFoundException;
use App\Modules\Platform\Domain\Staff\StaffInvitationPolicy;
use App\Support\Date\UtcTimestamp;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Database repository for staff members, invitations, and audit activity feed (task P2-15).
 */
final class EloquentStaffRepository implements StaffRepository
{
    /**
     * @return list<StaffMemberDTO>
     */
    public function listStaff(int $organizationId, ?int $propertyId = null): array
    {
        $query = DB::table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.organization_id', $organizationId)
            ->whereNull('memberships.deleted_at');

        if ($propertyId !== null) {
            $query->where(function ($q) use ($propertyId): void {
                $q->whereNull('memberships.property_id')
                    ->orWhere('memberships.property_id', $propertyId);
            });
        }

        $rows = $query
            ->orderBy('users.name')
            ->orderBy('memberships.id')
            ->select([
                'memberships.id as membership_id',
                'memberships.property_id',
                'memberships.role',
                'users.id as user_id',
                'users.name',
                'users.email',
            ])
            ->get();

        /** @var array<int, array{user_id: int, name: string, email: string, assignments: list<array{membership_id: int, property_id: int|null, role: string}>}> $grouped */
        $grouped = [];

        foreach ($rows as $row) {
            $userId = (int) $row->user_id;

            if (! isset($grouped[$userId])) {
                $grouped[$userId] = [
                    'user_id' => $userId,
                    'name' => (string) $row->name,
                    'email' => (string) $row->email,
                    'assignments' => [],
                ];
            }

            $grouped[$userId]['assignments'][] = [
                'membership_id' => (int) $row->membership_id,
                'property_id' => $row->property_id !== null ? (int) $row->property_id : null,
                'role' => (string) $row->role,
            ];
        }

        return array_values(array_map(
            static fn (array $item): StaffMemberDTO => new StaffMemberDTO(
                userId: $item['user_id'],
                name: $item['name'],
                email: $item['email'],
                assignments: $item['assignments'],
            ),
            $grouped,
        ));
    }

    public function findStaffMember(int $organizationId, int $userId): ?StaffMemberDTO
    {
        $rows = DB::table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.organization_id', $organizationId)
            ->where('memberships.user_id', $userId)
            ->whereNull('memberships.deleted_at')
            ->orderBy('memberships.id')
            ->select([
                'memberships.id as membership_id',
                'memberships.property_id',
                'memberships.role',
                'users.id as user_id',
                'users.name',
                'users.email',
            ])
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $first = $rows->first();
        $assignments = [];

        foreach ($rows as $row) {
            $assignments[] = [
                'membership_id' => (int) $row->membership_id,
                'property_id' => $row->property_id !== null ? (int) $row->property_id : null,
                'role' => (string) $row->role,
            ];
        }

        return new StaffMemberDTO(
            userId: (int) $first->user_id,
            name: (string) $first->name,
            email: (string) $first->email,
            assignments: $assignments,
        );
    }

    public function propertyBelongsToOrganization(int $organizationId, int $propertyId): bool
    {
        // Platform does not import Catalog's Property Eloquent model per ModuleBoundariesTest;
        // membership/invitation FK points directly at `properties` with tenant scope check.
        return DB::table('properties')
            ->where('organization_id', $organizationId)
            ->where('id', $propertyId)
            ->exists();
    }

    public function createInvitation(
        int $organizationId,
        ?int $propertyId,
        string $email,
        Role $role,
        string $tokenHash,
        int $invitedBy,
        DateTimeImmutable $expiresAt,
    ): StaffInvitationDTO {
        $now = UtcTimestamp::now();

        $id = DB::table('staff_invitations')->insertGetId([
            'organization_id' => $organizationId,
            'property_id' => $propertyId,
            'email' => $email,
            'role' => $role->value,
            'token_hash' => $tokenHash,
            'invited_by' => $invitedBy,
            'expires_at' => UtcTimestamp::of($expiresAt),
            'accepted_at' => null,
            'revoked_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->findInvitation($organizationId, (int) $id)
            ?? throw new RuntimeException('The staff invitation could not be read back.');
    }

    public function findInvitation(int $organizationId, int $invitationId): ?StaffInvitationDTO
    {
        $row = DB::table('staff_invitations')
            ->where('organization_id', $organizationId)
            ->where('id', $invitationId)
            ->first();

        return $row === null ? null : $this->toInvitationDto($row);
    }

    public function findInvitationByTokenHash(string $tokenHash): ?StaffInvitationDTO
    {
        $row = DB::table('staff_invitations')
            ->where('token_hash', $tokenHash)
            ->first();

        return $row === null ? null : $this->toInvitationDto($row);
    }

    /**
     * @return list<StaffInvitationDTO>
     */
    public function listInvitations(int $organizationId, ?string $status = null): array
    {
        $items = DB::table('staff_invitations')
            ->where('organization_id', $organizationId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (object $row): StaffInvitationDTO => $this->toInvitationDto($row))
            ->values()
            ->all();

        if ($status === null || $status === '') {
            return $items;
        }

        return array_values(array_filter(
            $items,
            static fn (StaffInvitationDTO $dto): bool => $dto->status === $status,
        ));
    }

    public function markInvitationAccepted(int $invitationId, DateTimeImmutable $acceptedAt): StaffInvitationDTO
    {
        $now = UtcTimestamp::of($acceptedAt);

        $updated = DB::table('staff_invitations')
            ->where('id', $invitationId)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->update([
                'accepted_at' => $now,
                'updated_at' => $now,
            ]);

        if ($updated === 0) {
            throw StaffInvitationNotFoundException::forId($invitationId);
        }

        $row = DB::table('staff_invitations')->where('id', $invitationId)->first();

        return $row !== null
            ? $this->toInvitationDto($row)
            : throw StaffInvitationNotFoundException::forId($invitationId);
    }

    public function markInvitationRevoked(int $organizationId, int $invitationId, DateTimeImmutable $revokedAt): StaffInvitationDTO
    {
        $now = UtcTimestamp::of($revokedAt);

        $updated = DB::table('staff_invitations')
            ->where('organization_id', $organizationId)
            ->where('id', $invitationId)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => $now,
                'updated_at' => $now,
            ]);

        if ($updated === 0) {
            throw StaffInvitationNotFoundException::forId($invitationId);
        }

        return $this->findInvitation($organizationId, $invitationId)
            ?? throw StaffInvitationNotFoundException::forId($invitationId);
    }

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
    ): array {
        $boundedLimit = max(1, min(100, $limit));

        $query = DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')
            ->where('audit_logs.organization_id', $organizationId);

        if ($propertyId !== null) {
            $query->where('audit_logs.property_id', $propertyId);
        }

        if ($event !== null && $event !== '') {
            $query->where('audit_logs.event', $event);
        }

        if ($actorId !== null) {
            $query->where('audit_logs.actor_id', $actorId);
        }

        if ($subjectType !== null && $subjectType !== '') {
            $query->where('audit_logs.subject_type', $subjectType);
        }

        if ($beforeId !== null) {
            $query->where('audit_logs.id', '<', $beforeId);
        }

        $rows = $query
            ->orderByDesc('audit_logs.id')
            ->limit($boundedLimit + 1)
            ->select([
                'audit_logs.id',
                'audit_logs.organization_id',
                'audit_logs.property_id',
                'audit_logs.actor_id',
                'users.name as actor_name',
                'audit_logs.event',
                'audit_logs.subject_type',
                'audit_logs.subject_id',
                'audit_logs.old_values',
                'audit_logs.new_values',
                'audit_logs.metadata',
                'audit_logs.created_at',
            ])
            ->get();

        $hasMore = $rows->count() > $boundedLimit;
        $sliced = $hasMore ? $rows->slice(0, $boundedLimit) : $rows;

        $entries = $sliced->map(static function (object $row): ActivityFeedEntryDTO {
            $old = is_string($row->old_values) ? json_decode($row->old_values, true) : $row->old_values;
            $new = is_string($row->new_values) ? json_decode($row->new_values, true) : $row->new_values;
            $meta = is_string($row->metadata) ? json_decode($row->metadata, true) : $row->metadata;

            return new ActivityFeedEntryDTO(
                id: (int) $row->id,
                organizationId: (int) $row->organization_id,
                propertyId: $row->property_id !== null ? (int) $row->property_id : null,
                actorId: $row->actor_id !== null ? (int) $row->actor_id : null,
                actorName: $row->actor_name !== null ? (string) $row->actor_name : null,
                event: (string) $row->event,
                subjectType: (string) $row->subject_type,
                subjectId: (int) $row->subject_id,
                oldValues: is_array($old) ? $old : null,
                newValues: is_array($new) ? $new : null,
                metadata: is_array($meta) ? $meta : null,
                createdAt: (string) $row->created_at,
            );
        })->values()->all();

        $last = $entries !== [] ? $entries[count($entries) - 1] : null;

        return [
            'data' => $entries,
            'next_before_id' => $hasMore && $last !== null ? $last->id : null,
        ];
    }

    private function toInvitationDto(object $row): StaffInvitationDTO
    {
        $utc = new DateTimeZone('UTC');
        $now = Date::now('UTC')->toImmutable();
        $expiresAt = new DateTimeImmutable((string) $row->expires_at, $utc);
        $acceptedAt = $row->accepted_at !== null ? new DateTimeImmutable((string) $row->accepted_at, $utc) : null;
        $revokedAt = $row->revoked_at !== null ? new DateTimeImmutable((string) $row->revoked_at, $utc) : null;

        $status = StaffInvitationPolicy::status($expiresAt, $acceptedAt, $revokedAt, $now);

        return new StaffInvitationDTO(
            id: (int) $row->id,
            organizationId: (int) $row->organization_id,
            propertyId: $row->property_id !== null ? (int) $row->property_id : null,
            email: (string) $row->email,
            role: (string) $row->role,
            status: $status->value,
            invitedBy: $row->invited_by !== null ? (int) $row->invited_by : null,
            expiresAt: UtcTimestamp::of($expiresAt),
            acceptedAt: $acceptedAt !== null ? UtcTimestamp::of($acceptedAt) : null,
            revokedAt: $revokedAt !== null ? UtcTimestamp::of($revokedAt) : null,
            createdAt: (string) $row->created_at,
        );
    }
}
