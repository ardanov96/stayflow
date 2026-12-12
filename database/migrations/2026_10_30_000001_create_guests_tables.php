<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Guest profiles and encrypted identity documents (task P2-07).
     *
     * Sensitive fields (`notes`, `guest_identity_documents.number`) are stored
     * as encrypted text via Eloquent casts and are never indexed for search.
     */
    public function up(): void
    {
        Schema::create('guests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();

            $table->string('first_name', 120);
            $table->string('last_name', 120);
            $table->string('email', 255)->nullable();
            $table->string('email_normalized', 255)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('phone_e164', 32)->nullable();
            $table->string('country', 2)->nullable();
            $table->string('language', 8)->default('en');

            // Encrypted at rest via Eloquent cast.
            $table->text('notes')->nullable();

            $table->foreignId('merged_into_id')->nullable()->constrained('guests')->nullOnDelete();
            $table->timestamp('merged_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'email_normalized'], 'guests_org_email_index');
            $table->index(['organization_id', 'phone_e164'], 'guests_org_phone_index');
            $table->index(['organization_id', 'last_name', 'first_name'], 'guests_org_name_index');
            $table->index(['organization_id', 'merged_into_id'], 'guests_org_merged_index');
        });

        Schema::create('guest_identity_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('guest_id')->constrained('guests')->cascadeOnDelete();

            // passport, national_id, driving_license, residence_permit
            $table->string('type', 32);
            // Encrypted at rest via Eloquent cast; never indexed or logged.
            $table->text('number');
            $table->string('country', 2)->nullable();
            $table->date('expiry')->nullable();

            $table->timestamps();

            $table->index(['organization_id', 'guest_id'], 'guest_identity_docs_org_guest_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_identity_documents');
        Schema::dropIfExists('guests');
    }
};
