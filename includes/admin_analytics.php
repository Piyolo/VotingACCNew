<?php

require_once __DIR__ . '/functions.php';

function adminAnalyticsPercent(int $part, int $total): float
{
    return $total > 0 ? round($part / $total * 100, 1) : 0.0;
}

function adminAnalyticsCurrentSchoolYear(PDO $pdo): ?array
{
    $stmt = $pdo->prepare('SELECT id, label, start_year FROM school_years WHERE start_year = :year');
    $stmt->execute(['year' => currentSchoolYearStartYear()]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    $row['id'] = (int) $row['id'];
    $row['start_year'] = (int) $row['start_year'];
    return $row;
}

function adminAnalyticsDepartmentRows(PDO $pdo, string $countExpression, string $fromSql, array $params = []): array
{
    $departments = $pdo->query('SELECT code, name, sort_order FROM departments ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC);
    $stmt = $pdo->prepare("SELECT u.department, $countExpression AS count FROM $fromSql GROUP BY u.department");
    $stmt->execute($params);
    $counts = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $counts[(string) $row['department']] = (int) $row['count'];
    }
    $rows = [];
    foreach ($departments as $department) {
        $rows[] = [
            'code' => (string) $department['code'],
            'label' => (string) ($department['name'] ?: $department['code']),
            'count' => $counts[(string) $department['code']] ?? 0,
        ];
        unset($counts[(string) $department['code']]);
    }
    foreach ($counts as $code => $count) {
        $rows[] = ['code' => $code, 'label' => $code !== '' ? $code : 'Unassigned', 'count' => $count];
    }
    return $rows;
}

function adminAnalyticsYearLevelRows(PDO $pdo): array
{
    $levels = $pdo->query('SELECT name, sort_order FROM year_levels ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC);
    $stmt = $pdo->query('SELECT year_level, COUNT(*) AS count FROM users GROUP BY year_level');
    $counts = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $counts[(string) $row['year_level']] = (int) $row['count'];
    }
    $rows = [];
    foreach ($levels as $level) {
        $name = (string) $level['name'];
        $rows[] = ['label' => $name, 'count' => $counts[$name] ?? 0];
        unset($counts[$name]);
    }
    foreach ($counts as $name => $count) {
        $rows[] = ['label' => $name !== '' ? $name : 'Unassigned', 'count' => $count];
    }
    return $rows;
}

function adminAnalyticsCohortRows(PDO $pdo): array
{
    $years = $pdo->query('SELECT id, label, start_year FROM school_years ORDER BY start_year DESC, label DESC')->fetchAll(PDO::FETCH_ASSOC);
    $stmt = $pdo->query('SELECT school_year_id, COUNT(*) AS count FROM users GROUP BY school_year_id');
    $counts = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = $row['school_year_id'] === null ? '' : (string) $row['school_year_id'];
        $counts[$key] = (int) $row['count'];
    }
    $rows = [];
    foreach ($years as $year) {
        $id = (string) $year['id'];
        $rows[] = ['id' => (int) $year['id'], 'label' => (string) $year['label'], 'count' => $counts[$id] ?? 0];
        unset($counts[$id]);
    }
    if (isset($counts[''])) {
        $rows[] = ['id' => null, 'label' => 'Unassigned', 'count' => $counts['']];
        unset($counts['']);
    }
    foreach ($counts as $id => $count) {
        $rows[] = ['id' => (int) $id, 'label' => 'School year #' . $id, 'count' => $count];
    }
    return $rows;
}

