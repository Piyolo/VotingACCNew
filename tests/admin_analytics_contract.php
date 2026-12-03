<?php

$root = dirname(__DIR__);
require_once $root . '/config/db.php';
require_once $root . '/includes/functions.php';

$failures = 0;
function analyticsCheck(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n");
    $failures++;
}

$module = $root . '/includes/admin_analytics.php';
$endpoint = $root . '/admin/api/analytics.php';
analyticsCheck('analytics aggregation module exists', is_file($module));
analyticsCheck('analytics API endpoint exists', is_file($endpoint));
if (!is_file($module) || !is_file($endpoint)) {
    exit(1);
}

require_once $module;
$endpointSource = file_get_contents($endpoint);
$electionsSource = file_get_contents($root . '/admin/api/elections.php');
analyticsCheck('analytics API requires an administrator session', str_contains($endpointSource, 'requireAdminLogin()'));
analyticsCheck('analytics API accepts GET only', str_contains($endpointSource, "\$_SERVER['REQUEST_METHOD'] !== 'GET'"));
analyticsCheck('analytics API validates its scope', str_contains($endpointSource, "['overview', 'students', 'election']"));
analyticsCheck('existing election turnout reuses shared eligibility SQL', str_contains($electionsSource, 'eligibleVoterSqlCondition('));
analyticsCheck('eligibility excludes inactive and terminal accounts', eligibleVoterSqlCondition('u') === "u.registration_status = 'active' AND u.account_status NOT IN ('dropped','graduated')");

$pdo = getDbConnection();
$schoolYearStmt = $pdo->prepare('SELECT id, label, start_year FROM school_years WHERE start_year = :year');
$schoolYearStmt->execute(['year' => currentSchoolYearStartYear()]);
$schoolYear = $schoolYearStmt->fetch() ?: null;
$overview = adminAnalyticsOverview($pdo, $schoolYear ? (int) $schoolYear['id'] : null);

foreach (['total_students', 'registered_voters', 'eligible_voters', 'participating_voters', 'ongoing_elections', 'completed_elections', 'total_candidates'] as $key) {
    analyticsCheck("overview {$key} is a non-negative integer", isset($overview[$key]) && is_int($overview[$key]) && $overview[$key] >= 0);
}
analyticsCheck('overview participation never exceeds eligibility', $overview['participating_voters'] <= $overview['eligible_voters']);
$expectedTurnout = $overview['eligible_voters'] > 0 ? round($overview['participating_voters'] / $overview['eligible_voters'] * 100, 1) : 0.0;
analyticsCheck('overview turnout uses distinct eligible participants', abs((float) $overview['turnout_pct'] - $expectedTurnout) < 0.01);
analyticsCheck('overview department eligibility reconciles to the headline', array_sum(array_column($overview['departments'], 'eligible')) === $overview['eligible_voters']);
analyticsCheck('overview department participation never exceeds eligibility', array_reduce($overview['departments'], static fn(bool $ok, array $row): bool => $ok && $row['participating'] <= $row['eligible'], true));
analyticsCheck('overview activity comes from non-negative ballot counts', is_array($overview['activity']) && array_reduce($overview['activity'], static fn(bool $ok, array $row): bool => $ok && isset($row['value']) && is_int($row['value']) && $row['value'] >= 0, true));
analyticsCheck('overview declares its school-year scope', ($overview['school_year_label'] ?? null) === ($schoolYear['label'] ?? null));

