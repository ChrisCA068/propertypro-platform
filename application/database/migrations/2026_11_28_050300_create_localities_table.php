<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('localities', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->binary('uuid');
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->string('name');
            $table->string('code')->nullable();
            $table->timestamps();

            $table->unique(['state_id', 'name'], 'localities_state_id_name_unique');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `localities` MODIFY `uuid` BINARY(16) NOT NULL');
        }

        Schema::table('localities', fn (Blueprint $table) => $table->unique('uuid', 'localities_uuid_unique'));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('localities');
    }
};
