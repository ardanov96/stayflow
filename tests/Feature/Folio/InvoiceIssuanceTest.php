<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Folio\Application\Actions\IssueInvoiceAction;
use App\Modules\Folio\Application\Ports\InvoicePdfRenderer;
use App\Modules\Folio\Contracts\FolioRepository;
use App\Modules\Folio\Contracts\FolioService;
use App\Modules\Folio\Contracts\InvoiceService;
use App\Modules\Folio\Domain\InvoiceSummaryBuilder;
use App\Modules\Folio\Infrastructure\Notifications\InvoiceIssuedMail;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Reservations\Contracts\ReservationService;
use App\Support\Date\DateFormatter;
use App\Support\Date\StayDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FrozenClock;

/**
 * Invoice issuance, gapless numbering, private PDF rendering, email delivery,
 * and `id` / `en` PDF layout snapshot tests (task P2-10).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    FrozenClock::freeze();

    Storage::fake((string) config('media.private_disk'));
    Storage::fake((string) config('media.public_disk'));

    $this->org = Organization::factory()->create();
    $this->user = User::factory()->create();
    $this->context = app(OrganizationContext::class);
    $this->folios = app(FolioService::class);
    $this->invoices = app(InvoiceService::class);
    $this->inventory = app(InventoryService::class);
    $this->reservations = app(ReservationService::class);

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Villa Seminyak',
        ]),
    );

    $this->roomType = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'total_units' => 5,
            'base_occupancy' => 2,
        ]),
    );

    $this->ratePlan = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RatePlan::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
        ]),
    );

    foreach (['2026-11-10', '2026-11-11'] as $date) {
        $this->context->swap(
            TenantContext::forOrganization($this->org->id),
            fn () => RatePrice::factory()->create([
                'organization_id' => $this->org->id,
                'property_id' => $this->property->id,
                'rate_plan_id' => $this->ratePlan->id,
                'room_type_id' => $this->roomType->id,
                'date' => $date,
                'base_price_minor' => 500_000,
                'currency' => 'IDR',
                'extra_adult_price_minor' => 0,
                'extra_child_price_minor' => 0,
            ]),
        );
    }

    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->inventory->materializeDays($this->property->id, '2026-11-10', '2026-11-14'),
    );
});

function createFolioWithTaxes(object $test, string $key = 'inv-res-1'): mixed
{
    $reservation = $test->context->swap(
        TenantContext::forOrganizationAndProperty($test->org->id, $test->property->id),
        fn () => $test->reservations->create(
            propertyId: $test->property->id,
            roomTypeId: $test->roomType->id,
            ratePlanId: $test->ratePlan->id,
            arrival: '2026-11-10',
            departure: '2026-11-12',
            adults: 2,
            children: 0,
            guestId: 7,
            idempotencyKey: $key,
        ),
    );

    $test->context->swap(
        TenantContext::forOrganizationAndProperty($test->org->id, $test->property->id),
        function () use ($test, $reservation): void {
            $test->folios->openForReservation($test->property->id, $reservation->id, 'IDR');
            $test->folios->charge($reservation->id, 1_000_000, '2026-11-10', 'room', $test->user->id);
            $test->folios->postTax($reservation->id, 100_000, '2026-11-10', 'service_charge', $test->user->id);
            $test->folios->postTax($reservation->id, 110_000, '2026-11-10', 'PB1 10%', $test->user->id);
            $test->folios->payment($reservation->id, 600_000, 'bank_transfer', 'pay-'.$reservation->id, '2026-11-10', null, $test->user->id);
        },
    );

    return $reservation;
}

it('issues gapless sequential invoice numbers per property and stores private PDFs', function (): void {
    $res1 = createFolioWithTaxes($this, 'inv-seq-1');
    $res2 = createFolioWithTaxes($this, 'inv-seq-2');

    $issuedAt = new DateTimeImmutable('2026-11-12T10:00:00+00:00');

    $inv1 = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->invoices->issue(
            reservationId: $res1->id,
            locale: 'en',
            propertyName: 'Villa Seminyak',
            guestName: 'Wayan Putu',
            userId: $this->user->id,
            issuedAt: $issuedAt,
        ),
    );

    $inv2 = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => $this->invoices->issue(
            reservationId: $res2->id,
            locale: 'id',
            propertyName: 'Villa Seminyak',
            guestName: 'Made Kencana',
            userId: $this->user->id,
            issuedAt: $issuedAt,
        ),
    );

    expect($inv1->number)->toBe('INV-2026-000001')
        ->and($inv2->number)->toBe('INV-2026-000002')
        ->and($inv1->subtotalMinor)->toBe(1_000_000)
        ->and($inv1->serviceChargeTotalMinor)->toBe(100_000)
        ->and($inv1->taxTotalMinor)->toBe(110_000)
        ->and($inv1->paymentsTotalMinor)->toBe(600_000)
        ->and($inv1->balanceDueMinor)->toBe(610_000);

    // PDF is stored on private disk only (never public) and begins with %PDF-.
    $privateDisk = (string) config('media.private_disk');
    $publicDisk = (string) config('media.public_disk');

    Storage::disk($privateDisk)->assertExists($inv1->pdfPath);
    Storage::disk($publicDisk)->assertMissing($inv1->pdfPath);

    $pdfBytes = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->invoices->downloadPdf($inv1->id),
    );

    expect(str_starts_with($pdfBytes, '%PDF-'))->toBeTrue();

    // Signed private URL contains signature & expires params.
    $url = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->invoices->downloadUrl($inv1->id),
    );

    expect($url)->toContain('signature=')
        ->and($url)->toContain('expires=');

    // Audit log recorded for issuance.
    expect(DB::table('audit_logs')
        ->where('organization_id', $this->org->id)
        ->where('event', 'folio.invoice.issued')
        ->where('subject_id', $inv1->id)
        ->exists())->toBeTrue();
});

it('leaves zero numbering gaps when an invoice transaction rolls back', function (): void {
    $res1 = createFolioWithTaxes($this, 'inv-rollback-1');
    $res2 = createFolioWithTaxes($this, 'inv-rollback-2');
    $issuedAt = new DateTimeImmutable('2026-11-12T10:00:00+00:00');

    // First invoice succeeds -> INV-2026-000001.
    $inv1 = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->invoices->issue($res1->id, 'en', 'Villa Seminyak', 'Guest One', null, $this->user->id, $issuedAt),
    );
    expect($inv1->number)->toBe('INV-2026-000001');

    // Simulate a failure during PDF rendering inside the transaction -> rolls back sequence!
    $failingRenderer = new class implements InvoicePdfRenderer
    {
        public function renderHtml(array $viewData, string $locale): string
        {
            return '';
        }

        public function renderPdf(array $viewData, string $locale): string
        {
            throw new RuntimeException('Simulated renderer failure');
        }
    };

    $originalRenderer = app(InvoicePdfRenderer::class);
    app()->instance(InvoicePdfRenderer::class, $failingRenderer);

    try {
        expect(fn () => $this->context->swap(
            TenantContext::forOrganization($this->org->id),
            fn () => app(IssueInvoiceAction::class)->execute(
                organizationId: $this->org->id,
                reservationId: $res2->id,
                locale: 'en',
                issuedAt: $issuedAt,
            ),
        ))->toThrow(RuntimeException::class, 'Simulated renderer failure');
    } finally {
        app()->instance(InvoicePdfRenderer::class, $originalRenderer);
    }

    // Next successful issuance MUST take INV-2026-000002 (no gap!).
    $inv2 = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->invoices->issue($res2->id, 'en', 'Villa Seminyak', 'Guest Two', null, $this->user->id, $issuedAt),
    );

    expect($inv2->number)->toBe('INV-2026-000002');
});

it('delivers locale-aware invoice emails with the PDF attached and logs delivery', function (): void {
    Queue::fake();

    $res = createFolioWithTaxes($this, 'inv-mail-1');

    $invoice = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => $this->invoices->issue(
            reservationId: $res->id,
            locale: 'id',
            propertyName: 'Villa Seminyak',
            guestName: 'Ayu Lestari',
            recipientEmail: 'ayu@example.test',
            userId: $this->user->id,
            issuedAt: new DateTimeImmutable('2026-11-12T10:00:00+00:00'),
        ),
    );

    Queue::assertPushed(SendQueuedMailable::class, 1);

    $delivery = DB::table('notification_deliveries')
        ->where('organization_id', $this->org->id)
        ->where('recipient', 'ayu@example.test')
        ->first();

    expect($delivery)->not->toBeNull()
        ->and($delivery->status)->toBe('sent')
        ->and($delivery->locale)->toBe('id');

    // Verify mailable renders in locale and attaches the private PDF.
    $mailable = new InvoiceIssuedMail(
        invoiceNumber: $invoice->number,
        propertyName: 'Villa Seminyak',
        grandTotalDisplay: 'IDR 1210000',
        balanceDueDisplay: 'IDR 610000',
        pdfPath: $invoice->pdfPath,
    );
    $mailable->locale('id');

    expect($mailable->render())->toContain('INV-2026-000001')
        ->and($mailable->render())->toContain('Villa Seminyak')
        ->and($mailable->attachments())->toHaveCount(1);
});

it('matches deterministic PDF HTML layout snapshots for en and id locales (ADR-0012)', function (string $locale): void {
    $res = createFolioWithTaxes($this, 'inv-snap-'.$locale);

    $folio = app(FolioRepository::class)->findForReservation($this->org->id, $res->id);
    expect($folio)->not->toBeNull();

    $summary = (new InvoiceSummaryBuilder)->build($folio);
    $action = app(IssueInvoiceAction::class);

    $viewData = $action->buildViewData(
        invoiceNumber: 'INV-2026-000001',
        issuedDateDisplay: (new DateFormatter($locale))->date(StayDate::fromString('2026-11-12')),
        propertyName: 'Villa Seminyak',
        guestName: 'Wayan Putu',
        reservationCode: 'RSV-20261031-0001',
        stayPeriod: '2026-11-10 — 2026-11-12',
        summary: $summary,
    );

    $renderer = app(InvoicePdfRenderer::class);
    $html = str_replace("\r\n", "\n", trim($renderer->renderHtml($viewData, $locale)));

    // ADR-0012 constraint: table layout only, no flexbox or grid.
    expect($html)->not->toContain('display: flex')
        ->and($html)->not->toContain('display: grid');

    $snapshotPath = base_path("tests/Fixtures/snapshots/invoice-{$locale}.html");
    expect(is_file($snapshotPath))->toBeTrue("Snapshot missing: {$snapshotPath}");

    $expected = str_replace("\r\n", "\n", trim((string) file_get_contents($snapshotPath)));
    expect($html)->toBe($expected);

    // And Dompdf compiles this exact locale HTML into a valid PDF.
    $pdfBytes = $renderer->renderPdf($viewData, $locale);
    expect(str_starts_with($pdfBytes, '%PDF-'))->toBeTrue();
})->with(['en', 'id']);
