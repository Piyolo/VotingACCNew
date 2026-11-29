<?php

$root = dirname(__DIR__);
$admin = file_get_contents($root . '/assets/admin-overrides.css');
$student = file_get_contents($root . '/assets/student.css');
$public = file_get_contents($root . '/assets/public.css');
$guide = file_get_contents($root . '/guide/assets/tour.css');
$auth = file_get_contents($root . '/assets/auth.css');
$legacyStudent = file_get_contents($root . '/assets/dashboard-app.css');
$resultsPage = file_get_contents($root . '/public/results.php');
$landing = file_get_contents($root . '/public/landingpage.php');
$notFound = file_get_contents($root . '/public/404.php');
$register = file_get_contents($root . '/student/register.php');
$changePassword = file_get_contents($root . '/student/change-password.php');
$failures = 0;

function assertSimplified(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

function simplifiedRule(string $css, string $selector): string
{
    $css = preg_replace('/\s+/', ' ', $css);
    $pattern = '/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/s';
    return preg_match($pattern, $css, $matches) ? ($matches[1] ?? '') : '';
}

function simplifiedRules(string $css, string $selector): array
{
    $css = preg_replace('/\s+/', ' ', $css);
    $pattern = '/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/s';
    if (!preg_match_all($pattern, $css, $matches)) {
        return [];
    }
    return array_map(static fn(string $rule): string => preg_replace('/\s*:\s*/', ': ', trim($rule)), $matches[1]);
}

function simplifiedRuleValues(string $rule, string $property): array
{
    preg_match_all('/' . preg_quote($property, '/') . '\s*:\s*([^;]+)/', $rule, $matches);
    return array_map('trim', $matches[1]);
}

function assertNeutralCard(string $name, string $css, string $selector, string $surface = 'var(--surface)'): void
{
    $rule = implode(' ', simplifiedRules($css, $selector));
    $surfaceOk = in_array($surface, ['var(--surface)', 'var(--card)', '#fff'], true)
        ? str_contains($rule, "background: {$surface}")
        : false;
    $borderOk = str_contains($rule, 'border: 1px solid var(--line)') || str_contains($rule, 'border: 1px solid var(--border)');
    $shadowOk = in_array('none', simplifiedRuleValues($rule, 'box-shadow'), true);
    $plainOk = !preg_match('/cursor:\s*pointer/', $rule)
        && !array_filter(simplifiedRuleValues($rule, 'transform'), static fn(string $value): bool => $value !== 'none')
        && !preg_match('/background:\s*var\(--(?:accent|success|warning|danger|navy)/', $rule)
        && !preg_match('/border(?:-(?:top|left|right|bottom))?:[^;]*var\(--(?:accent|success|warning|danger|highlight|navy)/', $rule);
    $hoverOk = !preg_match('/' . preg_quote($selector, '/') . '\s*:(?:hover|active|focus)(?=\s*[,{:])/', preg_replace('/\s+/', ' ', $css));
    assertSimplified($name, $surfaceOk && $borderOk && $shadowOk && $plainOk && $hoverOk);
}

function assertNeutralVariant(string $name, string $css, string $selector): void
{
    $rule = implode(' ', simplifiedRules($css, $selector));
    assertSimplified($name, !preg_match('/background:\s*(?:var\(--(?:accent|success|warning|danger|navy)[^)]*\)|color-mix\([^)]*var\(--(?:accent|success|warning|danger)[^)]*\)|#fffbe9)/', $rule)
        && !preg_match('/border(?:-(?:top|left|right|bottom))?(?:-color)?:[^;]*(?:var\(--(?:accent|success|warning|danger|highlight|navy)|#fffbe9)/', $rule)
        && !preg_match('/cursor:\s*pointer/', $rule)
        && !array_filter(simplifiedRuleValues($rule, 'transform'), static fn(string $value): bool => $value !== 'none')
        && !array_filter(simplifiedRuleValues($rule, 'box-shadow'), static fn(string $value): bool => $value !== 'none')
        && !array_filter(simplifiedRuleValues($rule, 'opacity'), static fn(string $value): bool => (float) $value < 1));
}

function assertMutedBadge(string $name, string $css, string $selector, string $surface = 'var(--surface-2)'): void
{
    $rule = implode(' ', simplifiedRules($css, $selector));
    assertSimplified($name, str_contains($rule, "background: {$surface}") && str_contains($rule, 'color: var(--muted)')
        && !preg_match('/background:\s*var\(--(?:accent|success|warning|danger)/', $rule)
        && !preg_match('/color:\s*var\(--(?:accent|success|warning|danger)/', $rule));
}

function assertPlainRule(string $name, string $css, string $selector): void
{
    $rule = simplifiedRule($css, $selector);
    assertSimplified($name, str_contains($rule, 'padding: 0') && str_contains($rule, 'border: 0') && str_contains($rule, 'background: transparent') && str_contains($rule, 'box-shadow: none') && str_contains($rule, 'text-transform: none'));
}

$studentModal = simplifiedRule($student, '.ballot-modal-card, .modal-box, .cand-modal');
assertSimplified('student ballot and candidate dialogs have no drop shadow', str_contains($studentModal, 'box-shadow: none'));

$legacyElectionCard = simplifiedRule($legacyStudent, '.election-card');
assertSimplified('legacy student election cards have no shadow or status border', !str_contains($legacyElectionCard, 'box-shadow:') && !preg_match('/border-top\s*:/', $legacyElectionCard));
assertSimplified('legacy student election cards have no hover or status-selected treatment', !preg_match('/\.election-card\s*:(?:hover|active|focus)[^{]*\{/', $legacyStudent)
    && !preg_match('/\.election-card\.status-(?:ongoing|paused|scheduled|closed)\s*\{[^}]*border-top-color\s*:/s', $legacyStudent));
$legacyCandidateCard = simplifiedRule($legacyStudent, '.cand-card');
assertSimplified('legacy student candidate cards have no lift or shadow', !str_contains($legacyCandidateCard, 'box-shadow:') && !preg_match('/\.cand-card\s*:(?:hover|active|focus)[^{]*\{/', $legacyStudent));

$paletteModal = simplifiedRule($guide, '.palette-card');
$welcomeModal = simplifiedRule($guide, '.welcome-card');
assertSimplified('guide dialogs have no drop shadow', str_contains($paletteModal, 'box-shadow: none') && str_contains($welcomeModal, 'box-shadow: none'));

$studentLabels = simplifiedRule($student, ':is(.status-large, .header-status, .school-year-pill, .remaining-time, .cand-modal-party, .results-live, .cand-position-note, .ballot-step-eyebrow, .ballot-select-count, .election-group-header .label, .election-group-header .count, .section-kicker, .micro-label)');
assertSimplified('student informational labels use plain text', str_contains($studentLabels, 'padding: 0') && str_contains($studentLabels, 'border: 0') && str_contains($studentLabels, 'background: transparent') && str_contains($studentLabels, 'box-shadow: none') && str_contains($studentLabels, 'text-transform: none'));
assertSimplified('student status dots are removed', str_contains($student, ':is(.status-dot, .header-status-dot)') && str_contains(preg_replace('/\s+/', ' ', $student), '.election-group-header .dot, .results-live .live-dot'));
foreach (['.status-large.closed', '.status-large.paused', '.status-large.scheduled'] as $selector) {
    $rule = simplifiedRule($student, $selector);
    assertSimplified("student {$selector} keeps only semantic text color", !str_contains($rule, 'background:') && !str_contains($rule, 'border'));
}

$publicLabels = simplifiedRule($public, ':is(.elec-status, .status, .live-chip, .sy-tag, .lead-badge, .stub .eyebrow, .hero .eyebrow, .bs-eyebrow)');
assertSimplified('public informational labels use plain text', str_contains($publicLabels, 'padding: 0') && str_contains($publicLabels, 'border: 0') && str_contains($publicLabels, 'background: transparent') && str_contains($publicLabels, 'box-shadow: none') && str_contains($publicLabels, 'text-transform: none'));
assertSimplified('public status dots are removed', str_contains($public, ':is(.elec-status .d, .status .dot)') && str_contains(preg_replace('/\s+/', ' ', $public), '.stub .eyebrow::before, .hero .eyebrow::before'));
foreach (['.elec-status.ongoing, .status.ongoing', '.elec-status.scheduled, .status.scheduled', '.elec-status.paused, .status.paused', '.elec-status.closed, .status.closed'] as $selector) {
    $rule = simplifiedRule($public, $selector);
    assertSimplified("public {$selector} keeps only semantic text color", !str_contains($rule, 'background:') && !str_contains($rule, 'border'));
}

assertPlainRule('admin informational labels use plain text', $admin, '#appShell :is(.status-large, .status-pill, .sy-badge, .session-indicator, .ov-flag, .you-badge, .flag-code, .remaining-time)');
foreach (['#appShell .status-large.closed', '#appShell .status-large.paused', '#appShell .status-large.scheduled, #appShell .status-large.active', '#appShell .status-pill.not-voted', '#appShell .status-pill.active, #appShell .status-pill.scheduled', '#appShell .status-pill.unregistered, #appShell .status-pill.normal, #appShell .status-pill.draft'] as $selector) {
    $rule = simplifiedRule($admin, $selector);
    assertSimplified("admin {$selector} keeps only semantic text color", !str_contains($rule, 'background:') && !str_contains($rule, 'border'));
}
assertSimplified('admin eyebrow labels use normal case', str_contains(simplifiedRule($admin, '#appShell .eyebrow'), 'text-transform: none'));
assertSimplified('admin leader badges are not reset by the plain informational-label rule', !preg_match('/#appShell\s+:is\([^)]*\bleader-badge\b[^)]*\)\s*\{[^}]*background:\s*transparent/s', $admin));
$studentStatusPill = simplifiedRule($admin, '#appShell .students-table .status-pill');
assertSimplified('admin table status labels use compact pill badges', str_contains($studentStatusPill, 'display: inline-block') && str_contains($studentStatusPill, 'padding: 10px 2.5px') && str_contains($studentStatusPill, 'border-radius: 999px') && str_contains($studentStatusPill, 'font-size: 12px') && str_contains($studentStatusPill, 'white-space: nowrap') && str_contains($studentStatusPill, 'box-sizing: border-box') && str_contains($studentStatusPill, 'max-width: 100%') && str_contains($studentStatusPill, 'overflow: hidden') && str_contains($studentStatusPill, 'text-overflow: ellipsis'));

assertSimplified('guide inspector drawer has no drop shadow', str_contains(simplifiedRule($guide, '.drawer'), 'box-shadow: none'));
assertPlainRule('guide role labels use plain text', $guide, '.role-pill');
assertPlainRule('guide API access labels use plain text', $guide, '.api-auth');
assertSimplified('guide eyebrow labels use normal case', str_contains(simplifiedRule($guide, '.eyebrow'), 'text-transform: none'));

assertSimplified('authentication school-year labels use normal case', str_contains(simplifiedRule($auth, '.auto-year-label'), 'text-transform: none') && str_contains(simplifiedRule($auth, '.gate-card .eyebrow'), 'text-transform: none'));
assertSimplified('registration school-year labels use normal case', str_contains($register, '../assets/auth.css') && str_contains(simplifiedRule($auth, '.auto-year-label'), 'text-transform: none'));
assertSimplified('password page eyebrow uses normal case', str_contains(simplifiedRule($changePassword, '.eyebrow'), 'text-transform: none'));
assertSimplified('landing hero and ballot labels are plain in source', !str_contains($landing, '.eyebrow::before') && !str_contains(simplifiedRule($landing, '.eyebrow'), 'text-transform:uppercase') && !str_contains(simplifiedRule($landing, '.bs-eyebrow'), 'text-transform:uppercase'));
assertSimplified('not-found notice has no decorative dot or pill', !str_contains($notFound, '.eyebrow::before') && !str_contains(simplifiedRule($notFound, '.eyebrow'), 'border-radius:999px'));

$adminCards = [
    '.card', '.overview-participation', '.empty-ledger', '.setup-banner',
    '.register-tools', '.election-card', '.record-schedule.schedule-box', '.setup-organizations',
    '.election-clone-options label', '.setup-organization', '.setup-footer', '.setup-scope-lock',
    '.wizard-shell', '.chart-card', '.settings-card', '.report-preview', '.throttle-card', '.publication-row',
];
foreach ($adminCards as $selector) {
    assertNeutralCard("admin {$selector} is a neutral read-only surface", $admin, "#appShell {$selector}");
}

$publicCards = ['.elec-card', '.elec', '.turnout', '.cand-row', '.empty-card', '.elec-empty'];
foreach ($publicCards as $selector) {
    assertNeutralCard("public {$selector} is a neutral read-only surface", $public, $selector);
}

assertSimplified('public results inline winner and tie rows do not override neutral cards', simplifiedRule($resultsPage, '.cand-row.is-winner') === '' && simplifiedRule($resultsPage, '.cand-row.is-cutoff-tie') === '');
assertSimplified('public results inline winner badges and avatars do not restore selected treatment', !preg_match('/\.cand-row\.is-winner\s+\.(?:rank|avatar|lead-badge)\s*\{/', $resultsPage)
    && !preg_match('/\.cand-row\.is-cutoff-tie\s+\.lead-badge\s*\{/', $resultsPage));
foreach (['.cand-row.is-winner .name', '.cand-row.is-winner .count'] as $selector) {
    $rule = simplifiedRule($resultsPage, $selector);
    assertSimplified("public results {$selector} keeps only typography", $rule !== '' && !preg_match('/color\s*:/', $rule));
}
assertSimplified('public results inline avatars have no decorative ring shadow', !str_contains(simplifiedRule($resultsPage, '.avatar'), 'box-shadow:'));

$studentCards = [
    '.stat-box', '.candidate-card', '.position-block, .results-block', '.chart-card, .stat-tile',
    '.election-card', '.ec-voted-banner', '.cand-card', '.ballot-election-heading',
    '.ballot-status-card', '.empty-ledger', '.cand-no-results', '.vote-hero', '.ec-status-neutral',
];
foreach ($studentCards as $selector) {
    assertNeutralCard("student {$selector} is a neutral read-only surface", $student, $selector, 'var(--card)');
}
assertNeutralCard('student results blocks keep their neutral surface in the results layout', $student, '.results-block', 'var(--card)');

$authCards = ['.card', '.gate-card', '.activation-progress span', '.official-record', '.auto-year-value', '.student-summary'];
foreach ($authCards as $selector) {
    assertNeutralCard("authentication {$selector} is a neutral read-only surface", $auth, $selector);
}

assertNeutralCard('guide static card family is neutral and flat', $guide, '.system-hero, .flow-card, .db-detail, .quality-card', '#fff');
foreach (['.system-card', '.system-list li', '.repo-list', '.arch-edges li', '.flow-step', '.flow-defense', '.db-meta li', '.glossary-item', '.drawer-list li', '.command-row', '.defense-quote', '.system-view', '.step-bar'] as $selector) {
    assertNeutralCard("guide {$selector} is a neutral read-only surface", $guide, $selector, '#fff');
}
assertSimplified('guide drawer footer uses the neutral surface', str_contains(implode(' ', simplifiedRules($guide, '.drawer-foot')), 'background: #fff'));

foreach ([
    '#appShell .setup-organization.configured',
    '#appShell .setup-organization.blocked',
    '#appShell .status-tie',
    '#appShell .result-row.is-winner',
    '#appShell .result-row.is-cutoff-tie',
    '#appShell .result-row.is-winner .leader-badge, #appShell .result-row.is-cutoff-tie .leader-badge',
    '.elec-card:hover',
    '.cand-row.is-winner',
    '.cand-row.is-winner .rank',
    '.cand-row.is-winner .avatar',
    '.election-card:hover',
    '.election-card.status-ongoing',
    '.election-card.status-paused',
    '.election-card.status-scheduled',
    '.election-card.status-closed',
    '.vote-hero.is-voted, .vote-hero.is-empty',
    '.cand-card:hover',
    '.cand-card:hover .cand-card-photo img',
    '.result-row.is-winner',
    '.result-row.is-cutoff-tie',
    '.activation-progress .current',
] as $selector) {
    $variantCss = str_starts_with($selector, '.elec') || str_starts_with($selector, '.cand-row')
        ? $public
        : (str_starts_with($selector, '.activation')
            ? $auth
            : (str_starts_with($selector, '#appShell') ? $admin : $student));
    assertNeutralVariant("display-only {$selector} has no selected treatment", $variantCss, $selector);
}

$studentRowHover = simplifiedRule($admin, '#appShell table.students-table tr:hover td');
assertSimplified('admin student rows do not highlight on hover', !in_array('var(--surface-2)', simplifiedRuleValues($studentRowHover, 'background'), true));
assertSimplified('admin election records do not add a selected left border', !str_contains(implode(' ', simplifiedRules($admin, '#appShell .election-card.election-record')), 'border-left'));
assertSimplified('admin winner and tie rows do not gain selected padding', !str_contains(implode(' ', simplifiedRules($admin, '#appShell .result-row.is-winner')), 'padding-left') && !str_contains(implode(' ', simplifiedRules($admin, '#appShell .result-row.is-cutoff-tie')), 'padding-left'));
foreach (['.result-row.is-winner', '.result-row.is-cutoff-tie'] as $selector) {
    $rules = simplifiedRules($student, $selector);
    assertSimplified("student {$selector} does not gain selected padding", !array_filter($rules, static fn(string $rule): bool => (bool) preg_match('/padding(?:-(?:left|right))?\s*:/', $rule)));
}
assertSimplified('wizard current step uses typography rather than accent selection', str_contains(implode(' ', simplifiedRules($admin, '#appShell .wizard-step.active strong')), 'color: var(--ink)') && !str_contains(implode(' ', simplifiedRules($admin, '#appShell .wizard-step.active strong')), 'var(--accent'));

assertSimplified('admin metric cards omit numeric index badges', !str_contains($admin, '.metric-card-index'));
assertMutedBadge('public result rank badges are muted', $public, '.rank');
assertMutedBadge('candidate number badges are muted', $student, '.cand-card-number');
assertMutedBadge('candidate party badges are muted', $student, '.cand-card-party');
assertMutedBadge('student winner and tie badges are muted', $student, '.result-winner-badge, .result-tie-badge');
assertMutedBadge('guide system fact badges are muted', $guide, '.system-fact', 'var(--paper-2)');
assertMutedBadge('guide numbered flow badges are muted', $guide, '.flow-step::before', 'var(--paper-2)');
assertMutedBadge('guide informational chips are muted', $guide, '.chip', 'var(--paper-2)');
assertMutedBadge('guide HTTP method badges are muted', $guide, '.method-badge', 'var(--paper-2)');
assertMutedBadge('guide category badges are muted', $guide, '.category-badge', 'var(--paper-2)');
foreach (['.method-badge.is-post', '.category-badge.cat-ui', '.category-badge.cat-logic', '.category-badge.cat-data', '.category-badge.cat-security'] as $selector) {
    $rule = simplifiedRule($guide, $selector);
    assertSimplified("guide {$selector} does not restore a highlighted badge", $rule === '' || (str_contains($rule, 'background: var(--paper-2)') && str_contains($rule, 'color: var(--muted)')));
}
$dbSourceRule = implode(' ', simplifiedRules($guide, '.db-detail .db-source'));
assertSimplified('guide database source links have a neutral flat base', str_contains($dbSourceRule, 'background: #fff') && str_contains($dbSourceRule, 'color: var(--muted)') && in_array('none', simplifiedRuleValues($dbSourceRule, 'box-shadow'), true));

foreach (['.arch-node:hover', '.api-row:hover', '.security-card:hover', '.function-card:hover', '.db-source:hover', '.db-list button.is-active'] as $selector) {
    assertSimplified("guide control {$selector} keeps interaction without a shadow", !array_filter(simplifiedRuleValues(implode(' ', simplifiedRules($guide, $selector)), 'box-shadow'), static fn(string $value): bool => $value !== 'none'));
}
foreach (['#appShell .register-filter:hover', '#appShell .register-filter.selected', '#appShell .view-switch button:hover', '#appShell .pill-toggle button:hover'] as $selector) {
    assertSimplified("admin control {$selector} remains interactive", simplifiedRules($admin, $selector) !== []);
}
foreach (['.candidate-option:hover', '.cand-tab-btn:hover', '.ballot-candidate:hover', '.ballot-candidate.selected', '.cand-card-photo', '.cand-card-toggle'] as $selector) {
    assertSimplified("student control {$selector} remains interactive", simplifiedRules($student, $selector) !== []);
}
assertSimplified('public buttons remain interactive', simplifiedRules($public, 'body .btn-primary:hover') !== []);

if ($failures > 0) {
    fwrite(STDERR, "{$failures} UI simplification assertion(s) failed\n");
    exit(1);
}

echo "PASS: dialogs, informational labels, and display-only cards are visually simplified\n";
