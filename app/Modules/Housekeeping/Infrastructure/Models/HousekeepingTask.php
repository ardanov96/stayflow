<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Infrastructure\Models;

use App\Modules\Housekeeping\Domain\TaskPriority;
use App\Modules\Housekeeping\Domain\TaskStatus;
use App\Modules\Housekeeping\Domain\TaskType;
use App\Modules\Platform\Infrastructure\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Operational housekeeping task for a physical room unit (task P2-12).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $property_id
 * @property int $room_unit_id
 * @property TaskType $type
 * @property TaskStatus $status
 * @property TaskPriority $priority
 * @property int|null $assigned_to
 * @property Carbon $due_on
 * @property string|null $notes
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class HousekeepingTask extends Model
{
    use BelongsToTenant;

    protected $table = 'housekeeping_tasks';

    protected $fillable = [
        'organization_id',
        'property_id',
        'room_unit_id',
        'type',
        'status',
        'priority',
        'assigned_to',
        'due_on',
        'notes',
        'started_at',
        'completed_at',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TaskType::class,
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'due_on' => 'date',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
