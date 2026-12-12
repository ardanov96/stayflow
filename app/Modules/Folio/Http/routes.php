<?php

declare(strict_types=1);

use App\Modules\Folio\Http\Controllers\InvoiceController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/folio')->middleware(['web', 'auth', 'throttle:60,1'])->group(function (): void {
    Route::post('/reservations/{reservationId}/invoices', [InvoiceController::class, 'store'])
        ->middleware('permission:folio.charge')
        ->name('folio.invoices.store');

    Route::get('/reservations/{reservationId}/invoices', [InvoiceController::class, 'indexForReservation'])
        ->middleware('permission:folio.read')
        ->name('folio.invoices.index');

    Route::get('/invoices/{id}', [InvoiceController::class, 'show'])
        ->middleware('permission:folio.read')
        ->name('folio.invoices.show');

    Route::get('/invoices/{id}/pdf', [InvoiceController::class, 'pdf'])
        ->middleware('permission:folio.read')
        ->name('folio.invoices.pdf');

    Route::post('/invoices/{id}/email', [InvoiceController::class, 'email'])
        ->middleware('permission:folio.read')
        ->name('folio.invoices.email');
});
