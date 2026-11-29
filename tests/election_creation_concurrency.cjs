const { spawnSync } = require('node:child_process');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const base = (process.env.VOTING_APP_BASE_URL || 'http://localhost/voting-app3-qoder').replace(/\/$/, '');
const mysql = 'C:\\xampp\\mysql\\bin\\mysql.exe';
const php = 'C:\\xampp\\php\\php.exe';
const runId = Date.now().toString(36).toUpperCase();
const prefix = `SMOKE RACE ${runId}`;
const username = `smoke_race_${runId.toLowerCase()}`;
const password = `Race-${runId}-pass`;
const yearLabel = `SMOKE-${runId}`;
const ips = Array.from({ length: 6 }, (_, index) => {
  const seed = parseInt(runId.slice(-6), 36);
  return `180.${(seed >> 8) & 255}.${seed & 255}.${index + 1}`;
});

let failures = 0;
let pastYearId = null;
let databaseNow = null;
let organizations = [];

function sql(query) {
  const result = spawnSync(mysql, ['-N', '-B', '-u', 'root', 'voting_app'], {
    input: query,
    encoding: 'utf8',
    windowsHide: true,
  });
  if (result.status !== 0) {
    throw new Error(result.stderr || result.stdout || `mysql exited ${result.status}`);
  }
  return result.stdout.trim();
}

function quote(value) {
  return `'${String(value).replace(/\\/g, '\\\\').replace(/'/g, "''")}'`;
}

function check(name, condition, detail = '') {
  if (condition) {
    console.log(`PASS: ${name}`);
  } else {
    failures += 1;
    console.log(`FAIL: ${name}${detail ? ` - ${detail}` : ''}`);
  }
}

function ballot(organization, requestIndex) {
  const candidateDepartment = organization.department || organizations.find(item => item.type === 'DSG')?.department || '';
  return {
    type: organization.type,
    department: organization.department,
    name: `${prefix} ${requestIndex} ${organization.key}`,
    results_visibility: 'after',
    parties_enabled: false,
    positions: [{
      title: 'President',
      winner_count: 1,
      year_restriction: '',
      candidates: [{
        name: `${prefix} Candidate ${requestIndex} ${organization.key}`,
        department: candidateDepartment,
        candidate_year: '',
        platform: '',
        party: '',
        photo: '',
      }],
    }],
  };
}

async function login(index) {
  const headers = { 'X-Forwarded-For': ips[index] };
  const initial = await fetch(`${base}/admin/login.php`, { headers, redirect: 'manual' });
  const html = await initial.text();
  const setCookie = initial.headers.getSetCookie().find(value => value.startsWith('PHPSESSID='));
  const csrf = html.match(/name="csrf_token"\s+value="([^"]+)"/)?.[1];
  if (initial.status !== 200 || !setCookie || !csrf) {
    throw new Error(`admin login setup ${index + 1} failed`);
  }
  let cookie = setCookie.split(';', 1)[0];
  const body = new URLSearchParams({ csrf_token: csrf, username, password });
  const authenticated = await fetch(`${base}/admin/login.php`, {
    method: 'POST',
    headers: { ...headers, Cookie: cookie, 'Content-Type': 'application/x-www-form-urlencoded' },
    body,
    redirect: 'manual',
  });
  if (authenticated.status !== 302 || !authenticated.headers.get('location')?.includes('dashboard.php')) {
    throw new Error(`admin login ${index + 1} failed with HTTP ${authenticated.status}`);
  }
  const rotatedCookie = authenticated.headers.getSetCookie().find(value => value.startsWith('PHPSESSID='));
  if (rotatedCookie) cookie = rotatedCookie.split(';', 1)[0];
  const dashboard = await fetch(`${base}/admin/dashboard.php`, { headers: { ...headers, Cookie: cookie } });
  const dashboardHtml = await dashboard.text();
  const token = dashboardHtml.match(/const CSRF_TOKEN = "([^"]+)"/)?.[1];
  if (dashboard.status !== 200 || !token) {
    throw new Error(`admin dashboard ${index + 1} failed with HTTP ${dashboard.status}`);
  }
  return { cookie, token, ip: ips[index] };
}

