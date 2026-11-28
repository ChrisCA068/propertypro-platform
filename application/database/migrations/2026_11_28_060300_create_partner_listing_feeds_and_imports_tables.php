<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('partner_listing_feeds', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->binary('uuid');
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('source_type', 30)->default('json_push');
            $table->string('status', 30)->default('active');
            $table->timestamp('last_ingested_at')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['partner_id', 'status'], 'idx_partner_feeds_partner_status');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `partner_listing_feeds` MODIFY `uuid` BINARY(16) NOT NULL');
        }

        Schema::table('partner_listing_feeds', fn (Blueprint $table) => $table->unique('uuid', 'partner_listing_feeds_uuid_unique'));

        Schema::create('partner_listing_imports', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('partner_listing_feed_id')->constrained('partner_listing_feeds')->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('external_listing_id', 120);
            $table->foreignId('property_id')->nullable()->constrained('properties')->nullOnDelete();
            $table->char('payload_hash', 64);
            $table->string('status', 30);
            $table->text('error_message')->nullable();
            $table->json('raw_payload');
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->unique(['partner_id', 'external_listing_id'], 'uq_partner_listing_imports_partner_ext');
            $table->index(['partner_listing_feed_id', 'status'], 'idx_partner_imports_feed_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_listing_imports');
        Schema::dropIfExists('partner_listing_feeds');
    }
};
