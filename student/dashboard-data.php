<?php
/**
 * dashboard-data.php
 *
 * JSON endpoint for the student dashboard's SPA panels (Home, Vote-picker,
 * Candidates, Results — see dashboard.php's "Branch B"). Returns the exact
 * same election data that used to be computed once per full page load in
 * dashboard.php, just as JSON instead of being used to render HTML
 * server-side.
 *
 * Deliberately NOT used by the actual ballot-casting page (dashboard.php's
 * "Branch A", ?page=vote&election_id=X) — that stays a full server-rendered
 * page and posts straight to vote.php/draft.php as it always has.
 *
 * Query shape: a fixed batch set (user, submissions, settings, departments,
 * elections, positions-IN, candidates-IN) — never
 * one query per election or per position. Images travel as URLs
 * (`photo_url` / `icon_url`, served cacheably by photo.php / icon.php),
 * never as base64, so the payload stays a few KB regardless of how many
 * candidates have photos.
 */

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';

startSecureSession();
requireLogin();

header('Content-Type: application/json');

$pdo = getDbConnection();
syncElectionStatuses($pdo);

/**
 * Live overview headline: every vote cast in a current-school-year
 * election (every organization and every faculty).
 *
 * - Counts vote ROWS, so a student who ballots in both SSG and DSG
 *   contributes one vote per ballot -- the number the hero shows is the
 *   raw number of votes recorded, not a percentage.
 * - COUNT(DISTINCT v.id) guards against election_positions fan-out (the
 *   same position can appear in more than one election's roster).
 * - Scoped through election_positions the same way electionVoteCount()
 *   does, then filtered to the current school year.
 *
 * Kept to a single COUNT query: the overview polls it through ?summary=1
 * while the student sits on the page.
 */
function studentVoteSummary(PDO $pdo): array
{
    $startYear = currentSchoolYearStartYear();

    $votesStmt = $pdo->prepare('
        SELECT COUNT(DISTINCT v.id)
        FROM votes v
        JOIN election_positions ep ON ep.position_id = v.position_id
        JOIN elections e ON e.id = ep.election_id
        JOIN school_years sy ON sy.id = e.target_school_year_id
        WHERE sy.start_year = :start_year
    ');
    $votesStmt->execute(['start_year' => $startYear]);
    $votes = (int) $votesStmt->fetchColumn();

    $labelStmt = $pdo->prepare('SELECT label FROM school_years WHERE start_year = :start_year');
    $labelStmt->execute(['start_year' => $startYear]);
    $label = (string) $labelStmt->fetchColumn();

    return [
        'votes_submitted' => $votes,
        'school_year' => $label !== '' ? $label : ($startYear . '-' . ($startYear + 1)),
    ];
}

// The overview hero polls ?summary=1 for the live vote count, so answer
// it before the election batching below.
if (isset($_GET['summary'])) {
    echo json_encode(['summary' => studentVoteSummary($pdo)]);
    exit;
}

$stmt = $pdo->prepare('SELECT id, student_id, name, department, year_level FROM users WHERE id = :id');
$stmt->execute(['id' => $_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'Not logged in.']);
    exit;
}

// Submission locks — ONE query answers hasVoted for every election below.
// ballot_submissions, not votes: a submitted ballot may be empty
// (abstention), so "voted" must mean "a submission exists", which is
// exactly the lock vote.php enforces.
$subStmt = $pdo->prepare('SELECT election_id FROM ballot_submissions WHERE user_id = :uid');
$subStmt->execute(['uid' => $user['id']]);
$votedElectionIds = array_map('intval', $subStmt->fetchAll(PDO::FETCH_COLUMN));

