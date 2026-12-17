<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Infrastructure\Models\Property;
use App\Modules\Catalog\Infrastructure\Models\RoomType;
use App\Modules\Folio\Contracts\FolioService;
use App\Modules\Folio\Contracts\StaffPaymentService;
use App\Modules\Folio\Domain\Exceptions\ClosedBusinessDateException;
use App\Modules\Folio\Domain\Exceptions\PaymentRuleViolationException;
use App\Modules\Inventory\Contracts\InventoryService;
use App\Modules\Inventory\Infrastructure\Models\RatePlan;
use App\Modules\Inventory\Infrastructure\Models\RatePrice;
use App\Modules\Platform\Contracts\OrganizationContext;
use App\Modules\Platform\Domain\Identity\Role;
use App\Modules\Platform\Domain\Tenancy\TenantContext;
use App\Modules\Platform\Infrastructure\Models\AuditLog;
use App\Modules\Platform\Infrastructure\Models\Membership;
use App\Modules\Platform\Infrastructure\Models\Organization;
use App\Modules\Reservations\Contracts\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FrozenClock;

/**
 * Feature tests for staff-recorded payments, deposits, and refund approvals (task P2-11).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    FrozenClock::freeze();

    $this->org = Organization::factory()->create();
    $this->context = app(OrganizationContext::class);

    $this->frontDesk = User::factory()->create();
    $this->manager = User::factory()->create();

    $this->property = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => Property::factory()->create(['organization_id' => $this->org->id]),
    );

    Membership::factory()->create([
        'user_id' => $this->frontDesk->id,
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'role' => Role::FrontDesk,
    ]);
    Membership::factory()->create([
        'user_id' => $this->manager->id,
        'organization_id' => $this->org->id,
        'property_id' => $this->property->id,
        'role' => Role::Manager,
    ]);

    $this->roomType = $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        fn () => RoomType::factory()->create([
            'organization_id' => $this->org->id,
            'property_id' => $this->property->id,
            'total_units' => 3,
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
    $this->context->swap(
        TenantContext::forOrganization($this->org->id),
        function (): void {
            foreach (['2026-11-10', '2026-11-11'] as $date) {
                RatePrice::factory()->create([
                    'organization_id' => $this->org->id,
                    'property_id' => $this->property->id,
                    'rate_plan_id' => $this->ratePlan->id,
                    'room_type_id' => $this->roomType->id,
                    'date' => $date,
                    'base_price_minor' => 500_000,
                    'currency' => 'IDR',
                    'extra_adult_price_minor' => 0,
                    'extra_child_price_minor' => 0,
                ]);
            }
        },
    );
    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => app(InventoryService::class)->materializeDays($this->property->id, '2026-11-10', '2026-11-13'),
    );

    // 2 nights × 500,000 = 1,000,000 IDR reservation.
    $this->reservation = $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        fn () => app(ReservationService::class)->create(
            propertyId: $this->property->id,
            roomTypeId: $this->roomType->id,
            ratePlanId: $this->ratePlan->id,
            arrival: '2026-11-10',
            departure: '2026-11-12',
            adults: 2,
            children: 0,
            guestId: 11,
            idempotencyKey: 'pay-feat-res',
        ),
    );

    $this->folios = app(FolioService::class);
    $this->payments = app(StaffPaymentService::class);
});

it('records cash, bank transfer, and offline card payments idempotently and refuses overpayment', function (): void {
    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function (): void {
            $this->folios->openForReservation($this->property->id, $this->reservation->id, 'IDR');
            $this->folios->charge($this->reservation->id, 1_000_000, '2026-11-10', 'room', $this->frontDesk->id);

            $cash = $this->payments->recordPayment(
                reservationId: $this->reservation->id,
                amountMinor: 300_000,
                method: 'cash',
                idempotencyKey: 'pay-cash-1',
                businessDate: '2026-11-10',
                reference: 'RCPT-001',
                notes: 'Cash at front desk',
                userId: $this->frontDesk->id,
            );

            // Idempotent replay with same payload returns identical record and does not double-post.
            $replay = $this->payments->recordPayment(
                reservationId: $this->reservation->id,
                amountMinor: 300_000,
                method: 'cash',
                idempotencyKey: 'pay-cash-1',
                businessDate: '2026-11-10',
                reference: 'RCPT-001',
                notes: 'Cash at front desk',
                userId: $this->frontDesk->id,
            );

            expect($replay->id)->toBe($cash->id)
                ->and($cash->kind)->toBe('payment')
                ->and($cash->status)->toBe('paid')
                ->and($cash->folioEntryId)->not->toBeNull()
                ->and($this->folios->balance($this->reservation->id))->toBe(700_000);

            // Conflicting payload on same idempotency key is rejected.
            expect(fn () => $this->payments->recordPayment(
                reservationId: $this->reservation->id,
                amountMinor: 350_000,
                method: 'cash',
                idempotencyKey: 'pay-cash-1',
                businessDate: '2026-11-10',
            ))->toThrow(PaymentRuleViolationException::class);

            $transfer = $this->payments->recordPayment(
                reservationId: $this->reservation->id,
                amountMinor: 400_000,
                method: 'bank_transfer',
                idempotencyKey: 'pay-bca-2',
                businessDate: '2026-11-10',
                reference: 'BCA-TRF-9981',
                userId: $this->frontDesk->id,
            );

            $card = $this->payments->recordPayment(
                reservationId: $this->reservation->id,
                amountMinor: 300_000,
                method: 'offline_card',
                idempotencyKey: 'pay-edc-3',
                businessDate: '2026-11-10',
                reference: 'EDC-APPR-4421',
                userId: $this->frontDesk->id,
            );

            expect($transfer->method)->toBe('bank_transfer')
                ->and($card->method)->toBe('offline_card')
                ->and($this->folios->balance($this->reservation->id))->toBe(0);

            // Exceeding remaining balance (0) is refused and ledger remains unchanged.
            expect(fn () => $this->payments->recordPayment(
                reservationId: $this->reservation->id,
                amountMinor: 10_000,
                method: 'cash',
                idempotencyKey: 'pay-over-4',
                businessDate: '2026-11-10',
            ))->toThrow(PaymentRuleViolationException::class);

            expect($this->payments->listForReservation($this->reservation->id))->toHaveCount(3);

            $auditCount = AuditLog::query()
                ->where('event', 'folio.payment.recorded')
                ->count();
            expect($auditCount)->toBe(3);
        },
    );
});

it('auto-opens a folio for advance deposits and enforces the reservation total cap', function (): void {
    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function (): void {
            // Folio is NOT opened yet; advance deposit opens it automatically.
            $deposit = $this->payments->recordDeposit(
                reservationId: $this->reservation->id,
                amountMinor: 500_000,
                method: 'bank_transfer',
                idempotencyKey: 'dep-1',
                businessDate: '2026-11-01',
                reference: 'MANDIRI-DEP-100',
                notes: '50% advance deposit',
                userId: $this->frontDesk->id,
            );

            expect($deposit->kind)->toBe('deposit')
                ->and($deposit->status)->toBe('paid')
                ->and($this->folios->balance($this->reservation->id))->toBe(-500_000);

            // Attempting to deposit another 600,000 exceeds the 1,000,000 stay total.
            expect(fn () => $this->payments->recordDeposit(
                reservationId: $this->reservation->id,
                amountMinor: 600_000,
                method: 'bank_transfer',
                idempotencyKey: 'dep-over',
                businessDate: '2026-11-02',
            ))->toThrow(PaymentRuleViolationException::class);

            // Posting room charges later reconciles balance with the deposit.
            $this->folios->charge($this->reservation->id, 1_000_000, '2026-11-10', 'room', $this->frontDesk->id);
            expect($this->folios->balance($this->reservation->id))->toBe(500_000);

            $audit = AuditLog::query()->where('event', 'folio.deposit.recorded')->first();
            expect($audit)->not->toBeNull()
                ->and($audit?->metadata['amount_minor'])->toBe(500_000);
        },
    );
});

it('supports refund request, manager approval, rejection, original-payment caps, and mandatory audit trail', function (): void {
    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function (): void {
            $deposit = $this->payments->recordDeposit(
                reservationId: $this->reservation->id,
                amountMinor: 600_000,
                method: 'bank_transfer',
                idempotencyKey: 'dep-ref-flow',
                businessDate: '2026-11-01',
                userId: $this->frontDesk->id,
            );

            // FrontDesk cannot directly issue a refund even via the PHP service.
            expect(fn () => $this->payments->issueRefund(
                reservationId: $this->reservation->id,
                amountMinor: 200_000,
                method: 'cash',
                idempotencyKey: 'ref-unauth',
                businessDate: '2026-11-02',
                actor: $this->frontDesk,
            ))->toThrow(PaymentRuleViolationException::class);

            // FrontDesk CAN request a refund (status = pending_approval; ledger untouched).
            $request1 = $this->payments->requestRefund(
                reservationId: $this->reservation->id,
                amountMinor: 250_000,
                method: 'bank_transfer',
                idempotencyKey: 'ref-req-1',
                businessDate: '2026-11-02',
                originalPaymentId: $deposit->id,
                notes: 'Guest reduced stay by one night',
                userId: $this->frontDesk->id,
            );

            expect($request1->status)->toBe('pending_approval')
                ->and($request1->folioEntryId)->toBeNull()
                ->and($this->folios->balance($this->reservation->id))->toBe(-600_000);

            // FrontDesk cannot approve or reject their own request.
            expect(fn () => $this->payments->approveRefund($request1->id, $this->frontDesk))
                ->toThrow(PaymentRuleViolationException::class)
                ->and(fn () => $this->payments->rejectRefund($request1->id, $this->frontDesk, 'No'))
                ->toThrow(PaymentRuleViolationException::class);

            // Second request exceeding remaining refundable portion of original payment (350,000 left) is blocked.
            expect(fn () => $this->payments->requestRefund(
                reservationId: $this->reservation->id,
                amountMinor: 400_000,
                method: 'bank_transfer',
                idempotencyKey: 'ref-req-too-big',
                businessDate: '2026-11-02',
                originalPaymentId: $deposit->id,
                userId: $this->frontDesk->id,
            ))->toThrow(PaymentRuleViolationException::class);

            // Manager approves request1 -> ledger gets +250,000 refund entry, balance moves from -600,000 to -350,000.
            $approved = $this->payments->approveRefund($request1->id, $this->manager, '2026-11-03');

            expect($approved->status)->toBe('refunded')
                ->and($approved->folioEntryId)->not->toBeNull()
                ->and($approved->approvedBy)->toBe($this->manager->id)
                ->and($approved->approvedAt)->not->toBeNull()
                ->and($this->folios->balance($this->reservation->id))->toBe(-350_000);

            // Double approval is refused.
            expect(fn () => $this->payments->approveRefund($request1->id, $this->manager))
                ->toThrow(PaymentRuleViolationException::class);

            // Request a second refund and have Manager reject it -> ledger stays untouched.
            $request2 = $this->payments->requestRefund(
                reservationId: $this->reservation->id,
                amountMinor: 100_000,
                method: 'cash',
                idempotencyKey: 'ref-req-2',
                businessDate: '2026-11-03',
                originalPaymentId: $deposit->id,
                userId: $this->frontDesk->id,
            );

            $rejected = $this->payments->rejectRefund($request2->id, $this->manager, 'Duplicate claim');

            expect($rejected->status)->toBe('rejected')
                ->and($rejected->rejectedBy)->toBe($this->manager->id)
                ->and($rejected->rejectionReason)->toBe('Duplicate claim')
                ->and($this->folios->balance($this->reservation->id))->toBe(-350_000);

            // Manager directly issues remaining 350,000 refund -> balance becomes 0.
            $direct = $this->payments->issueRefund(
                reservationId: $this->reservation->id,
                amountMinor: 350_000,
                method: 'bank_transfer',
                idempotencyKey: 'ref-direct-1',
                businessDate: '2026-11-04',
                actor: $this->manager,
                originalPaymentId: $deposit->id,
                reference: 'REF-TRF-555',
            );

            expect($direct->status)->toBe('refunded')
                ->and($direct->approvedBy)->toBe($this->manager->id)
                ->and($this->folios->balance($this->reservation->id))->toBe(0);

            // Verify every stage produced an audit log row.
            $events = DB::table('audit_logs')
                ->where('organization_id', $this->org->id)
                ->whereIn('event', [
                    'folio.refund.requested',
                    'folio.refund.approved',
                    'folio.refund.rejected',
                    'folio.refund.issued',
                ])
                ->pluck('event')
                ->all();

            expect($events)->toContain(
                'folio.refund.requested',
                'folio.refund.approved',
                'folio.refund.rejected',
                'folio.refund.issued',
            );
        },
    );
});

it('rejects payments and refund approvals on a closed business date', function (): void {
    $this->context->swap(
        TenantContext::forOrganizationAndProperty($this->org->id, $this->property->id),
        function (): void {
            $this->folios->openForReservation($this->property->id, $this->reservation->id, 'IDR');
            $this->folios->charge($this->reservation->id, 500_000, '2026-11-10', 'room', $this->frontDesk->id);
            $this->folios->closeBusinessDate($this->property->id, '2026-11-10');

            expect(fn () => $this->payments->recordPayment(
                reservationId: $this->reservation->id,
                amountMinor: 500_000,
                method: 'cash',
                idempotencyKey: 'pay-closed-date',
                businessDate: '2026-11-10',
            ))->toThrow(ClosedBusinessDateException::class);

            // Posting on the next open business date succeeds.
            $paid = $this->payments->recordPayment(
                reservationId: $this->reservation->id,
                amountMinor: 500_000,
                method: 'cash',
                idempotencyKey: 'pay-open-date',
                businessDate: '2026-11-11',
            );

            expect($paid->status)->toBe('paid')
                ->and($this->folios->balance($this->reservation->id))->toBe(0);
        },
    );
});
