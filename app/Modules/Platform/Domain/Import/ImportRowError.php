<?php

declare(strict_types=1);

namespace App\Modules\Platform\Domain\Import;

/**
 * Single row-level validation or apply failure reported by an import run (task P2-16).
 */
final readonly class ImportRowError
{
    public function __construct(
        public int $rowNumber,
        public string $field,
        public string $message,
    ) {}

    /**
     * @return array{row: int, field: string, message: string}
     */
    public function toArray(): array
    {
        return [
            'row' => $this->rowNumber,
            'field' => $this->field,
            'message' => $this->message,
        ];
    }
}
