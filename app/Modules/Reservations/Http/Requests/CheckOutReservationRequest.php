<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The request of the staff to check a guest out.
 */
final class CheckOutReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The permission is on the route.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Only a manager may let a guest leave with an unsettled
            // balance, and the override is audited.
            'override' => ['sometimes', 'boolean'],
        ];
    }
}
