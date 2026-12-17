<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Models;

use App\Modules\Platform\Infrastructure\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Persisted night audit run and daily financial snapshot (task P2-13).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $property_id
 * @property Carbon $business_date
 * @property Carbon $next_business_date
 * @property string $currency
 * @property string $status
 * @property int $in_house_count
 * @property int $room_charges_posted_count
 * @property int $room_charges_skipped_count
 * @property int $room_charges_posted_minor
 * @property int $total_room_charges_minor
 * @property int $total_taxes_minor
 * @property int $total_other_charges_minor
 * @property int $total_payments_minor
 * @property int $total_refunds_minor
 * @property int $net_folio_movement_minor
 * @property int $open_folios_count
 * @property int $open_folios_balance_minor
 * @property array<string, mixed> $report_snapshot
 * @property int|null $run_by
 * @property Carbon $completed_at
 */
class NightAuditRun extends Model
{
    use BelongsToTenant;

    protected $table = 'night_audit_runs';

    protected $fillable = [
        'organization_id',
        'property_id',
        'business_date',
        'next_business_date',
        'currency',
        'status',
        'in_house_count',
        'room_charges_posted_count',
        'room_charges_skipped_count',
        'room_charges_posted_minor',
        'total_room_charges_minor',
        'total_taxes_minor',
        'total_other_charges_minor',
        'total_payments_minor',
        'total_refunds_minor',
        'net_folio_movement_minor',
        'open_folios_count',
        'open_folios_balance_minor',
        'report_snapshot',
        'run_by',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'next_business_date' => 'date',
            'report_snapshot' => 'array',
            'completed_at' => 'datetime',
        ];
    }
}
