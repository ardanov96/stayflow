<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Contracts\DTOs;

/**
 * A property policy as seen across the Catalog module boundary.
 */
final readonly class PropertyPolicyDTO
{
    /**
     * @param  array<string, string>|null  $description
     * @param  array<string, mixed>|null  $structuredTerms
     */
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $propertyId,
        public string $type,
        public string $title,
        public ?array $description,
        public ?array $structuredTerms,
        public bool $isActive,
    ) {}
}
