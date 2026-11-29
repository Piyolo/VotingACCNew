<?php

$root = dirname(__DIR__);
$failures = 0;

function assertStudentActivation(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}" . ($detail !== '' ? " - {$detail}" : '') . "\n");
    $failures++;
}

$helperPath = $root . '/includes/student_records.php';
$helperSource = is_file($helperPath) ? file_get_contents($helperPath) : '';
assertStudentActivation('student activation and import helper exists', $helperSource !== '');
if ($helperSource === '') {
    fwrite(STDERR, "1 student activation/import contract assertion(s) failed\n");
    exit(1);
}

require_once $root . '/includes/functions.php';
require_once $helperPath;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('
    CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        student_id TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        department TEXT NOT NULL,
        program_id INTEGER,
        school_year_id INTEGER,
        year_level TEXT,
        password TEXT,
        registration_status TEXT NOT NULL DEFAULT \'unregistered\',
        account_status TEXT NOT NULL DEFAULT \'normal\',
        password_reset_pending INTEGER NOT NULL DEFAULT 0
    );
    CREATE TABLE programs (id INTEGER PRIMARY KEY, name TEXT NOT NULL);
    CREATE TABLE school_years (id INTEGER PRIMARY KEY, label TEXT NOT NULL, start_year INTEGER NOT NULL);
    CREATE TABLE year_levels (name TEXT NOT NULL, sort_order INTEGER NOT NULL);
');
$pdo->exec("INSERT INTO programs (id, name) VALUES (10, 'BS Information Technology');");
$pdo->exec("INSERT INTO school_years (id, label, start_year) VALUES (1, '2025-2026', 2025);");
$pdo->exec("INSERT INTO year_levels (name, sort_order) VALUES ('1st Year',1),('2nd Year',2),('3rd Year',3),('4th Year',4);");

$insert = $pdo->prepare('INSERT INTO users (student_id,name,department,program_id,school_year_id,year_level,password,registration_status,account_status,password_reset_pending) VALUES (?,?,?,?,?,?,?,?,?,?)');
$insert->execute(['202500001', 'Ada Example', 'FICT', 10, 1, '2nd Year', null, 'unregistered', 'normal', 1]);
$insert->execute(['202500002', 'Active Example', 'FICT', 10, 1, '2nd Year', 'existing-hash', 'active', 'normal', 0]);
$insert->execute(['202500003', 'Suspended Example', 'FICT', 10, 1, '2nd Year', null, 'suspended', 'normal', 0]);
$insert->execute(['202500004', 'Dropped Example', 'FICT', 10, 1, '2nd Year', null, 'unregistered', 'dropped', 0]);
$insert->execute(['202500005', 'Incomplete Example', 'FICT', null, null, null, null, 'unregistered', 'normal', 0]);

$lookup = loadStudentActivationRecord($pdo, '202500001');
assertStudentActivation('ID lookup returns official student details', ($lookup['ok'] ?? false) && $lookup['student']['name'] === 'Ada Example' && $lookup['student']['program'] === 'BS Information Technology' && $lookup['student']['school_year_label'] === '2025-2026');
assertStudentActivation('ID lookup rejects an unknown student', !(loadStudentActivationRecord($pdo, '202599999')['ok'] ?? false));
assertStudentActivation('ID lookup rejects an active account', !(loadStudentActivationRecord($pdo, '202500002')['ok'] ?? false));
assertStudentActivation('ID lookup rejects a suspended account', !(loadStudentActivationRecord($pdo, '202500003')['ok'] ?? false));
assertStudentActivation('ID lookup rejects a dropped lifecycle', !(loadStudentActivationRecord($pdo, '202500004')['ok'] ?? false));
assertStudentActivation('ID lookup rejects an incomplete official record', !(loadStudentActivationRecord($pdo, '202500005')['ok'] ?? false));

$sameLevel = activateStudentRecord($pdo, '202500001', 'StrongPass1', '2nd Year', false);
assertStudentActivation('activation sets a verified password and active access', ($sameLevel['ok'] ?? false) && password_verify('StrongPass1', $pdo->query("SELECT password FROM users WHERE student_id='202500001'")->fetchColumn()));
$activated = $pdo->query("SELECT registration_status,password_reset_pending,year_level,account_status FROM users WHERE student_id='202500001'")->fetch(PDO::FETCH_ASSOC);
assertStudentActivation('activation clears the forced password reset', $activated['registration_status'] === 'active' && (int) $activated['password_reset_pending'] === 0 && $activated['year_level'] === '2nd Year' && $activated['account_status'] === 'normal');
$secondActivation = activateStudentRecord($pdo, '202500001', 'OtherPass2', '2nd Year', false);
assertStudentActivation('an activated account cannot be claimed again', !($secondActivation['ok'] ?? false) && password_verify('StrongPass1', $pdo->query("SELECT password FROM users WHERE student_id='202500001'")->fetchColumn()));

