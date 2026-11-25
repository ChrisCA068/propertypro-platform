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
        // 1. Enhance property_media table
        Schema::table('property_media', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->after('id')->unique();
            $table->string('title', 255)->nullable()->after('media_type');
            $table->string('external_url', 500)->nullable()->after('file_path');
            $table->string('file_path', 500)->nullable()->change();
            $table->string('file_name', 255)->nullable()->change();
            $table->string('file_mime_type', 100)->nullable()->change();
            $table->unsignedBigInteger('file_size_bytes')->nullable()->change();
        });

        // 2. Create property_inspections table
        Schema::create('property_inspections', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('inspection_date');
            $table->string('time_slot', 50);
            $table->unsignedInteger('attendees_count')->default(1);
            $table->string('status', 30)->default('pending'); // pending, confirmed, attended, cancelled
            $table->text('notes')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('confirmed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'inspection_date'], 'idx_insp_prop_date');
            $table->index(['user_id', 'status'], 'idx_insp_user_status');
            $table->index(['status', 'inspection_date'], 'idx_insp_status_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('property_inspections');

        Schema::table('property_media', function (Blueprint $table) {
            $table->dropColumn(['uuid', 'title', 'external_url']);
        });
    }
};
