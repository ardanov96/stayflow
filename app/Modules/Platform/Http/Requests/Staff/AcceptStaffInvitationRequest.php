<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

final class AcceptStaffInvitationRequest extends FormRequest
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
            'token' => ['required', 'string', 'min:16', 'max:128'],
            'name' => ['nullable', 'string', 'min:1', 'max:255'],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
        ];
    }
}
