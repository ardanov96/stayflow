<?php

declare(strict_types=1);

namespace App\Modules\Platform\Infrastructure\Models;

use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Infrastructure\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Staff invitation record (task P2-15).
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $property_id
 * @property string $email
 * @property Role $role
 * @property string $token_hash
 * @property int|null $invited_by
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class StaffInvitation extends Model
{
    use BelongsToTenant;

    protected $table = 'staff_invitations';

    protected $fillable = [
        'organization_id',
        'property_id',
        'email',
        'role',
        'token_hash',
        'invited_by',
        'expires_at',
        'accepted_at',
        'revoked_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'token_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
