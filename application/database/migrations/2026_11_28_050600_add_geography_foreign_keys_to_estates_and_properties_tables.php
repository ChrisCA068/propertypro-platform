<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const TARGET_TABLES = ['estates', 'properties'];

    private const GEOGRAPHY_COLUMNS = [
        'country_id'  => 'countries',
        'state_id'    => 'states',
        'lga_id'      => 'lgas',
        'locality_id' => 'localities',
        'district_id' => 'districts',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::TARGET_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                foreach (self::GEOGRAPHY_COLUMNS as $column => $referencedTable) {
                    $table->foreignId($column)
                        ->nullable()
                        ->constrained($referencedTable)
                        ->restrictOnDelete();
                }

                $table->index(['country_id', 'state_id', 'lga_id'], "idx_{$tableName}_country_state_lga");
                $table->index(['locality_id', 'district_id'], "idx_{$tableName}_locality_district");
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (array_reverse(self::TARGET_TABLES) as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $columns = array_reverse(array_keys(self::GEOGRAPHY_COLUMNS));

                foreach ($columns as $column) {
                    $table->dropForeign([$column]);
                }

                $table->dropIndex("idx_{$tableName}_locality_district");
                $table->dropIndex("idx_{$tableName}_country_state_lga");

                $table->dropColumn($columns);
            });
        }
    }
};
