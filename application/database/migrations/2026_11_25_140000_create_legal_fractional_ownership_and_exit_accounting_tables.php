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
        // 1. Update Currency default reporting
        DB::table('currencies')->where('code', 'USD')->update(['is_default_reporting' => false]);
        DB::table('currencies')->where('code', 'NGN')->update(['is_default_reporting' => true]);

        // 2. Ensure Withdrawal Minimum NGN 10,000 in existing records
        DB::table('withdrawal_configurations')
            ->where('currency', 'NGN')
            ->update(['min_withdrawal_amount' => 10000.00]);

        // 3. Add Legal Clearance and Title fields to Properties Table
        Schema::table('properties', function (Blueprint $table) {
            $table->enum('ownership_structure', [
                'direct_deed_of_assignment',
                'spv_shareholding',
                'trust_beneficiary',
                'tenancy_in_common',
                'contractual_subdivided_title'
            ])->default('direct_deed_of_assignment')->after('investment_model');

            $table->decimal('total_legal_ownership_percent', 9, 6)->default(100.000000)->after('ownership_structure');
            $table->decimal('allocated_legal_ownership_percent', 9, 6)->default(0.000000)->after('total_legal_ownership_percent');

            $table->enum('legal_clearance_status', [
                'pending_due_diligence',
                'title_verified',
                'cleared_for_fractional_sale',
                'restricted_legal_hold'
            ])->default('pending_due_diligence')->after('allocated_legal_ownership_percent');

            $table->string('title_document_type', 100)->nullable()->after('legal_clearance_status');
            $table->string('title_registration_number', 100)->nullable()->after('title_document_type');
            $table->string('issuing_land_registry', 100)->nullable()->after('title_registration_number');
            $table->text('regulatory_framework_notes')->nullable()->after('issuing_land_registry');
            $table->foreignId('legal_counsel_signoff_by')->nullable()->after('regulatory_framework_notes')
                ->constrained('users', 'id', 'fk_prop_legal_signoff')->restrictOnDelete();
            $table->timestamp('legal_cleared_at')->nullable()->after('legal_counsel_signoff_by');

            $table->index('legal_clearance_status', 'idx_prop_legal_clearance');
        });

        // 4. Create Formal Legal Ownership Register
        Schema::create('property_ownership_records', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('certificate_number', 50)->unique();
            $table->foreignId('property_id')->constrained('properties', 'id', 'fk_por_property')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users', 'id', 'fk_por_user')->restrictOnDelete();
            $table->foreignId('investment_id')->nullable()->constrained('investments', 'id', 'fk_por_inv')->restrictOnDelete();

            $table->decimal('ownership_percentage', 9, 6);
            $table->unsignedInteger('units_count')->nullable();
            $table->decimal('acquisition_value', 15, 2);
            $table->timestamp('acquisition_date');

            $table->enum('status', [
                'proposed',
                'pending_documentation',
                'legally_confirmed',
                'transferred',
                'terminated'
            ])->default('proposed');

            $table->string('legal_instrument_type', 100);
            $table->string('legal_registration_reference', 100)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('terminated_at')->nullable();
            $table->foreignId('transferred_to_record_id')->nullable()->constrained('property_ownership_records', 'id', 'fk_por_transfer')->restrictOnDelete();

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'status'], 'idx_por_prop_status');
            $table->index(['user_id', 'status'], 'idx_por_user_status');
        });

        // 5. Auditable Ownership Transaction Log
        Schema::create('property_ownership_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('property_id')->constrained('properties', 'id', 'fk_pot_prop')->restrictOnDelete();
            $table->foreignId('from_ownership_record_id')->nullable()->constrained('property_ownership_records', 'id', 'fk_pot_from_rec')->restrictOnDelete();
            $table->foreignId('to_ownership_record_id')->nullable()->constrained('property_ownership_records', 'id', 'fk_pot_to_rec')->restrictOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users', 'id', 'fk_pot_from_user')->restrictOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users', 'id', 'fk_pot_to_user')->restrictOnDelete();

            $table->enum('transaction_type', [
                'initial_acquisition',
                'secondary_transfer',
                'legal_correction',
                'estate_transmission',
                'exit_liquidation'
            ]);

            $table->decimal('ownership_percentage', 9, 6);
            $table->unsignedInteger('units_count')->nullable();
            $table->decimal('consideration_amount', 15, 2)->default(0.00);
            $table->char('currency', 3)->default('NGN');
            $table->date('effective_date');
            $table->string('legal_instrument_reference', 100)->nullable();
            $table->foreignId('performed_by_id')->constrained('users', 'id', 'fk_pot_performer')->restrictOnDelete();
            $table->text('audit_notes');
            $table->timestamps();

            $table->foreign('currency', 'fk_pot_currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['property_id', 'created_at'], 'idx_pot_prop_date');
        });

        // 6. Ownership Document Vault
        Schema::create('ownership_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('ownership_record_id')->constrained('property_ownership_records', 'id', 'fk_doc_record')->cascadeOnDelete();
            $table->enum('document_type', [
                'deed_of_assignment',
                'contract_of_sale',
                'spv_share_certificate',
                'trust_deed_certificate',
                'fractional_allocation_schedule',
                'stamp_duty_receipt',
                'title_perfection_filing'
            ]);
            $table->string('title', 255);
            $table->string('file_disk', 50)->default('private');
            $table->string('file_path', 500);
            $table->char('file_hash_sha256', 64);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size_bytes');
            $table->boolean('is_executed')->default(false);
            $table->timestamp('executed_at')->nullable();
            $table->foreignId('uploaded_by_id')->constrained('users', 'id', 'fk_doc_uploader')->restrictOnDelete();
            $table->timestamps();

            $table->index(['ownership_record_id', 'document_type'], 'idx_docs_rec_type');
        });

        // 7. Ownership Document Access Audit Log
        Schema::create('ownership_document_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('ownership_documents', 'id', 'fk_doc_log_doc')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users', 'id', 'fk_doc_log_user')->restrictOnDelete();
            $table->string('ip_address', 45);
            $table->text('user_agent');
            $table->enum('access_action', ['metadata_view', 'file_preview', 'file_download']);
            $table->string('access_reason', 255)->nullable();
            $table->timestamp('accessed_at')->useCurrent();

            $table->index(['document_id', 'accessed_at'], 'idx_doc_log_audit');
        });

        // 8. Exit Expense Categories
        Schema::create('exit_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 100);
            $table->decimal('default_percentage_rate', 5, 4);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_id')->constrained('users', 'id', 'fk_eec_creator')->restrictOnDelete();
            $table->timestamps();
        });

        // 9. Property Exit Expense Lines
        Schema::create('property_exit_expense_lines', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('property_exit_id')->constrained('property_exits', 'id', 'fk_peel_exit')->cascadeOnDelete();
            $table->string('category_name', 100);
            $table->decimal('percentage_rate', 5, 4);
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });

        // 10. Property Exit Tax Lines
        Schema::create('property_exit_tax_lines', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('property_exit_id')->constrained('property_exits', 'id', 'fk_petl_exit')->cascadeOnDelete();
            $table->string('tax_name', 100);
            $table->decimal('tax_rate_percent', 5, 4)->nullable();
            $table->decimal('taxable_base_amount', 15, 2);
            $table->decimal('tax_amount', 15, 2);
            $table->timestamps();
        });

        // 11. Add Exit Accounting Columns to Property Exits
        Schema::table('property_exits', function (Blueprint $table) {
            $table->decimal('current_valuation', 15, 2)->nullable()->after('exit_date');
            $table->decimal('total_acquisition_cost', 15, 2)->nullable()->after('current_valuation');
            $table->decimal('gross_gain_or_loss', 15, 2)->nullable()->after('total_acquisition_cost');
            $table->decimal('total_exit_expenses', 15, 2)->nullable()->after('gross_gain_or_loss');
            $table->decimal('total_taxes', 15, 2)->nullable()->after('total_exit_expenses');
            $table->string('tax_rule_reference', 100)->nullable()->after('status');
        });

        // 12. Add Legal Ownership Register Columns to Investment Exit Settlements
        Schema::table('investment_exit_settlements', function (Blueprint $table) {
            $table->foreignId('ownership_record_id')->nullable()->after('property_exit_id')
                ->constrained('property_ownership_records', 'id', 'fk_ies_owner_rec')->restrictOnDelete();
            $table->string('certificate_number', 50)->nullable()->after('ownership_record_id');
            $table->decimal('allocated_gross_valuation', 15, 2)->nullable()->after('ownership_percentage');
            $table->decimal('allocated_gain_or_loss', 15, 2)->nullable()->after('allocated_gross_valuation');
            $table->decimal('allocated_expenses', 15, 2)->nullable()->after('allocated_gain_or_loss');
            $table->decimal('allocated_taxes', 15, 2)->nullable()->after('allocated_expenses');
        });

        // 13. Add Ownership Record Pointer to Investments Table
        Schema::table('investments', function (Blueprint $table) {
            $table->foreignId('ownership_record_id')->nullable()->after('payment_method')
                ->constrained('property_ownership_records', 'id', 'fk_inv_owner_rec')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('investments', function (Blueprint $table) {
            $table->dropForeign('fk_inv_owner_rec');
            $table->dropColumn('ownership_record_id');
        });

        Schema::table('investment_exit_settlements', function (Blueprint $table) {
            $table->dropForeign('fk_ies_owner_rec');
            $table->dropColumn([
                'ownership_record_id',
                'certificate_number',
                'allocated_gross_valuation',
                'allocated_gain_or_loss',
                'allocated_expenses',
                'allocated_taxes'
            ]);
        });

        Schema::table('property_exits', function (Blueprint $table) {
            $table->dropColumn([
                'current_valuation',
                'total_acquisition_cost',
                'gross_gain_or_loss',
                'total_exit_expenses',
                'total_taxes',
                'tax_rule_reference'
            ]);
        });

        Schema::dropIfExists('property_exit_tax_lines');
        Schema::dropIfExists('property_exit_expense_lines');
        Schema::dropIfExists('exit_expense_categories');
        Schema::dropIfExists('ownership_document_access_logs');
        Schema::dropIfExists('ownership_documents');
        Schema::dropIfExists('property_ownership_transactions');
        Schema::dropIfExists('property_ownership_records');

        Schema::table('properties', function (Blueprint $table) {
            $table->dropForeign('fk_prop_legal_signoff');
            $table->dropIndex('idx_prop_legal_clearance');
            $table->dropColumn([
                'ownership_structure',
                'total_legal_ownership_percent',
                'allocated_legal_ownership_percent',
                'legal_clearance_status',
                'title_document_type',
                'title_registration_number',
                'issuing_land_registry',
                'regulatory_framework_notes',
                'legal_counsel_signoff_by',
                'legal_cleared_at'
            ]);
        });
    }
};