async function create(session, payload) {
  const response = await fetch(`${base}/admin/api/elections.php`, {
    method: 'POST',
    headers: {
      Cookie: session.cookie,
      'Content-Type': 'application/json',
      'X-Forwarded-For': session.ip,
    },
    body: JSON.stringify(payload),
  });
  const text = await response.text();
  let json = null;
  try { json = JSON.parse(text); } catch {}
  return { status: response.status, text, json };
}

function cleanup() {
  const ipList = ips.map(quote).join(',');
  sql(`
    DELETE p FROM positions p
    INNER JOIN election_positions ep ON ep.position_id = p.id
    INNER JOIN elections e ON e.id = ep.election_id
    WHERE e.name LIKE ${quote(prefix + '%')};
    DELETE FROM elections WHERE name LIKE ${quote(prefix + '%')};
    DELETE FROM activity_logs WHERE admin_username = ${quote('admin:' + username)};
    DELETE FROM login_attempts WHERE identifier IN (${ipList}) AND attempted_at >= ${quote(databaseNow)};
    DELETE FROM school_years WHERE label = ${quote(yearLabel)};
    DELETE FROM admins WHERE username = ${quote(username)};
  `);
}

async function main() {
  databaseNow = sql('SELECT NOW();');
  const activeBefore = Number(sql("SELECT COUNT(*) FROM elections WHERE status IN ('scheduled', 'upcoming', 'ongoing', 'paused');"));
  if (activeBefore !== 0) throw new Error('an active election already exists; refusing to disturb it');

  const hash = spawnSync(php, ['-r', 'echo password_hash($argv[1], PASSWORD_DEFAULT);', password], {
    encoding: 'utf8',
    windowsHide: true,
  });
  if (hash.status !== 0 || !hash.stdout.trim()) throw new Error('could not hash fixture password');
  sql(`INSERT INTO admins (username, password_hash, role) VALUES (${quote(username)}, ${quote(hash.stdout.trim())}, 'admin');`);

  const currentYearId = Number(sql('SELECT id FROM school_years WHERE is_active = 1;'));
  if (!currentYearId) throw new Error('no active school year');
  const pastStartYear = Number(sql('SELECT COALESCE(MIN(start_year), 1900) - 1 FROM school_years WHERE start_year < 2000;'));
  sql(`
    INSERT INTO school_years (label, start_year, is_active, sort_order)
    VALUES (${quote(yearLabel)}, ${pastStartYear}, 0, ${pastStartYear});
  `);
  pastYearId = Number(sql(`SELECT id FROM school_years WHERE label = ${quote(yearLabel)};`));

  const departmentCodes = sql('SELECT code FROM departments ORDER BY sort_order, id;').split(/\r?\n/).filter(Boolean);
  if (departmentCodes.length === 0) throw new Error('no faculties configured');
  organizations = [
    { key: 'SSG', type: 'SSG', department: '' },
    ...departmentCodes.map(code => ({ key: `DSG:${code}`, type: 'DSG', department: code })),
  ];

  sql(`
    INSERT INTO elections (name, type, department, status, start_date, end_date, results_visibility, parties_enabled, parties, target_school_year_id)
    VALUES (${quote(`${prefix} SOURCE`)}, 'DSG', ${quote(departmentCodes[0])}, 'closed', '2020-01-01 08:00:00', '2020-01-01 17:00:00', 'after', 0, '[]', ${pastYearId});
  `);

  const sessions = await Promise.all(ips.map((_, index) => login(index)));
  const electionDate = sql("SELECT DATE_FORMAT(DATE_ADD(CONVERT_TZ(UTC_TIMESTAMP(), '+00:00', '+08:00'), INTERVAL 7 DAY), '%Y-%m-%d');");
  const results = await Promise.all(sessions.map(async (session, index) => {
    const targetSchoolYearId = index % 2 === 0 ? currentYearId : pastYearId;
    const payload = {
      csrf_token: session.token,
      start_date: electionDate,
      start_time: '07:15',
      end_time: '19:20',
      target_school_year_id: targetSchoolYearId,
      elections: organizations.map(organization => ballot(organization, index)),
    };
    return { index, targetSchoolYearId, ...await create(session, payload) };
  }));

  const succeeded = results.filter(result => result.status === 200);
  const conflicts = results.filter(result => result.status === 409 && /already upcoming or ongoing/.test(result.text));
  check('concurrent complete election days have exactly one winner', succeeded.length === 1, `winners=${succeeded.length}`);
  check('losing complete election days receive an organization conflict', conflicts.length === sessions.length - 1, `conflicts=${conflicts.length}`);
  const unexpected = results.filter(result => result.status !== 200 && result.status !== 409);
  check('concurrent requests have no unexpected HTTP failures', unexpected.length === 0, unexpected.map(result => `${result.status}:${result.text}`).join(' | '));

  if (succeeded.length === 1) {
    check('winning response contains every organization', succeeded[0].json?.ids?.length === organizations.length, `ids=${succeeded[0].json?.ids?.length}`);
  }

  const activeRows = sql(`SELECT COUNT(*) FROM elections WHERE name LIKE ${quote(prefix + '%')} AND status IN ('scheduled', 'upcoming', 'ongoing', 'paused');`);
  check('only one complete organization set becomes active', Number(activeRows) === organizations.length, `active=${activeRows}`);

  for (const organization of organizations) {
    const condition = organization.type === 'SSG'
      ? `type = 'SSG'`
      : `type = 'DSG' AND department = ${quote(organization.department)}`;
    const count = Number(sql(`SELECT COUNT(*) FROM elections WHERE name LIKE ${quote(prefix + '%')} AND status IN ('scheduled', 'upcoming', 'ongoing', 'paused') AND ${condition};`));
    check(`${organization.key} has exactly one active fixture election`, count === 1, `active=${count}`);
  }

  const schedules = sql(`SELECT DISTINCT DATE(start_date), TIME(start_date), TIME(end_date) FROM elections WHERE name LIKE ${quote(prefix + '%')} AND status IN ('scheduled', 'upcoming', 'ongoing', 'paused');`);
  const scheduleLines = schedules.split('\n').filter(Boolean);
  check('the winning election day uses one shared custom schedule', scheduleLines.length === 1 && scheduleLines[0] === `${electionDate}\t07:15:00\t19:20:00`, `schedules=${schedules}`);

  const targetYears = sql(`SELECT DISTINCT target_school_year_id FROM elections WHERE name LIKE ${quote(prefix + '%')} AND status IN ('scheduled', 'upcoming', 'ongoing', 'paused');`);
  check('the shared current-year mutex prevents cross-year duplicate batches', targetYears === String(succeeded[0]?.targetSchoolYearId), `targetYears=${targetYears}`);

  const orphanPositions = Number(sql(`
    SELECT COUNT(*) FROM positions p
    LEFT JOIN election_positions ep ON ep.position_id = p.id
    LEFT JOIN elections e ON e.id = ep.election_id
    WHERE e.name LIKE ${quote(prefix + '%')} AND e.id IS NULL;
  `));
  check('concurrent requests leave no orphan position rows', orphanPositions === 0, `orphans=${orphanPositions}`);
}

(async () => {
  try {
    await main();
  } catch (error) {
    failures += 1;
    console.error(`FAIL: test setup or execution - ${error.stack || error.message}`);
  } finally {
    try {
      cleanup();
      const remaining = sql(`SELECT
        (SELECT COUNT(*) FROM elections WHERE name LIKE ${quote(prefix + '%')}) +
        (SELECT COUNT(*) FROM candidates WHERE name LIKE ${quote(prefix + '%')}) +
        (SELECT COUNT(*) FROM school_years WHERE label = ${quote(yearLabel)}) +
        (SELECT COUNT(*) FROM admins WHERE username = ${quote(username)}) +
        (SELECT COUNT(*) FROM activity_logs WHERE admin_username = ${quote('admin:' + username)});`);
      check('fixture cleanup removes every temporary row', Number(remaining) === 0, `remaining=${remaining}`);
    } catch (error) {
      failures += 1;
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
