<?php

declare(strict_types=1);

namespace App\Modules\Platform\Domain\Staff;

use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Staff\Exceptions\StaffInvitationException;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Pure domain rules for staff invitation lifetimes, scope, and acceptance (task P2-15).
 */
final class StaffInvitationPolicy
{
    public const DEFAULT_TTL_HOURS = 72;

    public const MIN_TTL_HOURS = 1;

    public const MAX_TTL_HOURS = 168;

    public static function validateTtlHours(int $ttlHours): int
    {
        if ($ttlHours < self::MIN_TTL_HOURS || $ttlHours > self::MAX_TTL_HOURS) {
            throw new InvalidArgumentException(sprintf(
                'Invitation expiry must be between %d and %d hours; got %d.',
                self::MIN_TTL_HOURS,
                self::MAX_TTL_HOURS,
                $ttlHours,
            ));
        }

        return $ttlHours;
    }

    public static function validateRoleScope(Role $role, ?int $propertyId): void
    {
        if ($role->isOrgWide() && $propertyId !== null) {
            throw StaffInvitationException::ownerMustBeOrgWide();
        }
    }

    public static function normalizeEmail(string $email): string
    {
        $normalized = strtolower(trim($email));

        if ($normalized === '' || ! str_contains($normalized, '@')) {
            throw new InvalidArgumentException('Invitation email must be a valid email address.');
        }

        return $normalized;
    }

    public static function status(
        DateTimeImmutable $expiresAt,
        ?DateTimeImmutable $acceptedAt,
        ?DateTimeImmutable $revokedAt,
        DateTimeImmutable $now,
    ): InvitationStatus {
        if ($acceptedAt !== null) {
            return InvitationStatus::Accepted;
        }

        if ($revokedAt !== null) {
            return InvitationStatus::Revoked;
        }

        if ($now >= $expiresAt) {
            return InvitationStatus::Expired;
        }

        return InvitationStatus::Pending;
    }

    public static function assertAcceptable(
        DateTimeImmutable $expiresAt,
        ?DateTimeImmutable $acceptedAt,
        ?DateTimeImmutable $revokedAt,
        DateTimeImmutable $now,
    ): void {
        $status = self::status($expiresAt, $acceptedAt, $revokedAt, $now);

        match ($status) {
            InvitationStatus::Accepted => throw StaffInvitationException::alreadyAccepted(),
            InvitationStatus::Revoked => throw StaffInvitationException::revoked(),
            InvitationStatus::Expired => throw StaffInvitationException::expired(),
            InvitationStatus::Pending => null,
        };
    }
}
