<?php

declare(strict_types=1);

namespace App\Modules\Folio\Infrastructure\Pdf;

use App\Modules\Folio\Application\Ports\InvoicePdfRenderer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;

/**
 * Dompdf implementation of {@see InvoicePdfRenderer} (ADR-0012).
 */
final class DompdfInvoicePdfRenderer implements InvoicePdfRenderer
{
    /**
     * @param  array<string, mixed>  $viewData
     */
    public function renderHtml(array $viewData, string $locale): string
    {
        $previousLocale = App::getLocale();
        App::setLocale($locale);

        try {
            return View::make('pdf.folio.invoice', $viewData + ['locale' => $locale])->render();
        } finally {
            App::setLocale($previousLocale);
        }
    }

    /**
     * @param  array<string, mixed>  $viewData
     */
    public function renderPdf(array $viewData, string $locale): string
    {
        $html = $this->renderHtml($viewData, $locale);

        return Pdf::loadHTML($html)
            ->setPaper('a4')
            ->output();
    }
}
