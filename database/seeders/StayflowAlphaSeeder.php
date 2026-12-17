<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Catalog\Domain\Room\BedConfig;
use App\Modules\Catalog\Domain\Room\OccupancyState;
use App\Modules\Catalog\Domain\Room\RoomUnitStatus;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Catalog\Infrastructure\Models\RoomUnit;
use App\Modules\Catalog\Infrastructure\Models\TaxRule;
use App\Modules\Folio\Contracts\InvoiceService;
use App\Modules\Folio\Contracts\NightAuditService;
use App\Modules\Folio\Contracts\StaffPaymentService;
use App\Modules\Guests\Contracts\GuestService;
use App\Modules\Housekeeping\Contracts\HousekeepingService;
use App\Modules\Housekeeping\Domain\TaskPriority;
use App\Modules\Housekeeping\Domain\TaskType;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Membership;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Reservations\Contracts\ReservationService;
use App\Support\Date\PropertyClock;
use App\Support\Date\StayDate;
use App\Support\Money\TaxAppliesTo;
use App\Support\Money\TaxKind;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Realistic, idempotent PMS Alpha pilot dataset (task P2-17, Gate M2).
 *
 * Seeds a synthetic multi-property Bali hospitality organization through the
 * real domain services (`InventoryService`, `GuestService`, `ReservationService`,
 * `StaffPaymentService`, `InvoiceService`, `NightAuditService`, `HousekeepingService`)
 * so every invariant in `docs/DOMAIN_MODEL.md` §3 holds out of the box.
 *
 * Refuses to execute in `production` environments to protect live deployments.
 */
final class StayflowAlphaSeeder extends Seeder
{
    public const ORG_SLUG = 'stayflow-pilot';

    public const HOTEL_SLUG = 'canggu-palms';

    public const VILLAS_SLUG = 'ubud-villas';

