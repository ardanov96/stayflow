<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Catalog\Infrastructure\Models\RoomUnit;
use App\Modules\Guests\Infrastructure\Models\Guest;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Membership;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Support\Date\StayDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FrozenClock;

/**
 * Tape Chart API, Inertia page, workflow (create/move/extend), RBAC, tenancy,
 * and 100-room x 60-day scale tests (task P2-06).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    FrozenClock::freeze();

    $this->org = Organization::factory()->create();
    $this->otherOrg = Organization::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Ubud Jungle Suites',
            'currency' => 'IDR',
            'timezone' => 'Asia/Makassar',
        ]),
    );

    $this->roomType = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'code' => 'DLX',
            'name' => 'Deluxe King',
            'total_units' => 3,
            'status' => 'active',
        ]),
    );

    $this->unit101 = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'number' => '101',
            'floor' => '1',
        ]),
    );

    $this->unit102 = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomUnit::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'number' => '102',
            'floor' => '1',
        ]),
    );

    $this->ratePlan = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RatePlan::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'code' => 'BAR',
            'name' => 'Best Available Rate',
            'is_active' => true,
        ]),
    );

    foreach (['2026-11-01', '2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05'] as $date) {
        $this->context->swap(
            TenantContext::forOrganization($this->org->id),
            fn () => RatePrice::factory()->create([
                'organization_id' => $this->org->id,
                'property_id' => $this->property->id,
                'rate_plan_id' => $this->ratePlan->id,
                'room_type_id' => $this->roomType->id,
                'date' => $date,
                'base_price_minor' => 500_000,
                'currency' => 'IDR',
            ]),
        );
    }

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => app(InventoryService::class)->materializeDays(
            propertyId: $this->property->id,
            startDate: '2026-11-01',
            endDate: '2026-11-10',
        ),
    );

    $this->guest = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Guest::query()->create([
            'organization_id' => $this->org->id,
            'first_name' => 'Putu',
            'last_name' => 'Wijaya',
            'email' => 'putu@example.com',
        ]),
    );

    $this->frontDesk = User::factory()->create();
    $this->housekeeping = User::factory()->create();
    $this->otherOwner = User::factory()->create();

    Membership::factory()->create([
        'user_id' => $this->frontDesk->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::FrontDesk,
    ]);
    Membership::factory()->create([
        'user_id' => $this->housekeeping->id,
        'organization_id' => $this->org->id,
        'property_id' => null,
        'role' => Role::Housekeeping,
    ]);
    Membership::factory()->create([
        'user_id' => $this->otherOwner->id,
        'organization_id' => $this->otherOrg->id,
        'property_id' => null,
        'role' => Role::Owner,
    ]);
});

it('forbids users without reservations.read from viewing the tape chart page or API', function (): void {
    $this->actingAs($this->housekeeping)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->get('/tape-chart?property_id='.$this->property->id)
        ->assertForbidden();

    $this->actingAs($this->housekeeping)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reservations/properties/'.$this->property->id.'/tape-chart?start_date=2026-11-01&end_date=2026-11-07')
        ->assertForbidden();
});

it('renders the Inertia Tape Chart page and executes create, assign, move, and extend end-to-end', function (): void {
    // 1. Inertia page renders with chart payload
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->get('/tape-chart?property_id='.$this->property->id.'&start_date=2026-11-01&end_date=2026-11-07')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('TapeChart/Index')
            ->where('chart.property_id', $this->property->id)
            ->has('chart.rooms', 2)
            ->has('chart.dates', 7)
            ->has('chart.guests', 1)
        );

    // 2. Quick-create reservation via API
    $createResponse = $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/reservations', [
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'rate_plan_id' => $this->ratePlan->id,
            'arrival' => '2026-11-01',
            'departure' => '2026-11-03',
            'adults' => 2,
            'children' => 0,
            'guest_id' => $this->guest->id,
            'idempotency_key' => 'tc-e2e-create-1',
        ])
        ->assertCreated();

    $reservationId = (int) $createResponse->json('id');

    // Before room assignment, booking sits in unassigned tray
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reservations/properties/'.$this->property->id.'/tape-chart?start_date=2026-11-01&end_date=2026-11-07')
        ->assertOk()
        ->assertJsonCount(0, 'bookings')
        ->assertJsonCount(1, 'unassigned')
        ->assertJsonPath('unassigned.0.guest_name', 'Putu Wijaya');

    // 3. Assign room 101
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/reservations/'.$reservationId.'/room-units', [
            'room_type_id' => $this->roomType->id,
            'room_unit_id' => $this->unit101->id,
        ])
        ->assertOk();

    // 4. Move room 101 -> 102
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/reservations/'.$reservationId.'/room-units/move', [
            'from_room_type_id' => $this->roomType->id,
            'to_room_type_id' => $this->roomType->id,
            'room_unit_id' => $this->unit102->id,
        ])
        ->assertOk();

    // 5. Extend stay by 1 night (2026-11-03 -> 2026-11-04) and re-assign room 102
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->patchJson('/api/reservations/'.$reservationId, [
            'arrival' => '2026-11-01',
            'departure' => '2026-11-04',
        ])
        ->assertOk()
        ->assertJsonPath('reservation.departure', '2026-11-04')
        ->assertJsonPath('reservation.total_minor', 1_500_000);

    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/reservations/'.$reservationId.'/room-units', [
            'room_type_id' => $this->roomType->id,
            'room_unit_id' => $this->unit102->id,
        ])
        ->assertOk();

    // Verify final Tape Chart state reflects move + extend
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reservations/properties/'.$this->property->id.'/tape-chart?start_date=2026-11-01&end_date=2026-11-07')
        ->assertOk()
        ->assertJsonCount(1, 'bookings')
        ->assertJsonCount(0, 'unassigned')
        ->assertJsonPath('bookings.0.room_unit_id', $this->unit102->id)
        ->assertJsonPath('bookings.0.departure', '2026-11-04');
});

it('returns clean 422 refusals on room conflicts and validates range & cross-tenant isolation', function (): void {
    // Oversized window (> 60 days) -> 422
    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reservations/properties/'.$this->property->id.'/tape-chart?start_date=2026-11-01&end_date=2027-01-15')
        ->assertUnprocessable();

    // Cross-tenant access -> 404
    $this->actingAs($this->otherOwner)
        ->withHeader('X-Organization-Id', (string) $this->otherOrg->id)
        ->getJson('/api/reservations/properties/'.$this->property->id.'/tape-chart?start_date=2026-11-01&end_date=2026-11-07')
        ->assertNotFound();

    // Create two bookings on same dates and verify double-assigning room 101 returns 422 (invariant 7)
    $r1 = $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/reservations', [
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'rate_plan_id' => $this->ratePlan->id,
            'arrival' => '2026-11-01',
            'departure' => '2026-11-03',
            'adults' => 2,
            'children' => 0,
            'guest_id' => $this->guest->id,
            'idempotency_key' => 'tc-conflict-1',
        ])
        ->assertCreated();

    $r2 = $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/reservations', [
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'rate_plan_id' => $this->ratePlan->id,
            'arrival' => '2026-11-01',
            'departure' => '2026-11-03',
            'adults' => 2,
            'children' => 0,
            'guest_id' => $this->guest->id,
            'idempotency_key' => 'tc-conflict-2',
        ])
        ->assertCreated();

    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/reservations/'.$r1->json('id').'/room-units', [
            'room_type_id' => $this->roomType->id,
            'room_unit_id' => $this->unit101->id,
        ])
        ->assertOk();

    $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->postJson('/api/reservations/'.$r2->json('id').'/room-units', [
            'room_type_id' => $this->roomType->id,
            'room_unit_id' => $this->unit101->id,
        ])
        ->assertUnprocessable();
});

it('loads a 100-room x 60-day tape chart cleanly within performance budget', function (): void {
    $now = '2026-11-01 10:00:00';

    // Seed 98 additional room units -> 100 total rooms
    $unitRows = [];
    for ($i = 3; $i <= 100; $i++) {
        $unitRows[] = [
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'number' => sprintf('%03d', 100 + $i),
            'floor' => (string) (intdiv($i - 1, 20) + 1),
            'bed_config' => 'king',
            'status' => 'clean',
            'occupancy_state' => 'vacant',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
    DB::table('room_units')->insert($unitRows);

    $allUnitIds = DB::table('room_units')
        ->where('organization_id', $this->org->id)
        ->where('property_id', $this->property->id)
        ->orderBy('id')
        ->pluck('id')
        ->all();

    // Seed 40 overlapping bookings spread across the 60-day window
    $start = StayDate::fromString('2026-11-01');
    for ($b = 0; $b < 40; $b++) {
        $arrival = $start->plusDays($b)->toString();
        $departure = $start->plusDays($b + 3)->toString();

        $resId = DB::table('reservations')->insertGetId([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'code' => sprintf('SF-SCALE-%03d', $b + 1),
            'status' => 'confirmed',
            'source' => 'pms',
            'guest_id' => $this->guest->id,
            'arrival' => $arrival,
            'departure' => $departure,
            'adults' => 2,
            'children' => 0,
            'total_minor' => 1_500_000,
            'currency' => 'IDR',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('reservation_rooms')->insert([
            'organization_id' => $this->org->id,
            'reservation_id' => $resId,
            'property_id' => $this->property->id,
            'room_type_id' => $this->roomType->id,
            'rate_plan_id' => $this->ratePlan->id,
            'room_unit_id' => (int) $allUnitIds[$b],
            'nights' => json_encode([]),
            'total_minor' => 1_500_000,
            'currency' => 'IDR',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    $end60 = $start->plusDays(59)->toString();
    $startedAt = microtime(true);

    $response = $this->actingAs($this->frontDesk)
        ->withHeader('X-Organization-Id', (string) $this->org->id)
        ->getJson('/api/reservations/properties/'.$this->property->id.'/tape-chart?start_date=2026-11-01&end_date='.$end60)
        ->assertOk();

    $elapsedMs = (microtime(true) - $startedAt) * 1000;

    $response->assertJsonCount(100, 'rooms')
        ->assertJsonCount(60, 'dates')
        ->assertJsonCount(40, 'bookings');

    expect($elapsedMs)->toBeLessThan(1500.0);
});
