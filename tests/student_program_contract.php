<?php

$root = dirname(__DIR__);
$failures = 0;

function assertStudentProgram(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

$mysql = file_get_contents($root . '/database/schema.mysql.sql');
$postgres = file_get_contents($root . '/database/schema.sql');
foreach (['mysql' => $mysql, 'postgres' => $postgres] as $dialect => $schema) {
    preg_match('/CREATE TABLE users\s*\((.*?)^\)[^;]*;/ms', $schema, $match);
    $users = $match[1] ?? '';
    assertStudentProgram("{$dialect} users schema links a program", str_contains($users, 'program_id') && str_contains($users, 'users_program_id_fkey'));
}

foreach (['migration_student_program.mysql.sql', 'migration_student_program.sql'] as $migration) {
    $path = $root . '/database/' . $migration;
    $sql = is_file($path) ? file_get_contents($path) : '';
    assertStudentProgram("{$migration} is rerunnable", $sql !== '' && (str_contains($sql, 'IF NOT EXISTS') || str_contains($sql, 'information_schema') || str_contains($sql, 'pg_constraint')));
    assertStudentProgram("{$migration} adds the program foreign key", str_contains($sql, 'users_program_id_fkey'));
}

$api = file_get_contents($root . '/admin/api/students.php');
$admin = file_get_contents($root . '/admin/dashboard.php');
$register = file_get_contents($root . '/student/register.php');
$settings = file_get_contents($root . '/admin/api/settings.php');

assertStudentProgram('student list returns program and faculty', str_contains($api, 'p.name AS program') && str_contains($api, 'u.department') && str_contains($api, "'program_id' =>"));
assertStudentProgram('student list joins ballot submissions once', str_contains($api, 'LEFT JOIN ballot_submissions bs ON bs.user_id = u.id') && str_contains($api, 'GROUP BY u.id'));
assertStudentProgram('student writes validate the selected program and its faculty', str_contains($api, 'SELECT p.id, p.department_id, d.code') && str_contains($api, 'does not belong to'));
assertStudentProgram('student creation persists the program and authoritative faculty', str_contains($api, 'INSERT INTO users (student_id, name, department, program_id') && str_contains($api, "'program_id' => \$programId"));
assertStudentProgram('student updates persist the program and authoritative faculty', str_contains($api, "'program_id' =>") && str_contains($api, "'department' => \$program['code']"));
assertStudentProgram('activation uses the preloaded faculty-linked program without creating a new record', str_contains($register, 'loadStudentActivationRecord') && str_contains($register, 'readonly') && !str_contains($register, 'INSERT INTO users') && !str_contains($register, 'name="program_id"'));
assertStudentProgram('admin student overview keeps program and omits individual ballot data', str_contains($admin, '<th scope="col">Program</th>') && !str_contains($admin, '<th scope="col">Votes</th>') && !str_contains($admin, '<th scope="col">Participation</th>') && !str_contains($admin, 's.vote_count'));
assertStudentProgram('admin student rows keep access status, student status, and edit controls', str_contains($admin, '<th scope="col">Access Status</th>') && str_contains($admin, '<th scope="col">Student Status</th>') && str_contains($admin, 'onclick="editStudent(${s.id})"'));
assertStudentProgram('admin student editor omits individual voting status', !str_contains($admin, '<h3>Voting status</h3>') && !str_contains($admin, 'votedElectionIds'));
assertStudentProgram('admin student form assigns a program after faculty', str_contains($admin, 'id="s_program"') && str_contains($admin, 'onStudentFacultyChange(') && str_contains($admin, 'programId: parseInt(programId, 10)'));
assertStudentProgram('program reassignment keeps student faculty synchronized', str_contains($settings, 'UPDATE users SET department = :new WHERE program_id = :id'));
assertStudentProgram('assigned programs cannot be deleted', str_contains($settings, 'SELECT COUNT(*) FROM users WHERE program_id'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} student program contract assertion(s) failed\n");
    exit(1);
}

echo "PASS: student program assignment contracts are intact\n";
