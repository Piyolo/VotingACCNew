const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'student', 'dashboard.php'), 'utf8');
function functionSource(name) {
    const start = source.search(new RegExp(`^\\s*function ${name}\\(`, 'm'));
    assert.notEqual(start, -1, `student dashboard defines ${name}`);
    const end = source.indexOf('\n    }', start);
    assert.notEqual(end, -1, `student dashboard closes ${name}`);
    return source.slice(start, end + 6);
}

const context = vm.createContext({
    escHtml: value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]),
});
for (const name of ['studentVoteElections', 'rankStudentResults', 'studentResultsRowsHtml']) {
    vm.runInContext(functionSource(name), context, { filename: `student/dashboard.php:${name}` });
}

let failures = 0;
function check(name, callback) {
    try { callback(); console.log(`PASS: ${name}`); }
    catch (error) { failures++; console.error(`FAIL: ${name}\n${error.message}`); }
}

const election = (id, status) => ({ id, config: { status } });
check('ballot lists keep upcoming and ongoing elections but exclude ended history', () => {
    const result = context.studentVoteElections([
        election(1, 'scheduled'), election(2, 'ongoing'), election(3, 'closed'), election(4, 'ended'), election(5, 'archived'),
    ]);
    assert.deepEqual(Array.from(result, item => item.id), [1, 2]);
});

const position = {
    title: 'Representative',
    winner_count: 2,
    candidates: [
        { id: 3, name: 'Ana Cruz', vote_count: 90 },
        { id: 1, name: 'Sophia Gray', vote_count: 120 },
        { id: 4, name: 'Leo Ramos', vote_count: 50 },
        { id: 2, name: 'Mark Santos', vote_count: 90 },
    ],
};
check('live results use competition ranking and mark every clear winning seat', () => {
    const ranked = context.rankStudentResults(position);
    assert.deepEqual(Array.from(ranked, candidate => candidate.rank), [1, 2, 2, 4]);
    assert.deepEqual(Array.from(ranked, candidate => candidate.name), ['Sophia Gray', 'Mark Santos', 'Ana Cruz', 'Leo Ramos']);
    assert.deepEqual(Array.from(ranked.filter(candidate => candidate.isWinner), candidate => candidate.name), ['Sophia Gray', 'Mark Santos']);
});

check('a cutoff tie highlights only candidates clear of the tied seat', () => {
    const ranked = context.rankStudentResults({
        winner_count: 2,
        has_tie: true,
        candidates: [
            { id: 1, name: 'Sophia Gray', vote_count: 120, rank: 1 },
            { id: 2, name: 'Mark Santos', vote_count: 90, rank: 2 },
            { id: 3, name: 'Ana Cruz', vote_count: 90, rank: 2 },
            { id: 4, name: 'Leo Ramos', vote_count: 50, rank: 4 },
        ],
    });
    assert.deepEqual(Array.from(ranked.filter(candidate => candidate.isWinner), candidate => candidate.name), ['Sophia Gray']);
    assert.equal(ranked.filter(candidate => candidate.isTiedCutoff).length, 2);
});

check('multi-seat cutoff ties keep only candidates above the cutoff as winners', () => {
    const ranked = context.rankStudentResults({
        winner_count: 3,
        has_tie: true,
        candidates: [
            { id: 1, name: 'Sophia Gray', vote_count: 120 },
            { id: 2, name: 'Mark Santos', vote_count: 90 },
            { id: 3, name: 'Ana Cruz', vote_count: 90 },
            { id: 4, name: 'Leo Ramos', vote_count: 90 },
            { id: 5, name: 'Eli Five', vote_count: 50 },
        ],
    });
    assert.deepEqual(Array.from(ranked.filter(candidate => candidate.isWinner), candidate => candidate.name), ['Sophia Gray']);
    assert.deepEqual(Array.from(ranked.filter(candidate => candidate.isTiedCutoff), candidate => candidate.name), ['Mark Santos', 'Ana Cruz', 'Leo Ramos']);
});

check('zero-vote positions do not produce student winners', () => {
    const ranked = context.rankStudentResults({
        winner_count: 2,
        has_tie: false,
        candidates: [
            { id: 1, name: 'Avery One', vote_count: 0 },
            { id: 2, name: 'Blair Two', vote_count: 0 },
        ],
    });
    assert.equal(ranked.filter(candidate => candidate.isWinner).length, 0);
    assert.equal(ranked.filter(candidate => candidate.isTiedCutoff).length, 0);
});

check('winner rows are larger and identify the winning rank, name, and vote count', () => {
    const ranked = context.rankStudentResults(position);
    const html = context.studentResultsRowsHtml(position, ranked);
    assert.match(html, /result-row is-winner/);
    assert.match(html, /result-winner-badge/);
    assert.match(html, /01/);
    assert.match(html, /Sophia Gray/);
    assert.match(html, /120 votes/);
    assert.match(html, /02/);
    assert.match(html, /90 votes/);
});

check('candidate names remain escaped in live-result markup', () => {
    const ranked = context.rankStudentResults({ winner_count: 1, candidates: [{ id: 1, name: '<img src=x onerror=alert(1)>', vote_count: 5 }] });
    const html = context.studentResultsRowsHtml({ winner_count: 1 }, ranked);
    assert.ok(!html.includes('<img src=x'));
    assert.ok(html.includes('&lt;img src=x onerror=alert(1)&gt;'));
});

if (failures) process.exit(1);
console.log('PASS: student result ranking and winner rendering contracts are intact');
