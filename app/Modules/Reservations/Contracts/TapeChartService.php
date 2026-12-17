<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Contracts;

use App\Modules\Reservations\Contracts\DTOs\TapeChartDTO;

/**
 * Read-only grid data service for the PMS Tape Chart UI (task P2-06).
 */
interface TapeChartService
{
    public const DEFAULT_WINDOW_DAYS = 14;

    public const MAX_WINDOW_DAYS = 60;

    public function load(
        int $propertyId,
        ?string $startDate = null,
        ?string $endDate = null,
    ): TapeChartDTO;
}
