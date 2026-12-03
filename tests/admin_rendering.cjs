const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'admin', 'dashboard.php'), 'utf8');
const dateSource = fs.readFileSync(path.join(__dirname, '..', 'assets', 'date-format.js'), 'utf8');
const adminCss = fs.readFileSync(path.join(__dirname, '..', 'assets', 'admin-overrides.css'), 'utf8');
const dateWindow = {};
vm.runInNewContext(dateSource, { window: dateWindow, Date, Intl });

function functionSource(name) {
    const start = source.search(new RegExp(`^(?:async\\s+)?function ${name}\\(`, 'm'));
    assert.notEqual(start, -1, `admin dashboard defines ${name}`);
    const end = source.indexOf('\n}', start);
    assert.notEqual(end, -1, `admin dashboard closes ${name}`);
    return source.slice(start, end + 2);
}

const elements = {};
const document = {
    activeElement: null,
    getElementById(id) {
        if (!elements[id]) elements[id] = { innerHTML: '', style: {}, focus() {}, setSelectionRange() {} };
        return elements[id];
    },
    querySelector() { return { disabled: false, focus() {} }; },
};

const yearPayload = 'Year "><img src=x onerror=alert(1)>';
const escapedYear = 'Year &quot;&gt;&lt;img src=x onerror=alert(1)&gt;';
const departmentPayload = "IT');alert(document.domain);//";
const escapedDepartment = 'IT&#39;);alert(document.domain);//';
const programPayload = 'Program "><img src=x onerror=alert(1)>';
const escapedProgram = 'Program &quot;&gt;&lt;img src=x onerror=alert(1)&gt;';
const elections = [
    { id: 1, name: 'Draft election', type: 'SSG', status: 'draft' },
    { id: 2, name: 'Legacy upcoming election', type: 'SSG', status: 'upcoming' },
];

let exportedCSV = null;
const context = vm.createContext({
    console,
    document,
    localStorage: { getItem() { return null; }, setItem() {} },
    settingsData: {
        departments: [
            { id: 7, code: departmentPayload, name: departmentPayload, logo: 'logo.png' },
            { id: 8, code: 'Second Faculty', name: 'Second Faculty', logo: null },
        ],
        programs: [{ id: 9, department_id: 7, name: programPayload, faculty_name: departmentPayload }],
        year_levels: [],
    },
    departmentAddOpen: false,
    programAddOpen: false,
    departmentEditKey: null,
    departmentSaving: new Set(),
    programEditId: null,
    programSavingId: null,
    CSRF_TOKEN: 'test-csrf',
    allStudentsCache: [],
    showConfirmModal: async () => true,
    loadSettingsData: async () => {},
    addLog() {},
    showToast() {},
    electionSetupRequestId: 0,
    electionDayStarting: false,
    electionCloneApplying: false,
    electionCloneApplyingDraft: null,
    schoolYearOptions: [],
    yearOptions: [yearPayload],
    departmentOptions: [],
    wizardMode: 'setup',
    wizardDraft: {
        type: 'DSG',
        department: 'IT',
        name: 'DSG Election',
        targetSchoolYearLabel: '2026-2027',
        partiesEnabled: false,
        parties: [],
        positions: [{
            title: 'President',
            winner_count: 1,
            year_restriction: yearPayload,
            candidates: [{
                name: 'Candidate',
                photo: '',
                candidate_year: yearPayload,
                department: 'IT',
                platform: '',
                party: '',
            }],
        }],
    },
    wizardInvalidFields: new Set(),
    schoolYearForSetup() { return { label: '2026-2027' }; },
    syBadgeHtml() { return ''; },
    electionLogoHtml() { return ''; },
    ssgLogo: null,
    loadAdminAccounts() {},
    SETTINGS_API: 'settings',
    studentFilters: { search: '', department: '', year: yearPayload, voter: '', account: '', election: '' },
    currentElections: [],
    electionDayDrafts: [],
    electionDaySaving: false,
    electionStatusFilter: 'all',
    electionSchoolYearFilter: 'all',
    ELECTION_STATUS_ORDER: ['draft', 'ongoing', 'scheduled', 'closed'],
    ELECTION_STATUS_GROUP_LABEL: {draft:'Draft', ongoing:'Live now', scheduled:'Upcoming', closed:'Ended'},
    ELECTION_STATUS_DOT_COLOR: {ongoing:'green', scheduled:'green', draft:'gray', closed:'gray'},
    allStudentsCache: [],
    STUDENTS_PER_PAGE: 15,
    studentPage: 1,
    fetchStudents: async () => [],
    isEligibleVoter: () => true,
    ACCOUNT_STATUS_LABEL: { normal: 'Normal', repeating: 'Repeating' },
    downloadCSV(filename, headers, rows) { exportedCSV = { filename, headers, rows }; },
    ELECTIONS_API: 'elections',
    LOGS_API: 'logs',
    fetch: async url => ({ ok: true, json: async () => url === 'elections' ? elections : [] }),
    logLine() { return ''; },
    formatDisplayDate: dateWindow.formatDisplayDate,
    activeSchoolYear: { id: '10', label: '2026-2027', start_year: 2026, is_active: true },
    currentSchoolYearStartYearClient() { return 2026; },
    computeYearLevelClient() { return { label: '1st Year', blocked: false }; },
    resultsSchoolYearId: '10',
    resultsElectionId: null,
    resultsRenderToken: 0,
    resultsView: 'overview',
    electionDetailsCache: {},
    renderResultsCharts() {},
});

for (const name of [
    'escapeHtml',
    'metricCard',
    'electionStatusGroup',
    'statusLabel',
    'statusClass',
    'fmtDateOnly',
    'fmtDateTime',
    'renderElectionCard',
    'setupOrganizations',
    'organizationKey',
    'wizardStep1HTML',
    'wizardStep2HTML',
    'renderSettingsContent',
    'saveDepartmentRow',
    'eligibleElectionsForStudent',
    'voteStatusForStudent',
    'renderStudentList',
    'renderStudentForm',
    'editStudent',
    'exportStudentsCSV',
    'renderDashboard',
    'formatActivityDates',
    'computeWinners',
    'adminResultRowsHtml',
    'shortName',
    'resultTurnoutPercent',
    'resultsSchoolYearList',
    'ensureResultsSchoolYearId',
    'filterResultsElections',
    'resultsSchoolYearOptions',
    'resultsSchoolYearPicker',
    'resultsTabBar',
    'renderOverviewView',
    'renderDetailView',
    'visibilityButtons',
]) {
    vm.runInContext(functionSource(name), context, { filename: `admin/dashboard.php:${name}` });
}

function loadDashboardFunction(name) {
    vm.runInContext(functionSource(name), context, { filename: `admin/dashboard.php:${name}` });
}

let failures = 0;
async function check(name, callback) {
    try {
        await callback();
        console.log(`PASS: ${name}`);
    } catch (error) {
        failures++;
        console.error(`FAIL: ${name}\n${error.stack || error.message}`);
    }
}

function assertSafeYearOption(html) {
    assert.ok(html.includes(`value="${escapedYear}"`), 'year option value must be HTML-escaped');
    assert.ok(html.includes(`>${escapedYear}</option>`), 'year option label must be HTML-escaped');
    assert.ok(!html.includes(yearPayload), 'year option contains a raw stored value');
}

function readyBallot(name = 'Ready SSG') {
    return {
        id: null,
        type: 'SSG',
        department: '',
        name,
        status: 'draft',
        resultsVisibility: 'after',
        targetSchoolYearLabel: '2026-2027',
        partiesEnabled: false,
        parties: [],
        positions: [{
            title: 'President',
            winner_count: 1,
            candidate_limit: null,
            year_restriction: '',
            candidates: [{ name: 'Ready Candidate', photo: '', candidate_year: '', department: '', platform: '', party: '' }],
        }],
    };
}

