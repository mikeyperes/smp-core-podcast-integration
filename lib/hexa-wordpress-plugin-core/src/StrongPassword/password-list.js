/**
 * Keep a plugin's own password checklist in step with its password box. The rules and the check are the library's
 * (window.StrongPassword). This file writes no HTML: it only sets states on markup the plugin printed.
 */
(function () {
    'use strict';
    /** Which list belongs to which box, so a plugin can ask about its box. */
    const lists = new WeakMap();
    /** A password manager may fill a box without telling the page, so the box is also looked at this often. */
    const LOOK_EVERY = 300;
    /** No characters that look alike or that forms, addresses and firewalls treat as special. */
    const LETTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!#+-=?@_';
    const GENERATED = 24;

    /** Return the library's rows, then one row for each forbidden thing the password holds. PasswordRules::rows() does the same. */
    function check(password, again, rules) {
        const held = Object.entries(rules.forbid || {}).filter(([, rule]) => new RegExp(rule.pattern, 'u').test(password));
        return window.StrongPassword.check(password, again, rules).concat(held.map(([id, rule]) => ({id, label: rule.label, ok: false})));
    }

    /** Make a random password that passes every rule, or stop with an error when the rules cannot be met. */
    function make(rules) {
        const {min, max} = window.StrongPassword.rulesWith(rules);
        const length = Math.min(Math.max(min, GENERATED), max);
        for (let attempt = 0; attempt < 1000; attempt++) {
            // The alphabet is tiny beside 2^32, so the remainder favors no character in any way that matters.
            const password = Array.from(crypto.getRandomValues(new Uint32Array(length)), (number) => LETTERS[number % LETTERS.length]).join('');
            if (window.StrongPassword.passes(check(password, undefined, rules))) return password;
        }
        throw new Error('No password can be made for these rules.');
    }

    /** Join one list to its box and return what a plugin may do with it. */
    function connect(list) {
        const input = document.getElementById(list.dataset.passwordFor);
        if (!input || lists.has(input)) return lists.get(input);
        const second = document.getElementById(list.dataset.passwordAgain || '');
        const rules = JSON.parse(list.dataset.passwordRules);
        let seen = null;
        /** Check what is in the boxes at this moment. */
        const rows = () => check(input.value, second ? second.value : undefined, rules);

        /** Set the state of every printed rule. A rule without a row is hidden. */
        function refresh() {
            const now = `${input.value}\n${second ? second.value : ''}`;
            if (now === seen) return;
            seen = now;
            const found = new Map(rows().map((row) => [row.id, row.ok]));
            list.querySelectorAll('[data-password-rule]').forEach((item) => {
                const ok = found.get(item.dataset.passwordRule);
                item.hidden = ok === undefined;
                item.dataset.ok = String(ok === true);
                item.querySelectorAll('[data-password-when]').forEach((words) => {
                    words.hidden = (words.dataset.passwordWhen === 'ok') !== (ok === true);
                });
            });
        }

        const joined = {
            rows,
            refresh,
            /** Say whether every rule holds for what is in the box now. */
            passes: () => window.StrongPassword.passes(rows()),
            /** Put a new passing password in the box, and in the second box when there is one. */
            generate() {
                input.value = make(rules);
                if (second) second.value = input.value;
                refresh();
                return input.value;
            },
        };
        [input, second].forEach((box) => box?.addEventListener('input', refresh));
        setInterval(refresh, LOOK_EVERY);
        if (list.id) input.setAttribute('aria-describedby', `${input.getAttribute('aria-describedby') || ''} ${list.id}`.trim());
        lists.set(input, joined);
        refresh();
        return joined;
    }

    window.HexaWpCoreStrongPassword = {connect, of: (input) => lists.get(input)};

    /** Join every list already in the page. */
    const start = () => document.querySelectorAll('[data-password-rules]').forEach(connect);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
