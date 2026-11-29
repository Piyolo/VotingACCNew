const { spawnSync } = require('node:child_process');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const base = (process.env.VOTING_APP_BASE_URL || 'http://localhost/voting-app3-qoder').replace(/\/$/, '');
const mysql = 'C:\\xampp\\mysql\\bin\\mysql.exe';
const php = 'C:\\xampp\\php\\php.exe';
const runId = Date.now().toString(36).toUpperCase();
const prefix = `SMOKE DRAFT ${runId}`;
const department = `SMOKE-DRAFT-${runId}`;
const adminA = `smoke_draft_a_${runId.toLowerCase()}`;
const adminB = `smoke_draft_b_${runId.toLowerCase()}`;
const password = `Draft-${runId}-pass`;
const ips = [`180.90.${parseInt(runId.slice(-4), 36) % 250 + 1}.11`, `180.90.${parseInt(runId.slice(-4), 36) % 250 + 1}.12`];

let failures = 0;
let databaseNow = null;
let currentYearId = null;
let uncheckedDepartment = null;
let createdElectionIds = [];

function sql(query) {
    const result = spawnSync(mysql, ['-N', '-B', '-u', 'root', 'voting_app'], {
        input: query,
        encoding: 'utf8',
        windowsHide: true,
    });
    if (result.status !== 0) throw new Error(result.stderr || result.stdout || `mysql exited ${result.status}`);
    return result.stdout.trim();
}

function quote(value) {
    return `'${String(value).replace(/\\/g, '\\\\').replace(/'/g, "''")}'`;
}

function check(name, condition, detail = '') {
    if (condition) {
        console.log(`PASS: ${name}`);
    } else {
        failures++;
        console.log(`FAIL: ${name}${detail ? ` - ${detail}` : ''}`);
    }
}

async function login(username, ip) {
    const headers = { 'X-Forwarded-For': ip };
    const initial = await fetch(`${base}/admin/login.php`, { headers, redirect: 'manual' });
    const html = await initial.text();
    const csrf = html.match(/name="csrf_token"\s+value="([^"]+)"/)?.[1];
    const setCookie = initial.headers.getSetCookie().find(value => value.startsWith('PHPSESSID='));
    if (initial.status !== 200 || !csrf || !setCookie) throw new Error(`login setup failed for ${username}`);
    let cookie = setCookie.split(';', 1)[0];
    const authenticated = await fetch(`${base}/admin/login.php`, {
        method: 'POST',
        headers: { ...headers, Cookie: cookie, 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ csrf_token: csrf, username, password }),
        redirect: 'manual',
    });
    if (authenticated.status !== 302 || !authenticated.headers.get('location')?.includes('dashboard.php')) {
        throw new Error(`login failed for ${username}: ${authenticated.status}`);
    }
    const rotated = authenticated.headers.getSetCookie().find(value => value.startsWith('PHPSESSID='));
    if (rotated) cookie = rotated.split(';', 1)[0];
    const dashboard = await fetch(`${base}/admin/dashboard.php`, { headers: { ...headers, Cookie: cookie } });
    const dashboardHtml = await dashboard.text();
    const token = dashboardHtml.match(/const CSRF_TOKEN = "([^"]+)"/)?.[1];
    if (dashboard.status !== 200 || !token) throw new Error(`dashboard failed for ${username}`);
    return { cookie, token, ip };
}

async function request(session, method, suffix = '', body) {
    const response = await fetch(`${base}/admin/api/elections.php${suffix}`, {
        method,
        headers: {
            ...(session?.cookie ? { Cookie: session.cookie } : {}),
            ...(session?.ip ? { 'X-Forwarded-For': session.ip } : {}),
            ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
        },
        ...(body !== undefined ? { body: JSON.stringify(body) } : {}),
    });
    const text = await response.text();
    let json = null;
    try { json = JSON.parse(text); } catch {}
    return { status: response.status, text, json };
}

