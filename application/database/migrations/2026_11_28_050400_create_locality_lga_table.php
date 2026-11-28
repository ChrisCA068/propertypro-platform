<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('locality_lga', function (Blueprint $table) {
            $table->foreignId('locality_id')->constrained('localities')->restrictOnDelete();
            $table->foreignId('lga_id')->constrained('lgas')->restrictOnDelete();
            $table->timestamps();

            $table->primary(['locality_id', 'lga_id'], 'locality_lga_primary');
            $table->index('lga_id', 'idx_locality_lga_lga_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('locality_lga');
    }
};
