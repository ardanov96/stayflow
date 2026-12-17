<?php

declare(strict_types=1);

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Domain\Import\ImportEntityType;
use App\Modules\Platform\Domain\Import\ImportRowError;

/**
 * Inverted port allowing Platform's generic CSV import orchestrator to apply
 * validated row batches to Catalog, Inventory, Guests, and Reservations
 * without importing any sibling module (docs/ARCHITECTURE.md §3).
 */
interface LegacyImportTarget
{
    /**
     * Apply (or simulate during dry-run) a chunk of validated rows.
     *
     * @param  list<array{row_number: int, data: array<string, mixed>}>  $rows
     * @return array{created: int, updated: int, skipped: int, errors: list<ImportRowError>}
     */
    public function applyChunk(
        ImportEntityType $entityType,
        int $organizationId,
        int $propertyId,
        array $rows,
        bool $dryRun,
        ?int $actorId = null,
    ): array;
}
