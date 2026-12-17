<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Requests\Import;

use Illuminate\Foundation\Http\FormRequest;

final class LegacyImportRequest extends FormRequest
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
            'property_id' => ['required', 'integer', 'min:1'],
            'dry_run' => ['nullable', 'boolean'],
            'file' => ['required_without:csv', 'file', 'mimes:csv,txt', 'max:20480'],
            'csv' => ['required_without:file', 'string', 'min:1'],
        ];
    }
}
