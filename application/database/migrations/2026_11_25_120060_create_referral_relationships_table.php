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
        Schema::create('referral_relationships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ancestor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('descendant_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('depth')->comment('1 = Direct Upline, 2 = Generation 2, 3 = Generation 3');
            $table->timestamp('created_at')->useCurrent();

            // Constraints
            $table->unique(['descendant_id', 'depth'], 'uq_ref_descendant_depth');
            $table->unique(['ancestor_id', 'descendant_id'], 'uq_ref_ancestor_descendant');
            $table->index(['ancestor_id', 'depth'], 'idx_ref_ancestor_depth');
        });

        // Add CHECK constraints (supported natively in MySQL 8.0.16+ and SQLite 3.8+)
        // Using DB::statement with try/catch to maintain portability across database drivers
        try {
            DB::statement('ALTER TABLE referral_relationships ADD CONSTRAINT chk_ref_depth CHECK (depth IN (1, 2, 3))');
            DB::statement('ALTER TABLE referral_relationships ADD CONSTRAINT chk_ref_no_self CHECK (ancestor_id <> descendant_id)');
        } catch (\Throwable $e) {
            // Drivers that don't support ALTER TABLE ADD CONSTRAINT (like older SQLite) enforce via application layer
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('referral_relationships');
    }
};
