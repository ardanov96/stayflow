<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Staff invitations for organization/property role onboarding (task P2-15).
     *
     * Stores only a SHA-256 hash of the invitation token — plaintext tokens are
     * never persisted in the database or written to logs.
     */
    public function up(): void
    {
        Schema::create('staff_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->constrained('properties')->nullOnDelete();
            $table->string('email', 255);
            $table->string('role', 32);
            $table->string('token_hash', 64)->unique('staff_invitations_token_hash_unique');
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'email'], 'staff_invitations_org_email_index');
            $table->index(['organization_id', 'expires_at'], 'staff_invitations_org_expires_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invitations');
    }
};
