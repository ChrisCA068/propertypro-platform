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
        Schema::create('countries', function (Blueprint $table) {
            $table->bigIncrements('id');
            // UUID column – driver‑specific handling will be applied after creation
            $table->binary('uuid');
            $table->unique('uuid', 'countries_uuid_unique');
            $table->string('name');
            $table->string('iso_code')->unique();
            $table->timestamps();
        });

        // MySQL: enforce true BINARY(16)
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `countries` MODIFY `uuid` BINARY(16) NOT NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('countries');
    }
};
