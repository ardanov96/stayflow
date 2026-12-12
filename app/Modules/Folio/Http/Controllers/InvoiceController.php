<?php

declare(strict_types=1);

namespace App\Modules\Folio\Http\Controllers;

use App\Modules\Folio\Contracts\DTOs\InvoiceDTO;
use App\Modules\Folio\Contracts\InvoiceService;
use App\Modules\Folio\Domain\Exceptions\FolioNotFoundException;
use App\Modules\Folio\Domain\Exceptions\InvoiceNotFoundException;
use App\Modules\Folio\Http\Requests\IssueInvoiceRequest;
use App\Modules\Folio\Http\Requests\SendInvoiceEmailRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Folio invoice endpoints (task P2-10).
 */
final class InvoiceController
{
    public function __construct(
        private readonly InvoiceService $invoices,
    ) {}

    public function store(IssueInvoiceRequest $request, int $reservationId): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $invoice = $this->invoices->issue(
                reservationId: $reservationId,
                locale: isset($validated['locale']) ? (string) $validated['locale'] : 'en',
                propertyName: isset($validated['property_name']) ? (string) $validated['property_name'] : null,
                guestName: isset($validated['guest_name']) ? (string) $validated['guest_name'] : null,
                recipientEmail: isset($validated['recipient_email']) ? (string) $validated['recipient_email'] : null,
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (FolioNotFoundException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error' => 'not_found',
            ], 404);
        }

        return response()->json($invoice->toArray() + [
            'download_url' => $this->invoices->downloadUrl($invoice->id),
        ], 201);
    }

    public function indexForReservation(int $reservationId): JsonResponse
    {
        $items = $this->invoices->listForReservation($reservationId);

        return response()->json([
            'data' => array_map(
                static fn (InvoiceDTO $invoice): array => $invoice->toArray(),
                $items,
            ),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $invoice = $this->invoices->find($id);

        if ($invoice === null) {
            return response()->json([
                'message' => InvoiceNotFoundException::forId($id)->getMessage(),
                'error' => 'not_found',
            ], 404);
        }

        return response()->json($invoice->toArray() + [
            'download_url' => $this->invoices->downloadUrl($invoice->id),
        ]);
    }

    public function pdf(int $id): Response|JsonResponse
    {
        $invoice = $this->invoices->find($id);

        if ($invoice === null) {
            return response()->json([
                'message' => InvoiceNotFoundException::forId($id)->getMessage(),
                'error' => 'not_found',
            ], 404);
        }

        $bytes = $this->invoices->downloadPdf($id);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$invoice->number.'.pdf"',
        ]);
    }

    public function email(SendInvoiceEmailRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $sent = $this->invoices->sendEmail(
                invoiceId: $id,
                recipientEmail: (string) $validated['recipient_email'],
                locale: isset($validated['locale']) ? (string) $validated['locale'] : null,
            );
        } catch (InvoiceNotFoundException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error' => 'not_found',
            ], 404);
        }

        return response()->json([
            'invoice_id' => $id,
            'sent' => $sent,
        ]);
    }
}
