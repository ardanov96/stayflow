<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The occupancy of a physical room (task P2-08).
     *
     * The cleanliness of a room and its occupancy are two different things
     * (docs/DOMAIN_MODEL.md section 2): a room can be occupied and still
     * be clean, and a room that was occupied is dirty once the guest
     * left.
     */
    public function up(): void
    {
        Schema::table('room_units', function (Blueprint $table): void {
            $table->string('occupancy_state', 16)->default('vacant')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('room_units', function (Blueprint $table): void {
            $table->dropColumn('occupancy_state');
        });
    }
};