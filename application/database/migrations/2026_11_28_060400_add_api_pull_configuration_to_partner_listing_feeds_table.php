<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('partner_listing_feeds', function (Blueprint $table) {
            $table->string('endpoint_url', 2048)->nullable()->after('status');
            $table->string('auth_type', 30)->nullable()->after('endpoint_url');
            $table->string('auth_header_name', 100)->nullable()->after('auth_type');
            $table->text('encrypted_credentials')->nullable()->after('auth_header_name');
            $table->unsignedSmallInteger('sync_interval_minutes')->nullable()->after('encrypted_credentials');
            $table->timestamp('last_synced_at')->nullable()->after('last_ingested_at');
            $table->string('last_sync_status', 30)->nullable()->after('last_synced_at');
            $table->text('last_sync_error')->nullable()->after('last_sync_status');
        });
    }

    public function down(): void
    {
        Schema::table('partner_listing_feeds', function (Blueprint $table) {
            $table->dropColumn([
                'endpoint_url',
                'auth_type',
                'auth_header_name',
                'encrypted_credentials',
                'sync_interval_minutes',
                'last_synced_at',
                'last_sync_status',
                'last_sync_error',
            ]);
        });
    }
};
