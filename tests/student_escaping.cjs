const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '..', 'student', 'dashboard.php'), 'utf8');
const lines = source.split(/\r?\n/);
const helpers = [];
for (let i = 0; i < lines.length; i++) {
    const start = lines[i].match(/^([ \t]*)function escHtml\(str\) \{/);
    if (!start) continue;
    let helper = lines[i];
    while (++i < lines.length) {
        helper += `\n${lines[i]}`;
        if (lines[i] === `${start[1]}}`) break;
    }
    helpers.push(helper);
}
assert.ok(helpers.length >= 2, 'student dashboard defines escHtml in both render branches');

const document = {
  createElement() {
    let text = '';
    return {
      set textContent(value) { text = String(value ?? ''); },
      get innerHTML() {
        return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
      },
    };
  },
};

const payload = `x" onmouseover="alert(document.domain)`;
for (const [index, helper] of helpers.entries()) {
    const context = vm.createContext({ document });
    vm.runInContext(`${helper}\nthis.escHtml = escHtml;`, context);

    const escaped = context.escHtml(payload);
    assert.ok(escaped.includes('&quot;'), `helper ${index + 1}: double quotes must be encoded: ${escaped}`);
    assert.ok(!escaped.includes('"'), `helper ${index + 1}: escaped attribute value contains a raw quote: ${escaped}`);
    assert.equal(context.escHtml(`x' onmouseover='alert(1)`).includes('&#39;'), true, `helper ${index + 1}: single quotes must be encoded`);
    assert.equal(context.escHtml('<img src=x onerror=alert(1)>'), '&lt;img src=x onerror=alert(1)&gt;');
}

console.log('PASS: student HTML escaping is safe for quoted attributes');
