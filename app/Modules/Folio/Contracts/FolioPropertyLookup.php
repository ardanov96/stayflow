<?php

declare(strict_types=1);

namespace App\Modules\Folio\Contracts;

use App\Modules\Folio\Contracts\DTOs\FolioPropertyDTO;

/**
 * Inverted port allowing Folio night audit to verify property tenant ownership
 * and read its currency/timezone without importing the Catalog module
 * (docs/ARCHITECTURE.md §3).
 */
interface FolioPropertyLookup
{
    public function find(int $propertyId): ?FolioPropertyDTO;
}
