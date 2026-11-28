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
        Schema::create('states', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->binary('uuid');
            $table->unique('uuid', 'states_uuid_unique');
            $table->foreignId('country_id')->constrained('countries')->restrictOnDelete();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_federal_capital')->default(false);
            // Generated column for FCT uniqueness (MySQL & SQLite >=3.31)
            $driver = Schema::getConnection()->getDriverName();
            if ($driver === 'mysql') {
                $table->bigInteger('fct_country_id')
                    ->virtualAs('CASE WHEN is_federal_capital THEN country_id END');
            } elseif ($driver === 'sqlite') {
                // SQLite generated column if supported, otherwise will be created as normal column later
                $table->bigInteger('fct_country_id')
                    ->virtualAs('CASE WHEN is_federal_capital = 1 THEN country_id END');
            } else {
                $table->bigInteger('fct_country_id')->nullable();
            }
            $table->unique('fct_country_id', 'states_fct_country_id_unique');
        });

        // Enforce true BINARY(16) for MySQL UUID column
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `states` MODIFY `uuid` BINARY(16) NOT NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('states');
    }
};