async function main() {
    await check('activity messages expand abbreviated stored dates to written months', () => {
        assert.equal(
            context.formatActivityDates('Updated schedule (Nov 23, 2026, 3:10 PM → Nov 30, 2026, 3:10 PM)'),
            'Updated schedule (November 23, 2026, 3:10 PM → November 30, 2026, 3:10 PM)'
        );
    });

    await check('activity messages expand numeric stored dates to written months', () => {
        assert.equal(context.formatActivityDates('Voted on 11/23/2026'), 'Voted on November 23, 2026');
        assert.equal(context.formatActivityDates('Scheduled for 2026-11-24'), 'Scheduled for November 24, 2026');
        assert.equal(context.formatActivityDates('Scheduled for November 24, 2026'), 'Scheduled for November 24, 2026');
    });

    await check('election cards omit record IDs and voting windows', () => {
        const html = context.renderElectionCard({
            id: 28,
            name: 'Faculty of Liberal Arts DSG Election 2025-2026',
            type: 'DSG',
            department: 'Liberal Arts',
            status: 'closed',
            start_date: '2025-11-13 08:00:00',
            end_date: '2025-11-13 17:00:00',
            target_school_year_label: '2025-2026',
        });
        assert.ok(!html.includes('E-028'), 'card must not render an election ID');
        assert.ok(!html.includes('Voting window'), 'card must not render a voting window');
        assert.ok(!html.includes('8:00 AM') && !html.includes('5:00 PM'), 'card must not render fixed times');
        assert.ok(html.includes('Election day'), 'card keeps the election day');
    });

    await check('election cards label and enlarge status and school year in three columns', () => {
        const html = context.renderElectionCard({
            id: 28,
            name: 'Faculty of Liberal Arts DSG Election 2025-2026',
            type: 'DSG',
            department: 'Liberal Arts',
            status: 'closed',
            start_date: '2025-11-13 09:30:00',
            end_date: '2025-11-13 18:45:00',
            target_school_year_label: '2025-2026',
        });
        const schedule = html.match(/<div class="record-schedule schedule-box">([\s\S]*?)<\/div>\s*<div class="record-actions/)?.[1];
        assert.ok(schedule, 'card renders a schedule row');
        assert.match(schedule, /<div class="schedule-field schedule-field-date"><span class="schedule-field-label">Election day<\/span><strong>November 13, 2025<\/strong><\/div>/);
        assert.match(schedule, /<div class="schedule-field schedule-field-status">\s*<span class="schedule-field-label">Status<\/span>\s*<strong class="schedule-value status-large closed"><span class="status-dot"><\/span>Ended<\/strong>\s*<\/div>/);
        assert.match(schedule, /<div class="schedule-field schedule-field-year"><span class="schedule-field-label">School year<\/span><strong class="schedule-value schedule-year-value">2025-2026<\/strong><\/div>/);
        assert.ok(schedule.indexOf('schedule-field-date') < schedule.indexOf('schedule-field-status'), 'status follows the election day');
        assert.ok(schedule.indexOf('schedule-field-status') < schedule.indexOf('schedule-field-year'), 'status occupies the middle field');
        assert.ok(!schedule.includes('SY '), 'school year omits the SY prefix');
        assert.ok(!schedule.includes('schedule-meta'), 'metadata no longer uses the grouped badge row');
        assert.ok(!html.includes('record-status'), 'card removes the old top status strip');
    });

    await check('tied election cards keep the tie marker with the labeled status field', () => {
        const html = context.renderElectionCard({
            id: 29,
            name: 'Tied Faculty Election',
            type: 'DSG',
            department: 'Liberal Arts',
            status: 'closed',
            start_date: '2025-11-13 09:30:00',
            end_date: '2025-11-13 18:45:00',
            target_school_year_label: '2025-2026',
            has_tie: true,
        });
        const schedule = html.match(/<div class="record-schedule schedule-box">([\s\S]*?)<\/div>\s*<div class="record-actions/)?.[1];
        assert.ok(schedule, 'tied card renders a schedule row');
        assert.match(schedule, /schedule-field-status[\s\S]*?Ended<\/strong>\s*<span class="status-tie">Tie<\/span>\s*<\/div>/);
    });

    await check('ended and upcoming election cards omit Delete while draft cards retain it', () => {
        const base = {
            id: 28,
            name: 'Faculty Election',
            type: 'DSG',
            department: 'Liberal Arts',
            start_date: '2026-11-27 08:00:00',
            end_date: '2026-11-27 17:00:00',
            target_school_year_label: '2026-2027',
        };
        for (const status of ['closed', 'ended', 'archived']) {
            const html = context.renderElectionCard({ ...base, status, has_tie: true });
            assert.ok(!html.includes('onclick="deleteElection('), `${status} election must not offer Delete`);
            assert.ok(!html.includes('onclick="editElection('), `${status} election must not offer editing`);
            assert.ok(html.includes('onclick="viewElectionResults('), `${status} election keeps View results`);
            assert.ok(!html.includes('onclick="openRerunElection('), `${status} tied election has no special Re-run action`);
            assert.equal((html.match(/class="record-actions card-actions"[\s\S]*?<\/button>/g) || []).length, 1, `${status} election exposes only one card action`);
        }
        for (const status of ['draft']) {
            const html = context.renderElectionCard({ ...base, status });
            assert.ok(html.includes('onclick="deleteElection('), `${status} election keeps Delete`);
            assert.ok(html.includes('onclick="editElection('), `${status} election keeps editing`);
        }
        for (const status of ['scheduled', 'upcoming']) {
            const html = context.renderElectionCard({ ...base, status });
            assert.ok(!html.includes('onclick="deleteElection('), `${status} election must not offer Delete`);
            assert.ok(!html.includes('onclick="editElection('), `${status} election must not offer editing`);
        }
        for (const status of ['ongoing', 'paused']) {
            const html = context.renderElectionCard({ ...base, status });
            assert.ok(!html.includes('onclick="deleteElection('), `${status} election must not offer Delete`);
        }
    });

    await check('election register keeps one New election action in populated and empty views', () => {
        for (const name of ['electionBallotIsReady', 'renderElectionDayDraftCard', 'electionSchoolYearOptions', 'renderElectionList']) loadDashboardFunction(name);
        const originals = {
            currentElections: context.currentElections,
            schoolYearOptions: context.schoolYearOptions,
            activeSchoolYear: context.activeSchoolYear,
            electionStatusFilter: context.electionStatusFilter,
            electionSchoolYearFilter: context.electionSchoolYearFilter,
        };
        const originalPanel = elements['panel-election'];
        try {
            context.currentElections = [];
            context.schoolYearOptions = [{ id: 10, label: '2026-2027' }];
            context.activeSchoolYear = context.schoolYearOptions[0];
            context.electionStatusFilter = 'all';
            context.electionSchoolYearFilter = 'all';
            elements['panel-election'] = { innerHTML: '' };
            context.renderElectionList();
            assert.equal((elements['panel-election'].innerHTML.match(/onclick="openCreateElection\(\)"/g) || []).length, 1);
            assert.match(elements['panel-election'].innerHTML, />New election<\/button>/);

            context.currentElections = [{ id: 1, name: 'Upcoming SSG', type: 'SSG', status: 'scheduled', target_school_year_id: 10, target_school_year_label: '2026-2027' }];
            context.renderElectionList();
            assert.equal((elements['panel-election'].innerHTML.match(/onclick="openCreateElection\(\)"/g) || []).length, 1);
        } finally {
            Object.assign(context, originals);
            if (originalPanel === undefined) delete elements['panel-election'];
            else elements['panel-election'] = originalPanel;
        }
    });

    await check('election register loads elections and grouped drafts together', async () => {
        loadDashboardFunction('loadElectionList');
        const originals = {
            fetch: context.fetch,
            currentElections: context.currentElections,
            electionDayDrafts: context.electionDayDrafts,
            renderElectionList: context.renderElectionList,
        };
        const originalPanel = elements['panel-election'];
        let renders = 0;
        try {
            context.fetch = async url => {
                if (url === 'elections') return { ok: true, json: async () => [{ id: 1, status: 'scheduled' }] };
                if (url === 'elections?drafts=1') return { ok: true, json: async () => [{ id: 4, title: 'Saved day' }] };
                throw new Error(`Unexpected request: ${url}`);
            };
            context.renderElectionList = () => { renders++; };
            elements['panel-election'] = { innerHTML: '' };
            await context.loadElectionList();
            assert.equal(context.currentElections[0].id, 1);
            assert.equal(context.electionDayDrafts[0].id, 4);
            assert.equal(renders, 1);
        } finally {
            Object.assign(context, originals);
            if (originalPanel === undefined) delete elements['panel-election'];
            else elements['panel-election'] = originalPanel;
        }
    });

    await check('grouped drafts render once in a top Draft section with selected readiness', () => {
        for (const name of ['electionBallotIsReady', 'renderElectionDayDraftCard', 'electionSchoolYearOptions', 'renderElectionList']) loadDashboardFunction(name);
        const originals = {
            currentElections: context.currentElections,
            electionDayDrafts: context.electionDayDrafts,
            schoolYearOptions: context.schoolYearOptions,
            activeSchoolYear: context.activeSchoolYear,
            electionStatusFilter: context.electionStatusFilter,
            electionSchoolYearFilter: context.electionSchoolYearFilter,
        };
        const originalPanel = elements['panel-election'];
        const draft = (id, year, title) => ({
            id,
            title,
            target_school_year_id: year,
            target_school_year_label: year === 10 ? '2026-2027' : '2025-2026',
            state: { startDate: '', selectedOrganizations: ['SSG'], elections: { SSG: readyBallot() } },
        });
        try {
            context.schoolYearOptions = [
                { id: 10, label: '2026-2027', start_year: 2026 },
                { id: 9, label: '2025-2026', start_year: 2025 },
            ];
            context.activeSchoolYear = context.schoolYearOptions[0];
            context.currentElections = [
                { id: 1, name: 'Upcoming SSG', type: 'SSG', status: 'scheduled', start_date: '2026-12-01', end_date: '2026-12-01', target_school_year_id: 10, target_school_year_label: '2026-2027' },
                { id: 4, name: 'Live SSG', type: 'SSG', status: 'ongoing', start_date: '2026-11-27 08:00:00', end_date: '2026-11-27 17:00:00', target_school_year_id: 10, target_school_year_label: '2026-2027' },
                { id: 2, name: 'Ended SSG', type: 'SSG', status: 'closed', start_date: '2026-10-01', end_date: '2026-10-01', target_school_year_id: 10, target_school_year_label: '2026-2027' },
                { id: 3, name: 'Legacy ballot draft', type: 'SSG', status: 'draft', target_school_year_id: 10, target_school_year_label: '2026-2027' },
            ];
            context.electionDayDrafts = [draft(4, 10, 'Current draft day'), draft(5, 9, 'Past draft day')];
            context.electionStatusFilter = 'all';
            context.electionSchoolYearFilter = 'all';
            elements['panel-election'] = { innerHTML: '' };
            context.renderElectionList();
            const html = elements['panel-election'].innerHTML;
            assert.ok(html.includes('id="register-status-draft"'), 'grouped drafts create a Draft section');
            assert.ok(html.indexOf('id="register-status-draft"') < html.indexOf('id="register-status-ongoing"'), `Draft section precedes live elections (draft=${html.indexOf('id="register-status-draft"')}, ongoing=${html.indexOf('id="register-status-ongoing"')})`);
            assert.equal((html.match(/election-day-draft-card/g) || []).length, 2, 'each grouped draft renders one consolidated card');
            assert.match(html, /Draft<span class="fbadge">3<\/span>/);
            assert.match(html, /All records<span class="fbadge">6<\/span>/);
            assert.match(html, /2026-2027 · 5/);
            assert.ok(html.includes('onclick="openElectionDayDraft(4)"'));
            assert.ok(html.includes('1 of 1 selected ready'));

            context.electionStatusFilter = 'draft';
            context.renderElectionList();
            assert.ok(elements['panel-election'].innerHTML.includes('id="register-status-draft"'));
            assert.ok(!elements['panel-election'].innerHTML.includes('id="register-status-ongoing"'));
            assert.ok(!elements['panel-election'].innerHTML.includes('Upcoming SSG'));

            context.electionStatusFilter = 'all';
            context.electionSchoolYearFilter = '9';
            context.renderElectionList();
            assert.ok(elements['panel-election'].innerHTML.includes('Past draft day'));
            assert.ok(!elements['panel-election'].innerHTML.includes('Current draft day'));
            assert.ok(!elements['panel-election'].innerHTML.includes('Upcoming SSG'));
        } finally {
            Object.assign(context, originals);
            if (originalPanel === undefined) delete elements['panel-election'];
            else elements['panel-election'] = originalPanel;
        }
    });

    await check('grouped draft cards escape content and show date readiness organizations and actions', () => {
        for (const name of ['electionBallotIsReady', 'renderElectionDayDraftCard']) loadDashboardFunction(name);
        const titlePayload = 'Draft "><img src=x onerror=alert(1)>';
        const html = context.renderElectionDayDraftCard({
            id: 7,
            title: titlePayload,
            target_school_year_label: '2026-2027',
            state: {
                startDate: '',
                selectedOrganizations: ['SSG', 'DSG:Second Faculty'],
                elections: { SSG: readyBallot() },
            },
        });
        assert.ok(html.includes('Draft'));
        assert.match(html, /class="election-card election-record election-day-draft-card status-draft"/);
        assert.ok(html.includes('2026-2027'));
        assert.ok(html.includes('Draft &quot;&gt;&lt;img src=x onerror=alert(1)&gt;'));
        assert.ok(!html.includes(titlePayload));
        assert.ok(html.includes('Date not set'));
        assert.ok(html.includes('1 of 2 selected ready'));
        assert.ok(html.includes('Included organizations'));
        assert.ok(html.includes('SSG'));
        assert.ok(html.includes('Second Faculty (DSG)'));
        assert.ok(html.includes('onclick="openElectionDayDraft(7)"'));
        assert.ok(html.includes('Continue setup'));
        assert.ok(html.includes('onclick="deleteElectionDayDraft(7)"'));
    });

    await check('saving a grouped draft persists incomplete schedule and partial ballots', async () => {
        for (const name of ['electionSetupIsDirty', 'stageElectionSetupWizard', 'saveElectionDayDraft']) loadDashboardFunction(name);
        const originals = {
            electionSetupDraft: context.electionSetupDraft,
            electionSetupOriginalSnapshot: context.electionSetupOriginalSnapshot,
            electionDayDrafts: context.electionDayDrafts,
            electionDaySaving: context.electionDaySaving,
            wizardMode: context.wizardMode,
            wizardDraft: context.wizardDraft,
            fetch: context.fetch,
            renderElectionSetup: context.renderElectionSetup,
            showToast: context.showToast,
        };
        const partialBallot = readyBallot('Partial SSG');
        partialBallot.positions[0].title = '';
        partialBallot.positions[0].candidates[0].name = '';
        const setup = {
            id: null,
            title: 'Incomplete election day',
            startDate: '',
            startTime: '09:30',
            endTime: '',
            targetSchoolYearId: 10,
            selectedOrganizations: ['SSG'],
            elections: { SSG: partialBallot },
        };
        let request;
        try {
            context.electionSetupDraft = setup;
            context.electionSetupOriginalSnapshot = JSON.stringify({ ...setup, title: 'Earlier title' });
            context.electionDayDrafts = [];
            context.electionDaySaving = false;
            context.wizardMode = 'edit';
            context.renderElectionSetup = () => {};
            context.showToast = () => {};
            context.fetch = async (url, options) => {
                request = { url, options, body: JSON.parse(options.body) };
                return { ok: true, json: async () => ({ success: true, draft: { id: 44, title: setup.title, target_school_year_id: 10, state: { ...setup, id: undefined } } }) };
            };
            assert.equal(await context.saveElectionDayDraft(), true);
            assert.equal(request.url, 'elections');
            assert.equal(request.options.method, 'POST');
            assert.equal(request.body.action, 'save');
            assert.equal(request.body.id, null);
            assert.equal(request.body.startDate, '');
            assert.equal(request.body.endTime, '');
            assert.equal(request.body.elections.SSG.positions[0].title, '');
            assert.equal(request.body.elections.SSG.positions[0].candidates[0].name, '');
            assert.ok(!('start_date' in request.body), 'draft saves do not publish a schedule');
            assert.equal(setup.id, 44);
            assert.equal(context.electionSetupOriginalSnapshot, JSON.stringify(setup));
            assert.equal(context.electionSetupIsDirty(), false);
            assert.equal(context.electionDayDrafts.length, 1);
            assert.equal(context.electionDayDrafts[0].id, 44);
            assert.equal(context.electionDaySaving, false);
        } finally {
            Object.assign(context, originals);
        }
    });

    await check('failed draft saves keep the setup dirty and resumable', async () => {
        for (const name of ['electionSetupIsDirty', 'stageElectionSetupWizard', 'saveElectionDayDraft']) loadDashboardFunction(name);
        const originals = {
            electionSetupDraft: context.electionSetupDraft,
            electionSetupOriginalSnapshot: context.electionSetupOriginalSnapshot,
            electionDayDrafts: context.electionDayDrafts,
            electionDaySaving: context.electionDaySaving,
            wizardMode: context.wizardMode,
            fetch: context.fetch,
            renderElectionSetup: context.renderElectionSetup,
            showToast: context.showToast,
        };
        const setup = { id: null, title: 'Keep this draft', startDate: '', startTime: '', endTime: '', targetSchoolYearId: 10, selectedOrganizations: [], elections: {} };
        const toasts = [];
        try {
            context.electionSetupDraft = setup;
            context.electionSetupOriginalSnapshot = '{}';
            context.electionDayDrafts = [];
            context.electionDaySaving = false;
            context.wizardMode = 'edit';
            context.renderElectionSetup = () => {};
            context.showToast = (message, type) => toasts.push({ message, type });
            context.fetch = async () => ({ ok: false, json: async () => ({ error: 'Draft save failed.' }) });
            assert.equal(await context.saveElectionDayDraft(), false);
            assert.equal(setup.id, null);
            assert.equal(context.electionSetupOriginalSnapshot, '{}');
            assert.equal(context.electionSetupIsDirty(), true);
            assert.equal(context.electionDayDrafts.length, 0);
            assert.equal(context.electionDaySaving, false);
            assert.deepEqual(toasts.at(-1), { message: 'Draft save failed.', type: 'error' });
        } finally {
            Object.assign(context, originals);
        }
    });

    await check('continuing a grouped draft restores its exact saved state', async () => {
        loadDashboardFunction('openElectionDayDraft');
        const originals = {
            electionSetupDraft: context.electionSetupDraft,
            electionSetupOriginalSnapshot: context.electionSetupOriginalSnapshot,
            electionSetupRequestId: context.electionSetupRequestId,
            wizardDraft: context.wizardDraft,
            wizardOriginalSnapshot: context.wizardOriginalSnapshot,
            setupEditingKey: context.setupEditingKey,
            fetch: context.fetch,
            renderElectionSetup: context.renderElectionSetup,
            showToast: context.showToast,
        };
        const savedState = {
            title: 'Exact saved day',
            startDate: '',
            startTime: '10:15',
            endTime: '',
            targetSchoolYearId: 10,
            selectedOrganizations: ['SSG'],
            elections: { SSG: readyBallot('Exact ballot') },
        };
        let requestedUrl;
        let renders = 0;
        try {
            context.fetch = async url => {
                requestedUrl = url;
                return { ok: true, json: async () => ({ draft: { id: 44, state: savedState } }) };
            };
            context.renderElectionSetup = () => { renders++; };
            context.showToast = () => {};
            await context.openElectionDayDraft(44);
            assert.equal(requestedUrl, 'elections?draft_id=44');
            const { id, ...restoredState } = context.electionSetupDraft;
            assert.equal(id, 44);
            assert.equal(JSON.stringify(restoredState), JSON.stringify(savedState));
            assert.equal(context.electionSetupOriginalSnapshot, JSON.stringify(context.electionSetupDraft));
            assert.equal(context.electionSetupIsDirty(), false);
            assert.equal(renders, 1);
            assert.equal(elements.electionListView.style.display, 'none');
            assert.equal(elements.electionSetupView.style.display, 'block');
            assert.equal(elements.electionWizardView.style.display, 'none');
        } finally {
            Object.assign(context, originals);
        }
    });

    await check('election exit modal offers save discard and keep editing', async () => {
        loadDashboardFunction('showElectionExitModal');
        const originalConfirm = context.showConfirmModal;
        let options;
        try {
            context.showConfirmModal = async value => { options = value; return 'keep'; };
            assert.equal(await context.showElectionExitModal(), 'keep');
            assert.equal(options.confirmLabel, 'Save as draft');
            assert.equal(options.discardLabel, 'Discard changes');
            assert.equal(options.cancelLabel, 'Keep editing');
        } finally {
            context.showConfirmModal = originalConfirm;
        }
    });

    await check('leaving setup honors keep save failure discard and successful save', async () => {
        for (const name of ['electionSetupIsDirty', 'cancelElectionSetup']) loadDashboardFunction(name);
        const originals = {
            electionSetupDraft: context.electionSetupDraft,
            electionSetupOriginalSnapshot: context.electionSetupOriginalSnapshot,
            electionSetupRequestId: context.electionSetupRequestId,
            wizardDraft: context.wizardDraft,
            wizardOriginalSnapshot: context.wizardOriginalSnapshot,
            setupEditingKey: context.setupEditingKey,
            showElectionExitModal: context.showElectionExitModal,
            saveElectionDayDraft: context.saveElectionDayDraft,
            loadElectionList: context.loadElectionList,
        };
        try {
            for (const scenario of [
                { choice: 'keep', saveResult: true, leaves: false, saves: 0, expectedSaves: 0 },
                { choice: 'save', saveResult: false, leaves: false, saves: 0, expectedSaves: 1 },
                { choice: 'save', saveResult: true, leaves: true, saves: 0, expectedSaves: 1 },
                { choice: 'discard', saveResult: true, leaves: true, saves: 0, expectedSaves: 0 },
            ]) {
                const setup = { title: 'Unsaved setup' };
                context.electionSetupDraft = setup;
                context.electionSetupOriginalSnapshot = '{}';
                context.showElectionExitModal = async () => scenario.choice;
                context.saveElectionDayDraft = async () => { scenario.saves++; return scenario.saveResult; };
                let loads = 0;
                context.loadElectionList = async () => { loads++; };
                await context.cancelElectionSetup();
                assert.equal(context.electionSetupDraft === null, scenario.leaves, `${scenario.choice} exit behavior`);
                assert.equal(scenario.saves, scenario.expectedSaves, 'save invocation count');
                assert.equal(loads, scenario.leaves ? 1 : 0);
            }
        } finally {
            Object.assign(context, originals);
        }
    });

    await check('grouped draft deletion confirms and removes only successful deletions', async () => {
        loadDashboardFunction('deleteElectionDayDraft');
        const originals = {
            electionDayDrafts: context.electionDayDrafts,
            showConfirmModal: context.showConfirmModal,
            fetch: context.fetch,
            renderElectionList: context.renderElectionList,
            showToast: context.showToast,
        };
        let request;
        let renders = 0;
        try {
            context.electionDayDrafts = [{ id: 7, title: 'Delete me' }, { id: 8, title: 'Keep me' }];
            context.showConfirmModal = async () => false;
            context.fetch = async () => { throw new Error('cancelled deletion must not fetch'); };
            context.renderElectionList = () => { renders++; };
            context.showToast = () => {};
            await context.deleteElectionDayDraft(7);
            assert.equal(context.electionDayDrafts.length, 2);

            context.showConfirmModal = async () => true;
            context.fetch = async (url, options) => {
                request = { url, options, body: JSON.parse(options.body) };
                return { ok: true, json: async () => ({ success: true }) };
            };
            await context.deleteElectionDayDraft(7);
            assert.equal(request.options.method, 'DELETE');
            assert.equal(request.body.draft_id, 7);
            assert.equal(request.body.confirm_delete, true);
            assert.deepEqual(Array.from(context.electionDayDrafts, draft => draft.id), [8]);
            assert.equal(renders, 1);

            context.fetch = async () => ({ ok: false, json: async () => ({ error: 'Delete failed.' }) });
            await context.deleteElectionDayDraft(8);
            assert.deepEqual(Array.from(context.electionDayDrafts, draft => draft.id), [8]);
        } finally {
            Object.assign(context, originals);
        }
    });

    await check('editable time changes refresh the setup schedule summary', () => {
        loadDashboardFunction('changeElectionSetupTime');
        const originalSetup = context.electionSetupDraft;
        const originalRender = context.renderElectionSetup;
        let renders = 0;
        try {
            context.electionSetupDraft = { startTime: '08:00', endTime: '17:00' };
            context.renderElectionSetup = () => { renders++; };
            context.changeElectionSetupTime('startTime', '09:30');
            context.changeElectionSetupTime('endTime', '18:45');
            assert.equal(context.electionSetupDraft.startTime, '09:30');
            assert.equal(context.electionSetupDraft.endTime, '18:45');
            assert.equal(renders, 2);
        } finally {
            context.electionSetupDraft = originalSetup;
            context.renderElectionSetup = originalRender;
        }
    });

    await check('late draft responses do not overwrite a newer setup', async () => {
        for (const name of ['organizationKey', 'organizationHasStartedElection', 'addDraftToSetup', 'openCreateElection', 'todayDateValue']) {
            loadDashboardFunction(name);
        }
        const originals = {
            currentElections: context.currentElections,
            fetch: context.fetch,
            electionSetupDraft: context.electionSetupDraft,
            electionSetupOriginalSnapshot: context.electionSetupOriginalSnapshot,
            electionSetupRequestId: context.electionSetupRequestId,
            activeSchoolYear: context.activeSchoolYear,
            schoolYearOptions: context.schoolYearOptions,
            wizardDraft: context.wizardDraft,
            wizardOriginalSnapshot: context.wizardOriginalSnapshot,
            setupEditingKey: context.setupEditingKey,
            electionCloneOpen: context.electionCloneOpen,
            electionCloneMode: context.electionCloneMode,
            electionCloneSourceId: context.electionCloneSourceId,
            electionCloneApplying: context.electionCloneApplying,
            electionCloneApplyingDraft: context.electionCloneApplyingDraft,
            organizationHasStartedElection: context.organizationHasStartedElection,
            electionPayloadFromDetail: context.electionPayloadFromDetail,
            renderElectionSetup: context.renderElectionSetup,
            showToast: context.showToast,
        };
        let resolveFetch;
        try {
            context.currentElections = [{ id: 1, status: 'draft', type: 'SSG', department: '' }];
            context.organizationHasStartedElection = () => false;
            context.electionPayloadFromDetail = () => ({ type: 'SSG', department: '', name: 'Late draft', positions: [] });
            context.fetch = () => new Promise(resolve => { resolveFetch = resolve; });
            context.renderElectionSetup = () => {};
            context.showToast = () => {};
            context.activeSchoolYear = null;
            context.schoolYearOptions = [];

            const pending = context.addDraftToSetup(1);
            context.openCreateElection();
            const newerSetup = context.electionSetupDraft;
            resolveFetch({ ok: true, json: async () => ({ id: 1, target_school_year_id: 10 }) });
            await pending;

            assert.equal(context.electionSetupDraft, newerSetup);
        } finally {
            Object.assign(context, originals);
        }
    });

    await check('failed start keeps Start disabled when ballots become incomplete', async () => {
        loadDashboardFunction('electionDayIsReady');
        loadDashboardFunction('fmtTimeOnly');
        loadDashboardFunction('startElectionDay');
        const originalDepartments = context.settingsData.departments;
        const originalSetup = context.electionSetupDraft;
        const originalStarting = context.electionDayStarting;
        const originalApplying = context.electionCloneApplying;
        const originalConfirm = context.showConfirmModal;
        const originalToast = context.showToast;
        const originalFetch = context.fetch;
        const originalButton = elements.startElectionDayButton;
        let resolveFetch;
        try {
            context.settingsData.departments = [];
            context.electionSetupDraft = {
                startDate: '2026-11-26',
                startTime: '08:00',
                endTime: '17:00',
                targetSchoolYearId: 10,
                selectedOrganizations: ['SSG'],
                elections: {
                    SSG: {
                        type: 'SSG',
                        department: '',
                        name: 'SSG Election',
                        resultsVisibility: 'after',
                        partiesEnabled: false,
                        parties: [],
                        positions: [{
                            title: 'President',
                            winner_count: 1,
                            candidate_limit: null,
                            year_restriction: '',
                            candidates: [{ name: 'Candidate', photo: '', candidate_year: '', department: '', platform: '', party: '' }],
                        }],
                    },
                },
            };
            context.electionDayStarting = false;
            context.electionCloneApplying = false;
            context.showConfirmModal = async () => true;
            context.showToast = () => {};
            context.fetch = () => new Promise(resolve => { resolveFetch = resolve; });
            const button = { disabled: false, textContent: '', innerHTML: '' };
            elements.startElectionDayButton = button;

            const pending = context.startElectionDay();
            await new Promise(resolve => setImmediate(resolve));
            assert.equal(button.disabled, true);
            context.electionSetupDraft.elections.SSG.positions[0].candidates[0].name = '';
            resolveFetch({ ok: false, json: async () => ({ error: 'Start rejected.' }) });
            await pending;

            assert.equal(context.electionDayStarting, false);
            assert.equal(button.disabled, true);
            assert.equal(button.textContent, 'Start election day');
        } finally {
            context.settingsData.departments = originalDepartments;
            context.electionSetupDraft = originalSetup;
            context.electionDayStarting = originalStarting;
            context.electionCloneApplying = originalApplying;
            context.showConfirmModal = originalConfirm;
            context.showToast = originalToast;
            context.fetch = originalFetch;
            if (originalButton === undefined) delete elements.startElectionDayButton;
            else elements.startElectionDayButton = originalButton;
        }
    });

    await check('resumed drafts save latest changes then publish by draft ID', async () => {
        for (const name of ['electionDayIsReady', 'fmtTimeOnly', 'startElectionDay']) loadDashboardFunction(name);
        const originals = {
            settingsData: context.settingsData,
            electionSetupDraft: context.electionSetupDraft,
            electionSetupOriginalSnapshot: context.electionSetupOriginalSnapshot,
            electionDayDrafts: context.electionDayDrafts,
            electionDayStarting: context.electionDayStarting,
            electionCloneApplying: context.electionCloneApplying,
            showConfirmModal: context.showConfirmModal,
            showToast: context.showToast,
            fetch: context.fetch,
            saveElectionDayDraft: context.saveElectionDayDraft,
            loadElectionList: context.loadElectionList,
        };
        const originalButton = elements.startElectionDayButton;
        let request;
        let saveOptions;
        let loads = 0;
        const makeSetup = () => ({
            id: 44,
            title: 'Resumed day',
            startDate: '2026-12-01',
            startTime: '08:00',
            endTime: '17:00',
            targetSchoolYearId: 10,
            selectedOrganizations: ['SSG'],
            elections: { SSG: readyBallot('Resumed SSG') },
        });
        try {
            context.settingsData = { ...context.settingsData, departments: [] };
            context.electionDayStarting = false;
            context.electionCloneApplying = false;
            context.showConfirmModal = async () => true;
            context.showToast = () => {};
            context.saveElectionDayDraft = async options => { saveOptions = options; return true; };
            context.loadElectionList = async () => { loads++; };
            elements.startElectionDayButton = { disabled: false, textContent: '', innerHTML: '' };

            context.electionSetupDraft = makeSetup();
            context.electionSetupOriginalSnapshot = JSON.stringify(context.electionSetupDraft);
            context.electionDayDrafts = [{ id: 44, title: 'Resumed day' }];
            context.fetch = async (url, options) => {
                request = { url, options, body: JSON.parse(options.body) };
                return { ok: true, json: async () => ({ success: true, ids: [55] }) };
            };
            await context.startElectionDay();
            assert.equal(saveOptions.quiet, true);
            assert.deepEqual(Object.keys(saveOptions), ['quiet']);
            assert.equal(request.body.action, 'publish');
            assert.equal(request.body.draft_id, 44);
            assert.equal(request.body.csrf_token, 'test-csrf');
            assert.ok(!('elections' in request.body), 'resumed drafts publish saved server state');
            assert.ok(!('start_date' in request.body), 'resumed drafts do not bypass the grouped publish route');
            assert.equal(context.electionSetupDraft, null);
            assert.equal(context.electionDayDrafts.length, 0);
            assert.equal(loads, 1);

            const unsavedSetup = makeSetup();
            context.electionSetupDraft = unsavedSetup;
            context.electionSetupOriginalSnapshot = JSON.stringify(unsavedSetup);
            context.electionDayDrafts = [{ id: 44, title: 'Resumed day' }];
            context.saveElectionDayDraft = async () => false;
            request = undefined;
            await context.startElectionDay();
            assert.equal(request, undefined, 'a failed draft save must not publish');
            assert.equal(context.electionSetupDraft, unsavedSetup);
            assert.equal(context.electionDayDrafts.length, 1);
            assert.equal(loads, 1);

            const failedSetup = makeSetup();
            context.electionSetupDraft = failedSetup;
            context.electionSetupOriginalSnapshot = JSON.stringify(failedSetup);
            context.electionDayDrafts = [{ id: 44, title: 'Resumed day' }];
            context.saveElectionDayDraft = async () => true;
            context.fetch = async () => ({ ok: false, json: async () => ({ error: 'Publish rejected.' }) });
            await context.startElectionDay();
            assert.equal(context.electionSetupDraft, failedSetup);
            assert.equal(context.electionDayDrafts.length, 1);
            assert.equal(loads, 1);
        } finally {
            Object.assign(context, originals);
            if (originalButton === undefined) delete elements.startElectionDayButton;
            else elements.startElectionDayButton = originalButton;
        }
    });

    await check('fresh setup selects all organizations and dims unchecked rows', () => {
        for (const name of ['electionDayIsReady', 'setupOrganizations', 'organizationHasStartedElection', 'schoolYearForSetup', 'electionCloneSources', 'electionClonePickerHTML', 'updateElectionDateDisplay', 'toggleSetupOrganization', 'toggleAllOrganizations', 'openCreateElection', 'renderElectionSetup', 'todayDateValue']) {
            loadDashboardFunction(name);
        }
        const originalElections = context.currentElections;
        const originalSetup = context.electionSetupDraft;
        const originalWizard = context.wizardDraft;
        const originalWizardSnapshot = context.wizardOriginalSnapshot;
        const originalEditingKey = context.setupEditingKey;
        try {
            context.currentElections = [];
            context.openCreateElection();
            context.electionSetupDraft.elections.SSG = {
                type: 'SSG', department: '', name: 'SSG Election',
                positions: [{ title: 'President', candidates: [{ name: 'Candidate' }] }],
            };
            context.renderElectionSetup();
            const html = elements.electionSetupView.innerHTML;
            assert.deepEqual(Array.from(context.electionSetupDraft.selectedOrganizations), ['SSG', `DSG:${departmentPayload}`, 'DSG:Second Faculty']);
            assert.match(html, /id="selectAllOrganizations"[^>]*checked/);
            const organizationCheckboxes = html.match(/<input class="setup-organization-select"[^>]*>/g) || [];
            assert.equal(organizationCheckboxes.length, 3);
            assert.ok(organizationCheckboxes.some(checkbox => checkbox.includes(`data-setup-organization="DSG:${escapedDepartment}"`)), 'organization keys must use escaped data attributes');
            assert.ok(organizationCheckboxes.every(checkbox => checkbox.includes('onchange="toggleSetupOrganization(this.dataset.setupOrganization, this.checked)"')), 'organization checkbox handlers must read escaped data attributes');
            assert.ok(!html.includes(departmentPayload), 'stored faculty codes must never be interpolated into inline JavaScript');
            assert.match(html, /id="electionDayTitle"/);
            const saveDraftButton = html.match(/<button id="saveElectionDayDraftButton"[^>]*>/)?.[0] || '';
            assert.ok(saveDraftButton.includes('onclick="saveElectionDayDraft()"'), 'setup exposes Save as draft');
            assert.ok(!saveDraftButton.includes('disabled'), 'incomplete setups can still be saved as drafts');
            assert.ok(html.includes('<strong>1</strong><span>of 3 selected ready</span>'));
            assert.equal((html.match(/setup-organization unselected/g) || []).length, 0);
            context.toggleSetupOrganization('DSG:Second Faculty', false);
            assert.equal((elements.electionSetupView.innerHTML.match(/setup-organization unselected/g) || []).length, 1);
            assert.match(elements.electionSetupView.innerHTML, /data-setup-organization="DSG:Second Faculty"[^>]*disabled/);
            context.toggleAllOrganizations(false);
            assert.equal(context.electionDayIsReady(), false);
            assert.ok(elements.electionSetupView.innerHTML.includes('<strong>0</strong><span>of 0 selected ready</span>'));
            context.toggleSetupOrganization('SSG', true);
            assert.equal(context.electionDayIsReady(), true);
            assert.ok(elements.electionSetupView.innerHTML.includes('<strong>1</strong><span>of 1 selected ready</span>'));
        } finally {
            context.currentElections = originalElections;
            context.electionSetupDraft = originalSetup;
            context.wizardDraft = originalWizard;
            context.wizardOriginalSnapshot = originalWizardSnapshot;
            context.setupEditingKey = originalEditingKey;
        }
    });

    await check('election time fields open the editor from the whole display and stay read-only', () => {
        loadDashboardFunction('openElectionTimePicker');
        const originalSetup = context.electionSetupDraft;
        const originalInputs = {
            electionStartTime: elements.electionStartTime,
            electionEndTime: elements.electionEndTime,
        };
        try {
            context.electionSetupDraft = {
                id: null,
                title: 'Time picker check',
                startDate: '2026-11-30',
                startTime: '08:00',
                endTime: '17:00',
                targetSchoolYearId: 10,
                selectedOrganizations: [],
                elections: {},
            };
            context.renderElectionSetup();
            const html = elements.electionSetupView.innerHTML;
            const displayButtons = html.match(/<button type="button" class="election-time-display"[^>]*>/g) || [];
            const fields = [
                { id: 'electionStartTime', display: '8:00 AM' },
                { id: 'electionEndTime', display: '5:00 PM' },
            ];
            for (const field of fields) {
                const inputTag = html.match(new RegExp(`<input class="native-time-picker" id="${field.id}"[^>]*>`))?.[0] || '';
                const buttonTag = displayButtons.find(tag => tag.includes(`onclick="openElectionTimePicker('${field.id}')"`)) || '';
                assert.ok(inputTag, `${field.id} keeps a native picker target`);
                assert.match(inputTag, /tabindex="-1"/, `${field.id} cannot receive direct keyboard editing`);
                assert.match(inputTag, /aria-hidden="true"/, `${field.id} is not exposed as an editable field`);
                assert.ok(inputTag.includes(`onchange="changeElectionSetupTime('${field.id === 'electionStartTime' ? 'startTime' : 'endTime'}', this.value)"`), `${field.id} preserves time state updates`);
                assert.ok(buttonTag.includes(`aria-labelledby="${field.id}Label ${field.id}Display"`), `${field.id} display has an accessible label`);
                assert.ok(html.includes(`>${field.display}</output>`), `${field.id} shows its readable time`);
            }
            assert.equal((html.match(/class="election-time-display"/g) || []).length, 2, 'both fields use non-editable display buttons');
            assert.ok(html.includes('onclick="openElectionTimePicker(\'electionStartTime\')"'), 'start display opens the native editor');
            assert.ok(html.includes('onclick="openElectionTimePicker(\'electionEndTime\')"'), 'end display opens the native editor');
            assert.ok(html.includes('>8:00 AM</output>') && html.includes('>5:00 PM</output>'), 'displays use readable written times');

            const opened = [];
            for (const field of fields) {
                elements[field.id] = {
                    showPicker() { opened.push(field.id); },
                    focus() { throw new Error('native picker should not need fallback focus'); },
                    click() { throw new Error('native picker should not need fallback click'); },
                };
                context.openElectionTimePicker(field.id);
            }
            assert.deepEqual(opened, fields.map(field => field.id), 'each display click opens its own native editor');
        } finally {
            context.electionSetupDraft = originalSetup;
            for (const [id, input] of Object.entries(originalInputs)) {
                if (input === undefined) delete elements[id];
                else elements[id] = input;
            }
        }
    });

    await check('clone picker defaults to positions and candidates lock positions', () => {
        for (const name of ['electionCloneSources', 'openElectionClonePicker', 'toggleElectionCloneOption', 'electionClonePickerHTML']) loadDashboardFunction(name);
        const originalSetup = context.electionSetupDraft;
        const originalRender = context.renderElectionSetup;
        try {
            context.electionSetupDraft = { targetSchoolYearId: 10 };
            context.renderElectionSetup = () => {};
            context.openElectionClonePicker();
            assert.deepEqual(JSON.parse(JSON.stringify(context.electionCloneOptions)), { name: false, positions: true, candidates: false });
            const html = context.electionClonePickerHTML();
            assert.ok(html.includes('Copy from past election'));
            assert.ok(html.includes('Election name'));
            assert.ok(html.includes('Positions'));
            assert.ok(html.includes('Candidates'));
            assert.ok(html.includes('(Copy)'));
            context.toggleElectionCloneOption('candidates', true);
            assert.equal(context.electionCloneOptions.positions, true);
            context.toggleElectionCloneOption('positions', false);
            assert.equal(context.electionCloneOptions.positions, true);
            context.toggleElectionCloneOption('candidates', false);
            context.toggleElectionCloneOption('positions', false);
            assert.equal(context.electionCloneOptions.positions, false);
        } finally {
            context.electionSetupDraft = originalSetup;
            context.renderElectionSetup = originalRender;
        }
    });

    await check('clone sources group terminal election days and exclude the target year', () => {
        loadDashboardFunction('electionCloneSources');
        const originalYears = context.schoolYearOptions;
        const originalElections = context.currentElections;
        const originalSetup = context.electionSetupDraft;
        try {
            context.schoolYearOptions = [
                { id: 10, label: '2026-2027', start_year: 2026 },
                { id: 9, label: '2025-2026', start_year: 2025 },
                { id: 8, label: '2024-2025', start_year: 2024 },
            ];
            context.currentElections = [
                { id: 1, name: 'Current SSG', type: 'SSG', status: 'closed', target_school_year_id: 10, start_date: '2026-11-01 08:00:00' },
                { id: 2, name: 'Past SSG', type: 'SSG', status: 'ended', target_school_year_id: 9, start_date: '2025-11-01 08:00:00' },
                { id: 3, name: 'Past IT', type: 'DSG', department: 'IT', status: 'archived', target_school_year_id: 9, start_date: '2025-11-02 08:00:00' },
                { id: 4, name: 'Ongoing', type: 'SSG', status: 'ongoing', target_school_year_id: 8 },
                { id: 5, name: 'Paused', type: 'SSG', status: 'paused', target_school_year_id: 8 },
            ];
            context.electionSetupDraft = { targetSchoolYearId: 10 };
            context.electionCloneMode = 'school-year';
            assert.deepEqual(Array.from(context.electionCloneSources(), source => source.value), ['9']);
            context.electionCloneMode = 'election';
            const sources = Array.from(context.electionCloneSources());
            assert.deepEqual(sources.map(source => source.value), ['3', '2']);
            assert.ok(sources.every(source => source.group));
        } finally {
            context.schoolYearOptions = originalYears;
            context.currentElections = originalElections;
            context.electionSetupDraft = originalSetup;
        }
    });

    await check('selected readiness ignores incomplete unchecked organizations', () => {
        loadDashboardFunction('electionDayIsReady');
        const originalDepartments = context.settingsData.departments;
        const originalSetup = context.electionSetupDraft;
        try {
            context.settingsData.departments = [{ code: 'IT', name: 'Information Technology' }];
            context.electionSetupDraft = {
                selectedOrganizations: ['SSG'],
                elections: {
                    SSG: { type: 'SSG', department: '', positions: [{ title: 'President', candidates: [{ name: 'Candidate' }] }] },
                    'DSG:IT': { type: 'DSG', department: 'IT', positions: [{ title: '', candidates: [] }] },
                },
            };
            assert.equal(context.electionDayIsReady(), true);
            context.electionSetupDraft.selectedOrganizations.push('DSG:IT');
            assert.equal(context.electionDayIsReady(), false);
            context.electionSetupDraft.selectedOrganizations = [];
            assert.equal(context.electionDayIsReady(), false);
        } finally {
            context.settingsData.departments = originalDepartments;
            context.electionSetupDraft = originalSetup;
        }
    });

    await check('school-year cloning copies matching selected ballots and leaves others untouched', async () => {
        for (const name of ['blankElectionBallot', 'clonedElectionPositions', 'electionCloneSources', 'organizationHasStartedElection', 'applyElectionClone']) loadDashboardFunction(name);
        const originalDepartments = context.settingsData.departments;
        const originalElections = context.currentElections;
        const originalSetup = context.electionSetupDraft;
        const originalYear = context.schoolYearForSetup;
        const originalYears = context.schoolYearOptions;
        const originalCache = context.electionDetailsCache;
        const originalRender = context.renderElectionSetup;
        try {
            context.settingsData.departments = [{ code: 'IT', name: 'Information Technology' }, { code: 'Other', name: 'Other Faculty' }];
            context.currentElections = [
                { id: 1, name: 'Old SSG', type: 'SSG', department: '', status: 'ended', target_school_year_id: 9, start_date: '2025-10-01 08:00:00' },
                { id: 2, name: 'Latest SSG', type: 'SSG', department: '', status: 'closed', target_school_year_id: 9, start_date: '2025-11-01 08:00:00' },
                { id: 4, name: 'IT DSG', type: 'DSG', department: 'IT', status: 'archived', target_school_year_id: 9, start_date: '2025-11-02 08:00:00' },
            ];
            context.schoolYearForSetup = () => ({ id: 10, label: '2026-2027' });
            context.schoolYearOptions = [{ id: 10, label: '2026-2027', start_year: 2026 }, { id: 9, label: '2025-2026', start_year: 2025 }];
            context.electionSetupDraft = {
                targetSchoolYearId: 10,
                selectedOrganizations: ['SSG', 'DSG:IT'],
                elections: {
                    SSG: { id: 77, type: 'SSG', department: '', name: 'Custom SSG', resultsVisibility: 'always', partiesEnabled: true, parties: ['Independent'], positions: [{ title: 'Old', candidates: [{ name: 'Existing' }] }] },
                    'DSG:Other': { type: 'DSG', department: 'Other', name: 'Keep unmatched', positions: [{ title: 'Keep', candidates: [{ name: 'Keep candidate' }] }] },
                },
            };
            const unmatched = JSON.stringify(context.electionSetupDraft.elections['DSG:Other']);
            context.electionDetailsCache = {
                2: { id: 2, positions: [{ title: 'President', winner_count: 2, candidate_limit: 3, year_restriction: '4th Year', candidates: [{ name: 'Private SSG', vote_count: 50 }] }] },
                4: { id: 4, positions: [{ title: 'Governor', winner_count: 1, candidates: [{ name: 'Private IT', photo: 'private.jpg' }] }] },
            };
            context.electionCloneMode = 'school-year';
            context.electionCloneSourceId = '9';
            context.electionCloneOptions = { name: false, positions: true, candidates: false };
            context.electionCloneApplying = false;
            context.renderElectionSetup = () => {};
            await context.applyElectionClone();
            const ssg = context.electionSetupDraft.elections.SSG;
            const dsg = context.electionSetupDraft.elections['DSG:IT'];
            assert.equal(ssg.name, 'Custom SSG');
            assert.equal(ssg.resultsVisibility, 'always');
            assert.equal(ssg.partiesEnabled, true);
            assert.equal(ssg.positions[0].title, 'President');
            assert.equal(ssg.positions[0].candidate_limit, 3);
            assert.equal(ssg.positions[0].candidates.length, 2);
            assert.ok(ssg.positions[0].candidates.every(candidate => candidate.name === '' && !('vote_count' in candidate)));
            assert.equal(dsg.name, 'IT (DSG) Election 2026-2027');
            assert.equal(dsg.targetSchoolYearLabel, '2026-2027');
            assert.equal(dsg.positions[0].title, 'Governor');
            assert.equal(dsg.positions[0].candidates[0].department, 'IT');
            assert.equal(dsg.positions[0].candidates[0].name, '');
            assert.equal(JSON.stringify(context.electionSetupDraft.elections['DSG:Other']), unmatched);
        } finally {
            context.settingsData.departments = originalDepartments;
            context.currentElections = originalElections;
            context.electionSetupDraft = originalSetup;
            context.schoolYearForSetup = originalYear;
            context.schoolYearOptions = originalYears;
            context.electionDetailsCache = originalCache;
            context.renderElectionSetup = originalRender;
        }
    });

    await check('failed clone fetching changes no ballots', async () => {
        for (const name of ['blankElectionBallot', 'clonedElectionPositions', 'electionCloneSources', 'organizationHasStartedElection', 'applyElectionClone']) loadDashboardFunction(name);
        const originalDepartments = context.settingsData.departments;
        const originalElections = context.currentElections;
        const originalSetup = context.electionSetupDraft;
        const originalCache = context.electionDetailsCache;
        const originalYears = context.schoolYearOptions;
        const originalFetch = context.fetch;
        const originalRender = context.renderElectionSetup;
        try {
            context.settingsData.departments = [{ code: 'IT', name: 'Information Technology' }];
            context.currentElections = [
                { id: 1, type: 'SSG', department: '', status: 'closed', target_school_year_id: 9 },
                { id: 2, type: 'DSG', department: 'IT', status: 'closed', target_school_year_id: 9 },
            ];
            context.electionSetupDraft = { targetSchoolYearId: 10, selectedOrganizations: ['SSG', 'DSG:IT'], elections: {} };
            context.schoolYearOptions = [{ id: 10, label: '2026-2027', start_year: 2026 }, { id: 9, label: '2025-2026', start_year: 2025 }];
            const before = JSON.stringify(context.electionSetupDraft);
            context.electionDetailsCache = {};
            let requests = 0;
            context.fetch = async () => {
                requests++;
                if (requests === 2) throw new Error('Network failure');
                return { ok: true, json: async () => ({ positions: [{ title: 'President', winner_count: 1 }] }) };
            };
            context.electionCloneMode = 'school-year';
            context.electionCloneSourceId = '9';
            context.electionCloneOptions = { name: false, positions: true, candidates: false };
            context.electionCloneApplying = false;
            context.renderElectionSetup = () => {};
            await context.applyElectionClone();
            assert.equal(requests, 2);
            assert.equal(JSON.stringify(context.electionSetupDraft), before);
            assert.equal(context.electionCloneApplying, false);
        } finally {
            context.settingsData.departments = originalDepartments;
            context.currentElections = originalElections;
            context.electionSetupDraft = originalSetup;
            context.electionDetailsCache = originalCache;
            context.schoolYearOptions = originalYears;
            context.fetch = originalFetch;
            context.renderElectionSetup = originalRender;
        }
    });

    await check('candidate cloning copies identity fields but never vote data', async () => {
        for (const name of ['blankElectionBallot', 'clonedElectionPositions', 'electionCloneSources', 'organizationHasStartedElection', 'applyElectionClone']) loadDashboardFunction(name);
        const originalSetup = context.electionSetupDraft;
        const originalElections = context.currentElections;
        const originalCache = context.electionDetailsCache;
        const originalRender = context.renderElectionSetup;
        try {
            context.currentElections = [{ id: 8, name: 'Past SSG', type: 'SSG', department: '', status: 'closed', start_date: '2025-11-01 08:00:00' }];
            context.electionSetupDraft = { targetSchoolYearId: 10, selectedOrganizations: ['SSG'], elections: {} };
            context.electionDetailsCache = { 8: { id: 8, positions: [{ title: 'President', winner_count: 1, candidates: [{ name: 'Past Candidate', photo: 'data:image/png;base64,AA==', candidate_year: '4th Year', department: 'IT', platform: 'Platform', party: 'Party', vote_count: 99 }] }] } };
            context.electionCloneMode = 'election';
            context.electionCloneSourceId = '8';
            context.electionCloneOptions = { name: true, positions: true, candidates: true };
            context.electionCloneApplying = false;
            context.renderElectionSetup = () => {};
            await context.applyElectionClone();
            const ballot = context.electionSetupDraft.elections.SSG;
            assert.equal(ballot.name, 'Past SSG (Copy)');
            const candidate = ballot.positions[0].candidates[0];
            assert.equal(candidate.name, 'Past Candidate');
            assert.equal(candidate.photo, 'data:image/png;base64,AA==');
            assert.equal(candidate.candidate_year, '4th Year');
            assert.equal(candidate.department, 'IT');
            assert.equal(candidate.platform, 'Platform');
            assert.equal(candidate.party, 'Party');
            assert.ok(!('vote_count' in candidate));
        } finally {
            context.electionSetupDraft = originalSetup;
            context.currentElections = originalElections;
            context.electionDetailsCache = originalCache;
            context.renderElectionSetup = originalRender;
        }
    });

    await check('stale clone requests cannot disable a newer setup', async () => {
        for (const name of ['blankElectionBallot', 'electionCloneSources', 'organizationHasStartedElection', 'applyElectionClone', 'openCreateElection', 'todayDateValue']) loadDashboardFunction(name);
        const originalDepartments = context.settingsData.departments;
        const originals = {
            schoolYearOptions: context.schoolYearOptions, currentElections: context.currentElections,
            electionSetupDraft: context.electionSetupDraft, electionSetupOriginalSnapshot: context.electionSetupOriginalSnapshot,
            electionDetailsCache: context.electionDetailsCache, electionCloneOpen: context.electionCloneOpen,
            electionCloneMode: context.electionCloneMode, electionCloneSourceId: context.electionCloneSourceId,
            electionCloneApplying: context.electionCloneApplying, electionCloneApplyingDraft: context.electionCloneApplyingDraft,
            activeSchoolYear: context.activeSchoolYear, wizardDraft: context.wizardDraft,
            wizardOriginalSnapshot: context.wizardOriginalSnapshot, setupEditingKey: context.setupEditingKey,
            fetch: context.fetch, showConfirmModal: context.showConfirmModal,
            renderElectionSetup: context.renderElectionSetup, showToast: context.showToast,
        };
        const resolvers = [];
        try {
            context.settingsData.departments = [];
            context.currentElections = [{ id: 1, type: 'SSG', department: '', status: 'closed', start_date: '2025-11-13 08:00:00' }];
            context.electionSetupDraft = { targetSchoolYearId: 10, selectedOrganizations: ['SSG'], elections: {} };
            context.electionDetailsCache = {};
            context.electionCloneMode = 'election';
            context.electionCloneSourceId = '1';
            context.electionCloneOptions = { name: false, positions: true, candidates: false };
            context.electionCloneApplying = false;
            context.electionCloneApplyingDraft = null;
            context.activeSchoolYear = null;
            context.renderElectionSetup = () => {};
            context.fetch = () => new Promise(resolve => resolvers.push(resolve));
            const oldApply = context.applyElectionClone();
            assert.equal(context.electionCloneApplying, true);
            context.openCreateElection();
            assert.equal(context.electionCloneApplying, false);
            context.electionCloneMode = 'election';
            context.electionCloneSourceId = '1';
            const newApply = context.applyElectionClone();
            assert.equal(context.electionCloneApplying, true);
            resolvers[0]({ ok: true, json: async () => ({ positions: [{ title: 'Old', winner_count: 1 }] }) });
            await oldApply;
            assert.equal(context.electionCloneApplying, true);
            resolvers[1]({ ok: true, json: async () => ({ positions: [{ title: 'New', winner_count: 1 }] }) });
            await newApply;
            assert.equal(context.electionCloneApplying, false);
            assert.equal(context.electionCloneApplyingDraft, null);
        } finally {
            context.settingsData.departments = originalDepartments;
            Object.assign(context, originals);
        }
    });

    await check('cancelling clone overwrite leaves configured ballots unchanged', async () => {
        for (const name of ['blankElectionBallot', 'clonedElectionPositions', 'electionCloneSources', 'organizationHasStartedElection', 'applyElectionClone']) loadDashboardFunction(name);
        const originalSetup = context.electionSetupDraft;
        const originalElections = context.currentElections;
        const originalCache = context.electionDetailsCache;
        const originalConfirm = context.showConfirmModal;
        const originalRender = context.renderElectionSetup;
        try {
            context.currentElections = [{ id: 1, type: 'SSG', department: '', status: 'closed' }];
            context.electionSetupDraft = { targetSchoolYearId: 10, selectedOrganizations: ['SSG'], elections: { SSG: { type: 'SSG', department: '', name: 'Keep me', positions: [{ title: 'Original', candidates: [{ name: 'Original candidate' }] }] } } };
            const before = JSON.stringify(context.electionSetupDraft);
            context.electionDetailsCache = { 1: { id: 1, positions: [{ title: 'Replacement', winner_count: 1 }] } };
            context.electionCloneMode = 'election';
            context.electionCloneSourceId = '1';
            context.electionCloneOptions = { name: false, positions: true, candidates: false };
            context.electionCloneApplying = false;
            let confirmOptions;
            context.showConfirmModal = async options => { confirmOptions = options; return false; };
            context.renderElectionSetup = () => {};
            await context.applyElectionClone();
            assert.equal(JSON.stringify(context.electionSetupDraft), before);
            assert.match(confirmOptions.message, /overwrite/i);
        } finally {
            context.electionSetupDraft = originalSetup;
            context.currentElections = originalElections;
            context.electionDetailsCache = originalCache;
            context.showConfirmModal = originalConfirm;
            context.renderElectionSetup = originalRender;
        }
    });

    await check('position year restrictions escape stored year-level names', () => {
        assertSafeYearOption(context.wizardStep1HTML());
    });

    await check('candidate year selectors escape stored year-level names', () => {
        assertSafeYearOption(context.wizardStep2HTML());
    });

    await check('student year filters escape stored year-level names', async () => {
        await context.renderStudentList();
        assertSafeYearOption(elements['panel-students'].innerHTML);
    });

    await check('student toolbar labels every control and limits programs to the selected faculty', async () => {
        const originals = {
            settingsData: context.settingsData,
            fetchStudents: context.fetchStudents,
            departmentOptions: context.departmentOptions,
            studentFilters: context.studentFilters,
            studentPage: context.studentPage,
        };
        try {
            context.departmentOptions = [departmentPayload, 'Second Faculty'];
            context.settingsData = {
                ...originals.settingsData,
                programs: [
                    { id: 9, department_id: 7, name: 'Computing' },
                    { id: 10, department_id: 8, name: 'Business' },
                    { id: 11, department_id: 8, name: 'Hospitality' },
                ],
            };
            context.fetchStudents = async () => [];
            context.studentFilters = { search: '', department: '', year: '', program: '', account: '' };
            context.studentPage = 1;
            await context.renderStudentList();
            let html = elements['panel-students'].innerHTML;
            const search = html.match(/<label class="([^"]*roster-search[^"]*)"><span>Search<\/span>(<input\b[^>]*>)/);
            assert.ok(search && search[1].includes('filter-field'), 'search uses the shared visible-label field pattern');
            assert.match(search[2], /\btype="search"/, 'search uses the non-login search input type');
            assert.match(search[2], /\bid="stuSearch"/, 'search keeps its stable roster id');
            assert.match(search[2], /\bname="student-filter-query"/, 'search uses a filter-specific field name');
            assert.match(search[2], /\bautocomplete="off"/, 'search disables browser autocomplete');
            assert.match(search[2], /\bdata-form-type="other"/, 'search identifies itself as a non-login field');
            assert.doesNotMatch(search[2], /\btype="text"/, 'search is not classified as a credential-style text field');
            assert.ok(html.indexOf('aria-label="Filter by faculty"') < html.indexOf('aria-label="Filter by program"'), 'program follows faculty');
            assert.ok(html.indexOf('aria-label="Filter by program"') < html.indexOf('aria-label="Filter by year level"'), 'program precedes year level');
            assert.match(html, /<option value="">All programs<\/option>/);
            assert.match(html, /value="9"[^>]*>Computing<\/option>/);
            assert.match(html, /value="10"[^>]*>Business<\/option>/);
            assert.match(html, /value="11"[^>]*>Hospitality<\/option>/);

            context.studentFilters.department = 'Second Faculty';
            await context.renderStudentList();
            html = elements['panel-students'].innerHTML;
            assert.ok(!html.includes('value="9"'), 'another faculty program is excluded');
            assert.match(html, /value="10"[^>]*>Business<\/option>/);
            assert.match(html, /value="11"[^>]*>Hospitality<\/option>/);
        } finally {
            context.settingsData = originals.settingsData;
            context.fetchStudents = originals.fetchStudents;
            context.departmentOptions = originals.departmentOptions;
            context.studentFilters = originals.studentFilters;
            context.studentPage = originals.studentPage;
        }
    });

    await check('program filtering combines with faculty and updates the matching-record count', async () => {
        const originals = {
            fetchStudents: context.fetchStudents,
            studentFilters: context.studentFilters,
            studentPage: context.studentPage,
        };
        const students = [
            { id: 1, student_id: '2026001', name: 'Ana Cruz', department: 'IT', program_id: 9, program: 'Computing', year_level: '1st Year', status: 'active', account_status: 'normal' },
            { id: 2, student_id: '2026002', name: 'Ben Santos', department: 'IT', program_id: 9, program: 'Computing', year_level: '2nd Year', status: 'active', account_status: 'normal' },
            { id: 3, student_id: '2026003', name: 'Carla Reyes', department: 'Business', program_id: 10, program: 'Business', year_level: '1st Year', status: 'active', account_status: 'normal' },
        ];
        try {
            context.fetchStudents = async () => students;
            context.studentFilters = { search: '', department: '', year: '', program: '9', account: '' };
            context.studentPage = 1;
            await context.renderStudentList();
            let html = elements['panel-students'].innerHTML;
            assert.ok(html.includes('2 matching records'));
            assert.ok(html.includes('2026001') && html.includes('2026002'));
            assert.ok(!html.includes('2026003'));

            context.studentFilters.department = 'Business';
            context.studentFilters.program = '10';
            await context.renderStudentList();
            html = elements['panel-students'].innerHTML;
            assert.ok(html.includes('1 matching record'));
            assert.ok(html.includes('2026003') && !html.includes('2026001'));
        } finally {
            context.fetchStudents = originals.fetchStudents;
            context.studentFilters = originals.studentFilters;
            context.studentPage = originals.studentPage;
        }
    });

    await check('changing faculty clears the selected program before rerendering', async () => {
        const originals = {
            fetchStudents: context.fetchStudents,
            renderStudentList: context.renderStudentList,
            studentFilters: context.studentFilters,
            studentPage: context.studentPage,
        };
        try {
            context.fetchStudents = async () => [];
            context.studentFilters = { search: '', department: 'IT', year: '', program: '9', account: '' };
            context.studentPage = 1;
            await context.renderStudentList();
            const handler = elements['panel-students'].innerHTML.match(/<select aria-label="Filter by faculty" onchange="([^"]+)"/)?.[1];
            assert.ok(handler, 'faculty filter exposes its change handler');
            context.renderStudentList = async () => {};
            vm.runInContext(`(function(){ ${handler} }).call({ value: 'Business' })`, context);
            assert.equal(context.studentFilters.department, 'Business');
            assert.equal(context.studentFilters.program, '');
            assert.equal(context.studentPage, 1);
        } finally {
            context.fetchStudents = originals.fetchStudents;
            context.renderStudentList = originals.renderStudentList;
            context.studentFilters = originals.studentFilters;
            context.studentPage = originals.studentPage;
        }
    });

    await check('student roster hides ballot data and labels every mobile field explicitly', async () => {
        const student = {
            id: 42,
            student_id: '202614385',
            name: 'Albert Gutierrez',
            email: '202614385@student.acc.edu.ph',
            program_id: 9,
            program: 'BS Business Administration',
            department: 'Faculty of Business and Management Education',
            school_year_id: 3,
            school_year_label: '2026-2027',
            year_level: '1st Year',
            vote_count: 98765,
            has_voted: 1,
            voted_election_ids: [1, 2],
            status: 'active',
            account_status: 'normal',
        };
        context.fetchStudents = async () => [student];
        context.studentFilters = { search: '', department: '', program: '', schoolYear: '', year: '', account: '' };
        context.studentPage = 1;
        await context.renderStudentList();
        const html = elements['panel-students'].innerHTML;
        const row = html.match(/<tbody>\s*<tr>([\s\S]*?)<\/tr>\s*<\/tbody>/)?.[1];
        assert.ok(row, 'student row renders');
        assert.ok(html.includes('<th scope="col" class="student-actions">Actions</th>'), 'actions header carries its alignment class');
        assert.ok(row.includes('<td data-label="Actions" class="student-actions">'), 'actions cell matches the header alignment');
        for (const label of ['Student ID', 'School year started', 'Year level']) {
            assert.ok(row.includes(`<td data-label="${label}" class="student-nowrap"`), `${label} stays on one line`);
        }
        for (const label of ['Access Status', 'Student Status']) {
            assert.ok(row.includes(`<td data-label="${label}" title=`), `${label} renders as plain text without a badge class`);
            assert.ok(!row.includes(`<td data-label="${label}" class="student-nowrap"`), `${label} has no compact badge class`);
        }
        const cells = [...row.matchAll(/<td data-label="([^"]+)"[^>]*>([\s\S]*?)<\/td>/g)].map(match => [
            match[1],
            match[2].replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim(),
        ]);
        assert.deepEqual(cells.map(cell => cell[0]), [
            'Student ID', 'Student', 'Program', 'Faculty', 'School year started', 'Year level', 'Access Status', 'Student Status', 'Actions',
        ]);
        assert.equal(cells[0][1], '202614385');
        assert.ok(cells[1][1].includes('Albert Gutierrez'));
        assert.ok(cells[1][1].includes('202614385@student.acc.edu.ph'));
        assert.equal(cells[2][1], 'BS Business Administration');
        assert.equal(cells[3][1], 'Faculty of Business and Management Education');
        assert.equal(cells[4][1], '2026-2027');
        assert.equal(cells[5][1], '1st Year');
        assert.equal(cells[6][1], 'Active');
        assert.equal(cells[7][1], 'Normal');
        assert.equal(cells[8][1], 'Edit');
        assert.ok(row.includes('onclick="editStudent(42)"'));
        assert.ok(!html.includes('<th scope="col">Votes</th>'));
        assert.ok(!html.includes('<th scope="col">Participation</th>'));
        assert.ok(!html.includes('98765'));
        assert.ok(!html.includes('voted'));
    });

    await check('student status terminology is consistent across filters, roster, and editor', async () => {
        const student = {
            id: 42,
            student_id: '202614385',
            name: 'Albert Gutierrez',
            email: '202614385@student.acc.edu.ph',
            program_id: 9,
            program: 'BS Business Administration',
            department: 'Faculty of Business and Management Education',
            school_year_id: 3,
            school_year_label: '2026-2027',
            year_level: '1st Year',
            status: 'active',
            account_status: 'normal',
        };
        const originals = {
            fetchStudents: context.fetchStudents,
            studentFilters: context.studentFilters,
            studentPage: context.studentPage,
            studentDraft: context.studentDraft,
        };
        try {
            context.fetchStudents = async () => [student];
            context.studentFilters = { search: '', department: '', program: '', schoolYear: '', year: '', account: '' };
            context.studentPage = 1;
            await context.renderStudentList();
            const rosterHtml = elements['panel-students'].innerHTML;
            const accessFilter = rosterHtml.match(/<label class="filter-field roster-filter-access">([\s\S]*?)<\/label>/)?.[1];
            assert.ok(accessFilter?.includes('<span>Access Status</span>'), 'access filter uses the full field name');
            assert.ok(accessFilter.includes('<option value="">All access statuses</option>'), 'access filter default names all statuses');
            assert.deepEqual(
                [...rosterHtml.matchAll(/<th scope="col"(?: class="[^"]+")?>([^<]+)<\/th>/g)].map(match => match[1]),
                ['Student ID', 'Student', 'Program', 'Faculty', 'School year started', 'Year level', 'Access Status', 'Student Status', 'Actions']
            );

            await context.editStudent(42);
            const formHtml = elements['studentFormView'].innerHTML;
            const formText = formHtml.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
            assert.ok(formHtml.includes('<label>Access Status</label>'), 'edit form labels the access field');
            assert.ok(formHtml.includes('<label>Student Status</label>'), 'edit form labels the student status field');
            assert.ok(!formText.toLowerCase().includes('lifecycle'), 'edit form avoids obsolete lifecycle terminology');
            assert.ok(!formText.toLowerCase().includes('registration status'), 'edit form avoids obsolete registration status terminology');
        } finally {
            context.fetchStudents = originals.fetchStudents;
            context.studentFilters = originals.studentFilters;
            context.studentPage = originals.studentPage;
            context.studentDraft = originals.studentDraft;
        }
    });

    await check('student CSV export omits individual ballot counts and participation', () => {
        context.exportStudentsCSV([{
            id: 42,
            student_id: '202614385',
            name: 'Albert Gutierrez',
            email: '202614385@student.acc.edu.ph',
            program: 'BS Business Administration',
            department: 'Faculty of Business and Management Education',
            school_year_label: '2026-2027',
            year_level: '1st Year',
            vote_count: 98765,
            voted_election_ids: [1, 2],
            status: 'active',
            account_status: 'normal',
        }]);
        assert.deepEqual(Array.from(exportedCSV.headers), [
            'Student ID', 'Full Name', 'Email', 'Program', 'Faculty', 'School Year', 'Year Level', 'Access', 'Lifecycle',
        ]);
        assert.deepEqual(Array.from(exportedCSV.rows[0]), [
            '202614385', 'Albert Gutierrez', '202614385@student.acc.edu.ph', 'BS Business Administration',
            'Faculty of Business and Management Education', '2026-2027', '1st Year', 'Active', 'Normal',
        ]);
    });

    await check('faculty logo handlers receive identifiers through escaped data attributes', () => {
        context.renderSettingsContent();
        const html = elements['panel-settings'].innerHTML;
        assert.ok(html.includes(`data-department-code="${escapedDepartment}"`), 'faculty code must live in an escaped data attribute');
        assert.ok(html.includes('onchange="handleDeptLogoUpload(event, this.dataset.departmentCode)"'));
        assert.ok(html.includes('onclick="clearDeptLogo(this.dataset.departmentCode)"'));
        assert.ok(!html.includes("handleDeptLogoUpload(event, '"), 'faculty code is interpolated into inline JavaScript');
        assert.ok(!html.includes("clearDeptLogo('"), 'faculty code is interpolated into inline JavaScript');
    });

    await check('program names and faculty selectors escape stored values', () => {
        context.renderSettingsContent();
        const html = elements['panel-settings'].innerHTML;
        assert.ok(html.includes(`<strong>${escapedProgram}</strong>`), 'program name must be escaped');
        assert.ok(!html.includes(programPayload), 'program row contains a raw stored value');
        assert.ok(html.includes('data-program-id="9"'), 'program delete receives a data attribute');

        context.programEditId = '9';
        context.renderSettingsContent();
        const editHtml = elements['panel-settings'].innerHTML;
        assert.ok(editHtml.includes(`value="7" selected>${escapedDepartment}</option>`), 'program faculty option must be escaped and preselected');
        assert.ok(!editHtml.includes(departmentPayload), 'program faculty selector contains a raw stored value');
        context.programEditId = null;
    });

    await check('program add form uses the same field/action grid as program editing', () => {
        context.programAddOpen = true;
        try {
            context.renderSettingsContent();
            const html = elements['panel-settings'].innerHTML;
            const start = html.indexOf('<div class="settings-add-form program-record is-editing">');
            assert.ok(start >= 0, 'add form uses the editing grid');
            const form = html.slice(start, html.indexOf('</section>', start));
            const fields = form.indexOf('<div class="program-edit-fields">');
            const actions = form.indexOf('<div class="program-record-actions">');
            assert.ok(fields >= 0 && actions > fields, 'fields and actions are separate grid children');
            assert.ok(form.indexOf('</div>', fields) < actions, 'fields close before actions begin');
            assert.ok(form.includes('onclick="createProgram()"'), 'add action remains available');
            assert.ok(form.includes('onclick="closeAddProgram()"'), 'cancel action remains available');
        } finally {
            context.programAddOpen = false;
        }
    });

    await check('faculty records are read-only until Edit is clicked', () => {
        context.renderSettingsContent();
        const html = elements['panel-settings'].innerHTML;
        assert.ok(html.includes('aria-label="Faculty name" readonly'), 'faculty name starts read-only');
        assert.ok(html.includes('onclick="startDepartmentEdit(0)"'));
        assert.ok(!html.includes('moveDepartment('), 'faculty ordering controls remain');
        assert.ok(!html.includes('onclick="saveDepartmentRow(0)">Save</button>'), 'faculty Save button remains');
    });

    await check('overview stacks four recent elections above five latest activities without the register summary', async () => {
        const originals = {
            fetch: context.fetch,
            fetchStudents: context.fetchStudents,
            logLine: context.logLine,
            currentElections: context.currentElections,
        };
        const previewElections = Array.from({ length: 6 }, (_, index) => ({
            id: index + 1,
            name: `Recent Election ${index + 1}`,
            type: 'SSG',
            status: 'closed',
        }));
        const previewLogs = Array.from({ length: 7 }, (_, index) => ({
            id: index + 1,
            action: `Activity ${index + 1}`,
            created_at: '2026-11-27 08:00:00',
            admin_username: 'admin',
        }));
        context.fetch = async url => ({
            ok: true,
            json: async () => url === 'elections' ? previewElections : previewLogs,
        });
        context.fetchStudents = async () => [];
        context.logLine = log => `<div class="log-item">${log.action}</div>`;
        try {
            await context.renderDashboard();
            const html = elements['panel-dashboard'].innerHTML;
            assert.ok(html.includes('Recent elections'), 'recent elections heading is present');
            assert.ok(!html.includes('Election board'), 'old election board heading is removed');
            assert.equal((html.match(/class="board-row"/g) || []).length, 4, 'only four elections render');
            assert.ok(html.includes('Recent Election 4'), 'fourth recent election renders');
            assert.ok(!html.includes('Recent Election 5'), 'fifth recent election is excluded');
            assert.equal((html.match(/class="log-item"/g) || []).length, 5, 'only five activities render');
            assert.ok(html.includes('Activity 5'), 'fifth latest activity renders');
            assert.ok(!html.includes('Activity 6'), 'sixth latest activity is excluded');
            assert.ok(html.includes('class="ops-side-stack"'), 'previews share a right-side stack');
            assert.ok(html.indexOf('Recent elections') < html.indexOf('Latest activity'), 'latest activity sits beneath recent elections');
            assert.ok(html.includes('>View</button>'), 'election actions use View');
            assert.ok(!html.includes('>Open</button>'), 'contradictory Open action is removed');
            assert.ok(!html.includes('Register summary'), 'register summary is removed');
            assert.ok(!html.includes('cycle-panel'), 'register summary container is removed');
        } finally {
            context.fetch = originals.fetch;
            context.fetchStudents = originals.fetchStudents;
            context.logLine = originals.logLine;
            context.currentElections = originals.currentElections;
        }
    });

    await check('overview renders the two-column metric and participation layout without editorial copy', async () => {
        const originalGetItem = context.localStorage.getItem;
        const originalFetchStudents = context.fetchStudents;
        context.localStorage.getItem = key => key === 'turnoutHistory'
            ? JSON.stringify([{ t: 1, pct: 0 }, { t: 2, pct: 0 }])
            : null;
        context.fetchStudents = async () => [];
        try {
            await context.renderDashboard();
            const html = elements['panel-dashboard'].innerHTML;
            assert.ok(html.includes('<div class="overview-main">'));
            assert.ok(html.includes('<div class="ops-ledger overview-metrics" aria-label="Election operations summary">'));
            assert.ok(html.includes('<section class="turnout-panel overview-participation"'));
            assert.equal((html.match(/class="metric-card"/g) || []).length, 4);
            assert.ok(!html.includes('class="ops-hero"'));
            assert.ok(!html.includes('Every vote, clearly accounted for.'));
            assert.ok(!html.includes('Participation, open contests, and the latest administrative actions'));
            const participation = html.match(/<section class="turnout-panel overview-participation" aria-labelledby="participationTitle"[\s\S]*?<\/section>/)?.[0] || '';
            assert.ok(participation.includes('<h2 id="participationTitle">Distinct participation</h2><strong>0 of 0</strong>'), 'participation header keeps the live counts');
            assert.ok(!participation.includes('class="turnout-context"'));
            assert.ok(participation.includes('class="donut-wrap"'));
            assert.ok(participation.includes('class="donut-legend"'));
            assert.ok(participation.includes('class="participation-footer"'));
            assert.ok(participation.includes('No change since your last check'));
            assert.ok(participation.includes('(this device only)'));
        } finally {
            context.localStorage.getItem = originalGetItem;
            context.fetchStudents = originalFetchStudents;
        }
    });

    await check('overview faculty turnout uses the boxed lower-column contract', async () => {
        const originals = {
            fetch: context.fetch,
            fetchStudents: context.fetchStudents,
        };
        context.fetch = async () => ({
            ok: true,
            json: async () => [{ id: 1, name: 'School-wide Election', type: 'SSG', status: 'ongoing' }],
        });
        context.fetchStudents = async () => [
            { id: 1, status: 'active', department: 'Criminology', voted_election_ids: [1] },
            { id: 2, status: 'active', department: 'Nursing', voted_election_ids: [] },
        ];
        try {
            await context.renderDashboard();
            const html = elements['panel-dashboard'].innerHTML;
            assert.ok(html.includes('<section class="ops-panel faculty-panel" aria-labelledby="facultyTurnoutTitle">'), 'faculty turnout exposes its scoped panel class');
            assert.equal((html.match(/class="dept-row"/g) || []).length, 2, 'faculty rows still render from eligible students');
            assert.ok(html.includes('style="width:100%;"'), 'voted faculty keeps its exact turnout ratio');
            assert.ok(html.includes('style="width:0%;"'), 'unvoted faculty keeps its exact turnout ratio');
        } finally {
            context.fetch = originals.fetch;
            context.fetchStudents = originals.fetchStudents;
        }
    });

    await check('metric cards escape content and expose bounded ratio text', () => {
        loadDashboardFunction('metricCard');
        const payload = '<img src=x onerror=alert(1)>';
        const escaped = '&lt;img src=x onerror=alert(1)&gt;';
        const html = context.metricCard({
            label: `Turnout ${payload}`,
            value: '72.5%',
            detail: `3 of 4 eligible ${payload}`,
            percent: 125,
            ratioLabel: `Submitted ${payload}`,
        });
        assert.ok(html.includes('class="metric-card"'));
        assert.ok(!html.includes('metric-card-index'));
        assert.ok(!html.includes('metric-card-primary'));
        assert.ok(html.includes(`>Turnout ${escaped}</h3>`));
        assert.ok(html.includes(`>72.5%</strong>`));
        assert.ok(html.includes(`3 of 4 eligible ${escaped}`));
        assert.ok(html.includes('class="metric-card-meter" aria-hidden="true"'));
        assert.ok(html.includes('style="width:100%;"'));
        assert.ok(html.includes(`Submitted ${escaped}</span><strong>100%</strong>`));
        const plain = context.metricCard({ label: 'Votes', value: 12, detail: 'Across positions', percent: null });
        assert.ok(!plain.includes('metric-card-meter'));
        assert.ok(!plain.includes('metric-card-index'));
    });

    await check('overview metric cards explain eligibility, participation, and open contests', async () => {
        const originals = {
            fetch: context.fetch,
            fetchStudents: context.fetchStudents,
            isEligibleVoter: context.isEligibleVoter,
            currentElections: context.currentElections,
        };
        const metricElections = [
            { id: 1, name: 'Open SSG', type: 'SSG', status: 'ongoing' },
            { id: 2, name: 'Open DSG', type: 'DSG', department: 'IT', status: 'ongoing' },
            { id: 3, name: 'Ended SSG', type: 'SSG', status: 'closed' },
            { id: 4, name: 'Upcoming SSG', type: 'SSG', status: 'scheduled' },
            { id: 5, name: 'Draft SSG', type: 'SSG', status: 'draft' },
        ];
        const metricStudents = [
            { id: 1, name: 'Voted One', department: 'IT', status: 'active', voted_election_ids: [1] },
            { id: 2, name: 'Voted Two', department: 'IT', status: 'active', voted_election_ids: [1, 2] },
            { id: 3, name: 'Pending', department: 'IT', status: 'active', voted_election_ids: [] },
            { id: 4, name: 'Suspended', department: 'IT', status: 'suspended', voted_election_ids: [] },
        ];
        try {
            context.fetch = async url => ({ ok: true, json: async () => url === 'elections' ? metricElections : [] });
            context.fetchStudents = async () => metricStudents;
            context.isEligibleVoter = student => student.status === 'active';
            await context.renderDashboard();
            const html = elements['panel-dashboard'].innerHTML;
            assert.equal((html.match(/class="metric-card"/g) || []).length, 4);
            assert.ok(html.includes('<h3>Eligible voters</h3>'));
            assert.ok(html.includes('3 of 4 registered accounts · 75% eligible'));
            assert.ok(html.includes('<h3>Ballots submitted</h3>'));
            assert.ok(html.includes('class="metric-card"'));
            assert.ok(!html.includes('metric-card-primary'));
            assert.ok(html.includes('2 of 3 eligible students submitted a ballot; 1 is still pending.'));
            assert.ok(html.includes('Eligible voters without a ballot · 33% still pending'));
            assert.ok(html.includes('2 upcoming or in draft · 1 ended'));
            assert.ok(html.includes('Accepting ballots</span><strong>40%</strong>'));
        } finally {
            context.fetch = originals.fetch;
            context.fetchStudents = originals.fetchStudents;
            context.isEligibleVoter = originals.isEligibleVoter;
            context.currentElections = originals.currentElections;
        }
    });

    await check('roster metric cards retain aggregate turnout and account context', async () => {
        const originals = {
            fetchStudents: context.fetchStudents,
            isEligibleVoter: context.isEligibleVoter,
            currentElections: context.currentElections,
            studentFilters: context.studentFilters,
            studentPage: context.studentPage,
        };
        const metricStudents = [
            { id: 1, student_id: '1', name: 'Voted One', department: 'IT', status: 'active', voted_election_ids: [1] },
            { id: 2, student_id: '2', name: 'Voted Two', department: 'IT', status: 'active', voted_election_ids: [1] },
            { id: 3, student_id: '3', name: 'Pending', department: 'IT', status: 'active', voted_election_ids: [] },
            { id: 4, student_id: '4', name: 'Suspended', department: 'IT', status: 'suspended', voted_election_ids: [] },
        ];
        try {
            context.fetchStudents = async () => metricStudents;
            context.isEligibleVoter = student => student.status === 'active';
            context.currentElections = [{ id: 1, name: 'Open SSG', type: 'SSG', status: 'ongoing' }];
            context.studentFilters = { search: '', department: '', year: '', voter: '', account: '', election: '' };
            context.studentPage = 1;
            await context.renderStudentList();
            const html = elements['panel-students'].innerHTML;
            assert.equal((html.match(/class="metric-card"/g) || []).length, 4);
            assert.ok(html.includes('3 of 4 enrolled students · 75% eligible'));
            assert.ok(html.includes('2 of 3 eligible voters · 67% turnout'));
            assert.ok(html.includes('Eligible voters without a ballot · 33% still pending'));
            assert.ok(html.includes('Approved to sign in · 1 account not active'));
            assert.ok(html.includes('<h3>Active accounts</h3>'));
        } finally {
            context.fetchStudents = originals.fetchStudents;
            context.isEligibleVoter = originals.isEligibleVoter;
            context.currentElections = originals.currentElections;
            context.studentFilters = originals.studentFilters;
            context.studentPage = originals.studentPage;
        }
    });

    await check('results overview omits the redundant administrator view label in populated and empty states', async () => {
        const originals = {
            fetch: context.fetch,
            resultsSchoolYearId: context.resultsSchoolYearId,
            resultsRenderToken: context.resultsRenderToken,
            electionDetailsCache: context.electionDetailsCache,
        };
        const resultElections = [
            { id: 1, name: 'Open SSG', type: 'SSG', status: 'ongoing', target_school_year_id: 10 },
        ];
        const resultDetails = {
            1: {
                id: 1, name: 'Open SSG', type: 'SSG', status: 'ongoing', eligible_voters: 100, ballots_cast: 55, turnout_pct: 55, vote_count: 55,
                positions: [{ title: 'President', winner_count: 1, candidates: [{ name: 'President', vote_count: 55 }] }],
            },
        };
        try {
            context.fetch = async url => {
                const id = Number(new URL(url, 'http://localhost').searchParams.get('id'));
                return { ok: true, json: async () => id ? resultDetails[id] : resultElections };
            };
            context.resultsSchoolYearId = '10';
            context.resultsRenderToken = 0;
            context.electionDetailsCache = {};
            await context.renderOverviewView(0);
            const populatedHtml = elements['panel-results'].innerHTML;
            assert.ok(populatedHtml.includes('<h2>Results overview</h2>'));
            assert.ok(!populatedHtml.includes('Administrator view'));

            context.fetch = async () => ({ ok: true, json: async () => [] });
            await context.renderOverviewView(0);
            const emptyHtml = elements['panel-results'].innerHTML;
            assert.ok(emptyHtml.includes('<h2>Results overview</h2>'));
            assert.ok(!emptyHtml.includes('Administrator view'));
        } finally {
            context.fetch = originals.fetch;
            context.resultsSchoolYearId = originals.resultsSchoolYearId;
            context.resultsRenderToken = originals.resultsRenderToken;
            context.electionDetailsCache = originals.electionDetailsCache;
        }
    });

    await check('results metric cards summarize contests without combining turnout', async () => {
        const originals = {
            fetch: context.fetch,
            resultsSchoolYearId: context.resultsSchoolYearId,
            resultsRenderToken: context.resultsRenderToken,
            electionDetailsCache: context.electionDetailsCache,
        };
        const resultElections = [
            { id: 1, name: 'Open SSG', type: 'SSG', status: 'ongoing', target_school_year_id: 10 },
            { id: 2, name: 'DSG <img src=x>', type: 'DSG', department: 'Faculty <img src=x>', status: 'closed', target_school_year_id: 10 },
            { id: 3, name: 'Other year', type: 'SSG', status: 'ongoing', target_school_year_id: 9 },
        ];
        const resultDetails = {
            1: {
                id: 1, name: 'Open SSG', type: 'SSG', status: 'ongoing', eligible_voters: 100, ballots_cast: 55, turnout_pct: 55, vote_count: 55,
                positions: [
                    { title: 'President', winner_count: 1, candidates: [{ name: 'President', vote_count: 55 }] },
                    { title: 'Secretary', winner_count: 1, candidates: [{ name: 'Secretary', vote_count: 0 }] },
                ],
            },
            2: {
                id: 2, name: 'DSG <img src=x>', type: 'DSG', department: 'Faculty <img src=x>', status: 'closed', eligible_voters: 20, ballots_cast: 16, turnout_pct: 80, vote_count: 16,
                positions: [{ title: 'Governor', winner_count: 1, candidates: [{ name: 'Governor', vote_count: 16 }] }],
            },
        };
        try {
            context.fetch = async url => {
                const id = Number(new URL(url, 'http://localhost').searchParams.get('id'));
                return { ok: true, json: async () => id ? resultDetails[id] : resultElections };
            };
            context.resultsSchoolYearId = '10';
            context.resultsRenderToken = 0;
            context.electionDetailsCache = {};
            await context.renderOverviewView(0);
            const html = elements['panel-results'].innerHTML;
            const strip = html.match(/<section class="ops-ledger results-ledger"[\s\S]*?<\/section>/)?.[0] || '';
            assert.equal((strip.match(/class="metric-card"/g) || []).length, 4);
            assert.ok(strip.includes('<h3>Contests tracked</h3>'));
            assert.ok(strip.includes('1 currently accepting ballots · 1 ended'));
            assert.ok(strip.includes('2 of 3 positions have votes'));
            assert.ok(strip.includes('With votes</span><strong>66.7%</strong>'));
            assert.ok(strip.includes('>71</strong>'));
            assert.ok(strip.includes('Participation in 2 of 2 contests'));
            assert.ok(strip.includes('>80%</strong>'));
            assert.ok(strip.includes('DSG &lt;img src=x&gt;'));
            assert.ok(!html.includes('Other year'));
        } finally {
            context.fetch = originals.fetch;
            context.resultsSchoolYearId = originals.resultsSchoolYearId;
            context.resultsRenderToken = originals.resultsRenderToken;
            context.electionDetailsCache = originals.electionDetailsCache;
        }
    });

    await check('election detail metric cards state scope, decided positions, and vote density', async () => {
        const originals = {
            fetch: context.fetch,
            resultsSchoolYearId: context.resultsSchoolYearId,
            resultsRenderToken: context.resultsRenderToken,
            electionDetailsCache: context.electionDetailsCache,
        };
        const detailElection = { id: 2, name: 'Faculty DSG', type: 'DSG', department: 'Faculty <img src=x>', status: 'closed', target_school_year_id: 10 };
        const detail = {
            ...detailElection,
            eligible_voters: 20,
            ballots_cast: 24,
            turnout_pct: 120,
            vote_count: 24,
            positions: [{ title: 'Governor', winner_count: 1, candidates: [{ name: 'Governor', vote_count: 24 }] }],
        };
        try {
            context.fetch = async url => ({ ok: true, json: async () => new URL(url, 'http://localhost').searchParams.has('id') ? detail : [detailElection] });
            context.resultsSchoolYearId = '9';
            context.resultsRenderToken = 0;
            context.electionDetailsCache = {};
            await context.renderDetailView(2, 0);
            const html = elements['panel-results'].innerHTML;
            const figures = html.match(/<section class="ops-ledger detail-ledger"[\s\S]*?<\/section>/)?.[0] || '';
            assert.equal((figures.match(/class="metric-card"/g) || []).length, 3);
            assert.ok(figures.includes('>100%</strong>'));
            assert.ok(figures.includes('24 ballots cast · 20 eligible · Faculty &lt;img src=x&gt; students'));
            assert.ok(figures.includes('1 with votes · no ties'));
            assert.ok(figures.includes('Across all ballot positions · 24 votes per position'));
        } finally {
            context.fetch = originals.fetch;
            context.resultsSchoolYearId = originals.resultsSchoolYearId;
            context.resultsRenderToken = originals.resultsRenderToken;
            context.electionDetailsCache = originals.electionDetailsCache;
        }
    });

    await check('faculty rename saves once when rerender blurs the old input', async () => {
        const original = context.settingsData.departments[0];
        const renamed = 'Renamed Faculty';
        let writes = 0;
        let rendered = false;
        const input = {
            readOnly: false,
            value: renamed,
            focus() {},
            closest() { return { classList: { add() {}, remove() {} } }; },
            blur() { if (this.onblur) this.onblur(); },
        };
        input.onblur = () => context.saveDepartmentRow(0);
        elements.dept_name_0 = input;
        context.departmentEditKey = original.code;
        context.departmentSaving = new Set();
        context.fetch = async () => {
            writes++;
            return { ok: true, json: async () => ({ success: true, updated_students: 0, updated_elections: 0 }) };
        };
        context.loadSettingsData = async () => {
            context.settingsData.departments = [{ ...original, name: renamed, code: renamed }];
        };
        context.renderSettingsContent = () => {
            if (!rendered) {
                rendered = true;
                input.blur();
            }
        };

        await context.saveDepartmentRow(0);
        assert.equal(writes, 1, 'faculty rename must not send a second update from the old input blur');
        assert.equal(context.departmentSaving.size, 0, 'faculty saving guard must be released');
    });

    await check('admin result rows emphasize every winning seat beyond rank three', () => {
        const html = context.adminResultRowsHtml({
            winner_count: 4,
            candidates: [
                { id: 1, name: 'Avery One', vote_count: 100 },
                { id: 2, name: 'Blair Two', vote_count: 90 },
                { id: 3, name: 'Casey Three', vote_count: 80 },
                { id: 4, name: 'Drew Four', vote_count: 70 },
                { id: 5, name: 'Eli Five', vote_count: 60 },
            ],
        }, 'ended');
        assert.equal((html.match(/result-row is-winner/g) || []).length, 4);
        assert.equal((html.match(/>Winner<\/span>/g) || []).length, 4);
        assert.ok(html.includes('Drew Four'));
        assert.ok(html.includes('Eli Five'));
    });

    await check('admin result rows exclude arbitrary cutoff-tie winners', () => {
        const html = context.adminResultRowsHtml({
            winner_count: 2,
            has_tie: true,
            candidates: [
                { id: 1, name: 'Sophia Gray', vote_count: 120, rank: 1 },
                { id: 2, name: 'Mark Santos', vote_count: 90, rank: 2 },
                { id: 3, name: 'Ana Cruz', vote_count: 90, rank: 2 },
                { id: 4, name: 'Leo Ramos', vote_count: 50, rank: 4 },
            ],
        }, 'ended');
        assert.equal((html.match(/result-row is-winner/g) || []).length, 1);
        assert.equal((html.match(/is-cutoff-tie/g) || []).length, 2);
        assert.ok(html.includes('Cutoff tie'));
        assert.ok(!/<div class="result-row is-winner">(?:(?!<div class="result-row)[\s\S])*?Mark Santos/.test(html));
        assert.ok(!/<div class="result-row is-winner">(?:(?!<div class="result-row)[\s\S])*?Ana Cruz/.test(html));
    });

    await check('admin result rows do not invent winners for zero-vote positions', () => {
        const html = context.adminResultRowsHtml({ winner_count: 2, candidates: [
            { id: 1, name: 'Avery One', vote_count: 0 },
            { id: 2, name: 'Blair Two', vote_count: 0 },
        ] }, 'ended');
        assert.ok(!html.includes('is-winner'));
        assert.ok(!html.includes('>Winner</span>'));
    });

    await check('admin result rows escape candidate identity fields', () => {
        const payload = '<img src=x onerror=alert(1)>';
        const html = context.adminResultRowsHtml({ winner_count: 1, candidates: [
            { id: 1, name: payload, party: payload, department: payload, candidate_year: payload, vote_count: 5 },
        ] }, 'ongoing');
        assert.ok(!html.includes('<img src=x'));
        assert.ok(html.includes('&lt;img src=x onerror=alert(1)&gt;'));
        assert.ok(html.includes('>Leading</span>'));
    });

    await check('admin detail view uses the ranked result-row renderer', () => {
        assert.ok(source.includes('adminResultRowsHtml(pos, detail.status)'));
    });

    await check('admin winner rows enlarge names and vote counts without styling cutoff ties as winners', () => {
        assert.match(adminCss, /#appShell \.result-row\.is-winner \.result-header\s*\{[^}]*font-size:\s*18px/s);
        assert.match(adminCss, /#appShell \.result-row\.is-winner \.result-header strong\s*\{[^}]*font-size:\s*18px/s);
        assert.doesNotMatch(adminCss, /#appShell \.result-row\.is-winner\s*\{[^}]*(?:background|border-left|padding-left)/s);
        assert.doesNotMatch(adminCss, /#appShell \.result-row\.is-cutoff-tie\s*\{[^}]*(?:background|border-left|padding-left)/s);
    });

    if (failures > 0) {
        console.error(`\n${failures} admin rendering assertion(s) failed`);
        process.exitCode = 1;
        return;
    }

    console.log('\nAll admin rendering assertions passed');
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