function ballot(type, orgDepartment, name, complete = true) {
    const candidateDepartment = orgDepartment || uncheckedDepartment || '';
    return {
        id: null,
        type,
        department: orgDepartment,
        name,
        status: 'draft',
        resultsVisibility: 'after',
        targetSchoolYearLabel: '2026-2027',
        partiesEnabled: false,
        parties: [],
        positions: complete ? [{
            title: 'President',
            winner_count: 1,
            candidate_limit: null,
            year_restriction: '',
            candidates: [{
                name: `${name} Candidate`,
                photo: '',
                candidate_year: '',
                department: candidateDepartment,
                platform: '',
                party: '',
            }],
        }] : [{ title: '', candidates: [{ name: '', department: orgDepartment }], winner_count: 1 }],
    };
}

function draftState(overrides = {}) {
    return {
        title: `${prefix} Election Day`,
        startDate: '',
        startTime: '09:30',
        endTime: '',
        targetSchoolYearId: currentYearId,
        selectedOrganizations: ['SSG', `DSG:${department}`],
        elections: {
            SSG: ballot('SSG', '', `${prefix} SSG`, false),
            [`DSG:${department}`]: ballot('DSG', department, `${prefix} DSG`, false),
            [`DSG:${uncheckedDepartment}`]: { type: 'DSG', department: uncheckedDepartment, name: '', positions: [] },
        },
        ...overrides,
    };
}

function savePayload(session, state, id = null) {
    return { csrf_token: session.token, action: 'save', id, ...state };
}

function fixtureElectionIds() {
    const rows = sql(`SELECT id FROM elections WHERE name LIKE ${quote(prefix + '%')};`);
    return rows ? rows.split(/\r?\n/).filter(Boolean).map(Number) : [];
}

function cleanup() {
    const hasDrafts = sql("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='voting_app' AND table_name='election_day_drafts';") === '1';
    if (hasDrafts) {
        sql(`DELETE FROM election_day_drafts WHERE title LIKE ${quote(prefix + '%')};`);
    }
    createdElectionIds = fixtureElectionIds();
    if (createdElectionIds.length) {
        const ids = createdElectionIds.join(',');
        sql(`DELETE p FROM positions p INNER JOIN election_positions ep ON ep.position_id=p.id WHERE ep.election_id IN (${ids});`);
        sql(`DELETE FROM elections WHERE id IN (${ids});`);
    }
    sql(`DELETE FROM activity_logs WHERE admin_username IN (${quote('admin:' + adminA)}, ${quote('admin:' + adminB)});`);
    sql(`DELETE FROM login_attempts WHERE identifier IN (${quote(adminA)}, ${quote(adminB)}) AND attempted_at >= ${quote(databaseNow)};`);
    sql(`DELETE FROM departments WHERE code = ${quote(department)};`);
    sql(`DELETE FROM admins WHERE username IN (${quote(adminA)}, ${quote(adminB)});`);
}

