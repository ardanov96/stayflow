<?php

declare(strict_types=1);

namespace App\Modules\Platform\Domain\Staff;

/**
 * Computed lifecycle status of a staff invitation (task P2-15).
 */
enum InvitationStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Revoked = 'revoked';
    case Expired = 'expired';
}
