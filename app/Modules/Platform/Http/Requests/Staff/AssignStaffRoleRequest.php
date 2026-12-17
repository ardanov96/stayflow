<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Requests\Staff;

use App\Modules\Platform\Domain\Identity\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AssignStaffRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $roles = array_map(static fn (Role $r): string => $r->value, Role::cases());

        return [
            'user_id' => ['required', 'integer', 'min:1'],
            'role' => ['required', 'string', Rule::in($roles)],
            'property_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