async function main() {
    databaseNow = sql('SELECT NOW();');
    const activeBefore = Number(sql("SELECT COUNT(*) FROM elections WHERE status IN ('scheduled','upcoming','ongoing','paused');"));
    if (activeBefore !== 0) throw new Error('active elections already exist; refusing to disturb them');
    currentYearId = Number(sql('SELECT id FROM school_years WHERE is_active=1;'));
    if (!currentYearId) throw new Error('no active school year');
    uncheckedDepartment = sql(`SELECT code FROM departments WHERE code NOT LIKE 'SMOKE-%' ORDER BY id LIMIT 1;`);
    if (!uncheckedDepartment) throw new Error('no faculty available for unchecked-organization fixture');

    const hash = spawnSync(php, ['-r', 'echo password_hash($argv[1], PASSWORD_DEFAULT);', password], { encoding: 'utf8', windowsHide: true });
    if (hash.status !== 0 || !hash.stdout.trim()) throw new Error('could not hash fixture password');
    sql(`INSERT INTO admins (username,password_hash,role) VALUES (${quote(adminA)},${quote(hash.stdout.trim())},'admin'),(${quote(adminB)},${quote(hash.stdout.trim())},'admin');`);
    sql(`INSERT INTO departments (code,name,sort_order) VALUES (${quote(department)},${quote(department + ' Faculty')},9999);`);

    const owner = await login(adminA, ips[0]);
    const other = await login(adminB, ips[1]);
    const electionDate = sql("SELECT DATE_FORMAT(DATE_ADD(CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+08:00'), INTERVAL 7 DAY), '%Y-%m-%d');");

    const anonymous = await request(null, 'POST', '', savePayload(owner, draftState()));
    check('grouped drafts require admin authentication', anonymous.status === 401, `status=${anonymous.status}`);

    const missingCsrf = await request(owner, 'POST', '', { action: 'save', ...draftState() });
    check('grouped draft saves require CSRF', missingCsrf.status === 403, `status=${missingCsrf.status}`);

    const invalidOrganization = await request(owner, 'POST', '', savePayload(owner, draftState({ selectedOrganizations: ['DSG:NOT-A-FACULTY'] })));
    check('draft saves reject unknown selected organizations', invalidOrganization.status === 400, `status=${invalidOrganization.status} ${invalidOrganization.text}`);

    const partial = draftState();
    const saved = await request(owner, 'POST', '', savePayload(owner, partial));
    check('an incomplete election day saves as a grouped draft', saved.status === 200 && saved.json?.success === true && Number(saved.json?.draft?.id) > 0, `status=${saved.status} ${saved.text}`);
    const draftId = Number(saved.json?.draft?.id || 0);
    if (!draftId) throw new Error('draft save did not return an ID');

    const listed = await request(owner, 'GET', '?drafts=1');
    check('draft list returns the saved grouped record once', listed.status === 200 && Array.isArray(listed.json) && listed.json.length === 1 && Number(listed.json[0].id) === draftId, `status=${listed.status} ${listed.text}`);
    const loaded = await request(owner, 'GET', `?draft_id=${draftId}`);
    check('draft detail round-trips incomplete schedule and partial ballots exactly', loaded.status === 200 && JSON.stringify(loaded.json?.draft?.state) === JSON.stringify(partial), `status=${loaded.status} ${loaded.text}`);

    const updated = draftState({ title: `${prefix} Updated`, startDate: electionDate, endTime: '18:45' });
    const updatedResp = await request(owner, 'POST', '', savePayload(owner, updated, draftId));
    const listedAfterUpdate = await request(owner, 'GET', '?drafts=1');
    check('saving an existing draft updates it without creating a duplicate', updatedResp.status === 200 && listedAfterUpdate.json?.length === 1 && listedAfterUpdate.json[0].title === updated.title, `status=${updatedResp.status} ${updatedResp.text}`);

    const otherGet = await request(other, 'GET', `?draft_id=${draftId}`);
    const otherSave = await request(other, 'POST', '', savePayload(other, updated, draftId));
    const otherDelete = await request(other, 'DELETE', '', { csrf_token: other.token, draft_id: draftId, confirm_delete: true });
    check('another administrator cannot read, overwrite, or delete the draft', otherGet.status === 404 && otherSave.status === 404 && otherDelete.status === 404, `get=${otherGet.status} save=${otherSave.status} delete=${otherDelete.status}`);

    const deleteUnconfirmed = await request(owner, 'DELETE', '', { csrf_token: owner.token, draft_id: draftId });
    check('grouped draft deletion requires explicit confirmation', deleteUnconfirmed.status === 409 && /confirmation/.test(deleteUnconfirmed.text), `status=${deleteUnconfirmed.status} ${deleteUnconfirmed.text}`);

    const incompletePublish = await request(owner, 'POST', '', { csrf_token: owner.token, action: 'publish', draft_id: draftId });
    check('publishing an incomplete selected ballot is rejected without deleting the draft', incompletePublish.status === 400 && fixtureElectionIds().length === 0, `status=${incompletePublish.status} ${incompletePublish.text}`);
    const stillListed = await request(owner, 'GET', '?drafts=1');
    check('a rejected publication leaves the draft resumable', stillListed.json?.length === 1 && Number(stillListed.json[0].id) === draftId, `status=${stillListed.status} ${stillListed.text}`);

    const ready = draftState({
        startDate: electionDate,
        endTime: '18:45',
        elections: {
            SSG: ballot('SSG', '', `${prefix} READY SSG`),
            [`DSG:${department}`]: ballot('DSG', department, `${prefix} READY DSG`),
            [`DSG:${uncheckedDepartment}`]: { type: 'DSG', department: uncheckedDepartment, name: '', positions: [] },
        },
    });
    const readySave = await request(owner, 'POST', '', savePayload(owner, ready, draftId));
    check('a complete selected subset saves while unchecked organizations remain partial', readySave.status === 200, `status=${readySave.status} ${readySave.text}`);
    const published = await request(owner, 'POST', '', { csrf_token: owner.token, action: 'publish', draft_id: draftId, start_date: '1999-01-01', elections: [] });
    check('publishing uses saved state and creates only selected organizations', published.status === 200 && published.json?.ids?.length === 2, `status=${published.status} ${published.text}`);
    createdElectionIds = fixtureElectionIds();
    const publishedRows = sql(`SELECT CONCAT(name,'|',status,'|',start_date,'|',end_date) FROM elections WHERE name LIKE ${quote(prefix + '%')} ORDER BY name;`).split(/\r?\n/);
    check('published ballots share the saved date and editable time window', publishedRows.length === 2 && publishedRows[0] === `${prefix} READY DSG|scheduled|${electionDate} 09:30:00|${electionDate} 18:45:00` && publishedRows[1] === `${prefix} READY SSG|scheduled|${electionDate} 09:30:00|${electionDate} 18:45:00`, `rows=${publishedRows}`);
    const uncheckedCreated = sql(`SELECT COUNT(*) FROM elections e JOIN election_positions ep ON ep.election_id=e.id WHERE e.name LIKE ${quote(prefix + '%')} AND e.department=${quote(uncheckedDepartment)};`);
    check('an unchecked partial organization is not published', uncheckedCreated === '0', `count=${uncheckedCreated}`);
    const afterPublish = await request(owner, 'GET', '?drafts=1');
    check('successful publication removes the consolidated draft', afterPublish.json?.length === 0, `status=${afterPublish.status} ${afterPublish.text}`);
    const secondPublish = await request(owner, 'POST', '', { csrf_token: owner.token, action: 'publish', draft_id: draftId });
    check('a published draft cannot be published twice', secondPublish.status === 404, `status=${secondPublish.status} ${secondPublish.text}`);

    const legacyList = await request(owner, 'GET');
    check('the existing election list response remains an array', legacyList.status === 200 && Array.isArray(legacyList.json), `status=${legacyList.status}`);

    const confirmedDelete = await request(owner, 'DELETE', '', { csrf_token: owner.token, draft_id: draftId, confirm_delete: true });
    check('deleting a published draft reports that it no longer exists', confirmedDelete.status === 404, `status=${confirmedDelete.status}`);

    const deletable = await request(owner, 'POST', '', savePayload(owner, draftState({ title: `${prefix} Delete Me` })));
    const deletableId = Number(deletable.json?.draft?.id || 0);
    const deleted = await request(owner, 'DELETE', '', { csrf_token: owner.token, draft_id: deletableId, confirm_delete: true });
    const deletedList = await request(owner, 'GET', '?drafts=1');
    check('an unpublished grouped draft can be deleted', deleted.status === 200 && deleted.json?.success === true && deletedList.json?.length === 0, `status=${deleted.status} ${deleted.text}`);

    sql(`UPDATE elections SET status='closed' WHERE name LIKE ${quote(prefix + '%')};`);
    const nowRows = sql("SELECT CONCAT(DATE_FORMAT(CONVERT_TZ(UTC_TIMESTAMP(),'+00:00','+08:00'),'%Y-%m-%d'),'|',DATE_FORMAT(CONVERT_TZ(UTC_TIMESTAMP(),'+00:00','+08:00') - INTERVAL 1 HOUR,'%H:%i'),'|',DATE_FORMAT(CONVERT_TZ(UTC_TIMESTAMP(),'+00:00','+08:00') + INTERVAL 2 HOUR,'%H:%i'));").split('|');
    const immediate = draftState({
        title: `${prefix} Immediate`,
        startDate: nowRows[0],
        startTime: nowRows[1],
        endTime: nowRows[2],
        selectedOrganizations: [`DSG:${department}`],
        elections: { [`DSG:${department}`]: ballot('DSG', department, `${prefix} IMMEDIATE DSG`) },
    });
    const immediateSave = await request(owner, 'POST', '', savePayload(owner, immediate));
    const immediateId = Number(immediateSave.json?.draft?.id || 0);
    const immediatePublish = await request(owner, 'POST', '', { csrf_token: owner.token, action: 'publish', draft_id: immediateId });
    const immediateStatus = sql(`SELECT status FROM elections WHERE name=${quote(prefix + ' IMMEDIATE DSG')};`);
    check('publishing an already-open window creates an Ongoing election', immediatePublish.status === 200 && immediateStatus === 'ongoing', `status=${immediatePublish.status} election=${immediateStatus} ${immediatePublish.text}`);

    sql(`UPDATE elections SET status='closed' WHERE name LIKE ${quote(prefix + '%')};`);
    sql(`INSERT INTO elections (name,type,department,status,start_date,end_date,target_school_year_id) VALUES (${quote(prefix + ' ACTIVE BLOCKER')},'DSG',${quote(department)},'scheduled',DATE_ADD(NOW(),INTERVAL 1 DAY),DATE_ADD(NOW(),INTERVAL 1 DAY),${currentYearId});`);
    const atomic = draftState({
        title: `${prefix} Atomic`,
        startDate: electionDate,
        endTime: '18:45',
        elections: {
            SSG: ballot('SSG', '', `${prefix} ATOMIC SSG`),
            [`DSG:${department}`]: ballot('DSG', department, `${prefix} ATOMIC DSG`),
        },
    });
    const atomicSave = await request(owner, 'POST', '', savePayload(owner, atomic));
    const atomicId = Number(atomicSave.json?.draft?.id || 0);
    const atomicPublish = await request(owner, 'POST', '', { csrf_token: owner.token, action: 'publish', draft_id: atomicId });
    const atomicSsg = sql(`SELECT COUNT(*) FROM elections WHERE name=${quote(prefix + ' ATOMIC SSG')};`);
    const atomicDraft = await request(owner, 'GET', `?draft_id=${atomicId}`);
    check('a late organization conflict rolls back the whole publication and keeps the draft', atomicPublish.status === 409 && atomicSsg === '0' && Number(atomicDraft.json?.draft?.id) === atomicId, `status=${atomicPublish.status} ssg=${atomicSsg} ${atomicPublish.text}`);
}

