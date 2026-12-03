<?php

$root = dirname(__DIR__);
require_once $root . '/includes/functions.php';

$failures = 0;

function checkResultContract(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

checkResultContract('shared results visibility helper exists', function_exists('electionResultsVisible'));

if (function_exists('electionResultsVisible')) {
    $now = new DateTimeImmutable('2026-11-26 12:00:00', new DateTimeZone('Asia/Manila'));
    $cases = [
        ['always', 'draft', '2026-11-25 17:00:00', 2026, false],
        ['always', 'ongoing', '2026-11-27 17:00:00', 2026, true],
        ['always', 'ended', '2026-11-25 17:00:00', 2026, true],
        ['always', 'ended', '2026-09-25 17:00:00', 2026, false],
        ['always', 'ended', '2026-11-25 17:00:00', 2025, false],
        ['always', 'ended', '2026-11-25 17:00:00', null, false],
        ['after', 'scheduled', '2026-11-27 17:00:00', 2026, false],
        ['after', 'ongoing', '2026-11-27 17:00:00', 2026, false],
        ['after', 'paused', '2026-11-25 17:00:00', 2026, false],
        ['after', 'closed', '2026-11-25 17:00:00', 2026, true],
        ['after', 'archived', '2026-11-25 17:00:00', 2026, true],
        ['after', 'ended', '2026-11-25 17:00:00', 2026, true],
        ['after', 'ended', '2026-09-25 17:00:00', 2026, false],
        ['never', 'closed', '2026-11-25 17:00:00', 2026, false],
        ['never', 'archived', '2026-11-25 17:00:00', 2026, false],
        ['never', 'ended', '2026-11-25 17:00:00', 2026, false],
    ];
    foreach ($cases as [$visibility, $status, $endDate, $targetStart, $expected]) {
        checkResultContract(
            "{$visibility} results with {$status} status and target {$targetStart} are " . ($expected ? 'visible' : 'hidden'),
            electionResultsVisible($visibility, $status, $endDate, $targetStart, $now) === $expected
        );
    }
    checkResultContract('results expire at the exact one-month boundary', !electionResultsVisible('after', 'ended', '2026-10-26 12:00:00', 2026, $now));
    $monthEndNow = new DateTimeImmutable('2027-02-28 17:00:00', new DateTimeZone('Asia/Manila'));
    checkResultContract('month-end elections expire on the next month last day', !electionResultsVisible('always', 'ended', '2027-01-31 17:00:00', 2027, $monthEndNow));
    checkResultContract('invalid result dates fail closed', !electionResultsVisible('always', 'ended', 'not-a-date', 2026, $now));
}

foreach (['public/results.php', 'student/dashboard-data.php'] as $file) {
    $source = file_get_contents($root . '/' . $file);
    checkResultContract("{$file} uses the shared results visibility rule", str_contains($source, 'electionResultsVisible('));
    checkResultContract("{$file} passes school year and close time to the visibility rule", str_contains($source, "electionResultsVisible(\$e['results_visibility'], \$e['status'], \$e['end_date'], \$e['target_school_year_start'])"));
}

$resultsSource = file_get_contents($root . '/public/results.php');
if (preg_match('/function statusMeta\(string \$status\): array\s*\{(.*?)\n\}/s', $resultsSource, $match)) {
    eval($match[0]);
    checkResultContract('legacy upcoming results display as Upcoming', statusMeta('upcoming') === ['Upcoming', 'scheduled']);
} else {
    checkResultContract('public results status mapper exists', false);
}

$studentDashboard = file_get_contents($root . '/student/dashboard.php');
checkResultContract('student results rendering trusts the server visibility flag', str_contains($studentDashboard, 'config.results_visible === true'));

checkResultContract('public results load the winning-seat count for each position', preg_match('/SELECT ep\.election_id, ep\.position_id, ep\.winner_count, p\.title/', $resultsSource) === 1);
checkResultContract('public results use the ranked row renderer', str_contains($resultsSource, 'publicResultsRowsHtml(') && !str_contains($resultsSource, '$isLeader'));

if (!defined('AVATAR_FALLBACK')) {
    define('AVATAR_FALLBACK', 'data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=');
}
if (preg_match('/function publicResultsRowsHtml\(array \$position, string \$status\): string\s*\{(.*?)\n\}/s', $resultsSource, $match)) {
    eval($match[0]);
} else {
    checkResultContract('public results row renderer exists', false);
}

if (function_exists('publicResultsRowsHtml')) {
    $multiSeatPosition = [
        'winner_count' => 4,
        'candidates' => [
            ['id' => 5, 'name' => 'Drew Four', 'vote_count' => 40],
            ['id' => 1, 'name' => 'Avery One', 'vote_count' => 100],
            ['id' => 3, 'name' => 'Casey Three', 'vote_count' => 80],
            ['id' => 2, 'name' => 'Blair Two', 'vote_count' => 90],
            ['id' => 4, 'name' => 'Eli Five', 'vote_count' => 10],
        ],
    ];
    $multiSeatHtml = publicResultsRowsHtml($multiSeatPosition, 'ended');
    checkResultContract('public results emphasize every winner beyond the top three ranks', substr_count($multiSeatHtml, 'cand-row is-winner') === 4 && substr_count($multiSeatHtml, '>Winner</span>') === 4);
    checkResultContract('public results keep the nonwinning candidate in the ranking', str_contains($multiSeatHtml, 'Eli Five') && preg_match('/<li class="cand-row"><span class="rank">5<\/span>/', $multiSeatHtml) === 1);

    $cutoffTieHtml = publicResultsRowsHtml([
        'winner_count' => 2,
        'candidates' => [
            ['id' => 1, 'name' => 'Sophia Gray', 'vote_count' => 120],
            ['id' => 2, 'name' => 'Mark Santos', 'vote_count' => 90],
            ['id' => 3, 'name' => 'Ana Cruz', 'vote_count' => 90],
            ['id' => 4, 'name' => 'Leo Ramos', 'vote_count' => 50],
        ],
    ], 'ended');
    checkResultContract('public results do not arbitrarily highlight a cutoff-tied candidate', substr_count($cutoffTieHtml, 'cand-row is-winner') === 1 && substr_count($cutoffTieHtml, 'is-cutoff-tie') === 2 && str_contains($cutoffTieHtml, 'Cutoff tie'));

    $multiSeatTieHtml = publicResultsRowsHtml([
        'winner_count' => 3,
        'candidates' => [
            ['id' => 1, 'name' => 'Sophia Gray', 'vote_count' => 120],
            ['id' => 2, 'name' => 'Mark Santos', 'vote_count' => 90],
            ['id' => 3, 'name' => 'Ana Cruz', 'vote_count' => 90],
            ['id' => 4, 'name' => 'Leo Ramos', 'vote_count' => 90],
            ['id' => 5, 'name' => 'Eli Five', 'vote_count' => 50],
        ],
    ], 'ended');
    checkResultContract('public multi-seat cutoff ties highlight only clear winners and every cutoff candidate', substr_count($multiSeatTieHtml, 'cand-row is-winner') === 1 && substr_count($multiSeatTieHtml, 'is-cutoff-tie') === 3 && str_contains($multiSeatTieHtml, 'Cutoff tie'));

    $sharedRankHtml = publicResultsRowsHtml([
        'winner_count' => 3,
        'candidates' => [
            ['id' => 1, 'name' => 'Sophia Gray', 'vote_count' => 120],
            ['id' => 2, 'name' => 'Mark Santos', 'vote_count' => 90],
            ['id' => 3, 'name' => 'Ana Cruz', 'vote_count' => 90],
            ['id' => 4, 'name' => 'Leo Ramos', 'vote_count' => 50],
        ],
    ], 'ended');
    checkResultContract('public results preserve competition ranks when equal votes fill every seat', substr_count($sharedRankHtml, 'cand-row is-winner') === 3 && substr_count($sharedRankHtml, '<span class="rank">2</span>') === 2 && str_contains($sharedRankHtml, '<span class="rank">4</span>'));

    $zeroVoteHtml = publicResultsRowsHtml(['winner_count' => 2, 'candidates' => [
        ['id' => 1, 'name' => 'Avery One', 'vote_count' => 0],
        ['id' => 2, 'name' => 'Blair Two', 'vote_count' => 0],
    ]], 'ended');
    checkResultContract('public results do not invent winners when no votes were cast', !str_contains($zeroVoteHtml, 'is-winner') && !str_contains($zeroVoteHtml, '>Winner</span>'));

    $unsafeHtml = publicResultsRowsHtml(['winner_count' => 1, 'candidates' => [
        ['id' => 1, 'name' => '<img src=x onerror=alert(1)>', 'party' => '<script>alert(1)</script>', 'vote_count' => 5],
    ]], 'ongoing');
    checkResultContract('public result names and parties remain escaped', !str_contains($unsafeHtml, '<img src=x') && !str_contains($unsafeHtml, '<script>') && str_contains($unsafeHtml, '&lt;img src=x onerror=alert(1)&gt;') && str_contains($unsafeHtml, '&lt;script&gt;'));
    checkResultContract('ongoing public results label provisional leaders accurately', str_contains($unsafeHtml, '>Leading</span>'));
}

checkResultContract('public winner rows enlarge both candidate names and vote counts', str_contains($resultsSource, '.cand-row.is-winner .name') && str_contains($resultsSource, '.cand-row.is-winner .count') && preg_match('/\.cand-row\.is-winner \.name\s*\{[^}]*font-size:\s*1\.12rem/s', $resultsSource) === 1);

$admin = file_get_contents($root . '/admin/dashboard.php');
$adminApi = file_get_contents($root . '/admin/api/elections.php');
$studentDashboard = file_get_contents($root . '/student/dashboard.php');
$adminStyles = file_get_contents($root . '/assets/admin-overrides.css');
checkResultContract('admin detail receives the server-computed public visibility flag', str_contains($adminApi, "\$election['public_results_visible'] = electionResultsVisible("));
checkResultContract('admin publication status trusts the shared server rule', str_contains($admin, 'detail.public_results_visible === true') && !str_contains($admin, "const visibleToStudents = detail.results_visibility === 'always'"));
checkResultContract('student results polling forces a fresh server payload', str_contains($studentDashboard, 'renderResultsPanel(undefined, true)') && str_contains($studentDashboard, 'loadDashboardData(force)'));
checkResultContract('admin publication status recognizes legacy ended', str_contains($admin, "detail.status === 'ended'") || str_contains($admin, "['closed', 'archived', 'ended']"));
checkResultContract('admin reports recognize legacy ended as finished', str_contains($admin, "['closed', 'archived', 'ended']"));
checkResultContract('winners-only print table contains only position and candidate columns', preg_match('/<th(?: scope="col")?>Position<\/th><th(?: scope="col")?>Candidate Name<\/th>/', $admin) === 1 && !str_contains($admin, '<th>Election</th>'));
checkResultContract('General print keeps election titles and moves position names above tables', str_contains($admin, '<h4>${escapeHtml(position.title)}</h4>') && !str_contains($admin, '<th>Position</th><th>Ranking</th>'));
checkResultContract('General print winners are bold red 14pt with a plain (not underlined) rank', str_contains($admin, '.general-position-table .is-winner td{color:#ee0000;font-size:14pt;font-weight:700;}') && str_contains($admin, '.general-position-table .is-winner .candidate-rank{font-weight:700;}') && !str_contains($admin, 'text-decoration:underline'));
checkResultContract('General preview keeps vote counts in the right-hand grid column on phones', preg_match('/#appShell\s+\.general-section\s+\.ranked-candidate\s+\.candidate-votes\s*\{[^}]*grid-column:\s*auto\s*;/s', $adminStyles) === 1);

if ($failures > 0) {
    fwrite(STDERR, "{$failures} election results contract assertion(s) failed\n");
    exit(1);
}

echo "PASS: election results visibility contracts are intact\n";
