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
        Schema::create('property_rental_distributions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->date('period_start_date');
            $table->date('period_end_date');
            $table->date('distribution_date');
            $table->string('currency', 3)->default('NGN');
            $table->decimal('gross_rental_revenue', 15, 2);
            $table->decimal('operating_expenses', 15, 2)->default(0.00);
            $table->decimal('management_fees', 15, 2)->default(0.00);
            $table->decimal('net_operating_income', 15, 2);
            $table->decimal('statutory_tax_rate', 6, 4)->default(0.1000); // 10% Withholding Tax
            $table->decimal('total_tax_withheld', 15, 2)->default(0.00);
            $table->decimal('net_distributable_dividends', 15, 2);
            $table->string('status', 30)->default('draft'); // draft, calculated, approved, distributed
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('ledger_journal_entry_id')->nullable()->constrained('ledger_journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'status'], 'idx_rent_dist_prop_status');
            $table->index(['distribution_date'], 'idx_rent_dist_date');
        });

        Schema::create('property_rental_settlements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('rental_distribution_id')->constrained('property_rental_distributions')->cascadeOnDelete();
            $table->foreignId('ownership_record_id')->constrained('property_ownership_records')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->decimal('ownership_percentage', 9, 6);
            $table->decimal('gross_dividend', 15, 2);
            $table->decimal('withholding_tax', 15, 2);
            $table->decimal('net_dividend_payable', 15, 2);
            $table->string('status', 30)->default('pending'); // pending, credited
            $table->timestamp('credited_at')->nullable();
            $table->timestamps();

            $table->index(['rental_distribution_id', 'user_id'], 'idx_rent_settle_dist_user');
            $table->index(['ownership_record_id'], 'idx_rent_settle_owner_rec');
            $table->index(['user_id', 'status'], 'idx_rent_settle_user_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('property_rental_settlements');
        Schema::dropIfExists('property_rental_distributions');
    }
};
