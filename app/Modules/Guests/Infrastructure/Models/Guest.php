<?php

declare(strict_types=1);

namespace App\Modules\Guests\Infrastructure\Models;

use App\Modules\Platform\Infrastructure\Concerns\BelongsToTenant;
use Database\Factories\GuestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * PMS Guest profile.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $first_name
 * @property string $last_name
 * @property string|null $email
 * @property string|null $email_normalized
 * @property string|null $phone
 * @property string|null $phone_e164
 * @property string|null $country
 * @property string $language
 * @property string|null $notes
 * @property int|null $merged_into_id
 * @property Carbon|null $merged_at
 */
class Guest extends Model
{
    /** @use HasFactory<GuestFactory> */
    use HasFactory;

    use BelongsToTenant;
    use SoftDeletes;

    protected $table = 'guests';

    protected $fillable = [
        'organization_id',
        'first_name',
        'last_name',
        'email',
        'email_normalized',
        'phone',
        'phone_e164',
        'country',
        'language',
        'notes',
        'merged_into_id',
        'merged_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'notes' => 'encrypted',
            'merged_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<GuestIdentityDocument, $this>
     */
    public function identityDocuments(): HasMany
    {
        return $this->hasMany(GuestIdentityDocument::class, 'guest_id');
    }
}
