<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class AssignHousekeepingTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'assigned_to' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
