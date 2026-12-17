<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Models\User;
use App\Modules\Platform\Contracts\DTOs\ActivityFeedEntryDTO;
use App\Modules\Platform\Contracts\DTOs\StaffInvitationDTO;
use App\Modules\Platform\Contracts\DTOs\StaffMemberDTO;
use App\Modules\Platform\Contracts\StaffManagementService;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Staff\Exceptions\StaffInvitationException;
use App\Modules\Platform\Domain\Staff\Exceptions\StaffInvitationNotFoundException;
use App\Modules\Platform\Domain\Staff\StaffInvitationPolicy;
use App\Modules\Platform\Http\Requests\Staff\AcceptStaffInvitationRequest;
use App\Modules\Platform\Http\Requests\Staff\AssignStaffRoleRequest;
use App\Modules\Platform\Http\Requests\Staff\InviteStaffRequest;
use App\Modules\Platform\Http\Requests\Staff\RevokeStaffRoleRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Staff invitations, per-property role assignment, and audit activity feed endpoints (task P2-15).
 */
final class StaffManagementController
{
    public function __construct(
        private readonly StaffManagementService $staff,
    ) {}

    public function indexStaff(Request $request): JsonResponse
    {
        $propertyId = is_numeric($request->query('property_id')) ? (int) $request->query('property_id') : null;
        $members = $this->staff->listStaff($propertyId);

        return response()->json([
            'data' => array_map(
                static fn (StaffMemberDTO $member): array => $member->toArray(),
                $members,
            ),
        ]);
    }

    public function indexInvitations(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $invitations = $this->staff->listInvitations(is_string($status) ? $status : null);

        return response()->json([
            'data' => array_map(
                static fn (StaffInvitationDTO $inv): array => $inv->toArray(),
                $invitations,
            ),
        ]);
    }

    public function invite(InviteStaffRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();

        try {
            $issued = $this->staff->invite(
                actor: $actor,
                email: (string) $validated['email'],
                role: Role::from((string) $validated['role']),
                propertyId: isset($validated['property_id']) ? (int) $validated['property_id'] : null,
                ttlHours: isset($validated['ttl_hours'])
                    ? (int) $validated['ttl_hours']
                    : StaffInvitationPolicy::DEFAULT_TTL_HOURS,
                locale: isset($validated['locale']) ? (string) $validated['locale'] : 'en',
            );
        } catch (StaffInvitationException|InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($issued->invitation->toArray(), 201);
    }

    public function revokeInvitation(Request $request, int $id): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $revoked = $this->staff->revokeInvitation($actor, $id);
        } catch (StaffInvitationNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (StaffInvitationException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($revoked->toArray());
    }

    public function acceptInvitation(AcceptStaffInvitationRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $member = $this->staff->acceptInvitation(
                plainToken: (string) $validated['token'],
                name: isset($validated['name']) ? (string) $validated['name'] : null,
                password: isset($validated['password']) ? (string) $validated['password'] : null,
            );
        } catch (StaffInvitationException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($member->toArray());
    }

    public function assignRole(AssignStaffRoleRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();

        try {
            $member = $this->staff->assignRole(
                actor: $actor,
                subjectUserId: (int) $validated['user_id'],
                role: Role::from((string) $validated['role']),
                propertyId: isset($validated['property_id']) ? (int) $validated['property_id'] : null,
            );
        } catch (StaffInvitationException|InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($member->toArray());
    }

    public function revokeRole(RevokeStaffRoleRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();

        try {
            $revoked = $this->staff->revokeRole(
                actor: $actor,
                subjectUserId: (int) $validated['user_id'],
                propertyId: isset($validated['property_id']) ? (int) $validated['property_id'] : null,
            );
        } catch (StaffInvitationException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json(['revoked' => $revoked]);
    }

    public function activityFeed(Request $request): JsonResponse
    {
        $propertyId = is_numeric($request->query('property_id')) ? (int) $request->query('property_id') : null;
        $event = $request->query('event');
        $actorId = is_numeric($request->query('actor_id')) ? (int) $request->query('actor_id') : null;
        $subjectType = $request->query('subject_type');
        $limit = is_numeric($request->query('limit')) ? (int) $request->query('limit') : 50;
        $beforeId = is_numeric($request->query('before_id')) ? (int) $request->query('before_id') : null;

        $feed = $this->staff->activityFeed(
            propertyId: $propertyId,
            event: is_string($event) ? $event : null,
            actorId: $actorId,
            subjectType: is_string($subjectType) ? $subjectType : null,
            limit: $limit,
            beforeId: $beforeId,
        );

        return response()->json([
            'data' => array_map(
                static fn (ActivityFeedEntryDTO $entry): array => $entry->toArray(),
                $feed['data'],
            ),
            'next_before_id' => $feed['next_before_id'],
        ]);
    }
}