function adminAnalyticsActivity(PDO $pdo, int $schoolYearId): array
{
    if ($schoolYearId <= 0) {
        return [];
    }
    $rangeStmt = $pdo->prepare("SELECT MIN(e.start_date) AS first_start, MAX(e.end_date) AS last_end FROM elections e WHERE e.target_school_year_id = :sy AND e.status NOT IN ('draft','archived')");
    $rangeStmt->execute(['sy' => $schoolYearId]);
    $range = $rangeStmt->fetch(PDO::FETCH_ASSOC);
    if (!$range || !$range['first_start'] || !$range['last_end']) {
        return [];
    }
    $manila = new DateTimeZone('Asia/Manila');
    $start = new DateTimeImmutable((string) $range['first_start'], $manila);
    $end = new DateTimeImmutable((string) $range['last_end'], $manila);
    $now = new DateTimeImmutable('now', $manila);
    if ($end > $now) {
        $end = $now;
    }
    if ($end < $start) {
        return [];
    }
    $hourly = $start->format('Y-m-d') === $end->format('Y-m-d');
    $format = $hourly ? 'Y-m-d H:00:00' : 'Y-m-d 00:00:00';
    $start = new DateTimeImmutable($start->format($format), $manila);
    $end = new DateTimeImmutable($end->format($format), $manila);
    $stmt = $pdo->prepare("SELECT bs.submitted_at FROM ballot_submissions bs JOIN elections e ON e.id = bs.election_id JOIN users u ON u.id = bs.user_id WHERE e.target_school_year_id = :sy AND e.status NOT IN ('draft','archived') AND (e.type = 'SSG' OR e.department = u.department)");
    $stmt->execute(['sy' => $schoolYearId]);
    $counts = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $value) {
        // MySQL stores Manila wall time; PostgreSQL CURRENT_TIMESTAMP is UTC.
        $timestamp = new DateTimeImmutable((string) $value, isMysql() ? $manila : new DateTimeZone('UTC'));
        if (!isMysql()) {
            $timestamp = $timestamp->setTimezone($manila);
        }
        $key = $timestamp->format($format);
        $counts[$key] = ($counts[$key] ?? 0) + 1;
    }
    $rows = [];
    for ($cursor = $start; $cursor <= $end; $cursor = $cursor->modify($hourly ? '+1 hour' : '+1 day')) {
        $key = $cursor->format($format);
        $rows[] = [
            'key' => $key,
            'label' => $hourly ? $cursor->format('g:i A') : $cursor->format('M j'),
            'full_label' => $hourly ? $cursor->format('F j, Y g:i A') : $cursor->format('F j, Y'),
            'value' => $counts[$key] ?? 0,
        ];
    }
    return $rows;
}

