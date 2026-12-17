<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Composite indexes backing the Reporting module's read-only queries (task P2-14).
     *
     * Every reporting query filters by `organization_id` (and `property_id` where
     * applicable) plus business date ranges. These additive indexes keep KPI,
     * revenue-breakdown, arrivals, departures, in-house, and cancellation queries
     * index-backed without scanning tenant tables.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->index(
                ['organization_id', 'property_id', 'arrival', 'status'],
                'reservations_org_prop_arrival_idx',
            );
            $table->index(
                ['organization_id', 'property_id', 'departure', 'status'],
                'reservations_org_prop_departure_idx',
            );
            $table->index(
                ['organization_id', 'property_id', 'status', 'arrival', 'departure'],
                'reservations_org_prop_status_dates_idx',
            );
        });

        Schema::table('folios', function (Blueprint $table): void {
            $table->index(
                ['organization_id', 'property_id', 'reservation_id'],
                'folios_org_prop_reservation_idx',
            );
        });

        Schema::table('folio_entries', function (Blueprint $table): void {
            $table->index(
                ['organization_id', 'business_date', 'type', 'folio_id'],
                'folio_entries_org_bdate_type_idx',
            );
        });

        Schema::table('reservation_events', function (Blueprint $table): void {
            $table->index(
                ['organization_id', 'reservation_id', 'type'],
                'reservation_events_org_res_type_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('reservation_events', function (Blueprint $table): void {
            $table->dropIndex('reservation_events_org_res_type_idx');
        });

        Schema::table('folio_entries', function (Blueprint $table): void {
            $table->dropIndex('folio_entries_org_bdate_type_idx');
        });

        Schema::table('folios', function (Blueprint $table): void {
            $table->dropIndex('folios_org_prop_reservation_idx');
        });

        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropIndex('reservations_org_prop_status_dates_idx');
            $table->dropIndex('reservations_org_prop_departure_idx');
            $table->dropIndex('reservations_org_prop_arrival_idx');
        });
    }
};
