<?php

declare(strict_types=1);

namespace App\Modules\Folio\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SendInvoiceEmailRequest extends FormRequest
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
            'recipient_email' => ['required', 'email', 'max:255'],
            'locale' => ['nullable', 'string', 'in:en,id,zh'],
        ];
    }
}
