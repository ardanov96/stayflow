<?php

declare(strict_types=1);

use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ShellController;
use App\Modules\Platform\Http\Controllers\TenantTestController;
use App\Modules\Platform\Http\Middleware\EnsureTwoFactorIsConfirmed;
use App\Support\Date\StayDate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// P1-02 auth surface (login, 2FA, password reset, email
// verification). Guest / auth / signed groups are applied inside.
require __DIR__.'/auth.php';

// Public dashboard. Guests see the shell view; the ShellController
// is unauthenticated. For authenticated users the
// EnsureTwoFactorIsConfirmed middleware on the /app route below
// redirects to /two-factor/setup if the role requires 2FA and it
// isn't configured yet.
Route::get('/', [ShellController::class, 'dashboard'])->name('dashboard');
Route::get('/shell', [ShellController::class, 'dashboard'])->name('shell.dashboard');

// Protected dashboard. The 2FA gate fires here so unauthenticated
// guests are NOT bounced to /two-factor/setup (the auth middleware
// would have already redirected them to /login if they tried).
Route::middleware([EnsureTwoFactorIsConfirmed::class])
    ->get('/app', [ShellController::class, 'dashboard'])
    ->name('app.dashboard');

Route::post('/locale', [LocaleController::class, 'update'])
    ->name('locale.update');

// Test-only routes used by the P1-01 isolation suite and the local
// dev shell. Skipped in production so the routes are never exposed
// to a public ingress. The SetTenantContext middleware reads
// X-Organization-Id / X-Property-Id from the request; without those
// headers the routes return zero rows (the BelongsToTenant scope's
// defense-in-depth default).
if (! app()->environment('production')) {
    Route::prefix('_testing/tenant')->group(function (): void {
        Route::get('ping', [TenantTestController::class, 'ping'])->name('testing.tenant.ping');
        Route::get('properties', [TenantTestController::class, 'properties'])->name('testing.tenant.properties');
        Route::get('memberships', [TenantTestController::class, 'memberships'])->name('testing.tenant.memberships');
    });

    Route::prefix('_testing/rbac')->group(function (): void {
        Route::get('reservations', fn () => response()->json(['status' => 'ok']))
            ->middleware('permission:reservations.create')
            ->name('testing.rbac.reservations');

        Route::get('audit', fn () => response()->json(['status' => 'ok']))
            ->middleware('permission:audit.read')
            ->name('testing.rbac.audit');

        Route::get('folio-refund', fn () => response()->json(['status' => 'ok']))
            ->middleware('permission:folio.refund')
            ->name('testing.rbac.folio-refund');

        Route::get('housekeeping', fn () => response()->json(['status' => 'ok']))
            ->middleware('permission:housekeeping.manage')
            ->name('testing.rbac.housekeeping');

        Route::get('rates', fn () => response()->json(['status' => 'ok']))
            ->middleware('permission:rate_plans.manage')
            ->name('testing.rbac.rates');

        Route::get('promos', fn () => response()->json(['status' => 'ok']))
            ->middleware('permission:promos.manage')
            ->name('testing.rbac.promos');
    });

    // Deterministic 100-room x 60-day Tape Chart E2E harness (task P2-06, non-production only).
    Route::get('_testing/tape-chart', function () {
        $start = StayDate::fromString('2026-11-10');
        $dates = array_map(
            static fn (StayDate $d): string => $d->toString(),
            $start->range($start->plusDays(60)),
        );

        $rooms = [];

        for ($i = 1; $i <= 100; $i++) {
            $roomTypeId = $i <= 50 ? 1 : 2;
            $rooms[] = [
                'room_unit_id' => 100 + $i,
                'room_type_id' => $roomTypeId,
                'room_type_code' => $roomTypeId === 1 ? 'DLX' : 'VILLA',
                'room_type_name' => $roomTypeId === 1 ? 'Deluxe King' : 'Pool Villa',
                'number' => sprintf('%03d', 100 + $i),
                'floor' => (string) (intdiv($i - 1, 20) + 1),
                'status' => $i === 3 ? 'out_of_order' : ($i % 3 === 0 ? 'dirty' : 'inspected'),
                'occupancy_state' => $i === 1 ? 'occupied' : 'vacant',
            ];
        }

        return Inertia::render('TapeChart/Index', [
            'chart' => [
                'property_id' => 1,
                'property_name' => 'Stayflow Demo Resort',
                'currency' => 'IDR',
                'timezone' => 'Asia/Makassar',
                'business_date' => '2026-11-10',
                'start_date' => '2026-11-10',
                'end_date' => $dates[59],
                'dates' => $dates,
                'room_types' => [
                    ['id' => 1, 'code' => 'DLX', 'name' => 'Deluxe King', 'total_units' => 50],
                    ['id' => 2, 'code' => 'VILLA', 'name' => 'Pool Villa', 'total_units' => 50],
                ],
                'rate_plans' => [
                    ['id' => 1, 'code' => 'BAR', 'name' => 'Best Available Rate'],
                ],
                'rooms' => $rooms,
                'bookings' => [
                    [
                        'reservation_id' => 501,
                        'code' => 'SF-E2E-001',
                        'status' => 'confirmed',
                        'source' => 'pms',
                        'guest_id' => 1,
                        'guest_name' => 'Putu Wijaya',
                        'arrival' => '2026-11-10',
                        'departure' => '2026-11-12',
                        'adults' => 2,
                        'children' => 0,
                        'room_type_id' => 1,
                        'rate_plan_id' => 1,
                        'room_unit_id' => 101,
                        'total_minor' => 2_000_000,
                        'currency' => 'IDR',
                        'version' => 1,
                    ],
                ],
                'unassigned' => [],
                'guests' => [
                    ['id' => 1, 'name' => 'Putu Wijaya', 'email' => 'putu@example.com'],
                    ['id' => 2, 'name' => 'Maya Santoso', 'email' => 'maya@example.com'],
                ],
            ],
        ]);
    })->name('testing.tape-chart');
}
