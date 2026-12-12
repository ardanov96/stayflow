<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Guests\Contracts\GuestService;
use App\Modules\Guests\Domain\Events\GuestMerged;
use App\Modules\Guests\Domain\Exceptions\GuestMergeException;
use App\Modules\Guests\Domain\IdentityDocumentType;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Reservations\Contracts\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\FrozenClock;

/**
 * Guest profiles, encryption at rest, search, reservation linking, audit, and merge (task P2-07).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    FrozenClock::freeze();

    $this->org = Organization::factory()->create();
    $this->user = User::factory()->create();
    $this->context = app(OrganizationContext::class);
    $this->guests = app(GuestService::class);
    $this->inventory = app(InventoryService::class);
    $this->reservations = app(ReservationService::class);
});

it('stores sensitive guest notes and identity document numbers encrypted at rest and never exposes them to search', function (): void {
    $guest = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->create(
            firstName: 'Wayan',
            lastName: 'Sudarma',
            email: 'Wayan.Sudarma@Example.com',
            phone: '+62 812-3456-7890',
            country: 'id',
            language: 'id',
            notes: 'Severe peanut allergy — VIP repeat guest',
            userId: $this->user->id,
        ),
    );

    $doc = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->addIdentityDocument(
            guestId: $guest->id,
            type: IdentityDocumentType::Passport,
            number: 'X98765432',
            country: 'id',
            expiry: '2031-05-15',
            userId: $this->user->id,
        ),
    );

    // Raw DB values MUST be ciphertext, not plaintext.
    $rawNotes = (string) DB::table('guests')->where('id', $guest->id)->value('notes');
    $rawNumber = (string) DB::table('guest_identity_documents')->where('id', $doc->id)->value('number');

    expect($rawNotes)->not->toBe('Severe peanut allergy — VIP repeat guest')
        ->and($rawNotes)->not->toContain('peanut')
        ->and(Crypt::decryptString($rawNotes))->toBe('Severe peanut allergy — VIP repeat guest')
        ->and($rawNumber)->not->toBe('X98765432')
        ->and($rawNumber)->not->toContain('X98765432')
        ->and(Crypt::decryptString($rawNumber))->toBe('X98765432');

    // Encrypted fields must NEVER be matched by search.
    $bySecretNote = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->search('peanut'),
    );
    $byPassport = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->search('X98765432'),
    );

    expect($bySecretNote)->toBeEmpty()
        ->and($byPassport)->toBeEmpty();
});

it('records an audit entry without raw document numbers every time identity documents are viewed', function (): void {
    $guest = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->create(
            firstName: 'Made',
            lastName: 'Kencana',
            email: 'made@example.test',
        ),
    );

    $doc = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->addIdentityDocument(
            guestId: $guest->id,
            type: IdentityDocumentType::NationalId,
            number: '5171021234560001',
            country: 'ID',
            expiry: null,
            userId: $this->user->id,
        ),
    );

    $viewed = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->viewIdentityDocuments($guest->id, $this->user->id),
    );

    expect($viewed)->toHaveCount(1)
        ->and($viewed[0]->id)->toBe($doc->id)
        ->and($viewed[0]->number)->toBe('5171021234560001');

    $auditRow = DB::table('audit_logs')
        ->where('organization_id', $this->org->id)
        ->where('event', 'guest.identity_documents.viewed')
        ->where('subject_id', $guest->id)
        ->first();

    expect($auditRow)->not->toBeNull();

    // Verify no audit log row anywhere leaks the plaintext ID number.
    $auditPayloads = DB::table('audit_logs')
        ->where('organization_id', $this->org->id)
        ->get(['old_values', 'new_values', 'metadata'])
        ->map(static fn (object $row): string => implode(' ', [
            (string) ($row->old_values ?? ''),
            (string) ($row->new_values ?? ''),
            (string) ($row->metadata ?? ''),
        ]))
        ->implode(' ');

    expect($auditPayloads)->not->toContain('5171021234560001');
});

it('searches active guests by name, email, and phone within the tenant only', function (): void {
    $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        function (): void {
            $this->guests->create('Ayu', 'Lestari', 'Ayu.Lestari@Bali.test', '+62 811-2222-3333', 'ID', 'id');
            $this->guests->create('Budi', 'Santoso', 'budi@jakarta.test', '+62 813-9999-8888', 'ID', 'id');
        },
    );

    $otherOrg = Organization::factory()->create();
    $this->context->swap(
        TenantContext::forOrganization($otherOrg->id),
        fn () => $this->guests->create('Ayu', 'Lestari', 'ayu.lestari@bali.test', '+62 811-2222-3333', 'ID', 'id'),
    );

    $byFirst = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->search('ayu'),
    );
    $byFull = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->search('Ayu Lestari'),
    );
    $byEmail = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->search('BUDI@JAKARTA'),
    );
    $byPhone = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->search('811-2222'),
    );

    expect($byFirst)->toHaveCount(1)->and($byFirst[0]->firstName)->toBe('Ayu')
        ->and($byFull)->toHaveCount(1)->and($byFull[0]->lastName)->toBe('Lestari')
        ->and($byEmail)->toHaveCount(1)->and($byEmail[0]->firstName)->toBe('Budi')
        ->and($byPhone)->toHaveCount(1)->and($byPhone[0]->firstName)->toBe('Ayu');
});

it('links guests to reservations and merges duplicates preserving documents, missing fields, and reservation links', function (): void {
    Event::fake([GuestMerged::class]);

    $property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create(['organization_id' => $this->org->id]),
    );
    $roomType = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $property->id,
            'total_units' => 3,
            'base_occupancy' => 2,
        ]),
    );
    $ratePlan = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RatePlan::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $property->id,
        ]),
    );
    foreach (['2026-11-10', '2026-11-11'] as $date) {
        $this->context->swap(
            TenantContext::forOrganization($this->org->id),
            fn () => RatePrice::factory()->create([
                'organization_id' => $this->org->id,
                'property_id' => $property->id,
                'rate_plan_id' => $ratePlan->id,
                'room_type_id' => $roomType->id,
                'date' => $date,
                'base_price_minor' => 500_000,
                'currency' => 'IDR',
                'extra_adult_price_minor' => 0,
                'extra_child_price_minor' => 0,
            ]),
        );
    }
    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $property->id),
        fn () => $this->inventory->materializeDays($property->id, '2026-11-10', '2026-11-14'),
    );

    [$source, $target] = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn (): array => [
            $this->guests->create('Nyoman', 'Duplicate', 'nyoman.dup@example.test', '+628199990000', 'ID', 'id', 'Prefers high floor'),
            $this->guests->create('Nyoman', 'Primary', 'nyoman@example.test', null, null, 'en', null),
        ],
    );

    $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->addIdentityDocument($source->id, IdentityDocumentType::Passport, 'P11223344', 'ID', '2030-01-01'),
    );

    // Reservation 1: source is primary. Reservation 2: both source (companion) and target (primary) are linked.
    $res1 = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $property->id),
        fn () => $this->reservations->create(
            propertyId: $property->id,
            roomTypeId: $roomType->id,
            ratePlanId: $ratePlan->id,
            arrival: '2026-11-10',
            departure: '2026-11-12',
            adults: 2,
            children: 0,
            guestId: $source->id,
            idempotencyKey: 'guest-merge-res-1',
        ),
    );
    $res2 = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $property->id),
        fn () => $this->reservations->create(
            propertyId: $property->id,
            roomTypeId: $roomType->id,
            ratePlanId: $ratePlan->id,
            arrival: '2026-11-10',
            departure: '2026-11-12',
            adults: 2,
            children: 0,
            guestId: $target->id,
            idempotencyKey: 'guest-merge-res-2',
        ),
    );

    $linked = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->linkToReservation($source->id, $res2->id, 'companion', $this->user->id),
    );
    expect($linked)->toBe([$res1->id, $res2->id]);

    // Merge source -> target.
    $merge = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->merge($source->id, $target->id, $this->user->id),
    );

    expect($merge->survivor->id)->toBe($target->id)
        ->and($merge->survivor->email)->toBe('nyoman@example.test') // existing field kept
        ->and($merge->survivor->phone)->toBe('+628199990000')       // missing field backfilled
        ->and($merge->survivor->country)->toBe('ID')                 // missing field backfilled
        ->and($merge->survivor->notes)->toBe('Prefers high floor')   // missing note backfilled
        ->and($merge->documentsMoved)->toBe(1)
        ->and($merge->reservationsReassigned)->toBe(2);

    // Survivor now owns the moved document and both reservations.
    $survivorDocs = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->viewIdentityDocuments($target->id, $this->user->id),
    );
    $survivorResIds = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->reservationsFor($target->id),
    );

    expect($survivorDocs)->toHaveCount(1)
        ->and($survivorDocs[0]->number)->toBe('P11223344')
        ->and($survivorResIds)->toBe([$res1->id, $res2->id]);

    // Source is marked merged and excluded from search.
    $foundSource = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->find($source->id),
    );
    $searchResults = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->search('Nyoman'),
    );

    expect($foundSource?->mergedIntoId)->toBe($target->id)
        ->and($searchResults)->toHaveCount(1)
        ->and($searchResults[0]->id)->toBe($target->id);

    Event::assertDispatched(GuestMerged::class, fn (GuestMerged $e): bool => $e->sourceGuestId === $source->id && $e->targetGuestId === $target->id);

    // Merging into self or re-merging an already-merged guest is refused.
    expect(fn () => $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->merge($target->id, $target->id),
    ))->toThrow(GuestMergeException::class);

    expect(fn () => $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->guests->merge($source->id, $target->id),
    ))->toThrow(GuestMergeException::class);
});
