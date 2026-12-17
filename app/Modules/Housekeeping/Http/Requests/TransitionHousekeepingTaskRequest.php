<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class TransitionHousekeepingTaskRequest extends FormRequest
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
            'status' => ['required', 'string', 'in:in_progress,completed,cancelled'],
        ];
    }
}
