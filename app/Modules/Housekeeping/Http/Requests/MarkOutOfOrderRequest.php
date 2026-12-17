<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class MarkOutOfOrderRequest extends FormRequest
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
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'min:1', 'max:255'],
        ];
    }
}
