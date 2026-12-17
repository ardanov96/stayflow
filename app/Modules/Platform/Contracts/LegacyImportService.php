<?php

declare(strict_types=1);

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Contracts\DTOs\ImportReportDTO;

/**
 * Public contract for generic CSV legacy data imports (task P2-16, OQ-04).
 */
interface LegacyImportService
{
    public function importFromString(
        string $entityType,
        int $propertyId,
        string $csvContent,
        bool $dryRun = false,
        ?int $actorId = null,
    ): ImportReportDTO;

    public function importFromPath(
        string $entityType,
        int $propertyId,
        string $filePath,
        bool $dryRun = false,
        ?int $actorId = null,
    ): ImportReportDTO;

    public function templateCsv(string $entityType): string;
}
