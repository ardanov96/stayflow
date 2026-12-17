<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Domain;

/**
 * Lifecycle state of an out-of-order room range (task P2-12).
 */
enum OutOfOrderStatus: string
{
    case Active = 'active';
    case Released = 'released';
}
