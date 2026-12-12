<?php

declare(strict_types=1);

namespace App\Modules\Guests\Infrastructure\Repositories;

use App\Modules\Guests\Contracts\DTOs\GuestDTO;
use App\Modules\Guests\Contracts\DTOs\IdentityDocumentDTO;
use App\Modules\Guests\Contracts\GuestRepository;
use App\Modules\Guests\Domain\Exceptions\GuestNotFoundException;
use App\Modules\Guests\Domain\IdentityDocumentType;
use App\Modules\Guests\Infrastructure\Models\Guest;
use App\Modules\Guests\Infrastructure\Models\GuestIdentityDocument;
use Illuminate\Database\Eloquent\Builder;

/**
 * Eloquent implementation of {@see GuestRepository}.
 *
 * All writes to encrypted columns (`notes`, `number`) go through Eloquent
 * model instances so the `encrypted` casts always execute.
 */
final class EloquentGuestRepository implements GuestRepository
{
    public function find(int $organizationId, int $guestId): ?GuestDTO
    {
        $model = Guest::query()
            ->where('organization_id', $organizationId)
            ->find($guestId);

        return $model === null ? null : $this->toGuestDto($model);
    }

    public function create(int $organizationId, array $data): GuestDTO
    {
        $model = new Guest;
        $model->organization_id = $organizationId;
        $model->first_name = $data['first_name'];
        $model->last_name = $data['last_name'];
        $model->email = $data['email'];
        $model->email_normalized = $data['email_normalized'];
        $model->phone = $data['phone'];
        $model->phone_e164 = $data['phone_e164'];
        $model->country = $data['country'];
        $model->language = $data['language'];
        $model->notes = $data['notes'];
        $model->save();

        return $this->toGuestDto($model);
    }

    public function update(int $organizationId, int $guestId, array $data): GuestDTO
    {
        $model = Guest::query()
            ->where('organization_id', $organizationId)
            ->find($guestId);

        if ($model === null) {
            throw GuestNotFoundException::forId($guestId);
        }

        $model->fill($data);
        $model->save();

        return $this->toGuestDto($model);
    }

    /**
     * @return list<GuestDTO>
     */
    public function search(int $organizationId, string $query, int $limit = 25): array
    {
        $trimmed = trim($query);
        $cappedLimit = max(1, min($limit, 100));

        $builder = Guest::query()
            ->where('organization_id', $organizationId)
            ->whereNull('merged_into_id');

        if ($trimmed !== '') {
            $lower = mb_strtolower($trimmed);
            $like = '%'.$this->escapeLike($lower).'%';
            $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
            $phoneLike = $digits !== '' ? '%'.$this->escapeLike($digits).'%' : null;
            $tokens = preg_split('/\s+/', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            $builder->where(function (Builder $q) use ($like, $phoneLike, $tokens): void {
                $q->whereRaw('LOWER(first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                    ->orWhere('email_normalized', 'like', $like);

                if (count($tokens) >= 2) {
                    $firstLike = '%'.$this->escapeLike($tokens[0]).'%';
                    $lastLike = '%'.$this->escapeLike($tokens[count($tokens) - 1]).'%';

                    $q->orWhere(function (Builder $nameQuery) use ($firstLike, $lastLike): void {
                        $nameQuery->whereRaw('LOWER(first_name) LIKE ?', [$firstLike])
                            ->whereRaw('LOWER(last_name) LIKE ?', [$lastLike]);
                    });
                }

                if ($phoneLike !== null) {
                    $q->orWhere('phone_e164', 'like', $phoneLike);
                }
            });
        }

        return $builder
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit($cappedLimit)
            ->get()
            ->map(fn (Guest $guest): GuestDTO => $this->toGuestDto($guest))
            ->all();
    }

    public function addIdentityDocument(
        int $organizationId,
        int $guestId,
        IdentityDocumentType $type,
        string $number,
        ?string $country,
        ?string $expiry,
    ): IdentityDocumentDTO {
        $model = new GuestIdentityDocument;
        $model->organization_id = $organizationId;
        $model->guest_id = $guestId;
        $model->type = $type;
        $model->number = $number;
        $model->country = $country;
        $model->setAttribute('expiry', $expiry);
        $model->save();

        return $this->toIdentityDocumentDto($model);
    }

    /**
     * @return list<IdentityDocumentDTO>
     */
    public function identityDocumentsFor(int $organizationId, int $guestId): array
    {
        return GuestIdentityDocument::query()
            ->where('organization_id', $organizationId)
            ->where('guest_id', $guestId)
            ->orderBy('id')
            ->get()
            ->map(fn (GuestIdentityDocument $doc): IdentityDocumentDTO => $this->toIdentityDocumentDto($doc))
            ->all();
    }

    public function reassignIdentityDocuments(int $organizationId, int $fromGuestId, int $toGuestId): int
    {
        return GuestIdentityDocument::query()
            ->where('organization_id', $organizationId)
            ->where('guest_id', $fromGuestId)
            ->update([
                'guest_id' => $toGuestId,
                'updated_at' => now(),
            ]);
    }

    public function markMerged(int $organizationId, int $sourceGuestId, int $targetGuestId): void
    {
        $model = Guest::query()
            ->where('organization_id', $organizationId)
            ->find($sourceGuestId);

        if ($model === null) {
            throw GuestNotFoundException::forId($sourceGuestId);
        }

        $model->merged_into_id = $targetGuestId;
        $model->merged_at = now();
        $model->save();
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function toGuestDto(Guest $model): GuestDTO
    {
        return new GuestDTO(
            id: (int) $model->id,
            organizationId: (int) $model->organization_id,
            firstName: (string) $model->first_name,
            lastName: (string) $model->last_name,
            email: $model->email !== null ? (string) $model->email : null,
            emailNormalized: $model->email_normalized !== null ? (string) $model->email_normalized : null,
            phone: $model->phone !== null ? (string) $model->phone : null,
            phoneE164: $model->phone_e164 !== null ? (string) $model->phone_e164 : null,
            country: $model->country !== null ? (string) $model->country : null,
            language: (string) $model->language,
            notes: $model->notes !== null ? (string) $model->notes : null,
            mergedIntoId: $model->merged_into_id !== null ? (int) $model->merged_into_id : null,
        );
    }

    private function toIdentityDocumentDto(GuestIdentityDocument $model): IdentityDocumentDTO
    {
        $rawExpiry = $model->getRawOriginal('expiry');
        $expiry = is_string($rawExpiry) && $rawExpiry !== '' ? substr($rawExpiry, 0, 10) : null;

        return new IdentityDocumentDTO(
            id: (int) $model->id,
            organizationId: (int) $model->organization_id,
            guestId: (int) $model->guest_id,
            type: $model->type->value,
            number: (string) $model->number,
            country: $model->country !== null ? (string) $model->country : null,
            expiry: $expiry,
        );
    }
}
