<?php

declare(strict_types=1);

namespace App\Modules\Guests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateGuestRequest extends FormRequest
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
            'first_name' => ['sometimes', 'required', 'string', 'max:120'],
            'last_name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'country' => ['sometimes', 'nullable', 'string', 'size:2'],
            'language' => ['sometimes', 'string', 'in:en,id,zh'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
