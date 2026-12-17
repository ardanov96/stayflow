<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateRoomStatusRequest extends FormRequest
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
            'status' => ['required', 'string', 'in:dirty,clean,inspected,out_of_order'],
        ];
    }
}
