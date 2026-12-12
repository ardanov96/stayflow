<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Domain;

/**
 * How a cancellation or no-show penalty is calculated.
 */
enum CancellationPenaltyType: string
{
    case PercentOfTotal = 'percent_of_total';
    case Nights = 'nights';
    case Fixed = 'fixed';
}
