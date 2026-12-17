<?php

declare(strict_types=1);

use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Staff\Exceptions\StaffInvitationException;
use App\Modules\Platform\Domain\Staff\InvitationStatus;
use App\Modules\Platform\Domain\Staff\StaffInvitationPolicy;

/**
 * Pure domain tests for StaffInvitationPolicy (task P2-15).
 */
it('computes invitation status accurately across pending, expired, accepted, and revoked states', function (): void {
    $utc = new DateTimeZone('UTC');
    $expires = new DateTimeImmutable('2026-11-13 10:00:00', $utc);
    $before = new DateTimeImmutable('2026-11-13 09:59:59', $utc);
    $atExpiry = new DateTimeImmutable('2026-11-13 10:00:00', $utc);
    $accepted = new DateTimeImmutable('2026-11-12 12:00:00', $utc);
    $revoked = new DateTimeImmutable('2026-11-12 13:00:00', $utc);

    expect(StaffInvitationPolicy::status($expires, null, null, $before))->toBe(InvitationStatus::Pending)
        ->and(StaffInvitationPolicy::status($expires, null, null, $atExpiry))->toBe(InvitationStatus::Expired)
        ->and(StaffInvitationPolicy::status($expires, $accepted, null, $atExpiry))->toBe(InvitationStatus::Accepted)
        ->and(StaffInvitationPolicy::status($expires, null, $revoked, $before))->toBe(InvitationStatus::Revoked);

    // Boundary acceptance checks.
    StaffInvitationPolicy::assertAcceptable($expires, null, null, $before);

    expect(fn () => StaffInvitationPolicy::assertAcceptable($expires, null, null, $atExpiry))
        ->toThrow(StaffInvitationException::class)
        ->and(fn () => StaffInvitationPolicy::assertAcceptable($expires, $accepted, null, $before))
        ->toThrow(StaffInvitationException::class)
        ->and(fn () => StaffInvitationPolicy::assertAcceptable($expires, null, $revoked, $before))
        ->toThrow(StaffInvitationException::class);
});

it('validates TTL bounds, email normalization, and owner org-wide role scope', function (): void {
    expect(StaffInvitationPolicy::validateTtlHours(72))->toBe(72)
        ->and(StaffInvitationPolicy::normalizeEmail('  Staff@Hotel.TEST  '))->toBe('staff@hotel.test');

    expect(fn () => StaffInvitationPolicy::validateTtlHours(0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => StaffInvitationPolicy::validateTtlHours(169))->toThrow(InvalidArgumentException::class)
        ->and(fn () => StaffInvitationPolicy::normalizeEmail('not-an-email'))->toThrow(InvalidArgumentException::class);

    StaffInvitationPolicy::validateRoleScope(Role::Owner, null);
    StaffInvitationPolicy::validateRoleScope(Role::FrontDesk, 5);

    expect(fn () => StaffInvitationPolicy::validateRoleScope(Role::Owner, 5))
        ->toThrow(StaffInvitationException::class);
});
