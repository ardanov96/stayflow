<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Models;

use App\Modules\Folio\Domain\PaymentKind;
use App\Modules\Folio\Domain\PaymentMethod;
use App\Modules\Folio\Domain\PaymentStatus;
use App\Modules\Platform\Infrastructure\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Folio payment, deposit, or refund record (task P2-11).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $folio_id
 * @property PaymentKind $kind
 * @property int|null $folio_entry_id
 * @property int|null $original_payment_id
 * @property PaymentMethod $method
 * @property int $amount_minor
 * @property string $currency
 * @property Carbon|null $business_date
 * @property PaymentStatus $status
 * @property string|null $gateway_ref
 * @property string|null $reference
 * @property string|null $notes
 * @property string $idempotency_key
 * @property int|null $recorded_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property int|null $rejected_by
 * @property Carbon|null $rejected_at
 * @property string|null $rejection_reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Payment extends Model
{
    use BelongsToTenant;

    protected $table = 'payments';

    protected $fillable = [
        'organization_id',
        'folio_id',
        'kind',
        'folio_entry_id',
        'original_payment_id',
        'method',
        'amount_minor',
        'currency',
        'business_date',
        'status',
        'gateway_ref',
        'reference',
        'notes',
        'idempotency_key',
        'recorded_by',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PaymentKind::class,
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'business_date' => 'date',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }
}
