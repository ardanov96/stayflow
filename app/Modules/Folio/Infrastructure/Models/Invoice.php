<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Models;

use App\Modules\Platform\Infrastructure\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Issued folio invoice (task P2-10).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $property_id
 * @property int $folio_id
 * @property int $reservation_id
 * @property string $number
 * @property int $sequence_year
 * @property int $sequence_number
 * @property string $locale
 * @property string $currency
 * @property int $subtotal_minor
 * @property int $tax_total_minor
 * @property int $service_charge_total_minor
 * @property int $payments_total_minor
 * @property int $balance_due_minor
 * @property array<string, mixed> $totals_snapshot
 * @property string $pdf_path
 * @property Carbon $issued_at
 * @property int|null $issued_by
 */
class Invoice extends Model
{
    use BelongsToTenant;

    protected $table = 'invoices';

    protected $fillable = [
        'organization_id',
        'property_id',
        'folio_id',
        'reservation_id',
        'number',
        'sequence_year',
        'sequence_number',
        'locale',
        'currency',
        'subtotal_minor',
        'tax_total_minor',
        'service_charge_total_minor',
        'payments_total_minor',
        'balance_due_minor',
        'totals_snapshot',
        'pdf_path',
        'issued_at',
        'issued_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'totals_snapshot' => 'array',
            'issued_at' => 'datetime',
        ];
    }
}
