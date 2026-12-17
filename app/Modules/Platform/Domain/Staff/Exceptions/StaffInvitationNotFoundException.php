<?php

declare(strict_types=1);

namespace App\Modules\Platform\Domain\Staff\Exceptions;

use RuntimeException;

final class StaffInvitationNotFoundException extends RuntimeException
{
    public static function forId(int $invitationId): self
    {
        return new self("Staff invitation {$invitationId} was not found.");
    }
}
