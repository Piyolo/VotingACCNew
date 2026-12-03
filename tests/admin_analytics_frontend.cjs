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
    console,
    ANALYTICS_API: 'api/analytics.php',
    ELECTIONS_API: 'elections',
    activeSchoolYear: { id: '10', label: '2026-2027', is_active: true },
});

for (const name of ['fetchAnalytics', 'fetchOverviewAnalytics', 'fetchElectionAnalytics', 'fetchElectionDetail']) {
    vm.runInContext(functionSource(name), context, { filename: `admin/dashboard.php:${name}` });
}

let failures = 0;
async function check(name, callback) {
    try {
        await callback();
        console.log(`PASS: ${name}`);
    } catch (error) {
        failures++;
        console.error(`FAIL: ${name}\n${error.message}`);
    }
}

(async () => {
    await check('overview no longer stores turnout history in localStorage', () => {
        assert.ok(!source.includes("localStorage.getItem('turnoutHistory')"));
        assert.ok(!source.includes("localStorage.setItem('turnoutHistory'"));
        assert.match(source, /const ANALYTICS_API = 'api\/analytics\.php'/);
    });

    await check('analytics requests use the authenticated aggregation endpoint and skip empty parameters', async () => {
        let requested = '';
        context.fetch = async url => {
            requested = url;
            return { ok: true, json: async () => ({ scope: 'overview' }) };
        };
        const data = await context.fetchAnalytics('overview', { school_year_id: 5, empty: '', missing: null });
        assert.equal(data.scope, 'overview');
        assert.equal(requested, 'api/analytics.php?scope=overview&school_year_id=5');
    });

    await check('overview analytics default to the active school year and honor an explicit scope', async () => {
        const requested = [];
        context.fetch = async url => {
            requested.push(url);
            return { ok: true, json: async () => ({}) };
        };
        await context.fetchOverviewAnalytics();
        await context.fetchOverviewAnalytics('9');
        assert.deepEqual(requested, [
            'api/analytics.php?scope=overview&school_year_id=10',
            'api/analytics.php?scope=overview&school_year_id=9',
        ]);
    });

    await check('analytics failures reject instead of returning empty data', async () => {
        context.fetch = async () => ({ ok: false });
        await assert.rejects(() => context.fetchAnalytics('overview'), /Could not load analytics/);
    });

    await check('election detail merges analytics turnout and vote totals', async () => {
        const requested = [];
        context.fetch = async url => {
            requested.push(url);
            if (url.startsWith('elections')) {
                return { ok: true, json: async () => ({ id: 7, name: 'SSG', ballots_cast: 1, vote_count: 1 }) };
            }
            return { ok: true, json: async () => ({ participating_voters: 42, vote_records: 90 }) };
        };
        const detail = await context.fetchElectionDetail(7);
        assert.deepEqual(requested, ['elections?id=7', 'api/analytics.php?scope=election&id=7']);
        assert.equal(detail.name, 'SSG');
        assert.equal(detail.ballots_cast, 42);
        assert.equal(detail.vote_count, 90);
    });

    await check('election detail rejects a failed election response', async () => {
        context.fetch = async url => url.startsWith('elections')
            ? { ok: false, json: async () => ({}) }
            : { ok: true, json: async () => ({}) };
        await assert.rejects(() => context.fetchElectionDetail(7), /Could not load election results/);
    });

    await check('removed chart helpers are not reintroduced', () => {
        for (const name of ['chartValueListHtml', 'chartDataLabelPlugin', 'electionAnalyticsChartsHtml', 'renderElectionAnalyticsCharts']) {
            assert.ok(!source.includes(name), `${name} stays removed`);
        }
    });

    if (failures > 0) {
        console.error(`\n${failures} analytics frontend assertion(s) failed`);
        process.exitCode = 1;
        return;
    }
    console.log('\nAll admin analytics frontend assertions passed');
})();
