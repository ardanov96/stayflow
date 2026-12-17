<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts\DTOs;

/**
 * Minimal property metadata needed by Folio night audit (task P2-13).
 */
final readonly class FolioPropertyDTO
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public string $name,
        public string $currency,
        public string $timezone,
    ) {}
}
