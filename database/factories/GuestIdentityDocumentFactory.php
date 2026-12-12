<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Guests\Domain\IdentityDocumentType;
use App\Modules\Guests\Infrastructure\Models\Guest;
use App\Modules\Guests\Infrastructure\Models\GuestIdentityDocument;
use App\Modules\Platform\Infrastructure\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuestIdentityDocument>
 */
class GuestIdentityDocumentFactory extends Factory
{
    protected $model = GuestIdentityDocument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => function (array $attributes): int {
                if (isset($attributes['guest_id'])) {
                    $guest = Guest::withoutGlobalScopes()->find($attributes['guest_id']);
                    if ($guest !== null) {
                        return (int) $guest->organization_id;
                    }
                }

                return (int) Organization::factory()->create()->id;
            },
            'guest_id' => Guest::factory(),
            'type' => IdentityDocumentType::Passport,
            'number' => strtoupper($this->faker->bothify('??#######')),
            'country' => 'ID',
            'expiry' => '2030-12-31',
        ];
    }
}