$students = adminAnalyticsStudents($pdo);
foreach (['total_students', 'active_accounts', 'unregistered_students', 'suspended_accounts', 'eligible_voters'] as $key) {
    analyticsCheck("students {$key} is a non-negative integer", isset($students[$key]) && is_int($students[$key]) && $students[$key] >= 0);
}
analyticsCheck('student account buckets do not exceed the roster', $students['active_accounts'] + $students['unregistered_students'] + $students['suspended_accounts'] <= $students['total_students']);
analyticsCheck('student registration status reconciles to the roster', array_sum(array_column($students['registration_status'], 'count')) === $students['total_students']);
analyticsCheck('student department totals reconcile to the roster', array_sum(array_column($students['departments'], 'count')) === $students['total_students']);
analyticsCheck('student year-level totals reconcile to the roster', array_sum(array_column($students['year_levels'], 'count')) === $students['total_students']);
analyticsCheck('student enrollment cohorts reconcile to the roster', array_sum(array_column($students['cohorts'], 'count')) === $students['total_students']);
analyticsCheck('student analytics disclose that registration timestamps are unavailable', ($students['registration_timestamp_available'] ?? null) === false);

$electionId = (int) $pdo->query('SELECT id FROM elections ORDER BY id ASC LIMIT 1')->fetchColumn();
analyticsCheck('an election is available for read-only analytics verification', $electionId > 0);
if ($electionId > 0) {
    $election = adminAnalyticsElection($pdo, $electionId);
    analyticsCheck('election analytics return the requested record', is_array($election) && (int) $election['id'] === $electionId);
    if (is_array($election)) {
        foreach (['eligible_voters', 'participating_voters', 'vote_records', 'positions_count', 'candidates_count'] as $key) {
            analyticsCheck("election {$key} is a non-negative integer", isset($election[$key]) && is_int($election[$key]) && $election[$key] >= 0);
        }
        analyticsCheck('election participation never exceeds eligibility', $election['participating_voters'] <= $election['eligible_voters']);
        $expected = $election['eligible_voters'] > 0 ? round($election['participating_voters'] / $election['eligible_voters'] * 100, 1) : 0.0;
        analyticsCheck('election turnout uses ballot submissions over eligible voters', abs((float) $election['turnout_pct'] - $expected) < 0.01);
        analyticsCheck('election position count matches the result groups', $election['positions_count'] === count($election['positions']));
        analyticsCheck('election candidate count matches the result groups', $election['candidates_count'] === array_sum(array_map(static fn(array $position): int => count($position['candidates']), $election['positions'])));
        analyticsCheck('election department participation reconciles to ballots', array_sum(array_column($election['departments'], 'participating')) === $election['participating_voters']);
        analyticsCheck('election year-level participation reconciles to ballots', array_sum(array_column($election['year_levels'], 'participating')) === $election['participating_voters']);
        foreach ($election['positions'] as $position) {
            $votes = array_column($position['candidates'], 'votes');
            $descending = $votes === array_reverse($votes);
            // array_reverse above is ascending; compare a sorted copy explicitly.
            $sorted = $votes;
            rsort($sorted);
            $descending = $votes === $sorted;
            analyticsCheck("position {$position['title']} candidates are sorted by votes", $descending);
            analyticsCheck("position {$position['title']} percentages stay bounded", array_reduce($position['candidates'], static fn(bool $ok, array $candidate): bool => $ok && $candidate['percentage'] >= 0 && $candidate['percentage'] <= 100, true));
            $validVotes = array_sum($votes);
            $shareTotal = array_sum(array_column($position['candidates'], 'percentage'));
            analyticsCheck("position {$position['title']} shares total 100 when votes exist", $validVotes === 0 ? $shareTotal === 0.0 : abs($shareTotal - 100.0) <= 0.2, 'share total=' . $shareTotal);
            analyticsCheck("position {$position['title']} never marks too many winners", count(array_filter($position['candidates'], static fn(array $candidate): bool => $candidate['is_winner'])) <= $position['winner_count']);
        }
        analyticsCheck('disabled parties do not create a party chart', !empty($election['parties_enabled']) || $election['parties'] === []);
    }
}

analyticsCheck('election analytics do not expose ballot selections', !str_contains(file_get_contents($module), 'SELECT v.user_id') && !str_contains(file_get_contents($module), 'SELECT bs.user_id'));
if ($failures > 0) {
    fwrite(STDERR, "\n{$failures} analytics contract assertion(s) failed\n");
    exit(1);
}
echo "\nAll admin analytics contract assertions passed\n";
