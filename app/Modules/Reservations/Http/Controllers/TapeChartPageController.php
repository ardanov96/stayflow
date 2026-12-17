<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers;

use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Reservations\Contracts\TapeChartService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

/**
 * Inertia page controller for the PMS Tape Chart UI (task P2-06).
 */
final class TapeChartPageController
{
    public function __construct(
        private readonly TapeChartService $tapeChart,
        private readonly OrganizationContext $organizationContext,
    ) {}

    public function show(Request $request): Response
    {
        $propertyIdParam = $request->query('property_id');
        $propertyId = is_numeric($propertyIdParam)
            ? (int) $propertyIdParam
            : $this->organizationContext->current()?->propertyId;

        $startDate = is_string($request->query('start_date')) ? $request->query('start_date') : null;
        $endDate = is_string($request->query('end_date')) ? $request->query('end_date') : null;

        $chart = null;

        if ($propertyId !== null && $propertyId > 0) {
            try {
                $chart = $this->tapeChart->load($propertyId, $startDate, $endDate)->toArray();
            } catch (RuntimeException|InvalidArgumentException) {
                $chart = null;
            }
        }

        return Inertia::render('TapeChart/Index', [
            'chart' => $chart,
        ]);
    }
}
