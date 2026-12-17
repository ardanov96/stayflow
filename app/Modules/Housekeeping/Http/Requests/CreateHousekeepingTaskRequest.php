<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Http\Requests;

use App\Modules\Housekeeping\Domain\TaskPriority;
use App\Modules\Housekeeping\Domain\TaskType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateHousekeepingTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'room_unit_id' => ['required', 'integer', 'min:1'],
            'type' => ['required', 'string', Rule::in(TaskType::values())],
            'due_on' => ['required', 'date_format:Y-m-d'],
            'priority' => ['nullable', 'string', Rule::in(TaskPriority::values())],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
