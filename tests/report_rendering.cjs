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

const context = vm.createContext({
    settingsData: { departments: [{ code: 'IT', name: 'Faculty of Information and Communication Technology' }] },
    escapeHtml: value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]),
    lastReportData: null,
    showToast() {},
});
for (const name of ['reportOrdinal', 'computeWinners', 'buildReportSections', 'reportCandidateClass', 'reportSectionsForPrint', 'reportPrintableHTML']) {
    vm.runInContext(functionSource(name), context, { filename: `admin/dashboard.php:${name}` });
}

const detail = (id, type, department, name, candidates) => ({
    id, type, department, name,
    outcome: { positions: [{ title: 'President', winner_count: 2, has_tie: false, candidates }] },
});
const candidates = [
    { id: 1, name: 'Sophia Gray', vote_count: 1200, rank: 1, is_winner: true },
    { id: 2, name: 'Mark Santos', vote_count: 900, rank: 2, is_winner: true },
    { id: 3, name: 'Ana Cruz', vote_count: 500, rank: 3, is_winner: false },
];
const sections = context.buildReportSections([
    detail(1, 'SSG', null, 'SSG Election', candidates),
    detail(2, 'DSG', 'IT', 'IT DSG Election', candidates),
]);

let failures = 0;
function check(name, callback) {
    try { callback(); console.log(`PASS: ${name}`); }
    catch (error) { failures++; console.error(`FAIL: ${name}\n${error.message}`); }
}

check('general sections retain every ranked candidate and vote count', () => {
    assert.equal(sections[0].positions[0].candidates.length, 3);
    assert.equal(sections[0].positions[0].candidates[2].rank, 3);
    assert.equal(sections[0].positions[0].candidates[0].vote_count, 1200);
});
check('DSG sections identify the faculty by name', () => {
    assert.match(sections[1].heading, /DSG · Faculty of Information and Communication Technology/);
});
check('server tie metadata prevents arbitrary cutoff winners', () => {
    const outcome = context.computeWinners({
        winner_count: 2,
        has_tie: true,
        cutoff_votes: 900,
        candidates: [
            { name: 'Sophia Gray', vote_count: 1200, rank: 1 },
            { name: 'Mark Santos', vote_count: 900, rank: 2 },
            { name: 'Ana Cruz', vote_count: 900, rank: 2 },
            { name: 'Leo Ramos', vote_count: 500, rank: 4 },
        ],
    });
    assert.deepEqual(Array.from(outcome.winners, candidate => candidate.name), ['Sophia Gray']);
    assert.deepEqual(Array.from(outcome.tiedCandidates, candidate => candidate.name), ['Mark Santos', 'Ana Cruz']);
    assert.equal(outcome.tie, true);
});
const tiedSections = context.buildReportSections([{
    id: 3,
    type: 'SSG',
    department: null,
    name: 'SSG Cutoff Tie',
    outcome: { positions: [{
        title: 'President',
        winner_count: 2,
        has_tie: true,
        candidates: [
            { name: 'Sophia Gray', vote_count: 1200, rank: 1 },
            { name: 'Mark Santos', vote_count: 900, rank: 2, is_winner: true },
            { name: 'Ana Cruz', vote_count: 900, rank: 2 },
            { name: 'Leo Ramos', vote_count: 500, rank: 4 },
        ],
    }] },
}]);
check('report candidates derive winner metadata from the computed cutoff result', () => {
    assert.deepEqual(Array.from(tiedSections[0].positions[0].candidates, candidate => candidate.is_winner), [true, false, false, false]);
});
const multiWinnerSections = context.buildReportSections([{
    id: 4,
    type: 'SSG',
    department: null,
    name: 'SSG Multi-seat Election',
    outcome: { positions: [{
        title: 'Representative',
        winner_count: 4,
        has_tie: false,
        candidates: [
            { name: 'Avery One', vote_count: 400, rank: 1 },
            { name: 'Blair Two', vote_count: 300, rank: 2 },
            { name: 'Casey Three', vote_count: 200, rank: 3 },
            { name: 'Drew Four', vote_count: 100, rank: 4 },
        ],
    }] },
}]);
check('every winning seat is marked beyond the top three ranks', () => {
    assert.deepEqual(Array.from(multiWinnerSections[0].positions[0].candidates, candidate => candidate.is_winner), [true, true, true, true]);
});
check('report candidate classes combine rank with actual winner state', () => {
    assert.equal(context.reportCandidateClass({ rank: 4, is_winner: true }), 'rank-4 is-winner');
    assert.equal(context.reportCandidateClass({ rank: 2, is_winner: false }), 'rank-2');
});
check('report scope offers General, School-wide SSG, and Faculty DSG', () => {
    assert.match(source, /reportType='General'/);
    assert.match(source, />General<\/button>/);
    assert.match(source, />School-wide SSG<\/button>/);
    assert.match(source, />Faculty DSG<\/button>/);
});
check('obsolete export actions and functions are removed', () => {
    for (const token of ['Save as PDF', 'Export XLSX', 'Export DOC', 'saveReportAsPDF', 'exportReportXLSX', 'exportReportDoc']) {
        assert.ok(!source.includes(token), `${token} is still present`);
    }
});
check('print action is the only report output action and includes an icon', () => {
    assert.match(source, /onclick="openReportPrintPreview\(false\)">\s*<svg/);
    assert.equal((source.match(/class="report-actions"[\s\S]*?<\/div>/) || [''])[0].match(/<button/g)?.length, 1);
});

