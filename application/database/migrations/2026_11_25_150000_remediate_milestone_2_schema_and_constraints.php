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
        // 1. Correct precision and add return-of-capital & net-gain/loss columns in investment_exit_settlements
        Schema::table('investment_exit_settlements', function (Blueprint $table) {
            $table->decimal('ownership_percentage', 9, 6)->change();
            $table->decimal('return_of_capital', 15, 2)->default(0.00)->after('acquisition_amount');
            $table->decimal('investor_net_gain_or_loss', 15, 2)->default(0.00)->after('allocated_gain_or_loss');
        });

        // 2. Add composite uniqueness constraint on commissions to guarantee calculation idempotency
        Schema::table('commissions', function (Blueprint $table) {
            $table->unique(
                ['investment_id', 'beneficiary_id', 'generation_depth'],
                'uq_comm_inv_beneficiary_depth'
            );
        });

        // 3. Set default property currency to NGN
        Schema::table('properties', function (Blueprint $table) {
            $table->char('currency', 3)->default('NGN')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->char('currency', 3)->default('USD')->change();
        });

        Schema::table('commissions', function (Blueprint $table) {
            $table->index('investment_id', 'commissions_investment_id_foreign');
            $table->dropUnique('uq_comm_inv_beneficiary_depth');
        });

        Schema::table('investment_exit_settlements', function (Blueprint $table) {
            $table->dropColumn(['return_of_capital', 'investor_net_gain_or_loss']);
            $table->decimal('ownership_percentage', 7, 4)->change();
        });
    }
};
