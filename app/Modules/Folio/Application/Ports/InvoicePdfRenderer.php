<?php

declare(strict_types=1);

namespace App\Modules\Folio\Application\Ports;

/**
 * Renders locale-aware invoice HTML and PDF bytes (ADR-0012).
 */
interface InvoicePdfRenderer
{
    /**
     * Render deterministic HTML for the invoice in the requested locale.
     *
     * @param  array<string, mixed>  $viewData
     */
    public function renderHtml(array $viewData, string $locale): string;

    /**
     * Render raw PDF bytes for the invoice in the requested locale.
     *
     * @param  array<string, mixed>  $viewData
     */
    public function renderPdf(array $viewData, string $locale): string;
}
