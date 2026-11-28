<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const GEOGRAPHY_COLUMNS = [
        'country_id'  => 'countries',
        'state_id'    => 'states',
        'lga_id'      => 'lgas',
        'locality_id' => 'localities',
        'district_id' => 'districts',
    ];

    public function up(): void
    {
        Schema::table('agent_profiles', function (Blueprint $table) {
            foreach (self::GEOGRAPHY_COLUMNS as $column => $referencedTable) {
                $table->foreignId($column)
                    ->nullable()
                    ->constrained($referencedTable)
                    ->restrictOnDelete();
            }

            $table->index(['country_id', 'state_id', 'lga_id'], 'idx_agent_profiles_country_state_lga');
            $table->index(['locality_id', 'district_id'], 'idx_agent_profiles_locality_district');
        });
    }

    public function down(): void
    {
        Schema::table('agent_profiles', function (Blueprint $table) {
            $columns = array_reverse(array_keys(self::GEOGRAPHY_COLUMNS));

            foreach ($columns as $column) {
                $table->dropForeign([$column]);
            }

            $table->dropIndex('idx_agent_profiles_locality_district');
            $table->dropIndex('idx_agent_profiles_country_state_lga');

            $table->dropColumn($columns);
        });
    }
};
