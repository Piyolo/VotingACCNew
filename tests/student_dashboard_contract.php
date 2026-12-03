<?php

$root = dirname(__DIR__);
$failures = 0;

function assertStudentDashboard(string $name, bool $ok, string $detail = ''): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}" . ($detail !== '' ? " - {$detail}" : '') . "\n");
    $failures++;
}

require_once $root . '/includes/functions.php';

assertStudentDashboard('student dashboard election visibility helper exists', function_exists('studentDashboardElectionIsVisible'));
if (function_exists('studentDashboardElectionIsVisible')) {
    assertStudentDashboard('current-school-year upcoming elections stay visible', studentDashboardElectionIsVisible(['status' => 'scheduled', 'target_school_year_start' => 2026], 2026));
    assertStudentDashboard('current-school-year ongoing elections stay visible', studentDashboardElectionIsVisible(['status' => 'ongoing', 'target_school_year_start' => 2026], 2026));
    assertStudentDashboard('current-school-year ended elections stay visible', studentDashboardElectionIsVisible(['status' => 'ended', 'target_school_year_start' => 2026], 2026));
    assertStudentDashboard('legacy ended status follows the same current-year rule', studentDashboardElectionIsVisible(['status' => 'ended', 'target_school_year_start' => 2026], 2026));
    assertStudentDashboard('previous-school-year ended elections are hidden', !studentDashboardElectionIsVisible(['status' => 'closed', 'target_school_year_start' => 2025], 2026));
    assertStudentDashboard('older-school-year ended elections are hidden', !studentDashboardElectionIsVisible(['status' => 'closed', 'target_school_year_start' => 2024], 2026));
    assertStudentDashboard('future-school-year elections are hidden', !studentDashboardElectionIsVisible(['status' => 'scheduled', 'target_school_year_start' => 2027], 2026));
    assertStudentDashboard('draft and archived elections remain hidden', !studentDashboardElectionIsVisible(['status' => 'draft', 'target_school_year_start' => 2026], 2026) && !studentDashboardElectionIsVisible(['status' => 'archived', 'target_school_year_start' => 2026], 2026));
    assertStudentDashboard('elections without an official target year are hidden', !studentDashboardElectionIsVisible(['status' => 'closed', 'target_school_year_start' => null], 2026));
    assertStudentDashboard('January rollover advances the visible school year', studentDashboardElectionIsVisible(['status' => 'closed', 'target_school_year_start' => 2027], 2027) && !studentDashboardElectionIsVisible(['status' => 'closed', 'target_school_year_start' => 2026], 2027));
}

$dataSource = file_get_contents($root . '/student/dashboard-data.php');
$dashboardSource = file_get_contents($root . '/student/dashboard.php');
$styles = file_get_contents($root . '/assets/student.css');
$studentOverrides = file_get_contents($root . '/assets/student-overrides.css');
$dashboardStyles = file_get_contents($root . '/assets/dashboard-app.css');
$updateSource = file_get_contents($root . '/student/update-account.php');

assertStudentDashboard('dashboard data loads the target school year start for visibility checks', str_contains($dataSource, 'sy.start_year AS target_school_year_start'));
assertStudentDashboard('dashboard data applies the shared visibility rule before batching election details', str_contains($dataSource, 'studentDashboardElectionIsVisible'));
assertStudentDashboard('dashboard data returns the account name for the student sidebar', str_contains($dataSource, "SELECT id, student_id, name, department, year_level FROM users") && str_contains($dataSource, "'student_id' => \$user['student_id']"));
assertStudentDashboard('ballot pages also hide irrelevant ended elections', str_contains($dashboardSource, 'studentDashboardElectionIsVisible') && str_contains($dashboardSource, 'sy.start_year AS target_school_year_start'));

