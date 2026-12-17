<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

final class RevokeStaffRoleRequest extends FormRequest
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
            'user_id' => ['required', 'integer', 'min:1'],
            'property_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
