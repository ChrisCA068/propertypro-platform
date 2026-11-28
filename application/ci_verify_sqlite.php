<?php
/**
 * CI verification script for SQLite Phase 4.1.1 migrations.
 *
 * Usage: php ci_verify_sqlite.php
 */
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$driver = DB::connection('sqlite')->getDriverName();
echo "Driver: $driver\n";

// 1️⃣  Verify that fct_country_id has a unique index
$indexList = DB::select("PRAGMA index_list('states')");
foreach ($indexList as $idx) {
    if ($idx->name === 'states_fct_country_id_unique') {
        echo "Unique index on fct_country_id exists.\n";
    }
}

// 2️⃣  Insert a country (uuid as randomblob(16) for simplicity)
DB::statement("INSERT INTO countries (name, iso_code, uuid) VALUES ('Nigeria','NG', randomblob(16))");
$countryId = DB::table('countries')->where('iso_code', 'NG')->value('id');

// 3️⃣  Insert ordinary states
DB::statement("INSERT INTO states (country_id, name, code, is_federal_capital, uuid) VALUES ($countryId, 'Lagos', 'LG', 0, randomblob(16))");
DB::statement("INSERT INTO states (country_id, name, code, is_federal_capital, uuid) VALUES ($countryId, 'Kano', 'KN', 0, randomblob(16))");

// 4️⃣  Insert one FCT – should succeed
DB::statement("INSERT INTO states (country_id, name, code, is_federal_capital, uuid) VALUES ($countryId, 'Federal Capital Territory', 'FCT', 1, randomblob(16))");

// 5️⃣  Attempt second FCT – should fail (catch exception)
try {
    DB::statement("INSERT INTO states (country_id, name, code, is_federal_capital, uuid) VALUES ($countryId, 'Second FCT', 'FCT2', 1, randomblob(16))");
    echo "ERROR: Second FCT insertion succeeded unexpectedly\n";
} catch (Exception $e) {
    echo "Second FCT insertion correctly failed: " . $e->getMessage() . "\n";
}

// 6️⃣  Attempt to turn an ordinary state into FCT – should fail because unique index prevents another non‑NULL value
try {
    DB::statement("UPDATE states SET is_federal_capital=1 WHERE name='Lagos' AND is_federal_capital=0");
    echo "ERROR: Updating Lagos to FCT succeeded unexpectedly\n";
} catch (Exception $e) {
    echo "Update to FCT correctly failed: " . $e->getMessage() . "\n";
}

?>
