<?php

declare(strict_types=1);

namespace App\Modules\Platform\Contracts\DTOs;

use App\Modules\Platform\Domain\Import\ImportRowError;

/**
 * Summary report returned by a dry-run or live CSV import (task P2-16).
 */
final readonly class ImportReportDTO
{
    /**
     * @param  list<ImportRowError>  $errors
     */
    public function __construct(
        public string $entityType,
        public int $propertyId,
        public bool $dryRun,
        public int $totalRows,
        public int $createdCount,
        public int $updatedCount,
        public int $skippedCount,
        public int $errorCount,
        public int $durationMs,
        public array $errors = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'entity_type' => $this->entityType,
            'property_id' => $this->propertyId,
            'dry_run' => $this->dryRun,
            'total_rows' => $this->totalRows,
            'created_count' => $this->createdCount,
            'updated_count' => $this->updatedCount,
            'skipped_count' => $this->skippedCount,
            'error_count' => $this->errorCount,
            'duration_ms' => $this->durationMs,
            'errors' => array_map(
                static fn (ImportRowError $error): array => $error->toArray(),
                $this->errors,
            ),
        ];
    }
}
