<?php

declare(strict_types=1);

use App\Modules\Folio\Http\Controllers\InvoiceController;
use App\Modules\Folio\Http\Controllers\NightAuditController;
use App\Modules\Folio\Http\Controllers\StaffPaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/folio')->middleware(['web', 'auth', 'throttle:60,1'])->group(function (): void {
    // Invoices (P2-10)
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

    // Staff-recorded payments, deposits, and refunds (P2-11)
    Route::get('/reservations/{reservationId}/payments', [StaffPaymentController::class, 'indexForReservation'])
        ->middleware('permission:folio.read')
        ->name('folio.payments.index');

    Route::post('/reservations/{reservationId}/payments', [StaffPaymentController::class, 'recordPayment'])
        ->middleware('permission:folio.charge')
        ->name('folio.payments.store');

    Route::post('/reservations/{reservationId}/deposits', [StaffPaymentController::class, 'recordDeposit'])
        ->middleware('permission:folio.charge')
        ->name('folio.deposits.store');

    Route::post('/reservations/{reservationId}/refund-requests', [StaffPaymentController::class, 'requestRefund'])
        ->middleware('permission:folio.charge')
        ->name('folio.refunds.request');

    Route::post('/reservations/{reservationId}/refunds', [StaffPaymentController::class, 'issueRefund'])
        ->middleware(['permission:folio.refund', 'permission:payments.refund'])
        ->name('folio.refunds.issue');

    Route::get('/payments/{id}', [StaffPaymentController::class, 'show'])
        ->middleware('permission:folio.read')
        ->name('folio.payments.show');

    Route::post('/payments/{id}/approve', [StaffPaymentController::class, 'approveRefund'])
        ->middleware(['permission:folio.refund', 'permission:payments.refund'])
        ->name('folio.refunds.approve');

    Route::post('/payments/{id}/reject', [StaffPaymentController::class, 'rejectRefund'])
        ->middleware(['permission:folio.refund', 'permission:payments.refund'])
        ->name('folio.refunds.reject');

    // Night audit and business date close (P2-13)
    Route::post('/properties/{propertyId}/night-audit', [NightAuditController::class, 'run'])
        ->middleware('permission:folio.charge')
        ->name('folio.night_audit.run');

    Route::get('/properties/{propertyId}/night-audit', [NightAuditController::class, 'index'])
        ->middleware('permission:folio.read')
        ->name('folio.night_audit.index');

    Route::get('/properties/{propertyId}/night-audit/{date}', [NightAuditController::class, 'show'])
        ->middleware('permission:folio.read')
        ->name('folio.night_audit.show');

    Route::get('/properties/{propertyId}/business-date', [NightAuditController::class, 'businessDate'])
        ->middleware('permission:folio.read')
        ->name('folio.business_date.show');
});
