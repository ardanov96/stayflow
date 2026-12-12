<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Guests\Domain\GuestContactNormalizer;
use App\Modules\Guests\Infrastructure\Models\Guest;
use App\Modules\Platform\Infrastructure\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Guest>
 */
class GuestFactory extends Factory
{
    protected $model = Guest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $email = $this->faker->unique()->safeEmail();
        $phone = '+6281'.$this->faker->numerify('########');

        return [
            'organization_id' => Organization::factory(),
            'first_name' => $this->faker->firstName(),
            'last_name' => $this->faker->lastName(),
            'email' => $email,
            'email_normalized' => GuestContactNormalizer::normalizeEmail($email),
            'phone' => $phone,
            'phone_e164' => GuestContactNormalizer::normalizePhone($phone),
            'country' => 'ID',
            'language' => 'en',
            'notes' => null,
            'merged_into_id' => null,
            'merged_at' => null,
        ];
    }
}
