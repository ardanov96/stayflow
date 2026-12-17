<?php

declare(strict_types=1);

use App\Modules\Reservations\Http\Controllers\ReservationController;
use App\Modules\Reservations\Http\Controllers\TapeChartController;
use App\Modules\Reservations\Http\Controllers\TapeChartPageController;
use Illuminate\Support\Facades\Route;

// Virtualized Tape Chart UI (P2-06)
Route::middleware(['web', 'auth', 'permission:reservations.read'])->group(function (): void {
    Route::get('/tape-chart', [TapeChartPageController::class, 'show'])
        ->name('reservations.tape-chart');
});

Route::prefix('api/reservations')->middleware(['web', 'auth'])->group(function (): void {
    Route::get('/properties/{propertyId}/tape-chart', [TapeChartController::class, 'show'])
        ->middleware(['permission:reservations.read', 'throttle:60,1'])
        ->name('reservations.api.tape-chart');
    Route::post('/', [ReservationController::class, 'store'])
        ->middleware('permission:reservations.create')
        ->name('reservations.store');

    Route::patch('/{id}', [ReservationController::class, 'update'])
        ->middleware('permission:reservations.update')
        ->name('reservations.update');

    // The guest arrives and leaves.
    Route::post('/{id}/check-in', [ReservationController::class, 'checkIn'])
        ->middleware('permission:reservations.check_in')
        ->name('reservations.check-in');

    Route::post('/{id}/check-out', [ReservationController::class, 'checkOut'])
        ->middleware('permission:reservations.check_out')
        ->name('reservations.check-out');

    // Cancellation and no-show.
    Route::post('/{id}/cancel', [ReservationController::class, 'cancel'])
        ->middleware(['permission:reservations.cancel', 'throttle:60,1'])
        ->name('reservations.cancel');

    Route::post('/{id}/no-show', [ReservationController::class, 'noShow'])
        ->middleware(['permission:reservations.cancel', 'throttle:60,1'])
        ->name('reservations.no-show');

    // The physical room of a reservation.
    Route::post('/{id}/room-units', [ReservationController::class, 'assignRoomUnit'])
        ->middleware('permission:reservations.update')
        ->name('reservations.room-units.assign');

    Route::post('/{id}/room-units/move', [ReservationController::class, 'moveRoomUnit'])
        ->middleware('permission:reservations.update')
        ->name('reservations.room-units.move');

    Route::delete('/{id}/room-units/{roomTypeId}', [ReservationController::class, 'unassignRoomUnit'])
        ->middleware('permission:reservations.update')
        ->name('reservations.room-units.unassign');

    Route::get('/{id}/room-units/suggestions', [ReservationController::class, 'suggestRoomUnits'])
        ->middleware('permission:reservations.read')
        ->name('reservations.room-units.suggestions');
});
