<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Models;

use App\Modules\Platform\Infrastructure\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Row-locked gapless invoice sequence per property and year (task P2-10).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $property_id
 * @property int $year
 * @property int $last_number
 */
class InvoiceSequence extends Model
{
    use BelongsToTenant;

    protected $table = 'invoice_sequences';

    protected $fillable = [
        'organization_id',
        'property_id',
        'year',
        'last_number',
    ];
}
