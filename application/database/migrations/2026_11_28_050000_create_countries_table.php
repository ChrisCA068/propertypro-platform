<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Create the base table without the UUID unique index
        Schema::create('countries', function (Blueprint $table) {
            $table->bigIncrements('id');
            // UUID column – will be converted to BINARY(16) for MySQL later
            $table->binary('uuid');
            $table->string('name');
            $table->string('iso_code')->unique();
            $table->timestamps();
        });

        // MySQL: enforce true BINARY(16) and then create the unique index
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `countries` MODIFY `uuid` BINARY(16) NOT NULL');
            Schema::table('countries', fn($t) => $t->unique('uuid', 'countries_uuid_unique'));
        } else {
            // SQLite and other drivers: just create the UUID unique index (no conversion needed)
            Schema::table('countries', fn($t) => $t->unique('uuid', 'countries_uuid_unique'));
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