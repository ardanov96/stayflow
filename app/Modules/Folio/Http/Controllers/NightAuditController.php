<?php

declare(strict_types=1);

namespace App\Modules\Folio\Http\Controllers;

use App\Modules\Folio\Contracts\DTOs\NightAuditReportDTO;
use App\Modules\Folio\Contracts\NightAuditService;
use App\Modules\Folio\Domain\Exceptions\NightAuditNotFoundException;
use App\Modules\Folio\Domain\Exceptions\NightAuditPropertyNotFoundException;
use App\Modules\Folio\Http\Requests\RunNightAuditRequest;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Night audit and business date close endpoints (task P2-13).
 */
final class NightAuditController
{
    public function __construct(
        private readonly NightAuditService $nightAudit,
    ) {}

    public function run(RunNightAuditRequest $request, int $propertyId): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $report = $this->nightAudit->run(
                propertyId: $propertyId,
                businessDate: (string) $validated['business_date'],
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (NightAuditPropertyNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (DomainException|InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($report->toArray(), $report->alreadyClosed ? 200 : 201);
    }

    public function index(Request $request, int $propertyId): JsonResponse
    {
        $limit = is_numeric($request->query('limit')) ? (int) $request->query('limit') : 30;

        try {
            $reports = $this->nightAudit->listReports($propertyId, $limit);
        } catch (NightAuditPropertyNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        }

        return response()->json([
            'data' => array_map(
                static fn (NightAuditReportDTO $report): array => $report->toArray(),
                $reports,
            ),
        ]);
    }

    public function show(int $propertyId, string $date): JsonResponse
    {
        try {
            $report = $this->nightAudit->findReport($propertyId, $date);
        } catch (NightAuditPropertyNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'invalid_date'], 422);
        }

        if ($report === null) {
            return response()->json([
                'message' => NightAuditNotFoundException::forPropertyAndDate($propertyId, $date)->getMessage(),
                'error' => 'not_found',
            ], 404);
        }

        return response()->json($report->toArray());
    }

    public function businessDate(int $propertyId): JsonResponse
    {
        try {
            $status = $this->nightAudit->businessDateStatus($propertyId);
        } catch (NightAuditPropertyNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        }

        return response()->json($status->toArray());
    }
}
