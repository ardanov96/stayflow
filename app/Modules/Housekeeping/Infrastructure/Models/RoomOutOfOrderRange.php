<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Infrastructure\Models;

use App\Modules\Housekeeping\Domain\OutOfOrderStatus;
use App\Modules\Platform\Infrastructure\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Out-of-order range for a physical room unit, paired with an Inventory block (task P2-12).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $property_id
 * @property int $room_unit_id
 * @property int $room_type_id
 * @property int|null $inventory_block_id
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property string $reason
 * @property OutOfOrderStatus $status
 * @property int|null $created_by
 * @property int|null $released_by
 * @property Carbon|null $released_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class RoomOutOfOrderRange extends Model
{
    use BelongsToTenant;

    protected $table = 'room_out_of_order_ranges';

    protected $fillable = [
        'organization_id',
        'property_id',
        'room_unit_id',
        'room_type_id',
        'inventory_block_id',
        'start_date',
        'end_date',
        'reason',
        'status',
        'created_by',
        'released_by',
        'released_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => OutOfOrderStatus::class,
            'released_at' => 'datetime',
        ];
    }
}
