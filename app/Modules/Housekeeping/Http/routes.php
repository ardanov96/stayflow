<?php

declare(strict_types=1);

use App\Modules\Housekeeping\Http\Controllers\HousekeepingBoardPageController;
use App\Modules\Housekeeping\Http\Controllers\HousekeepingController;
use Illuminate\Support\Facades\Route;

// Mobile-friendly Inertia Housekeeping Board (P2-12)
Route::middleware(['web', 'auth', 'permission:housekeeping.read'])->group(function (): void {
    Route::get('/housekeeping', [HousekeepingBoardPageController::class, 'show'])
        ->name('housekeeping.board');
});

// Housekeeping JSON API (P2-12)
Route::prefix('api/housekeeping')->middleware(['web', 'auth', 'throttle:60,1'])->group(function (): void {
    Route::get('/properties/{propertyId}/board', [HousekeepingController::class, 'board'])
        ->middleware('permission:housekeeping.read')
        ->name('housekeeping.api.board');

    Route::patch('/room-units/{roomUnitId}/status', [HousekeepingController::class, 'updateRoomStatus'])
        ->middleware('permission:housekeeping.manage')
        ->name('housekeeping.api.room_status.update');

    Route::get('/properties/{propertyId}/tasks', [HousekeepingController::class, 'listTasks'])
        ->middleware('permission:housekeeping.read')
        ->name('housekeeping.api.tasks.index');

    Route::post('/tasks', [HousekeepingController::class, 'createTask'])
        ->middleware('permission:housekeeping.manage')
        ->name('housekeeping.api.tasks.store');

    Route::patch('/tasks/{taskId}/assign', [HousekeepingController::class, 'assignTask'])
        ->middleware('permission:housekeeping.manage')
        ->name('housekeeping.api.tasks.assign');

    Route::patch('/tasks/{taskId}/status', [HousekeepingController::class, 'transitionTask'])
        ->middleware('permission:housekeeping.manage')
        ->name('housekeeping.api.tasks.transition');

    Route::post('/room-units/{roomUnitId}/out-of-order', [HousekeepingController::class, 'markOutOfOrder'])
        ->middleware('permission:housekeeping.manage')
        ->name('housekeeping.api.ooo.store');

    Route::delete('/out-of-order/{rangeId}', [HousekeepingController::class, 'releaseOutOfOrder'])
        ->middleware('permission:housekeeping.manage')
        ->name('housekeeping.api.ooo.release');
});
