<?php

declare(strict_types=1);

use App\Modules\Catalog\Infrastructure\CatalogServiceProvider;
use App\Modules\Folio\Infrastructure\FolioServiceProvider;
use App\Modules\Guests\Infrastructure\GuestsServiceProvider;
use App\Modules\Housekeeping\Infrastructure\HousekeepingServiceProvider;
use App\Modules\Inventory\Infrastructure\InventoryServiceProvider;
use App\Modules\Platform\Infrastructure\PlatformServiceProvider;
use App\Modules\Reporting\Infrastructure\ReportingServiceProvider;
use App\Modules\Reservations\Infrastructure\ReservationsServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    PlatformServiceProvider::class,
    CatalogServiceProvider::class,
    InventoryServiceProvider::class,
    ReservationsServiceProvider::class,
    FolioServiceProvider::class,
    GuestsServiceProvider::class,
    HousekeepingServiceProvider::class,
    ReportingServiceProvider::class,
];
