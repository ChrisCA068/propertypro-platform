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
        // 1. Estates Table
        Schema::create('estates', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 200);
            $table->string('slug', 220)->unique();
            $table->string('code', 40)->unique();
            $table->string('location_address', 255);
            $table->string('city', 100);
            $table->string('state', 100);
            $table->string('country', 100)->default('Nigeria');
            $table->decimal('total_area_sqm', 12, 2)->nullable();
            $table->string('title_document_type', 100)->nullable();
            $table->string('title_status', 60)->nullable();
            $table->longText('description')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->string('status', 40)->default('draft');
            $table->foreignId('created_by_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'is_featured'], 'idx_estates_status_featured');
            $table->index(['state', 'city'], 'idx_estates_state_city');
        });

        // 2. Estate Phases / Blocks Table
        Schema::create('estate_phases', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('estate_id')->constrained('estates')->restrictOnDelete();
            $table->string('name', 150);
            $table->string('code', 40);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['estate_id', 'code'], 'uq_estate_phases_estate_code');
            $table->index(['estate_id', 'sort_order'], 'idx_estate_phases_sort');
        });

        // 3. Extend Properties Table (Additive & Nullable/Defaulted)
        Schema::table('properties', function (Blueprint $table) {
            $table->string('property_code', 40)->nullable()->unique()->after('slug');
            $table->foreignId('estate_id')->nullable()->after('property_type')
                ->constrained('estates')->nullOnDelete();
            $table->foreignId('estate_phase_id')->nullable()->after('estate_id')
                ->constrained('estate_phases')->nullOnDelete();
            $table->decimal('land_size_sqm', 12, 2)->nullable()->after('projected_tenure_months');
            $table->decimal('unit_size_sqm', 12, 2)->nullable()->after('land_size_sqm');
            $table->decimal('expected_roi_percent', 6, 2)->nullable()->after('unit_size_sqm');
            $table->boolean('supports_outright')->default(true)->after('expected_roi_percent');
            $table->boolean('supports_instalments')->default(false)->after('supports_outright');
            $table->boolean('is_featured')->default(false)->after('supports_instalments');
            $table->unsignedInteger('popularity_score')->default(0)->after('is_featured');

            $table->index(['status', 'is_featured'], 'idx_properties_status_featured');
            $table->index(['location_state', 'location_city'], 'idx_properties_state_city');
            $table->index(['expected_roi_percent'], 'idx_properties_expected_roi');
            $table->index(['popularity_score'], 'idx_properties_popularity');
        });

        // 4. Individual Property Plots / Physical Units Table
        Schema::create('property_plots', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('estate_phase_id')->nullable()->constrained('estate_phases')->nullOnDelete();
            $table->string('plot_number', 50);
            $table->string('block_label', 50)->nullable();
            $table->string('survey_reference', 120)->nullable();
            $table->string('dimensions', 60)->nullable();
            $table->decimal('area_sqm', 10, 2)->nullable();
            $table->decimal('price_ngn', 15, 2);
            $table->unsignedSmallInteger('grid_row')->default(1);
            $table->unsignedSmallInteger('grid_col')->default(1);
            $table->string('status', 40)->default('available');
            $table->foreignId('reserved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reserved_until')->nullable();
            $table->foreignId('allocated_to_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'plot_number'], 'uq_property_plots_prop_number');
            $table->index(['property_id', 'status'], 'idx_property_plots_prop_status');
            $table->index(['status', 'reserved_until'], 'idx_property_plots_expiry');
            $table->index(['reserved_by_user_id'], 'idx_property_plots_reserver');
            $table->index(['allocated_to_user_id'], 'idx_property_plots_allottee');
        });

        // 5. Immutable Plot Allocation Logs Table
        Schema::create('plot_allocation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_plot_id')->constrained('property_plots')->restrictOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reference', 80)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['property_plot_id', 'created_at'], 'idx_plot_alloc_logs_plot_date');
            $table->index(['reference'], 'idx_plot_alloc_logs_ref');
        });

        // 6. Property Favourites / Wishlist Alerts Table
        Schema::create('property_favourites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->boolean('notify_on_availability')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'property_id'], 'uq_property_favourites_user_prop');
            $table->index(['property_id', 'notify_on_availability'], 'idx_property_fav_notify');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('property_favourites');
        Schema::dropIfExists('plot_allocation_logs');
        Schema::dropIfExists('property_plots');

        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex('idx_properties_status_featured');
            $table->dropIndex('idx_properties_state_city');
            $table->dropIndex('idx_properties_expected_roi');
            $table->dropIndex('idx_properties_popularity');
            $table->dropForeign(['estate_phase_id']);
            $table->dropForeign(['estate_id']);
            $table->dropColumn([
                'property_code',
                'estate_id',
                'estate_phase_id',
                'land_size_sqm',
                'unit_size_sqm',
                'expected_roi_percent',
                'supports_outright',
                'supports_instalments',
                'is_featured',
                'popularity_score',
            ]);
        });

        Schema::dropIfExists('estate_phases');
        Schema::dropIfExists('estates');
    }
};
