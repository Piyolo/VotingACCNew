<?php

declare(strict_types=1);

/**
 * One-off reset for the 2026-2027 school year elections.
 *
 * Deletes every election whose target school year is 2026-2027 (with its
 * positions, candidates, votes, ballots and drafts — all FK cascades),
 * then creates one fresh election per department plus the SSG, each with
 * SSG: 5 positions / DSG: 3 positions and 2 candidates per position.
 * New elections are created as drafts (start/end placeholders) so the
 * election office schedules and publishes them from the admin UI.
 *
 * Supports MySQL/MariaDB (XAMPP) only. Run from the CLI:
 *   C:\xampp\php\php.exe C:\xampp\htdocs\voting-app3-qoder\database\reset_school_year_2026_elections.php
 *
 * The exact school-year label lives in $SCHOOL_YEAR_LABEL.
 */

const SCHOOL_YEAR_LABEL = '2026-2027';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This reset is available only from the command line.');
}

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';

// The web exception handler renders HTML; a CLI reset should fail plainly.
restore_exception_handler();

function resetAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pdo = null;

try {
    resetAssert(isMysql(), "This reset supports the app's MySQL/MariaDB driver only.");

    $pdo = getDbConnection();
    $pdo->beginTransaction();

    $yearStmt = $pdo->prepare('SELECT id FROM school_years WHERE label = :label LIMIT 1');
    $yearStmt->execute([':label' => SCHOOL_YEAR_LABEL]);
    $schoolYearId = (int) $yearStmt->fetchColumn();
    resetAssert($schoolYearId > 0, 'School year ' . SCHOOL_YEAR_LABEL . ' not found; reset aborted.');

    $ownedPositionsStmt = $pdo->prepare(
        'SELECT p.id FROM positions p '
        . 'JOIN election_positions ep ON ep.position_id = p.id '
        . 'JOIN elections e ON e.id = ep.election_id '
        . 'WHERE e.target_school_year_id = :id'
    );
    $ownedPositionsStmt->execute([':id' => $schoolYearId]);
    $ownedPositionIds = $ownedPositionsStmt->fetchAll(PDO::FETCH_COLUMN);

    $electionDelete = $pdo->prepare('DELETE FROM elections WHERE target_school_year_id = :id');
    $electionDelete->execute([':id' => $schoolYearId]);

    // Cleanup: positions were one row per election here, so each of the old
    // elections carried its own positions (candidates hang off positions,
    // votes hang off candidates — both cascade with the rows below). Only
    // positions the old 2026-2027 elections owned are removed.
    $positionDelete = $pdo->prepare('DELETE FROM positions WHERE id = :id');
    foreach ($ownedPositionIds as $positionId) {
        $positionDelete->execute([':id' => $positionId]);
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM elections WHERE target_school_year_id = :id');
    $stmt->execute([':id' => $schoolYearId]);
    resetAssert((int) $stmt->fetchColumn() === 0, 'Old 2026-2027 elections were not fully removed.');

    $departments = $pdo->query(
        'SELECT code FROM departments ORDER BY sort_order, id'
    )->fetchAll(PDO::FETCH_COLUMN);
    resetAssert(count($departments) >= 1, 'No departments found; reset aborted.');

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
        'Champion service culture and industry immersion opportunities.',
    ];

    $givenNames = [
        'Maria', 'Juan', 'Jose', 'Ana', 'Pedro', 'Luz', 'Miguel', 'Sofia',
        'Mateo', 'Isabel', 'Rafael', 'Camille', 'Angelo', 'Bianca', 'Nico', 'Andrea',
        'Joshua', 'Stephanie', 'Mark', 'Angel', 'Christian', 'Joyce', 'Karl', 'Denise',
        'Patrick', 'Cheryl', 'Jerome', 'Maritess', 'Dustin', 'Lovely', 'Francis', 'Michelle',
    ];
    $surnames = [
        'Santos', 'Reyes', 'Cruz', 'Mendoza', 'Garcia', 'Torres', 'Ramos', 'Navarro',
        'Fernandez', 'Aquino', 'Salazar', 'Alvarado', 'Domingo', 'Ureta', 'Sibayan', 'Beltran',
        'Lim', 'Villanueva', 'Bautista', 'Castillo', 'Mercado', 'Dela Cruz', 'Gonzales', 'Lopez',
        'Hernandez', 'Francisco', 'Dizon', 'Pascual', 'Del Rosario', 'Valdez', 'Soriano', 'Cabrera',
    ];

    $electionInsert = $pdo->prepare(
        'INSERT INTO elections (name, type, department, status, start_date, end_date, results_visibility, '
        . 'parties_enabled, created_at, parties, target_school_year_id) '
        . 'VALUES (:name, :type, :department, :status, :start_date, :end_date, "after", '
        . '0, :created_at, "[]", :target_school_year_id)'
    );
    $positionInsert = $pdo->prepare('INSERT INTO positions (title) VALUES (:title)');
    $electionPositionInsert = $pdo->prepare(
        'INSERT INTO election_positions (election_id, position_id, winner_count, candidate_limit, year_restriction) '
        . 'VALUES (:election_id, :position_id, 1, 2, NULL)'
    );
    $candidateInsert = $pdo->prepare(
        'INSERT INTO candidates (position_id, photo, course, candidate_year, platform, party, name, department) '
        . 'VALUES (:position_id, NULL, :course, :candidate_year, :platform, NULL, :name, :department)'
    );

    $nameSequence = 0;
    $createdCount = 0;

    // Scope 0 = SSG; the faculties follow in department sort order.
    $scopes = [
        ['type' => 'SSG', 'department' => null, 'positionTitles' => $ssgPositions],
    ];
    foreach ($departments as $department) {
        $scopes[] = ['type' => 'DSG', 'department' => $department, 'positionTitles' => $dsgPositions];
    }

    $now = date('Y-m-d H:i:s');
    $placeholderStart = date('Y-m-d 08:00:00', strtotime($now) + 86400);
    $placeholderEnd = date('Y-m-d 17:00:00', strtotime($now) + 86400);

    foreach ($scopes as $scope) {
        $isSsg = $scope['type'] === 'SSG';
        $department = $scope['department'];
        $name = $isSsg
            ? 'SSG General Elections ' . SCHOOL_YEAR_LABEL
            : $department . ' DSG Election ' . SCHOOL_YEAR_LABEL;

        $electionInsert->execute([
            ':name' => $name,
            ':type' => $scope['type'],
            ':department' => $department,
            ':status' => 'draft',
            ':start_date' => $placeholderStart,
            ':end_date' => $placeholderEnd,
            ':created_at' => $now,
            ':target_school_year_id' => $schoolYearId,
        ]);
        $electionId = (int) $pdo->lastInsertId();
        $createdCount++;

        foreach ($scope['positionTitles'] as $positionIndex => $title) {
            $positionInsert->execute([':title' => $title]);
            $positionId = (int) $pdo->lastInsertId();
            $electionPositionInsert->execute([
                ':election_id' => $electionId,
                ':position_id' => $positionId,
            ]);

            for ($candidateIndex = 0; $candidateIndex < 2; $candidateIndex++) {
                $nameSequence++;
                // SSG candidates represent the student body; their home faculty
                // still must be a real departments.code, so rotate per candidate.
                $facultyDepartment = $departments[$nameSequence % count($departments)];
                $facultyCourse = $facultyDepartment;
                $candidateName = $givenNames[$nameSequence % count($givenNames)] . ' '
                    . $surnames[($nameSequence * 3 + $positionIndex * 7) % count($surnames)];
                $focusIndex = ($positionIndex + $candidateIndex) % count($facultyFocus);
                $candidateYear = ['2nd Year', '3rd Year', '4th Year'][($positionIndex + $candidateIndex) % 3];

                $candidateInsert->execute([
                    ':position_id' => $positionId,
                    ':course' => $isSsg ? $facultyCourse : $department,
                    ':candidate_year' => $candidateYear,
                    ':platform' => $platforms[$title] . ' ' . $facultyFocus[$focusIndex],
                    ':name' => $candidateName,
                    ':department' => $isSsg ? $facultyDepartment : $department,
                ]);
            }
        }
    }

    $exit = static fn(string $sql): string => (string) $pdo->query($sql)->fetchColumn();
    $expected = count($scopes);
    resetAssert($exit('SELECT COUNT(*) FROM elections WHERE target_school_year_id = ' . $schoolYearId) === (string) $expected,
        'The created election count does not match the department count.');
    resetAssert($exit(
        'SELECT COUNT(*) FROM elections e JOIN election_positions ep ON ep.election_id = e.id '
        . 'WHERE e.target_school_year_id = ' . $schoolYearId
        . ' AND NOT EXISTS (SELECT 1 FROM positions p WHERE p.id = ep.position_id)'
    ) === '0', 'A dangling election_positions row was left behind.');
    $positionOddities = [];
    foreach ($pdo->query(
        'SELECT ep.id AS ep_id, ep.election_id, ep.position_id, p.title, COUNT(c.id) AS candidates '
        . 'FROM election_positions ep JOIN elections e ON e.id = ep.election_id '
        . 'LEFT JOIN positions p ON p.id = ep.position_id '
        . 'LEFT JOIN candidates c ON c.position_id = ep.position_id '
        . 'WHERE e.target_school_year_id = ' . $schoolYearId . ' '
        . 'GROUP BY ep.id, ep.election_id, ep.position_id, p.title HAVING COUNT(c.id) <> 2'
    ) as $row) {
        $positionOddities[] = $row;
    }
    resetAssert(count($positionOddities) === 0,
        'A position does not have exactly two candidates: ' . json_encode($positionOddities));
    $positionCountOddities = [];
    foreach ($pdo->query(
        'SELECT ep.election_id, e.name, e.type, e.department, COUNT(*) AS positions '
        . 'FROM election_positions ep JOIN elections e ON e.id = ep.election_id '
        . 'WHERE e.target_school_year_id = ' . $schoolYearId . ' '
        . 'GROUP BY ep.election_id, e.name, e.type, e.department HAVING COUNT(*) < 3'
    ) as $row) {
        $positionCountOddities[] = $row;
    }
    resetAssert(count($positionCountOddities) === 0,
        'An election has fewer than three positions: ' . json_encode($positionCountOddities));

    $pdo->commit();

    echo "2026-2027 reset complete: old elections removed, {$createdCount} new draft elections created "
        . "(1 SSG + " . (count($departments)) . " faculty DSG), 2 candidates per position.\n";
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Reset aborted and rolled back: ' . $e->getMessage() . "\n");
    exit(1);
}
