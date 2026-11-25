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
        // 1. Ledger Accounts (Chart of Accounts)
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('account_number', 64)->unique();
            $table->string('name', 150);
            $table->string('type', 30); // asset, liability, equity, revenue, expense
            $table->char('currency', 3);
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 30)->default('active'); // active, frozen, closed
            $table->timestamps();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['user_id', 'currency', 'type'], 'idx_ledger_acc_user_curr');
        });

        // 2. Ledger Journal Entries (Headers)
        Schema::create('ledger_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('entry_number', 64)->unique();
            $table->char('currency', 3);
            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('description', 255);
            $table->timestamp('posted_at');
            $table->foreignId('created_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['reference_type', 'reference_id'], 'idx_journal_ref');
            $table->index(['currency', 'posted_at'], 'idx_journal_curr_posted');
        });

        // 3. Ledger Postings (Lines - Debits and Credits)
        Schema::create('ledger_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('ledger_journal_entries')->restrictOnDelete();
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->enum('direction', ['debit', 'credit']);
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3);
            $table->timestamps();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['ledger_account_id', 'direction'], 'idx_postings_acc_dir');
        });

        // 4. Foreign Exchange Conversions
        Schema::create('foreign_exchange_conversions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->char('source_currency', 3);
            $table->char('destination_currency', 3);
            $table->decimal('source_amount', 15, 2);
            $table->decimal('destination_amount', 15, 2);
            $table->decimal('exchange_rate', 18, 8);
            $table->decimal('fee_amount', 15, 2)->default(0.00);
            $table->foreignId('source_journal_entry_id')->constrained('ledger_journal_entries', 'id', 'fk_fxc_src_entry')->restrictOnDelete();
            $table->foreignId('destination_journal_entry_id')->constrained('ledger_journal_entries', 'id', 'fk_fxc_dst_entry')->restrictOnDelete();
            $table->timestamp('converted_at');
            $table->timestamps();

            $table->foreign('source_currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->foreign('destination_currency')->references('code')->on('currencies')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('foreign_exchange_conversions');
        Schema::dropIfExists('ledger_postings');
        Schema::dropIfExists('ledger_journal_entries');
        Schema::dropIfExists('ledger_accounts');
    }
};
