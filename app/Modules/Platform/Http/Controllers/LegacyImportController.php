<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Contracts\LegacyImportService;
use App\Modules\Platform\Domain\Import\Exceptions\ImportValidationException;
use App\Modules\Platform\Http\Requests\Import\LegacyImportRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Legacy CSV import templates, dry-run validation, and live import endpoints (task P2-16).
 */
final class LegacyImportController
{
    public function __construct(
        private readonly LegacyImportService $imports,
    ) {}

    public function template(string $entityType): Response|JsonResponse
    {
        try {
            $csv = $this->imports->templateCsv($entityType);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'invalid_entity'], 422);
        }

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="stayflow-'.$entityType.'-template.csv"',
        ]);
    }

    public function import(LegacyImportRequest $request, string $entityType): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        $propertyId = (int) $validated['property_id'];
        $dryRun = (bool) ($validated['dry_run'] ?? false);
        $actorId = Auth::id() !== null ? (int) Auth::id() : null;

        try {
            $file = $request->file('file');

            if ($file instanceof UploadedFile) {
                $report = $this->imports->importFromPath(
                    entityType: $entityType,
                    propertyId: $propertyId,
                    filePath: (string) $file->getRealPath(),
                    dryRun: $dryRun,
                    actorId: $actorId,
                );
            } else {
                $report = $this->imports->importFromString(
                    entityType: $entityType,
                    propertyId: $propertyId,
                    csvContent: (string) $validated['csv'],
                    dryRun: $dryRun,
                    actorId: $actorId,
                );
            }
        } catch (ImportValidationException $e) {
            $status = str_contains($e->getMessage(), 'was not found') ? 404 : 422;

            return response()->json([
                'message' => $e->getMessage(),
                'error' => $status === 404 ? 'not_found' : 'validation_error',
            ], $status);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error' => 'invalid_entity',
            ], 422);
        }

        return response()->json($report->toArray(), $dryRun ? 200 : 201);
    }
}
