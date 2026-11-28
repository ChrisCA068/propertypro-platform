<?php
/**
 * Runtime bootstrap for Phase 4.1.1 tests.
 *
 * • Detects required MYSQL_TEST_* variables in $_ENV, $_SERVER and via getenv().
 * • Allows an empty password (the variable must exist, but its value may be '').
 * • Fails closed if any required variable is missing.
 * • Performs case-insensitive collision checks with the application's default DB.
 */

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

/* --------------------------------------------------------------
   1. Detect required MySQL-test variables in ALL three sources
   -------------------------------------------------------------- */
$required = ['MYSQL_TEST_DATABASE', 'MYSQL_TEST_USERNAME', 'MYSQL_TEST_PASSWORD'];
$values   = [];

foreach ($required as $var) {
    // Look in $_ENV, then $_SERVER, then getenv()
    if (array_key_exists($var, $_ENV)) {
        $values[$var] = $_ENV[$var];
    } elseif (array_key_exists($var, $_SERVER)) {
        $values[$var] = $_SERVER[$var];
    } else {
        $tmp = getenv($var);
        if ($tmp !== false) {
            $values[$var] = $tmp;
        } else {
            throw new RuntimeException("$var environment variable is missing – cannot continue.");
        }
    }
}

/* Password may be an empty string, but the variable **must** be present */
$schema   = $values['MYSQL_TEST_DATABASE'];
$username = $values['MYSQL_TEST_USERNAME'];
$password = $values['MYSQL_TEST_PASSWORD'];   // empty string allowed

if (empty($schema)) {
    throw new RuntimeException('MYSQL_TEST_DATABASE is empty – a non-empty schema name is required.');
}

/* --------------------------------------------------------------
   2. Case-insensitive collision check with the app's default DB
   -------------------------------------------------------------- */
$defaultConnName = config('database.default');
$defaultConnCfg  = config("database.connections.$defaultConnName");
$defaultDbName   = $defaultConnCfg['database'] ?? null;

if ($defaultDbName !== null && strcasecmp($schema, $defaultDbName) === 0) {
    throw new RuntimeException('MYSQL_TEST_DATABASE collides with the application\'s default MySQL database (case-insensitive).');
}

/* --------------------------------------------------------------
   3. General schema-name validation
   -------------------------------------------------------------- */
if (!preg_match('/^[A-Za-z0-9_]+$/', $schema)) {
    throw new RuntimeException('MYSQL_TEST_DATABASE contains illegal characters – only letters, digits and underscores are allowed.');
}
if (strcasecmp($schema, 'propertypro_local') === 0) {
    throw new RuntimeException('MYSQL_TEST_DATABASE must not be the production database name "propertypro_local".');
}

/* --------------------------------------------------------------
   4. Register the SQLite test connection
   -------------------------------------------------------------- */
$sqlite_test = [
    'driver' => 'sqlite',
    'database' => database_path('test_sqlite.db'),
    'foreign_key_constraints' => true,
];
config(['database.connections.sqlite_test' => $sqlite_test]);

/* --------------------------------------------------------------
   5. Register the MySQL *server-only* connection (no DB selected)
   -------------------------------------------------------------- */
$mysql_server_test = [
    'driver'   => 'mysql',
    'host'     => env('MYSQL_TEST_HOST', '127.0.0.1'),
    'port'     => env('MYSQL_TEST_PORT', '3306'),
    'username' => $username,
    'password' => $password,
    // No `database` key – PDO will connect to the server only.
    'charset'  => 'utf8mb4',
    'collation'=> 'utf8mb4_unicode_ci',
    'strict'   => true,
    'engine'   => null,
];
config(['database.connections.mysql_server_test' => $mysql_server_test]);

/* --------------------------------------------------------------
   6. Register the MySQL *test* connection – the validated schema name
   -------------------------------------------------------------- */
$mysql_test = [
    'driver'   => 'mysql',
    'host'     => env('MYSQL_TEST_HOST', '127.0.0.1'),
    'port'     => env('MYSQL_TEST_PORT', '3306'),
    'database' => $schema,          // validated name
    'username' => $username,
    'password' => $password,
    'charset'  => 'utf8mb4',
    'collation'=> 'utf8mb4_unicode_ci',
    'strict'   => true,
    'engine'   => null,
];
config(['database.connections.mysql_test' => $mysql_test]);

/* --------------------------------------------------------------
   7. Helper – pretty-print a connection with the password masked
   -------------------------------------------------------------- */
function maskedConnectionInfo(string $name): string
{
    $cfg = config("database.connections.$name");
    if (isset($cfg['password'])) {
        $cfg['password'] = str_repeat('*', 8);
    }
    return var_export($cfg, true);
}
