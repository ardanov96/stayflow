<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure;

use App\Modules\Folio\Application\Ports\InvoicePdfRenderer;
use App\Modules\Folio\Contracts\FolioRepository;
use App\Modules\Folio\Contracts\FolioService;
use App\Modules\Folio\Contracts\InvoiceRepository;
use App\Modules\Folio\Contracts\InvoiceService;
use App\Modules\Folio\Infrastructure\Pdf\DompdfInvoicePdfRenderer;
use App\Modules\Folio\Infrastructure\Repositories\EloquentFolioRepository;
use App\Modules\Folio\Infrastructure\Repositories\EloquentInvoiceRepository;
use App\Modules\Folio\Infrastructure\Services\EloquentFolioService;
use App\Modules\Folio\Infrastructure\Services\EloquentInvoiceService;
use App\Modules\Folio\Infrastructure\Services\EloquentStayLedger;
use App\Modules\Reservations\Contracts\StayLedger;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Folio module.
 */
final class FolioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FolioRepository::class, EloquentFolioRepository::class);
        $this->app->singleton(FolioService::class, EloquentFolioService::class);

        $this->app->singleton(InvoiceRepository::class, EloquentInvoiceRepository::class);
        $this->app->singleton(InvoicePdfRenderer::class, DompdfInvoicePdfRenderer::class);
        $this->app->singleton(InvoiceService::class, EloquentInvoiceService::class);

        // The ledger of a stay, as the Reservations module asks for it.
        $this->app->singleton(StayLedger::class, EloquentStayLedger::class);
    }

    public function boot(): void
    {
        $routesPath = __DIR__.'/../Http/routes.php';

        if (file_exists($routesPath)) {
            $this->loadRoutesFrom($routesPath);
        }
    }
}
