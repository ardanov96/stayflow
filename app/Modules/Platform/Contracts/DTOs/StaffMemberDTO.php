<?php

declare(strict_types=1);

namespace App\Modules\Platform\Contracts\DTOs;

/**
 * Organization staff member and their per-property role assignments (task P2-15).
 */
final readonly class StaffMemberDTO
{
    /**
     * @param  list<array{membership_id: int, property_id: int|null, role: string}>  $assignments
     */
    public function __construct(
        public int $userId,
        public string $name,
        public string $email,
        public array $assignments,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'user_id' => $this->userId,
            'name' => $this->name,
            'email' => $this->email,
            'assignments' => $this->assignments,
        ];
    }
}
