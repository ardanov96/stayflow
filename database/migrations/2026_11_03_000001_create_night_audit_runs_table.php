<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Night audit runs and persisted daily audit reports (task P2-13).
     *
     * UNIQUE(property_id, business_date) guarantees at most one completed
     * night audit close per property operating day.
     */
    public function up(): void
    {
        Schema::create('night_audit_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->date('business_date');
            $table->date('next_business_date');
            $table->string('currency', 3);
            $table->string('status', 16)->default('completed');

            $table->unsignedInteger('in_house_count')->default(0);
            $table->unsignedInteger('room_charges_posted_count')->default(0);
            $table->unsignedInteger('room_charges_skipped_count')->default(0);
            $table->bigInteger('room_charges_posted_minor')->default(0);

            $table->bigInteger('total_room_charges_minor')->default(0);
            $table->bigInteger('total_taxes_minor')->default(0);
            $table->bigInteger('total_other_charges_minor')->default(0);
            $table->bigInteger('total_payments_minor')->default(0);
            $table->bigInteger('total_refunds_minor')->default(0);
            $table->bigInteger('net_folio_movement_minor')->default(0);

            $table->unsignedInteger('open_folios_count')->default(0);
            $table->bigInteger('open_folios_balance_minor')->default(0);

            $table->json('report_snapshot');
            $table->foreignId('run_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at');
            $table->timestamps();

            $table->unique(['property_id', 'business_date'], 'night_audit_runs_property_date_unique');
            $table->index(['organization_id', 'property_id', 'business_date'], 'night_audit_runs_org_prop_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('night_audit_runs');
    }
};
