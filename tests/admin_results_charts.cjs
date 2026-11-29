const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'admin', 'dashboard.php'), 'utf8');

function functionSource(name) {
    const start = source.search(new RegExp(`^(?:async\\s+)?function ${name}\\(`, 'm'));
    assert.notEqual(start, -1, `admin dashboard defines ${name}`);
    const end = source.indexOf('\n}', start);
    assert.notEqual(end, -1, `admin dashboard closes ${name}`);
    return source.slice(start, end + 2);
}

let currentTheme = 'light';
let computedTokensAvailable = true;
const themeTokens = {
    light: {
        '--brand-green-primary': '#15803d',
        '--brand-green-hover': '#166534',
        '--brand-green-card': '#15803d',
        '--brand-green-accent': '#16a34a',
    },
    dark: {
        '--brand-green-primary': '#1f7a4c',
        '--brand-green-hover': '#26915b',
        '--brand-green-card': '#143826',
        '--brand-green-accent': '#2ea062',
    },
};
const context = vm.createContext({
    document: { documentElement: { getAttribute() { return currentTheme; } } },
    getComputedStyle() { return { getPropertyValue(token) { return computedTokensAvailable ? (themeTokens[currentTheme][token] || '') : ''; } }; },
});
for (const name of ['shortName', 'resultChartOrganization', 'resultChartLabel', 'resultTurnoutPercent', 'resultsTurnoutSeries', 'resultsBallotSeries', 'chartTheme', 'chartBaseOptions']) {
    vm.runInContext(functionSource(name), context, { filename: `admin/dashboard.php:${name}` });
}

const details = [
    { id: 1, name: 'Draft', type: 'SSG', status: 'draft', start_date: '2026-11-25', ballots_cast: 900, eligible_voters: 100, turnout_pct: 900 },
    { id: 2, name: 'Upcoming', type: 'SSG', status: 'scheduled', start_date: '2026-11-26', ballots_cast: 800, eligible_voters: 100, turnout_pct: 800 },
    { id: 3, name: 'Old SSG', type: 'SSG', status: 'closed', start_date: '2022-03-01', target_school_year_label: '2021-2022', ballots_cast: 40, eligible_voters: 100, turnout_pct: 40 },
    { id: 4, name: 'Recent IT', type: 'DSG', department: 'Faculty of Information and Communication Technology', status: 'closed', start_date: '2025-03-01', target_school_year_label: '2024-2025', ballots_cast: 75, eligible_voters: 100, turnout_pct: 75 },
    { id: 5, name: 'Recent Nursing', type: 'DSG', department: 'Faculty of Nursing', status: 'ongoing', start_date: '2026-03-01', target_school_year_label: '2025-2026', ballots_cast: 60, eligible_voters: 120, turnout_pct: 50 },
    { id: 6, name: 'Another IT', type: 'DSG', department: 'Faculty of Information and Communication Technology', status: 'ended', start_date: '2024-03-01', target_school_year_label: '2023-2024', ballots_cast: 25, eligible_voters: 50, turnout_pct: 50 },
];

let failures = 0;
function check(name, callback) {
    try {
        callback();
        console.log(`PASS: ${name}`);
    } catch (error) {
        failures++;
        console.error(`FAIL: ${name}\n${error.message}`);
    }
}

check('turnout chart excludes drafts and unopened elections and orders recent contests first', () => {
    const series = context.resultsTurnoutSeries(details);
    assert.deepEqual(Array.from(series, item => item.fullName), ['Recent Nursing', 'Recent IT', 'Another IT', 'Old SSG']);
    assert.deepEqual(Array.from(series, item => item.turnout), [50, 75, 50, 40]);
    assert.equal(series[0].label, '2025-2026 · Nursing');
    assert.equal(context.resultChartLabel(details[3]), '2024-2025 · ICT');
    assert.equal(context.resultChartLabel({ type: 'DSG', department: 'Faculty of Business and Management Education' }), 'Business & Mgmt.');
});

