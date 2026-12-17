<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Domain\Exceptions;

use RuntimeException;

final class HousekeepingTaskNotFoundException extends RuntimeException
{
    public static function forId(int $taskId): self
    {
        return new self("Housekeeping task {$taskId} was not found.");
    }
}
