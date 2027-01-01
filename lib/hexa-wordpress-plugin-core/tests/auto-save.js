/** Runs the rendered save-on-change script on a small stand-in page, with every request answered by the test. */
'use strict';

const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { join } = require('node:path');
const { createContext, runInContext } = require('node:vm');

const scripts = JSON.parse(execFileSync('php', [join(__dirname, 'auto-save.php'), '--scripts'], { encoding: 'utf8' }));

/** Match the few selectors the scripts use: a tag, classes, attributes and :not() around one attribute. */
function matches(element, selector) {
    return selector.split(',').some((part) => {
        const nots = [...part.matchAll(/:not\((\[[^\]]+\])\)/g)].map((found) => found[1]);
        const rest = part.replace(/:not\([^)]*\)/g, '').trim();
        const attribute = (text) => {
            const [, name, value] = text.match(/^\[([\w-]+)(?:=([^\]]*))?\]$/);
            return value === undefined ? name in element.attributes : element.attributes[name] === value;
        };
        const tag = rest.match(/^[a-z]+/);
        return (!tag || tag[0] === element.tag)
            && [...rest.matchAll(/\.([\w-]+)/g)].every((found) => element.className.split(' ').includes(found[1]))
            && [...rest.matchAll(/\[[^\]]+\]/g)].every((found) => attribute(found[0]))
            && !nots.some(attribute);
    });
}

