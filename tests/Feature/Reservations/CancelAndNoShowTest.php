<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Domain\Policy\PolicyType;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\PropertyPolicy;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Catalog\Infrastructure\Models\RoomUnit;
use App\Modules\Folio\Contracts\FolioService;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Reservations\Contracts\ReservationRepository;
use App\Modules\Reservations\Contracts\ReservationService;
use App\Modules\Reservations\Domain\Exceptions\InvalidReservationTransition;
use App\Modules\Reservations\Domain\Reservation;
use App\Modules\Reservations\Domain\ReservationRoom;
use App\Modules\Reservations\Domain\ReservationSource;
use App\Modules\Reservations\Infrastructure\Notifications\ReservationCancelledMail;
use App\Modules\Reservations\Infrastructure\Notifications\ReservationNoShowMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FrozenClock;

/**
 * Cancellation and no-show flows (task P2-04).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    FrozenClock::freeze();

    $this->org = Organization::factory()->create();
    $this->user = User::factory()->create();
    $this->context = app(OrganizationContext::class);
    $this->inventory = app(InventoryService::class);
    $this->reservations = app(ReservationService::class);
    $this->folios = app(FolioService::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Villa Ubud',
            'timezone' => 'Asia/Makassar',
            'check_in_time' => '14:00',
            'check_out_time' => '11:00',
        ]),
    );

    $this->roomType = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'total_units' => 2,
            'base_occupancy' => 2,
        ]),
    );

    $this->unit = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'number' => '101',
        ]),
    );

    $this->flexiblePolicy = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => PropertyPolicy::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'type' => PolicyType::Cancellation,
            'title' => 'Flexible 48h',
            'structured_terms' => [
                'free_cancellation_hours' => 48,
                'penalty_percent' => 100,
                'no_show_penalty_type' => 'nights',
                'no_show_penalty_nights' => 1,
            ],
            'is_active' => true,
        ]),
    );

    $this->ratePlan = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RatePlan::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'code' => 'FLEX',
            'name' => 'Flexible Rate',
            'cancellation_policy_id' => $this->flexiblePolicy->id,
        ]),
    );

    foreach ([
        '2026-11-10' => 500_000,
        '2026-11-11' => 600_000,
    ] as $date => $price) {
        $this->context->swap(
            TenantContext::forOrganization($this->org->id),
            fn () => RatePrice::factory()->create([
                'organization_id' => $this->org->id,
                'property_id' => $this->property->id,
                'rate_plan_id' => $this->ratePlan->id,
                'room_type_id' => $this->roomType->id,
                'date' => $date,
                'base_price_minor' => $price,
                'currency' => 'IDR',
                'extra_adult_price_minor' => 0,
                'extra_child_price_minor' => 0,
            ]),
        );
    }

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->inventory->materializeDays(
            propertyId: $this->property->id,
            startDate: '2026-11-10',
            endDate: '2026-11-14',
        ),
    );
});

function createConfirmedStay(object $test, ?int $ratePlanId = null, string $key = 'cancel-stay-key', bool $assignUnit = true): mixed
{
    $reservation = $test->context->swap(
        TenantContext::forOrganizationAndProperty($test->org->id, $test->property->id),
        fn () => $test->reservations->create(
            propertyId: $test->property->id,
            roomTypeId: $test->roomType->id,
            ratePlanId: $ratePlanId ?? $test->ratePlan->id,
            arrival: '2026-11-10',
            departure: '2026-11-12',
            adults: 2,
            children: 0,
            guestId: 7,
            idempotencyKey: $key,
        ),
    );

    if ($assignUnit) {
        $test->context->swap(
            TenantContext::forOrganizationAndProperty($test->org->id, $test->property->id),
            fn () => $test->reservations->assignRoomUnit(
                reservationId: $reservation->id,
                roomTypeId: $test->roomType->id,
                roomUnitId: $test->unit->id,
            ),
        );
    }

    return $reservation;
}

it('cancels free of charge inside the free-cancellation window and releases inventory and room nights', function (): void {
    $reservation = createConfirmedStay($this);

    $outcome = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->cancel(
            reservationId: $reservation->id,
            reason: 'Guest changed travel dates',
            at: new DateTimeImmutable('2026-11-07T10:00:00+08:00'),
            userId: $this->user->id,
        ),
    );

    expect($outcome->reservation->status)->toBe('cancelled')
        ->and($outcome->feeMinor)->toBe(0)
        ->and($outcome->alreadyProcessed)->toBeFalse()
        ->and($outcome->nightsReleased)->toBe(2);

    // Sold units are back to 0 on both nights.
    $availability = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->inventory->getAvailability($this->property->id, $this->roomType->id, '2026-11-10', '2026-11-11'),
    );

    foreach ($availability as $day) {
        expect($day->soldUnits)->toBe(0)
            ->and($day->availableUnits)->toBe(2);
    }

    // Physical room nights are released (invariant 7).
    $bookedNights = DB::table('reservation_room_nights')
        ->where('reservation_id', $reservation->id)
        ->count();

    expect($bookedNights)->toBe(0);

    // Zero fee means no folio charge posted.
    $folioCount = DB::table('folios')->where('reservation_id', $reservation->id)->count();
    expect($folioCount)->toBe(0);

    // Audit log recorded.
    $audit = DB::table('audit_logs')
        ->where('organization_id', $this->org->id)
        ->where('event', 'reservation.cancelled')
        ->first();

    expect($audit)->not->toBeNull();
});

it('posts the policy cancellation fee to the folio when cancelled after the cutoff', function (): void {
    $reservation = createConfirmedStay($this);

    // 2026-11-09 10:00+08:00 is 28 hours before check-in (< 48h cutoff) -> 100% of 1,100,000.
    $outcome = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->cancel(
            reservationId: $reservation->id,
            reason: 'Late cancellation',
            at: new DateTimeImmutable('2026-11-09T10:00:00+08:00'),
            userId: $this->user->id,
        ),
    );

    expect($outcome->reservation->status)->toBe('cancelled')
        ->and($outcome->feeMinor)->toBe(1_100_000)
        ->and($outcome->currency)->toBe('IDR');

    $balance = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->folios->balance($reservation->id),
    );

    $entries = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->folios->entries($reservation->id),
    );

    expect($balance)->toBe(1_100_000)
        ->and($entries)->toHaveCount(1)
        ->and($entries[0]['source'])->toBe('cancellation_fee')
        ->and($entries[0]['business_date'])->toBe('2026-11-09');
});

it('is idempotent when cancelling the same reservation twice', function (): void {
    Queue::fake();

    $reservation = createConfirmedStay($this);

    $first = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->cancel(
            reservationId: $reservation->id,
            reason: 'Late cancellation',
            at: new DateTimeImmutable('2026-11-09T10:00:00+08:00'),
            notifyEmail: 'guest@example.test',
            notifyLocale: 'id',
            userId: $this->user->id,
        ),
    );

    $second = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->cancel(
            reservationId: $reservation->id,
            reason: 'Duplicate click',
            at: new DateTimeImmutable('2026-11-09T10:05:00+08:00'),
            notifyEmail: 'guest@example.test',
            notifyLocale: 'id',
            userId: $this->user->id,
        ),
    );

    expect($first->alreadyProcessed)->toBeFalse()
        ->and($first->feeMinor)->toBe(1_100_000)
        ->and($first->notificationSent)->toBeTrue()
        ->and($second->alreadyProcessed)->toBeTrue()
        ->and($second->feeMinor)->toBe(1_100_000)
        ->and($second->nightsReleased)->toBe(0)
        ->and($second->notificationSent)->toBeFalse()
        ->and($second->reservation->version)->toBe($first->reservation->version);

    // Folio charged once, never twice.
    $balance = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->folios->balance($reservation->id),
    );
    expect($balance)->toBe(1_100_000);

    // Sold units released once (never negative).
    $availability = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->inventory->getAvailability($this->property->id, $this->roomType->id, '2026-11-10', '2026-11-11'),
    );
    foreach ($availability as $day) {
        expect($day->soldUnits)->toBe(0);
    }

    // Notification queued exactly once.
    Queue::assertPushed(SendQueuedMailable::class, 1);
});

it('releases held units with zero fee when cancelling a pending_payment reservation', function (): void {
    $hold = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->inventory->hold(
            propertyId: $this->property->id,
            roomTypeId: $this->roomType->id,
            checkIn: '2026-11-10',
            checkOut: '2026-11-12',
            units: 1,
            idempotencyKey: 'pending-payment-hold',
            ttlSeconds: 900,
        ),
    );

    $repository = app(ReservationRepository::class);
    $pending = Reservation::pendingPayment(
        organizationId: $this->org->id,
        propertyId: $this->property->id,
        code: 'RSV-20261031-9001',
        source: ReservationSource::direct(),
        channelRef: null,
        guestId: 7,
        arrival: '2026-11-10',
        departure: '2026-11-12',
        adults: 2,
        children: 0,
        totalMinor: 1_100_000,
        currency: 'IDR',
        rooms: [new ReservationRoom(
            roomTypeId: $this->roomType->id,
            ratePlanId: $this->ratePlan->id,
            roomUnitId: null,
            nights: [
                ['date' => '2026-11-10', 'price_minor' => 500_000],
                ['date' => '2026-11-11', 'price_minor' => 600_000],
            ],
        )],
    );
    $pending->attachHold($hold->id);
    $repository->save($pending);
    $repository->saveRooms($pending);

    $outcome = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->cancel(
            reservationId: (int) $pending->id(),
            reason: 'Guest abandoned checkout',
            at: new DateTimeImmutable('2026-11-09T10:00:00+08:00'),
        ),
    );

    expect($outcome->reservation->status)->toBe('cancelled')
        ->and($outcome->feeMinor)->toBe(0)
        ->and($outcome->nightsReleased)->toBe(2);

    $availability = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->inventory->getAvailability($this->property->id, $this->roomType->id, '2026-11-10', '2026-11-11'),
    );

    foreach ($availability as $day) {
        expect($day->heldUnits)->toBe(0)
            ->and($day->soldUnits)->toBe(0)
            ->and($day->availableUnits)->toBe(2);
    }
});

it('marks a confirmed reservation as no-show, posts the no-show fee, releases inventory, and is idempotent', function (): void {
    Queue::fake();

    $reservation = createConfirmedStay($this);

    // Policy declares no_show_penalty_type = nights, no_show_penalty_nights = 1 -> 500,000 (first night).
    $first = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->markNoShow(
            reservationId: $reservation->id,
            reason: 'Guest did not arrive by midnight',
            at: new DateTimeImmutable('2026-11-11T00:05:00+08:00'),
            notifyEmail: 'guest@example.test',
            notifyLocale: 'en',
            userId: $this->user->id,
        ),
    );

    expect($first->reservation->status)->toBe('no_show')
        ->and($first->feeMinor)->toBe(500_000)
        ->and($first->alreadyProcessed)->toBeFalse()
        ->and($first->nightsReleased)->toBe(2)
        ->and($first->notificationSent)->toBeTrue();

    // Sold units and physical room nights are returned.
    $availability = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->inventory->getAvailability($this->property->id, $this->roomType->id, '2026-11-10', '2026-11-11'),
    );
    foreach ($availability as $day) {
        expect($day->soldUnits)->toBe(0)
            ->and($day->availableUnits)->toBe(2);
    }

    expect(DB::table('reservation_room_nights')->where('reservation_id', $reservation->id)->count())->toBe(0);

    // Folio charged 500,000 with source `no_show_fee`.
    $entries = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->folios->entries($reservation->id),
    );

    expect($entries)->toHaveCount(1)
        ->and($entries[0]['amount_minor'])->toBe(500_000)
        ->and($entries[0]['source'])->toBe('no_show_fee')
        ->and($entries[0]['business_date'])->toBe('2026-11-11');

    // Replay is idempotent.
    $second = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->markNoShow(
            reservationId: $reservation->id,
            at: new DateTimeImmutable('2026-11-11T00:10:00+08:00'),
            notifyEmail: 'guest@example.test',
            notifyLocale: 'en',
        ),
    );

    expect($second->alreadyProcessed)->toBeTrue()
        ->and($second->feeMinor)->toBe(500_000)
        ->and($second->nightsReleased)->toBe(0)
        ->and($second->notificationSent)->toBeFalse();

    Queue::assertPushed(SendQueuedMailable::class, 1);

    $audit = DB::table('audit_logs')
        ->where('organization_id', $this->org->id)
        ->where('event', 'reservation.no_show')
        ->first();

    expect($audit)->not->toBeNull();
});

it('refuses cancelling a checked-in reservation and refuses marking a cancelled reservation as no-show', function (): void {
    $checkedIn = createConfirmedStay($this, key: 'checked-in-stay');

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->checkIn($checkedIn->id),
    );

    expect(fn () => $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->cancel($checkedIn->id),
    ))->toThrow(InvalidReservationTransition::class);

    $cancelled = createConfirmedStay($this, key: 'cancelled-stay', assignUnit: false);

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->cancel($cancelled->id),
    );

    expect(fn () => $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->reservations->markNoShow($cancelled->id),
    ))->toThrow(InvalidReservationTransition::class);
});

it('renders cancellation and no-show mailables in every supported locale', function (string $locale): void {
    $cancelledMail = new ReservationCancelledMail(
        reservationCode: 'RSV-20261101-0001',
        propertyName: 'Villa Ubud',
        arrival: '2026-11-10',
        departure: '2026-11-12',
        feeMinor: 500_000,
        currency: 'IDR',
        reason: 'Flight delayed',
    );
    $cancelledMail->locale($locale);
    $cancelledHtml = $cancelledMail->render();

    expect($cancelledHtml)->toContain('RSV-20261101-0001')
        ->and($cancelledHtml)->toContain('Villa Ubud')
        ->and($cancelledHtml)->toContain('Flight delayed')
        ->and($cancelledHtml)->toContain(trans('email.signature', [], $locale));

    $noShowMail = new ReservationNoShowMail(
        reservationCode: 'RSV-20261101-0002',
        propertyName: 'Villa Ubud',
        arrival: '2026-11-10',
        departure: '2026-11-12',
        feeMinor: 500_000,
        currency: 'IDR',
    );
    $noShowMail->locale($locale);
    $noShowHtml = $noShowMail->render();

    expect($noShowHtml)->toContain('RSV-20261101-0002')
        ->and($noShowHtml)->toContain('Villa Ubud')
        ->and($noShowHtml)->toContain(trans('email.signature', [], $locale));
})->with(['en', 'id', 'zh']);
