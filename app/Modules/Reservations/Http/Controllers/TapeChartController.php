<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Controllers;

use App\Modules\Reservations\Contracts\TapeChartService;
use App\Modules\Reservations\Domain\Exceptions\TapeChartPropertyNotFoundException;
use App\Modules\Reservations\Http\Requests\TapeChartRequest;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

/**
 * JSON read endpoint for the PMS Tape Chart grid (task P2-06).
 */
final class TapeChartController
{
    public function __construct(
        private readonly TapeChartService $tapeChart,
    ) {}

    public function show(TapeChartRequest $request, int $propertyId): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $chart = $this->tapeChart->load(
                propertyId: $propertyId,
                startDate: isset($validated['start_date']) ? (string) $validated['start_date'] : null,
                endDate: isset($validated['end_date']) ? (string) $validated['end_date'] : null,
            );
        } catch (TapeChartPropertyNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'invalid_range'], 422);
        }

        return response()->json($chart->toArray());
    }
}
