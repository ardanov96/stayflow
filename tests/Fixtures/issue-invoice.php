<?php

declare(strict_types=1);

/**
 * Issues one invoice for a reservation, in its own PHP process.
 *
 * Used by tests/Concurrency/InvoiceNumberingConcurrencyTest.php (task P2-10)
 * to prove invariant 5: invoice numbers are unique and gapless per property
 * under real concurrent load against MySQL 8.
 *
 * Usage: php issue-invoice.php <organizationId> <reservationId>
 */

use App\Modules\Folio\Contracts\InvoiceService;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config(['database.default' => 'concurrency']);

[$organizationId, $reservationId] = array_map('intval', array_slice($argv, 1));

try {
    $invoice = app(OrganizationContext::class)->swap(
        TenantContext::forOrganization($organizationId),
        fn () => app(InvoiceService::class)->issue(
            reservationId: $reservationId,
            locale: 'en',
            issuedAt: new DateTimeImmutable('2026-11-12T10:00:00+00:00'),
        ),
    );

    fwrite(STDOUT, $invoice->number.PHP_EOL);

    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, $e::class.': '.$e->getMessage().PHP_EOL);

    exit(1);
}
