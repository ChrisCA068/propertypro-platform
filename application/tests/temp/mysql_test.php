<?php
/**
 * MySQL functional test for Phase 4.1.1.
 * Mirrors the SQLite version but runs against the `mysql_test` connection.
 * – Robust duplicate-key verification (SQLSTATE + driver code 1062).
 * – Safe row look-ups after demote / promote.
 */

require __DIR__.'/temp_bootstrap.php';

/* --------------------------------------------------------------
   Assertion helpers (same philosophy as SQLite version)
-------------------------------------------------------------- */
$assertions = [];

function normInt($v): ?int
{
    return $v === null ? null : (int) $v;
}

function assertEqual(string $msg, $actual, $expected): void
{
    global $assertions;
    $pass = ($actual === $expected);
    $assertions[] = [$msg, $pass];
    echo ($pass ? "PASS: " : "FAIL: ").$msg.PHP_EOL;
}

/**
 * Verify MySQL duplicate-key violation.
 *   • SQLSTATE = '23000'
 *   • PDO driver error number = 1062
 *   • Message contains "Duplicate entry"
 */
function assertUniqueViolation(string $msg, callable $fn): void
{
    global $assertions;
    try {
        $fn();
        $assertions[] = [$msg, false];
        echo "FAIL: $msg – no exception thrown".PHP_EOL;
    } catch (Throwable $e) {
        $sqlstate   = $e->getCode();                // e.g. '23000'
        $driverCode = $e instanceof PDOException ? $e->errorInfo[1] ?? null : null; // 1062
        $hasDupMsg  = stripos($e->getMessage(), 'Duplicate entry') !== false;
        $pass = ($sqlstate === '23000') && ($driverCode == 1062) && $hasDupMsg;
        $assertions[] = [$msg, $pass];
        echo ($pass ? "PASS: " : "FAIL: ").$msg.
             ($pass ? " – duplicate-key caught" : " – unexpected error").PHP_EOL;
    }
}

function finalResult(): void
{
    global $assertions;
    $all = array_reduce($assertions, fn($c,$a)=> $c && $a[1], true);
    echo $all ? "All assertions passed".PHP_EOL : "Some assertions failed".PHP_EOL;
    exit($all ? 0 : 1);
}

/* --------------------------------------------------------------
   UUID helper – same fallback as SQLite
-------------------------------------------------------------- */
function binaryUuid(): string
{
    return class_exists('\\Ramsey\\Uuid\\Uuid')
        ? \Ramsey\Uuid\Uuid::uuid4()->getBytes()
        : random_bytes(16);
}

/* --------------------------------------------------------------
   Use the test connection (already configured by the bootstrap)
-------------------------------------------------------------- */
DB::setDefaultConnection('mysql_test');

/* --------------------------------------------------------------
   1. Insert two countries (UUIDs required)
-------------------------------------------------------------- */
DB::table('countries')->insert([
    ['id'=>1, 'uuid'=>binaryUuid(), 'name'=>'CountryOne',   'iso_code'=>'C1'],
    ['id'=>2, 'uuid'=>binaryUuid(), 'name'=>'CountryTwo',   'iso_code'=>'C2'],
]);

/* --------------------------------------------------------------
   2. Insert ordinary state A-Town
-------------------------------------------------------------- */
DB::table('states')->insert([
    'name'                => 'A-Town',
    'is_federal_capital' => 0,
    'country_id'          => 1,
    'uuid'                => binaryUuid(),
]);

/* --------------------------------------------------------------
   3. Insert Capital as the FCT for country 1
-------------------------------------------------------------- */
DB::table('states')->insert([
    'name'                => 'Capital',
    'is_federal_capital' => 1,
    'country_id'          => 1,
    'uuid'                => binaryUuid(),
]);

/* --------------------------------------------------------------
   4. Demote Capital -> ordinary (generated column must become NULL)
-------------------------------------------------------------- */
DB::table('states')
    ->where('name','Capital')
    ->update(['is_federal_capital'=>0]);

/* ---- safe lookup after demotion ---- */
$capitalRows = DB::table('states')->where('name','Capital')->get();
assertEqual('Exactly one Capital row after demotion', $capitalRows->count(), 1);
if ($capitalRows->count() === 1) {
    $capital = $capitalRows->first();
    assertEqual('Capital fct_country_id cleared after demotion (MySQL)',
                normInt($capital->fct_country_id), null);
}

/* --------------------------------------------------------------
   5. Promote A-Town -> FCT (generated column must become 1)
-------------------------------------------------------------- */
DB::table('states')
    ->where('name','A-Town')
    ->update(['is_federal_capital'=>1]);

/* ---- safe lookup after promotion ---- */
$aTownRows = DB::table('states')->where('name','A-Town')->get();
assertEqual('Exactly one A-Town row after promotion', $aTownRows->count(), 1);
if ($aTownRows->count() === 1) {
    $aTown = $aTownRows->first();
    assertEqual('A-Town fct_country_id set to 1 after promotion (MySQL)',
                normInt($aTown->fct_country_id), 1);
}

/* --------------------------------------------------------------
   6. Duplicate FCT for same country – expect duplicate-key error
-------------------------------------------------------------- */
assertUniqueViolation(
    'Duplicate FCT for same country rejected (MySQL)',
    fn() => DB::table('states')->insert([
        'name'                => 'SecondCap',
        'is_federal_capital' => 1,
        'country_id'          => 1,
        'uuid'                => binaryUuid(),
    ])
);

/* --------------------------------------------------------------
   7. Insert FCT for country 2 – should succeed
-------------------------------------------------------------- */
DB::table('states')->insert([
    'name'                => 'CapitalB',
    'is_federal_capital' => 1,
    'country_id'          => 2,
    'uuid'                => binaryUuid(),
]);

/* --------------------------------------------------------------
   8. Verify final rows – one row per expected name, values normalized
-------------------------------------------------------------- */
$rows = DB::table('states')
    ->orderBy('name')
    ->get()
    ->map(fn($r) => (array)$r)
    ->toArray();

$expected = [
    ['name'=>'A-Town',   'is_federal_capital'=>1, 'fct_country_id'=>1],
    ['name'=>'Capital',  'is_federal_capital'=>0, 'fct_country_id'=>null],
    ['name'=>'CapitalB', 'is_federal_capital'=>1, 'fct_country_id'=>2],
];

foreach ($expected as $exp) {
    $matches = array_filter($rows, fn($r) => $r['name'] === $exp['name']);
    $count   = count($matches);
    assertEqual("Exactly one row for {$exp['name']}", $count, 1);
    if ($count === 1) {
        $row = reset($matches);
        assertEqual(
            "Values for {$exp['name']}",
            [
                'is_federal_capital'=> (int) $row['is_federal_capital'],
                'fct_country_id'    => normInt($row['fct_country_id']),
            ],
            [
                'is_federal_capital'=> $exp['is_federal_capital'],
                'fct_country_id'    => $exp['fct_country_id'],
            ]
        );
    }
}

/* --------------------------------------------------------------
   End of test
-------------------------------------------------------------- */
finalResult();
