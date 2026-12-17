<?php

declare(strict_types=1);

namespace App\Modules\Platform\Infrastructure\Import;

use App\Modules\Platform\Application\AuditLog\Ports\Auditor;
use App\Modules\Platform\Application\AuditLog\SubjectChange;
use App\Modules\Platform\Application\AuditLog\TenantHint;
use App\Modules\Platform\Contracts\DTOs\ImportReportDTO;
use App\Modules\Platform\Contracts\LegacyImportService;
use App\Modules\Platform\Contracts\LegacyImportTarget;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Contracts\StaffRepository;
use App\Modules\Platform\Domain\Import\CsvStreamReader;
use App\Modules\Platform\Domain\Import\Exceptions\ImportValidationException;
use App\Modules\Platform\Domain\Import\ImportEntityType;
use App\Modules\Platform\Domain\Import\ImportRowError;
use App\Modules\Platform\Domain\Import\ImportRowValidator;
use InvalidArgumentException;
use RuntimeException;

/**
 * Streaming, chunked, idempotent CSV legacy data import service (task P2-16, OQ-04).
 */
final readonly class EloquentLegacyImportService implements LegacyImportService
{
    public const CHUNK_SIZE = 500;

    public const MAX_REPORTED_ERRORS = 200;

    public function __construct(
        private CsvStreamReader $reader,
        private ImportRowValidator $validator,
        private LegacyImportTarget $target,
        private StaffRepository $staff,
        private Auditor $auditor,
        private OrganizationContext $organizationContext,
    ) {}

    public function importFromString(
        string $entityType,
        int $propertyId,
        string $csvContent,
        bool $dryRun = false,
        ?int $actorId = null,
    ): ImportReportDTO {
        $stream = fopen('php://temp', 'r+b');

        if ($stream === false) {
            throw new RuntimeException('Unable to open temporary CSV stream.');
        }

        try {
            fwrite($stream, $csvContent);
            rewind($stream);

            return $this->importStream($entityType, $propertyId, $stream, $dryRun, $actorId);
        } finally {
            fclose($stream);
        }
    }

    public function importFromPath(
        string $entityType,
        int $propertyId,
        string $filePath,
        bool $dryRun = false,
        ?int $actorId = null,
    ): ImportReportDTO {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new InvalidArgumentException("CSV file '{$filePath}' does not exist or is not readable.");
        }

        $stream = fopen($filePath, 'rb');

        if ($stream === false) {
            throw new RuntimeException("Unable to open CSV file '{$filePath}'.");
        }

        try {
            return $this->importStream($entityType, $propertyId, $stream, $dryRun, $actorId);
        } finally {
            fclose($stream);
        }
    }

    public function templateCsv(string $entityType): string
    {
        return ImportEntityType::fromString($entityType)->templateCsv();
    }

    /**
     * @param  resource  $stream
     */
    private function importStream(
        string $entityTypeInput,
        int $propertyId,
        $stream,
        bool $dryRun,
        ?int $actorId,
    ): ImportReportDTO {
        $organizationId = $this->organizationId();
        $entityType = ImportEntityType::fromString($entityTypeInput);

        if (! $this->staff->propertyBelongsToOrganization($organizationId, $propertyId)) {
            throw ImportValidationException::propertyNotFound($propertyId);
        }

        $startedAt = hrtime(true);

        $totalRows = 0;
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errorCount = 0;
        /** @var list<ImportRowError> $reportedErrors */
        $reportedErrors = [];
        /** @var list<array{row_number: int, data: array<string, mixed>}> $chunk */
        $chunk = [];

        $appendErrors = static function (array $newErrors) use (&$errorCount, &$reportedErrors): void {
            foreach ($newErrors as $error) {
                $errorCount++;
                if (count($reportedErrors) < self::MAX_REPORTED_ERRORS) {
                    $reportedErrors[] = $error;
                }
            }
        };

        $flushChunk = function () use (
            &$chunk,
            $entityType,
            $organizationId,
            $propertyId,
            $dryRun,
            $actorId,
            &$created,
            &$updated,
            &$skipped,
            $appendErrors,
        ): void {
            if ($chunk === []) {
                return;
            }

            $result = $this->target->applyChunk(
                entityType: $entityType,
                organizationId: $organizationId,
                propertyId: $propertyId,
                rows: $chunk,
                dryRun: $dryRun,
                actorId: $actorId,
            );

            $created += $result['created'];
            $updated += $result['updated'];
            $skipped += $result['skipped'];
            $appendErrors($result['errors']);

            $chunk = [];
        };

        foreach ($this->reader->stream($stream, $entityType->requiredColumns()) as $rowNumber => $rawRow) {
            $totalRows++;
            $validated = $this->validator->validate($entityType, $rowNumber, $rawRow);

            if ($validated['errors'] !== [] || $validated['data'] === null) {
                $appendErrors($validated['errors']);

                continue;
            }

            $chunk[] = [
                'row_number' => $rowNumber,
                'data' => $validated['data'],
            ];

            if (count($chunk) >= self::CHUNK_SIZE) {
                $flushChunk();
            }
        }

        $flushChunk();

        $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        if (! $dryRun) {
            $this->auditor->recordCustom(
                event: 'platform.import.completed',
                change: SubjectChange::custom(
                    subjectId: $propertyId,
                    subjectType: 'legacy_import',
                    metadata: [
                        'entity_type' => $entityType->value,
                        'property_id' => $propertyId,
                        'total_rows' => $totalRows,
                        'created_count' => $created,
                        'updated_count' => $updated,
                        'skipped_count' => $skipped,
                        'error_count' => $errorCount,
                        'duration_ms' => $durationMs,
                        'actor_id' => $actorId,
                    ],
                ),
                tenant: new TenantHint($organizationId, $propertyId),
            );
        }

        return new ImportReportDTO(
            entityType: $entityType->value,
            propertyId: $propertyId,
            dryRun: $dryRun,
            totalRows: $totalRows,
            createdCount: $created,
            updatedCount: $updated,
            skippedCount: $skipped,
            errorCount: $errorCount,
            durationMs: $durationMs,
            errors: $reportedErrors,
        );
    }

    private function organizationId(): int
    {
        $organizationId = $this->organizationContext->current()?->organizationId;

        if ($organizationId === null) {
            throw new InvalidArgumentException(
                'A tenant context is required for legacy data imports.'
            );
        }

        return $organizationId;
    }
}
