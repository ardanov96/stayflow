<?php

declare(strict_types=1);

namespace App\Modules\Platform\Domain\Staff\Exceptions;

use DomainException;

final class StaffInvitationException extends DomainException
{
    public static function invalidToken(): self
    {
        return new self('The staff invitation token is invalid.');
    }

    public static function expired(): self
    {
        return new self('This staff invitation has expired.');
    }

    public static function alreadyAccepted(): self
    {
        return new self('This staff invitation has already been accepted.');
    }

    public static function revoked(): self
    {
        return new self('This staff invitation has been revoked.');
    }

    public static function ownerMustBeOrgWide(): self
    {
        return new self('The owner role is organization-wide and cannot be scoped to a single property.');
    }

    public static function userNotInOrganization(int $userId): self
    {
        return new self("User {$userId} is not a member of this organization.");
    }

    public static function passwordRequiredForNewAccount(): self
    {
        return new self('A password and display name are required to activate a new staff account.');
    }
}
