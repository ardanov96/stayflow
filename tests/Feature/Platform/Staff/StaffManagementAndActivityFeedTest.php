<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Contracts\StaffManagementService;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Staff\Exceptions\StaffInvitationException;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Membership;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Platform\Infrastructure\Notifications\StaffInvitationMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Feature tests for staff invitations, per-property role assignment, and audit activity feed (task P2-15).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-10 10:00:00', 'UTC'));

    $this->org = Organization::factory()->create(['name' => 'Villa Nusantara']);
    $this->owner = User::factory()->create(['name' => 'Putu Owner']);
    $this->context = app(OrganizationContext::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create(['organization_id' => $this->org->id]),
    );

    Membership::factory()->create([
        'user_id' => $this->owner->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Owner,
    ]);

    $this->staff = app(StaffManagementService::class);
});

it('hashes invitation tokens at rest, queues localized mail, accepts valid tokens once, and audits role changes in the activity feed', function (): void {
    Mail::fake();

    $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        function (): void {
            $issued = $this->staff->invite(
                actor: $this->owner,
                email: 'made@villanusantara.test',
                role: Role::FrontDesk,
                propertyId: $this->property->id,
                ttlHours: 24,
                locale: 'id',
            );

            // Plaintext token is NEVER stored in the DB or audit logs.
            $rawRow = DB::table('staff_invitations')->where('id', $issued->invitation->id)->first();
            expect($rawRow)->not->toBeNull()
                ->and($rawRow->token_hash)->toBe(hash('sha256', $issued->plainToken))
                ->and($rawRow->token_hash)->not->toBe($issued->plainToken);

            $auditDump = (string) json_encode(DB::table('audit_logs')->get()->all());
            expect($auditDump)->not->toContain($issued->plainToken);

            Mail::assertQueued(StaffInvitationMail::class);

            // Accept invitation -> creates user & grants FrontDesk role on the property.
            $member = $this->staff->acceptInvitation(
                plainToken: $issued->plainToken,
                name: 'Made FrontDesk',
                password: 'StrongPassword123!',
            );

            expect($member->email)->toBe('made@villanusantara.test')
                ->and($member->assignments)->toHaveCount(1)
                ->and($member->assignments[0]['role'])->toBe('front_desk')
                ->and($member->assignments[0]['property_id'])->toBe($this->property->id);

            // Reusing an already-accepted token is refused.
            expect(fn () => $this->staff->acceptInvitation($issued->plainToken))
                ->toThrow(StaffInvitationException::class);

            // Promote user from FrontDesk to Manager on the same property -> audited!
            $promoted = $this->staff->assignRole(
                actor: $this->owner,
                subjectUserId: $member->userId,
                role: Role::Manager,
                propertyId: $this->property->id,
            );

            expect($promoted->assignments[0]['role'])->toBe('manager');

            // Activity feed surfaces invitation + role assignment + role change events.
            $feed = $this->staff->activityFeed(limit: 20);
            $events = array_map(static fn ($entry): string => $entry->event, $feed['data']);

            expect($events)->toContain(
                'staff.invitation.created',
                'staff.invitation.accepted',
                'member.role.assigned',
                'member.role.changed',
            );

            // Filter activity feed by event.
            $roleChanges = $this->staff->activityFeed(event: 'member.role.changed');
            expect($roleChanges['data'])->toHaveCount(1)
                ->and($roleChanges['data'][0]->oldValues)->toBe(['role' => 'front_desk'])
                ->and($roleChanges['data'][0]->newValues)->toBe([
                    'role' => 'manager',
                    'property_id' => $this->property->id,
                ]);
        },
    );
});

it('rejects expired and revoked invitation tokens', function (): void {
    Mail::fake();

    $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        function (): void {
            $expiring = $this->staff->invite(
                actor: $this->owner,
                email: 'late@villanusantara.test',
                role: Role::Housekeeping,
                propertyId: $this->property->id,
                ttlHours: 2,
            );

            $revokable = $this->staff->invite(
                actor: $this->owner,
                email: 'revoked@villanusantara.test',
                role: Role::Housekeeping,
                propertyId: $this->property->id,
                ttlHours: 24,
            );

            $this->staff->revokeInvitation($this->owner, $revokable->invitation->id);

            expect(fn () => $this->staff->acceptInvitation(
                plainToken: $revokable->plainToken,
                name: 'Revoked User',
                password: 'StrongPassword123!',
            ))->toThrow(StaffInvitationException::class);

            // Advance clock past the 2-hour TTL -> invitation expires and acceptance fails.
            Carbon::setTestNow(Carbon::parse('2026-11-10 12:00:01', 'UTC'));

            expect(fn () => $this->staff->acceptInvitation(
                plainToken: $expiring->plainToken,
                name: 'Late User',
                password: 'StrongPassword123!',
            ))->toThrow(StaffInvitationException::class);

            expect(User::query()->where('email', 'late@villanusantara.test')->exists())->toBeFalse()
                ->and($this->staff->listInvitations(status: 'expired'))->toHaveCount(1);
        },
    );
});
