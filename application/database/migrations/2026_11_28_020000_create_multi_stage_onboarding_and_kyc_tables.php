<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('date_of_birth')->nullable()->after('phone');
            $table->string('residential_address', 500)->nullable()->after('date_of_birth');
            $table->string('state', 100)->nullable()->after('residential_address');
            $table->string('lga', 100)->nullable()->after('state');
            $table->string('city', 100)->nullable()->after('lga');
            $table->string('nationality', 100)->default('Nigeria')->after('city');
            $table->string('profile_photo_disk', 50)->nullable()->after('nationality');
            $table->string('profile_photo_path', 500)->nullable()->after('profile_photo_disk');
        });

        Schema::table('agent_profiles', function (Blueprint $table) {
            $table->string('bank_name', 120)->nullable()->after('country');
            $table->string('bank_code', 20)->nullable()->after('bank_name');
            $table->text('account_number_encrypted')->nullable()->after('bank_code');
            $table->string('account_number_last4', 4)->nullable()->after('account_number_encrypted');
            $table->string('account_name', 180)->nullable()->after('account_number_last4');
            $table->string('bank_verification_status', 40)->default('unverified')->after('account_name');
            $table->timestamp('bank_verified_at')->nullable()->after('bank_verification_status');
            $table->string('bank_verification_reference', 120)->nullable()->after('bank_verified_at');
        });

        Schema::table('kyc_profiles', function (Blueprint $table) {
            $table->string('nin_hash', 64)->nullable()->after('verification_level');
            $table->string('bvn_hash', 64)->nullable()->after('nin_hash');
            $table->string('identity_verification_reference', 120)->nullable()->after('bvn_hash');
            $table->timestamp('identity_verified_at')->nullable()->after('identity_verification_reference');
            $table->timestamp('submitted_at')->nullable()->after('identity_verified_at');

            $table->index('nin_hash', 'idx_kyc_nin_hash');
        });

        Schema::create('registration_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->char('token_hash', 64)->unique();
            $table->string('account_type', 20); // investor | agent
            $table->string('referral_code', 32)->nullable();
            $table->foreignId('sponsor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('current_stage')->default(1);
            $table->unsignedTinyInteger('max_completed_stage')->default(0);
            $table->string('email', 255)->nullable();
            $table->string('phone', 30)->nullable();
            $table->longText('payload_encrypted')->nullable();
            $table->json('temp_files_json')->nullable();
            $table->string('status', 30)->default('in_progress'); // in_progress | submitted | expired
            $table->foreignId('completed_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['status', 'expires_at'], 'idx_reg_session_status_exp');
            $table->index('email', 'idx_reg_session_email');
        });

        Schema::create('user_consents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('registration_session_id')->nullable()->constrained('registration_sessions')->nullOnDelete();
            $table->string('consent_type', 60);
            $table->string('agreement_version', 32);
            $table->boolean('accepted')->default(true);
            $table->timestamp('accepted_at');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'consent_type'], 'idx_user_consent_type');
        });

        Schema::create('kyc_requirement_configs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('account_type', 20); // investor | agent
            $table->string('document_type', 60);
            $table->string('label', 120);
            $table->string('description', 255)->nullable();
            $table->boolean('is_required')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(1);
            $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['account_type', 'document_type'], 'uq_kyc_req_type_doc');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kyc_requirement_configs');
        Schema::dropIfExists('user_consents');
        Schema::dropIfExists('registration_sessions');

        Schema::table('kyc_profiles', function (Blueprint $table) {
            $table->dropIndex('idx_kyc_nin_hash');
            $table->dropColumn(['nin_hash', 'bvn_hash', 'identity_verification_reference', 'identity_verified_at', 'submitted_at']);
        });

        Schema::table('agent_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'bank_name',
                'bank_code',
                'account_number_encrypted',
                'account_number_last4',
                'account_name',
                'bank_verification_status',
                'bank_verified_at',
                'bank_verification_reference',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'date_of_birth',
                'residential_address',
                'state',
                'lga',
                'city',
                'nationality',
                'profile_photo_disk',
                'profile_photo_path',
            ]);
        });
    }
};
