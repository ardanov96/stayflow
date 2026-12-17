<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Contracts\DTOs;

/**
 * Housekeeping task representation across module boundaries (task P2-12).
 */
final readonly class HousekeepingTaskDTO
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $propertyId,
        public int $roomUnitId,
        public string $type,
        public string $status,
        public string $priority,
        public ?int $assignedTo,
        public string $dueOn,
        public ?string $notes,
        public ?string $startedAt,
        public ?string $completedAt,
        public ?int $createdBy,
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
            'room_unit_id' => $this->roomUnitId,
            'type' => $this->type,
            'status' => $this->status,
            'priority' => $this->priority,
            'assigned_to' => $this->assignedTo,
            'due_on' => $this->dueOn,
            'notes' => $this->notes,
            'started_at' => $this->startedAt,
            'completed_at' => $this->completedAt,
            'created_by' => $this->createdBy,
            'created_at' => $this->createdAt,
        ];
    }
}
