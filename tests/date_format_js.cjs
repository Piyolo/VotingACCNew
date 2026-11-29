const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

process.env.TZ = 'Pacific/Honolulu';
const source = fs.readFileSync(path.join(__dirname, '..', 'assets', 'date-format.js'), 'utf8');
const context = { window: {}, Date, Intl };
vm.runInNewContext(source, context);
const formatDisplayDate = context.window.formatDisplayDate;

assert.equal(typeof formatDisplayDate, 'function');
assert.equal(formatDisplayDate('2026-11-24'), 'November 24, 2026');
assert.equal(formatDisplayDate('2026-11-24 08:00:00'), 'November 24, 2026');
assert.equal(formatDisplayDate(new Date(2026, 10, 24)), 'November 24, 2026');
assert.equal(formatDisplayDate(new Date('2026-11-25T08:00:00Z')), 'November 24, 2026');
assert.equal(formatDisplayDate(''), '—');
assert.equal(formatDisplayDate(null), '—');
assert.equal(formatDisplayDate('not-a-date'), '—');

console.log('PASS: JavaScript word-month formatter is timezone-safe and preserves empty states');
