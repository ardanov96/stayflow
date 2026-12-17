<?php

declare(strict_types=1);

namespace App\Modules\Folio\Http\Requests;

use App\Modules\Folio\Domain\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates staff-recorded payments and advance deposits (task P2-11).
 *
 * Explicitly prohibits raw card data fields (PCI SAQ-A): offline card tenders
 * record only the method (`offline_card`) and an optional terminal receipt reference.
 */
final class RecordStaffPaymentRequest extends FormRequest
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
            'reference' => ['nullable', 'string', 'max:128'],
            'notes' => ['nullable', 'string', 'max:500'],
            // PCI SAQ-A guard: raw card data is never accepted by the server.
            'card_number' => ['prohibited'],
            'pan' => ['prohibited'],
            'cvv' => ['prohibited'],
            'cvc' => ['prohibited'],
            'expiry' => ['prohibited'],
            'exp_month' => ['prohibited'],
            'exp_year' => ['prohibited'],
        ];
    }
}
