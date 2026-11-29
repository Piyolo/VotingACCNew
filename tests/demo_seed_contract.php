<?php

$pdo = new PDO('mysql:host=127.0.0.1;dbname=voting_app;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$failures = 0;

function assertSeed(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}" . ($detail !== '' ? " - {$detail}" : '') . "\n");
    $failures++;
}

function seedRows(PDO $pdo, string $sql): array
{
    return $pdo->query($sql)->fetchAll();
}

function seedScalar(PDO $pdo, string $sql): string
{
    return (string) $pdo->query($sql)->fetchColumn();
}

$columns = seedRows($pdo, "SHOW COLUMNS FROM users LIKE 'program_id'");
$hasProgramId = count($columns) === 1;
$programColumn = $hasProgramId ? 'program_id' : 'NULL';
assertSeed('students have a faculty-linked program', $hasProgramId);

$departments = seedRows($pdo, 'SELECT id, code, name FROM departments ORDER BY sort_order, id');
$expectedDepartments = [
    'Faculty of Business and Management Education',
    'Faculty of Criminology',
    'Faculty of Information and Communication Technology',
    'Faculty of Nursing',
    'Faculty of Teacher Education',
    'Faculty of Liberal Arts',
    'Faculty of Hospitality and Tourism Management',
];
$departmentNames = array_column($departments, 'name');
assertSeed('configuration contains exactly the seven requested faculties', $departmentNames === $expectedDepartments, json_encode($departmentNames));

$expectedPrograms = [
    'Faculty of Business and Management Education' => [
        'BS Business Administration',
        'BS Accountancy',
    ],
    'Faculty of Criminology' => ['BS Criminology'],
    'Faculty of Information and Communication Technology' => ['BS Computer Science', 'BS Information Technology'],
    'Faculty of Nursing' => ['BS Nursing'],
    'Faculty of Teacher Education' => ['Bachelor of Secondary Education', 'Bachelor of Arts in English Language', 'Bachelor of Elementary Education'],
    'Faculty of Liberal Arts' => ['Bachelor of Arts in Political Science'],
    'Faculty of Hospitality and Tourism Management' => ['BS Hospitality Management', 'BS Tourism Management'],
];
$programRows = seedRows($pdo, 'SELECT d.name AS faculty, p.name AS program FROM programs p JOIN departments d ON d.id = p.department_id ORDER BY d.sort_order, p.sort_order, p.id');
$programsByFaculty = [];
foreach ($programRows as $row) {
    $programsByFaculty[$row['faculty']][] = $row['program'];
}
assertSeed('configuration contains exactly the twelve requested programs', $programsByFaculty === $expectedPrograms, json_encode($programsByFaculty));

$years = seedRows($pdo, 'SELECT label, start_year, is_active FROM school_years ORDER BY start_year');
assertSeed('school years stop at the current 2026-2027 cycle', array_column($years, 'label') === ['2022-2023', '2023-2024', '2024-2025', '2025-2026', '2026-2027'], json_encode($years));
$activeYear = seedRows($pdo, 'SELECT label FROM school_years WHERE is_active = 1');
assertSeed('2026-2027 is the only active school year', count($activeYear) === 1 && $activeYear[0]['label'] === '2026-2027');

$electionCounts = seedRows($pdo, "SELECT sy.label, COUNT(e.id) AS total, SUM(e.type = 'SSG') AS ssg, SUM(e.type = 'DSG') AS dsg FROM school_years sy LEFT JOIN elections e ON e.target_school_year_id = sy.id GROUP BY sy.id, sy.label ORDER BY sy.start_year");
$countsByYear = [];
foreach ($electionCounts as $row) {
    $countsByYear[$row['label']] = $row;
}
foreach (['2022-2023', '2023-2024', '2024-2025', '2025-2026'] as $label) {
    $row = $countsByYear[$label] ?? [];
    assertSeed("{$label} has one SSG and six faculty DSG elections", (int) ($row['total'] ?? 0) === 7 && (int) ($row['ssg'] ?? 0) === 1 && (int) ($row['dsg'] ?? 0) === 6, json_encode($row));
}
assertSeed('2026-2027 remains empty for election testing', (int) ($countsByYear['2026-2027']['total'] ?? 0) === 0);
assertSeed('all seeded elections are finished', seedScalar($pdo, "SELECT COUNT(*) FROM elections WHERE status NOT IN ('closed', 'ended')") === '0');
assertSeed('seeded election days run from 8AM to 5PM on one date', seedScalar($pdo, "SELECT COUNT(*) FROM elections WHERE TIME(start_date) <> '08:00:00' OR TIME(end_date) <> '17:00:00' OR DATE(start_date) <> DATE(end_date)") === '0');
assertSeed('the old protected election was removed by the requested reset', seedScalar($pdo, 'SELECT COUNT(*) FROM elections WHERE id = 114') === '0');

