<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Housekeeping tasks and room out-of-order ranges (task P2-12).
     */
    public function up(): void
    {
        Schema::create('housekeeping_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('room_unit_id')->constrained('room_units')->cascadeOnDelete();
            // checkout_clean, stayover_clean, deep_clean, inspection, maintenance.
            $table->string('type', 32);
            // pending, in_progress, completed, cancelled.
            $table->string('status', 24)->default('pending');
            // low, normal, high, urgent.
            $table->string('priority', 16)->default('normal');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on');
            $table->string('notes', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(
                ['organization_id', 'property_id', 'due_on', 'status'],
                'hk_tasks_org_prop_due_status_index',
            );
            $table->index(
                ['organization_id', 'assigned_to', 'status'],
                'hk_tasks_org_assignee_status_index',
            );
            $table->index(
                ['organization_id', 'room_unit_id', 'status'],
                'hk_tasks_org_room_status_index',
            );
        });

        Schema::create('room_out_of_order_ranges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('room_unit_id')->constrained('room_units')->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained('room_types')->cascadeOnDelete();
            $table->foreignId('inventory_block_id')->nullable()->constrained('inventory_blocks')->nullOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('reason', 255);
            // active, released.
            $table->string('status', 16)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(
                ['organization_id', 'property_id', 'status'],
                'ooo_org_prop_status_index',
            );
            $table->index(
                ['organization_id', 'room_unit_id', 'status', 'start_date', 'end_date'],
                'ooo_org_room_status_dates_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_out_of_order_ranges');
        Schema::dropIfExists('housekeeping_tasks');
    }
};
