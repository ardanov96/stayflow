<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Requests\Staff;

use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Staff\StaffInvitationPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class InviteStaffRequest extends FormRequest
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
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'string', Rule::in($roles)],
            'property_id' => ['nullable', 'integer', 'min:1'],
            'ttl_hours' => [
                'nullable',
                'integer',
                'min:'.StaffInvitationPolicy::MIN_TTL_HOURS,
                'max:'.StaffInvitationPolicy::MAX_TTL_HOURS,
            ],
            'locale' => ['nullable', 'string', 'in:en,id,zh'],
        ];
    }
}
