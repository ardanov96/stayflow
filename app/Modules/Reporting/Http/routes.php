<?php

declare(strict_types=1);

use App\Modules\Reporting\Http\Controllers\ReportingController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/reporting')
    ->middleware(['web', 'auth', 'throttle:30,1', 'permission:reports.read'])
    ->group(function (): void {
        Route::get('/properties/{propertyId}/kpi', [ReportingController::class, 'kpi'])
            ->name('reporting.kpi');

        Route::get('/properties/{propertyId}/revenue', [ReportingController::class, 'revenue'])
            ->name('reporting.revenue');

        Route::get('/properties/{propertyId}/arrivals', [ReportingController::class, 'arrivals'])
            ->name('reporting.arrivals');

        Route::get('/properties/{propertyId}/departures', [ReportingController::class, 'departures'])
            ->name('reporting.departures');

        Route::get('/properties/{propertyId}/in-house', [ReportingController::class, 'inHouse'])
            ->name('reporting.in_house');

        Route::get('/properties/{propertyId}/cancellations', [ReportingController::class, 'cancellations'])
            ->name('reporting.cancellations');
    });
