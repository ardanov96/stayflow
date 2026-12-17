<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class InHouseReportRequest extends FormRequest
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
            'business_date' => ['required', 'date_format:Y-m-d'],
            'format' => ['sometimes', 'string', 'in:json,csv'],
        ];
    }
}
