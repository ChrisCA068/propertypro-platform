<?php
/**
 * CI verification script for MySQL Phase 4.1.1 migrations.
 *
 * Usage: php ci_verify_mysql.php
 */
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;

$driver = DB::connection('mysql')->getDriverName();
echo "Driver: $driver\n";

// 1️⃣  Verify UUID column type
$uuidInfo = DB::selectOne(
    "SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS " .
    "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='states' AND COLUMN_NAME='uuid'"
);
print_r($uuidInfo);

// 2️⃣  Verify generated column exists and its expression
$genInfo = DB::selectOne(
    "SELECT GENERATION_EXPRESSION FROM INFORMATION_SCHEMA.COLUMNS " .
    "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='states' AND COLUMN_NAME='fct_country_id'"
);
print_r($genInfo);

// 3️⃣  Verify unique index on generated column
$idxInfo = DB::selectOne(
    "SHOW INDEX FROM states WHERE Key_name='states_fct_country_id_unique'"
);
print_r($idxInfo);

// 4️⃣  Simple data integrity tests
// Insert a country
DB::statement("INSERT INTO countries (name, iso_code, uuid) VALUES ('Nigeria','NG', UNHEX(REPLACE(UUID(),'-','')))");
$countryId = DB::table('countries')->where('iso_code', 'NG')->value('id');

// Insert ordinary states
DB::statement("INSERT INTO states (country_id, name, code, is_federal_capital, uuid) VALUES ($countryId, 'Lagos', 'LG', 0, UNHEX(REPLACE(UUID(),'-','')))");
DB::statement("INSERT INTO states (country_id, name, code, is_federal_capital, uuid) VALUES ($countryId, 'Kano', 'KN', 0, UNHEX(REPLACE(UUID(),'-','')))");

// Insert one FCT – should succeed
DB::statement("INSERT INTO states (country_id, name, code, is_federal_capital, uuid) VALUES ($countryId, 'Federal Capital Territory', 'FCT', 1, UNHEX(REPLACE(UUID(),'-','')))");

// Attempt second FCT – should fail (catch exception)
try {
    DB::statement("INSERT INTO states (country_id, name, code, is_federal_capital, uuid) VALUES ($countryId, 'Second FCT', 'FCT2', 1, UNHEX(REPLACE(UUID(),'-','')))");
    echo "ERROR: Second FCT insertion succeeded unexpectedly\n";
} catch (Exception $e) {
    echo "Second FCT insertion correctly failed: " . $e->getMessage() . "\n";
}

// Attempt to turn an ordinary state into FCT – should fail because an FCT already exists
try {
    DB::statement("UPDATE states SET is_federal_capital=1 WHERE name='Lagos' AND is_federal_capital=0");
    echo "ERROR: Updating Lagos to FCT succeeded unexpectedly\n";
} catch (Exception $e) {
    echo "Update to FCT correctly failed: " . $e->getMessage() . "\n";
}

// Cleanup – rollback will be performed by CI later
?>