check('turnout percentages stay within a meaningful zero-to-one-hundred range', () => {
    assert.equal(typeof context.resultTurnoutPercent, 'function');
    assert.equal(context.resultTurnoutPercent({ turnout_pct: 140, ballots_cast: 17, eligible_voters: 16 }), 100);
    assert.equal(context.resultTurnoutPercent({ turnout_pct: -4, ballots_cast: 0, eligible_voters: 10 }), 0);
    assert.equal(context.resultTurnoutPercent({ ballots_cast: 1, eligible_voters: 4 }), 25);
    assert.equal(context.resultTurnoutPercent({ ballots_cast: 0, eligible_voters: 0 }), 0);
});

check('turnout chart limits crowded comparisons to eight recent contests', () => {
    const many = Array.from({ length: 12 }, (_, index) => ({
        id: index + 10,
        name: `Election ${index + 10}`,
        type: 'SSG',
        status: 'closed',
        start_date: `202${index % 7}-01-01`,
        ballots_cast: index + 1,
        eligible_voters: 100,
        turnout_pct: index + 1,
    }));
    assert.equal(context.resultsTurnoutSeries(many).length, 8);
    assert.equal(context.resultsTurnoutSeries(many)[0].fullName, 'Election 16');
});

check('ballot chart aggregates each organization without claiming unique voters', () => {
    const series = context.resultsBallotSeries(details);
    assert.deepEqual(Array.from(series, item => [item.label, item.ballots]), [
        ['ICT', 100],
        ['Nursing', 60],
        ['School-wide SSG', 40],
    ]);
});

check('ballot chart omits organizations with no recorded ballots', () => {
    assert.equal(context.resultsBallotSeries([
        { type: 'SSG', status: 'closed', ballots_cast: 0 },
        { type: 'DSG', department: 'Faculty of Nursing', status: 'ongoing', ballots_cast: 0 },
        { type: 'SSG', status: 'scheduled', ballots_cast: 20 },
    ]).length, 0);
});

check('chart overrides preserve readable tooltip defaults', () => {
    const options = context.chartBaseOptions({ plugins: { legend: { display: false } } });
    assert.equal(options.plugins.legend.display, false);
    assert.equal(options.plugins.tooltip.backgroundColor, '#0f172a');
    assert.equal(options.plugins.tooltip.padding, 10);
});

check('light charts resolve the shared emerald accent and primary tokens', () => {
    currentTheme = 'light';
    const theme = context.chartTheme();
    assert.equal(theme.accent, '#16a34a');
    assert.equal(theme.primary, '#15803d');
});

check('dark charts resolve the muted emerald accent and rich primary tokens', () => {
    currentTheme = 'dark';
    const theme = context.chartTheme();
    assert.equal(theme.accent, '#2ea062');
    assert.equal(theme.primary, '#1f7a4c');
});

check('chart palette resolves brand tokens and omits obsolete lime literals', () => {
    vm.runInContext(functionSource('chartPalette'), context, { filename: 'admin/dashboard.php:chartPalette' });
    currentTheme = 'dark';
    const palette = Array.from(context.chartPalette());
    assert.deepEqual(palette.slice(0, 2), ['#2ea062', '#1f7a4c']);
    assert.ok(!palette.includes('#65a30d'));
    assert.ok(!palette.includes('#4d7c0f'));
    assert.ok(!palette.includes('#84cc16'));
});

check('chart theme keeps theme-specific emerald fallbacks when computed tokens are unavailable', () => {
    computedTokensAvailable = false;
    try {
        currentTheme = 'light';
        assert.equal(context.chartTheme().accent, '#16a34a');
        assert.equal(context.chartTheme().primary, '#15803d');
        currentTheme = 'dark';
        assert.equal(context.chartTheme().accent, '#2ea062');
        assert.equal(context.chartTheme().primary, '#1f7a4c');
    } finally {
        computedTokensAvailable = true;
        currentTheme = 'light';
    }
});

