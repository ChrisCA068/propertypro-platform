<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Commissions Table
        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('commission_configuration_id')->constrained('commission_configurations', 'id', 'fk_comm_config_id')->restrictOnDelete();
            $table->foreignId('investment_id')->constrained('investments')->restrictOnDelete();
            $table->foreignId('beneficiary_id')->constrained('users')->restrictOnDelete(); // Approved Agent Only
            $table->foreignId('investor_id')->constrained('users')->restrictOnDelete();    // Source Investor
            $table->unsignedTinyInteger('generation_depth');
            $table->char('currency', 3);
            $table->decimal('commission_rate_percent', 5, 4);
            $table->decimal('base_amount', 15, 2);
            $table->decimal('commission_amount', 15, 2);
            $table->unsignedSmallInteger('holding_period_days');
            $table->timestamp('hold_until');
            $table->string('status', 50)->default('pending_hold');
            // pending_hold, approved, credited_to_ledger, forfeited, clawback
            $table->foreignId('ledger_journal_entry_id')->nullable()->constrained('ledger_journal_entries', 'id', 'fk_comm_journal_entry')->restrictOnDelete();
            $table->timestamp('matured_at')->nullable();
            $table->timestamps();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['beneficiary_id', 'status'], 'idx_commissions_beneficiary');
            $table->index(['status', 'hold_until'], 'idx_commissions_hold');
        });

        // 2. Withdrawal Requests Table
        Schema::create('withdrawal_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('withdrawal_configuration_id')->constrained('withdrawal_configurations', 'id', 'fk_wreq_config_id')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->char('currency', 3);
            $table->decimal('requested_amount', 15, 2);
            $table->decimal('flat_fee', 15, 2)->default(0.00);
            $table->decimal('percentage_fee_rate', 5, 4)->default(0.0000);
            $table->decimal('fee_amount', 15, 2)->default(0.00);
            $table->decimal('net_payout_amount', 15, 2);
            $table->enum('payout_method', ['bank_wire', 'paystack_transfer', 'ach']);
            $table->text('payout_details_encrypted');
            $table->enum('status', ['pending_review', 'compliance_approved', 'processing', 'completed', 'rejected', 'cancelled'])->default('pending_review');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('payout_reference', 100)->nullable();
            $table->foreignId('ledger_lock_entry_id')->constrained('ledger_journal_entries', 'id', 'fk_wreq_lock_id')->restrictOnDelete();
            $table->foreignId('ledger_settlement_entry_id')->nullable()->constrained('ledger_journal_entries', 'id', 'fk_wreq_settle_id')->restrictOnDelete();
            $table->timestamps();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['user_id', 'currency', 'created_at'], 'idx_withdrawals_user_month');
            $table->index(['status'], 'idx_withdrawals_status');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE commissions ADD CONSTRAINT chk_commission_depth CHECK (generation_depth IN (1, 2, 3))');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('withdrawal_requests');
        Schema::dropIfExists('commissions');
    }
};
