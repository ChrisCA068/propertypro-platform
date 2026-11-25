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
        // 1. Currencies Table
        Schema::create('currencies', function (Blueprint $table) {
            $table->char('code', 3)->primary(); // e.g. USD, NGN, GBP, EUR
            $table->string('name', 50);
            $table->string('symbol', 10);
            $table->unsignedTinyInteger('decimal_places')->default(2);
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_default_reporting')->default(false);
            $table->timestamps();
        });

        // 2. Currency Exchange Rates Table
        Schema::create('currency_exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->char('source_currency', 3);
            $table->char('destination_currency', 3);
            $table->decimal('exchange_rate', 18, 8);
            $table->timestamp('effective_at');
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->foreign('source_currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->foreign('destination_currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['source_currency', 'destination_currency', 'effective_at'], 'idx_fx_rates_lookup');
        });

        // 3. Commission Configurations (Versioned & Audited)
        Schema::create('commission_configurations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedInteger('version');
            $table->string('name', 100);
            $table->decimal('generation_1_percent', 5, 4); // e.g. 0.0500 = 5.00%
            $table->decimal('generation_2_percent', 5, 4); // e.g. 0.0300 = 3.00%
            $table->decimal('generation_3_percent', 5, 4); // e.g. 0.0100 = 1.00%
            $table->decimal('max_total_pool_percent', 5, 4)->default(0.1500); // 15.00% safety guard
            $table->unsignedSmallInteger('holding_period_days')->default(30);
            $table->timestamp('effective_from');
            $table->timestamp('effective_to')->nullable();
            $table->boolean('is_active')->default(false);
            $table->string('change_reason', 255);
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'effective_from'], 'idx_comm_config_active');
        });

        // 4. Withdrawal Configurations (Per Currency, Monthly Limits, Flat + % Fees)
        Schema::create('withdrawal_configurations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->char('currency', 3);
            $table->unsignedInteger('version');
            $table->decimal('min_withdrawal_amount', 15, 2);
            $table->decimal('monthly_withdrawal_limit', 15, 2);
            $table->decimal('flat_fee', 15, 2)->default(0.00);
            $table->decimal('percentage_fee_rate', 5, 4)->default(0.0000); // e.g. 0.0150 = 1.5%
            $table->timestamp('effective_from');
            $table->timestamp('effective_to')->nullable();
            $table->boolean('is_active')->default(false);
            $table->string('change_reason', 255);
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['currency', 'is_active'], 'idx_withdr_config_curr');
        });

        // Add check constraint for commission pool safety if supported by database driver
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE commission_configurations ADD CONSTRAINT chk_comm_pool CHECK ((generation_1_percent + generation_2_percent + generation_3_percent) <= max_total_pool_percent)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('withdrawal_configurations');
        Schema::dropIfExists('commission_configurations');
        Schema::dropIfExists('currency_exchange_rates');
        Schema::dropIfExists('currencies');
    }
};
