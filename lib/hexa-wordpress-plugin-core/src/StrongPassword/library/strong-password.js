// The strong password checklist: the rules, the check, and the list on the page that ticks as the person types.
// One file for the browser (global `StrongPassword`) and for Node (`require`), so nothing needs building.
(function (root, factory) {
  'use strict';
  var api = factory();
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.StrongPassword = api;
  if (typeof document !== 'undefined') api.start(document);
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  /** The rules every system starts from. `rules.json` is this object written out, for servers to read. */
  var DEFAULTS = {
    min: 10,
    max: 128,
    lower: true,
    upper: true,
    digit: true,
    symbol: true,
    labels: {
      length: 'At least {min} characters',
      lower: 'A small letter',
      upper: 'A capital letter',
      digit: 'A number',
      symbol: 'A symbol, such as ! or #',
      match: 'Both boxes match'
    }
  };

  /** What each rule looks for. Letters of every alphabet count, not only a to z. */
  var TESTS = {
    lower: /\p{Ll}/u,
    upper: /\p{Lu}/u,
    digit: /\p{Nd}/u,
    symbol: /[^\p{L}\p{N}\s]/u
  };

  /** The defaults with a system's own values laid over them; labels are merged one by one. */
  function rulesWith(overrides) {
    var given = overrides || {};
    var rules = Object.assign({}, DEFAULTS, given);
    rules.labels = Object.assign({}, DEFAULTS.labels, given.labels || {});
    return rules;
  }

  /**
   * Checks one password. Returns one row per rule in use, in the order shown: {id, label, ok}.
   * `again` is the second box's text; leave it undefined where there is no second box and the row is left out.
   */
  function check(password, again, overrides) {
    var rules = rulesWith(overrides);
    var text = String(password == null ? '' : password);
    var length = Array.from(text).length;
    var rows = [{ id: 'length', label: rules.labels.length.replace('{min}', rules.min), ok: length >= rules.min && length <= rules.max }];
    Object.keys(TESTS).forEach(function (id) {
      if (rules[id]) rows.push({ id: id, label: rules.labels[id], ok: TESTS[id].test(text) });
    });
    if (again !== undefined) rows.push({ id: 'match', label: rules.labels.match, ok: text !== '' && text === String(again) });
    return rows;
  }

  /** True when every row of a check passed. */
  function passes(rows) {
    return rows.every(function (row) { return row.ok; });
  }

  /**
   * Puts the checklist under one password box and keeps it current. `options`: `again` (the second box),
   * `list` (the element to fill; made after the box when left out) and `rules` (a system's own values).
   * A form that holds the box is not sent while a row is open; the list is marked so the page can show why.
   */
  function attach(input, options) {
    var settings = options || {};
    var doc = input.ownerDocument;
    var list = settings.list || doc.createElement('ul');
    if (!settings.list) input.insertAdjacentElement('afterend', list);
    list.classList.add('sp-list');
    list.setAttribute('aria-live', 'polite');
    if (!list.id) list.id = (input.id || 'password') + '-rules';
    input.setAttribute('aria-describedby', list.id);

    /** Draws the rows again from what is in the boxes now; returns whether all passed. */
    function draw() {
      var rows = check(input.value, settings.again ? settings.again.value : undefined, settings.rules);
      list.textContent = '';
      rows.forEach(function (row) {
        var item = doc.createElement('li');
        item.className = 'sp-item ' + (row.ok ? 'sp-ok' : 'sp-open');
        item.dataset.rule = row.id;
        item.dataset.ok = row.ok ? 'true' : 'false';
        // The mark is real text, so the list reads right with no stylesheet at all (the bare-bones look).
        var mark = doc.createElement('span');
        mark.className = 'sp-mark';
        mark.setAttribute('aria-hidden', 'true');
        mark.textContent = row.ok ? '\u2713' : '\u25CB';
        var label = doc.createElement('span');
        label.className = 'sp-label';
        label.textContent = row.label;
        var state = doc.createElement('span');
        state.className = 'sp-state';
        state.textContent = row.ok ? ' (done)' : ' (missing)';
        item.appendChild(mark);
        item.appendChild(doc.createTextNode(' '));
        item.appendChild(label);
        item.appendChild(state);
        list.appendChild(item);
      });
      if (passes(rows)) list.classList.remove('sp-warn');
      return passes(rows);
    }

    input.addEventListener('input', draw);
    if (settings.again) settings.again.addEventListener('input', draw);
    if (input.form) {
      // Runs before a page's own "send" code when this script is loaded first, so a refused form is never half sent.
      input.form.addEventListener('submit', function (event) {
        if (draw()) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        list.classList.add('sp-warn');
        input.focus();
      });
    }
    draw();
    return { draw: draw };
  }

  /** The eye drawing, built node by node so a strict content security policy allows it. `open` false adds the stroke through it. */
  function eyeIcon(doc, open) {
    var ns = 'http://www.w3.org/2000/svg';
    var svg = doc.createElementNS(ns, 'svg');
    [['viewBox', '0 0 24 24'], ['width', '20'], ['height', '20'], ['fill', 'none'], ['stroke', 'currentColor'], ['stroke-width', '1.8'],
      ['stroke-linecap', 'round'], ['stroke-linejoin', 'round'], ['aria-hidden', 'true']].forEach(function (pair) { svg.setAttribute(pair[0], pair[1]); });
    var shapes = [['path', { d: 'M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z' }], ['circle', { cx: '12', cy: '12', r: '3' }]];
    if (!open) shapes.push(['path', { d: 'M4 4l16 16' }]);
    shapes.forEach(function (shape) {
      var node = doc.createElementNS(ns, shape[0]);
      Object.keys(shape[1]).forEach(function (name) { node.setAttribute(name, shape[1][name]); });
      svg.appendChild(node);
    });
    return svg;
  }

  /**
   * Puts a "show password" eye to the right of one password box. The box and the eye sit side by side in one
   * wrapper, so the eye never covers what a password manager draws inside the box. The words "Show" and "Hide"
   * are real text for the bare-bones look and for screen readers. The box turns back to dots when its form is sent.
   */
  function reveal(input, words) {
    var doc = input.ownerDocument;
    var text = Object.assign({ show: 'Show password', hide: 'Hide password' }, words || {});
    var field = doc.createElement('span');
    field.className = 'sp-field';
    input.parentNode.insertBefore(field, input);
    field.appendChild(input);
    var button = doc.createElement('button');
    button.type = 'button';
    button.className = 'sp-eye';
    field.appendChild(button);

    /** Sets the box to dots or plain text and redraws the eye to match. */
    function set(shown) {
      input.type = shown ? 'text' : 'password';
      button.textContent = '';
      button.appendChild(eyeIcon(doc, !shown));
      var label = doc.createElement('span');
      label.className = 'sp-eye-text';
      label.textContent = shown ? text.hide : text.show;
      button.appendChild(label);
      button.setAttribute('aria-pressed', shown ? 'true' : 'false');
      button.title = shown ? text.hide : text.show;
    }

    button.addEventListener('click', function () { set(input.type === 'password'); input.focus(); });
    if (input.form) input.form.addEventListener('submit', function () { set(false); });
    set(false);
    return { set: set, button: button };
  }

  /**
   * Attaches to every box marked in the page: `data-strong-password` on the box, with optional
   * `data-again="<selector of the second box>"`, `data-list="<selector of the list>"`, `data-rules='<JSON>'` and
   * `data-reveal="off"` to leave the eye out. A box marked only `data-show-password` gets the eye and no checklist.
   */
  function start(doc) {
    var run = function () {
      doc.querySelectorAll('input[data-strong-password]').forEach(function (input) {
        if (input.dataset.strongPasswordOn) return;
        input.dataset.strongPasswordOn = '1';
        var rules;
        try { rules = input.dataset.rules ? JSON.parse(input.dataset.rules) : undefined; } catch (error) { rules = undefined; }
        var second = input.dataset.again ? doc.querySelector(input.dataset.again) : null;
        // The eye comes with the checklist unless the page says data-reveal="off"; the list is placed first, so it
        // stays under the box and its eye.
        var listPlace = input.dataset.list ? doc.querySelector(input.dataset.list) : doc.createElement('ul');
        if (!input.dataset.list) input.insertAdjacentElement('afterend', listPlace);
        if (input.dataset.reveal !== 'off') { reveal(input); if (second) reveal(second); }
        attach(input, {
          list: listPlace,
          again: input.dataset.again ? doc.querySelector(input.dataset.again) : null,
          rules: rules
        });
      });
      // A password box with no checklist (a sign-in page) gets only the eye: mark it data-show-password.
      doc.querySelectorAll('input[data-show-password]').forEach(function (input) {
        if (input.dataset.showPasswordOn) return;
        input.dataset.showPasswordOn = '1';
        reveal(input);
      });
    };
    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', run);
    else run();
  }

  return { DEFAULTS: DEFAULTS, rulesWith: rulesWith, check: check, passes: passes, attach: attach, reveal: reveal, start: start };
});
