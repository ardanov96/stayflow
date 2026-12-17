<?php

declare(strict_types=1);

namespace App\Modules\Folio\Http\Requests;

use App\Modules\Folio\Domain\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates staff refund requests and direct refund issuances (task P2-11).
 */
final class RefundPaymentRequest extends FormRequest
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
            'amount_minor' => ['required', 'integer', 'min:1'],
            'method' => ['required', 'string', Rule::in(PaymentMethod::staffMethodValues())],
            'idempotency_key' => ['required', 'string', 'min:1', 'max:64'],
            'business_date' => ['required', 'date_format:Y-m-d'],
            'original_payment_id' => ['nullable', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:128'],
            'notes' => ['nullable', 'string', 'max:500'],
            'card_number' => ['prohibited'],
            'pan' => ['prohibited'],
            'cvv' => ['prohibited'],
            'cvc' => ['prohibited'],
        ];
    }
}