$sidebarBlocks = [];
preg_match_all('/<div class="student-profile-top">[\s\S]*?<\/div>\s*<\/div>/', $dashboardSource, $sidebarBlocks);
assertStudentDashboard('both student dashboard branches share the revised identity sidebar', count($sidebarBlocks[0]) === 2);
foreach ($sidebarBlocks[0] as $index => $block) {
    assertStudentDashboard('sidebar branch ' . ($index + 1) . ' shows the complete student identity', str_contains($block, 'student-name') && str_contains($block, 'student-program') && str_contains($block, 'student-year'));
}
assertStudentDashboard('student sidebar uses accvote branding and the school logo', substr_count($dashboardSource, '<h2>accvote</h2>') === 2 && substr_count($dashboardSource, 'alt="Aklan Catholic College logo"') === 2 && !str_contains($dashboardSource, 'FICT Elections'));
assertStudentDashboard('student page titles use accvote branding', str_contains($dashboardSource, '<title>accvote | Vote</title>') && str_contains($dashboardSource, '<title>accvote | Your voting desk</title>'));
assertStudentDashboard('student sidebar shows name, program, and year level only', substr_count($dashboardSource, 'student-account-name') === 0 && substr_count($dashboardSource, 'student-account-label') === 0 && substr_count($dashboardSource, 'student-name') === 2 && substr_count($dashboardSource, 'student-program') === 2 && substr_count($dashboardSource, 'student-year') === 2);
assertStudentDashboard('sidebar identity resolves the program through program_id', str_contains($dashboardSource, 'LEFT JOIN programs p ON p.id = u.program_id') && str_contains($dashboardSource, 'p.name AS program'));
$profileHasAvatar = false;
foreach ($sidebarBlocks[0] as $block) {
    if (preg_match('/class="[^"]*avatar/', $block) === 1) {
        $profileHasAvatar = true;
    }
}
assertStudentDashboard('student profile contains no generic avatar', !$profileHasAvatar);
assertStudentDashboard('home removes shortcuts duplicated by student navigation', !str_contains($dashboardSource, 'Compare candidates') && !str_contains($dashboardSource, 'View live results'));
assertStudentDashboard('dashboard offers a next-election empty state', str_contains($dashboardSource, 'Get ready for the next election.'));
assertStudentDashboard('ballot progress and vote picker exclude ended elections', str_contains($dashboardSource, 'const ballotElections = studentVoteElections(elections);') && substr_count($dashboardSource, 'studentVoteElections(data.elections)') === 2);
assertStudentDashboard('live results use competition ranks and multiple-winner metadata', str_contains($dashboardSource, 'rankStudentResults(position)') && str_contains($dashboardSource, 'studentResultsRowsHtml(position, ranked)'));
assertStudentDashboard('home overview removes the live school-wide vote count card', !str_contains($dashboardSource, 'tally-vote-card') && !str_contains($dashboardSource, 'id="tallyCount"') && !str_contains($dashboardSource, 'Vote counts'));
assertStudentDashboard('home overview keeps the shared election schedule card', str_contains($dashboardSource, 'id="tallyDate"') && str_contains($dashboardSource, 'id="tallyHours"') && str_contains($dashboardSource, 'id="tallyTimeLeft"') && str_contains($dashboardSource, 'id="tallyYear"'));
assertStudentDashboard('student navigation retires Rules & Guidelines', !str_contains($dashboardSource, 'page=rules') && !str_contains($dashboardSource, 'data-panel="rules"') && !str_contains($dashboardSource, 'panel-rules') && !str_contains($dashboardSource, 'renderRulesPanel') && !str_contains($dashboardSource, 'Rules &amp; Guidelines') && !str_contains($dashboardSource, "rules: 'Rules & guidelines'"));
assertStudentDashboard('dashboard data computes the live school-wide vote count', str_contains($dataSource, 'studentVoteSummary') && str_contains($dataSource, 'votes_submitted') && str_contains($dataSource, "isset(\$_GET['summary'])"));
assertStudentDashboard('student styles define the schedule surfaces', str_contains($styles, '.tally-schedule-card') && str_contains($styles, '.home-lead-cards'));
assertStudentDashboard('student surfaces no longer use variable drop shadows', !str_contains($styles, 'box-shadow: var(--shadow'));
assertStudentDashboard('student school and organization logos use circular frames', preg_match('/\.school-logo-frame\s*\{[^}]*border-radius:\s*50%/s', $styles) === 1 && preg_match('/\.ballot-election-icon\s*\{[^}]*border-radius:\s*50%/s', $dashboardStyles) === 1 && !preg_match('/\.ballot-election-icon\s*\{[^}]*border-radius:\s*var\(--radius-sm\)/s', $styles));
assertStudentDashboard('student layout permits narrow mobile viewports', preg_match('/html\\s*\\{[^}]*min-width:\\s*0(?:px)?\\s*;/s', $styles) === 1);
$studentDarkPalette = preg_match('/html\[data-theme="dark"\]\s*\{([^}]*)\}/s', $studentOverrides, $studentDarkMatches) ? $studentDarkMatches[1] : '';
assertStudentDashboard('student dark-mode keeps solid uniform green, no pastel mint', str_contains($studentDarkPalette, '--accent: #15803d') && str_contains($studentDarkPalette, '--accent-dark: #2ea062') && str_contains($studentDarkPalette, '--on-accent: #ffffff') && !str_contains($studentDarkPalette, '#70c48a') && !str_contains($studentDarkPalette, '#a4e6b9'));
assertStudentDashboard('year-level cooldown follows the January school-year boundary', !str_contains($updateSource, '%d-06-01') && str_contains($updateSource, '%d-01-01'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} student dashboard contract assertion(s) failed\n");
    exit(1);
}

echo "PASS: student dashboard visibility, identity, and layout contracts are intact\n";