(async () => {
    try {
        await main();
    } catch (error) {
        failures++;
        console.error(`FAIL: test setup or execution - ${error.stack || error.message}`);
    } finally {
        try {
            cleanup();
            const hasDrafts = sql("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='voting_app' AND table_name='election_day_drafts';") === '1';
            const remaining = Number(sql(`SELECT
                (SELECT COUNT(*) FROM elections WHERE name LIKE ${quote(prefix + '%')}) +
                (SELECT COUNT(*) FROM candidates WHERE name LIKE ${quote(prefix + '%')}) +
                (SELECT COUNT(*) FROM admins WHERE username IN (${quote(adminA)},${quote(adminB)})) +
                (SELECT COUNT(*) FROM departments WHERE code=${quote(department)}) +
                ${hasDrafts ? `(SELECT COUNT(*) FROM election_day_drafts WHERE title LIKE ${quote(prefix + '%')}) +` : ''}
                (SELECT COUNT(*) FROM activity_logs WHERE admin_username IN (${quote('admin:' + adminA)},${quote('admin:' + adminB)}));`));
            check('fixture cleanup removes every temporary row', remaining === 0, `remaining=${remaining}`);
        } catch (error) {
            failures++;
            console.error(`FAIL: fixture cleanup - ${error.stack || error.message}`);
        }
    }
    if (failures > 0) {
        console.log(`\n${failures} assertion(s) failed`);
        process.exitCode = 1;
    } else {
        console.log('\nAll assertions passed');
    }
})();
