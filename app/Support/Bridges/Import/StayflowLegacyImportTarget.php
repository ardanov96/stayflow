<?php

declare(strict_types=1);

namespace App\Support\Bridges\Import;

use App\Modules\Guests\Contracts\GuestService;
use App\Modules\Guests\Domain\GuestContactNormalizer;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Platform\Contracts\LegacyImportTarget;
use App\Modules\Platform\Domain\Import\ImportEntityType;
use App\Modules\Platform\Domain\Import\ImportIdempotencyKey;
use App\Modules\Platform\Domain\Import\ImportRowError;
use App\Modules\Reservations\Contracts\ReservationService;
use App\Support\Date\UtcTimestamp;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Composition-root adapter connecting Platform's {@see LegacyImportTarget} port
 * to Catalog, Inventory, Guests, and Reservations (task P2-16).
 *
 * - Room types, rate plans, and guests use chunked idempotent upserts for fast 10k-row throughput.
 * - Future reservations execute strictly through {@see ReservationService::create()} inside a
 *   per-row transaction so a bad row never partially applies a reservation or leaks inventory
 *   (AGENTS.md §3 Hard Rule 1).
 */
final readonly class StayflowLegacyImportTarget implements LegacyImportTarget
{
    public function __construct(
        private GuestService $guests,
        private InventoryService $inventory,
        private ReservationService $reservations,
    ) {}

    /**
     * @param  list<array{row_number: int, data: array<string, mixed>}>  $rows
     * @return array{created: int, updated: int, skipped: int, errors: list<ImportRowError>}
     */
    public function applyChunk(
        ImportEntityType $entityType,
        int $organizationId,
        int $propertyId,
        array $rows,
        bool $dryRun,
        ?int $actorId = null,
    ): array {
        return match ($entityType) {
            ImportEntityType::RoomTypes => $this->importRoomTypes($organizationId, $propertyId, $rows, $dryRun),
            ImportEntityType::RatePlans => $this->importRatePlans($organizationId, $propertyId, $rows, $dryRun),
            ImportEntityType::Guests => $this->importGuests($organizationId, $rows, $dryRun),
            ImportEntityType::Reservations => $this->importReservations($organizationId, $propertyId, $rows, $dryRun, $actorId),
        };
    }

    /**
     * @param  list<array{row_number: int, data: array<string, mixed>}>  $rows
     * @return array{created: int, updated: int, skipped: int, errors: list<ImportRowError>}
     */
    private function importRoomTypes(int $organizationId, int $propertyId, array $rows, bool $dryRun): array
    {
        $codes = array_values(array_unique(array_map(
            static fn (array $item): string => (string) $item['data']['code'],
            $rows,
        )));

        /** @var array<string, int> $existing */
        $existing = DB::table('room_types')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->whereIn('code', $codes)
            ->whereNull('deleted_at')
            ->pluck('id', 'code')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $created = 0;
        $updated = 0;
        $now = UtcTimestamp::now();
        $toInsert = [];
        /** @var array<string, bool> $seenInChunk */
        $seenInChunk = [];

        foreach ($rows as $item) {
            $data = $item['data'];
            $code = (string) $data['code'];

            if (isset($existing[$code])) {
                $updated++;
                if (! $dryRun) {
                    DB::table('room_types')
                        ->where('organization_id', $organizationId)
                        ->where('id', $existing[$code])
                        ->update([
                            'name' => (string) $data['name'],
                            'base_occupancy' => (int) $data['base_occupancy'],
                            'max_adults' => (int) $data['max_adults'],
                            'max_children' => (int) $data['max_children'],
                            'total_units' => (int) $data['total_units'],
                            'status' => (string) $data['status'],
                            'updated_at' => $now,
                        ]);
                }

                continue;
            }

            if (isset($seenInChunk[$code])) {
                $updated++;
                $toInsert[$code] = [
                    'organization_id' => $organizationId,
                    'property_id' => $propertyId,
                    'code' => $code,
                    'name' => (string) $data['name'],
                    'description' => null,
                    'base_occupancy' => (int) $data['base_occupancy'],
                    'max_adults' => (int) $data['max_adults'],
                    'max_children' => (int) $data['max_children'],
                    'total_units' => (int) $data['total_units'],
                    'status' => (string) $data['status'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                continue;
            }

            $seenInChunk[$code] = true;
            $created++;
            $toInsert[$code] = [
                'organization_id' => $organizationId,
                'property_id' => $propertyId,
                'code' => $code,
                'name' => (string) $data['name'],
                'description' => null,
                'base_occupancy' => (int) $data['base_occupancy'],
                'max_adults' => (int) $data['max_adults'],
                'max_children' => (int) $data['max_children'],
                'total_units' => (int) $data['total_units'],
                'status' => (string) $data['status'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! $dryRun && $toInsert !== []) {
            DB::table('room_types')->insert(array_values($toInsert));
        }

        return ['created' => $created, 'updated' => $updated, 'skipped' => 0, 'errors' => []];
    }

    /**
     * @param  list<array{row_number: int, data: array<string, mixed>}>  $rows
     * @return array{created: int, updated: int, skipped: int, errors: list<ImportRowError>}
     */
    private function importRatePlans(int $organizationId, int $propertyId, array $rows, bool $dryRun): array
    {
        $codes = array_values(array_unique(array_map(
            static fn (array $item): string => (string) $item['data']['code'],
            $rows,
        )));

        /** @var array<string, int> $existing */
        $existing = DB::table('rate_plans')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->whereIn('code', $codes)
            ->whereNull('deleted_at')
            ->pluck('id', 'code')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $created = 0;
        $updated = 0;
        $now = UtcTimestamp::now();
        $toInsert = [];
        /** @var array<string, bool> $seenInChunk */
        $seenInChunk = [];

        foreach ($rows as $item) {
            $data = $item['data'];
            $code = (string) $data['code'];

            if (isset($existing[$code])) {
                $updated++;
                if (! $dryRun) {
                    DB::table('rate_plans')
                        ->where('organization_id', $organizationId)
                        ->where('id', $existing[$code])
                        ->update([
                            'name' => (string) $data['name'],
                            'meal_plan' => (string) $data['meal_plan'],
                            'is_active' => (bool) $data['is_active'],
                            'sort_order' => (int) $data['sort_order'],
                            'updated_at' => $now,
                        ]);
                }

                continue;
            }

            if (isset($seenInChunk[$code])) {
                $updated++;
            } else {
                $seenInChunk[$code] = true;
                $created++;
            }

            $toInsert[$code] = [
                'organization_id' => $organizationId,
                'property_id' => $propertyId,
                'code' => $code,
                'name' => (string) $data['name'],
                'description' => null,
                'meal_plan' => (string) $data['meal_plan'],
                'cancellation_policy_id' => null,
                'parent_rate_plan_id' => null,
                'derivation_type' => null,
                'derivation_value' => null,
                'is_active' => (bool) $data['is_active'],
                'sort_order' => (int) $data['sort_order'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! $dryRun && $toInsert !== []) {
            DB::table('rate_plans')->insert(array_values($toInsert));
        }

        return ['created' => $created, 'updated' => $updated, 'skipped' => 0, 'errors' => []];
    }

    /**
     * Chunked idempotent guest import keyed by normalized email (or E.164 phone).
     *
     * @param  list<array{row_number: int, data: array<string, mixed>}>  $rows
     * @return array{created: int, updated: int, skipped: int, errors: list<ImportRowError>}
     */
    private function importGuests(int $organizationId, array $rows, bool $dryRun): array
    {
        $emails = [];
        $phones = [];

        foreach ($rows as $item) {
            $emailNorm = GuestContactNormalizer::normalizeEmail($item['data']['email'] !== null ? (string) $item['data']['email'] : null);
            $phoneNorm = GuestContactNormalizer::normalizePhone($item['data']['phone'] !== null ? (string) $item['data']['phone'] : null);
            if ($emailNorm !== null) {
                $emails[$emailNorm] = true;
            }
            if ($phoneNorm !== null) {
                $phones[$phoneNorm] = true;
            }
        }

        /** @var array<string, int> $existingByEmail */
        $existingByEmail = [];
        /** @var array<string, int> $existingByPhone */
        $existingByPhone = [];

        if ($emails !== [] || $phones !== []) {
            $query = DB::table('guests')
                ->where('organization_id', $organizationId)
                ->whereNull('merged_into_id')
                ->whereNull('deleted_at')
                ->where(function ($q) use ($emails, $phones): void {
                    if ($emails !== []) {
                        $q->whereIn('email_normalized', array_keys($emails));
                    }
                    if ($phones !== []) {
                        $emails !== []
                            ? $q->orWhereIn('phone_e164', array_keys($phones))
                            : $q->whereIn('phone_e164', array_keys($phones));
                    }
                })
                ->select(['id', 'email_normalized', 'phone_e164'])
                ->get();

            foreach ($query as $row) {
                if ($row->email_normalized !== null) {
                    $existingByEmail[(string) $row->email_normalized] = (int) $row->id;
                }
                if ($row->phone_e164 !== null) {
                    $existingByPhone[(string) $row->phone_e164] = (int) $row->id;
                }
            }
        }

        $created = 0;
        $updated = 0;
        $now = UtcTimestamp::now();
        /** @var list<array<string, mixed>> $toInsert */
        $toInsert = [];
        /** @var array<string, int> $insertIndexByEmail */
        $insertIndexByEmail = [];
        /** @var array<string, int> $insertIndexByPhone */
        $insertIndexByPhone = [];

        foreach ($rows as $item) {
            $data = $item['data'];
            $email = $data['email'] !== null ? (string) $data['email'] : null;
            $phone = $data['phone'] !== null ? (string) $data['phone'] : null;
            $emailNorm = GuestContactNormalizer::normalizeEmail($email);
            $phoneNorm = GuestContactNormalizer::normalizePhone($phone);
            $country = GuestContactNormalizer::normalizeCountry($data['country'] !== null ? (string) $data['country'] : null);

            $existingId = ($emailNorm !== null ? ($existingByEmail[$emailNorm] ?? null) : null)
                ?? ($phoneNorm !== null ? ($existingByPhone[$phoneNorm] ?? null) : null);

            if ($existingId !== null) {
                $updated++;
                if (! $dryRun) {
                    DB::table('guests')
                        ->where('organization_id', $organizationId)
                        ->where('id', $existingId)
                        ->update([
                            'first_name' => (string) $data['first_name'],
                            'last_name' => (string) $data['last_name'],
                            'email' => $email,
                            'email_normalized' => $emailNorm,
                            'phone' => $phone,
                            'phone_e164' => $phoneNorm,
                            'country' => $country,
                            'language' => (string) $data['language'],
                            'updated_at' => $now,
                        ]);
                }

                continue;
            }

            $pendingIdx = ($emailNorm !== null ? ($insertIndexByEmail[$emailNorm] ?? null) : null)
                ?? ($phoneNorm !== null ? ($insertIndexByPhone[$phoneNorm] ?? null) : null);

            $record = [
                'organization_id' => $organizationId,
                'first_name' => (string) $data['first_name'],
                'last_name' => (string) $data['last_name'],
                'email' => $email,
                'email_normalized' => $emailNorm,
                'phone' => $phone,
                'phone_e164' => $phoneNorm,
                'country' => $country,
                'language' => (string) $data['language'],
                'notes' => null,
                'merged_into_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($pendingIdx !== null) {
                $updated++;
                $toInsert[$pendingIdx] = $record;
            } else {
                $created++;
                $idx = count($toInsert);
                $toInsert[] = $record;
                if ($emailNorm !== null) {
                    $insertIndexByEmail[$emailNorm] = $idx;
                }
                if ($phoneNorm !== null) {
                    $insertIndexByPhone[$phoneNorm] = $idx;
                }
            }
        }

        if (! $dryRun && $toInsert !== []) {
            DB::table('guests')->insert($toInsert);
        }

        return ['created' => $created, 'updated' => $updated, 'skipped' => 0, 'errors' => []];
    }

    /**
     * Transactional per-row reservation import strictly via ReservationService::create().
     * A bad row rolls back completely and never partially applies a reservation.
     *
     * @param  list<array{row_number: int, data: array<string, mixed>}>  $rows
     * @return array{created: int, updated: int, skipped: int, errors: list<ImportRowError>}
     */
    private function importReservations(
        int $organizationId,
        int $propertyId,
        array $rows,
        bool $dryRun,
        ?int $actorId,
    ): array {
        /** @var array<string, int> $roomTypesByCode */
        $roomTypesByCode = [];
        foreach (DB::table('room_types')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->whereNull('deleted_at')
            ->select(['id', 'code'])
            ->get() as $rt) {
            $roomTypesByCode[strtoupper((string) $rt->code)] = (int) $rt->id;
        }

        /** @var array<string, int> $ratePlansByCode */
        $ratePlansByCode = [];
        foreach (DB::table('rate_plans')
            ->where('organization_id', $organizationId)
            ->where('property_id', $propertyId)
            ->whereNull('deleted_at')
            ->select(['id', 'code'])
            ->get() as $rp) {
            $ratePlansByCode[strtoupper((string) $rp->code)] = (int) $rp->id;
        }

        $created = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $item) {
            $rowNumber = $item['row_number'];
            $data = $item['data'];
            $roomTypeCode = (string) $data['room_type_code'];
            $ratePlanCode = (string) $data['rate_plan_code'];

            $roomTypeId = $roomTypesByCode[$roomTypeCode] ?? null;
            if ($roomTypeId === null) {
                $errors[] = new ImportRowError($rowNumber, 'room_type_code', "Unknown room_type_code '{$roomTypeCode}'.");

                continue;
            }

            $ratePlanId = $ratePlansByCode[$ratePlanCode] ?? null;
            if ($ratePlanId === null) {
                $errors[] = new ImportRowError($rowNumber, 'rate_plan_code', "Unknown rate_plan_code '{$ratePlanCode}'.");

                continue;
            }

            $idempotencyKey = ImportIdempotencyKey::forReservation($propertyId, (string) $data['external_ref']);

            $alreadyImported = DB::table('inventory_holds')
                ->where('organization_id', $organizationId)
                ->where('idempotency_key', $idempotencyKey)
                ->whereNotNull('reservation_id')
                ->exists();

            if ($alreadyImported) {
                $skipped++;

                continue;
            }

            if ($dryRun) {
                try {
                    $quote = $this->inventory->quote(
                        propertyId: $propertyId,
                        roomTypeIds: [$roomTypeId],
                        checkInDate: (string) $data['arrival'],
                        checkOutDate: (string) $data['departure'],
                        adults: (int) $data['adults'],
                        children: (int) $data['children'],
                        ratePlanId: $ratePlanId,
                    );

                    $roomQuote = $quote->roomTypes[0] ?? null;
                    if ($roomQuote === null || ! $roomQuote->isAvailable) {
                        $errors[] = new ImportRowError(
                            $rowNumber,
                            'arrival',
                            'Room type is unavailable or restricted for the requested stay dates.',
                        );

                        continue;
                    }

                    $created++;
                } catch (Throwable $e) {
                    $errors[] = new ImportRowError($rowNumber, 'reservation', $e->getMessage());
                }

                continue;
            }

            try {
                DB::transaction(function () use (
                    $organizationId,
                    $propertyId,
                    $roomTypeId,
                    $ratePlanId,
                    $data,
                    $idempotencyKey,
                    $actorId,
                ): void {
                    $guestId = $this->resolveOrCreateGuestId($organizationId, $data, $actorId);

                    $this->reservations->create(
                        propertyId: $propertyId,
                        roomTypeId: $roomTypeId,
                        ratePlanId: $ratePlanId,
                        arrival: (string) $data['arrival'],
                        departure: (string) $data['departure'],
                        adults: (int) $data['adults'],
                        children: (int) $data['children'],
                        guestId: $guestId,
                        companionGuestIds: [],
                        idempotencyKey: $idempotencyKey,
                        userId: $actorId,
                    );
                });

                $created++;
            } catch (Throwable $e) {
                $errors[] = new ImportRowError($rowNumber, 'reservation', $e->getMessage());
            }
        }

        return ['created' => $created, 'updated' => 0, 'skipped' => $skipped, 'errors' => $errors];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveOrCreateGuestId(int $organizationId, array $data, ?int $actorId): int
    {
        $email = $data['guest_email'] !== null ? (string) $data['guest_email'] : null;
        $phone = $data['guest_phone'] !== null ? (string) $data['guest_phone'] : null;
        $emailNorm = GuestContactNormalizer::normalizeEmail($email);
        $phoneNorm = GuestContactNormalizer::normalizePhone($phone);

        if ($emailNorm !== null) {
            $existingId = DB::table('guests')
                ->where('organization_id', $organizationId)
                ->where('email_normalized', $emailNorm)
                ->whereNull('merged_into_id')
                ->whereNull('deleted_at')
                ->value('id');

            if ($existingId !== null) {
                return (int) $existingId;
            }
        }

        if ($phoneNorm !== null) {
            $existingId = DB::table('guests')
                ->where('organization_id', $organizationId)
                ->where('phone_e164', $phoneNorm)
                ->whereNull('merged_into_id')
                ->whereNull('deleted_at')
                ->value('id');

            if ($existingId !== null) {
                return (int) $existingId;
            }
        }

        $guest = $this->guests->create(
            firstName: (string) $data['guest_first_name'],
            lastName: (string) $data['guest_last_name'],
            email: $email,
            phone: $phone,
            country: null,
            language: 'en',
            notes: null,
            userId: $actorId,
        );

        return $guest->id;
    }
}
