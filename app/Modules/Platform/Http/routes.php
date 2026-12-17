<?php

declare(strict_types=1);

use App\Modules\Platform\Http\Controllers\BillingWebhookController;
use App\Modules\Platform\Http\Controllers\HealthCheckController;
use App\Modules\Platform\Http\Controllers\LegacyImportController;
use App\Modules\Platform\Http\Controllers\MediaDownloadController;
use App\Modules\Platform\Http\Controllers\StaffManagementController;
use App\Modules\Platform\Infrastructure\Notifications\PostmarkWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Platform routes
|--------------------------------------------------------------------------
|
| The health endpoint is registered without any middleware: the deployment
| pipeline probes it on a release that may be exactly what is broken, so
| it must not depend on the session, the tenant context, or the
| authentication layer.
|
| It is a machine endpoint. It reports which component failed, never why:
| the reason goes to the log.
|
*/

Route::get('healthz', HealthCheckController::class)->name('platform.health');

/*
|--------------------------------------------------------------------------
| The webhook of the email provider
|--------------------------------------------------------------------------
|
| The provider posts the bounces and the spam complaints of the messages
| it could not deliver. The endpoint carries a shared secret in the path
| (compared in constant time), because the endpoint is public.
|
| It carries no middleware on purpose: the provider knows nothing about
| a session, and a CSRF token would reject every callback.
|
*/

Route::post('webhooks/postmark/{token}', PostmarkWebhookController::class)
    ->name('platform.webhooks.postmark');

/*
|The webhook of the billing gateway. The URL carries the reference of
the organization and the shared secret of the endpoint.

*/

Route::post('webhooks/billing/{organizationReference}/{token}', BillingWebhookController::class)
    ->name('platform.webhooks.billing');

/*
|--------------------------------------------------------------------------
| The private files
|--------------------------------------------------------------------------
|
| A private file (an invoice, a document of a guest) is not served by the
| web server: it lives on a disk the web server does not serve. The only
| way to reach it is this route, and the route is signed and expires.
|
*/

Route::get('media/private/{path}', MediaDownloadController::class)
    ->middleware('signed')
    ->where('path', '.*')
    ->name('platform.media.private');

/*
|--------------------------------------------------------------------------
| Staff management and audit activity feed (task P2-15)
|--------------------------------------------------------------------------
*/

Route::prefix('api/platform')->middleware(['web', 'throttle:10,1'])->group(function (): void {
    Route::post('/invitations/accept', [StaffManagementController::class, 'acceptInvitation'])
        ->name('platform.invitations.accept');
});

Route::prefix('api/platform')->middleware(['web', 'auth', 'throttle:60,1'])->group(function (): void {
    Route::get('/staff', [StaffManagementController::class, 'indexStaff'])
        ->middleware('permission:roles.assign')
        ->name('platform.staff.index');

    Route::get('/staff/invitations', [StaffManagementController::class, 'indexInvitations'])
        ->middleware('permission:users.invite')
        ->name('platform.staff.invitations.index');

    Route::post('/staff/invitations', [StaffManagementController::class, 'invite'])
        ->middleware('permission:users.invite')
        ->name('platform.staff.invitations.store');

    Route::delete('/staff/invitations/{id}', [StaffManagementController::class, 'revokeInvitation'])
        ->middleware('permission:users.invite')
        ->name('platform.staff.invitations.destroy');

    Route::post('/staff/roles', [StaffManagementController::class, 'assignRole'])
        ->middleware('permission:roles.assign')
        ->name('platform.staff.roles.assign');

    Route::delete('/staff/roles', [StaffManagementController::class, 'revokeRole'])
        ->middleware('permission:users.remove')
        ->name('platform.staff.roles.revoke');

    Route::get('/activity-feed', [StaffManagementController::class, 'activityFeed'])
        ->middleware('permission:audit.read')
        ->name('platform.activity_feed.index');
});

/*
|--------------------------------------------------------------------------
| Legacy CSV data import (task P2-16, OQ-04)
|--------------------------------------------------------------------------
*/

Route::prefix('api/platform/imports')->middleware(['web', 'auth', 'throttle:30,1'])->group(function (): void {
    Route::get('/templates/{entityType}', [LegacyImportController::class, 'template'])
        ->middleware('permission:settings.manage')
        ->name('platform.imports.template');

    Route::post('/{entityType}', [LegacyImportController::class, 'import'])
        ->middleware('permission:settings.manage')
        ->name('platform.imports.run');
});
