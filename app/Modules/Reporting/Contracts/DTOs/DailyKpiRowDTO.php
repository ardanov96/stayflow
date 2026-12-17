<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Contracts\DTOs;

use App\Modules\Reporting\Domain\KpiMetrics;

final readonly class DailyKpiRowDTO
{
    public function __construct(
        public string $date,
        public KpiMetrics $metrics,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            ...$this->metrics->toArray(),
        ];
    }
}
