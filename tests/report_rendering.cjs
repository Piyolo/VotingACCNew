const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'admin', 'dashboard.php'), 'utf8');
const adminCss = fs.readFileSync(path.join(__dirname, '..', 'assets', 'admin-overrides.css'), 'utf8');
function functionSource(name) {
    const start = source.search(new RegExp(`^(?:async\\s+)?function ${name}\\(`, 'm'));
    assert.notEqual(start, -1, `admin dashboard defines ${name}`);
    const end = source.indexOf('\n}', start);
    assert.notEqual(end, -1, `admin dashboard closes ${name}`);
    return source.slice(start, end + 2);
}

const previewArea = { innerHTML: '' };
const context = vm.createContext({
    settingsData: { departments: [
        { code: 'IT', name: 'Faculty of Information and Communication Technology' },
        { code: 'NUR', name: 'Faculty of Nursing' },
    ] },
    escapeHtml: value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]),
    lastReportData: null,
    showToast() {},
    document: { getElementById: id => id === 'reportPreviewArea' ? previewArea : null },
});
for (const name of ['reportOrdinal', 'computeWinners', 'buildReportSections', 'reportCandidateClass', 'reportSectionsForPrint', 'reportYearLabel', 'reportOrganizationName', 'reportPaperHeader', 'renderReportPreview', 'reportPrintableHTML']) {
    vm.runInContext(functionSource(name), context, { filename: `admin/dashboard.php:${name}` });
}

