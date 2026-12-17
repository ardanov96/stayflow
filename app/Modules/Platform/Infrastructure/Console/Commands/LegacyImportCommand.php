<?php

declare(strict_types=1);

namespace App\Modules\Platform\Infrastructure\Console\Commands;

use App\Modules\Platform\Contracts\LegacyImportService;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * CLI runner for bulk legacy CSV imports on staging/production (task P2-16).
 */
final class LegacyImportCommand extends Command
{
    protected $signature = 'stayflow:import
        {entity : room_types|rate_plans|guests|reservations}
        {property_id : Target property ID}
        {file : Path to the CSV file}
        {--org= : Organization ID for tenant scoping}
        {--dry-run : Validate without writing any rows}';

    protected $description = 'Import legacy CSV data (room types, rate plans, guests, or future reservations).';

    public function handle(
        LegacyImportService $imports,
        OrganizationContext $organizationContext,
    ): int {
        $orgId = (int) $this->option('org');
        $propertyId = (int) $this->argument('property_id');
        $entity = (string) $this->argument('entity');
        $filePath = (string) $this->argument('file');
        $dryRun = (bool) $this->option('dry-run');

        if ($orgId < 1) {
            $this->error('The --org option must be a positive organization ID.');

            return self::FAILURE;
        }

        $report = $organizationContext->swap(
            TenantContext::forOrganizationAndProperty($orgId, $propertyId),
            fn () => $imports->importFromPath(
                entityType: $entity,
                propertyId: $propertyId,
                filePath: $filePath,
                dryRun: $dryRun,
                actorId: null,
            ),
        );

        $this->info(sprintf(
            '[%s] %s: total=%d created=%d updated=%d skipped=%d errors=%d (%dms)',
            $dryRun ? 'DRY-RUN' : 'APPLIED',
            $report->entityType,
            $report->totalRows,
            $report->createdCount,
            $report->updatedCount,
            $report->skippedCount,
            $report->errorCount,
            $report->durationMs,
        ));

        foreach ($report->errors as $error) {
            $this->warn(sprintf('  Row %d [%s]: %s', $error->rowNumber, $error->field, $error->message));
        }

        return $report->errorCount > 0 ? self::FAILURE : self::SUCCESS;
    }
}
