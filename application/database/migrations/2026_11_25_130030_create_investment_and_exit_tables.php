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
        // 1. Property Exits (Capital Gains Realization Event)
        Schema::create('property_exits', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->char('currency', 3);
            $table->date('exit_date');
            $table->decimal('gross_exit_valuation', 15, 2);
            $table->decimal('total_acquisition_value', 15, 2);
            $table->decimal('gross_capital_gain', 15, 2);
            $table->decimal('total_deductions_expenses', 15, 2)->default(0.00);
            $table->decimal('net_distributable_proceeds', 15, 2);
            $table->enum('status', ['draft', 'approved', 'settled'])->default('draft');
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
        });

        // 2. Investments Table
        Schema::create('investments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->enum('investment_model', ['fractional', 'whole']);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->char('currency', 3);
            $table->unsignedInteger('units_count')->default(1);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('total_amount', 15, 2);
            $table->string('status', 50)->default('pending_payment');
            // pending_payment, escrow_held, allotted, active, exited, cancelled, refunded
            $table->enum('payment_method', ['paystack', 'offline_bank_transfer'])->nullable();
            $table->timestamp('reserved_until')->nullable();
            $table->timestamp('allotted_at')->nullable();
            $table->foreignId('exit_id')->nullable()->constrained('property_exits')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['status'], 'idx_investments_status');
            $table->index(['user_id', 'status'], 'idx_investments_user');
            $table->index(['property_id', 'status'], 'idx_investments_property');
        });

        // 3. Investment Exit Settlements (Per Investor Net Proceeds)
        Schema::create('investment_exit_settlements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('property_exit_id')->constrained('property_exits')->restrictOnDelete();
            $table->foreignId('investment_id')->nullable()->constrained('investments')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->char('currency', 3);
            $table->decimal('acquisition_amount', 15, 2);
            $table->decimal('ownership_percentage', 7, 4); // share percentage of property
            $table->decimal('gross_proceeds', 15, 2);
            $table->decimal('fees_deductions', 15, 2)->default(0.00);
            $table->decimal('net_proceeds_payable', 15, 2);
            $table->foreignId('ledger_journal_entry_id')->nullable()->constrained('ledger_journal_entries', 'id', 'fk_ies_journal_entry')->restrictOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['property_exit_id'], 'idx_exit_settlements_exit');
            $table->index(['investment_id'], 'idx_exit_settlements_inv');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('investment_exit_settlements');
        Schema::dropIfExists('investments');
        Schema::dropIfExists('property_exits');
    }
};
