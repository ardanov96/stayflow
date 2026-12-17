<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Infrastructure;

use App\Modules\Reporting\Contracts\ReportingService;
use App\Modules\Reporting\Domain\KpiCalculator;
use App\Modules\Reporting\Infrastructure\Queries\OperationalListsQuery;
use App\Modules\Reporting\Infrastructure\Queries\PropertyKpiQuery;
use App\Modules\Reporting\Infrastructure\Queries\ReportingPropertyLookup;
use App\Modules\Reporting\Infrastructure\Queries\RevenueBreakdownQuery;
use App\Modules\Reporting\Infrastructure\Services\DatabaseReportingService;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Reporting module (task P2-14).
 */
final class ReportingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(KpiCalculator::class);
        $this->app->singleton(ReportingPropertyLookup::class);
        $this->app->singleton(PropertyKpiQuery::class);
        $this->app->singleton(RevenueBreakdownQuery::class);
        $this->app->singleton(OperationalListsQuery::class);
        $this->app->singleton(ReportingService::class, DatabaseReportingService::class);
    }

    public function boot(): void
    {
        $routesPath = __DIR__.'/../Http/routes.php';

        if (file_exists($routesPath)) {
            $this->loadRoutesFrom($routesPath);
        }
    }
}
