<?php

$root = dirname(__DIR__);
$source = file_get_contents($root . '/admin/dashboard.php');
$styles = file_get_contents($root . '/assets/admin-overrides.css');
$functions = file_get_contents($root . '/includes/functions.php');
$settingsApi = file_get_contents($root . '/admin/api/settings.php');
$electionsApi = file_get_contents($root . '/admin/api/elections.php');
$nextSchoolYearApi = file_get_contents($root . '/admin/api/next-school-year.php');
$failures = 0;

function assertContract(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

function functionSource(string $source, string $name): string
{
    $offset = 0;
    while (($start = strpos($source, 'function ' . $name . '(', $offset)) !== false) {
        $lineStart = strrpos(substr($source, 0, $start), "\n") + 1;
        $prefix = substr($source, $lineStart, $start - $lineStart);
        if (preg_match('/^(?:async\s+)?$/', $prefix)) {
            break;
        }
        $offset = $start + 1;
    }
    if (!isset($start) || $start === false) {
        return '';
    }
    $nextFunction = preg_match('/^(?:async\s+)?function\s+/m', $source, $matches, PREG_OFFSET_CAPTURE, $start + 1);
    $next = $nextFunction ? $matches[0][1] : strlen($source);
    return substr($source, $start, $next - $start);
}

function cssRule(string $css, string $selector): string
{
    $pattern = '/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/s';
    return preg_match($pattern, $css, $matches) ? ($matches[1] ?? '') : '';
}

assertContract('admin loads the shared civic theme', str_contains($source, "assetV('assets/theme.css', '../')"));
assertContract('admin loads its structural override sheet', str_contains($source, "assetV('assets/admin-overrides.css', '../')"));
assertContract('admin uses the reference Inter body font', str_contains($source, 'family=Inter:wght@400;500;600;700;800') && !str_contains($source, 'family=Public+Sans'));
assertContract('admin exposes a skip link and main landmark', str_contains($source, 'href="#main-content"') && str_contains($source, '<main class="main-content" id="main-content"'));
assertContract('admin page headers omit descriptive kickers', !str_contains($source, 'page-kicker') && !str_contains($source, 'pageHeaderKicker') && !str_contains($source, 'panelKickers') && !str_contains($styles, '.page-kicker'));
assertContract('admin page headers retain the dynamic panel title', str_contains($source, '<h1 id="pageHeaderTitle">Overview</h1>') && str_contains(functionSource($source, 'showPanel'), "document.getElementById('pageHeaderTitle').textContent = panelTitles[name] || 'Operations desk';"));
$removedEyebrowLabels = [
    'Contest control' => 'Contest control',
    'Enrollment & access' => 'Enrollment &amp; access',
    'Live election intelligence' => 'Live election intelligence',
    'Administrative audit' => 'Administrative audit',
    'System administration' => 'System administration',
];
foreach ($removedEyebrowLabels as $label => $sourceLabel) {
    assertContract("admin removes the redundant {$label} label", !str_contains($source, $sourceLabel));
}
assertContract('admin retains contextual section labels', str_contains($source, '<span class="eyebrow">Participation</span>') && str_contains($source, '<span class="eyebrow">Official documents</span>'));
preg_match_all('/#main-content\s*\{([^}]*)\}/', $styles, $mainCanvasRules);
$mainCanvasPaddingRules = 0;
$mainCanvasHasBottomClearance = true;
foreach ($mainCanvasRules[1] as $mainCanvasRule) {
    if (preg_match('/(?:^|;)\s*padding:\s*([^;]+);/', $mainCanvasRule, $paddingMatch) !== 1) {
        continue;
    }
    $mainCanvasPaddingRules++;
    $paddingValues = preg_split('/\s+(?![^()]*\))/', trim($paddingMatch[1]));
    $bottomPadding = $paddingValues[min(count($paddingValues) - 1, 3)] ?? '';
    if (preg_match('/^(\d+)px$/', $bottomPadding, $bottomPaddingMatch) !== 1 || (int) $bottomPaddingMatch[1] < 18) {
        $mainCanvasHasBottomClearance = false;
        break;
    }
}
assertContract('admin scrolling panels keep bottom clearance on desktop and mobile', $mainCanvasPaddingRules >= 2 && $mainCanvasHasBottomClearance);
assertContract('navigation is a flat list without decorative group labels', !str_contains($source, 'class="nav-group-label"'));
assertContract('navigation uses the simplified workflow labels', str_contains($source, '>Overview</a>') && str_contains($source, '>Elections</a>') && str_contains($source, '>Students</a>') && str_contains($source, '>Results & Reports</a>') && str_contains($source, '>Logs & Activity</a>'));
assertContract('archive navigation and panel are removed', !str_contains($source, 'data-panel="archive"') && !str_contains($source, 'id="panel-archive"'));
assertContract('archive lifecycle controls are removed', !str_contains($source, 'archiveElection(') && !str_contains($source, 'unarchiveElection(') && !str_contains($source, 'Archive All and Start New Cycle'));
assertContract('manual election end controls are removed', !str_contains($source, 'endElection(') && !str_contains($source, 'End now') && !str_contains($source, 'End election'));

$topbarStart = strpos($source, '<header class="admin-topbar"');
$topbarEnd = strpos($source, '</header>', $topbarStart);
$topbar = substr($source, $topbarStart, $topbarEnd - $topbarStart);
assertContract('admin header uses only the accvote wordmark', str_contains($topbar, '<h2>accvote</h2>') && !str_contains($topbar, 'Voting Administration') && !str_contains($topbar, 'ACC · FICT') && !str_contains($topbar, 'brand-kicker') && !str_contains($topbar, 'class="tag"'));
assertContract('admin wordmark is not enclosed in a badge box', !str_contains($topbar, 'class="badge"'));

$dashboard = functionSource($source, 'renderDashboard');
$metricCard = functionSource($source, 'metricCard');
assertContract('overview removes the editorial hero copy', !str_contains($dashboard, 'class="ops-hero"') && !str_contains($dashboard, 'Every vote, clearly accounted for.') && !str_contains($dashboard, 'Participation, open contests, and the latest administrative actions'));
assertContract('overview uses a two-column main grid with metrics and participation', str_contains($dashboard, 'class="overview-main"') && str_contains($dashboard, 'class="ops-ledger overview-metrics"') && str_contains($dashboard, 'class="turnout-panel overview-participation"'));
assertContract('overview uses four shared metric cards instead of stat cards', str_contains($dashboard, 'class="ops-ledger overview-metrics"') && substr_count($dashboard, 'metricCard(') === 4 && !str_contains($dashboard, 'class="stat-box"'));
assertContract('metric cards escape stored text and clamp ratio widths', str_contains($metricCard, 'escapeHtml(label)') && str_contains($metricCard, 'escapeHtml(detail)') && str_contains($metricCard, 'Math.min(100, numericPercent)') && str_contains($metricCard, 'aria-hidden="true"'));
assertContract('metric cards omit numeric index labels', !str_contains($metricCard, 'metric-card-index') && !str_contains($metricCard, 'index') && !str_contains($source, 'metricCard({index:'));
assertContract('metric cards have no highlighted primary option', !str_contains($metricCard, 'primary') && !str_contains($source, 'metric-card-primary') && !str_contains($source, 'primary: true'));
assertContract('participation card restores its header count and donut legend', str_contains($dashboard, '<h2 id="participationTitle">Distinct participation</h2><strong>${voted} of ${eligibleVoters}</strong>') && str_contains($dashboard, 'class="donut-legend"') && !str_contains($dashboard, 'class="chart-with-values"') && !str_contains($source, 'chartValueListHtml('));
assertContract('participation card keeps the persistent timestamp footer', str_contains($dashboard, 'class="participation-footer"') && str_contains($dashboard, 'Persistent ballot timestamps') && !str_contains($dashboard, 'No change since your last check') && !str_contains($dashboard, '(this device only)'));
assertContract('overview stacks recent elections and latest activity in the lower grid', str_contains($dashboard, 'class="ops-grid"') && str_contains($dashboard, 'class="ops-panel recent-elections"') && strpos($dashboard, 'Recent elections') < strpos($dashboard, 'Latest activity'));
assertContract('overview removes the register summary', !str_contains($dashboard, 'Register summary') && !str_contains($dashboard, 'cycle-panel') && !str_contains($dashboard, 'cycle-ledger'));
assertContract('recent elections and latest activity keep their preview limits', str_contains($dashboard, 'data.recent_elections') && str_contains($dashboard, 'logs.slice(0,5)') && str_contains($dashboard, '?limit=5'));
assertContract('recent election actions use an unambiguous View label', str_contains($dashboard, 'onclick="viewElectionResults(${e.id})">View</button>') && !str_contains($dashboard, '>Open</button>'));
assertContract('overview faculty turnout restores the department ledger rows', str_contains($dashboard, '<section class="ops-panel faculty-panel" aria-labelledby="facultyTurnoutTitle">') && str_contains($dashboard, 'class="dept-row"') && str_contains($dashboard, 'data.departments') && !str_contains($dashboard, 'overviewDepartmentChart'));

$electionCard = functionSource($source, 'renderElectionCard');
assertContract('elections render as register records', str_contains($electionCard, 'class="election-card election-record'));
assertContract('election records retain results actions', str_contains($electionCard, 'viewElectionResults(${e.id})'));
assertContract('election records omit IDs and voting windows', !str_contains($electionCard, 'record-code') && !str_contains($electionCard, 'Voting window') && !str_contains($electionCard, '8:00 AM') && !str_contains($electionCard, '5:00 PM'));
assertContract('election records label status and school year as separate fields without an SY prefix', str_contains($electionCard, 'class="schedule-field schedule-field-date"') && str_contains($electionCard, 'class="schedule-field schedule-field-status"') && str_contains($electionCard, 'class="schedule-field schedule-field-year"') && str_contains($electionCard, '<span class="schedule-field-label">Status</span>') && str_contains($electionCard, '<span class="schedule-field-label">School year</span>') && str_contains($electionCard, 'schedule-year-value">${escapeHtml(e.target_school_year_label') && !str_contains($electionCard, 'syBadgeHtml(e.target_school_year_label)'));
assertContract('election schedule uses three columns with status centered', preg_match('/grid-template-columns:\s*repeat\(3,\s*minmax\(0,\s*1fr\)\);/', cssRule($styles, '#appShell .record-schedule.schedule-box')) === 1 && str_contains(cssRule($styles, '#appShell .election-record .schedule-field-status'), 'align-items: center') && str_contains(cssRule($styles, '#appShell .election-record .schedule-field-status'), 'text-align: center'));
assertContract('election card status and school year values are enlarged without changing shared status typography', str_contains(cssRule($styles, '#appShell .election-record .schedule-field-status .schedule-value'), 'font-size: 18px') && str_contains(cssRule($styles, '#appShell .election-record .schedule-field-year .schedule-value'), 'font-size: 18px'));
assertContract('legacy paused rows expose no edit, template, or delete actions', str_contains($electionCard, "e.status !== 'paused'") && !str_contains($source, 'duplicateElection('));

$electionRecordRule = cssRule($styles, '#appShell .election-card.election-record');
assertContract('election register records consume lifecycle background and border variables', str_contains($electionRecordRule, 'background: var(--election-card-bg);') && str_contains($electionRecordRule, 'border: 1px solid var(--election-card-border);'));
assertContract('election register records keep neutral contrast text', str_contains(cssRule($styles, '#appShell .election-title'), 'color: var(--ink)') && str_contains(cssRule($styles, '#appShell .election-sub'), 'color: var(--muted)'));
$lifecyclePalette = [
    'draft' => ['#f1f5f9', '#cbd5e1', '#475569', '#181b1e', '#272b30', '#9ca3af'],
    'scheduled' => ['#fefce8', '#fde047', '#92400e', '#181b1e', '#272b30', '#d6b25e'],
    'ongoing' => ['#ecfdf5', '#6ee7b7', '#047857', '#181b1e', '#272b30', '#2ea062'],
    'closed' => ['#fef2f2', '#fca5a5', '#b91c1c', '#181b1e', '#272b30', '#f08a8a'],
];
foreach ($lifecyclePalette as $lifecycle => [$lightBg, $lightBorder, $lightStatus, $darkBg, $darkBorder, $darkStatus]) {
    $lightRule = cssRule($styles, "#appShell .election-card.election-record.status-{$lifecycle}");
    $darkRule = cssRule($styles, "html[data-theme=\"dark\"] #appShell .election-card.election-record.status-{$lifecycle}");
    assertContract("election register {$lifecycle} cards use their light lifecycle surface and status color", str_contains($lightRule, "--election-card-bg: {$lightBg};") && str_contains($lightRule, "--election-card-border: {$lightBorder};") && str_contains($lightRule, "--election-card-status: {$lightStatus};"));
    assertContract("election register {$lifecycle} cards use their dark lifecycle surface and status color", str_contains($darkRule, "--election-card-bg: {$darkBg};") && str_contains($darkRule, "--election-card-border: {$darkBorder};") && str_contains($darkRule, "--election-card-status: {$darkStatus};"));
}
assertContract('election register status values use the lifecycle color and bold weight', str_contains(cssRule($styles, '#appShell .election-record .schedule-field-status .status-large'), 'color: var(--election-card-status)') && str_contains(cssRule($styles, '#appShell .election-record .schedule-field-status .status-large'), 'font-weight: 700'));
assertContract('grouped election-day draft status uses the draft lifecycle color', str_contains(cssRule($styles, '#appShell .election-record .status-pill.status-draft'), 'color: var(--election-card-status)') && str_contains(cssRule($styles, '#appShell .election-record .status-pill.status-draft'), 'font-weight: 700'));
assertContract('election register schedule surfaces do not mask the lifecycle background', str_contains(cssRule($styles, '#appShell .election-record .record-schedule.schedule-box'), 'background: transparent'));
assertContract('election register secondary actions use solid light and dark surfaces', str_contains(cssRule($styles, '#appShell .election-card.election-record'), '--election-card-action-bg: #ffffff;') && str_contains(cssRule($styles, 'html[data-theme="dark"] #appShell .election-card.election-record'), '--election-card-action-bg: #181b1e;') && str_contains(cssRule($styles, '#appShell .election-record .card-actions .btn-secondary'), 'background: var(--election-card-action-bg)'));
assertContract('election register delete actions use solid light and dark surfaces', str_contains(cssRule($styles, '#appShell .election-record .card-actions .btn-danger'), 'background: var(--election-card-action-bg)'));
$groupedDraftCard = functionSource($source, 'renderElectionDayDraftCard');
assertContract('grouped election-day drafts receive the draft card lifecycle class', str_contains($groupedDraftCard, 'class="election-card election-record election-day-draft-card status-draft"'));

foreach (['setElectionVisibility', 'deleteElection'] as $action) {
    assertContract("{$action} resolves string and numeric election IDs", str_contains(functionSource($source, $action), 'currentElections.find(e => String(e.id) === String(id))'));
}

assertContract('status labels expose only the four lifecycle states', str_contains(functionSource($source, 'statusLabel'), "scheduled:'Upcoming'") && str_contains(functionSource($source, 'statusLabel'), "closed:'Ended'") && !str_contains(functionSource($source, 'statusLabel'), 'Archived') && !str_contains(functionSource($source, 'statusLabel'), 'Paused'));
assertContract('legacy upcoming and ended storage values use the four-state display', str_contains(functionSource($source, 'electionStatusGroup'), "status === 'upcoming'") && str_contains(functionSource($source, 'electionStatusGroup'), "status === 'ended'"));
assertContract('admin results and reports treat legacy ended as finished', substr_count($source, "['closed', 'archived', 'ended']") >= 2);
assertContract('legacy upcoming rows still block their organization', str_contains($electionsApi, "'scheduled', 'ongoing', 'paused', 'upcoming'"));
assertContract('legacy upcoming rows still follow the election-day clock', str_contains(functionSource($functions, 'syncElectionStatuses'), "'scheduled', 'upcoming'") && str_contains(functionSource($functions, 'syncElectionStatuses'), "'ongoing', 'upcoming'"));

$confirmModal = functionSource($source, 'showConfirmModal');
assertContract('confirmation dialogs restore keyboard focus', str_contains($confirmModal, '_returnFocus') && str_contains($confirmModal, '_returnFocus.focus()'));
assertContract('confirmation dialogs keep Tab focus inside', str_contains($confirmModal, "'Tab'") && str_contains($confirmModal, 'e.shiftKey'));
assertContract('confirmation dialogs expose accessible names', str_contains($confirmModal, 'aria-labelledby="confirmModalTitle"') && str_contains($confirmModal, 'aria-describedby="confirmModalMessage"'));
assertContract('confirmation dialogs accept an explicit focus return target', str_contains($confirmModal, 'returnFocus = null') && str_contains($confirmModal, 'returnFocus || document.activeElement'));
$studentImport = functionSource($source, 'importStudentSpreadsheet');
assertContract(
    'student import restores focus after the native file picker and rerender',
    str_contains($studentImport, 'const importButton = document.querySelector(\'[data-student-import]\')')
        && str_contains($studentImport, 'returnFocus: importButton')
        && str_contains($studentImport, "document.querySelector('[data-student-import]')?.focus()")
        && str_contains(functionSource($source, 'showStudentImportReport'), "const importButton = document.querySelector('[data-student-import]')")
        && str_contains(functionSource($source, 'showStudentImportReport'), 'importButton.focus()')
);

$students = functionSource($source, 'renderStudentList');
assertContract('student roster restores four summary metric cards without analytics charts', substr_count($students, 'metricCard(') === 4 && str_contains($students, "label:'Active accounts'") && !str_contains($students, 'class="registration-health"') && !str_contains($students, 'class="health-filter-list"') && !str_contains($students, 'id="studentRegistrationChart"') && !str_contains($students, 'class="stat-box"'));
assertContract('student roster retains search and registration controls', str_contains($students, 'id="stuSearch"') && str_contains($students, 'openRegisterStudent()'));
assertContract('student filters label search and place program directly after faculty', preg_match('/<label class="[^"]*filter-field[^"]*roster-search[^"]*"><span>Search<\/span><input type="search" id="stuSearch"/', $students) === 1 && preg_match('/aria-label="Filter by faculty"[\s\S]*?<\/select><\/label>\s*<label class="[^"]*filter-field[^"]*roster-filter-program[^"]*"><span>Program<\/span><select aria-label="Filter by program"/', $students) === 1);
assertContract('student search opts out of saved credential autofill', preg_match('/<input type="search" id="stuSearch" name="student-filter-query" autocomplete="off" data-form-type="other"/', $students) === 1);
assertContract('student program options come from faculty-linked reference data and reset with faculty changes', str_contains($students, 'settingsData.programs') && str_contains($students, '<option value="">All programs</option>') && str_contains($students, "studentFilters.program=''"));
assertContract('student program filtering updates matches and both filter reset actions', str_contains($students, 'studentFilters.program && String(s.program_id) !== String(studentFilters.program)') && str_contains($students, 'studentFilters.program ||') && substr_count($students, "program:''") >= 2 && str_contains($students, '${filtered.length} matching'));
assertContract('student school-year filter uses reference labels and stable record IDs', str_contains($students, '<span>School year started</span>') && str_contains($students, 'aria-label="Filter by school year started"') && str_contains($students, '<option value="">All school years</option>') && str_contains($students, 'schoolYearOptions.map') && str_contains($students, 'studentFilters.schoolYear && String(s.school_year_id) !== String(studentFilters.schoolYear)'));
assertContract('student school-year filtering updates matches and both filter reset actions', str_contains($students, 'studentFilters.schoolYear ||') && substr_count($students, "schoolYear:''") >= 2 && str_contains($students, '${filtered.length} matching') && str_contains($students, 'school year started, year level, or access status'));
$filterGrid = cssRule($styles, '#appShell .roster-filter-grid');
assertContract('student filters use a full-width twelve-column grid with consistent gaps', str_contains(cssRule($styles, '#appShell .roster-tools'), 'grid-template-columns: minmax(0, 1fr);') && str_contains($filterGrid, 'grid-template-columns: repeat(12, minmax(0, 1fr));') && str_contains($filterGrid, 'gap: 12px;'));
assertContract('student filter proportions balance search, faculty, program, school year, year, and access', str_contains(cssRule($styles, '#appShell .roster-filter-search'), 'grid-column: span 3;') && str_contains(cssRule($styles, '#appShell .roster-filter-faculty'), 'grid-column: span 2;') && str_contains(cssRule($styles, '#appShell .roster-filter-program'), 'grid-column: span 2;') && str_contains(cssRule($styles, '#appShell .roster-filter-school-year'), 'grid-column: span 2;') && str_contains(cssRule($styles, '#appShell .roster-filter-year'), 'grid-column: span 1;') && str_contains(cssRule($styles, '#appShell .roster-filter-access'), 'grid-column: span 2;'));
$studentSearchControl = cssRule($styles, '#appShell .roster-search input');
$studentSelectControl = cssRule($styles, '#appShell .filter-field select');
assertContract('student search and dropdown controls share 40px heights and radii', str_contains($studentSearchControl, 'height: 40px;') && str_contains($studentSearchControl, 'border-radius: var(--radius-sm);') && str_contains($studentSelectControl, 'height: 40px;') && str_contains($studentSelectControl, 'border-radius: var(--radius-sm);'));
assertContract('student roster exposes exactly nine management columns', substr_count($students, '<th scope="col"') === 9 && !str_contains($students, '<th scope="col">Votes</th>') && !str_contains($students, '<th scope="col">Participation</th>'));
assertContract('student roster labels access status and student status clearly', str_contains($students, '<span>Access Status</span>') && str_contains($students, '<option value="">All access statuses</option>') && str_contains($students, '<th scope="col">Access Status</th>') && str_contains($students, '<th scope="col">Student Status</th>'));
assertContract('student roster labels the school-year-started and year-level columns clearly', str_contains($students, '<th scope="col">School year started</th>') && str_contains($students, '<th scope="col">Year level</th>') && !str_contains($students, '<th scope="col">School year</th>') && !str_contains($students, '<th scope="col">Year</th>'));
assertContract('student rows carry explicit labels for mobile field mapping', str_contains($students, '<td data-label="Student ID"') && str_contains($students, '<td data-label="Program"') && str_contains($students, '<td data-label="Faculty"') && str_contains($students, '<td data-label="School year started"') && str_contains($students, '<td data-label="Year level"') && str_contains($students, '<td data-label="Access Status"') && str_contains($students, '<td data-label="Student Status"') && str_contains($students, '<td data-label="Actions"'));
assertContract('mobile student labels follow field metadata instead of cell positions', str_contains(cssRule($styles, '#appShell table.students-table td::before'), 'content: attr(data-label)') && preg_match('/table\.students-table td:nth-child\(\d+\)::before\s*\{\s*content:/s', $styles) !== 1);
assertContract('student editing resolves string and numeric record IDs', str_contains(functionSource($source, 'editStudent'), 'students.find(s => String(s.id) === String(id))'));

$studentForm = functionSource($source, 'renderStudentForm');
assertContract('student editor labels access and student status fields', str_contains($studentForm, '<label>Access Status</label>') && str_contains($studentForm, '<label>Student Status</label>') && !str_contains($studentForm, 'Lifecycle Status') && !str_contains($studentForm, 'Registration Status'));
assertContract('student form resolves school years across API ID types', substr_count($studentForm, 'String(sy.id) === String(studentDraft.schoolYearId)') >= 2);
assertContract('student school-year changes recompute from normalized IDs', str_contains(functionSource($source, 'studentComputed'), 'String(sy.id) === String(studentDraft.schoolYearId)'));

$register = functionSource($source, 'renderElectionList');
assertContract('election register is filtered by school year', str_contains($register, 'id="electionSchoolYearFilter"') && str_contains($register, 'electionSchoolYearOptions()'));
assertContract('election register includes legacy archived rows as ended records', str_contains($register, "status !== 'archived'") === false);

$wizard = functionSource($source, 'wizardStep1HTML');
assertContract('election wizard has a persistent step rail', str_contains($wizard, 'class="wizard-shell"') && str_contains($wizard, 'class="wizard-stepnav"'));
assertContract('election type choices are keyboard-operable buttons', substr_count($wizard, '<button type="button" class="type-choice') === 2);
assertContract('individual election setup has no date or time pickers', !str_contains($wizard, 'type="date"') && !str_contains($wizard, 'type="datetime-local"') && !str_contains($wizard, 'Automatic — elections always target the upcoming school year'));
assertContract('election wizard removes decorative step and section numbers', !preg_match('/Step\s+0?[12]|>0[12]<|02 steps/', $wizard) && !str_contains($wizard, 'wizard-section-heading"><span>'));
$candidateWizard = functionSource($source, 'wizardStep2HTML');
assertContract('candidate wizard removes decorative step and section numbers', !preg_match('/Step\s+0?[12]|>0[12]<|02 steps/', $candidateWizard) && !str_contains($candidateWizard, 'padStart(2') && !str_contains($candidateWizard, 'wizard-section-heading"><span>'));
assertContract('all admin modal section headings omit decorative numbers', !str_contains($source, 'wizard-section-heading"><span>') && !str_contains($source, 'setup-section-heading"><span>') && !str_contains($source, 'settings-section-heading"><span>'));

$setup = functionSource($source, 'renderElectionSetup');
assertContract('new election opens a shared election-day setup panel', str_contains($setup, 'Election day setup') && str_contains(functionSource($source, 'openCreateElection'), "setupView.style.display = 'block'"));
assertContract('election day keeps one date picker and adds editable start and end times', str_contains($setup, 'id="electionDayDate"') && str_contains($setup, 'type="date"') && str_contains($setup, 'id="electionStartTime"') && str_contains($setup, 'id="electionEndTime"') && substr_count($setup, 'type="time"') === 2 && !str_contains($setup, 'type="datetime-local"'));
assertContract('election day lists every organization', str_contains(functionSource($source, 'setupOrganizations'), 'SSG') && str_contains(functionSource($source, 'setupOrganizations'), 'settingsData.departments') && str_contains($setup, 'openSetupOrganization('));
assertContract('election day offers a unified past-election clone action', str_contains($setup, 'Copy from past election') && str_contains($setup, 'openElectionClonePicker()') && str_contains(functionSource($source, 'electionClonePickerHTML'), 'Past school year') && str_contains(functionSource($source, 'electionClonePickerHTML'), 'Past election day'));
assertContract('unified cloning whitelists candidate identity and excludes ballot data', str_contains(functionSource($source, 'applyElectionClone'), 'clonedElectionPositions(') && str_contains(functionSource($source, 'clonedElectionPositions'), 'candidate.photo ||') && !str_contains(functionSource($source, 'clonedElectionPositions'), 'vote_count'));
$ballotReadiness = functionSource($source, 'electionBallotIsReady');
assertContract('template-only ballots are not ready until candidates are named', str_contains($ballotReadiness, 'position.title.trim()') && str_contains($ballotReadiness, 'position.candidates.length > 0') && str_contains($ballotReadiness, 'candidate.name.trim()') && str_contains($setup, 'Needs candidates'));
assertContract('setup organization keys are passed as escaped data, not JavaScript source', str_contains($setup, 'data-setup-organization="${escapeHtml(organization.key)}"') && str_contains($setup, 'onclick="openSetupOrganization(this.dataset.setupOrganization)"') && !str_contains($setup, "onclick=\"openSetupOrganization('\${escapeHtml(organization.key)}')"));
$startElectionDay = functionSource($source, 'startElectionDay');
assertContract('election day starts all configured elections with the selected shared times', str_contains($startElectionDay, 'start_date: setupDraft.startDate') && str_contains($startElectionDay, 'start_time: setupDraft.startTime') && str_contains($startElectionDay, 'end_time: setupDraft.endTime') && str_contains($startElectionDay, 'target_school_year_id: setupDraft.targetSchoolYearId') && str_contains($startElectionDay, 'elections'));
assertContract('resumed election days save and publish their server-side draft', str_contains($startElectionDay, 'saveElectionDayDraft({quiet: true})') && str_contains($startElectionDay, "action: 'publish'") && str_contains($startElectionDay, 'draft_id: setupDraft.id'));
assertContract('setup school-year changes refresh every ballot label', str_contains($setup, 'changeElectionSetupSchoolYear(') && str_contains(functionSource($source, 'changeElectionSetupSchoolYear'), 'refreshElectionSetupSchoolYearLabels()') && str_contains(functionSource($source, 'refreshElectionSetupSchoolYearLabels'), 'targetSchoolYearLabel'));
assertContract('ended elections expose no editing action', str_contains($electionCard, "lifecycle !== 'closed'") && str_contains($electionCard, 'Edit details'));
assertContract('configured ballots remain unsaved until election day starts', !str_contains(functionSource($source, 'finalizeElection'), 'electionSetupOriginalSnapshot ='));
assertContract('election day cannot be submitted repeatedly', str_contains(functionSource($source, 'startElectionDay'), 'if (electionDayStarting) return;') && str_contains(functionSource($source, 'startElectionDay'), 'finally'));
assertContract('election day confirmation describes which edits remain available', str_contains(functionSource($source, 'startElectionDay'), 'Ballots lock when voting opens') && !str_contains(functionSource($source, 'startElectionDay'), 'This cannot be edited afterward.'));
assertContract('removed archive panel leaves no orphaned documentation', !str_contains($source, 'ARCHIVE PANEL'));

assertContract('school years roll over on January 1', str_contains(functionSource($functions, 'currentSchoolYearStartYear'), "format('Y')") && !str_contains(functionSource($functions, 'currentSchoolYearStartYear'), "date('n')"));
assertContract('settings no longer create the upcoming school year', !str_contains($settingsApi, 'nextSchoolYearStartYear') && !str_contains($settingsApi, 'getOrCreateSchoolYear($pdo, nextSchoolYearStartYear()'));
assertContract('settings school-year copy uses the calendar-year rule', !str_contains($source, 'June 1 school-year rollover') && !str_contains($source, 'June &rarr; May') && !str_contains($source, 'school year runs June through May'));
assertContract('guide capture no longer visits the removed archive panel', !str_contains(file_get_contents($root . '/guide/tools/capture.mjs'), "'results', 'archive', 'logs'"));
assertContract('election school years include only current and saved-election years', str_contains($functions, 'function getElectionSchoolYears(') && str_contains($settingsApi, 'getElectionSchoolYears($pdo)'));
assertContract('per-school-year duplicate wall is removed', !str_contains($electionsApi, 'assertNotDuplicateElection') && str_contains($electionsApi, 'assertNoStartedElection'));
assertContract('election-day schedule helper supports custom times with fixed defaults', str_contains($electionsApi, "function electionDaySchedule(string \$date, string \$startTime = '08:00', string \$endTime = '17:00')") && str_contains($electionsApi, "preg_match('/^([01]\\d|2[0-3]):[0-5]\\d$/', \$startTime)") && str_contains($electionsApi, "preg_match('/^([01]\\d|2[0-3]):[0-5]\\d$/', \$endTime)"));
assertContract('election-day creation sends selected times into schedule resolution', str_contains($electionsApi, "(string) (\$input['start_time'] ?? '08:00')") && str_contains($electionsApi, "(string) (\$input['end_time'] ?? '17:00')"));
assertContract('election-day batches can publish existing drafts', str_contains($electionsApi, 'existing_id') && str_contains($electionsApi, "draft['status'] !== 'draft'"));
assertContract('archive lifecycle controls are gone but legacy archived records stay terminal', !str_contains($electionsApi, "case 'archive'") && !str_contains($electionsApi, "status' => 'archived'") && str_contains($source, "['closed', 'ended', 'archived']"));
assertContract('election updates cannot change lifecycle or schedule', !str_contains(functionSource($electionsApi, 'validatePayload'), 'status') && !str_contains(functionSource($electionsApi, 'validatePayload'), 'start_date') && !str_contains(functionSource($electionsApi, 'validatePayload'), 'end_date'));
assertContract('archive-all endpoint no longer mutates elections', !str_contains($nextSchoolYearApi, "UPDATE elections SET status = 'archived'") && str_contains($nextSchoolYearApi, '410'));

$settings = functionSource($source, 'renderSettingsContent');
assertContract('settings are grouped into a single-column workspace', str_contains($settings, 'class="settings-grid"'));
assertContract('settings remove manual maintenance and retain admin accounts', !str_contains($settings, 'maintenance-card') && !str_contains($settings, 'mt-drafts-count') && str_contains($settings, 'id="adminAcctList"'));
assertContract('configuration removes the unused year-level sequence', !str_contains($settings, 'Year-level sequence') && !str_contains($settings, 'yearLevelLabelHtml'));
assertContract('configuration cards remove decorative numbering', !str_contains($settings, 'settings-section-heading"><span>'));
assertContract('SSG logo uses the same Set logo action as faculties', str_contains($settings, ">Set logo</button>") && !str_contains($settings, 'Replace mark') && !str_contains($settings, 'Upload mark'));
assertContract('SSG logo caption is removed', !str_contains($settings, 'School-wide election logo'));
assertContract('results desk action uses the shared compact button style', str_contains($source, 'class="results-back-row"') && str_contains(functionSource($source, 'renderDetailView'), '<button class="btn btn-secondary btn-sm"') && !str_contains(functionSource($source, 'renderDetailView'), 'results-desk-back'));
assertContract('results desk action keeps compact spacing above the year picker', str_contains(cssRule($styles, '#appShell .results-back-row'), 'margin-bottom: 10px'));
assertContract('admin school and organization logos use circular frames', str_contains(cssRule($styles, '#sidebar .brand-mark'), 'border-radius: 50%') && str_contains(cssRule($styles, '#appShell .election-logo-badge'), 'border-radius: 50%') && str_contains(cssRule($styles, '#appShell .setup-organization-logo'), 'border-radius: 50%'));
assertContract('faculty rows place actions beside the name on desktop', str_contains(cssRule($styles, '#appShell .faculty-record'), 'grid-template-columns: auto minmax(0, 1fr) auto') && !str_contains(cssRule($styles, '#appShell .faculty-record-actions'), 'grid-column: 1 / -1'));
assertContract('faculty rows remove the redundant repeated caption', preg_match('/<div class="settings-row faculty-record[\s\S]*?<div class="faculty-record-main">([\s\S]*?)<\/div>/', $settings, $facultyMainMatch) === 1 && !str_contains($facultyMainMatch[1], '<span>Faculty</span>'));
assertContract('SSG uses a compact three-column logo row', str_contains(cssRule($styles, '#appShell .logo-upload-row'), 'grid-template-columns: auto minmax(0, 1fr) auto') && str_contains($settings, 'class="organization-logo-main"') && str_contains($settings, 'class="settings-inline-actions organization-logo-actions"'));
assertContract('SSG logo actions align right without extra top spacing', str_contains(cssRule($styles, '#appShell .organization-logo-actions'), 'margin-top: 0') && str_contains(cssRule($styles, '#appShell .organization-logo-actions'), 'justify-content: flex-end'));
assertContract('program edit actions align with the bottom of the input controls', str_contains(cssRule($styles, '#appShell .program-record.is-editing'), 'align-items: end'));
assertContract('program read-mode alignment is unchanged by edit styling', !str_contains(cssRule($styles, '#appShell .program-record'), 'align-items: end'));
assertContract('configuration uses compact card and grid spacing', str_contains(cssRule($styles, '#appShell .settings-card'), 'padding: 16px') && str_contains(cssRule($styles, '#appShell .settings-grid'), 'gap: 12px'));
assertContract('configuration Add actions sit at the top right of their cards', !str_contains($settings, 'settings-title-row') && substr_count($settings, 'class="settings-heading-actions"') >= 2 && str_contains(cssRule($styles, '#appShell .settings-section-heading'), 'display: grid') && str_contains(cssRule($styles, '#appShell .settings-section-heading'), 'grid-template-columns: minmax(0, 1fr) auto') && str_contains(cssRule($styles, '#appShell .settings-heading-actions'), 'grid-row: 1'));
assertContract('configuration Add actions include icons', substr_count($settings, 'class="settings-action-icon" aria-hidden="true"') >= 2);

$modalCss = cssRule($styles, 'body > .modal-overlay .modal-box');
assertContract('admin confirmation dialogs have no drop shadow', str_contains($modalCss, 'box-shadow: none'));
$plainLabelSelector = '#appShell :is(.status-large, .status-pill, .sy-badge, .session-indicator, .ov-flag, .you-badge, .flag-code, .remaining-time)';
$plainLabelCss = cssRule($styles, $plainLabelSelector);
assertContract('admin informational flags use plain labels', str_contains($plainLabelCss, 'padding: 0') && str_contains($plainLabelCss, 'border: 0') && str_contains($plainLabelCss, 'background: transparent') && str_contains($plainLabelCss, 'box-shadow: none') && str_contains($plainLabelCss, 'text-transform: none'));
assertContract('admin leader badges use muted read-only styling', str_contains(cssRule($styles, '#appShell .leader-badge'), 'border: 1px solid var(--line)') && str_contains(cssRule($styles, '#appShell .leader-badge'), 'background: var(--surface-2)') && str_contains(cssRule($styles, '#appShell .leader-badge'), 'color: var(--muted)'));
assertContract('admin informational flag dots are removed', str_contains($styles, '#appShell :is(.status-dot, .session-indicator > span, .live-dot)'));
assertContract('admin overlays remain flat and metric cards use only an inset highlight', str_contains(cssRule($styles, 'body > .toast-stack .toast'), 'box-shadow: none') && str_contains(cssRule($styles, 'body > .idle-banner'), 'box-shadow: none') && str_contains(cssRule($styles, '#appShell .metric-card'), 'box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08)') && !str_contains(cssRule($styles, '#sidebar nav'), 'box-shadow: var(--admin-modal-shadow)'));

preg_match('/#appShell \.faculty-record-main \.name-field\s*\{([^}]*)\}/', $styles, $facultyNameRule);
$facultyNameCss = $facultyNameRule[1] ?? '';
assertContract('faculty name inputs stay single-line inside their column', str_contains($facultyNameCss, 'flex: 0 0 auto') && str_contains($facultyNameCss, 'width: 100%'));

preg_match_all('/#appShell \.settings-grid\s*\{([^}]*)\}/s', $styles, $settingsGridRules);
$settingsGridCss = implode("\n", $settingsGridRules[1] ?? []);
assertContract('settings cards stack in one column at every width', str_contains($settingsGridCss, 'grid-template-columns: minmax(0, 1fr)') && !str_contains($settingsGridCss, 'grid-template-areas:') && !str_contains($settingsGridCss, 'repeat(2'));

preg_match('/#appShell table\.students-table\s*\{([^}]*)\}/', $styles, $studentTableRule);
$studentTableCss = $studentTableRule[1] ?? '';
assertContract('student table stays bounded with fixed columns', str_contains($studentTableCss, 'table-layout: fixed') && !preg_match('/min-width\s*:/', $studentTableCss));
$studentWrapCss = cssRule($styles, '#appShell .students-table-wrap');
assertContract('student table wrapper owns horizontal overflow', preg_match('/(?:^|;)\s*width:\s*100%/', $studentWrapCss) === 1 && str_contains($studentWrapCss, 'max-width: 100%') && str_contains($studentWrapCss, 'overflow-x: auto'));
$tabletRulesStart = strpos($styles, '@media (max-width: 1280px)');
$tabletRulesEnd = strpos($styles, '@media (max-width: 1040px)', $tabletRulesStart);
$tabletRules = substr($styles, $tabletRulesStart, $tabletRulesEnd - $tabletRulesStart);
assertContract('student table preserves readable columns on smaller desktop screens', str_contains(cssRule($tabletRules, '#appShell table.students-table'), 'min-width: 1360px'));
assertContract('tablet student filters keep the school-year control in the responsive grid', str_contains($tabletRules, '#appShell .roster-filter-school-year') && preg_match('/#appShell \.roster-filter-school-year[\s\S]*?grid-column:\s*span 3;/', $tabletRules) === 1);
$studentHeaderCss = cssRule($styles, '#appShell table.students-table th');
$studentCellCss = cssRule($styles, '#appShell table.students-table td');
assertContract('student headers and cells share balanced padding', str_contains($studentHeaderCss, 'padding: 14px 16px') && str_contains($studentCellCss, 'padding: 14px 16px'));
assertContract('student headers fit their compact columns', str_contains($studentHeaderCss, 'font-size: 10px') && str_contains($studentHeaderCss, 'letter-spacing: 0.02em'));
$studentActionHeaderCss = cssRule($styles, '#appShell table.students-table th.student-actions');
assertContract('student actions headers fit the requested narrow column', str_contains($studentActionHeaderCss, 'font-size: 9.5px') && str_contains($studentActionHeaderCss, 'letter-spacing: 0.01em'));
$studentWidths = [10, 15, 14, 16, 13, 8, 9, 9, 6];
foreach ($studentWidths as $index => $width) {
    $column = $index + 1;
    $columnCss = cssRule($styles, "#appShell table.students-table th:nth-child({$column}), #appShell table.students-table td:nth-child({$column})");
    assertContract("student column {$column} uses its requested proportional width", str_contains($columnCss, "width: {$width}%"));
}
$studentFacultyCss = cssRule($styles, '#appShell .students-table td:nth-child(4)');
assertContract('student faculty names stay on one bounded line', str_contains($studentFacultyCss, 'white-space: nowrap') && str_contains($studentFacultyCss, 'overflow: hidden') && str_contains($studentFacultyCss, 'text-overflow: ellipsis'));
assertContract('compact student fields stay on one line', str_contains(cssRule($styles, '#appShell .students-table .student-nowrap'), 'white-space: nowrap'));
assertContract('student actions header and cells align right', str_contains(cssRule($styles, '#appShell .students-table .student-actions'), 'text-align: right'));
$studentListSource = functionSource($source, 'renderStudentList');
assertContract('student status cells render plain text without badge markup', !str_contains($studentListSource, 'status-pill') && str_contains($studentListSource, 'data-label="Access Status"') && str_contains($studentListSource, 'data-label="Student Status"'));
assertContract('student status cells have no badge surface styling', !str_contains($styles, '#appShell .students-table .status-pill') && str_contains($studentCellCss, 'color: var(--ink)'));
assertContract('student row actions preserve visible button labels', str_contains($styles, '.row-actions button:not(.btn)'));
assertContract('student empty states remain visible', str_contains($styles, '.empty-row td > div:first-child:not(.empty-state)'));
assertContract('voter identity and enrollment details wrap instead of truncating', str_contains($studentCellCss, 'white-space: normal') && str_contains($studentCellCss, 'overflow-wrap: anywhere') && str_contains(cssRule($styles, '#appShell .name-cell .nm'), 'overflow: visible') && str_contains(cssRule($styles, '#appShell .name-cell .nm'), 'text-overflow: clip') && str_contains(cssRule($styles, '#appShell .name-cell .sub'), 'overflow: visible') && str_contains(cssRule($styles, '#appShell .name-cell .sub'), 'text-overflow: clip'));

preg_match('/#appShell \.table-scroll\s*\{([^}]*)\}/', $styles, $tableScrollRule);
$tableScrollCss = $tableScrollRule[1] ?? '';
assertContract('wide results tables scroll without expanding the viewport', str_contains($tableScrollCss, 'position: relative') && str_contains($tableScrollCss, 'overflow-x: auto'));

$mobileRulesStart = strpos($styles, '@media (max-width: 720px)');
$mobileRulesEnd = strpos($styles, '@media (max-width: 460px)', $mobileRulesStart);
$mobileRules = substr($styles, $mobileRulesStart, $mobileRulesEnd - $mobileRulesStart);
preg_match('/#appShell table\.students-table,\s*#appShell table\.students-table tbody\s*\{([^}]*)\}/', $mobileRules, $mobileStudentTableRule);
$mobileStudentTableCss = $mobileStudentTableRule[1] ?? '';
assertContract('mobile voter records reset the desktop table minimum width', str_contains($mobileStudentTableCss, 'min-width: 0') && str_contains($mobileStudentTableCss, 'width: 100%'));
preg_match('/#appShell table\.students-table td,\s*#appShell table\.students-table td:first-child\s*\{([^}]*)\}/', $mobileRules, $mobileStudentCellRule);
$mobileStudentCellCss = $mobileStudentCellRule[1] ?? '';
assertContract('mobile student cells restore visible wrapping', str_contains($mobileStudentCellCss, 'white-space: normal') && str_contains($mobileStudentCellCss, 'overflow: visible') && str_contains($mobileStudentCellCss, 'text-overflow: clip'));
assertContract('mobile student filters keep the school-year control in the two-column grid', str_contains($mobileRules, '#appShell .roster-filter-school-year') && preg_match('/#appShell \.roster-filter-school-year[\s\S]*?grid-column:\s*span 1;/', $mobileRules) === 1);
$mobileStudentFacultyCss = cssRule($mobileRules, '#appShell table.students-table td:nth-child(4)');
assertContract('mobile faculty values wrap instead of retaining desktop ellipsis', str_contains($mobileStudentFacultyCss, 'white-space: normal') && str_contains($mobileStudentFacultyCss, 'overflow: visible') && str_contains($mobileStudentFacultyCss, 'text-overflow: clip'));
$narrowMobileRulesStart = strpos($styles, '@media (max-width: 460px)');
$narrowMobileRulesEnd = strpos($styles, '@media (max-width: 900px)', $narrowMobileRulesStart);
$narrowMobileRules = substr($styles, $narrowMobileRulesStart, $narrowMobileRulesEnd - $narrowMobileRulesStart);
assertContract('narrow mobile voter records use one column to preserve full status labels', str_contains(cssRule($narrowMobileRules, '#appShell table.students-table tr'), 'grid-template-columns: minmax(0, 1fr)'));

assertContract('archive-specific styling is removed', !str_contains($styles, '.archive-record') && !str_contains($styles, '.archive-sort'));

preg_match('/height:\s*(\d+)px/', cssRule($styles, '#appShell .chart-box'), $chartHeight);
preg_match('/height:\s*(\d+)px/', cssRule($styles, '#appShell .chart-box.tall'), $tallChartHeight);
assertContract('overview charts are enlarged for readable comparisons', (int) ($chartHeight[1] ?? 0) >= 300 && (int) ($tallChartHeight[1] ?? 0) >= 380);
preg_match('/#appShell \.chart-box\s*\{\s*height:\s*(\d+)px;/', substr($styles, strpos($styles, '@media (max-width: 768px)')), $mobileChartHeight);
assertContract('mobile charts retain a useful reading height', (int) ($mobileChartHeight[1] ?? 0) >= 260);
assertContract('empty chart cards release their fixed reading height', str_contains(functionSource($source, 'chartShowEmpty'), "classList.add('is-empty')") && str_contains(cssRule($styles, '#appShell .chart-box.is-empty'), 'height: auto'));
preg_match('/margin-bottom:\s*(\d+)px;/', cssRule($styles, '#appShell .results-chart-grid'), $resultsChartGap);
assertContract('results charts leave a visible gap before the register border', (int) ($resultsChartGap[1] ?? 0) >= 16);
assertContract('overview keeps its base two-column metric grid', str_contains(cssRule($styles, '#appShell .overview-metrics'), 'grid-template-columns: repeat(2, minmax(0, 1fr))') && !str_contains($styles, '.chart-with-values') && !str_contains($styles, '.chart-value-list'));
assertContract('elections panel has no register chart markup or styling', !str_contains($source, 'electionRegisterChart') && !str_contains($styles, '.election-register-chart') && !str_contains($styles, '.status-summary-row'));

$resultsOverview = functionSource($source, 'renderOverviewView');
assertContract('results overview restores four summary metric cards', substr_count($resultsOverview, 'metricCard(') === 4 && str_contains($resultsOverview, 'totalWithVotes') && str_contains($resultsOverview, 'Contests tracked') && str_contains($resultsOverview, 'Ballot positions') && str_contains($resultsOverview, 'Ballots recorded') && str_contains($resultsOverview, 'Highest turnout'));
assertContract(
    'results overview renders real chart canvases',
    str_contains($resultsOverview, 'id="resultsTurnoutChart"')
        && str_contains($resultsOverview, 'id="resultsBallotsChart"')
        && str_contains($resultsOverview, 'renderResultsCharts(details)')
);
assertContract(
    'chart library failure does not hide the results register',
    !str_contains($resultsOverview, 'if (!chartLibReady())')
        && str_contains(functionSource($source, 'renderResultsCharts'), 'chartLibReady()')
);
assertContract('results charts expose accessible data equivalents', str_contains($resultsOverview, 'aria-describedby="resultsTurnoutData"') && str_contains($resultsOverview, 'aria-describedby="resultsBallotsData"') && str_contains($resultsOverview, 'id="resultsTurnoutData"') && str_contains($resultsOverview, 'id="resultsBallotsData"') && str_contains($resultsOverview, 'resultsTurnoutSeries(details)') && str_contains($resultsOverview, 'resultsBallotSeries(details)'));
assertContract('results status table scroll region is named and keyboard focusable', str_contains($resultsOverview, '<h3 id="resultsStatusHeading">Contest-by-contest turnout</h3>') && str_contains($resultsOverview, 'role="region" aria-labelledby="resultsStatusHeading" tabindex="0"'));
$resultsTabBar = functionSource($source, 'resultsTabBar');
assertContract('Results view controls expose pressed state and stable focus targets', substr_count($resultsTabBar, 'aria-pressed=') === 3 && str_contains($resultsTabBar, 'id="resultsOverviewView"') && str_contains($resultsTabBar, 'id="resultsDetailView"') && str_contains($resultsTabBar, 'id="resultsReportsView"') && substr_count($resultsTabBar, 'changeResultsView(') === 3);
assertContract('theme changes rebuild Results charts with current colors', str_contains(functionSource($source, 'setTheme'), 'updateResultsChartsTheme()') && str_contains(functionSource($source, 'updateResultsChartsTheme'), 'destroyResultsCharts()') && str_contains(functionSource($source, 'updateResultsChartsTheme'), 'renderResultsCharts('));
$reducedMotionStart = strpos($styles, '@media (prefers-reduced-motion: reduce)');
$reducedMotionCss = $reducedMotionStart !== false ? substr($styles, $reducedMotionStart) : '';
assertContract('reduced motion also disables progress bars and loading shimmer', str_contains($reducedMotionCss, '.progress-bar-fill') && str_contains($reducedMotionCss, '.skeleton'));
$resultsStatusStart = strpos($resultsOverview, '<h3 id="resultsStatusHeading">Contest-by-contest turnout</h3>');
$resultsStatusEnd = strpos($resultsOverview, '</table>', $resultsStatusStart);
$resultsStatusTable = $resultsStatusStart !== false && $resultsStatusEnd !== false ? substr($resultsOverview, $resultsStatusStart, $resultsStatusEnd - $resultsStatusStart) : '';
assertContract('results register restores ballots and turnout columns beside the charts', str_contains(functionSource($source, 'resultsTurnoutSeries'), 'resultTurnoutPercent(detail)') && !str_contains($source, 'electionAnalyticsChartsHtml') && str_contains($resultsStatusTable, '<th scope="col" class="num">Ballots</th>') && str_contains($resultsStatusTable, '<th scope="col">Turnout</th>') && str_contains($resultsStatusTable, '<h3 id="resultsStatusHeading">Contest-by-contest turnout</h3>'));
$reportPreview = functionSource($source, 'renderReportPreview');
assertContract('report section checkboxes have stable focus targets', str_contains($reportPreview, 'id="reportSection${index}"'));
assertContract('admin dark report preview labels use readable emerald', str_contains(cssRule($styles, 'html[data-theme="dark"] #appShell .report-preview-label'), 'color: var(--brand-green-accent);'));

$resultsOptions = functionSource($source, 'resultsSchoolYearOptions');
$resultsPicker = functionSource($source, 'resultsSchoolYearPicker');
$resultsFilter = functionSource($source, 'filterResultsElections');
$resultsDetail = functionSource($source, 'renderDetailView');
assertContract('election detail restores turnout, positions, and candidate-vote metric cards', substr_count($resultsDetail, 'metricCard(') === 3 && str_contains($resultsDetail, "label:'Turnout'") && str_contains($resultsDetail, "label:'Positions'") && str_contains($resultsDetail, "label:'Candidate votes'") && !str_contains($resultsDetail, 'Vote records') && !str_contains($resultsDetail, 'electionAnalyticsChartsHtml') && !str_contains($resultsDetail, 'electionPositionChart_'));
$resultsReports = functionSource($source, 'renderReportsView');
$reportGenerate = functionSource($source, 'generateReport');
assertContract('reports expose a persistent live status and busy preview region', str_contains($resultsReports, 'id="resultsStatus"') && str_contains($resultsReports, 'role="status"') && str_contains($resultsReports, 'aria-live="polite"') && str_contains($resultsReports, 'aria-busy="false"') && str_contains($reportGenerate, "setAttribute('aria-busy', 'true')") && str_contains($reportGenerate, "setAttribute('aria-busy', 'false')") && str_contains($reportGenerate, 'setResultsStatus('));
assertContract('results use one concrete school-year state', str_contains($source, 'let resultsSchoolYearId = null;') && !str_contains($source, 'reportTargetSchoolYearId'));
assertContract('results year options never offer all school years', str_contains($resultsOptions, 'schoolYearOptions') && !str_contains($resultsOptions, 'All school years') && !str_contains($resultsOptions, 'value="all"'));
assertContract('results picker follows the election register pattern', str_contains($resultsPicker, 'id="resultsSchoolYearFilter"') && str_contains($resultsPicker, 'changeResultsSchoolYear(this.value)') && str_contains($resultsPicker, 'register-tools'));
assertContract('results filtering keeps one normalized school-year id', str_contains($resultsFilter, 'String(e.target_school_year_id) === String(schoolYearId)') && !str_contains($resultsFilter, "=== 'all'"));
assertContract('results overview scopes elections before building charts and summaries', str_contains($resultsOverview, 'filterResultsElections(allElections, resultsSchoolYearId)') && strpos($resultsOverview, 'filterResultsElections(allElections, resultsSchoolYearId)') < strpos($resultsOverview, "e.status !== 'draft'") && str_contains($resultsOverview, 'renderResultsCharts(details)'));
assertContract('election detail uses the shared results year filter', str_contains($resultsDetail, 'filterResultsElections(allElections, resultsSchoolYearId)') && str_contains($resultsDetail, 'resultsSchoolYearPicker(allElections)'));
assertContract('focused election detail follows the election school year', str_contains($resultsDetail, 'resultsSchoolYearId = String(focusedElection.target_school_year_id)'));
assertContract('reports share the results year filter and picker', str_contains($resultsReports, 'filterResultsElections(allElections, resultsSchoolYearId)') && str_contains($resultsReports, 'resultsSchoolYearPicker(allElections)') && !str_contains($resultsReports, 'reportSchoolYear'));
assertContract('report generation uses the shared results year filter', str_contains($reportGenerate, 'filterResultsElections(allElections, resultsSchoolYearId)') && !str_contains($reportGenerate, 'reportTargetSchoolYearId'));
assertContract('election register keeps its separate all-years option', str_contains(functionSource($source, 'electionSchoolYearOptions'), 'All school years'));

$dashboard = functionSource($source, 'renderDashboard');
assertContract('overview removes shortcuts duplicated by top navigation', !str_contains($dashboard, 'quickCreateElection()') && !str_contains($dashboard, "showPanel('students')") && !str_contains($dashboard, "showPanel('results')") && !str_contains($dashboard, "showPanel('election')") && !str_contains($dashboard, "showPanel('logs')"));

$requiredPanelStyles = [
    'roster tools' => '.roster-tools',
    'student record snapshot' => '.record-snapshot',
    'election day setup' => '.election-setup',
    'setup organizations' => '.setup-organization',
    'results workspace' => '.results-workspace',
    'result records' => '.election-result-record',
    'report controls' => '.report-controls',
    'report document' => '.report-document',
    'settings subsections' => '.settings-subsection',
    'faculty records' => '.faculty-record',
    'activity day groups' => '.log-day-group',
    'candidate headings' => '.candidate-block-heading'
];
foreach ($requiredPanelStyles as $name => $selector) {
    assertContract("admin styles {$name}", str_contains($styles, $selector));
}

$resultsWorkspaceRule = cssRule($styles, '#appShell .results-workspace');
$resultsOnlyChildRule = cssRule($styles, '#appShell .results-workspace > :only-child');
assertContract('flag-free results register spans the full workspace width', str_contains($resultsOnlyChildRule, 'grid-column: 1 / -1'));
assertContract('results keep the review column when flags exist', str_contains($resultsWorkspaceRule, 'grid-template-columns: minmax(0, 1fr) minmax(255px, 0.34fr)'));

$darkThemeRule = cssRule($styles, 'html[data-theme="dark"]');
$adminRootRule = cssRule($styles, ':root');
$darkPalette = [
    '--admin-sidebar-bg' => '#112a1e',
    '--bg' => '#111315',
    '--surface' => '#181b1e',
    '--surface-2' => '#1f2327',
    '--surface-3' => '#272b30',
    '--surface-hover' => '#202428',
    '--input-bg' => '#181b1e',
    '--ink' => '#f4f4f5',
    '--muted' => '#9ca3af',
    '--line' => '#272b30',
    '--line-strong' => '#343a40',
    '--border-soft' => '#202428',
    '--brand-green-primary' => '#1f7a4c',
    '--brand-green-hover' => '#26915b',
    '--brand-green-card' => '#143826',
    '--brand-green-accent' => '#2ea062',
    '--accent-dark' => '#2ea062',
    '--accent-soft' => '#202428',
    '--on-accent' => '#ffffff',
    '--success' => '#2ea062',
    '--metric-card-bg' => '#143826',
    '--metric-card-border' => '#23593e',
    '--metric-card-text' => '#ffffff',
    '--metric-card-muted' => '#b8d4c5',
    '--metric-card-track' => '#0d261a',
    '--metric-card-fill' => '#2ea062',
];
foreach ($darkPalette as $token => $value) {
    assertContract("admin dark palette defines {$token} as {$value}", str_contains($darkThemeRule, "{$token}: {$value};"));
}
assertContract('admin defines a distinct metric-card muted label token', str_contains($adminRootRule, '--metric-card-muted:'));
assertContract('admin dark metric cards restore rich emerald surfaces and readable text', str_contains(cssRule($styles, '#appShell .metric-card'), 'border: 1px solid var(--metric-card-border);') && str_contains(cssRule($styles, '#appShell .metric-card'), 'background: var(--metric-card-bg);'));
assertContract('admin metric values stay crisp while labels and details use muted text', str_contains(cssRule($styles, '#appShell .metric-card h3'), 'color: var(--metric-card-muted);') && str_contains(cssRule($styles, '#appShell .metric-card-detail'), 'color: var(--metric-card-muted);') && str_contains(cssRule($styles, '#appShell .metric-card-foot span'), 'color: var(--metric-card-muted);') && str_contains(cssRule($styles, '#appShell .metric-card-value'), 'color: var(--metric-card-text);') && str_contains(cssRule($styles, '#appShell .metric-card-foot strong'), 'color: var(--metric-card-text);'));
assertContract('admin metric progress uses a restrained emerald fill', str_contains(cssRule($styles, '#appShell .metric-card-meter > span'), 'background: var(--metric-card-fill);'));
$summaryKpiRule = cssRule($styles, '#appShell :is(.overview-metrics, .roster-summary, .results-ledger)');
assertContract('top KPI summaries lock the light emerald palette in both themes', str_contains($summaryKpiRule, '--metric-card-bg: #15803d;') && str_contains($summaryKpiRule, '--metric-card-border: rgba(255, 255, 255, 0.28);') && str_contains($summaryKpiRule, '--metric-card-text: #ffffff;') && str_contains($summaryKpiRule, '--metric-card-muted: #dcfce7;'));
assertContract('top KPI summaries keep the yellow fill and dark-green track in both themes', str_contains($summaryKpiRule, '--metric-card-fill: #facc15;') && str_contains($summaryKpiRule, '--metric-card-track: rgba(0, 0, 0, 0.25);'));
assertContract('top KPI summary labels stay white while subtext stays light green', str_contains(cssRule($styles, '#appShell :is(.overview-metrics, .roster-summary, .results-ledger) .metric-card h3'), 'color: var(--metric-card-text);'));
$fieldFocusSelector = '#appShell :is(input:not([type="checkbox"]):not([type="radio"]), select, textarea):focus';
$fieldFocusRule = cssRule($styles, $fieldFocusSelector);
$darkFieldFocusRule = cssRule($styles, "html[data-theme=\"dark\"] {$fieldFocusSelector}");
assertContract('admin text fields replace neon focus glow with a subtle border', str_contains($fieldFocusRule, 'border-color: #3a424a;') && str_contains($fieldFocusRule, 'outline: none;') && str_contains($fieldFocusRule, 'box-shadow: none;'));
assertContract('admin dark text fields use a muted emerald focus border without glow', str_contains($darkFieldFocusRule, 'border-color: #2d7a53;') && str_contains($darkFieldFocusRule, 'outline: none;') && str_contains($darkFieldFocusRule, 'box-shadow: none;'));
$facultyNameEditRule = cssRule($styles, '#appShell .faculty-record.is-editing .name-field');
$darkFacultyNameEditRule = cssRule($styles, 'html[data-theme="dark"] #appShell .faculty-record.is-editing .name-field');
assertContract('editing faculty name fields use a subtle neutral border without glow', str_contains($facultyNameEditRule, 'border-color: #3a424a;') && str_contains($facultyNameEditRule, 'box-shadow: none;'));
assertContract('dark editing faculty name fields keep the muted emerald border', str_contains($darkFacultyNameEditRule, 'border-color: #2d7a53;'));
assertContract('admin primary buttons use the rich emerald palette with white labels', str_contains(cssRule($styles, '#appShell .btn-primary'), 'background: var(--brand-green-primary);') && str_contains(cssRule($styles, '#appShell .btn-primary'), 'color: var(--on-accent);') && str_contains(cssRule($styles, '#appShell .btn-primary:hover'), 'background: var(--brand-green-hover);'));
assertContract('admin turnout bars use the shared muted emerald accent', str_contains(cssRule($styles, '#appShell .progress-bar-fill'), 'background: var(--brand-green-accent);'));
assertContract('admin dark chart typography and tooltips use the neutral slate palette', str_contains(functionSource($source, 'chartTheme'), "text: dark ? '#9ca3af'") && str_contains(functionSource($source, 'chartTheme'), "grid: dark ? 'rgba(156,163,175,.16)'") && str_contains(functionSource($source, 'chartTheme'), "tooltipBg: dark ? '#181b1e'") && str_contains(functionSource($source, 'chartTheme'), "dark ? '#2ea062'"));
assertContract('admin dark chart fallback primary uses rich emerald', str_contains(functionSource($source, 'chartTheme'), "primary: primary || (dark ? '#1f7a4c' : '#15803d')"));
assertContract('admin active access status uses the muted emerald success color', str_contains($source, '[data-theme="dark"] .status-pill.active{color:var(--success);background:var(--success-soft);}'));
assertContract('admin dark loading and invalid-field surfaces remain neutral slate', str_contains($source, '[data-theme="dark"] .skeleton{background:linear-gradient(90deg,#181b1e 25%,#202428 37%,#181b1e 63%);') && str_contains($source, '[data-theme="dark"] .field-invalid{border-color:#f87171 !important;background:#202428;}'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} admin UI contract assertion(s) failed\n");
    exit(1);
}

echo "PASS: admin workspace structural contracts are intact\n";
