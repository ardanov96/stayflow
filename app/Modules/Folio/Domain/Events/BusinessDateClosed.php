<?php

declare(strict_types=1);

namespace App\Modules\Folio\Domain\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Dispatched after a property's business date is closed by night audit (task P2-13).
 *
 * Implements {@see ShouldDispatchAfterCommit} so listeners (e.g. Reporting)
 * never observe a closure that rolled back.
 */
final readonly class BusinessDateClosed implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $organizationId,
        public int $propertyId,
        public string $businessDate,
        public string $nextBusinessDate,
        public int $nightAuditRunId,
    ) {}
}
