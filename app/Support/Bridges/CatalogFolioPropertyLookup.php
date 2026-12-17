<?php

declare(strict_types=1);

namespace App\Support\Bridges;

use App\Modules\Catalog\Contracts\CatalogService;
use App\Modules\Folio\Contracts\DTOs\FolioPropertyDTO;
use App\Modules\Folio\Contracts\FolioPropertyLookup;

/**
 * Composition-root adapter connecting Folio's {@see FolioPropertyLookup} port
 * to {@see CatalogService} without introducing a Folio -> Catalog module import.
 */
final readonly class CatalogFolioPropertyLookup implements FolioPropertyLookup
{
    public function __construct(
        private CatalogService $catalog,
    ) {}

    public function find(int $propertyId): ?FolioPropertyDTO
    {
        $property = $this->catalog->getProperty($propertyId);

        if ($property === null) {
            return null;
        }

        return new FolioPropertyDTO(
            id: $property->id,
            organizationId: $property->organizationId,
            name: $property->name,
            currency: $property->currency,
            timezone: $property->timezone,
        );
    }
}
