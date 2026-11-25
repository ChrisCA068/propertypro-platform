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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('investment_id')->constrained('investments')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->enum('method', ['paystack', 'offline_bank_transfer']);
            $table->char('currency', 3);
            $table->decimal('amount', 15, 2);
            $table->enum('status', ['initiated', 'pending_verification', 'verified', 'failed', 'rejected'])->default('initiated');
            $table->string('idempotency_key', 64)->unique();

            // Paystack Gateway Fields
            $table->string('paystack_reference', 100)->nullable()->unique();
            $table->string('paystack_access_code', 100)->nullable();
            $table->string('paystack_channel', 50)->nullable();
            $table->json('paystack_response_payload')->nullable();
            $table->timestamp('paystack_verified_at')->nullable();

            // Offline Bank Transfer Fields
            $table->string('bank_name', 100)->nullable();
            $table->string('account_number_last4', 4)->nullable();
            $table->string('bank_reference', 100)->nullable();
            $table->date('transfer_date')->nullable();
            $table->string('receipt_disk', 50)->default('local');
            $table->string('receipt_file_path', 500)->nullable();
            $table->string('receipt_mime_type', 100)->nullable();
            $table->unsignedBigInteger('receipt_size_bytes')->nullable();

            // Administrative Review Fields
            $table->foreignId('reviewed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('reviewer_notes')->nullable();

            $table->timestamps();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['status'], 'idx_payments_status');
            $table->index(['method', 'status'], 'idx_payments_method_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
