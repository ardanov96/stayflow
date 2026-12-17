<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Infrastructure\Queries;

final readonly class ReportingPropertyContext
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public string $name,
        public string $currency,
        public string $timezone,
    ) {}
}