const detail = (id, type, department, name, candidates, status = 'ended') => ({
    id, type, department, name, status,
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
const provisionalSections = context.buildReportSections([
    detail(6, 'SSG', null, 'SSG Live Election', candidates, 'ongoing'),
]);

let failures = 0;
function check(name, callback) {
    try { callback(); console.log(`PASS: ${name}`); }
    catch (error) { failures++; console.error(`FAIL: ${name}\n${error.message}`); }
}

check('report sections preserve the source order and carry election labels', () => {
    const reportDetails = [
        { id: 8, type: 'DSG', department: 'NUR', name: 'Nursing Later', status: 'closed', start_date: '2026-10-02', outcome: { positions: [] } },
        { id: 9, type: 'SSG', department: null, name: 'School-wide Election', status: 'closed', start_date: '2026-09-01', outcome: { positions: [] } },
        { id: 4, type: 'DSG', department: 'IT', name: 'ICT Election', status: 'closed', start_date: '2026-10-01', outcome: { positions: [] } },
    ];
    const ordered = context.buildReportSections(reportDetails);
    assert.deepEqual(Array.from(ordered, section => section.electionName), [
        'Nursing Later',
        'School-wide Election',
        'ICT Election',
    ]);
    assert.deepEqual(Array.from(ordered, section => section.type), ['DSG', 'SSG', 'DSG']);
    assert.match(ordered[1].heading, /^SSG — /);
});
check('general sections retain every ranked candidate and vote count', () => {
    assert.equal(sections[0].positions[0].candidates.length, 3);
    assert.equal(sections[0].positions[0].candidates[2].rank, 3);
    assert.equal(sections[0].positions[0].candidates[0].vote_count, 1200);
});
check('DSG sections identify the faculty by name', () => {
    assert.match(sections[1].heading, /DSG · Faculty of Information and Communication Technology/);
});
check('shared paper header formats the school year the way the official documents do', () => {
    assert.equal(context.reportYearLabel('2026-2027'), '2026 \u2013 2027');
    assert.equal(context.reportYearLabel('2024 – 2025'), '2024 \u2013 2025');
    assert.equal(context.reportOrganizationName(sections[0]), 'SUPREME STUDENT GOVERNMENT (SSG)');
    assert.equal(context.reportOrganizationName(sections[1]), 'FACULTY OF INFORMATION AND COMMUNICATION TECHNOLOGY');
});
check('preview marks unfinished reports with the provisional notice', () => {
    context.lastReportData = {
        type: 'General', schoolYearLabel: '2026-2027', sections: provisionalSections,
        selected: [true], anyUnfinished: true,
    };
    context.renderReportPreview();
    assert.match(previewArea.innerHTML, /this document reflects current vote counts, not final results/);
});
check('preview omits the provisional notice for finished reports', () => {
    context.lastReportData = {
        type: 'General', schoolYearLabel: '2026-2027', sections: provisionalSections,
        selected: [true], anyUnfinished: false,
    };
    context.renderReportPreview();
    assert.ok(!previewArea.innerHTML.includes('reflects current vote counts'));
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
check('zero-vote positions do not produce winners', () => {
    const outcome = context.computeWinners({
        winner_count: 2,
        has_tie: false,
        candidates: [
            { name: 'Avery One', vote_count: 0, rank: 1 },
            { name: 'Blair Two', vote_count: 0, rank: 2 },
        ],
    });
    assert.equal(outcome.winners.length, 0);
    assert.equal(outcome.tiedCandidates.length, 0);
    assert.equal(outcome.noVotes, true);
});
check('multi-seat cutoff ties keep every clear winner and expose all cutoff candidates', () => {
    const outcome = context.computeWinners({
        winner_count: 3,
        has_tie: true,
        cutoff_votes: 90,
        candidates: [
            { name: 'Sophia Gray', vote_count: 120, rank: 1 },
            { name: 'Mark Santos', vote_count: 90, rank: 2 },
            { name: 'Ana Cruz', vote_count: 90, rank: 2 },
            { name: 'Leo Ramos', vote_count: 90, rank: 2 },
            { name: 'Eli Five', vote_count: 50, rank: 5 },
        ],
    });
    assert.deepEqual(Array.from(outcome.winners, candidate => candidate.name), ['Sophia Gray']);
    assert.deepEqual(Array.from(outcome.tiedCandidates, candidate => candidate.name), ['Mark Santos', 'Ana Cruz', 'Leo Ramos']);
    assert.equal(outcome.tie, true);
});
const zeroVoteSections = context.buildReportSections([{
    id: 5,
    type: 'SSG',
    department: null,
    name: 'SSG Zero Vote',
    outcome: { positions: [{
        title: 'President',
        winner_count: 1,
        has_tie: false,
        candidates: [
            { name: 'Avery One', vote_count: 0, rank: 1 },
            { name: 'Blair Two', vote_count: 0, rank: 2 },
        ],
    }] },
}]);
check('winners-only report sections do not invent zero-vote winners', () => {
    const position = zeroVoteSections[0].positions[0];
    assert.equal(position.winners.length, 0);
    assert.deepEqual(Array.from(position.candidates, candidate => candidate.is_winner), [false, false]);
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
    assert.match(source, /onclick="reportType='General'; renderReportsView\(\);"/);
    assert.match(source, /onclick="reportType='SSG'; renderReportsView\(\);"/);
    assert.match(source, /onclick="reportType='DSG'; renderReportsView\(\);"/);
    assert.match(source, />General<\/button>/);
    assert.match(source, />School-wide SSG<\/button>/);
    assert.match(source, />Faculty DSG<\/button>/);
});
check('report scope uses a dedicated uniform segmented control', () => {
    assert.match(source, /<div class="report-scope-toggle" role="group" aria-label="Report scope">/);
    assert.doesNotMatch(source, /<div class="pill-toggle" role="group" aria-label="Report scope">/);
});
check('obsolete export actions and functions are removed', () => {
    for (const token of ['Save as PDF', 'Export XLSX', 'Export DOC', 'saveReportAsPDF', 'exportReportXLSX', 'exportReportDoc']) {
        assert.ok(!source.includes(token), `${token} is still present`);
    }
});
check('report output offers a print preview without a summary CSV action', () => {
    assert.ok(!source.includes('Summary CSV') && !source.includes('exportReportSummaryCSV'), 'summary CSV action is removed');
    assert.match(source, /onclick="openReportPrintPreview\(false\)">\s*<svg/);
    assert.equal((source.match(/class="report-actions"[\s\S]*?<\/div>/) || [''])[0].match(/<button/g)?.length, 1);
});

check('report section selection stays compact and guards printing when nothing is selected', () => {
    context.lastReportData = {
        type: 'General', schoolYearLabel: '2026-2027', sections,
        selected: [false, false],
    };
    context.renderReportPreview();
    assert.match(previewArea.innerHTML, /<section class="report-section-picker">/);
    assert.match(previewArea.innerHTML, /Choose report sections/);
    assert.match(previewArea.innerHTML, /id="reportSelectAll"/);
    assert.match(previewArea.innerHTML, /id="reportSection0"/);
    assert.match(previewArea.innerHTML, /id="reportSection1"/);
    assert.match(previewArea.innerHTML, /No elections selected — check at least one section above\./);
    assert.match(source, /Select at least one election to print\./);
});
check('winners-only preview renders the official two-column table', () => {
    context.lastReportData = {
        type: 'SSG', schoolYearLabel: '2026-2027', sections: provisionalSections,
        selected: [true],
    };
    context.renderReportPreview();
    assert.match(previewArea.innerHTML, /SSG elected officers/);
    assert.match(previewArea.innerHTML, /class="report-winners-table"/);
    assert.match(previewArea.innerHTML, /<th scope="col">Position<\/th><th scope="col">Candidate Name<\/th>/);
});
check('print report carries the official template header on every election page', () => {
    context.lastReportData = {
        type: 'General', schoolYearLabel: '2026-2027', sections,
        selected: [true, true],
    };
    const html = context.reportPrintableHTML();
    assert.match(html, /class="report-paper-kicker">Official Elections</);
    assert.match(html, /class="report-paper-year">2026 \u2013 2027</);
    assert.match(html, /class="report-paper-title">GENERAL RESULTS</);
    assert.match(html, /class="report-paper-org">SUPREME STUDENT GOVERNMENT \(SSG\)</);
    assert.match(html, /class="report-paper-election">SSG ELECTION</);
    assert.doesNotMatch(html, /#3157d5/);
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
    assert.ok(generalHtml.includes('<h4>President</h4>'));
    assert.ok(!generalHtml.includes('<th scope="col">Election</th>'));
    assert.ok(!generalHtml.includes('<th scope="col">Position</th>'));
    assert.ok(generalHtml.includes('Sophia Gray'));
    assert.ok(generalHtml.includes('1,200'));
    assert.ok(!generalHtml.includes('PROVISIONAL'));
});
check('general print report starts every election on a separate page', () => {
    assert.match(generalHtml, /general-section/);
    assert.match(generalHtml, /general-section\s*\+\s*\.general-section/);
    assert.match(generalHtml, /break-before:\s*page/);
});
check('general print report emphasizes winners in bold red 14pt with a plain (not underlined) rank', () => {
    context.lastReportData.sections = multiWinnerSections;
    context.lastReportData.selected = [true];
    const html = context.reportPrintableHTML();
    assert.match(html, /<tr class="rank-4 is-winner">/);
    assert.match(html, /\.general-position-table \.is-winner \.candidate-rank/);
    assert.match(html, /\.general-position-table \.is-winner \.candidate-name/);
    assert.match(html, /\.general-position-table \.is-winner \.candidate-votes/);
    // the official template has no underline anywhere; first place is bold, 14pt, red EE0000
    assert.doesNotMatch(html, /text-decoration:\s*underline/);
    assert.match(html, /\.general-position-table \.is-winner td\{color:#ee0000;font-size:14pt;font-weight:700;\}/);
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
    assert.ok(html.includes('class="tie-note"'));
    assert.ok(!html.includes('<th>Election</th>'));
});

// ---- 1:1 fidelity with the official .docx templates ----
check('print document matches the template page geometry and typography', () => {
    context.lastReportData = { type: 'General', schoolYearLabel: '2026-2027', sections, selected: [true, true] };
    const html = context.reportPrintableHTML();
    // Aptos (Office theme minor), 12pt body, docx margins: top 10mm, sides/bottom 25.4mm
    assert.match(html, /font-family:Aptos,Calibri,'Segoe UI',Arial,sans-serif/);
    assert.match(html, /padding:10mm 25\.4mm 25\.4mm/);
    assert.match(html, /@page\{margin:10mm 25\.4mm 25\.4mm;\}/);
    // position heading 14pt bold uppercase, like GOVERNOR / VICE GOVERNOR
    assert.match(html, /\.general-position h4\{[^}]*font-size:14pt;font-weight:700;text-transform:uppercase/);
    // equal thirds; rank/name left-aligned and the vote count right-aligned like the template
    assert.match(html, /\.general-position-table \.candidate-rank\{width:33%/);
    assert.match(html, /\.general-position-table \.candidate-name\{width:34%;\}/);
    assert.match(html, /\.general-position-table \.candidate-votes\{width:33%;text-align:right;\}/);
    // winner names render in caps, as in the examples
    assert.match(html, /\.general-position-table \.is-winner \.candidate-name\{text-transform:uppercase;\}/);
    // winners table: two equal columns, caps, hidden header row
    assert.match(html, /\.report-winners-table td:first-child\{width:50%;\}/);
    assert.match(html, /\.report-winners-table thead\{display:none;\}/);
    assert.match(html, /\.report-winners-table tbody td\{text-transform:uppercase;\}/);
});
check('preview mirrors the printed document scale and margins', () => {
    context.lastReportData = { type: 'General', schoolYearLabel: '2026-2027', sections, selected: [true, true] };
    context.renderReportPreview();
    assert.match(previewArea.innerHTML, /report-paper-kicker">Official Elections</);
    assert.match(previewArea.innerHTML, /report-paper-year">2026 \u2013 2027</);
    assert.match(previewArea.innerHTML, /report-paper-title">GENERAL RESULTS</);
    assert.match(previewArea.innerHTML, /class="report-position"/);
    // page margins: 10mm top, 25.4mm sides/bottom, like the .docx page box
    assert.match(adminCss, /#appShell \.report-section \{\s*padding: 10mm 25\.4mm 25\.4mm;/);
    // pt-exact header scale (14 / 14 / 18 / 16 / 12pt)
    const yearRule = adminCss.match(/#appShell \.report-paper-year \{[^}]*\}/s)?.[0] || '';
    assert.match(yearRule, /font-size: 14pt/);
    const titleRule = adminCss.match(/#appShell \.report-paper-title \{[^}]*\}/s)?.[0] || '';
    assert.match(titleRule, /font-size: 18pt/);
    const orgRule = adminCss.match(/#appShell \.report-paper-org \{[^}]*\}/s)?.[0] || '';
    assert.match(orgRule, /font-size: 16pt/);
    // position heading 14pt bold uppercase; tables 12pt, borderless, equal thirds
    const posRule = adminCss.match(/#appShell \.report-position > h5 \{[^}]*\}/s)?.[0] || '';
    assert.match(posRule, /font-size: 14pt/);
    assert.match(posRule, /font-weight: 700/);
    assert.match(posRule, /text-transform: uppercase/);
    assert.match(adminCss, /#appShell \.general-position-table \.candidate-votes \{[^}]*text-align: right/s);
    assert.doesNotMatch(adminCss, /#appShell \.general-position-table \.candidate-votes \{[^}]*text-align: left/s);
    assert.match(adminCss, /#appShell \.general-position-table \.is-winner \.candidate-name \{[^}]*text-transform: uppercase/s);
});

check('header carries the ACC seal and script wordmark, sized like the .docx templates, in preview and print', () => {
    context.lastReportData = { type: 'General', schoolYearLabel: '2026-2027', sections, selected: [true, true] };
    context.renderReportPreview();
    const html = context.reportPrintableHTML();
    for (const markup of [previewArea.innerHTML, html]) {
        assert.match(markup, /<img class="report-paper-seal" src="\.\.\/assets\/images\/acc-seal\.png"/);
        assert.match(markup, /<img class="report-paper-wordmark" src="\.\.\/assets\/images\/acc-wordmark\.jpeg"/);
        // images come before the "Official Elections" kicker, once per election page
        assert.ok(markup.indexOf('report-paper-seal') < markup.indexOf('report-paper-wordmark'));
        assert.ok(markup.indexOf('report-paper-wordmark') < markup.indexOf('report-paper-kicker'));
        assert.equal((markup.match(/class="report-paper-seal"/g) || []).length, 2);
    }
    // print CSS: 1.08in square seal, 2.17 x 0.36in wordmark, centered
    assert.match(html, /\.report-paper-seal\{width:78\.09pt;height:78\.09pt;/);
    assert.match(html, /\.report-paper-wordmark\{width:156\.19pt;height:26\.2pt;/);
    assert.match(html, /\.report-paper-seal,\.report-paper-wordmark\{display:block;margin:0 auto;/);
    // preview CSS mirrors the same sizes
    assert.match(adminCss, /#appShell \.report-paper-seal \{\s*width: 78\.09pt;\s*height: 78\.09pt;/);
    assert.match(adminCss, /#appShell \.report-paper-wordmark \{\s*width: 156\.19pt;\s*height: 26\.2pt;/);
    // dark theme keeps the dark-on-white artwork legible
    assert.match(adminCss, /html\[data-theme="dark"\] #appShell \.report-paper-seal \{[^}]*background: #fff/s);
    // assets ship with the app
    assert.ok(fs.existsSync(path.join(__dirname, '..', 'assets', 'images', 'acc-seal.png')));
    assert.ok(fs.existsSync(path.join(__dirname, '..', 'assets', 'images', 'acc-wordmark.jpeg')));
});

check('title carries the template rule, and Word paragraph spacing, in preview and print (General and Winners)', () => {
    context.lastReportData = { type: 'General', schoolYearLabel: '2026-2027', sections, selected: [true, true] };
    const html = context.reportPrintableHTML();
    // 1.5pt black rule under "GENERAL RESULTS" / "WINNERS RESULTS", 465.75pt wide
    assert.match(html, /\.report-paper-title::after\{content:"";position:absolute;[^}]*width:465\.75pt;border-top:1\.5pt solid #000;/);
    assert.match(adminCss, /#appShell \.report-paper-title::after \{[^}]*width: 465\.75pt;[^}]*border-top: 1\.5pt solid currentColor/s);
    // Word defaults: 8pt after, line multiple 1.158 (= 1.39em); table cells single spaced, 5.4pt side padding
    assert.match(html, /font-size:12pt;line-height:1\.39;/);
    assert.match(html, /td\{border:0;padding:0 5\.4pt;[^}]*line-height:1\.21;/);
    assert.match(adminCss, /#appShell \.general-position-table td \{[^}]*padding: 0 5\.4pt;/s);
    // election name keeps the template's trailing line break (8pt + one 12pt line)
    assert.match(html, /\.report-paper-election\{margin:0 0 24\.68pt;/);
    // first place: red EE0000, bold, 14pt, in both layers; rest 404040 12pt
    assert.match(adminCss, /#appShell \.general-position-table \.is-winner td \{[^}]*color: var\(--report-win\);[^}]*font-size: 14pt;[^}]*font-weight: 700;/s);
    assert.match(adminCss, /--report-win: #ee0000;/);
    assert.match(adminCss, /--report-rest: #404040;/);
    assert.doesNotMatch(adminCss, /#appShell \.general-position-table \.is-winner \.candidate-rank \{[^}]*underline/s);
    // winners report: 14pt bold, names right-aligned, 50/50
    assert.match(html, /\.report-winners-table td\{font-size:14pt;font-weight:700;color:#000;\}/);
    assert.match(html, /\.report-winners-table td:last-child\{text-align:right;\}/);
    assert.match(adminCss, /#appShell \.report-winners-table tbody td:last-child \{\s*text-align: right;/);
    assert.match(adminCss, /#appShell \.report-winners-table th,\s*#appShell \.report-winners-table td \{[^}]*font-size: 14pt;[^}]*font-weight: 700;/s);
});

if (failures) process.exit(1);
console.log('PASS: report rendering contracts are intact');
