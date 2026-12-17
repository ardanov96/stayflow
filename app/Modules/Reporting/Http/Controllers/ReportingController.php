<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Http\Controllers;

use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Reporting\Contracts\ReportingService;
use App\Modules\Reporting\Domain\Exceptions\InvalidReportRangeException;
use App\Modules\Reporting\Domain\Exceptions\ReportingPropertyNotFoundException;
use App\Modules\Reporting\Http\Requests\DateRangeReportRequest;
use App\Modules\Reporting\Http\Requests\InHouseReportRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Property reporting endpoints: Occupancy/ADR/RevPAR, revenue breakdowns,
 * arrivals, departures, in-house, and cancellations in JSON or CSV (task P2-14).
 */
final class ReportingController
{
    public function __construct(
        private readonly ReportingService $reporting,
        private readonly OrganizationContext $organizationContext,
    ) {}

    public function kpi(DateRangeReportRequest $request, int $propertyId): Response|JsonResponse
    {
        $organizationId = $this->organizationId();

        if ($organizationId === null) {
            return response()->json(['message' => 'Active organization context is required.', 'error' => 'missing_tenant'], 403);
        }

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $startDate = (string) $validated['start_date'];
        $endDate = (string) $validated['end_date'];

        try {
            $report = $this->reporting->kpi($organizationId, $propertyId, $startDate, $endDate);
        } catch (ReportingPropertyNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (InvalidReportRangeException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'invalid_range'], 422);
        }

        if ($this->wantsCsv($request, $validated)) {
            return $this->csvResponse($report->toCsv(), "kpi-property-{$propertyId}-{$startDate}-to-{$endDate}.csv");
        }

        return response()->json($report->toArray());
    }

    public function revenue(DateRangeReportRequest $request, int $propertyId): Response|JsonResponse
    {
        $organizationId = $this->organizationId();

        if ($organizationId === null) {
            return response()->json(['message' => 'Active organization context is required.', 'error' => 'missing_tenant'], 403);
        }

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $startDate = (string) $validated['start_date'];
        $endDate = (string) $validated['end_date'];
        $groupBy = isset($validated['group_by']) ? (string) $validated['group_by'] : 'all';

        try {
            $report = $this->reporting->revenueBreakdown($organizationId, $propertyId, $startDate, $endDate);
        } catch (ReportingPropertyNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (InvalidReportRangeException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'invalid_range'], 422);
        }

        if ($this->wantsCsv($request, $validated)) {
            return $this->csvResponse(
                $report->toCsv($groupBy),
                "revenue-{$groupBy}-property-{$propertyId}-{$startDate}-to-{$endDate}.csv",
            );
        }

        return response()->json($report->toArray());
    }

    public function arrivals(DateRangeReportRequest $request, int $propertyId): Response|JsonResponse
    {
        return $this->dateRangeOperational($request, $propertyId, 'arrivals');
    }

    public function departures(DateRangeReportRequest $request, int $propertyId): Response|JsonResponse
    {
        return $this->dateRangeOperational($request, $propertyId, 'departures');
    }

    public function inHouse(InHouseReportRequest $request, int $propertyId): Response|JsonResponse
    {
        $organizationId = $this->organizationId();

        if ($organizationId === null) {
            return response()->json(['message' => 'Active organization context is required.', 'error' => 'missing_tenant'], 403);
        }

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $businessDate = (string) $validated['business_date'];

        try {
            $report = $this->reporting->inHouse($organizationId, $propertyId, $businessDate);
        } catch (ReportingPropertyNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (InvalidReportRangeException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'invalid_range'], 422);
        }

        if ($this->wantsCsv($request, $validated)) {
            return $this->csvResponse($report->toCsv(), "in-house-property-{$propertyId}-{$businessDate}.csv");
        }

        return response()->json($report->toArray());
    }

    public function cancellations(DateRangeReportRequest $request, int $propertyId): Response|JsonResponse
    {
        $organizationId = $this->organizationId();

        if ($organizationId === null) {
            return response()->json(['message' => 'Active organization context is required.', 'error' => 'missing_tenant'], 403);
        }

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $startDate = (string) $validated['start_date'];
        $endDate = (string) $validated['end_date'];

        try {
            $report = $this->reporting->cancellations($organizationId, $propertyId, $startDate, $endDate);
        } catch (ReportingPropertyNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (InvalidReportRangeException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'invalid_range'], 422);
        }

        if ($this->wantsCsv($request, $validated)) {
            return $this->csvResponse($report->toCsv(), "cancellations-property-{$propertyId}-{$startDate}-to-{$endDate}.csv");
        }

        return response()->json($report->toArray());
    }

    private function dateRangeOperational(
        DateRangeReportRequest $request,
        int $propertyId,
        string $kind,
    ): Response|JsonResponse {
        $organizationId = $this->organizationId();

        if ($organizationId === null) {
            return response()->json(['message' => 'Active organization context is required.', 'error' => 'missing_tenant'], 403);
        }

        /** @var array<string, mixed> $validated */
        $validated = $request->validated();
        $startDate = (string) $validated['start_date'];
        $endDate = (string) $validated['end_date'];

        try {
            $report = $kind === 'arrivals'
                ? $this->reporting->arrivals($organizationId, $propertyId, $startDate, $endDate)
                : $this->reporting->departures($organizationId, $propertyId, $startDate, $endDate);
        } catch (ReportingPropertyNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (InvalidReportRangeException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'invalid_range'], 422);
        }

        if ($this->wantsCsv($request, $validated)) {
            return $this->csvResponse($report->toCsv(), "{$kind}-property-{$propertyId}-{$startDate}-to-{$endDate}.csv");
        }

        return response()->json($report->toArray());
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function wantsCsv(Request $request, array $validated): bool
    {
        if (isset($validated['format'])) {
            return $validated['format'] === 'csv';
        }

        return str_contains(strtolower((string) $request->header('Accept', '')), 'text/csv');
    }

    private function csvResponse(string $csv, string $filename): Response
    {
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    private function organizationId(): ?int
    {
        return $this->organizationContext->current()?->organizationId;
    }
}
