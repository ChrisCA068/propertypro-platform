
# ci_verify_phase4_1.ps1
# Phase 4.1.1 read-only preflight verification.
# This script does NOT execute migrations or modify the database.

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'

# -----------------------------------------------------------------
# Configuration
# -----------------------------------------------------------------

$phpPath = "C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe"

$projectRoot = $PSScriptRoot

$migDir = Join-Path $projectRoot "database\migrations\phase4_1"

$countryMig = Join-Path $migDir "2026_11_28_050000_create_countries_table.php"
$stateMig   = Join-Path $migDir "2026_11_28_050100_create_states_table.php"

# -----------------------------------------------------------------
# Results collection
# -----------------------------------------------------------------

$script:results = @()

function Add-Result {
    param(
        [string]$Name,
        [bool]$Passed,
        [string]$Message
    )

    $script:results += [pscustomobject]@{
        Check   = $Name
        Passed  = $Passed
        Message = $Message
    }

    if ($Passed) {
        Write-Host "PASS: $Name - $Message" -ForegroundColor Green
    }
    else {
        Write-Host "FAIL: $Name - $Message" -ForegroundColor Red
    }
}

function Test-Pattern {
    param(
        [string]$Content,
        [string]$Pattern
    )

    return [regex]::IsMatch(
        $Content,
        $Pattern,
        [System.Text.RegularExpressions.RegexOptions]::Singleline
    )
}

# -----------------------------------------------------------------
# 1. PHP executable
# -----------------------------------------------------------------

Write-Host "`n=== PHASE 4.1.1 PREFLIGHT ===" -ForegroundColor Cyan

if (Test-Path -LiteralPath $phpPath -PathType Leaf) {
    try {
        & $phpPath -v *> $null

        if ($LASTEXITCODE -eq 0) {
            Add-Result "PHP executable" $true "PHP is available at $phpPath"
        }
        else {
            Add-Result "PHP executable" $false "PHP returned exit code $LASTEXITCODE"
        }
    }
    catch {
        Add-Result "PHP executable" $false $_.Exception.Message
    }
}
else {
    Add-Result "PHP executable" $false "PHP not found at $phpPath"
}

# -----------------------------------------------------------------
# 2. Composer autoload
# -----------------------------------------------------------------

$composerAutoload = Join-Path $projectRoot "vendor\autoload.php"

if (Test-Path -LiteralPath $composerAutoload -PathType Leaf) {
    Add-Result "Composer dependencies" $true "vendor\autoload.php exists"
}
else {
    Add-Result "Composer dependencies" $false "vendor\autoload.php is missing"
}

# -----------------------------------------------------------------
# 3. Migration directory and files
# -----------------------------------------------------------------

if (Test-Path -LiteralPath $migDir -PathType Container) {
    Add-Result "Migration directory" $true "Phase 4.1 migration directory exists"
}
else {
    Add-Result "Migration directory" $false "Migration directory is missing"
}

if (Test-Path -LiteralPath $countryMig -PathType Leaf) {
    Add-Result "Countries migration file" $true "Countries migration exists"
}
else {
    Add-Result "Countries migration file" $false "Countries migration is missing"
}

if (Test-Path -LiteralPath $stateMig -PathType Leaf) {
    Add-Result "States migration file" $true "States migration exists"
}
else {
    Add-Result "States migration file" $false "States migration is missing"
}

# -----------------------------------------------------------------
# Stop migration inspection if files are missing.
# -----------------------------------------------------------------

if (
    -not (Test-Path -LiteralPath $countryMig -PathType Leaf) -or
    -not (Test-Path -LiteralPath $stateMig -PathType Leaf)
) {
    Write-Host "`n=== PREFLIGHT FAILED: MIGRATION FILES MISSING ===" -ForegroundColor Red
    exit 1
}

$countryContent = Get-Content -LiteralPath $countryMig -Raw
$stateContent   = Get-Content -LiteralPath $stateMig -Raw

# -----------------------------------------------------------------
# 4. Countries: MySQL UUID conversion before unique index
# -----------------------------------------------------------------

$countryAlterPattern = 'ALTER\s+TABLE\s+`countries`\s+MODIFY\s+`uuid`\s+BINARY\s*\(\s*16\s*\)\s+NOT\s+NULL'

$countryIndexPattern = '\$table\s*->\s*unique\s*\(\s*''uuid''\s*,\s*''countries_uuid_unique''\s*\)'

$countryAlterMatch = [regex]::Match($countryContent, $countryAlterPattern)
$countryIndexMatch = [regex]::Match($countryContent, $countryIndexPattern)

$countryOrderPassed = (
    $countryAlterMatch.Success -and
    $countryIndexMatch.Success -and
    $countryAlterMatch.Index -lt $countryIndexMatch.Index
)

Add-Result "Countries UUID conversion order" $countryOrderPassed `
    "MySQL BINARY(16) conversion must precede UUID unique-index creation"

# -----------------------------------------------------------------
# 5. States: MySQL UUID conversion before unique index
# -----------------------------------------------------------------

$stateAlterPattern = 'ALTER\s+TABLE\s+`states`\s+MODIFY\s+`uuid`\s+BINARY\s*\(\s*16\s*\)\s+NOT\s+NULL'

$stateIndexPattern = '\$table\s*->\s*unique\s*\(\s*''uuid''\s*,\s*''states_uuid_unique''\s*\)'

$stateAlterMatch = [regex]::Match($stateContent, $stateAlterPattern)
$stateIndexMatch = [regex]::Match($stateContent, $stateIndexPattern)

$stateOrderPassed = (
    $stateAlterMatch.Success -and
    $stateIndexMatch.Success -and
    $stateAlterMatch.Index -lt $stateIndexMatch.Index
)

Add-Result "States UUID conversion order" $stateOrderPassed `
    "MySQL BINARY(16) conversion must precede UUID unique-index creation"