function adminAnalyticsOverview(PDO $pdo, ?int $schoolYearId): array
{
    $schoolYear = null;
    if ($schoolYearId !== null && $schoolYearId > 0) {
        $stmt = $pdo->prepare('SELECT id, label, start_year FROM school_years WHERE id = :id');
        $stmt->execute(['id' => $schoolYearId]);
        $schoolYear = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    $schoolYearId = $schoolYear ? (int) $schoolYear['id'] : 0;
    $eligibility = eligibleVoterSqlCondition('u');
    $studentStmt = $pdo->query("SELECT COUNT(*) AS total, COUNT(CASE WHEN u.registration_status = 'active' THEN 1 END) AS active, COUNT(CASE WHEN u.registration_status = 'unregistered' THEN 1 END) AS unregistered, COUNT(CASE WHEN u.registration_status = 'suspended' THEN 1 END) AS suspended, COUNT(CASE WHEN $eligibility THEN 1 END) AS eligible FROM users u");
    $studentCounts = $studentStmt->fetch(PDO::FETCH_ASSOC);

    $electionStmt = $pdo->prepare("SELECT COUNT(*) AS total, COUNT(CASE WHEN e.status = 'ongoing' THEN 1 END) AS ongoing, COUNT(CASE WHEN e.status IN ('closed','ended','archived') THEN 1 END) AS completed, COUNT(CASE WHEN e.status IN ('scheduled','upcoming') THEN 1 END) AS scheduled, COUNT(CASE WHEN e.status = 'draft' THEN 1 END) AS draft FROM elections e WHERE e.target_school_year_id = :sy");
    $electionStmt->execute(['sy' => $schoolYearId]);
    $electionCounts = $electionStmt->fetch(PDO::FETCH_ASSOC);

    $candidateStmt = $pdo->prepare('SELECT COUNT(DISTINCT c.id) FROM candidates c JOIN election_positions ep ON ep.position_id = c.position_id JOIN elections e ON e.id = ep.election_id WHERE e.target_school_year_id = :sy');
    $candidateStmt->execute(['sy' => $schoolYearId]);
    $totalCandidates = (int) $candidateStmt->fetchColumn();

    $participantStmt = $pdo->prepare("SELECT COUNT(DISTINCT bs.user_id) FROM ballot_submissions bs JOIN users u ON u.id = bs.user_id JOIN elections e ON e.id = bs.election_id WHERE e.target_school_year_id = :sy AND e.status NOT IN ('draft','archived') AND $eligibility AND (e.type = 'SSG' OR e.department = u.department)");
    $participantStmt->execute(['sy' => $schoolYearId]);
    $participating = (int) $participantStmt->fetchColumn();

    $departments = adminAnalyticsDepartmentRows($pdo, 'COUNT(u.id)', 'users u WHERE ' . $eligibility);
    $departmentParticipation = [];
    $departmentStmt = $pdo->prepare("SELECT u.department, COUNT(DISTINCT bs.user_id) AS count FROM ballot_submissions bs JOIN users u ON u.id = bs.user_id JOIN elections e ON e.id = bs.election_id WHERE e.target_school_year_id = :sy AND e.status NOT IN ('draft','archived') AND $eligibility AND (e.type = 'SSG' OR e.department = u.department) GROUP BY u.department");
    $departmentStmt->execute(['sy' => $schoolYearId]);
    foreach ($departmentStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $departmentParticipation[(string) $row['department']] = (int) $row['count'];
    }
    foreach ($departments as &$department) {
        $participants = $departmentParticipation[$department['code']] ?? 0;
        $department['eligible'] = $department['count'];
        $department['participating'] = $participants;
        $department['turnout_pct'] = adminAnalyticsPercent($participants, $department['eligible']);
        unset($department['count']);
    }
    unset($department);

    $recentStmt = $pdo->prepare('SELECT e.id, e.name, e.type, e.department, e.status, sy.label AS target_school_year_label FROM elections e LEFT JOIN school_years sy ON sy.id = e.target_school_year_id WHERE e.target_school_year_id = :sy ORDER BY e.start_date DESC, e.id DESC LIMIT 4');
    $recentStmt->execute(['sy' => $schoolYearId]);
    $recentElections = $recentStmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($recentElections as &$election) {
        $election['id'] = (int) $election['id'];
    }
    unset($election);

    $eligible = (int) $studentCounts['eligible'];
    return [
        'scope' => 'overview',
        'generated_at' => date(DATE_ATOM),
        'school_year_id' => $schoolYearId ?: null,
        'school_year_label' => $schoolYear['label'] ?? null,
        'total_students' => (int) $studentCounts['total'],
        'registered_voters' => (int) $studentCounts['active'],
        'eligible_voters' => $eligible,
        'participating_voters' => $participating,
        'turnout_pct' => adminAnalyticsPercent($participating, $eligible),
        'ongoing_elections' => (int) $electionCounts['ongoing'],
        'completed_elections' => (int) $electionCounts['completed'],
        'total_candidates' => $totalCandidates,
        'election_status' => [
            'draft' => (int) $electionCounts['draft'],
            'scheduled' => (int) $electionCounts['scheduled'],
            'ongoing' => (int) $electionCounts['ongoing'],
            'completed' => (int) $electionCounts['completed'],
        ],
        'departments' => $departments,
        'activity' => adminAnalyticsActivity($pdo, $schoolYearId),
        'recent_elections' => $recentElections,
    ];
}

function adminAnalyticsStudents(PDO $pdo): array
{
    $eligibility = eligibleVoterSqlCondition('u');
    $stmt = $pdo->query("SELECT COUNT(*) AS total, COUNT(CASE WHEN u.registration_status = 'active' THEN 1 END) AS active, COUNT(CASE WHEN u.registration_status = 'unregistered' THEN 1 END) AS unregistered, COUNT(CASE WHEN u.registration_status = 'suspended' THEN 1 END) AS suspended, COUNT(CASE WHEN $eligibility THEN 1 END) AS eligible FROM users u");
    $counts = $stmt->fetch(PDO::FETCH_ASSOC);
    $statusStmt = $pdo->query('SELECT COALESCE(NULLIF(registration_status, \'\'), \'unregistered\') AS status, COUNT(*) AS count FROM users GROUP BY COALESCE(NULLIF(registration_status, \'\'), \'unregistered\') ORDER BY count DESC, status ASC');
    $statusRows = array_map(static fn(array $row): array => ['status' => (string) $row['status'], 'label' => ucfirst((string) $row['status']), 'count' => (int) $row['count']], $statusStmt->fetchAll(PDO::FETCH_ASSOC));
    $departments = adminAnalyticsDepartmentRows($pdo, 'COUNT(u.id)', 'users u');
    foreach ($departments as &$department) {
        $department['label'] = (string) $department['label'];
    }
    unset($department);
    return [
        'scope' => 'students',
        'generated_at' => date(DATE_ATOM),
        'total_students' => (int) $counts['total'],
        'active_accounts' => (int) $counts['active'],
        'unregistered_students' => (int) $counts['unregistered'],
        'suspended_accounts' => (int) $counts['suspended'],
        'eligible_voters' => (int) $counts['eligible'],
        'registration_status' => $statusRows,
        'departments' => $departments,
        'year_levels' => adminAnalyticsYearLevelRows($pdo),
        'cohorts' => adminAnalyticsCohortRows($pdo),
        'registration_timestamp_available' => false,
        'trend_label' => 'Students by enrollment cohort',
        'trend_note' => 'Registration dates are not recorded. Cohorts show the school year each student started.',
    ];
}

function adminAnalyticsElection(PDO $pdo, int $electionId): ?array
{
    $stmt = $pdo->prepare('SELECT e.*, sy.label AS target_school_year_label, sy.start_year AS target_school_year_start FROM elections e LEFT JOIN school_years sy ON sy.id = e.target_school_year_id WHERE e.id = :id');
    $stmt->execute(['id' => $electionId]);
    $election = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$election) {
        return null;
    }
    $election['id'] = (int) $election['id'];
    $election['parties_enabled'] = (bool) $election['parties_enabled'];
    $election['public_results_visible'] = electionResultsVisible($election['results_visibility'], $election['status'], $election['end_date'], $election['target_school_year_start'] !== null ? (int) $election['target_school_year_start'] : null);

    $eligibility = eligibleVoterSqlCondition('u');
    $electionEligibility = $eligibility . ($election['type'] === 'DSG' ? ' AND u.department = :dept' : '');
    $electionParams = $election['type'] === 'DSG' ? ['dept' => $election['department']] : [];
    $eligibleStmt = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $electionEligibility");
    $eligibleStmt->execute($electionParams);
    $eligible = (int) $eligibleStmt->fetchColumn();
    $ballotStmt = $pdo->prepare("SELECT COUNT(DISTINCT bs.user_id) FROM ballot_submissions bs JOIN users u ON u.id = bs.user_id WHERE bs.election_id = :id AND $electionEligibility");
    $ballotStmt->execute(['id' => $electionId] + $electionParams);
    $participating = (int) $ballotStmt->fetchColumn();
    $voteStmt = $pdo->prepare('SELECT COUNT(*) FROM votes v JOIN election_positions ep ON ep.position_id = v.position_id WHERE ep.election_id = :id');
    $voteStmt->execute(['id' => $electionId]);
    $voteRecords = (int) $voteStmt->fetchColumn();

    $positionStmt = $pdo->prepare('SELECT ep.id AS election_position_id, ep.position_id, ep.winner_count, ep.year_restriction, p.title, c.id AS candidate_id, c.name, c.department, c.candidate_year, c.party, COUNT(v.id) AS vote_count FROM election_positions ep JOIN positions p ON p.id = ep.position_id LEFT JOIN candidates c ON c.position_id = ep.position_id LEFT JOIN votes v ON v.candidate_id = c.id WHERE ep.election_id = :id GROUP BY ep.id, ep.position_id, ep.winner_count, ep.year_restriction, p.title, c.id, c.name, c.department, c.candidate_year, c.party ORDER BY ep.id, c.id');
    $positionStmt->execute(['id' => $electionId]);
    $positions = [];
    foreach ($positionStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = (int) $row['election_position_id'];
        if (!isset($positions[$key])) {
            $positions[$key] = [
                'id' => $key,
                'position_id' => (int) $row['position_id'],
                'title' => (string) $row['title'],
                'winner_count' => (int) $row['winner_count'],
                'year_restriction' => $row['year_restriction'],
                'candidates' => [],
            ];
        }
        if ($row['candidate_id'] !== null) {
            $positions[$key]['candidates'][] = [
                'id' => (int) $row['candidate_id'],
                'name' => (string) $row['name'],
                'department' => $row['department'],
                'candidate_year' => $row['candidate_year'],
                'party' => $row['party'],
                'vote_count' => (int) $row['vote_count'],
            ];
        }
    }
    $outcome = electionTieOutcome(array_values($positions), $election['status']);
    $partyTotals = [];
    foreach ($outcome['positions'] as &$position) {
        $validVotes = array_sum(array_column($position['candidates'], 'vote_count'));
        $position['valid_votes'] = $validVotes;
        foreach ($position['candidates'] as &$candidate) {
            $candidate['votes'] = $candidate['vote_count'];
            $candidate['percentage'] = adminAnalyticsPercent($candidate['vote_count'], $validVotes);
            $party = trim((string) $candidate['party']);
            if ($election['parties_enabled'] && $party !== '' && $party !== 'No Party / Independent' && $candidate['vote_count'] > 0) {
                $partyTotals[$party] = ($partyTotals[$party] ?? 0) + $candidate['vote_count'];
            }
        }
        unset($candidate);
    }
    unset($position);
    arsort($partyTotals);
    $parties = [];
    foreach ($partyTotals as $party => $votes) {
        $parties[] = ['label' => (string) $party, 'votes' => (int) $votes];
    }

    $departments = adminAnalyticsDepartmentRows($pdo, 'COUNT(u.id)', 'users u WHERE ' . $electionEligibility, $electionParams);
    $departmentParticipants = [];
    $departmentStmt = $pdo->prepare("SELECT u.department, COUNT(DISTINCT bs.user_id) AS count FROM ballot_submissions bs JOIN users u ON u.id = bs.user_id WHERE bs.election_id = :id AND $electionEligibility GROUP BY u.department");
    $departmentStmt->execute(['id' => $electionId] + $electionParams);
    foreach ($departmentStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $departmentParticipants[(string) $row['department']] = (int) $row['count'];
    }
    foreach ($departments as &$department) {
        $participants = $departmentParticipants[$department['code']] ?? 0;
        $department['eligible'] = $department['count'];
        $department['participating'] = $participants;
        $department['turnout_pct'] = adminAnalyticsPercent($participants, $department['eligible']);
        unset($department['count']);
    }
    unset($department);

    $yearLevels = adminAnalyticsYearLevelRows($pdo);
    $yearParticipants = [];
    $yearStmt = $pdo->prepare("SELECT u.year_level, COUNT(DISTINCT bs.user_id) AS count FROM ballot_submissions bs JOIN users u ON u.id = bs.user_id WHERE bs.election_id = :id AND $electionEligibility GROUP BY u.year_level");
    $yearStmt->execute(['id' => $electionId] + $electionParams);
    foreach ($yearStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $yearParticipants[(string) $row['year_level']] = (int) $row['count'];
    }
    $eligibleYearCounts = [];
    $eligibleYearStmt = $pdo->prepare("SELECT u.year_level, COUNT(*) AS count FROM users u WHERE $electionEligibility GROUP BY u.year_level");
    $eligibleYearStmt->execute($electionParams);
    foreach ($eligibleYearStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $eligibleYearCounts[(string) $row['year_level']] = (int) $row['count'];
    }
    foreach ($yearLevels as &$level) {
        $key = $level['label'] === 'Unassigned' ? '' : $level['label'];
        $participants = $yearParticipants[$key] ?? 0;
        $level['eligible'] = $eligibleYearCounts[$key] ?? 0;
        $level['participating'] = $participants;
        $level['turnout_pct'] = adminAnalyticsPercent($participants, $level['eligible']);
        unset($level['count']);
    }
    unset($level);

    return array_merge($election, [
        'scope' => 'election',
        'generated_at' => date(DATE_ATOM),
        'eligible_voters' => $eligible,
        'participating_voters' => $participating,
        'turnout_pct' => adminAnalyticsPercent($participating, $eligible),
        'vote_records' => $voteRecords,
        'positions_count' => count($outcome['positions']),
        'candidates_count' => array_sum(array_map(static fn(array $position): int => count($position['candidates']), $outcome['positions'])),
        'positions' => $outcome['positions'],
        'departments' => $departments,
        'year_levels' => $yearLevels,
        'parties' => $parties,
    ]);
}
