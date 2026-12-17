<?php

declare(strict_types=1);

namespace App\Modules\Platform\Contracts\DTOs;

/**
 * Returned once when a staff invitation is created; carries the one-time
 * plaintext token (which is never stored in the database) (task P2-15).
 */
final readonly class IssuedInvitationDTO
{
    public function __construct(
        public StaffInvitationDTO $invitation,
        public string $plainToken,
    ) {}
}
