<?php

$root = dirname(__DIR__);
$source = file_get_contents($root . '/admin/dashboard.php');
$css = file_get_contents($root . '/assets/admin-overrides.css');
$failures = 0;

function assertRedesign(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

function redesignRule(string $css, string $selector, int $occurrence = 0): string
{
    $css = preg_replace('/\s+/', ' ', $css);
    $pattern = '/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/s';
    return preg_match_all($pattern, $css, $matches) ? ($matches[1][$occurrence] ?? '') : '';
}

function contrastRatio(string $foreground, string $background): float
{
    $luminance = static function (string $hex): float {
        $channels = array_map(static fn(string $channel): float => hexdec($channel) / 255, str_split(ltrim($hex, '#'), 2));
        $channels = array_map(static fn(float $channel): float => $channel <= 0.04045
            ? $channel / 12.92
            : (($channel + 0.055) / 1.055) ** 2.4, $channels);
        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    };
    $light = max($luminance($foreground), $luminance($background));
    $dark = min($luminance($foreground), $luminance($background));
    return ($light + 0.05) / ($dark + 0.05);
}

$headerStart = strpos($source, '<header class="admin-topbar"');
$headerEnd = strpos($source, '</header>', $headerStart);
$header = substr($source, $headerStart, $headerEnd - $headerStart);

assertRedesign('admin header uses the accvote wordmark', str_contains($header, 'accvote') && !str_contains($header, 'Voting Administration'));
assertRedesign('admin dashboard shows the school logo', preg_match('/<img\b[^>]*src="\.\.\/assets\/logo\.png"[^>]*>/', $header) === 1 && str_contains($header, 'class="brand-mark"') && str_contains($header, 'alt="Aklan Catholic College logo"'));
foreach (['Overview', 'Elections', 'Students', 'Results & Reports', 'Logs & Activity', 'Settings'] as $label) {
    assertRedesign("admin navigation exposes {$label}", str_contains($header, '>' . $label . '</a>'));
}
foreach (['Operations desk', 'Election register', 'Voter roll', 'Results desk', 'Activity trail'] as $oldLabel) {
    assertRedesign("admin navigation removes {$oldLabel}", !str_contains($header, '>' . $oldLabel . '</a>'));
}
assertRedesign('theme switcher has a visible label', str_contains($header, 'theme-toggle-label') && str_contains($header, 'Dark mode'));
$normalizedCss = preg_replace('/\s+/', ' ', $css);
assertRedesign('theme switcher keeps a visible label on mobile', str_contains($header, 'theme-toggle-compact') && !str_contains($normalizedCss, '#sidebar .theme-switcher .ts-label { display: none; }'));
assertRedesign('admin header omits the redundant identity cluster', !str_contains($header, 'profile-section') && !str_contains($header, 'admin-account-label') && !str_contains($header, '$adminUsername'));
assertRedesign('theme and logout controls keep clear desktop spacing', str_contains(redesignRule($css, '#sidebar .admin-topbar-tools'), 'gap: 16px'));
assertRedesign('theme and logout controls keep clear phone spacing', str_contains(redesignRule($css, '#sidebar .admin-topbar-tools', 1), 'gap: 12px') && str_contains(redesignRule($css, '#sidebar .admin-topbar-tools', 2), 'gap: 8px'));
assertRedesign('logout control uses a clear label', str_contains($header, '>Log out<'));
$logoutRule = redesignRule($css, '#sidebar .logout-link a');
assertRedesign('logout control has a solid red box', str_contains($logoutRule, 'background: var(--logout-bg)') && str_contains($logoutRule, 'border: 1px solid var(--logout-bg)'));
assertRedesign('logout control keeps white text', str_contains($logoutRule, 'color: var(--on-logout)') && str_contains(redesignRule($css, ':root'), '--on-logout: #ffffff'));
assertRedesign('logout hover uses a darker red box', str_contains(redesignRule($css, '#sidebar .logout-link a:hover'), 'background: var(--logout-hover-bg)'));

$bodyRule = redesignRule($css, 'body');
$mainRule = redesignRule($css, '#main-content');
$panelRule = redesignRule($css, '.panel');
assertRedesign('admin page owns the viewport without body scrolling', str_contains($bodyRule, 'height: 100dvh') && str_contains($bodyRule, 'overflow: hidden'));
assertRedesign('admin workspace fills the space below the top bar', str_contains($mainRule, '100dvh') && str_contains($mainRule, 'overflow: hidden'));
assertRedesign('each admin panel owns vertical scrolling', str_contains($panelRule, 'height: 100%') && str_contains($panelRule, 'overflow-y: auto') && str_contains($panelRule, 'overscroll-behavior: contain'));
assertRedesign('active navigation uses an underline', str_contains(redesignRule($css, '#sidebar .nav-link.active'), 'border-bottom:'));
$rootRule = redesignRule($css, ':root');
$darkRule = redesignRule($css, 'html[data-theme="dark"]');
assertRedesign('admin palette keeps green and yellow', str_contains($rootRule, '--highlight: #facc15'));
$lightBrandTokens = [
    '--brand-green-primary' => '#15803d',
    '--brand-green-hover' => '#166534',
    '--brand-green-card' => '#15803d',
    '--brand-green-accent' => '#16a34a',
];
$darkBrandTokens = [
    '--brand-green-primary' => '#1f7a4c',
    '--brand-green-hover' => '#26915b',
    '--brand-green-card' => '#143826',
    '--brand-green-accent' => '#2ea062',
];
foreach ($lightBrandTokens as $token => $value) {
    assertRedesign("light mode defines {$token} as {$value}", str_contains($rootRule, "{$token}: {$value};"));
}
foreach ($darkBrandTokens as $token => $value) {
    assertRedesign("dark mode defines {$token} as {$value}", str_contains($darkRule, "{$token}: {$value};"));
}
assertRedesign('admin accent aliases resolve the shared primary and hover tokens', str_contains($rootRule, '--accent: var(--brand-green-primary);') && str_contains($rootRule, '--accent-dark: var(--brand-green-hover);'));
assertRedesign('dark mode keeps solid green fills with white text', str_contains($darkRule, '--accent: var(--brand-green-primary);') && str_contains($darkRule, '--on-accent: #ffffff;'));
assertRedesign('dark mode uses a readable muted emerald text token on soft accent surfaces', str_contains($darkRule, '--accent-dark: #2ea062;'));
assertRedesign('light and dark primary green fills support white normal text', contrastRatio('#ffffff', $lightBrandTokens['--brand-green-primary']) >= 4.5
    && contrastRatio('#ffffff', $darkBrandTokens['--brand-green-primary']) >= 4.5);
assertRedesign('light and dark KPI surfaces support white normal text', contrastRatio('#ffffff', $lightBrandTokens['--brand-green-card']) >= 4.5
    && contrastRatio('#ffffff', $darkBrandTokens['--brand-green-card']) >= 4.5);
$overviewGridRule = redesignRule($css, '#appShell .overview-main');
assertRedesign('overview uses an equal two-column main grid', str_contains($overviewGridRule, 'display: grid') && str_contains($overviewGridRule, 'grid-template-columns: repeat(2, minmax(0, 1fr))') && str_contains($overviewGridRule, 'align-items: stretch'));
assertRedesign('overview metrics form a two-column grid', str_contains(redesignRule($css, '#appShell .overview-metrics', 0), 'grid-template-columns: repeat(2, minmax(0, 1fr))'));
$ledgerBasePosition = strpos($css, '#appShell .ops-ledger,');
$overviewMetricPosition = strpos($css, '#appShell .overview-metrics {');
assertRedesign('overview metric grid overrides the shared four-column ledger base', $ledgerBasePosition !== false && $overviewMetricPosition !== false && $overviewMetricPosition > $ledgerBasePosition);
$participationRule = redesignRule($css, '#appShell .overview-participation');
assertRedesign('participation card fills the metric grid height as a neutral surface', str_contains($participationRule, 'display: flex') && str_contains($participationRule, 'flex-direction: column') && str_contains($participationRule, 'height: 100%') && str_contains($participationRule, 'background: var(--surface)') && str_contains($participationRule, 'border: 1px solid var(--line)') && str_contains($participationRule, 'box-shadow: none'));
$stackedOverviewRule = redesignRule($css, '#appShell .overview-main', 1);
assertRedesign('overview columns stack on tablet widths', str_contains($stackedOverviewRule, 'grid-template-columns: minmax(0, 1fr)'));
assertRedesign('overview metrics collapse to one column on mobile', str_contains(redesignRule($css, '#appShell .overview-metrics', 1), 'grid-template-columns: minmax(0, 1fr)'));
assertRedesign('desktop participation donut keeps a readable size', str_contains(redesignRule($css, '#appShell .donut-wrap > svg'), 'width: 220px') && str_contains(redesignRule($css, '#appShell .donut-wrap > svg'), 'flex: 0 0 220px'));
assertRedesign('donut legend stays visible beside the chart', str_contains(redesignRule($css, '#appShell .donut-legend'), 'min-width: 0') && str_contains(redesignRule($css, '#appShell .donut-legend'), 'gap: 14px') && !str_contains($css, '.chart-with-values') && !str_contains($css, '.chart-value-list'));
assertRedesign('participation status footer uses a subtle divider', str_contains(redesignRule($css, '#appShell .participation-footer'), 'border-top: 1px solid var(--line)') && str_contains(redesignRule($css, '#appShell .participation-footer'), 'margin-top: auto'));
$metricGridRule = redesignRule($css, '#appShell .ops-ledger, #appShell .roster-summary');
assertRedesign('metric ledgers use separate flat cards', str_contains($metricGridRule, 'gap: 12px') && str_contains($metricGridRule, 'border: 0') && str_contains($metricGridRule, 'grid-template-columns: repeat(4, minmax(0, 1fr))'));
$metricCardRule = redesignRule($css, '#appShell .metric-card');
assertRedesign('metric cards use theme surfaces with subtle inset depth', str_contains($metricCardRule, 'border: 1px solid var(--metric-card-border)') && str_contains($metricCardRule, 'background: var(--metric-card-bg)') && str_contains($metricCardRule, 'box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08)'));
assertRedesign('metric cards keep light emerald styling and restore rich dark emerald cards', str_contains($rootRule, '--metric-card-bg: var(--brand-green-card);') && str_contains($darkRule, '--metric-card-bg: #143826;') && str_contains($rootRule, '--metric-card-fill: #facc15') && str_contains($rootRule, '--metric-card-text: #ffffff') && str_contains($darkRule, '--metric-card-fill: #2ea062') && str_contains($darkRule, '--metric-card-text: #ffffff') && str_contains($darkRule, '--metric-card-muted: #b8d4c5'));
assertRedesign('light metric cards use a subtle translucent border and progress track', str_contains($rootRule, '--metric-card-border: rgba(255, 255, 255, 0.28);') && str_contains($rootRule, '--metric-card-track: rgba(255, 255, 255, 0.24);'));
assertRedesign('dark metric cards use emerald borders and deep forest tracks', str_contains($darkRule, '--metric-card-border: #23593e;') && str_contains($darkRule, '--metric-card-track: #0d261a;'));
assertRedesign('dark KPI white and sage text remain readable on the emerald surface', contrastRatio('#ffffff', $darkBrandTokens['--brand-green-card']) >= 4.5 && contrastRatio('#b8d4c5', $darkBrandTokens['--brand-green-card']) >= 4.5);
$summaryKpiRule = redesignRule($css, '#appShell :is(.overview-metrics, .roster-summary, .results-ledger)');
assertRedesign('top KPI summaries lock the light emerald palette in both themes', str_contains($summaryKpiRule, '--metric-card-bg: #15803d;') && str_contains($summaryKpiRule, '--metric-card-border: rgba(255, 255, 255, 0.28);') && str_contains($summaryKpiRule, '--metric-card-text: #ffffff;') && str_contains($summaryKpiRule, '--metric-card-muted: #dcfce7;'));
assertRedesign('top KPI summaries keep the yellow fill and dark-green track in both themes', str_contains($summaryKpiRule, '--metric-card-fill: #facc15;') && str_contains($summaryKpiRule, '--metric-card-track: rgba(0, 0, 0, 0.25);'));
$summaryKpiLabelRule = redesignRule($css, '#appShell :is(.overview-metrics, .roster-summary, .results-ledger) .metric-card h3');
assertRedesign('top KPI summary labels stay white while subtext stays light green', str_contains($summaryKpiLabelRule, 'color: var(--metric-card-text);'));
$fieldFocusSelector = '#appShell :is(input:not([type="checkbox"]):not([type="radio"]), select, textarea):focus';
$fieldFocusRule = redesignRule($css, $fieldFocusSelector);
$darkFieldFocusRule = redesignRule($css, "html[data-theme=\"dark\"] {$fieldFocusSelector}");
assertRedesign('admin field focus uses a neutral border without a glow ring', str_contains($fieldFocusRule, 'border-color: #3a424a') && str_contains($fieldFocusRule, 'outline: none') && str_contains($fieldFocusRule, 'box-shadow: none'));
assertRedesign('dark admin field focus uses muted emerald without a glow ring', str_contains($darkFieldFocusRule, 'border-color: #2d7a53') && str_contains($darkFieldFocusRule, 'outline: none') && str_contains($darkFieldFocusRule, 'box-shadow: none'));
$facultyNameEditRule = redesignRule($css, '#appShell .faculty-record.is-editing .name-field');
$darkFacultyNameEditRule = redesignRule($css, 'html[data-theme="dark"] #appShell .faculty-record.is-editing .name-field');
assertRedesign('editing faculty name fields use a subtle neutral border without glow', str_contains($facultyNameEditRule, 'border-color: #3a424a;') && str_contains($facultyNameEditRule, 'box-shadow: none;'));
assertRedesign('dark editing faculty name fields keep the muted emerald border', str_contains($darkFacultyNameEditRule, 'border-color: #2d7a53;'));
assertRedesign('metric cards omit numeric index badges', !str_contains($css, '.metric-card-index') && !str_contains($source, 'metric-card-index') && !str_contains($source, 'metricCard({index:'));
assertRedesign('metric cards have no selected or primary variant', !str_contains($css, '.metric-card-primary') && !str_contains($source, 'metric-card-primary') && !str_contains($source, 'primary: true'));
$sideStackRule = redesignRule($css, '#appShell .ops-side-stack');
assertRedesign('recent elections and latest activity form a compact right-side stack', str_contains($sideStackRule, 'display: flex') && str_contains($sideStackRule, 'flex-direction: column') && str_contains($sideStackRule, 'gap: 24px') && str_contains($sideStackRule, 'min-width: 0'));
$opsGridRule = redesignRule($css, '#appShell .ops-grid');
$boxedColumnRule = redesignRule($css, '#appShell .ops-grid > :is(.faculty-panel, .ops-side-stack)');
assertRedesign('overview lower columns stretch to the same row height', str_contains($opsGridRule, 'align-items: stretch'));
assertRedesign('faculty turnout and recent activity share boxed neutral surfaces', str_contains($boxedColumnRule, 'padding: 20px') && str_contains($boxedColumnRule, 'border: 1px solid var(--line)') && str_contains($boxedColumnRule, 'border-radius: var(--admin-radius)') && str_contains($boxedColumnRule, 'background: var(--surface)') && str_contains($boxedColumnRule, 'box-shadow: none'));
$facultyPanelRule = redesignRule($css, '#appShell .faculty-panel');
$facultyLedgerRule = redesignRule($css, '#appShell .faculty-panel .dept-ledger');
$facultyRowRule = redesignRule($css, '#appShell .faculty-panel .dept-row');
assertRedesign('faculty ledger expands within its boxed column', str_contains($facultyPanelRule, 'display: flex') && str_contains($facultyPanelRule, 'flex-direction: column') && str_contains($facultyLedgerRule, 'flex: 1') && str_contains($facultyLedgerRule, 'flex-direction: column') && str_contains($facultyRowRule, 'flex: 1'));
$facultyTrackRule = redesignRule($css, '#appShell .faculty-panel .dept-bar .progress-bar-track');
$facultyFillRule = redesignRule($css, '#appShell .faculty-panel .dept-bar .progress-bar-fill');
assertRedesign('faculty turnout bars match the 24-pixel results chart weight', str_contains($facultyTrackRule, 'height: 24px') && str_contains($facultyTrackRule, 'border-radius: 3px') && str_contains($facultyFillRule, 'border-radius: 3px'));
$stackedOpsGridRule = redesignRule($css, '#appShell .ops-grid, #appShell .result-overview, #appShell .report-workspace');
assertRedesign('boxed overview columns keep their responsive stacked layout', str_contains($stackedOpsGridRule, 'grid-template-columns: minmax(0, 1fr)'));
$deptRowRule = redesignRule($css, '#appShell .dept-row');
$deptLogoRule = redesignRule($css, '#appShell .dept-logo');
$deptNameRule = redesignRule($css, '#appShell .dept-name');
$deptNumsRule = redesignRule($css, '#appShell .dept-nums');
assertRedesign('faculty turnout reserves a circular logo column', str_contains($deptRowRule, 'grid-template-columns: 32px minmax(180px, 240px) minmax(70px, 1fr) 132px') && str_contains($deptLogoRule, 'width: 32px') && str_contains($deptLogoRule, 'height: 32px') && str_contains($deptLogoRule, 'flex-basis: 32px'));
assertRedesign('faculty turnout keeps the logo column on phones', str_contains(redesignRule($css, '#appShell .dept-row', 1), 'grid-template-columns: 32px minmax(0, 1fr) auto'));
assertRedesign('faculty names get a wider two-line label column', str_contains($deptNameRule, 'width: 100%') && str_contains($deptNameRule, 'justify-self: stretch') && str_contains($deptNameRule, '-webkit-line-clamp: 2') && str_contains($deptNameRule, 'overflow: hidden'));
assertRedesign('faculty turnout counts stay inside their assigned grid track', str_contains($deptNumsRule, 'min-width: 0') && str_contains($deptNumsRule, 'width: 100%') && str_contains($deptNumsRule, 'justify-self: stretch'));
assertRedesign('obsolete register-summary styles are removed', !str_contains($css, '.cycle-panel') && !str_contains($css, '.cycle-ledger') && !str_contains($css, '.cycle-note'));
assertRedesign('metric values remain prominent and tabular', str_contains(redesignRule($css, '#appShell .metric-card-value'), 'font-size: 32px') && str_contains(redesignRule($css, '#appShell .metric-card-value'), 'font-variant-numeric: tabular-nums'));
foreach (['#appShell .metric-card h3' => '--metric-card-muted', '#appShell .metric-card-value' => '--metric-card-text', '#appShell .metric-card-detail' => '--metric-card-muted', '#appShell .metric-card-foot' => '--metric-card-text', '#appShell .metric-card-foot strong' => '--metric-card-text'] as $textSelector => $colorToken) {
    assertRedesign("metric card {$textSelector} uses {$colorToken}", str_contains(redesignRule($css, $textSelector), "color: var({$colorToken})"));
}
assertRedesign('metric ratios use a thin track and theme accent fill', str_contains(redesignRule($css, '#appShell .metric-card-meter'), 'height: 4px') && str_contains(redesignRule($css, '#appShell .metric-card-meter'), 'background: var(--metric-card-track)') && str_contains(redesignRule($css, '#appShell .metric-card-meter > span'), 'background: var(--metric-card-fill)'));
$mobileMetricGridRule = redesignRule($css, '#appShell .ops-ledger, #appShell .roster-summary', 1);
assertRedesign('shared metric ledgers keep a two-column phone layout', str_contains($mobileMetricGridRule, 'grid-template-columns: repeat(2, minmax(0, 1fr))'));
assertRedesign('legacy ruled metric styles are removed', !str_contains($css, '.ledger-metric') && !str_contains($css, '.roster-summary-item'));
assertRedesign('student table edit buttons use the green primary style', str_contains($source, '<button class="btn btn-primary btn-sm" title="Edit student record"'));
$primaryButtonRule = redesignRule($css, '#appShell .btn-primary');
$primaryButtonHoverRule = redesignRule($css, '#appShell .btn-primary:hover');
assertRedesign('primary buttons use the shared emerald fill and white text', str_contains($primaryButtonRule, 'border-color: var(--brand-green-primary)') && str_contains($primaryButtonRule, 'background: var(--brand-green-primary)') && str_contains($primaryButtonRule, 'color: var(--on-accent)'));
assertRedesign('primary button hover uses the shared deep emerald token', str_contains($primaryButtonHoverRule, 'border-color: var(--brand-green-hover)') && str_contains($primaryButtonHoverRule, 'background: var(--brand-green-hover)'));
foreach (['#appShell .register-filter.selected', '#appShell .view-switch button.selected', '#appShell .pill-toggle button.selected', '#appShell .template-mode.selected', '#appShell .reports-btn-active', '#appShell .pagination-bar .page-controls .page-btn.current'] as $selector) {
    $rule = redesignRule($css, $selector);
    assertRedesign("active control {$selector} uses the solid primary emerald token", str_contains($rule, 'background: var(--brand-green-primary)') && str_contains($rule, 'color: var(--on-accent)'));
}
foreach (['#appShell .progress-bar-fill', '#appShell .meter-fill'] as $selector) {
    assertRedesign("progress fill {$selector} uses the shared chart emerald token", str_contains(redesignRule($css, $selector), 'background: var(--brand-green-accent)'));
}
assertRedesign('dark-mode green controls no longer use pastel mint aliases', !str_contains($darkRule, '--accent: #70c48a') && !str_contains($darkRule, '--accent-dark: #a4e6b9'));
assertRedesign('admin production styles omit the obsolete lime and forest metric literals', !str_contains($css, '#84cc16') && !str_contains($css, '#65a30d') && !str_contains($css, '#4d7c0f') && !str_contains($css, '--metric-card-bg: #123c2c'));
assertRedesign('inline admin tokens resolve the shared emerald palette', str_contains($source, '--lime:var(--brand-green-primary);') && str_contains($source, '--lime-dark:var(--brand-green-hover);') && !str_contains($source, '#84cc16') && !str_contains($source, '#65a30d'));
assertRedesign('dark election type selection uses the shared accent surface', str_contains($source, '[data-theme="dark"] .type-choice.selected{background:var(--accent-soft);}'));
assertRedesign('overview turnout donut and legend consume the shared emerald token', str_contains($source, 'stroke="var(--brand-green-accent)"') && str_contains($source, 'class="donut-legend"') && !str_contains($source, 'chartValueListHtml('));

$settingsStart = strpos($source, 'function renderSettingsContent(');
$settingsEnd = strpos($source, "\n}", $settingsStart);
$settings = substr($source, $settingsStart, $settingsEnd - $settingsStart);
assertRedesign('configuration heading is simplified to SSG', str_contains($settings, '<h3>SSG</h3>') && !str_contains($settings, 'Organization marks'));
assertRedesign('configuration removes the SSG election mark caption', !str_contains($settings, 'SSG election mark'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} admin redesign assertion(s) failed\n");
    exit(1);
}

echo "PASS: admin panel scrolling and simplified shell contracts are intact\n";
