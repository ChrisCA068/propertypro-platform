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
        Schema::table('property_inspections', function (Blueprint $table) {
            $table->foreignId('assigned_guide_id')->nullable()->after('confirmed_by_id')->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('active_booking_user_id')
                ->nullable()
                ->after('user_id')
                ->virtualAs("CASE WHEN status IN ('pending', 'confirmed') THEN user_id ELSE NULL END");

            $table->unique(['property_id', 'inspection_date', 'active_booking_user_id'], 'uq_prop_insp_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('property_inspections', function (Blueprint $table) {
            $table->dropUnique('uq_prop_insp_active');
            $table->dropForeign(['assigned_guide_id']);
            $table->dropColumn(['assigned_guide_id', 'active_booking_user_id']);
        });
    }
};
