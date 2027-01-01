/** Compare the page's password check with the server's, and run the list on a stand-in page. Run: node tests/strong-password.js */
'use strict';

const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { runInNewContext } = require('node:vm');

const source = join(__dirname, '../src/StrongPassword');
const php = process.env.PHP_BINARY || 'php';
const sets = JSON.parse(execFileSync(php, [join(__dirname, 'strong-password.php'), '--fixture'], { encoding: 'utf8' }));
const plain = (value) => JSON.parse(JSON.stringify(value));

/** Make a page element that keeps only what the script uses. */
function element(dataset, children = []) {
    return { dataset, hidden: false, children, value: '', id: '', listeners: {}, attributes: {},
        addEventListener(name, run) { this.listeners[name] = run; },
        getAttribute(name) { return this.attributes[name] ?? null; },
        setAttribute(name, value) { this.attributes[name] = value; },
        querySelectorAll(selector) { return this.children.filter((child) => (selector.includes('when') ? child.dataset.passwordWhen : child.dataset.passwordRule)); } };
}

/** Load both files as the page does, with one list and up to two boxes. */
function page(rules, again) {
    const words = () => [element({ passwordWhen: 'ok' }), element({ passwordWhen: 'open' })];
    const items = ['length', 'lower', 'upper', 'digit', 'symbol', 'match', ...Object.keys(rules.forbid || {})].map((id) => element({ passwordRule: id }, words()));
    const [box, second] = [element({}), element({})];
    box.attributes['aria-describedby'] = 'help';
    const list = Object.assign(element({ passwordFor: 'box', passwordRules: JSON.stringify(rules), ...(again ? { passwordAgain: 'second' } : {}) }, items), { id: 'list' });
    const timers = [];
    const window = {};
    const document = { readyState: 'complete', getElementById: (id) => ({ box, second })[id] || null,
        querySelectorAll: (selector) => (selector === '[data-password-rules]' ? [list] : []) };
    const context = { window, self: window, document, crypto, WeakMap, setInterval: (run) => timers.push(run), console };
    for (const file of ['library/strong-password.js', 'password-list.js']) runInNewContext(readFileSync(join(source, file), 'utf8'), context);
    return { window, box, second, list, items, look: () => timers.forEach((run) => run()), item: (id) => items.find((row) => row.dataset.passwordRule === id) };
}

let compared = 0;
for (const { rules, cases } of sets) {
    const [one, two] = [page(rules, false), page(rules, true)];
    for (const [password, rows, both] of cases) {
        one.box.value = two.box.value = password;
        two.second.value = 'Abcdefghijklmn1!';
        assert.deepEqual(plain(one.window.HexaWpCoreStrongPassword.of(one.box).rows()), rows, `Page and server disagree on ${JSON.stringify(password)}`);
        assert.deepEqual(plain(two.window.HexaWpCoreStrongPassword.of(two.box).rows()), both, `Page and server disagree on two boxes with ${JSON.stringify(password)}`);
        compared += 2;
    }
}
console.log(`PASS: The page and the server give the same rows (${compared} comparisons).`);

const { window, box, list, item, look } = page(sets[1].rules, false);
const joined = window.HexaWpCoreStrongPassword.of(box);
assert.equal(box.attributes['aria-describedby'], 'help list');
assert.equal(item('length').dataset.ok, 'false');
assert.equal(item('match').hidden, true);
box.value = 'Abcdefghijklmn1!';
box.listeners.input();
assert.deepEqual(['length', 'lower', 'upper', 'digit', 'symbol'].map((id) => item(id).dataset.ok), Array(5).fill('true'));
assert.deepEqual(item('digit').children.map((words) => words.hidden), [false, true]);
console.log('PASS: Typing sets every rule and the words for its state.');
assert.equal(item('edges').hidden, true);
box.value += ' ';
look();
assert.deepEqual([item('edges').hidden, joined.passes()], [false, false]);
box.value = 'abc';
look();
assert.deepEqual([item('edges').hidden, item('upper').dataset.ok, joined.passes()], [true, 'false', false]);
console.log('PASS: A box filled without telling the page is noticed, and a forbidden thing shows only while it is there.');
const made = new Set(Array.from({ length: 500 }, () => joined.generate()));
assert.equal(made.size, 500);
assert.ok([...made].every((password) => { box.value = password; return joined.passes(); }));
assert.equal(box.value.length, 20);
const stuck = page({ forbid: { all: { label: 'x', pattern: '.' } } });
assert.throws(() => stuck.window.HexaWpCoreStrongPassword.of(stuck.box).generate());
console.log('PASS: Every generated password passes, and rules nothing can meet end in an error.');
