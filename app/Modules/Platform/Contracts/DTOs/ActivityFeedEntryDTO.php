<?php

declare(strict_types=1);

namespace App\Modules\Platform\Contracts\DTOs;

/**
 * Single entry in the organization's read-only audit activity feed (task P2-15).
 */
final readonly class ActivityFeedEntryDTO
{
    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        public int $id,
        public int $organizationId,
        public ?int $propertyId,
        public ?int $actorId,
        public ?string $actorName,
        public string $event,
        public string $subjectType,
        public int $subjectId,
        public ?array $oldValues,
        public ?array $newValues,
        public ?array $metadata,
        public string $createdAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organizationId,
            'property_id' => $this->propertyId,
            'actor_id' => $this->actorId,
            'actor_name' => $this->actorName,
            'event' => $this->event,
            'subject_type' => $this->subjectType,
            'subject_id' => $this->subjectId,
            'old_values' => $this->oldValues,
            'new_values' => $this->newValues,
            'metadata' => $this->metadata,
            'created_at' => $this->createdAt,
        ];
    }
}
