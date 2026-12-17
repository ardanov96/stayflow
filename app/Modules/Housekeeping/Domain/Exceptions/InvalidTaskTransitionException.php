<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Domain\Exceptions;

use DomainException;

final class InvalidTaskTransitionException extends DomainException
{
    public static function between(string $from, string $to): self
    {
        return new self("Housekeeping task cannot transition from '{$from}' to '{$to}'.");
    }

    public static function cannotAssignTerminalTask(int $taskId, string $status): self
    {
        return new self("Housekeeping task {$taskId} is already '{$status}' and cannot be reassigned.");
    }
}
