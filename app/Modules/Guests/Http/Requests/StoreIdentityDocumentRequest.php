<?php

declare(strict_types=1);

namespace App\Modules\Guests\Http\Requests;

use App\Modules\Guests\Domain\IdentityDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreIdentityDocumentRequest extends FormRequest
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
        return [
            'type' => ['required', Rule::enum(IdentityDocumentType::class)],
            'number' => ['required', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'size:2'],
            'expiry' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