$insert->execute(['202500006', 'Level Change Example', 'FICT', 10, 1, '2nd Year', null, 'unregistered', 'normal', 0]);
$unconfirmed = activateStudentRecord($pdo, '202500006', 'StrongPass3', '1st Year', false);
assertStudentActivation('a year-level override requires explicit confirmation', !($unconfirmed['ok'] ?? false) && $pdo->query("SELECT registration_status FROM users WHERE student_id='202500006'")->fetchColumn() === 'unregistered');
$confirmed = activateStudentRecord($pdo, '202500006', 'StrongPass3', '1st Year', true);
$changed = $pdo->query("SELECT year_level,account_status FROM users WHERE student_id='202500006'")->fetch(PDO::FETCH_ASSOC);
assertStudentActivation('a confirmed year-level override persists as repeating', ($confirmed['ok'] ?? false) && $changed['year_level'] === '1st Year' && $changed['account_status'] === 'repeating');

$insert->execute(['202400007', 'Undergrad Example', 'FICT', 10, 1, '3rd Year', null, 'unregistered', 'undergrad_repeating', 0]);
$undergrad = activateStudentRecord($pdo, '202400007', 'StrongPass4', '4th Year', true);
$undergradRow = $pdo->query("SELECT year_level,account_status FROM users WHERE student_id='202400007'")->fetch(PDO::FETCH_ASSOC);
assertStudentActivation('activation preserves an existing repeater lifecycle', ($undergrad['ok'] ?? false) && $undergradRow['year_level'] === '4th Year' && $undergradRow['account_status'] === 'undergrad_repeating');

$departments = ['FICT', 'NURSING'];
$programs = [
    ['id' => 10, 'code' => 'FICT'],
    ['id' => 20, 'code' => 'NURSING'],
];
$schoolYears = [['id' => 1, 'start_year' => 2025]];
$yearLevels = ['1st Year', '2nd Year', '3rd Year', '4th Year'];
$rows = [
    ['student_id' => '202500101', 'fullName' => 'Imported Normal', 'department' => 'FICT', 'programId' => 10, 'schoolYearId' => 1, 'yearLevel' => '', 'email' => 'normal@example.test', 'accountStatus' => 'normal'],
    ['student_id' => '202400102', 'fullName' => 'Imported Repeater', 'department' => 'NURSING', 'programId' => 20, 'schoolYearId' => 1, 'yearLevel' => '1st Year', 'email' => '', 'accountStatus' => 'repeating'],
    ['student_id' => '999999999', 'fullName' => 'Existing Student', 'department' => 'FICT', 'programId' => 10, 'schoolYearId' => 1, 'yearLevel' => '', 'email' => '', 'accountStatus' => 'normal'],
    ['student_id' => '202500101', 'fullName' => 'Duplicate In File', 'department' => 'FICT', 'programId' => 10, 'schoolYearId' => 1, 'yearLevel' => '', 'email' => '', 'accountStatus' => 'normal'],
    ['student_id' => '202500103', 'fullName' => 'Wrong Program', 'department' => 'FICT', 'programId' => 20, 'schoolYearId' => 1, 'yearLevel' => '', 'email' => '', 'accountStatus' => 'normal'],
    ['student_id' => '202500104', 'fullName' => 'Bad Email', 'department' => 'FICT', 'programId' => 10, 'schoolYearId' => 1, 'yearLevel' => '', 'email' => 'not-an-email', 'accountStatus' => 'normal'],
    ['student_id' => '202500105', 'fullName' => 'Bad Lifecycle', 'department' => 'FICT', 'programId' => 10, 'schoolYearId' => 1, 'yearLevel' => '1st Year', 'email' => '', 'accountStatus' => 'superuser'],
    ['student_id' => '202500106', 'fullName' => 'Missing Level', 'department' => 'FICT', 'programId' => 10, 'schoolYearId' => 1, 'yearLevel' => '', 'email' => '', 'accountStatus' => 'repeating'],
    ['student_id' => '123', 'fullName' => 'Bad ID', 'department' => 'FICT', 'programId' => 10, 'schoolYearId' => 1, 'yearLevel' => '', 'email' => '', 'accountStatus' => 'normal'],
];
$prepared = prepareStudentImportRows($rows, $departments, $programs, $schoolYears, $yearLevels, ['999999999'], 2026);
assertStudentActivation('import validates rows and keeps only valid unique students', count($prepared['rows']) === 2 && count($prepared['skipped']) === 7, json_encode($prepared));
assertStudentActivation('import computes normal year level from school year', $prepared['rows'][0]['yearLevel'] === '2nd Year' && $prepared['rows'][0]['accountStatus'] === 'normal');
assertStudentActivation('import preserves an admin-selected repeater level', $prepared['rows'][1]['yearLevel'] === '1st Year' && $prepared['rows'][1]['accountStatus'] === 'repeating');
assertStudentActivation('import always creates unregistered passwordless accounts', count(array_filter($prepared['rows'], static fn(array $row): bool => $row['registration_status'] === 'unregistered' && $row['password'] === null)) === 2);
$skipped = array_values($prepared['skipped']);
assertStudentActivation('import reports spreadsheet row numbers and duplicate reasons', $skipped[0]['row'] === 4 && str_contains(strtolower((string) $skipped[0]['error']), 'already'));

