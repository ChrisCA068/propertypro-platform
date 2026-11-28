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
        Schema::create('states', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->binary('uuid');
            $table->foreignId('country_id')->constrained('countries')->restrictOnDelete();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_federal_capital')->default(false);

            // Generated column handling per driver
            $driver = Schema::getConnection()->getDriverName();
            if ($driver === 'mysql') {
                // MySQL: virtual generated column
                $table->bigInteger('fct_country_id')
                    ->virtualAs('CASE WHEN is_federal_capital THEN country_id END');
            } elseif ($driver === 'sqlite') {
                // SQLite: plain nullable column, triggers will maintain value
                $table->bigInteger('fct_country_id')->nullable();
            } else {
                $table->bigInteger('fct_country_id')->nullable();
            }

            // Unique index on the generated/nullable column
            $table->unique('fct_country_id', 'states_fct_country_id_unique');
        });

        // MySQL: enforce true BINARY(16) and then create the UUID unique index
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `states` MODIFY `uuid` BINARY(16) NOT NULL');
            Schema::table('states', fn($t) => $t->unique('uuid', 'states_uuid_unique'));
        } else {
            // SQLite and other drivers: create the UUID unique index without conversion
            Schema::table('states', fn($t) => $t->unique('uuid', 'states_uuid_unique'));
        }

        // SQLite triggers to maintain fct_country_id consistency
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement("
                CREATE TRIGGER states_insert_fct AFTER INSERT ON states
                WHEN NEW.fct_country_id IS NOT (CASE WHEN NEW.is_federal_capital = 1 THEN NEW.country_id ELSE NULL END)
                BEGIN
                    UPDATE states SET fct_country_id = CASE WHEN NEW.is_federal_capital = 1 THEN NEW.country_id ELSE NULL END
                    WHERE rowid = NEW.rowid;
                END;
            ");

            DB::statement("
                CREATE TRIGGER states_update_fct AFTER UPDATE ON states
                WHEN NEW.fct_country_id IS NOT (CASE WHEN NEW.is_federal_capital = 1 THEN NEW.country_id ELSE NULL END)
                BEGIN
                    UPDATE states SET fct_country_id = CASE WHEN NEW.is_federal_capital = 1 THEN NEW.country_id ELSE NULL END
                    WHERE rowid = NEW.rowid;
                END;
            ");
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