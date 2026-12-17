<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Expand payments for staff-recorded payments, deposits, and refund approvals (task P2-11).
     *
     * Backward-compatible (expand-only): existing rows default to kind = 'payment'
     * with nullable linkage, metadata, and approval columns.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            // payment, deposit, refund.
            $table->string('kind', 16)->default('payment')->after('folio_id');
            // Link to the append-only ledger entry once posted (null while pending approval or rejected).
            $table->foreignId('folio_entry_id')
                ->nullable()
                ->after('kind')
                ->constrained('folio_entries')
                ->nullOnDelete();
            // Optional link from a refund back to the original payment/deposit it refunds.
            $table->foreignId('original_payment_id')
                ->nullable()
                ->after('folio_entry_id')
                ->constrained('payments')
                ->nullOnDelete();
            $table->date('business_date')->nullable()->after('currency');
            // Non-sensitive staff reference (bank transfer ref, POS approval code, cash receipt no).
            // Never store raw card data (PCI SAQ-A).
            $table->string('reference', 128)->nullable()->after('gateway_ref');
            $table->string('notes', 500)->nullable()->after('reference');
            $table->foreignId('recorded_by')
                ->nullable()
                ->after('idempotency_key')
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('approved_by')
                ->nullable()
                ->after('recorded_by')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->foreignId('rejected_by')
                ->nullable()
                ->after('approved_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('rejected_by');
            $table->string('rejection_reason', 500)->nullable()->after('rejected_at');

            $table->index(['organization_id', 'folio_id', 'kind'], 'payments_org_folio_kind_index');
            $table->index(['organization_id', 'status'], 'payments_org_status_index');
            $table->index('original_payment_id', 'payments_original_payment_index');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_org_folio_kind_index');
            $table->dropIndex('payments_org_status_index');
            $table->dropIndex('payments_original_payment_index');

            $table->dropConstrainedForeignId('rejected_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropConstrainedForeignId('original_payment_id');
            $table->dropConstrainedForeignId('folio_entry_id');

            $table->dropColumn([
                'kind',
                'business_date',
                'reference',
                'notes',
                'approved_at',
                'rejected_at',
                'rejection_reason',
            ]);
        });
    }
};
