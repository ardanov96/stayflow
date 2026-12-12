<?php

declare(strict_types=1);

use App\Modules\Guests\Http\Controllers\GuestController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/guests')->middleware(['web', 'auth', 'throttle:60,1'])->group(function (): void {
    Route::get('/', [GuestController::class, 'index'])
        ->middleware('permission:guests.read')
        ->name('guests.index');

    Route::post('/', [GuestController::class, 'store'])
        ->middleware('permission:guests.write')
        ->name('guests.store');

    Route::get('/{id}', [GuestController::class, 'show'])
        ->middleware('permission:guests.read')
        ->name('guests.show');

    Route::patch('/{id}', [GuestController::class, 'update'])
        ->middleware('permission:guests.write')
        ->name('guests.update');

    Route::post('/{id}/identity-documents', [GuestController::class, 'storeIdentityDocument'])
        ->middleware('permission:guests.write')
        ->name('guests.identity-documents.store');

    Route::get('/{id}/identity-documents', [GuestController::class, 'viewIdentityDocuments'])
        ->middleware('permission:guests.read')
        ->name('guests.identity-documents.index');

    Route::post('/{id}/reservations', [GuestController::class, 'linkReservation'])
        ->middleware('permission:guests.write')
        ->name('guests.reservations.link');

    Route::post('/{id}/merge', [GuestController::class, 'merge'])
        ->middleware('permission:guests.write')
        ->name('guests.merge');
});
