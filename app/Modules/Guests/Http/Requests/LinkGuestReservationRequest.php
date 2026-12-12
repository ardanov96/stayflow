<?php

declare(strict_types=1);

namespace App\Modules\Guests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class LinkGuestReservationRequest extends FormRequest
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
            'reservation_id' => ['required', 'integer', 'min:1'],
            'role' => ['nullable', 'string', 'in:primary,companion'],
        ];
    }
}
