<?php

declare(strict_types=1);

/**
 * Deterministic local demo reset for MySQL/MariaDB.
 *
 * Run only after taking a backup:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\voting-app3-qoder\database\demo_seed.php --reset-demo
 *
 * The script preserves admins, site_settings (including the SSG logo),
 * year_levels, and the existing 987654321 account/password. Everything in
 * the demo election/student scope is replaced inside one transaction.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This demo reset is available only from the command line.');
}

if ($argc !== 2 || $argv[1] !== '--reset-demo') {
    fwrite(STDERR, "Refusing to reset. Usage: php database/demo_seed.php --reset-demo\n");
    exit(1);
}

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';

// The web exception handler renders HTML; a CLI reset should fail plainly.
restore_exception_handler();

function demoSeedAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pdo = null;

try {
    demoSeedAssert(isMysql(), 'This seed supports the app\'s MySQL/MariaDB driver only.');

    $pdo = getDbConnection();
    $pdo->beginTransaction();

    $standardYearLevels = ['1st Year', '2nd Year', '3rd Year', '4th Year'];
    $storedYearLevels = $pdo->query('SELECT name FROM year_levels ORDER BY sort_order, name')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($standardYearLevels as $level) {
        demoSeedAssert(in_array($level, $storedYearLevels, true), "Missing preserved year level: {$level}");
    }

    $demoStmt = $pdo->prepare("SELECT * FROM users WHERE student_id = '987654321' FOR UPDATE");
    $demoStmt->execute();
    $demo = $demoStmt->fetch();
    demoSeedAssert(is_array($demo), 'The preserved demo account 987654321 is missing; reset aborted.');
    $demoId = (int) $demo['id'];
    $demoPassword = $demo['password'];
    demoSeedAssert(is_string($demoPassword) && $demoPassword !== '', 'The demo account has no password to preserve; reset aborted.');

    // FK-safe reset order. The demo row is temporarily detached only from
    // the two configuration tables that must be rebuilt, then updated below.
    foreach ([
        'ballot_submissions',
        'vote_drafts',
        'votes',
        'election_positions',
        'candidates',
        'elections',
        'positions',
    ] as $table) {
        $pdo->exec("DELETE FROM `{$table}`");
    }

    $pdo->exec("DELETE FROM users WHERE student_id <> '987654321'");
    $pdo->prepare('UPDATE users SET program_id = NULL, school_year_id = NULL, has_voted = 0 WHERE id = :id')
        ->execute(['id' => $demoId]);
    $pdo->exec('DELETE FROM programs');
    $pdo->exec('DELETE FROM departments');
    $pdo->exec('DELETE FROM school_years');

    $faculties = [
        [
            'code' => 'Faculty of Business and Management Education',
            'programs' => ['BS Business Administration', 'BS Accountancy', 'BS Hospitality Management', 'BS Tourism Management'],
        ],
        [
            'code' => 'Faculty of Criminology',
            'programs' => ['BS Criminology'],
        ],
        [
            'code' => 'Faculty of Information and Communication Technology',
            'programs' => ['BS Computer Science', 'BS Information Technology'],
        ],
        [
            'code' => 'Faculty of Nursing',
            'programs' => ['BS Nursing'],
        ],
        [
            'code' => 'Faculty of Teacher Education',
            'programs' => ['Bachelor of Secondary Education', 'Bachelor of Elementary Education'],
        ],
        [
            'code' => 'Faculty of Liberal Arts',
            'programs' => ['Bachelor of Arts in English Language', 'Bachelor of Arts in Political Science'],
        ],
    ];

    $departmentInsert = $pdo->prepare('INSERT INTO departments (id, code, name, sort_order) VALUES (:id, :code, :name, :sort_order)');
    $programInsert = $pdo->prepare('INSERT INTO programs (id, department_id, name, sort_order) VALUES (:id, :department_id, :name, :sort_order)');
    $programCatalog = [];
    $programsByFaculty = [];
    $programId = 0;

    foreach ($faculties as $facultyIndex => $faculty) {
        $departmentId = $facultyIndex + 1;
        $departmentInsert->execute([
            'id' => $departmentId,
            'code' => $faculty['code'],
            'name' => $faculty['code'],
            'sort_order' => $facultyIndex + 1,
        ]);

        $programsByFaculty[$facultyIndex] = [];
        foreach ($faculty['programs'] as $localProgramIndex => $programName) {
            $programId++;
            $programInsert->execute([
                'id' => $programId,
                'department_id' => $departmentId,
                'name' => $programName,
                'sort_order' => $localProgramIndex + 1,
            ]);
            $program = [
                'id' => $programId,
                'faculty_index' => $facultyIndex,
                'local_index' => $localProgramIndex,
                'department' => $faculty['code'],
                'name' => $programName,
            ];
            $programCatalog[] = $program;
            $programsByFaculty[$facultyIndex][] = $program;
        }
    }
    demoSeedAssert(count($programCatalog) === 12, 'Internal error: program catalog is incomplete.');

    $schoolYearInsert = $pdo->prepare(
        'INSERT INTO school_years (id, label, start_year, is_active, sort_order, created_at) '
        . 'VALUES (:id, :label, :start_year, :is_active, :sort_order, :created_at)'
    );
    $schoolYearIds = [];
    foreach (range(2022, 2026) as $startYear) {
        $id = $startYear - 2021;
        $label = $startYear . '-' . ($startYear + 1);
        $schoolYearIds[$startYear] = $id;
        $schoolYearInsert->execute([
            'id' => $id,
            'label' => $label,
            'start_year' => $startYear,
            'is_active' => $startYear === 2026 ? 1 : 0,
            'sort_order' => $startYear,
            'created_at' => $startYear . '-06-01 00:00:00',
        ]);
    }

    $givenNames = [
        'Maria', 'Juan', 'Jose', 'Ana', 'Pedro', 'Luz', 'Miguel', 'Sofia',
        'Mateo', 'Isabel', 'Rafael', 'Camille', 'Angelo', 'Bianca', 'Nico', 'Andrea',
        'Joshua', 'Stephanie', 'Mark', 'Angel', 'Christian', 'Joyce', 'Karl', 'Denise',
        'Patrick', 'Cheryl', 'Jerome', 'Maritess', 'Dustin', 'Lovely', 'Francis', 'Michelle',
        'Albert', 'Kristine', 'Raymart', 'Jocelyn', 'Niel', 'Precious', 'Harold', 'Rowena',
    ];
    $surnames = [
        'Santos', 'Reyes', 'Cruz', 'Mendoza', 'Garcia', 'Torres', 'Ramos', 'Navarro',
        'Fernandez', 'Aquino', 'Salazar', 'Alvarado', 'Domingo', 'Ureta', 'Sibayan', 'Beltran',
        'Lim', 'Villanueva', 'Bautista', 'Castillo', 'Mercado', 'Dela Cruz', 'Gonzales', 'Lopez',
        'Hernandez', 'Francisco', 'Dizon', 'Pascual', 'Del Rosario', 'Valdez', 'Soriano', 'Cabrera',
        'Manalo', 'Ocampo', 'Santiago', 'Moreno', 'Gutierrez', 'Lorenzo', 'Marquez', 'Aguilar',
    ];
    $demoPasswordHash = '$2y$10$xWhLKxNXXmf.r.gJcS5JLOVMrLzipDcH2DV999/koNPFhFz2q2vNC';
    $userInsert = $pdo->prepare(
        'INSERT INTO users (id, student_id, name, password, department, program_id, year_level, has_voted, '
        . 'registration_status, academic_year, email, school_year_id, account_status, password_reset_pending) '
        . 'VALUES (:id, :student_id, :name, :password, :department, :program_id, :year_level, 0, '
        . ':registration_status, :academic_year, :email, :school_year_id, :account_status, 0)'
    );

    // There are 200 generated examples, forty per start year. The preserved
    // demo also starts in 2024, so the final 2024 cohort totals 41 while all
    // other cohorts total 40 (201 users overall).
    $exampleCounts = [2022 => 40, 2023 => 40, 2024 => 40, 2025 => 40, 2026 => 40];
    $voters = [];
    $exampleSequence = 0;

    foreach ($exampleCounts as $startYear => $exampleCount) {
        $yearIndex = $startYear - 2022;
        $statusPool = match ($startYear) {
            2022 => array_merge(
                array_fill(0, 24, 'graduated'),
                array_fill(0, 10, 'dropped'),
                array_fill(0, 3, 'repeating'),
                array_fill(0, 2, 'undergrad_repeating'),
                array_fill(0, 1, 'suspended_repeating')
            ),
            2023 => array_merge(
                array_fill(0, 16, 'graduated'),
                array_fill(0, 8, 'dropped'),
                array_fill(0, 8, 'repeating'),
                array_fill(0, 4, 'undergrad_repeating'),
                array_fill(0, 3, 'suspended_repeating'),
                array_fill(0, 1, 'normal')
            ),
            2024 => array_merge(
                array_fill(0, 6, 'dropped'),
                array_fill(0, 10, 'repeating'),
                array_fill(0, 7, 'undergrad_repeating'),
                array_fill(0, 6, 'suspended_repeating'),
                array_fill(0, 11, 'normal')
            ),
            2025 => array_merge(
                array_fill(0, 4, 'dropped'),
                array_fill(0, 12, 'repeating'),
                array_fill(0, 10, 'undergrad_repeating'),
                array_fill(0, 8, 'suspended_repeating'),
                array_fill(0, 6, 'normal')
            ),
            2026 => array_merge(
                array_fill(0, 34, 'normal'),
                array_fill(0, 2, 'repeating'),
                array_fill(0, 2, 'undergrad_repeating'),
                array_fill(0, 2, 'suspended_repeating')
            ),
        };
        demoSeedAssert(count($statusPool) === $exampleCount, "Internal error: bad status pool for {$startYear}.");

        for ($localIndex = 0; $localIndex < $exampleCount; $localIndex++, $exampleSequence++) {
            // A coprime stride over the 12-program catalog represents every
            // listed program in every cohort while keeping faculty distribution fixed.
            $program = $programCatalog[($exampleSequence * 7 + $yearIndex * 3) % 12];
            $studentId = sprintf('%04d%05d', $startYear, 10001 + ($localIndex * 137));
            $name = $givenNames[$exampleSequence % 40] . ' '
                . $surnames[(intdiv($exampleSequence, 40) * 3 + $exampleSequence * 7) % 40];
            $status = $statusPool[($localIndex * 17 + $yearIndex * 11) % $exampleCount];

            $levelIndex = min(4, 2026 - $startYear + 1);
            if (in_array($status, ['repeating', 'undergrad_repeating', 'suspended_repeating'], true)
                && $levelIndex > 1 && $localIndex % 3 === 0) {
                $levelIndex--;
            }
            $yearLevel = $standardYearLevels[$levelIndex - 1];

            if ($startYear === 2026) {
                $registrationStatus = $localIndex % 5 === 0 ? 'unregistered' : 'active';
            } elseif (in_array($status, ['dropped', 'graduated'], true)) {
                $registrationStatus = $localIndex % 3 === 0 ? 'suspended' : 'unregistered';
            } else {
                $accessDraw = ($exampleSequence * 13 + $localIndex * 7) % 10;
                $registrationStatus = $accessDraw < 7 ? 'active' : ($accessDraw < 9 ? 'suspended' : 'unregistered');
            }

            // Use the lowest stable IDs, skipping only the preserved demo ID.
            $userId = $exampleSequence + 1;
            if ($userId >= $demoId) {
                $userId++;
            }

            $userInsert->execute([
                'id' => $userId,
                'student_id' => $studentId,
                'name' => $name,
                'password' => $demoPasswordHash,
                'department' => $program['department'],
                'program_id' => $program['id'],
                'year_level' => $yearLevel,
                'registration_status' => $registrationStatus,
                'academic_year' => '2026-2027',
                'email' => $studentId . '@student.acc.edu.ph',
                'school_year_id' => $schoolYearIds[$startYear],
                'account_status' => $status,
            ]);

            $voters[] = [
                'id' => $userId,
                'sequence' => $exampleSequence,
                'start_year' => $startYear,
                'faculty_index' => $program['faculty_index'],
                'department' => $program['department'],
            ];
        }
    }
    demoSeedAssert($exampleSequence === 200, 'Internal error: generated user count is not 200.');

    $demoProgram = $programsByFaculty[2][1];
    $pdo->prepare(
        'UPDATE users SET department = :department, program_id = :program_id, school_year_id = :school_year_id, '
        . "year_level = '3rd Year', registration_status = 'active', account_status = 'normal', "
        . "academic_year = '2026-2027', has_voted = 0 WHERE id = :id"
    )->execute([
        'department' => $demoProgram['department'],
        'program_id' => $demoProgram['id'],
        'school_year_id' => $schoolYearIds[2024],
        'id' => $demoId,
    ]);
    $voters[] = [
        'id' => $demoId,
        'sequence' => 200,
        'start_year' => 2024,
        'faculty_index' => 2,
        'department' => $demoProgram['department'],
    ];

    $electionInsert = $pdo->prepare(
        'INSERT INTO elections (id, name, type, department, status, start_date, end_date, results_visibility, '
        . 'parties_enabled, created_at, parties, target_school_year_id) '
        . 'VALUES (:id, :name, :type, :department, :status, :start_date, :end_date, :results_visibility, '
        . '0, :created_at, :parties, :target_school_year_id)'
    );
    $positionInsert = $pdo->prepare('INSERT INTO positions (id, title) VALUES (:id, :title)');
    $electionPositionInsert = $pdo->prepare(
        'INSERT INTO election_positions (id, election_id, position_id, winner_count, candidate_limit, year_restriction) '
        . 'VALUES (:id, :election_id, :position_id, 1, 2, NULL)'
    );
    $candidateInsert = $pdo->prepare(
        'INSERT INTO candidates (id, position_id, photo, course, candidate_year, platform, party, name, department) '
        . 'VALUES (:id, :position_id, NULL, :course, :candidate_year, :platform, NULL, :name, :department)'
    );

    $ssgPositions = ['President', 'Vice President', 'Secretary', 'Treasurer', 'Auditor'];
    $dsgPositions = ['Governor', 'Vice Governor', 'Secretary'];
    $platforms = [
        'President' => 'Publish a semester action tracker and hold monthly open assemblies with response deadlines.',
        'Vice President' => 'Create a student help desk and a peer mentoring network across all year levels.',
        'Secretary' => 'Release clear meeting minutes and maintain a searchable archive of council decisions.',
        'Treasurer' => 'Post itemized budgets before approval and publish regular financial summaries.',
        'Auditor' => 'Establish an independent audit review with rotating student representatives.',
        'Governor' => 'Set a public faculty council agenda and report progress at regular student forums.',
        'Vice Governor' => 'Coordinate student welfare programs and faculty-wide peer support activities.',
    ];
    $facultyFocus = [
        'Support student enterprise projects and career readiness activities.',
        'Strengthen practical-training welfare and student representation.',
        'Improve digital services and peer technology mentoring.',
        'Expand student wellness and collaborative study support.',
        'Share teaching resources and strengthen peer tutoring.',
        'Increase student voice and coordinated academic support.',
    ];

    $elections = [];
    $positionSequence = 0;
    $candidateSequence = 0;

    foreach (range(2022, 2025) as $startYear) {
        $yearIndex = $startYear - 2022;
        $label = $startYear . '-' . ($startYear + 1);
        $scopes = [['type' => 'SSG', 'faculty_index' => null]];
        foreach ($faculties as $facultyIndex => $faculty) {
            $scopes[] = ['type' => 'DSG', 'faculty_index' => $facultyIndex];
        }

        foreach ($scopes as $scopeIndex => $scope) {
            $electionSequence = ($yearIndex * 7) + $scopeIndex;
            $electionId = $electionSequence + 1;
            $isSsg = $scope['type'] === 'SSG';
            $facultyIndex = $scope['faculty_index'];

            if ($isSsg) {
                $name = "SSG General Elections {$label}";
                $department = null;
                $startDate = $startYear . '-10-15 08:00:00';
                $positionTitles = $ssgPositions;
            } else {
                $name = $faculties[$facultyIndex]['code'] . " DSG Election {$label}";
                $department = $faculties[$facultyIndex]['code'];
                $novemberDay = 3 + ($facultyIndex * 2);
                $startDate = sprintf('%04d-11-%02d 08:00:00', $startYear, $novemberDay);
                $positionTitles = $dsgPositions;
            }
            $endDate = date('Y-m-d H:i:s', strtotime($startDate) + (9 * 3600));
            $createdAt = date('Y-m-d H:i:s', strtotime($startDate) - (14 * 86400));

            $electionInsert->execute([
                'id' => $electionId,
                'name' => $name,
                'type' => $scope['type'],
                'department' => $department,
                'status' => 'ended',
                'start_date' => $startDate,
                'end_date' => $endDate,
                'results_visibility' => 'after',
                'created_at' => $createdAt,
                'parties' => '[]',
                'target_school_year_id' => $schoolYearIds[$startYear],
            ]);

            $election = [
                'id' => $electionId,
                'sequence' => $electionSequence,
                'type' => $scope['type'],
                'faculty_index' => $facultyIndex,
                'department' => $department,
                'start_year' => $startYear,
                'start_date' => $startDate,
                'positions' => [],
            ];

            foreach ($positionTitles as $positionIndex => $title) {
                $positionSequence++;
                $positionId = $positionSequence;
                $positionInsert->execute(['id' => $positionId, 'title' => $title]);
                $electionPositionInsert->execute([
                    'id' => $positionId,
                    'election_id' => $electionId,
                    'position_id' => $positionId,
                ]);

                $candidateIds = [];
                for ($candidateIndex = 0; $candidateIndex < 2; $candidateIndex++) {
                    $candidateSequence++;
                    $candidateId = $candidateSequence;
                    $candidateFacultyIndex = $isSsg
                        ? (($yearIndex * 2) + $positionIndex + $candidateIndex) % 6
                        : $facultyIndex;
                    $facultyPrograms = $programsByFaculty[$candidateFacultyIndex];
                    $course = $facultyPrograms[($candidateSequence + $positionIndex) % count($facultyPrograms)]['name'];
                    $candidateYear = ['2nd Year', '3rd Year', '4th Year'][($yearIndex + $positionIndex + $candidateIndex) % 3];
                    $candidateName = $givenNames[$candidateSequence % 40] . ' '
                        . $surnames[(intdiv($candidateSequence, 40) * 7 + $candidateSequence * 11) % 40];
                    $platform = $platforms[$title] . ' ' . $facultyFocus[$candidateFacultyIndex];

                    $candidateInsert->execute([
                        'id' => $candidateId,
                        'position_id' => $positionId,
                        'course' => $course,
                        'candidate_year' => $candidateYear,
                        'platform' => $platform,
                        'name' => $candidateName,
                        'department' => $faculties[$candidateFacultyIndex]['code'],
                    ]);
                    $candidateIds[] = $candidateId;
                }

                $election['positions'][] = [
                    'position_id' => $positionId,
                    'candidate_ids' => $candidateIds,
                ];
            }
            $elections[] = $election;
        }
    }

    demoSeedAssert(count($elections) === 28, 'Internal error: election count is not 28.');
    demoSeedAssert($positionSequence === 92, 'Internal error: position count is not 92.');
    demoSeedAssert($candidateSequence === 184, 'Internal error: candidate count is not 184.');

    $ballotInsert = $pdo->prepare(
        'INSERT INTO ballot_submissions (user_id, election_id, submitted_at) VALUES (:user_id, :election_id, :submitted_at)'
    );
    $voteInsert = $pdo->prepare(
        'INSERT INTO votes (user_id, candidate_id, position_id, voted_at) VALUES (:user_id, :candidate_id, :position_id, :voted_at)'
    );
    $ballotCount = 0;
    $voteCount = 0;

    foreach ($voters as $voter) {
        foreach ($elections as $election) {
            // A cohort becomes eligible in its own start year. DSG ballots
            // additionally require the voter's current program faculty.
            if ($voter['start_year'] > $election['start_year']) {
                continue;
            }
            if ($election['type'] === 'DSG' && $voter['department'] !== $election['department']) {
                continue;
            }

            // Fixed 70-85% turnout and candidate choice; no clock or RNG input.
            $turnout = 70 + (($voter['sequence'] * 11 + $election['sequence'] * 7) % 16);
            $draw = ($voter['sequence'] * 37 + $election['sequence'] * 19 + ($election['faculty_index'] ?? 0) * 13) % 100;
            if ($draw >= $turnout) {
                continue;
            }

            $slot = ($voter['sequence'] * 7 + $election['sequence'] * 11) % 72;
            $votedAt = date('Y-m-d H:i:s', strtotime($election['start_date']) + ($slot * 3600) + (($voter['sequence'] % 60) * 60));
            $ballotInsert->execute([
                'user_id' => $voter['id'],
                'election_id' => $election['id'],
                'submitted_at' => $votedAt,
            ]);
            $ballotCount++;

            foreach ($election['positions'] as $positionIndex => $position) {
                $candidateIndex = ($voter['sequence'] + ($election['sequence'] * 3) + ($positionIndex * 5)) % 2;
                $voteInsert->execute([
                    'user_id' => $voter['id'],
                    'candidate_id' => $position['candidate_ids'][$candidateIndex],
                    'position_id' => $position['position_id'],
                    'voted_at' => $votedAt,
                ]);
                $voteCount++;
            }
        }
    }

    $pdo->exec('UPDATE users SET has_voted = 0');
    $pdo->exec('UPDATE users SET has_voted = 1 WHERE id IN (SELECT user_id FROM ballot_submissions)');

    $scalar = static fn(string $sql): string => (string) $pdo->query($sql)->fetchColumn();
    demoSeedAssert($scalar('SELECT COUNT(*) FROM departments') === '6', 'Department verification failed.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM programs') === '12', 'Program verification failed.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM school_years') === '5', 'School-year verification failed.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM school_years WHERE is_active = 1 AND label = \'2026-2027\'') === '1', 'Active school-year verification failed.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM users') === '201', 'User verification failed.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM users WHERE program_id IS NULL') === '0', 'A user has no program.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM users u JOIN programs p ON p.id = u.program_id JOIN departments d ON d.id = p.department_id WHERE u.department <> d.code') === '0', 'A user faculty is not synchronized with its program.');
    $cohortCounts = $pdo->query('SELECT school_year_id, COUNT(*) AS total FROM users GROUP BY school_year_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($schoolYearIds as $startYear => $schoolYearId) {
        $expected = $startYear === 2024 ? 41 : 40;
        demoSeedAssert((int) ($cohortCounts[$schoolYearId] ?? 0) === $expected, "Cohort {$startYear} does not contain the expected {$expected} users.");
    }
    demoSeedAssert($scalar('SELECT COUNT(*) FROM elections') === '28', 'Election verification failed.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM elections WHERE status <> \'ended\'') === '0', 'A seeded election is not ended.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM elections WHERE id = 114') === '0', 'Election 114 still exists.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM elections e JOIN school_years sy ON sy.id = e.target_school_year_id WHERE sy.start_year = 2026') === '0', 'The current school year contains an election.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM (SELECT ep.id FROM election_positions ep LEFT JOIN candidates c ON c.position_id = ep.position_id GROUP BY ep.id HAVING COUNT(c.id) < 2) x') === '0', 'A position has fewer than two candidates.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM ballot_submissions') === (string) $ballotCount && $ballotCount > 100, 'Ballot verification failed.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM votes') === (string) $voteCount && $voteCount > 1000, 'Vote verification failed.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM ballot_submissions bs WHERE NOT EXISTS (SELECT 1 FROM votes v JOIN election_positions ep ON ep.position_id = v.position_id WHERE v.user_id = bs.user_id AND ep.election_id = bs.election_id)') === '0', 'An empty ballot was generated.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM votes v JOIN candidates c ON c.id = v.candidate_id JOIN election_positions voted_ep ON voted_ep.position_id = v.position_id JOIN election_positions candidate_ep ON candidate_ep.position_id = c.position_id WHERE voted_ep.election_id <> candidate_ep.election_id') === '0', 'A vote references another election\'s position.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM (SELECT v.user_id, ep.election_id, v.position_id, COUNT(*) AS picks FROM votes v JOIN election_positions ep ON ep.position_id = v.position_id GROUP BY v.user_id, ep.election_id, v.position_id HAVING picks > 1) x') === '0', 'A voter selected multiple candidates for one position.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM ballot_submissions bs JOIN users u ON u.id = bs.user_id JOIN school_years sy ON sy.id = u.school_year_id JOIN elections e ON e.id = bs.election_id JOIN school_years target ON target.id = e.target_school_year_id WHERE sy.start_year > target.start_year OR (e.type = \'DSG\' AND u.department <> e.department)') === '0', 'An ineligible historical ballot was generated.');
    demoSeedAssert($scalar('SELECT COUNT(*) FROM users u WHERE u.has_voted <> EXISTS (SELECT 1 FROM ballot_submissions bs WHERE bs.user_id = u.id)') === '0', 'A has_voted flag is stale.');

    $demoCheck = $pdo->prepare("SELECT password, department, program_id, year_level, school_year_id, registration_status, account_status FROM users WHERE id = :id");
    $demoCheck->execute(['id' => $demoId]);
    $seededDemo = $demoCheck->fetch();
    demoSeedAssert($seededDemo['password'] === $demoPassword, 'The preserved demo password changed.');
    demoSeedAssert($seededDemo['department'] === $demoProgram['department']
        && (int) $seededDemo['program_id'] === $demoProgram['id']
        && $seededDemo['year_level'] === '3rd Year'
        && (int) $seededDemo['school_year_id'] === $schoolYearIds[2024]
        && $seededDemo['registration_status'] === 'active'
        && $seededDemo['account_status'] === 'normal', 'Demo account verification failed.');

    $pdo->commit();

    echo "Demo reset complete: 201 users (200 examples + preserved demo), 28 ended elections, "
        . "92 positions, 184 candidates, {$ballotCount} ballots, {$voteCount} votes.\n";
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Demo reset aborted and rolled back: ' . $e->getMessage() . "\n");
    exit(1);
}
