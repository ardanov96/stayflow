<?php

declare(strict_types=1);

namespace App\Modules\Guests\Infrastructure\Models;

use App\Modules\Guests\Domain\IdentityDocumentType;
use App\Modules\Platform\Infrastructure\Concerns\BelongsToTenant;
use Database\Factories\GuestIdentityDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Guest identity document with encrypted number at rest.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $guest_id
 * @property IdentityDocumentType $type
 * @property string $number
 * @property string|null $country
 * @property Carbon|null $expiry
 */
class GuestIdentityDocument extends Model
{
    /** @use HasFactory<GuestIdentityDocumentFactory> */
    use HasFactory;

    use BelongsToTenant;

    protected $table = 'guest_identity_documents';

    protected $fillable = [
        'organization_id',
        'guest_id',
        'type',
        'number',
        'country',
        'expiry',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => IdentityDocumentType::class,
            'number' => 'encrypted',
            'expiry' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class, 'guest_id');
    }
}
