<?php

declare(strict_types=1);

namespace App\Modules\Folio\Http\Controllers;

use App\Models\User;
use App\Modules\Folio\Contracts\DTOs\PaymentDTO;
use App\Modules\Folio\Contracts\StaffPaymentService;
use App\Modules\Folio\Domain\Exceptions\ClosedBusinessDateException;
use App\Modules\Folio\Domain\Exceptions\ClosedFolioException;
use App\Modules\Folio\Domain\Exceptions\FolioNotFoundException;
use App\Modules\Folio\Domain\Exceptions\PaymentNotFoundException;
use App\Modules\Folio\Domain\Exceptions\PaymentRuleViolationException;
use App\Modules\Folio\Http\Requests\ApproveRefundRequest;
use App\Modules\Folio\Http\Requests\RecordStaffPaymentRequest;
use App\Modules\Folio\Http\Requests\RefundPaymentRequest;
use App\Modules\Folio\Http\Requests\RejectRefundRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Staff-recorded payments, deposits, and refund approval endpoints (task P2-11).
 */
final class StaffPaymentController
{
    public function __construct(
        private readonly StaffPaymentService $payments,
    ) {}

    public function indexForReservation(int $reservationId): JsonResponse
    {
        $items = $this->payments->listForReservation($reservationId);

        return response()->json([
            'data' => array_map(
                static fn (PaymentDTO $payment): array => $payment->toArray(),
                $items,
            ),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $payment = $this->payments->find($id);

        if ($payment === null) {
            return response()->json([
                'message' => PaymentNotFoundException::forId($id)->getMessage(),
                'error' => 'not_found',
            ], 404);
        }

        return response()->json($payment->toArray());
    }

    public function recordPayment(RecordStaffPaymentRequest $request, int $reservationId): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $payment = $this->payments->recordPayment(
                reservationId: $reservationId,
                amountMinor: (int) $validated['amount_minor'],
                method: (string) $validated['method'],
                idempotencyKey: (string) $validated['idempotency_key'],
                businessDate: (string) $validated['business_date'],
                reference: isset($validated['reference']) ? (string) $validated['reference'] : null,
                notes: isset($validated['notes']) ? (string) $validated['notes'] : null,
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (FolioNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (PaymentRuleViolationException|ClosedFolioException|ClosedBusinessDateException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($payment->toArray(), 201);
    }

    public function recordDeposit(RecordStaffPaymentRequest $request, int $reservationId): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $payment = $this->payments->recordDeposit(
                reservationId: $reservationId,
                amountMinor: (int) $validated['amount_minor'],
                method: (string) $validated['method'],
                idempotencyKey: (string) $validated['idempotency_key'],
                businessDate: (string) $validated['business_date'],
                reference: isset($validated['reference']) ? (string) $validated['reference'] : null,
                notes: isset($validated['notes']) ? (string) $validated['notes'] : null,
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (FolioNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (PaymentRuleViolationException|ClosedFolioException|ClosedBusinessDateException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($payment->toArray(), 201);
    }

    public function requestRefund(RefundPaymentRequest $request, int $reservationId): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        try {
            $payment = $this->payments->requestRefund(
                reservationId: $reservationId,
                amountMinor: (int) $validated['amount_minor'],
                method: (string) $validated['method'],
                idempotencyKey: (string) $validated['idempotency_key'],
                businessDate: (string) $validated['business_date'],
                originalPaymentId: isset($validated['original_payment_id']) ? (int) $validated['original_payment_id'] : null,
                reference: isset($validated['reference']) ? (string) $validated['reference'] : null,
                notes: isset($validated['notes']) ? (string) $validated['notes'] : null,
                userId: Auth::id() !== null ? (int) Auth::id() : null,
            );
        } catch (FolioNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (PaymentRuleViolationException|ClosedFolioException|ClosedBusinessDateException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($payment->toArray(), 201);
    }

    public function issueRefund(RefundPaymentRequest $request, int $reservationId): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();

        try {
            $payment = $this->payments->issueRefund(
                reservationId: $reservationId,
                amountMinor: (int) $validated['amount_minor'],
                method: (string) $validated['method'],
                idempotencyKey: (string) $validated['idempotency_key'],
                businessDate: (string) $validated['business_date'],
                actor: $actor,
                originalPaymentId: isset($validated['original_payment_id']) ? (int) $validated['original_payment_id'] : null,
                reference: isset($validated['reference']) ? (string) $validated['reference'] : null,
                notes: isset($validated['notes']) ? (string) $validated['notes'] : null,
            );
        } catch (FolioNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (PaymentRuleViolationException|ClosedFolioException|ClosedBusinessDateException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($payment->toArray(), 201);
    }

    public function approveRefund(ApproveRefundRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        /** @var User $approver */
        $approver = $request->user();

        try {
            $payment = $this->payments->approveRefund(
                paymentId: $id,
                approver: $approver,
                businessDate: isset($validated['business_date']) ? (string) $validated['business_date'] : null,
            );
        } catch (PaymentNotFoundException|FolioNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (PaymentRuleViolationException|ClosedFolioException|ClosedBusinessDateException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($payment->toArray());
    }

    public function rejectRefund(RejectRefundRequest $request, int $id): JsonResponse
    {
        /** @var array<string, mixed> $validated */
        $validated = $request->validated();

        /** @var User $rejector */
        $rejector = $request->user();

        try {
            $payment = $this->payments->rejectRefund(
                paymentId: $id,
                rejector: $rejector,
                reason: (string) $validated['reason'],
            );
        } catch (PaymentNotFoundException|FolioNotFoundException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'not_found'], 404);
        } catch (PaymentRuleViolationException $e) {
            return response()->json(['message' => $e->getMessage(), 'error' => 'refused'], 422);
        }

        return response()->json($payment->toArray());
    }
}