/** One element with just the parts of the browser's own that the scripts touch. */
class Element {
    constructor(tag, attributes = {}, children = []) {
        Object.assign(this, { tag, attributes, children: [], parentElement: null, className: attributes.class || '', dataset: {}, hidden: false, textContent: '', listeners: [] });
        Object.assign(this, { name: attributes.name, type: attributes.type || '', value: attributes.value || '', checked: 'checked' in attributes, disabled: false });
        this.append(...children);
    }
    append(...children) { for (const child of children) { child.parentElement = this; this.children.push(child); } }
    get isConnected() { return this === Element.page || Boolean(this.parentElement && this.parentElement.isConnected); }
    set innerHTML(html) { this.children = []; for (const [, tag, name] of html.matchAll(/<(span|button)(?:[^>]*class="([^"]*)")?/g)) this.append(new Element(tag, { class: name || '' })); }
    matches(selector) { return matches(this, selector); }
    contains(other) { for (let at = other; at; at = at.parentElement) if (at === this) return true; return false; }
    querySelectorAll(selector) { return this.children.flatMap((child) => [...(child.matches(selector) ? [child] : []), ...child.querySelectorAll(selector)]); }
    querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
    addEventListener(name, listener, options = {}) { this.listeners.push({ name, listener, options }); }
    /** Send an event down to this element and back up, the way a browser does. */
    fire(name) {
        const path = [];
        for (let at = this; at; at = at.parentElement) path.push(at);
        let stopped = false;
        const event = { target: this, preventDefault() { this.prevented = true; }, stopPropagation() { stopped = true; } };
        for (const capture of [true, false]) for (const at of capture ? [...path].reverse() : path) {
            for (const one of at.listeners) if (!stopped && one.name === name && Boolean(one.options.capture) === capture && !(one.options.signal && one.options.signal.aborted)) one.listener(event);
        }
        return event;
    }
}

const unit = (...children) => new Element('div', { 'data-hpc-autosave-unit': '' }, children);
const text = (name, value) => new Element('input', { name, value, type: 'text' });
/** Let timers and answers that are already due have their turn. */
const turn = () => new Promise((resolve) => setTimeout(resolve, 5));

/** Build a form, attach the script and collect what it sends. `answer` decides every reply. */
function page(units, options = {}) {
    const root = new Element('form', {}, units), sent = [], windowEvents = new Element('window');
    Element.page = root;
    const state = { answer: async () => ({ success: true, data: { tone: 'success' } }), open: 0, most: 0 };
    const context = createContext({ AbortController, Blob, FormData, URLSearchParams, setTimeout, clearTimeout, console,
        document: { createElement: (tag) => new Element(tag), activeElement: null, addEventListener() {}, querySelectorAll: () => [], readyState: 'complete' },
        fetch: async (url, request) => {
            sent.push(Object.fromEntries(request.body));
            state.most = Math.max(state.most, ++state.open);
            try { const reply = await state.answer(sent.at(-1)); return { status: 200, text: async () => typeof reply === 'string' ? reply : JSON.stringify(reply) }; } finally { state.open--; }
        } });
    context.window = Object.assign(windowEvents, { ajaxurl: '/ajax' });
    for (const script of scripts) runInContext(script, context);
    const save = windowEvents.HexaWpCoreAutoSave.attach(root, { fields: { action: 'save' }, pause: 20, ...options });
    return { root, sent, state, save, windowEvents, context, said: (one) => { const line = one.querySelector('.hpc-autosave'); return line ? [line.dataset.state, line.querySelector('.hpc-autosave-text').textContent] : null; } };
}

/** Set a field and fire what a browser fires for it. */
function change(field, value, ...events) {
    field.fire('focusin');
    if (field.type === 'checkbox') field.checked = value; else field.value = value;
    for (const name of events.length ? events : ['input', 'change']) field.fire(name);
}

(async () => {
    // A choice saves at once, alone, and an empty box is sent as off.
    let box = new Element('input', { name: 'on', type: 'checkbox', value: '1', checked: '' }), one = unit(box), two = unit(text('name', 'Ann'));
    let test = page([one, two]);
    change(box, false);
    await turn();
    await test.save.settled();
    assert.deepEqual(test.sent, [{ action: 'save', on: '' }], 'Only the changed setting is sent.');
    assert.deepEqual(test.said(one), ['saved', 'Saved']);
    assert.equal(test.said(two), null);

    // Typing saves after a rest, not per letter, and leaving the field afterwards sends nothing twice.
    const field = two.querySelector('input');
    change(field, 'An', 'input');
    change(field, 'Anna', 'input');
    field.fire('click');
    await turn();
    assert.equal(test.sent.length, 1, 'Nothing is sent while someone types.');
    await new Promise((resolve) => setTimeout(resolve, 30));
    await test.save.settled();
    field.fire('change');
    await turn();
    assert.deepEqual(test.sent.slice(1), [{ action: 'save', name: 'Anna' }]);

    // Two quick changes: the second waits for the first, and a change back during a save is sent too.
    let release;
    test.state.answer = () => new Promise((resolve) => { release = () => resolve({ success: true, data: { tone: 'success' } }); });
    change(box, true);
    await turn();
    change(field, 'Bo');
    change(box, false);
    await turn();
    assert.equal(test.sent.length, 3, 'One request at a time.');
    release();
    await turn();
    release();
    await turn();
    release();
    await test.save.settled();
    assert.deepEqual(test.sent.slice(2), [{ action: 'save', on: '1' }, { action: 'save', name: 'Bo' }, { action: 'save', on: '' }]);
    assert.equal(test.state.most, 1);

    // A refusal keeps the value and the reason, is not repeated by a click, and clears once the value is put back.
    test.state.answer = async () => ({ success: true, data: { tone: 'error', message: 'Not saved. Too many.' } });
    change(field, 'Cleo');
    await turn();
    await test.save.settled();
    assert.deepEqual([field.value, ...test.said(two)], ['Cleo', 'error', 'Not saved. Too many.']);
    assert.ok(test.windowEvents.fire('beforeunload').prevented, 'Leaving with a refused change asks first.');
    two.fire('click');
    await turn();
    assert.equal(test.sent.length, 6);
    change(field, 'Bo');
    await turn();
    assert.equal(test.said(two)[0], '');
    assert.equal(test.sent.length, 6, 'The stored value needs no request.');

    // A lost answer can be tried again.
    test.state.answer = async () => '<html>';
    change(field, 'Dan');
    await turn();
    await test.save.settled();
    assert.match(test.said(two)[1], /^Not saved\. Server returned an invalid response/);
    test.state.answer = async () => ({ success: true, data: { tone: 'warning', message: 'Saved here, sent later.' } });
    two.querySelector('button').fire('click');
    await test.save.settled();
    assert.deepEqual(test.said(two), ['warning', 'Saved here, sent later.']);

    // A group is one setting. Unfinished it waits with a hint; finished it goes as a whole. A new one is known when reached.
    const inner = unit(text('title', '')), group = unit(inner, unit(text('body', '')));
    test = page([], { ready: (whole) => whole.querySelectorAll('[name]').every((part) => part.value) || 'Write both.' });
    test.root.append(group);
    change(inner.querySelector('input'), 'Parking');
    await turn();
    assert.deepEqual([test.sent.length, ...test.said(group)], [0, 'waiting', 'Write both.']);
    change(group.querySelectorAll('input')[1], 'Behind the house');
    await turn();
    await test.save.settled();
    assert.deepEqual(test.sent, [{ action: 'save', title: 'Parking', body: 'Behind the house' }]);

    // An old page says what to do instead of failing without a reason.
    test.state.answer = async () => ({ success: false, data: { code: 'invalid_nonce', message: 'x' } });
    change(inner.querySelector('input'), 'Garage');
    await turn();
    await test.save.settled();
    assert.match(test.said(group)[1], /open for too long/);

    // The loader waits for the work, gives the reason when it fails, and runs the same work again on request.
    const loader = new Element('div', { class: 'hpc-loader' }, [new Element('p', { class: 'hexa-loader__text' }), new Element('button', { 'data-hexa-loader-retry': '' })]);
    Object.assign(loader.dataset, { loading: 'Reading', failed: 'Not loaded.' });
    test.root.append(loader);
    const words = loader.querySelector('.hexa-loader__text'), retry = loader.querySelector('button');
    let tries = 0;
    const work = test.windowEvents.HexaWpCoreLoader.run(loader, async () => { if (!tries++) throw Object.assign(new Error('No answer. Try again.'), { lost: true }); return 'list'; });
    await turn();
    assert.deepEqual([loader.dataset.hexaLoader, words.textContent, retry.hidden, loader.hidden], ['failed', 'No answer. Try again.', false, false]);
    retry.onclick();
    assert.equal(await work, 'list');
    assert.deepEqual([loader.hidden, tries], [true, 2]);

    console.log('PASS: auto-save script.');
})().catch((error) => { console.error(error); process.exit(1); });