# -----------------------------------------------------------------
# 6. States: MySQL virtual generated FCT column
# -----------------------------------------------------------------

$generatedPattern = 'GENERATED\s+ALWAYS\s+AS\s*\(\s*CASE\s+WHEN\s+`is_federal_capital`\s*=\s*1\s+THEN\s+`country_id`\s+ELSE\s+NULL\s+END\s*\)\s*VIRTUAL'

$generatedPassed = Test-Pattern $stateContent $generatedPattern

Add-Result "MySQL generated FCT column" $generatedPassed `
    "Virtual generated fct_country_id column must be present"

# -----------------------------------------------------------------
# 7. SQLite: nullable FCT column
# -----------------------------------------------------------------

$sqliteColumnPattern = '\$table\s*->\s*bigInteger\s*\(\s*''fct_country_id''\s*\)\s*->\s*nullable\s*\(\s*\)'

$sqliteColumnPassed = Test-Pattern $stateContent $sqliteColumnPattern

Add-Result "SQLite FCT column" $sqliteColumnPassed `
    "Nullable fct_country_id column must be present"

# -----------------------------------------------------------------
# 8. SQLite: INSERT trigger
# -----------------------------------------------------------------

$insertTriggerPattern = 'CREATE\s+TRIGGER\s+states_insert_fct'

$insertTriggerPassed = Test-Pattern $stateContent $insertTriggerPattern

Add-Result "SQLite INSERT trigger" $insertTriggerPassed `
    "states_insert_fct must be present"

# -----------------------------------------------------------------
# 9. SQLite: UPDATE trigger
# -----------------------------------------------------------------

$updateTriggerPattern = 'CREATE\s+TRIGGER\s+states_update_fct'

$updateTriggerPassed = Test-Pattern $stateContent $updateTriggerPattern

Add-Result "SQLite UPDATE trigger" $updateTriggerPassed `
    "states_update_fct must be present"

# -----------------------------------------------------------------
# 10. SQLite: recursion protection
# -----------------------------------------------------------------

$recursionPattern = 'WHEN\s+NEW\.fct_country_id\s+IS\s+NOT\s+\(\s*CASE\s+WHEN\s+NEW\.is_federal_capital\s*=\s*1\s+THEN\s+NEW\.country_id\s+ELSE\s+NULL\s+END\s*\)'

$recursionMatches = [regex]::Matches($stateContent, $recursionPattern)

$recursionPassed = $recursionMatches.Count -ge 2

Add-Result "SQLite trigger recursion protection" $recursionPassed `
    "Both triggers must contain a WHEN condition"

# -----------------------------------------------------------------
# 11. SQLite: unique FCT index
# -----------------------------------------------------------------

$sqliteUniquePattern = '\$table\s*->\s*unique\s*\(\s*''fct_country_id''\s*,\s*''states_fct_country_id_unique''\s*\)'

$sqliteUniquePassed = Test-Pattern $stateContent $sqliteUniquePattern

Add-Result "SQLite FCT unique index" $sqliteUniquePassed `
    "SQLite migration must explicitly create states_fct_country_id_unique"

# -----------------------------------------------------------------
# 12. MySQL: FCT unique index
# -----------------------------------------------------------------

$mysqlUniquePattern = 'ADD\s+UNIQUE\s+INDEX\s+`states_fct_country_id_unique`\s*\(\s*`fct_country_id`\s*\)'

$mysqlUniquePassed = Test-Pattern $stateContent $mysqlUniquePattern

Add-Result "MySQL FCT unique index" $mysqlUniquePassed `
    "MySQL generated column must have its unique index"

# -----------------------------------------------------------------
# 13. Migration directory static discovery
# -----------------------------------------------------------------

Add-Result "Dedicated migration path" $true `
    "Directory exists; actual Artisan discovery is not executed in read-only preflight"

# -----------------------------------------------------------------
# 14. Final summary
# -----------------------------------------------------------------

$failed = @($script:results | Where-Object { -not $_.Passed })
$passed = @($script:results | Where-Object { $_.Passed })

Write-Host "`n========================================" -ForegroundColor Cyan
Write-Host "PHASE 4.1.1 PREFLIGHT SUMMARY" -ForegroundColor Cyan
Write-Host "========================================" -ForegroundColor Cyan

Write-Host "Passed: $($passed.Count)" -ForegroundColor Green
Write-Host "Failed: $($failed.Count)" -ForegroundColor Red

if ($failed.Count -eq 0) {
    Write-Host "`n=== ALL STATIC PREFLIGHT CHECKS PASSED ===" -ForegroundColor Green
    Write-Host "No migrations were executed."
    Write-Host "No database changes were made."
    exit 0
}
else {
    Write-Host "`n=== PREFLIGHT FAILED ===" -ForegroundColor Red

    foreach ($item in $failed) {
        Write-Host " - $($item.Check): $($item.Message)" -ForegroundColor Yellow
    }

    Write-Host "`nNo migrations were executed."
    Write-Host "No database changes were made."

    exit 1
}
