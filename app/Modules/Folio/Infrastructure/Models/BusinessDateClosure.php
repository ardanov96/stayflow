<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Models;

use App\Modules\Platform\Infrastructure\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Closed business date record for a property (tasks P2-09 & P2-13).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $property_id
 * @property Carbon $date
 * @property Carbon $closed_at
 */
class BusinessDateClosure extends Model
{
    use BelongsToTenant;

    protected $table = 'business_date_closures';

    protected $fillable = [
        'organization_id',
        'property_id',
        'date',
        'closed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'closed_at' => 'datetime',
        ];
    }
}
