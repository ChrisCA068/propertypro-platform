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
        // 1. Properties Table
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('title', 255);
            $table->string('slug', 255)->unique();
            $table->string('property_type', 50); // residential, commercial, industrial, land, mixed_use
            $table->enum('investment_model', ['fractional', 'whole', 'hybrid'])->default('fractional');
            $table->string('status', 50)->default('draft'); // draft, coming_soon, active, fully_funded, under_management, exited, archived
            $table->char('currency', 3)->default('USD');
            $table->decimal('price_total', 15, 2);
            $table->decimal('price_per_unit', 15, 2)->nullable();
            $table->unsignedInteger('total_units')->nullable();
            $table->unsignedInteger('available_units')->nullable();
            $table->decimal('min_investment_amount', 15, 2);
            $table->decimal('max_investment_amount', 15, 2)->nullable();
            $table->unsignedSmallInteger('projected_tenure_months')->nullable();
            $table->string('location_address', 255);
            $table->string('location_city', 100);
            $table->string('location_state', 100);
            $table->string('location_country', 100);
            $table->string('location_postal_code', 30)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->longText('description');
            $table->json('features')->nullable();
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['investment_model', 'status'], 'idx_properties_model_status');
            $table->index(['property_type', 'location_city'], 'idx_properties_type_city');
            $table->index(['status', 'published_at'], 'idx_properties_status_published');
        });

        // 2. Property Media Table
        Schema::create('property_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->string('media_type', 30); // image, floor_plan, brochure, virtual_tour, video
            $table->string('file_disk', 50)->default('public');
            $table->string('file_path', 500);
            $table->string('file_name', 255);
            $table->string('file_mime_type', 100);
            $table->unsignedBigInteger('file_size_bytes');
            $table->boolean('is_featured')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['property_id', 'sort_order'], 'idx_prop_media_sort');
        });

        // 3. Property Enquiries Table
        Schema::create('property_enquiries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('email', 255);
            $table->string('phone', 30)->nullable();
            $table->text('message');
            $table->string('status', 50)->default('new'); // new, contacted, viewing_scheduled, closed_won, closed_lost
            $table->text('admin_notes')->nullable();
            $table->timestamps();

            $table->index(['status'], 'idx_enquiry_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('property_enquiries');
        Schema::dropIfExists('property_media');
        Schema::dropIfExists('properties');
    }
};
