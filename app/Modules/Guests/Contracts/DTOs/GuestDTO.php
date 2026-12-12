<?php

declare(strict_types=1);

namespace App\Modules\Guests\Contracts\DTOs;

/**
 * Guest profile data transferred across module boundaries and HTTP responses.
 *
 * Intentionally excludes raw identity document numbers; identity documents
 * must be read through the audited `viewIdentityDocuments` flow.
 */
final readonly class GuestDTO
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public string $firstName,
        public string $lastName,
        public ?string $email,
        public ?string $emailNormalized,
        public ?string $phone,
        public ?string $phoneE164,
        public ?string $country,
        public string $language,
        public ?string $notes,
        public ?int $mergedIntoId,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organizationId,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'email' => $this->email,
            'email_normalized' => $this->emailNormalized,
            'phone' => $this->phone,
            'phone_e164' => $this->phoneE164,
            'country' => $this->country,
            'language' => $this->language,
            'notes' => $this->notes,
            'merged_into_id' => $this->mergedIntoId,
        ];
    }
}