$rawElections = $pdo->query("
    SELECT e.*, sy.label AS target_school_year_label,
           sy.start_year AS target_school_year_start
    FROM elections e
    LEFT JOIN school_years sy ON sy.id = e.target_school_year_id
    WHERE e.status NOT IN ('draft', 'archived')
    ORDER BY e.start_date ASC
")->fetchAll();

// Keep only current-school-year elections. Department and position filters
// apply after that cutoff so old ballots never enter the payload.
$eligible = [];
$currentSchoolYearStart = currentSchoolYearStartYear();
foreach ($rawElections as $e) {
    if (!studentDashboardElectionIsVisible($e, $currentSchoolYearStart)) {
        continue;
    }
    if ($e['type'] === 'DSG' && $e['department'] !== $user['department']) {
        continue; // not this student's department
    }
    $eligible[] = $e;
}

// Logo EXISTENCE only — the bytes are served by icon.php, so the base64
// never travels through this payload (nor is it loaded from the DB just to
// be thrown away).
$ssgLogoExists = (bool) (int) $pdo->query("
    SELECT COUNT(*) FROM site_settings
    WHERE setting_key = 'ssg_logo' AND setting_value IS NOT NULL AND setting_value <> ''
")->fetchColumn();
$deptsWithLogo = $pdo->query("
    SELECT code FROM departments WHERE logo IS NOT NULL AND logo <> ''
")->fetchAll(PDO::FETCH_COLUMN);
$deptsWithLogo = array_flip($deptsWithLogo);

// ONE positions query for every eligible election (was: one per election).
$positionsByElection = [];
if ($eligible) {
    $ePlaceholders = [];
    $eParams = [];
    foreach ($eligible as $i => $e) {
        $ePlaceholders[] = ':eid' . $i;
        $eParams[':eid' . $i] = (int) $e['id'];
    }
    $posStmt = $pdo->prepare('
        SELECT ep.election_id, ep.position_id, p.title, ep.winner_count,
               ep.candidate_limit, ep.year_restriction
        FROM election_positions ep
        JOIN positions p ON p.id = ep.position_id
        WHERE ep.election_id IN (' . implode(',', $ePlaceholders) . ')
        ORDER BY ep.election_id ASC, ep.id ASC
    ');
    $posStmt->execute($eParams);
    foreach ($posStmt->fetchAll() as $row) {
        $positionsByElection[(int) $row['election_id']][] = $row;
    }
}

// "Limit to see" — hide positions restricted to a year level this student
// isn't in, and remember which position ids survive for the candidates
// batch below.
$allowedPositionsByElection = [];
$allowedPositionIds = [];
foreach ($positionsByElection as $eid => $rows) {
    $kept = array_values(array_filter($rows, function ($p) use ($user) {
        return empty($p['year_restriction']) || $p['year_restriction'] === $user['year_level'];
    }));
    $allowedPositionsByElection[$eid] = $kept;
    foreach ($kept as $p) {
        $allowedPositionIds[] = (int) $p['position_id'];
    }
}

// ONE candidates query for all allowed positions (was: one per position).
// has_photo replaces the base64 photo column itself: only whether a photo
// EXISTS is needed to build photo.php?c=<id>.
$candidatesByPosition = [];
if ($allowedPositionIds) {
    $pPlaceholders = [];
    $pParams = [];
    foreach ($allowedPositionIds as $i => $pid) {
        $pPlaceholders[] = ':pid' . $i;
        $pParams[':pid' . $i] = $pid;
    }
    $candStmt = $pdo->prepare('
        SELECT c.position_id, c.id, c.name, c.party, c.department,
               c.candidate_year AS year_level, c.platform,
               MAX(CASE WHEN c.photo IS NOT NULL THEN 1 ELSE 0 END) AS has_photo,
               COUNT(v.id) AS vote_count
        FROM candidates c
        LEFT JOIN votes v ON v.candidate_id = c.id
        WHERE c.position_id IN (' . implode(',', $pPlaceholders) . ')
        GROUP BY c.id, c.position_id, c.name, c.party, c.department, c.candidate_year, c.platform
        ORDER BY c.name ASC
    ');
    $candStmt->execute($pParams);
    foreach ($candStmt->fetchAll() as $row) {
        $pid = (int) $row['position_id'];
        $candidatesByPosition[$pid][] = [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'photo_url' => (bool) $row['has_photo'] ? 'photo.php?c=' . (int) $row['id'] : null,
            'party' => $row['party'],
            'department' => $row['department'],
            'year_level' => $row['year_level'],
            'platform' => $row['platform'],
            'vote_count' => (int) $row['vote_count'],
        ];
    }
}

$elections = [];
foreach ($eligible as $e) {
    $electionId = (int) $e['id'];
    $positions = $allowedPositionsByElection[$electionId] ?? [];
    $resultsVisible = electionResultsVisible($e['results_visibility'], $e['status'], $e['end_date'], $e['target_school_year_start']);

    $positionsOut = [];
    foreach ($positions as $p) {
        $pid = (int) $p['position_id'];
        $candidates = $candidatesByPosition[$pid] ?? [];
        if (!$resultsVisible) {
            foreach ($candidates as &$candidate) {
                $candidate['vote_count'] = null;
            }
            unset($candidate);
        }

        $positionsOut[] = [
            'position_id' => $pid,
            'title' => $p['title'],
            'winner_count' => (int) ($p['winner_count'] ?? 1),
            'year_restriction' => $p['year_restriction'] ?: null,
            'results_final' => in_array($e['status'], ['closed', 'ended'], true),
            'candidates' => $candidates,
        ];
    }
    if ($resultsVisible) {
        $positionsOut = electionTieOutcome($positionsOut, $e['status'])['positions'];
    }

    $hasLogo = $e['type'] === 'SSG'
        ? $ssgLogoExists
        : isset($deptsWithLogo[(string) $e['department']]);

    $elections[] = [
        'id' => $electionId,
        'config' => [
            'id' => $electionId,
            'name' => $e['name'],
            'type' => $e['type'],
            'department' => $e['department'],
            'status' => $e['status'],
            'start_date' => $e['start_date'],
            'end_date' => $e['end_date'],
            'results_visibility' => $e['results_visibility'],
            'results_visible' => $resultsVisible,
            'target_school_year_label' => $e['target_school_year_label'],
            'accent' => $e['type'] === 'SSG' ? '#3b82f6' : '#f97316',
            'icon_url' => $hasLogo ? 'icon.php?e=' . $electionId : null,
            'subtitle' => $e['type'] === 'SSG' ? 'Supreme Student Government' : 'Department Student Government' . ($e['department'] ? ' — ' . $e['department'] : ''),
        ],
        'positions' => $positionsOut,
        'totalPositions' => count($positionsOut),
        'hasVoted' => in_array($electionId, $votedElectionIds, true),
    ];
}

echo json_encode([
    'user' => [
        'student_id' => $user['student_id'],
        'name' => $user['name'],
        'department' => $user['department'],
        'year_level' => $user['year_level'],
    ],
    'elections' => $elections,
    'summary' => studentVoteSummary($pdo),
]);
