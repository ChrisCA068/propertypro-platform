<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->binary('uuid');
            $table->string('name', 200);
            $table->string('slug', 220)->unique();
            $table->string('partner_type', 40)->default('agency');
            $table->string('registration_number', 100)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('business_address')->nullable();
            $table->foreignId('country_id')->nullable()->constrained('countries')->restrictOnDelete();
            $table->foreignId('state_id')->nullable()->constrained('states')->restrictOnDelete();
            $table->foreignId('lga_id')->nullable()->constrained('lgas')->restrictOnDelete();
            $table->foreignId('locality_id')->nullable()->constrained('localities')->restrictOnDelete();
            $table->foreignId('district_id')->nullable()->constrained('districts')->restrictOnDelete();
            $table->string('verification_status', 40)->default('pending');
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index('verification_status', 'idx_partners_verification_status');
            $table->index(['country_id', 'state_id', 'lga_id'], 'idx_partners_country_state_lga');
            $table->index(['locality_id', 'district_id'], 'idx_partners_locality_district');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `partners` MODIFY `uuid` BINARY(16) NOT NULL');
        }

        Schema::table('partners', fn (Blueprint $table) => $table->unique('uuid', 'partners_uuid_unique'));

        Schema::create('partner_users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 30)->default('member');
            $table->string('status', 30)->default('invited');
            $table->foreignId('invited_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['partner_id', 'user_id'], 'uq_partner_users_partner_user');
            $table->index(['user_id', 'status'], 'idx_partner_users_user_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_users');
        Schema::dropIfExists('partners');
    }
};
