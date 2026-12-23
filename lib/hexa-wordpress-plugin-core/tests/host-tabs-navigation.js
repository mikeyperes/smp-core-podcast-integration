/** Runs the rendered host-tab script in both navigation modes. */
'use strict';

const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { join } = require('node:path');
const { runInNewContext } = require('node:vm');

const fixtures = JSON.parse(execFileSync('php', [join(__dirname, 'host-tabs-sidebar.php'), '--navigation-fixture'], { encoding: 'utf8' }));
const origin = 'https://example.test';
const pageUrl = origin + '/wp-admin/options-general.php?page=example';

/** Capture the click, panel update, history change and AJAX calls for one rendered tab set. */
async function followOverview(html) {
    const listeners = {};
    const requests = [];
    const historyEntries = [];
    const selected = {};
    const panel = {
        classList: { toggle() {} },
        dataset: {},
        innerHTML: 'Initial panel',
        setAttribute(name, value) { this[name] = value; },
        querySelectorAll() { return []; },
    };
    const tabs = [...html.matchAll(/<a [^>]*href="([^"]*)" data-hpc-host-tab="([^"]*)"/g)].map(([, href, tab]) => ({
        href,
        addEventListener(name, handler) { this[name] = handler; },
        classList: { toggle() {} },
        getAttribute(name) { return name === 'href' ? href : tab; },
        setAttribute(name, value) { if (name === 'aria-selected') selected[tab] = value; },
    }));
    const [, ajaxAction] = html.match(/data-ajax-action="([^"]*)"/);
    const [, script] = html.match(/<script>\s*(\(function\(\)\{\s*var root = document\.getElementById[\s\S]*?)<\/script>/);
    const root = {
        id: 'example-tabs',
        dataset: { activeTab: 'features', ajaxAction, ajaxUrl: '/wp-admin/admin-ajax.php', nonce: 'test-nonce', pageUrl, panelId: 'example-panel' },
        dispatchEvent() {},
        querySelector() { return null; },
        querySelectorAll() { return tabs; },
    };
    const location = { origin, href: pageUrl, search: '?page=example&tab=features' };
    const history = {
        pushState(state, title, href) { historyEntries.push(href); },
    };

    runInNewContext(script, {
        URL,
        URLSearchParams,
        CustomEvent: class {},
        document: {
            dispatchEvent() {},
            getElementById(id) { return id === root.id ? root : panel; },
        },
        history,
        window: {
            history,
            location,
            addEventListener(name, handler) { listeners[name] = handler; },
        },
        async fetch(endpoint, options) {
            requests.push({ endpoint, body: new URLSearchParams(options.body) });
            return { json: async () => ({ success: true, data: { tab: 'overview', html: '<p>Overview panel</p>' } }) };
        },
    });

    const event = { defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
    const overview = tabs.find(tab => tab.getAttribute('data-hpc-host-tab') === 'overview');
    overview.click?.(event);
    await new Promise(resolve => setImmediate(resolve));
    return { event, overview, listeners, requests, historyEntries, selected, panel, root };
}

/** Assert that native links stay intact and configured AJAX links replace only the panel. */
async function testNavigation() {
    const native = await followOverview(fixtures.native);
    assert.equal(native.overview.href, '/wp-admin/options-general.php?page=example&tab=overview');
    assert.equal(native.event.defaultPrevented, false);
    assert.equal(native.listeners.popstate, undefined);
    assert.equal(native.requests.length, 0);
    assert.equal(native.panel.innerHTML, 'Initial panel');

    const ajax = await followOverview(fixtures.ajax);
    assert.equal(ajax.event.defaultPrevented, true);
    assert.equal(typeof ajax.listeners.popstate, 'function');
    assert.equal(ajax.requests.length, 1);
    assert.equal(ajax.requests[0].endpoint, '/wp-admin/admin-ajax.php');
    assert.equal(ajax.requests[0].body.get('action'), 'example_load_tab');
    assert.equal(ajax.requests[0].body.get('nonce'), 'test-nonce');
    assert.equal(ajax.requests[0].body.get('tab'), 'overview');
    assert.equal(ajax.panel.innerHTML, '<p>Overview panel</p>');
    assert.equal(ajax.root.dataset.activeTab, 'overview');
    assert.equal(ajax.selected.overview, 'true');
    assert.deepEqual(ajax.historyEntries, [ajax.overview.href]);
}

testNavigation().then(() => {
    console.log('PASS: native host tabs follow their links and AJAX host tabs replace the panel.');
}).catch(error => {
    console.error(error);
    process.exitCode = 1;
});
