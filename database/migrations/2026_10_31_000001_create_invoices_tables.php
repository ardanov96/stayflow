<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invoices and row-locked per-property gapless numbering sequences (task P2-10).
     *
     * Invariant 5 (docs/DOMAIN_MODEL.md §3): invoice numbers are unique and
     * gapless per property. The sequence counter is locked with `FOR UPDATE`
     * inside the same transaction that writes the invoice row.
     */
    public function up(): void
    {
        Schema::create('invoice_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['property_id', 'year'], 'invoice_sequences_property_year_unique');
            $table->index(['organization_id', 'property_id'], 'invoice_sequences_org_property_index');
        });

        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('folio_id')->constrained('folios')->cascadeOnDelete();
            $table->foreignId('reservation_id')->constrained('reservations')->cascadeOnDelete();

            // Gapless human-readable invoice number per property (e.g. INV-2026-000001).
            $table->string('number', 40);
            $table->unsignedSmallInteger('sequence_year');
            $table->unsignedBigInteger('sequence_number');

            $table->string('locale', 8)->default('en');
            $table->string('currency', 3);

            $table->bigInteger('subtotal_minor')->default(0);
            $table->bigInteger('tax_total_minor')->default(0);
            $table->bigInteger('service_charge_total_minor')->default(0);
            $table->bigInteger('payments_total_minor')->default(0);
            $table->bigInteger('balance_due_minor')->default(0);

            // Immutable snapshot of line items, tax breakdown, and totals at issuance.
            $table->json('totals_snapshot');

            // Path on the private MediaStorage disk (never publicly reachable).
            $table->string('pdf_path', 255);

            $table->timestamp('issued_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['property_id', 'number'], 'invoices_property_number_unique');
            $table->unique(['property_id', 'sequence_year', 'sequence_number'], 'invoices_property_sequence_unique');
            $table->index(['organization_id', 'folio_id'], 'invoices_org_folio_index');
            $table->index(['organization_id', 'reservation_id'], 'invoices_org_reservation_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_sequences');
    }
};