    public const DEMO_PASSWORD = 'AlphaDemo!2026';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('StayflowAlphaSeeder must never run in production.');
        }

        $context = app(OrganizationContext::class);
        $clock = app(PropertyClock::class);
        $inventory = app(InventoryService::class);
        $guests = app(GuestService::class);
        $reservations = app(ReservationService::class);
        $payments = app(StaffPaymentService::class);
        $invoices = app(InvoiceService::class);
        $nightAudit = app(NightAuditService::class);
        $housekeeping = app(HousekeepingService::class);

        $org = Organization::query()->firstOrCreate(
            ['slug' => self::ORG_SLUG],
            [
                'name' => 'Stayflow Pilot Hospitality',
                'status' => 'active',
                'default_locale' => 'en',
            ],
        );

        $now = now();
        DB::table('subscriptions')->updateOrInsert(
            ['organization_id' => $org->id],
            [
                'plan' => 'pms',
                'status' => 'active',
                'gateway' => 'xendit',
                'current_period_ends_at' => $now->copy()->addYear(),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        $context->swap(
            TenantContext::forOrganization($org->id),
            function () use (
                $org,
                $context,
                $clock,
                $inventory,
                $guests,
                $reservations,
                $payments,
                $invoices,
                $nightAudit,
                $housekeeping,
            ): void {
                $staff = $this->seedStaff($org);
                $owner = $staff['owner'];
                $frontDesk = $staff['front_desk'];
                $housekeeper = $staff['housekeeping'];
                // Property 1: Boutique Hotel (12 physical rooms across 3 types)
                $hotel = Property::query()->firstOrCreate(
                    ['organization_id' => $org->id, 'slug' => self::HOTEL_SLUG],
                    [
                        'name' => 'Canggu Palms Boutique Hotel',
                        'timezone' => 'Asia/Makassar',
                        'currency' => 'IDR',
                        'check_in_time' => '14:00',
                        'check_out_time' => '12:00',
                        'status' => 'active',
                    ],
                );

                // Property 2: Villa Estate (6 physical villas across 2 types)
                $villas = Property::query()->firstOrCreate(
                    ['organization_id' => $org->id, 'slug' => self::VILLAS_SLUG],
                    [
                        'name' => 'Ubud Ricefield Villas',
                        'timezone' => 'Asia/Makassar',
                        'currency' => 'IDR',
                        'check_in_time' => '15:00',
                        'check_out_time' => '11:00',
                        'status' => 'active',
                    ],
                );

                $this->seedTaxRules($org->id, $hotel->id);
                $this->seedTaxRules($org->id, $villas->id);

                $hotelTypes = $this->seedHotelCatalog($org->id, $hotel->id);
                $villaTypes = $this->seedVillaCatalog($org->id, $villas->id);

                $today = $clock->businessDate($hotel->timezone);
                $yesterday = $today->minusDays(1);
                $windowEnd = $today->plusDays(59);

                $hotelPlans = $this->seedRatePlansAndPrices(
                    $org->id,
                    $hotel->id,
                    $hotelTypes['types'],
                    ['DLX' => 1_200_000, 'TWN' => 1_050_000, 'STE' => 2_400_000],
                    $yesterday->toString(),
                    $windowEnd->toString(),
                );

                $villaPlans = $this->seedRatePlansAndPrices(
                    $org->id,
                    $villas->id,
                    $villaTypes['types'],
                    ['V1B' => 3_200_000, 'V2B' => 5_500_000],
                    $yesterday->toString(),
                    $windowEnd->toString(),
                );

                // Materialize 60+ days of inventory via InventoryService
                $context->swap(
                    TenantContext::forOrganizationAndProperty($org->id, $hotel->id),
                    fn () => $inventory->materializeDays($hotel->id, $yesterday->toString(), $windowEnd->toString()),
                );
                $context->swap(
                    TenantContext::forOrganizationAndProperty($org->id, $villas->id),
                    fn () => $inventory->materializeDays($villas->id, $yesterday->toString(), $windowEnd->toString()),
                );

                // Synthetic fictional guests (no real PII)
                $guestList = $this->seedGuests($guests);

                // Hotel operational lifecycle (idempotent by deterministic keys & state checks)
                $context->swap(
                    TenantContext::forOrganizationAndProperty($org->id, $hotel->id),
                    function () use (
                        $hotel,
                        $hotelTypes,
                        $hotelPlans,
                        $guestList,
                        $today,
                        $yesterday,
                        $owner,
                        $frontDesk,
                        $housekeeper,
                        $reservations,
                        $payments,
                        $invoices,
                        $nightAudit,
                        $housekeeping,
                    ): void {
                        $dlx = $hotelTypes['types']['DLX'];
                        $twn = $hotelTypes['types']['TWN'];
                        $ste = $hotelTypes['types']['STE'];
                        $units = $hotelTypes['units'];
                        $bar = $hotelPlans['BAR'];

                        // Close yesterday via Night Audit (idempotent)
                        $nightAudit->run($hotel->id, $yesterday->toString(), $owner->id);

                        // Stay 1: Checked-out + settled + invoiced (leaves room 101 vacant & dirty)
                        $s1 = $reservations->create(
                            propertyId: $hotel->id,
                            roomTypeId: $dlx->id,
                            ratePlanId: $bar->id,
                            arrival: $today->toString(),
                            departure: $today->plusDays(1)->toString(),
                            adults: 2,
                            children: 0,
                            guestId: $guestList[0],
                            idempotencyKey: 'alpha-hotel-stay-1',
                            userId: $frontDesk->id,
                        );
                        if ($s1->status === 'confirmed') {
                            if ($s1->rooms[0]['room_unit_id'] === null) {
                                $reservations->assignRoomUnit($s1->id, $dlx->id, $units['101']->id, $frontDesk->id);
                            }
                            $reservations->checkIn($s1->id, $frontDesk->id);
                            $payments->recordPayment(
                                reservationId: $s1->id,
                                amountMinor: $s1->totalMinor,
                                method: 'bank_transfer',
                                idempotencyKey: 'alpha-pay-stay-1',
                                businessDate: $today->toString(),
                                reference: 'BCA-ALPHA-001',
                                userId: $frontDesk->id,
                            );
                            $reservations->checkOut($s1->id, false, null, $frontDesk->id);
                            if ($invoices->listForReservation($s1->id) === []) {
                                $invoices->issue(
                                    reservationId: $s1->id,
                                    locale: 'en',
                                    propertyName: $hotel->name,
                                    guestName: 'Ayu Lestari',
                                    userId: $frontDesk->id,
                                );
                            }
                        }

                        // Stay 2: In-house on room 102 with partial cash payment (open balance)
                        $s2 = $reservations->create(
                            propertyId: $hotel->id,
                            roomTypeId: $dlx->id,
                            ratePlanId: $bar->id,
                            arrival: $today->toString(),
                            departure: $today->plusDays(3)->toString(),
                            adults: 2,
                            children: 0,
                            guestId: $guestList[1],
                            idempotencyKey: 'alpha-hotel-stay-2',
                            userId: $frontDesk->id,
                        );
                        if ($s2->status === 'confirmed') {
                            if ($s2->rooms[0]['room_unit_id'] === null) {
                                $reservations->assignRoomUnit($s2->id, $dlx->id, $units['102']->id, $frontDesk->id);
                            }
                            $reservations->checkIn($s2->id, $frontDesk->id);
                            $payments->recordPayment(
                                reservationId: $s2->id,
                                amountMinor: 1_200_000,
                                method: 'cash',
                                idempotencyKey: 'alpha-pay-stay-2',
                                businessDate: $today->toString(),
                                reference: 'CASH-ALPHA-002',
                                userId: $frontDesk->id,
                            );
                        }

                        // Stay 3: In-house Ocean Suite 201, settled & invoiced (#2)
                        $s3 = $reservations->create(
                            propertyId: $hotel->id,
                            roomTypeId: $ste->id,
                            ratePlanId: $bar->id,
                            arrival: $today->toString(),
                            departure: $today->plusDays(2)->toString(),
                            adults: 2,
                            children: 1,
                            guestId: $guestList[2],
                            idempotencyKey: 'alpha-hotel-stay-3',
                            userId: $frontDesk->id,
                        );
                        if ($s3->status === 'confirmed') {
                            if ($s3->rooms[0]['room_unit_id'] === null) {
                                $reservations->assignRoomUnit($s3->id, $ste->id, $units['201']->id, $frontDesk->id);
                            }
                            $reservations->checkIn($s3->id, $frontDesk->id);
                            $payments->recordPayment(
                                reservationId: $s3->id,
                                amountMinor: $s3->totalMinor,
                                method: 'offline_card',
                                idempotencyKey: 'alpha-pay-stay-3',
                                businessDate: $today->toString(),
                                reference: 'EDC-ALPHA-003',
                                userId: $frontDesk->id,
                            );
                            if ($invoices->listForReservation($s3->id) === []) {
                                $invoices->issue(
                                    reservationId: $s3->id,
                                    locale: 'id',
                                    propertyName: $hotel->name,
                                    guestName: 'Raka Mahendra',
                                    userId: $frontDesk->id,
                                );
                            }
                        }

                        // Stay 4: Confirmed arriving today on room 103 with advance deposit
                        $s4 = $reservations->create(
                            propertyId: $hotel->id,
                            roomTypeId: $dlx->id,
                            ratePlanId: $bar->id,
                            arrival: $today->toString(),
                            departure: $today->plusDays(2)->toString(),
                            adults: 2,
                            children: 0,
                            guestId: $guestList[3],
                            idempotencyKey: 'alpha-hotel-stay-4',
                            userId: $frontDesk->id,
                        );
                        if ($s4->status === 'confirmed' && $s4->rooms[0]['room_unit_id'] === null) {
                            $reservations->assignRoomUnit($s4->id, $dlx->id, $units['103']->id, $frontDesk->id);
                            $payments->recordDeposit(
                                reservationId: $s4->id,
                                amountMinor: 600_000,
                                method: 'bank_transfer',
                                idempotencyKey: 'alpha-dep-stay-4',
                                businessDate: $today->toString(),
                                reference: 'DEP-ALPHA-004',
                                userId: $frontDesk->id,
                            );
                        }

                        // Stay 5: Confirmed unassigned arriving tomorrow (for Tape Chart Unassigned Tray)
                        $reservations->create(
                            propertyId: $hotel->id,
                            roomTypeId: $dlx->id,
                            ratePlanId: $bar->id,
                            arrival: $today->plusDays(1)->toString(),
                            departure: $today->plusDays(4)->toString(),
                            adults: 2,
                            children: 0,
                            guestId: $guestList[4],
                            idempotencyKey: 'alpha-hotel-stay-5',
                            userId: $frontDesk->id,
                        );

                        // Stay 6: Confirmed future stay on Garden Twin 107
                        $s6 = $reservations->create(
                            propertyId: $hotel->id,
                            roomTypeId: $twn->id,
                            ratePlanId: $bar->id,
                            arrival: $today->plusDays(2)->toString(),
                            departure: $today->plusDays(5)->toString(),
                            adults: 2,
                            children: 0,
                            guestId: $guestList[5],
                            idempotencyKey: 'alpha-hotel-stay-6',
                            userId: $frontDesk->id,
                        );
                        if ($s6->status === 'confirmed' && $s6->rooms[0]['room_unit_id'] === null) {
                            $reservations->assignRoomUnit($s6->id, $twn->id, $units['107']->id, $frontDesk->id);
                        }

                        // Stay 7: Cancelled stay (visible in Cancellations report)
                        $s7 = $reservations->create(
                            propertyId: $hotel->id,
                            roomTypeId: $twn->id,
                            ratePlanId: $bar->id,
                            arrival: $today->plusDays(3)->toString(),
                            departure: $today->plusDays(5)->toString(),
                            adults: 1,
                            children: 0,
                            guestId: $guestList[6],
                            idempotencyKey: 'alpha-hotel-stay-7',
                            userId: $frontDesk->id,
                        );
                        if ($s7->status === 'confirmed') {
                            $reservations->cancel(
                                reservationId: $s7->id,
                                reason: 'Alpha demo schedule change',
                                userId: $frontDesk->id,
                            );
                        }

                        // Housekeeping: OOO maintenance block on room 106 (idempotent check)
                        $board = $housekeeping->board($hotel->id);
                        $room106Board = null;

                        foreach ($board->rooms as $roomDto) {
                            if ($roomDto->roomUnitId === $units['106']->id) {
                                $room106Board = $roomDto;
                                break;
                            }
                        }

                        if ($room106Board !== null && $room106Board->outOfOrderRanges === []) {
                            $housekeeping->markOutOfOrder(
                                roomUnitId: $units['106']->id,
                                startDate: $today->toString(),
                                endDate: $today->plusDays(2)->toString(),
                                reason: 'AC compressor preventive maintenance',
                                actorId: $owner->id,
                            );
                        }

                        // Housekeeping tasks (idempotent check)
                        if ($housekeeping->listTasks($hotel->id, $today->toString()) === []) {
                            $housekeeping->createTask(
                                roomUnitId: $units['101']->id,
                                type: TaskType::CheckoutClean,
                                dueOn: $today->toString(),
                                priority: TaskPriority::High,
                                assignedTo: $housekeeper->id,
                                notes: 'Turnover after morning check-out',
                                actorId: $owner->id,
                            );
                            $housekeeping->createTask(
                                roomUnitId: $units['102']->id,
                                type: TaskType::StayoverClean,
                                dueOn: $today->toString(),
                                priority: TaskPriority::Normal,
                                assignedTo: $housekeeper->id,
                                notes: 'Mid-stay linen refresh',
                                actorId: $owner->id,
                            );
                        }
                    },
                );

                // Property 2: Villa estate bookings
                $context->swap(
                    TenantContext::forOrganizationAndProperty($org->id, $villas->id),
                    function () use ($villas, $villaTypes, $villaPlans, $guestList, $today, $frontDesk, $reservations): void {
                        $v1b = $villaTypes['types']['V1B'];
                        $units = $villaTypes['units'];
                        $bar = $villaPlans['BAR'];

                        $vStay = $reservations->create(
                            propertyId: $villas->id,
                            roomTypeId: $v1b->id,
                            ratePlanId: $bar->id,
                            arrival: $today->plusDays(1)->toString(),
                            departure: $today->plusDays(4)->toString(),
                            adults: 2,
                            children: 0,
                            guestId: $guestList[7],
                            idempotencyKey: 'alpha-villa-stay-1',
                            userId: $frontDesk->id,
                        );
                        if ($vStay->status === 'confirmed' && $vStay->rooms[0]['room_unit_id'] === null) {
                            $reservations->assignRoomUnit($vStay->id, $v1b->id, $units['V01']->id, $frontDesk->id);
                        }
                    },
                );
            },
        );
    }

    /**
     * @return array<string, User>
     */
    private function seedStaff(Organization $org): array
    {
        $definitions = [
            'owner' => ['name' => 'Alpha Owner', 'email' => 'owner@stayflow.example', 'role' => Role::Owner],
            'manager' => ['name' => 'Alpha Manager', 'email' => 'manager@stayflow.example', 'role' => Role::Manager],
            'front_desk' => ['name' => 'Alpha Front Desk', 'email' => 'frontdesk@stayflow.example', 'role' => Role::FrontDesk],
            'housekeeping' => ['name' => 'Alpha Housekeeping', 'email' => 'housekeeping@stayflow.example', 'role' => Role::Housekeeping],
            'revenue' => ['name' => 'Alpha Revenue', 'email' => 'revenue@stayflow.example', 'role' => Role::Revenue],
            'marketing' => ['name' => 'Alpha Marketing', 'email' => 'marketing@stayflow.example', 'role' => Role::Marketing],
        ];

        $users = [];

        foreach ($definitions as $key => $def) {
            $user = User::query()->firstOrCreate(
                ['email' => $def['email']],
                [
                    'name' => $def['name'],
                    'password' => Hash::make(self::DEMO_PASSWORD),
                    'email_verified_at' => now(),
                ],
            );

            Membership::query()->firstOrCreate(
                [
                    'user_id' => $user->id,
                    'organization_id' => $org->id,
                    'property_id' => null,
                ],
                [
                    'role' => $def['role'],
                ],
            );

            $users[$key] = $user;
        }

        return $users;
    }

    private function seedTaxRules(int $organizationId, int $propertyId): void
    {
        TaxRule::query()->firstOrCreate(
            ['organization_id' => $organizationId, 'property_id' => $propertyId, 'name' => 'Service Charge 10%'],
            [
                'kind' => TaxKind::ServiceCharge,
                'rate_bps' => 1000,
                'is_inclusive' => false,
                'applies_to' => TaxAppliesTo::All,
                'order' => 1,
                'is_active' => true,
            ],
        );

        TaxRule::query()->firstOrCreate(
            ['organization_id' => $organizationId, 'property_id' => $propertyId, 'name' => 'Government Tax 11%'],
            [
                'kind' => TaxKind::Tax,
                'rate_bps' => 1100,
                'is_inclusive' => false,
                'applies_to' => TaxAppliesTo::All,
                'order' => 2,
                'is_active' => true,
            ],
        );
    }

    /**
     * @return array{types: array<string, RoomType>, units: array<int|string, RoomUnit>}
     */
    private function seedHotelCatalog(int $organizationId, int $propertyId): array
    {
        $specs = [
            'DLX' => [
                'name' => 'Deluxe King',
                'base_occupancy' => 2,
                'max_adults' => 3,
                'max_children' => 1,
                'bed' => BedConfig::King,
                'units' => ['101', '102', '103', '104', '105', '106'],
                'floor' => '1',
            ],
            'TWN' => [
                'name' => 'Garden Twin',
                'base_occupancy' => 2,
                'max_adults' => 2,
                'max_children' => 1,
                'bed' => BedConfig::Twin,
                'units' => ['107', '108', '109', '110'],
                'floor' => '1',
            ],
            'STE' => [
                'name' => 'Ocean Suite',
                'base_occupancy' => 2,
                'max_adults' => 4,
                'max_children' => 2,
                'bed' => BedConfig::King,
                'units' => ['201', '202'],
                'floor' => '2',
            ],
        ];

        return $this->seedCatalogSpec($organizationId, $propertyId, $specs);
    }

    /**
     * @return array{types: array<string, RoomType>, units: array<int|string, RoomUnit>}
     */
    private function seedVillaCatalog(int $organizationId, int $propertyId): array
    {
        $specs = [
            'V1B' => [
                'name' => 'One-Bedroom Pool Villa',
                'base_occupancy' => 2,
                'max_adults' => 3,
                'max_children' => 1,
                'bed' => BedConfig::King,
                'units' => ['V01', 'V02', 'V03', 'V04'],
                'floor' => 'G',
            ],
            'V2B' => [
                'name' => 'Two-Bedroom Estate Villa',
                'base_occupancy' => 4,
                'max_adults' => 6,
                'max_children' => 2,
                'bed' => BedConfig::KingTwin,
                'units' => ['V05', 'V06'],
                'floor' => 'G',
            ],
        ];

        return $this->seedCatalogSpec($organizationId, $propertyId, $specs);
    }

    /**
     * @param  array<string, array{name: string, base_occupancy: int, max_adults: int, max_children: int, bed: BedConfig, units: list<string>, floor: string}>  $specs
     * @return array{types: array<string, RoomType>, units: array<int|string, RoomUnit>}
     */
    private function seedCatalogSpec(int $organizationId, int $propertyId, array $specs): array
    {
        $types = [];
        $units = [];

        foreach ($specs as $code => $spec) {
            $rt = RoomType::query()->firstOrCreate(
                ['property_id' => $propertyId, 'code' => $code],
                [
                    'organization_id' => $organizationId,
                    'name' => $spec['name'],
                    'base_occupancy' => $spec['base_occupancy'],
                    'max_adults' => $spec['max_adults'],
                    'max_children' => $spec['max_children'],
                    'total_units' => count($spec['units']),
                    'status' => 'active',
                ],
            );

            $types[$code] = $rt;

            foreach ($spec['units'] as $number) {
                $units[$number] = RoomUnit::query()->firstOrCreate(
                    ['property_id' => $propertyId, 'number' => $number],
                    [
                        'organization_id' => $organizationId,
                        'room_type_id' => $rt->id,
                        'floor' => $spec['floor'],
                        'bed_config' => $spec['bed'],
                        'status' => RoomUnitStatus::Inspected,
                        'occupancy_state' => OccupancyState::Vacant,
                        'is_active' => true,
                    ],
                );
            }
        }

        return ['types' => $types, 'units' => $units];
    }

    /**
     * @param  array<string, RoomType>  $types
     * @param  array<string, int>  $basePricesMinor
     * @return array<string, RatePlan>
     */
    private function seedRatePlansAndPrices(
        int $organizationId,
        int $propertyId,
        array $types,
        array $basePricesMinor,
        string $startDate,
        string $endDate,
    ): array {
        $bar = RatePlan::query()->firstOrCreate(
            ['property_id' => $propertyId, 'code' => 'BAR'],
            [
                'organization_id' => $organizationId,
                'name' => 'Best Available Rate',
                'meal_plan' => 'breakfast',
                'is_active' => true,
                'sort_order' => 1,
            ],
        );

        $earlyBird = RatePlan::query()->firstOrCreate(
            ['property_id' => $propertyId, 'code' => 'EB10'],
            [
                'organization_id' => $organizationId,
                'name' => 'Early Bird 10% Off',
                'meal_plan' => 'breakfast',
                'parent_rate_plan_id' => $bar->id,
                'derivation_type' => 'percentage',
                'derivation_value' => -10,
                'is_active' => true,
                'sort_order' => 2,
            ],
        );

        $start = StayDate::fromString($startDate);
        $end = StayDate::fromString($endDate)->plusDays(1);
        $dates = $start->range($end);

        foreach ($types as $code => $roomType) {
            $basePrice = $basePricesMinor[$code] ?? 1_000_000;

            foreach ($dates as $date) {
                RatePrice::query()->firstOrCreate(
                    [
                        'rate_plan_id' => $bar->id,
                        'room_type_id' => $roomType->id,
                        'date' => $date->toString(),
                    ],
                    [
                        'organization_id' => $organizationId,
                        'property_id' => $propertyId,
                        'base_price_minor' => $basePrice,
                        'currency' => 'IDR',
                        'extra_adult_price_minor' => 250_000,
                        'extra_child_price_minor' => 125_000,
                    ],
                );
            }
        }

        return ['BAR' => $bar, 'EB10' => $earlyBird];
    }

    /**
     * @return list<int>
     */
    private function seedGuests(GuestService $guests): array
    {
        $fixtures = [
            ['Ayu', 'Lestari', 'ayu.lestari@example.test', '+628110000101', 'ID', 'id'],
            ['Kadek', 'Surya', 'kadek.surya@example.test', '+628110000102', 'ID', 'id'],
            ['Raka', 'Mahendra', 'raka.mahendra@example.test', '+628110000103', 'ID', 'id'],
            ['Claire', 'Bennett', 'claire.bennett@example.test', '+61400000104', 'AU', 'en'],
            ['Wei', 'Lin', 'wei.lin@example.test', '+6581000105', 'SG', 'zh'],
            ['Hana', 'Tanaka', 'hana.tanaka@example.test', '+81900000106', 'JP', 'en'],
            ['Lucas', 'Meyer', 'lucas.meyer@example.test', '+49150000107', 'DE', 'en'],
            ['Nadia', 'Putri', 'nadia.putri@example.test', '+628110000108', 'ID', 'id'],
        ];

        $ids = [];

        foreach ($fixtures as [$first, $last, $email, $phone, $country, $lang]) {
            $existing = $guests->search($email, 1);

            if ($existing !== []) {
                $ids[] = $existing[0]->id;

                continue;
            }

            $created = $guests->create(
                firstName: $first,
                lastName: $last,
                email: $email,
                phone: $phone,
                country: $country,
                language: $lang,
            );

            $ids[] = $created->id;
        }

        return $ids;
    }
}
