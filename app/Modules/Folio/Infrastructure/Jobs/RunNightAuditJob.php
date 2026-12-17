<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Jobs;

use App\Modules\Folio\Application\Actions\RunNightAuditAction;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Jobs\Middleware\PropagatesTenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Queued, idempotent night audit execution for one property and business date (task P2-13).
 *
 * Propagates tenant context, retries with backoff, and logs structured alerts on failure
 * (without guest PII) per docs/ENGINEERING_STANDARDS.md §6.
 */
final class RunNightAuditJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300, 900];

    public int $timeout = 180;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $propertyId,
        public readonly string $businessDate,
        public readonly ?int $actorId = null,
    ) {
        $this->onQueue('low');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new PropagatesTenantContext(
                TenantContext::forOrganizationAndProperty($this->organizationId, $this->propertyId)
            ),
        ];
    }

    public function handle(RunNightAuditAction $runNightAudit): void
    {
        $report = $runNightAudit->execute(
            organizationId: $this->organizationId,
            propertyId: $this->propertyId,
            businessDate: $this->businessDate,
            actorId: $this->actorId,
        );

        Log::info('folio.night_audit.job_completed', [
            'organization_id' => $this->organizationId,
            'property_id' => $this->propertyId,
            'business_date' => $this->businessDate,
            'already_closed' => $report->alreadyClosed,
            'room_charges_posted_count' => $report->roomChargesPostedCount,
            'net_folio_movement_minor' => $report->netFolioMovementMinor,
        ]);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('folio.night_audit.job_failed', [
            'organization_id' => $this->organizationId,
            'property_id' => $this->propertyId,
            'business_date' => $this->businessDate,
            'error' => $e?->getMessage(),
        ]);
    }
}
