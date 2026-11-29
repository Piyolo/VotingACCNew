const { spawn, spawnSync } = require('node:child_process');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const mysql = 'C:\\xampp\\mysql\\bin\\mysql.exe';
const php = 'C:\\xampp\\php\\php.exe';
const workers = 12;
let failures = 0;
let startYear = null;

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

function check(name, condition, detail = '') {
  if (condition) {
    console.log(`PASS: ${name}`);
  } else {
    failures += 1;
    console.log(`FAIL: ${name}${detail ? ` - ${detail}` : ''}`);
  }
}

function createSchoolYear(year, wakeAt) {
  return new Promise(resolve => {
    const script = `
      require $argv[1] . '/config/db.php';
      require $argv[1] . '/includes/functions.php';
      $pdo = getDbConnection();
      $year = (int) $argv[2];
      $wakeAt = (float) $argv[3];
      while (microtime(true) < $wakeAt) { usleep(1000); }
      try {
        $row = getOrCreateSchoolYear($pdo, $year);
        echo json_encode(['id' => (int) $row['id'], 'label' => $row['label'], 'start_year' => (int) $row['start_year']]);
      } catch (Throwable $e) {
        fwrite(STDERR, get_class($e) . ': ' . $e->getMessage());
        exit(1);
      }
    `;
    const child = spawn(php, ['-r', script, root, String(year), String(wakeAt)], {
      windowsHide: true,
      stdio: ['ignore', 'pipe', 'pipe'],
    });
    let stdout = '';
    let stderr = '';
    const timer = setTimeout(() => child.kill(), 20000);
    child.stdout.on('data', chunk => { stdout += chunk; });
    child.stderr.on('data', chunk => { stderr += chunk; });
    child.on('error', error => {
      clearTimeout(timer);
      resolve({ status: -1, error: error.message });
    });
    child.on('close', status => {
      clearTimeout(timer);
      resolve({ status, stdout: stdout.trim(), stderr: stderr.trim() });
    });
  });
}

function cleanup() {
  if (startYear === null) return;
  sql(`DELETE FROM school_years WHERE start_year = ${startYear};`);
}

(async () => {
  try {
    startYear = 1900 + (Date.now() % 50);
    while (Number(sql(`SELECT COUNT(*) FROM school_years WHERE start_year = ${startYear};`)) !== 0) {
      startYear += 1;
      if (startYear > 2099) throw new Error('no unused temporary school year available');
    }
    if (startYear > 2000) throw new Error('temporary school year must stay in the historical test range');

    const wakeAt = microtimeNow() + 2;
    const results = await Promise.all(Array.from({ length: workers }, () => createSchoolYear(startYear, wakeAt)));
    const succeeded = results.filter(result => result.status === 0);
    const ids = succeeded.map(result => {
      try { return JSON.parse(result.stdout).id; } catch { return null; }
    });
    check('every concurrent first request succeeds', succeeded.length === workers, results.map(result => `${result.status}:${result.stderr || result.stdout}`).join(' | '));
    check('all callers receive the same school-year row', ids.length === workers && ids.every(id => Number.isInteger(id) && id === ids[0]), `ids=${ids.join(',')}`);
    const rows = sql(`SELECT COUNT(*) FROM school_years WHERE start_year = ${startYear};`);
    check('only one school-year row is created', rows === '1', `rows=${rows}`);
    const labels = sql(`SELECT CONCAT(start_year, '-', start_year + 1) FROM school_years WHERE start_year = ${startYear};`);
    check('the concurrent row uses the canonical calendar label', labels === `${startYear}-${startYear + 1}`, `label=${labels}`);
  } catch (error) {
    failures += 1;
    console.error(`FAIL: test setup or execution - ${error.stack || error.message}`);
  } finally {
    try {
      cleanup();
      if (startYear !== null) {
        const remaining = sql(`SELECT COUNT(*) FROM school_years WHERE start_year = ${startYear};`);
        check('fixture cleanup removes the temporary school year', remaining === '0', `remaining=${remaining}`);
      }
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

function microtimeNow() {
  return Date.now() / 1000;
}
