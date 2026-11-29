<?php
/**
 * Schema parity test: schema.mysql.sql (MariaDB) vs schema.sql (Postgres).
 *
 * The two files are the fresh-install sources for local dev and for the
 * production Neon database, so they must describe the same app schema:
 * same tables, ballot_submissions and election-workflow columns, the two
 * performance indexes (votes.position_id, elections.status), and the
 * current-year-only fresh-install school-year seed.
 *
 * Run: php tests/schema_parity.php   (CLI only)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$mysqlFile = __DIR__ . '/../database/schema.mysql.sql';
$pgFile    = __DIR__ . '/../database/schema.sql';

if (!is_readable($mysqlFile) || !is_readable($pgFile)) {
    fwrite(STDERR, "FAIL: cannot read schema files\n");
    exit(1);
}

$failures = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    if ($ok) {
        echo "PASS: $name\n";
    } else {
        $failures++;
        echo "FAIL: $name" . ($detail !== '' ? " — $detail" : '') . "\n";
    }
}

/** @return array<string,string> table name => block body up to first ';' */
function parseTables(string $sql): array
{
    $tables = [];
    if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"]?(\w+)[`"]?\s*\((.*?)^\)[^;]*;/ims', $sql, $m, PREG_SET_ORDER)) {
        foreach ($m as $one) {
            $tables[strtolower($one[1])] = $one[2];
        }
    }
    return $tables;
}

/** @return string[] index/key names declared anywhere in the file */
function parseIndexes(string $sql): array
{
    $names = [];
    if (preg_match_all('/(?:CREATE\s+(?:UNIQUE\s+)?INDEX\s+|(?:UNIQUE\s+)?KEY\s+|INDEX\s+)[`"]?(\w+)[`"]?/i', $sql, $m)) {
        foreach ($m[1] as $n) {
            $names[] = strtolower($n);
        }
    }
    return $names;
}

/** @return string[] column names inside a CREATE TABLE body */
function parseColumns(string $body): array
{
    $cols = [];
    foreach (preg_split('/\r?\n/', $body) as $line) {
        if (preg_match('/^\s*[`"]?([a-z_][a-z0-9_]*)[`"]?\s+(?:int|integer|bigint|smallint|tinyint|smallserial|serial|bigserial|timestamp|datetime|date|varchar|char|text|boolean|bool|numeric|decimal|json)/i', $line, $m)) {
            $cols[] = strtolower($m[1]);
        }
    }
    return $cols;
}

$mysql = file_get_contents($mysqlFile);
$pg    = file_get_contents($pgFile);

$mysqlTables = parseTables($mysql);
$pgTables    = parseTables($pg);

// (a) identical table-name sets
$onlyMysql = array_diff(array_keys($mysqlTables), array_keys($pgTables));
$onlyPg    = array_diff(array_keys($pgTables), array_keys($mysqlTables));
check(
    'identical table sets',
    $onlyMysql === [] && $onlyPg === [],
    'mysql-only: ' . implode(',', $onlyMysql) . ' | pg-only: ' . implode(',', $onlyPg)
);

// (b) election workflow columns present in both
foreach (['mysql' => $mysqlTables, 'pg' => $pgTables] as $dialect => $set) {
    $requirements = [
        'ballot_submissions' => ['user_id', 'election_id', 'submitted_at'],
        'programs' => ['id', 'department_id', 'name', 'sort_order'],
        'users' => ['id', 'student_id', 'department', 'program_id', 'school_year_id', 'account_status'],
        'school_years' => ['id', 'label', 'start_year', 'is_active'],
        'elections' => ['type', 'department', 'status', 'start_date', 'end_date', 'results_visibility', 'target_school_year_id'],
    ];
    foreach ($requirements as $table => $requiredColumns) {
        $has = isset($set[$table]);
        check("$table exists in $dialect schema", $has);
        if (!$has) {
            continue;
        }
        $cols = parseColumns($set[$table]);
        foreach ($requiredColumns as $column) {
            check("$table.$column in $dialect schema", in_array($column, $cols, true), 'found: ' . implode(',', $cols));
        }
    }
}

check('mysql seed does not create an empty following school year', !str_contains($mysql, '(CONCAT(@sy + 1') && !str_contains($mysql, 'start_year = @sy + 1'));

foreach (['migration_schoolyear.sql', 'migration_schoolyear.mysql.sql'] as $migration) {
    $sql = file_get_contents(__DIR__ . '/../database/' . $migration);
    check("$migration uses the calendar-year start", !str_contains($sql, 'EXTRACT(MONTH FROM NOW()) < 6') && !str_contains($sql, 'MONTH(CURDATE()) < 6'));
}
foreach (['migration_election_target_schoolyear.sql', 'migration_election_target_schoolyear.mysql.sql'] as $migration) {
    $sql = file_get_contents(__DIR__ . '/../database/' . $migration);
    check("$migration does not backfill a future school year", !str_contains($sql, '::INTEGER + 1 INTO next_start') && !str_contains($sql, '@next_start = YEAR(CURDATE()) + 1'));
}

// (c)/(d) perf indexes present in both
foreach (['mysql' => $mysql, 'pg' => $pg] as $dialect => $sql) {
    $idx = parseIndexes($sql);
    check("idx_votes_position in $dialect schema", in_array('idx_votes_position', $idx, true));
    check("idx_elections_status in $dialect schema", in_array('idx_elections_status', $idx, true));
}

if ($failures > 0) {
    echo "\n$failures assertion(s) failed\n";
    exit(1);
}
echo "\nAll assertions passed\n";
exit(0);
