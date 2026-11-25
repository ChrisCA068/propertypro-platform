<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('kyc_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('kyc_status', 50)->default('unsubmitted');
            $table->string('verification_level', 50)->default('tier_1');
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('reviewer_notes')->nullable();
            $table->timestamps();

            $table->index(['kyc_status', 'created_at'], 'idx_kyc_status_created');
        });

        Schema::create('kyc_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kyc_profile_id')->constrained('kyc_profiles')->cascadeOnDelete();
            $table->string('document_type', 50);
            $table->text('document_number_encrypted')->nullable()->comment('AES-256 encrypted at rest');
            $table->string('file_disk', 50)->default('private_kyc');
            $table->string('file_path', 500);
            $table->string('file_mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->nullable();
            $table->string('document_status', 50)->default('pending_review');
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['document_status', 'created_at'], 'idx_doc_status_created');
        });

        Schema::create('kyc_document_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kyc_document_id')->constrained('kyc_documents')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('accessed_at')->useCurrent();

            $table->index(['kyc_document_id', 'accessed_at'], 'idx_doc_accessed');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kyc_document_access_logs');
        Schema::dropIfExists('kyc_documents');
        Schema::dropIfExists('kyc_profiles');
    }
};