$tooMany = array_fill(0, 2001, $rows[0]);
$capped = prepareStudentImportRows($tooMany, $departments, $programs, $schoolYears, $yearLevels, [], 2026);
assertStudentActivation('import rejects more than 2000 rows before writing', $capped['error'] !== null && $capped['rows'] === []);

$register = file_get_contents($root . '/student/register.php');
$authStyles = file_get_contents($root . '/assets/auth.css');
$api = file_get_contents($root . '/admin/api/students.php');
$admin = file_get_contents($root . '/admin/dashboard.php');
assertStudentActivation('registration no longer creates unknown student records', !str_contains($register, 'INSERT INTO users'));
assertStudentActivation('registration exposes no editable official identity fields', !str_contains($register, 'name="full_name"') && !str_contains($register, 'name="department"') && !str_contains($register, 'name="program_id"'));
assertStudentActivation('registration displays read-only official details and confirms level overrides', str_contains($register, 'loadStudentActivationRecord') && str_contains($register, 'activateStudentRecord') && str_contains($register, 'readonly') && str_contains($register, 'confirm_year_level'));
assertStudentActivation('year-level confirmation uses an accessible on-page dialog', !str_contains($register, 'window.confirm') && str_contains($register, 'id="yearLevelConfirm"') && str_contains($register, 'role="alertdialog"') && str_contains($register, 'aria-modal="true"') && str_contains($register, 'data-year-level-choice="cancel"') && str_contains($register, 'data-year-level-choice="confirm"'));
assertStudentActivation('year-level dialog supports keyboard and backdrop cancellation', str_contains($register, "e.key === 'Escape'") && str_contains($register, "e.key !== 'Tab'") && str_contains($register, 'e.target === yearLevelConfirm') && str_contains($register, 'levelSelect.focus()'));
assertStudentActivation('keep-original action restores the roster year level', str_contains($register, "cancelChoice.addEventListener('click'") && preg_match('/cancelChoice\.addEventListener\([\s\S]*?levelSelect\.value = levelSelect\.dataset\.original/', $register) === 1);
assertStudentActivation('auth layout permits narrow mobile viewports without horizontal clipping', preg_match('/html\s*\{\s*min-width:\s*0\s*;/', $authStyles) === 1 && str_contains($authStyles, 'max-width: 100vw;'));
assertStudentActivation('student API restores bounded bulk import', str_contains($api, 'bulkImport') && str_contains($api, 'prepareStudentImportRows') && str_contains($api, '2000'));
assertStudentActivation('student API wraps valid import rows in one transaction', str_contains($api, 'beginTransaction') && str_contains($api, 'commit') && str_contains($api, 'rollBack'));
assertStudentActivation('admin offers CSV and XLSX import controls', str_contains($admin, 'accept=".csv,.xlsx"') && str_contains($admin, 'Import students') && str_contains($admin, 'bulkImport: true'));
assertStudentActivation('admin parses CSV and XLSX with explicit resource limits', str_contains($admin, 'parseStudentCSV') && str_contains($admin, 'XLSX.read') && str_contains($admin, 'sheet_to_json') && str_contains($admin, 'MAX_IMPORT_ROWS') && str_contains($admin, 'MAX_IMPORT_BYTES'));

$guideBuilder = file_get_contents($root . '/docs/_build/build_docx.py');
$diagramBuilder = file_get_contents($root . '/docs/_build/make_diagrams.py');
$obsoleteGuideClaims = ['June through May', 'June 1 cutover', 'first four digits', 'always the upcoming one', 'One election per term', 'Archive All & Start New Cycle'];
$hasObsoleteGuideClaim = false;
foreach ($obsoleteGuideClaims as $claim) {
    if (str_contains($guideBuilder, $claim) || str_contains($diagramBuilder, $claim)) {
        $hasObsoleteGuideClaim = true;
    }
}
assertStudentActivation('school-year guide removes the superseded June and automatic-targeting rules', !$hasObsoleteGuideClaim);
assertStudentActivation('school-year guide documents the current calendar and activation rules', str_contains($guideBuilder, 'January 1') && str_contains($guideBuilder, 'preloaded') && str_contains($guideBuilder, 'repeating') && str_contains($guideBuilder, 'current calendar-derived school year') && str_contains($guideBuilder, 'one calendar month after end_date'));
assertStudentActivation('school-year guide documents shared election days without a special rerun action', str_contains($guideBuilder, '8:00 AM') && str_contains($guideBuilder, '5:00 PM') && !str_contains($guideBuilder, 'may choose Re-run') && str_contains($guideBuilder, 'every faculty'));
assertStudentActivation('school-year diagrams use roster activation instead of Student ID decoding', !str_contains($diagramBuilder, 'first 4 digits = start year') && str_contains($diagramBuilder, 'Official roster') && str_contains($diagramBuilder, 'Confirm year level'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} student activation/import contract assertion(s) failed\n");
    exit(1);
}

echo "PASS: preloaded activation and spreadsheet import contracts are intact\n";
