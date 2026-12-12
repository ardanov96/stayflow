<?php

declare(strict_types=1);

namespace App\Modules\Guests\Infrastructure;

use App\Modules\Guests\Contracts\GuestRepository;
use App\Modules\Guests\Contracts\GuestService;
use App\Modules\Guests\Infrastructure\Repositories\EloquentGuestRepository;
use App\Modules\Guests\Infrastructure\Services\EloquentGuestService;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Guests module (task P2-07).
 */
final class GuestsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GuestRepository::class, EloquentGuestRepository::class);
        $this->app->singleton(GuestService::class, EloquentGuestService::class);
    }

    public function boot(): void
    {
        $routesPath = __DIR__.'/../Http/routes.php';

        if (file_exists($routesPath)) {
            $this->loadRoutesFrom($routesPath);
        }
    }
}
