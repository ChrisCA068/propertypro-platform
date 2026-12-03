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
        Schema::create('investment_instalments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('investment_id')->constrained('investments')->restrictOnDelete();
            $table->unsignedSmallInteger('instalment_number');
            $table->char('currency', 3)->default('NGN');
            $table->decimal('amount_due', 15, 2);
            $table->decimal('amount_paid', 15, 2)->default(0.00);
            $table->string('status', 40)->default('pending');
            $table->date('due_date');
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->unique(['investment_id', 'instalment_number'], 'uq_investment_instalments_number');
            $table->index(['investment_id', 'status'], 'idx_investment_instalments_status');
            $table->index(['status', 'due_date'], 'idx_investment_instalments_due');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('instalment_id')
                ->nullable()
                ->after('investment_id')
                ->constrained('investment_instalments')
                ->nullOnDelete();

            $table->index(['instalment_id', 'status'], 'idx_payments_instalment_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('idx_payments_instalment_status');
            $table->dropForeign(['instalment_id']);
            $table->dropColumn('instalment_id');
        });

        Schema::dropIfExists('investment_instalments');
    }
};
