<?php

declare(strict_types=1);

namespace App\Modules\Guests\Domain\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Emitted after a duplicate guest profile has been merged into a survivor profile.
 */
final readonly class GuestMerged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $organizationId,
        public int $sourceGuestId,
        public int $targetGuestId,
        public int $documentsMoved,
        public int $reservationsReassigned,
    ) {}
}
