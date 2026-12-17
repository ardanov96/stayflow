<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Folio\Contracts\FolioPropertyLookup;
use App\Modules\Housekeeping\Contracts\RoomInventoryBlocker;
use App\Modules\Platform\Contracts\LegacyImportTarget;
use App\Support\Bridges\CatalogFolioPropertyLookup;
use App\Support\Bridges\Import\StayflowLegacyImportTarget;
use App\Support\Bridges\InventoryRoomBlocker;
use App\Support\Translation\NestedJsonFileLoader;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\FileLoader;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(RoomInventoryBlocker::class, InventoryRoomBlocker::class);
        $this->app->singleton(FolioPropertyLookup::class, CatalogFolioPropertyLookup::class);
        $this->app->singleton(LegacyImportTarget::class, StayflowLegacyImportTarget::class);

        $this->app->extend('translation.loader', static function (mixed $loader, $app): mixed {
            if (! $loader instanceof FileLoader) {
                return $loader;
            }

            $nested = new NestedJsonFileLoader($app['files'], $loader->paths());

            foreach ($loader->jsonPaths() as $path) {
                $nested->addJsonPath($path);
            }

            foreach ($loader->namespaces() as $namespace => $hint) {
                $nested->addNamespace($namespace, $hint);
            }

            return $nested;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Per AGENTS.md section 5 (module layout) and to keep factory
        // files flat in database/factories/, override Laravel default
        // namespace-mirroring factory guesser. Models in App\Models\*
        // map to Database\Factories\{ShortName}Factory (the stock
        // behavior), and models in App\Modules\*\Infrastructure\Models\
        // {Name} also map to Database\Factories\{Name}Factory. Override
        // per-model via the model newFactory() when a different layout
        // is needed.
        Factory::guessFactoryNamesUsing(
            static fn (string $modelName): string => 'Database\\Factories\\'.class_basename($modelName).'Factory',
        );
    }
}
