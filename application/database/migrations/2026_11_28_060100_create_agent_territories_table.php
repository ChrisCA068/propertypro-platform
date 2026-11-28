<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        Schema::create('agent_territories', function (Blueprint $table) use ($driver) {
            $table->bigIncrements('id');
            $table->foreignId('agent_profile_id')->constrained('agent_profiles')->cascadeOnDelete();
            $table->foreignId('country_id')->nullable()->constrained('countries')->restrictOnDelete();
            $table->foreignId('state_id')->nullable()->constrained('states')->restrictOnDelete();
            $table->foreignId('lga_id')->nullable()->constrained('lgas')->restrictOnDelete();
            $table->foreignId('locality_id')->nullable()->constrained('localities')->restrictOnDelete();
            $table->foreignId('district_id')->nullable()->constrained('districts')->restrictOnDelete();
            $table->char('scope_hash', 64);
            $table->boolean('is_primary')->default(false);

            if ($driver === 'mysql') {
                $table->unsignedBigInteger('primary_agent_profile_id')
                    ->nullable()
                    ->virtualAs('CASE WHEN is_primary THEN agent_profile_id END');
            } else {
                $table->unsignedBigInteger('primary_agent_profile_id')->nullable();
            }

            $table->string('status', 30)->default('active');
            $table->foreignId('assigned_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamps();

            $table->unique(['agent_profile_id', 'scope_hash'], 'uq_agent_territories_agent_scope');
            $table->unique('primary_agent_profile_id', 'uq_agent_territories_primary_agent');
            $table->index(['agent_profile_id', 'status'], 'idx_agent_territories_agent_status');
            $table->index(['country_id', 'state_id', 'lga_id'], 'idx_agent_territories_country_state_lga');
            $table->index(['locality_id', 'district_id'], 'idx_agent_territories_locality_district');
        });

        if ($driver === 'sqlite') {
            DB::statement('
                CREATE TRIGGER agent_territories_insert_primary AFTER INSERT ON agent_territories
                WHEN NEW.primary_agent_profile_id IS NOT (CASE WHEN NEW.is_primary = 1 THEN NEW.agent_profile_id ELSE NULL END)
                BEGIN
                    UPDATE agent_territories
                    SET primary_agent_profile_id = CASE WHEN NEW.is_primary = 1 THEN NEW.agent_profile_id ELSE NULL END
                    WHERE rowid = NEW.rowid;
                END;
            ');

            DB::statement('
                CREATE TRIGGER agent_territories_update_primary AFTER UPDATE ON agent_territories
                WHEN NEW.primary_agent_profile_id IS NOT (CASE WHEN NEW.is_primary = 1 THEN NEW.agent_profile_id ELSE NULL END)
                BEGIN
                    UPDATE agent_territories
                    SET primary_agent_profile_id = CASE WHEN NEW.is_primary = 1 THEN NEW.agent_profile_id ELSE NULL END
                    WHERE rowid = NEW.rowid;
                END;
            ');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_territories');
    }
};