context.lastReportData = { type: 'General', schoolYearLabel: '2026-2027', sections, order: [0, 1], selected: [true, true], anyUnfinished: false };
check('preview and print share the checked-section selection', () => {
    context.lastReportData.selected = [false, true];
    const selected = context.reportSectionsForPrint();
    assert.equal(selected.length, 1);
    assert.match(selected[0].heading, /^DSG/);
    context.lastReportData.selected = [true, true];
});
const generalHtml = context.reportPrintableHTML();
check('general print report keeps election titles and moves position names above tables', () => {
    assert.ok(generalHtml.includes('<h3>SSG — SSG Election</h3>'));
    assert.ok(generalHtml.includes('<h4>President</h4>'));
    assert.ok(!generalHtml.includes('<thead>'));
    assert.ok(!generalHtml.includes('<th>Election</th>'));
    assert.ok(!generalHtml.includes('<th>Position</th>'));
    assert.ok(generalHtml.includes('Sophia Gray'));
    assert.ok(generalHtml.includes('1,200'));
});
check('general print report starts every election on a separate page', () => {
    assert.match(generalHtml, /general-section/);
    assert.match(generalHtml, /general-section\s*\+\s*\.general-section/);
    assert.match(generalHtml, /break-before:\s*page/);
});
check('general print report emphasizes winners with a plain underlined rank', () => {
    context.lastReportData.sections = multiWinnerSections;
    context.lastReportData.selected = [true];
    const html = context.reportPrintableHTML();
    assert.match(html, /<tr class="rank-4 is-winner">/);
    assert.match(html, /\.general-position-table \.is-winner \.candidate-rank/);
    assert.match(html, /\.general-position-table \.is-winner \.candidate-name/);
    assert.match(html, /\.general-position-table \.is-winner \.candidate-votes/);
    assert.match(html, /text-decoration:\s*underline/);
    assert.ok(!html.includes('.rank-1 td{'));
});
check('cutoff ties do not receive winner emphasis', () => {
    context.lastReportData.sections = tiedSections;
    const html = context.reportPrintableHTML();
    assert.match(html, /<tr class="rank-1 is-winner">/);
    assert.ok(!html.includes('rank-2 is-winner'));
});
check('multiple winners remain in winners-only reports without vote counts', () => {
    context.lastReportData.type = 'SSG';
    context.lastReportData.sections = sections;
    context.lastReportData.selected = [true, true];
    const html = context.reportPrintableHTML();
    assert.match(html, /<th(?: scope="col")?>Position<\/th><th(?: scope="col")?>Candidate Name<\/th>/);
    assert.ok(html.includes('<tr><td>President</td><td>Sophia Gray</td></tr>'));
    assert.ok(html.includes('<tr><td>President</td><td>Mark Santos</td></tr>'));
    assert.ok(!html.includes('<th>Election</th>'));
    assert.ok(!html.includes('Vote Count'));
    assert.ok(!html.includes('1,200'));
});
check('winners-only tied sections keep the two-column table', () => {
    context.lastReportData.sections = tiedSections;
    context.lastReportData.selected = [true];
    const html = context.reportPrintableHTML();
    assert.ok(html.includes('<tr><td>President</td><td>Sophia Gray</td></tr>'));
    assert.ok(!html.includes('<th>Election</th>'));
});

if (failures) process.exit(1);
console.log('PASS: report rendering contracts are intact');
