<?php

$root = dirname(__DIR__);
require_once $root . '/includes/functions.php';
$admin = file_get_contents($root . '/admin/dashboard.php');
$student = file_get_contents($root . '/student/dashboard.php');
$landing = file_get_contents($root . '/public/landingpage.php');
$results = file_get_contents($root . '/public/results.php');
$electionsApi = file_get_contents($root . '/admin/api/elections.php');
$adminCss = file_get_contents($root . '/assets/admin-overrides.css');
$guide = file_get_contents($root . '/guide/assets/tour.js');
$sharedJsPath = $root . '/assets/date-format.js';
$sharedJs = is_file($sharedJsPath) ? file_get_contents($sharedJsPath) : '';
$failures = 0;

function assertDateContract(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

assertDateContract('PHP exposes a shared word-month date formatter', function_exists('formatDisplayDate'));
if (function_exists('formatDisplayDate')) {
    assertDateContract('PHP formatter writes November 24, 2026', formatDisplayDate('2026-11-24 08:00:00') === 'November 24, 2026');
    assertDateContract('PHP formatter accepts date-only values', formatDisplayDate('2026-11-24') === 'November 24, 2026');
    assertDateContract('PHP formatter preserves empty-state behavior', formatDisplayDate('') === '—');
    assertDateContract('PHP formatter preserves invalid-state behavior', formatDisplayDate('not-a-date') === '—');
}
assertDateContract('JavaScript exposes a shared word-month formatter', $sharedJs !== '' && str_contains($sharedJs, 'Intl.DateTimeFormat') && str_contains($sharedJs, "month: 'long'"));
assertDateContract('admin date-time labels use full month names', !str_contains($admin, "month:'short'") && !str_contains($admin, "month: 'short'"));
assertDateContract('admin election date input has a word-month display', str_contains($admin, 'id="electionDayDateDisplay"') && str_contains($admin, 'updateElectionDateDisplay()'));
assertDateContract('student election dates use full month names and years', !str_contains($student, "month: 'short'") && str_contains($student, 'formatDisplayDate('));
assertDateContract('landing page dates use the shared formatter', str_contains($landing, 'formatDisplayDate(') && !str_contains($landing, "date('M j"));
assertDateContract('results dates use the shared formatter', str_contains($results, 'formatDisplayDate(') && !str_contains($results, "date('M j"));
assertDateContract('guide print date is pinned to English long-month formatting', str_contains($guide, "toLocaleDateString('en-US'") && str_contains($guide, "month: 'long'"));
assertDateContract('both student views load the shared date formatter', substr_count($student, "assetV('assets/date-format.js'") === 2);
assertDateContract('admin account metadata uses the shared formatters', str_contains($admin, 'formatDisplayDate(parseServerTimestamp(a.created_at))') && str_contains($admin, 'fmtDateTime(parseServerTimestamp(a.last_login))'));
assertDateContract('historical activity dates are normalized before escaping', substr_count($admin, 'formatActivityDates(l.action)') >= 2);
assertDateContract('activity day labels use a full month name', str_contains($admin, 'formatDisplayDate(d)') && !str_contains($admin, "month:'short'") && !str_contains($admin, "month: 'short'"));
assertDateContract('client election-day activity text uses a written date', str_contains($admin, 'fmtDateOnly(electionSetupDraft.startDate)') && !str_contains($admin, '${electionSetupDraft.startDate}.'));
assertDateContract('election activity APIs write written dates', substr_count($electionsApi, "formatDisplayDate(\$schedule['date'])") === 1 && str_contains($electionsApi, "sprintf('Started election day for %d organization(s) on %s, %s–%s'"));
assertDateContract('native election picker keeps its ISO value behind a word-month control', str_contains($admin, 'class="native-date-picker"') && str_contains($admin, 'class="election-date-display"') && str_contains($admin, 'updateElectionDateDisplay();') && !str_contains($admin, 'Month / Day / Year'));
assertDateContract('word-month date control has dedicated responsive styling', str_contains($adminCss, '#appShell .election-date-control {') && str_contains($adminCss, '#appShell .native-date-picker {') && str_contains($adminCss, '#appShell .election-date-display {'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} date format assertion(s) failed\n");
    exit(1);
}

echo "PASS: user-facing dates use word months everywhere\n";
