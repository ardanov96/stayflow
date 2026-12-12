<?php

declare(strict_types=1);

namespace App\Modules\Guests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CreateGuestRequest extends FormRequest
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
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'country' => ['nullable', 'string', 'size:2'],
            'language' => ['nullable', 'string', 'in:en,id,zh'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