const scopeContext = vm.createContext({
    schoolYearOptions: [
        { id: '5', label: '2026-2027', start_year: 2026, is_active: true },
        { id: 4, label: '2025-2026', start_year: 2025, is_active: false },
    ],
    activeSchoolYear: { id: '5', label: '2026-2027', start_year: 2026, is_active: true },
    currentSchoolYearStartYearClient: () => 2026,
    escapeHtml: value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]),
});
vm.runInContext('let resultsSchoolYearId = null;', scopeContext);
function loadScopeFunction(name) {
    vm.runInContext(functionSource(name), scopeContext, { filename: `admin/dashboard.php:${name}` });
}

const scopedElections = [
    { id: 1, name: 'Current SSG', type: 'SSG', status: 'closed', target_school_year_id: 5, ballots_cast: 40, eligible_voters: 100 },
    { id: 2, name: 'Current DSG', type: 'DSG', status: 'ongoing', target_school_year_id: '5', ballots_cast: 25, eligible_voters: 50 },
    { id: 3, name: 'Past SSG', type: 'SSG', status: 'closed', target_school_year_id: 4, ballots_cast: 90, eligible_voters: 100 },
    { id: 4, name: 'Unassigned legacy', type: 'SSG', status: 'closed', target_school_year_id: null, ballots_cast: 10, eligible_voters: 20 },
];

check('results filter keeps one normalized concrete school year', () => {
    loadScopeFunction('filterResultsElections');
    assert.deepEqual(Array.from(scopeContext.filterResultsElections(scopedElections, '5'), election => election.id), [1, 2]);
    assert.deepEqual(Array.from(scopeContext.filterResultsElections(scopedElections, 'all')), []);
});

check('results year options omit all years and show scoped counts', () => {
    loadScopeFunction('resultsSchoolYearList');
    loadScopeFunction('resultsSchoolYearOptions');
    const html = scopeContext.resultsSchoolYearOptions(scopedElections, '5');
    assert.ok(!html.includes('All school years'));
    assert.ok(!html.includes('value="all"'));
    assert.match(html, /value="5" selected>2026-2027 · 2/);
    assert.match(html, /value="4">2025-2026 · 1/);
});

check('results year state defaults and falls back to a concrete year', () => {
    loadScopeFunction('resultsSchoolYearList');
    loadScopeFunction('ensureResultsSchoolYearId');
    vm.runInContext('resultsSchoolYearId = null;', scopeContext);
    assert.equal(scopeContext.ensureResultsSchoolYearId(), '5');
    vm.runInContext("resultsSchoolYearId = '4';", scopeContext);
    assert.equal(scopeContext.ensureResultsSchoolYearId(), '4');
    vm.runInContext("resultsSchoolYearId = 'all';", scopeContext);
    assert.equal(scopeContext.ensureResultsSchoolYearId(), '5');
    vm.runInContext("resultsSchoolYearId = '999';", scopeContext);
    assert.equal(scopeContext.ensureResultsSchoolYearId(), '5');
});

check('results picker reuses the register tools without an all-years choice', () => {
    loadScopeFunction('resultsSchoolYearPicker');
    const html = scopeContext.resultsSchoolYearPicker(scopedElections, '5');
    assert.match(html, /class="register-tools/);
    assert.match(html, /id="resultsSchoolYearFilter"/);
    assert.match(html, /changeResultsSchoolYear\(this\.value\)/);
    assert.ok(!html.includes('All school years'));
});

check('results charts receive only the selected school-year details', () => {
    loadScopeFunction('filterResultsElections');
    const selected = scopeContext.filterResultsElections(scopedElections, '5');
    const turnout = context.resultsTurnoutSeries(selected);
    assert.deepEqual(Array.from(turnout, item => item.fullName), ['Current DSG', 'Current SSG']);
    const ballots = context.resultsBallotSeries(selected);
    assert.deepEqual(Array.from(ballots, item => item.ballots), [40, 25]);
});

if (failures > 0) {
    console.error(`\n${failures} results chart assertion(s) failed`);
    process.exitCode = 1;
    return;
}

console.log('\nAll results chart data assertions passed');
