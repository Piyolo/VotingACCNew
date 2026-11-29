<?php

$root = dirname(__DIR__);
$source = file_get_contents($root . '/admin/dashboard.php');
$api = file_get_contents($root . '/admin/api/settings.php');
$mysql = file_get_contents($root . '/database/schema.mysql.sql');
$postgres = file_get_contents($root . '/database/schema.sql');
$adminCss = preg_replace('/\s+/', ' ', file_get_contents($root . '/assets/admin-overrides.css'));
$failures = 0;

function assertProgramContract(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

function settingsFunction(string $source, string $name): string
{
    $start = strpos($source, 'function ' . $name . '(');
    if ($start === false) {
        return '';
    }
    $next = strpos($source, "\n}", $start);
    return $next === false ? '' : substr($source, $start, $next - $start + 2);
}

foreach (['mysql' => $mysql, 'postgres' => $postgres] as $dialect => $schema) {
    assertProgramContract("{$dialect} schema has faculty-linked programs", preg_match('/CREATE TABLE programs\s*\((.*?)^\)[^;]*;/ms', $schema, $match) && str_contains($match[1], 'department_id') && str_contains($match[1], 'name') && str_contains($match[1], 'UNIQUE'));
    assertProgramContract("{$dialect} program faculty foreign key is restrictive", str_contains($schema, 'programs_department_id_fkey') || str_contains($schema, 'CONSTRAINT programs_department_id_fkey'));
}

foreach (['migration_programs.sql', 'migration_programs.mysql.sql'] as $migration) {
    $path = $root . '/database/' . $migration;
    assertProgramContract("{$migration} is available and rerunnable", is_file($path) && str_contains(file_get_contents($path), 'IF NOT EXISTS'));
}

assertProgramContract('settings API returns programs with faculty names', str_contains($api, "'programs' =>") && str_contains($api, 'FROM programs p') && str_contains($api, 'JOIN departments d'));
assertProgramContract('program is an allowed settings resource', str_contains($api, "'department', 'program'"));
assertProgramContract('program creation validates faculty, name, and duplicates', str_contains($api, "if (\$type === 'program')") && str_contains($api, 'Program name is required.') && str_contains($api, 'Faculty not found.') && str_contains($api, 'already exists'));
assertProgramContract('program updates use normalized numeric IDs', str_contains($api, "if (\$type === 'program')") && str_contains($api, 'Invalid program.') && str_contains($api, 'UPDATE programs SET department_id'));
assertProgramContract('program deletion removes one identified record', str_contains($api, "if (\$type === 'program')") && str_contains($api, 'DELETE FROM programs WHERE id = :id'));
assertProgramContract('faculty deletion is blocked while programs reference it', str_contains($api, 'SELECT COUNT(*) FROM programs WHERE department_id') && str_contains($api, 'program'));

$settings = settingsFunction($source, 'renderSettingsContent');
assertProgramContract('configuration includes a dedicated program card', str_contains($settings, 'class="settings-card programs-card"') && str_contains($settings, '<h3>Programs</h3>'));
assertProgramContract('program card offers a faculty dropdown and program name', str_contains($settings, 'id="newProgramFaculty"') && str_contains($settings, 'id="newProgramName"'));
assertProgramContract('program add controls use compact direct-child sizing', str_contains($adminCss, '#appShell .settings-add-row > input[type="text"]') && str_contains($adminCss, '#appShell .settings-add-row > select') && str_contains($adminCss, '#appShell .settings-add-form label > :is(input, select) { flex: 0 0 40px; }'));
assertProgramContract('faculty and program add buttons sit beside their headings', substr_count($settings, 'class="settings-heading-actions"') >= 2 && strpos($settings, '<h3>Faculty directory</h3>') < strpos($settings, 'onclick="openAddDepartment()"') && strpos($settings, '<h3>Programs</h3>') < strpos($settings, 'onclick="openAddProgram()"'));
assertProgramContract('both add forms appear at the bottom only after activation', str_contains($settings, 'departmentAddOpen') && str_contains($settings, 'programAddOpen') && str_contains($settings, 'class="settings-add-row"') && str_contains($settings, 'id="newDeptName"') && str_contains($settings, 'id="newProgramName"'));
assertProgramContract('programs expose edit and delete actions', str_contains($settings, 'editProgram(') && str_contains($settings, 'deleteProgram('));
assertProgramContract('faculty arrangement controls are removed', !str_contains($settings, 'moveDepartment(') && !str_contains($settings, 'reorder-btns') && !str_contains($source, 'function moveDepartment('));
assertProgramContract('faculties start as read-only records until Edit is clicked', str_contains($settings, 'startDepartmentEdit(') && str_contains($settings, 'departmentEditKey') && str_contains($settings, 'readonly'));
assertProgramContract('faculty names save on blur or Enter', str_contains($settings, 'onblur="saveDepartmentRow(') && str_contains(settingsFunction($source, 'handleDepartmentNameKey'), "if (event.key === 'Enter')"));
assertProgramContract('faculty rows no longer render a Save button', !preg_match('/<button[^>]*onclick="saveDepartmentRow\([^"]*\)"[^>]*>Save<\/button>/', $settings));
assertProgramContract('program handlers are implemented', str_contains($source, 'async function createProgram(') && str_contains($source, 'async function saveProgramRow(') && str_contains($source, 'async function deleteProgram('));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} program settings contract assertion(s) failed\n");
    exit(1);
}

echo "PASS: program settings and inline faculty editing contracts are intact\n";