$emptyPositions = seedScalar($pdo, 'SELECT COUNT(*) FROM (SELECT ep.id FROM election_positions ep LEFT JOIN candidates c ON c.position_id = ep.position_id GROUP BY ep.id HAVING COUNT(c.id) < 2) AS thin_positions');
assertSeed('every election position has at least two example candidates', $emptyPositions === '0');
$electionsWithoutPositions = seedScalar($pdo, 'SELECT COUNT(*) FROM elections e LEFT JOIN election_positions ep ON ep.election_id = e.id WHERE ep.id IS NULL');
assertSeed('every election has example positions', $electionsWithoutPositions === '0');

$userCount = seedScalar($pdo, 'SELECT COUNT(*) FROM users WHERE id BETWEEN 1 AND 201');
assertSeed('seeded voter roll contains the demo account plus 200 examples', $userCount === '201', $userCount);
assertSeed('the demo account is preserved', seedScalar($pdo, "SELECT COUNT(*) FROM users WHERE student_id = '987654321'") === '1');
assertSeed('every student is assigned to a program', seedScalar($pdo, "SELECT COUNT(*) FROM users WHERE {$programColumn} IS NULL") === '0');
$cohortCounts = seedRows($pdo, "SELECT sy.start_year, COUNT(u.id) AS total FROM school_years sy LEFT JOIN users u ON u.school_year_id = sy.id AND u.id BETWEEN 1 AND 201 AND u.student_id <> '987654321' GROUP BY sy.id, sy.start_year ORDER BY sy.start_year");
foreach ($cohortCounts as $row) {
    assertSeed("seeded cohort {$row['start_year']} has forty example students", (int) $row['total'] === 40, (string) $row['total']);
}
$statuses = array_column(seedRows($pdo, 'SELECT DISTINCT account_status FROM users ORDER BY account_status'), 'account_status');
$expectedStatuses = ['dropped', 'graduated', 'normal', 'repeating', 'suspended_repeating', 'undergrad_repeating'];
assertSeed('all real-world lifecycle statuses are represented', $statuses === $expectedStatuses, json_encode($statuses));
$accessStatuses = array_column(seedRows($pdo, 'SELECT DISTINCT registration_status FROM users ORDER BY registration_status'), 'registration_status');
assertSeed('active, suspended, and unregistered access states are represented', $accessStatuses === ['active', 'suspended', 'unregistered'], json_encode($accessStatuses));

$voteCount = seedScalar($pdo, 'SELECT COUNT(*) FROM votes');
$ballotCount = seedScalar($pdo, 'SELECT COUNT(*) FROM ballot_submissions');
assertSeed('historical elections include example vote counts', (int) $voteCount > 1000, $voteCount);
assertSeed('historical elections include submitted ballot records', (int) $ballotCount > 100, $ballotCount);
$emptyBallots = seedScalar($pdo, 'SELECT COUNT(*) FROM ballot_submissions bs WHERE NOT EXISTS (SELECT 1 FROM votes v JOIN candidates c ON c.id = v.candidate_id JOIN election_positions ep ON ep.position_id = c.position_id WHERE v.user_id = bs.user_id AND ep.election_id = bs.election_id)');
assertSeed('every submitted ballot has at least one recorded vote', $emptyBallots === '0');
assertSeed('no votes reference another election position', seedScalar($pdo, 'SELECT COUNT(*) FROM votes v JOIN candidates c ON c.id = v.candidate_id JOIN election_positions voted_ep ON voted_ep.position_id = v.position_id JOIN election_positions candidate_ep ON candidate_ep.position_id = c.position_id WHERE voted_ep.election_id <> candidate_ep.election_id') === '0');

if ($failures > 0) {
    fwrite(STDERR, "{$failures} demo seed assertion(s) failed\n");
    exit(1);
}

echo "PASS: historical election and student demo fixtures are complete\n";
