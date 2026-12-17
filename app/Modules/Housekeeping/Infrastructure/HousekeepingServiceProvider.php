<?php

declare(strict_types=1);

namespace App\Modules\Housekeeping\Infrastructure;

use App\Modules\Housekeeping\Contracts\HousekeepingRepository;
use App\Modules\Housekeeping\Contracts\HousekeepingService;
use App\Modules\Housekeeping\Infrastructure\Repositories\EloquentHousekeepingRepository;
use App\Modules\Housekeeping\Infrastructure\Services\EloquentHousekeepingService;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Housekeeping module (task P2-12).
 */
final class HousekeepingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(HousekeepingRepository::class, EloquentHousekeepingRepository::class);
        $this->app->singleton(HousekeepingService::class, EloquentHousekeepingService::class);
    }

    public function boot(): void
    {
        $routesPath = __DIR__.'/../Http/routes.php';

        if (file_exists($routesPath)) {
            $this->loadRoutesFrom($routesPath);
        }
    }
}
