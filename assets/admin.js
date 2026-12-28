(function () {
    'use strict';

    // Show the chosen source's fields, and the storage warning only while another choice is picked.
    // Delegated because the settings tab can be loaded over AJAX.
    document.addEventListener('change', function (event) {
        var form = event.target.closest('.smp-settings');
        if (!form) return;
        if (event.target.closest('[data-smp-sources]')) {
            form.querySelectorAll('[data-smp-source]').forEach(function (panel) {
                panel.hidden = panel.disabled = panel.getAttribute('data-smp-source') !== event.target.value;
            });
        }
        if (event.target.closest('[data-smp-storage]')) {
            form.querySelector('[data-smp-storage-warning]').hidden = event.target.defaultChecked;
        }
    });

    // Track the current link independently for each field, including AJAX-loaded tabs.
    const sheetRequests = new WeakMap();

    // Clone the Core-rendered readiness badge without rebuilding its markup.
    function sheetPill(group, state) {
        return group.closest('[data-smp-source]').querySelector('[data-smp-pill="' + state + '"]').content.cloneNode(true);
    }

    // Only the Episodes result controls source readiness.
    function showReadiness(group, reason, hideReason = false) {
        if (group.dataset.smpSheet !== 'episodes') return;
        const form = group.closest('.smp-settings');
        form.querySelector('[data-smp-readiness]').replaceChildren(sheetPill(group, reason ? 'setup' : 'ready'));
        form.querySelector('[data-smp-reason]').textContent = hideReason ? '' : (reason || '');
    }

    // Keep each icon and its accessible name in sync, including before a response.
    function markColumn(row, state) {
        const mark = row.querySelector('[data-smp-result]');
        mark.textContent = state === 'Unchecked' ? '⚪' : (state === 'Found' ? '✅' : '❌');
        mark.setAttribute('aria-label', state);
    }

    // Only a public response can establish whether individual columns are present.
    function showSheet(group, data) {
        const status = group.querySelector('[data-smp-check-status]');
        const count = group.querySelector('[data-smp-count]');
        if (typeof data.public !== 'boolean' || (data.public && !Array.isArray(data.missing))) {
            throw new Error('Could not check the sheet.');
        }
        showReadiness(group, data.reason, !data.public);
        if (!data.public) {
            count.textContent = '';
            status.textContent = '❌ Not public: set General access to Anyone with the link';
            return;
        }
        status.textContent = '✅ Public';
        const missing = new Set(data.missing);
        const rows = group.querySelectorAll('.smp-column');
        count.textContent = (rows.length - missing.size) + ' of ' + rows.length + ' columns found';
        for (const row of rows) {
            const name = row.querySelector('[data-smp-name]').textContent;
            markColumn(row, missing.has(name) ? 'Missing' : 'Found');
        }
    }

    // Restore the Core label after a check, or leave the button disabled for a blank link.
    function resetSheetButton(group, disabled = false) {
        const button = group.querySelector('[data-smp-check-sheet]');
        if (window.HexaWpCoreDynamicButton) window.HexaWpCoreDynamicButton.reset(button);
        else button.querySelector('.hpc-dynamic-button-label').textContent = button.dataset.defaultLabel;
        button.disabled = disabled;
    }

    // Ignore late responses after a paste, clear, retry or tab replacement.
    async function checkSheet(group, pending, refresh) {
        try {
            const data = await request({
                action: 'smp_core_podcast_integration_check_sheet',
                nonce: window.smpPodcastAdmin.nonce,
                sheet: group.dataset.smpSheet,
                link: pending.link,
                refresh: refresh ? '1' : '0'
            });
            if (sheetRequests.get(group) === pending && group.isConnected) showSheet(group, data);
        } catch (error) {
            if (sheetRequests.get(group) !== pending || !group.isConnected) return;
            group.querySelector('[data-smp-count]').textContent = '';
            group.querySelector('[data-smp-check-status]').textContent = error instanceof TypeError || error instanceof SyntaxError
                ? 'Could not check the sheet. Try again.' : error.message;
            showReadiness(group, 'Check the episodes sheet.', true);
        } finally {
            if (sheetRequests.get(group) === pending) resetSheetButton(group);
        }
    }

    // Reflect the current field before a check starts, including edits to the tab fragment.
    function showSheetLink(group, link) {
        const template = group.querySelector('[data-smp-link-template]');
        const current = group.querySelector('.smp-sheet-link');
        let url;
        try {
            url = new URL(link);
        } catch {
            // Incomplete input is normal while typing.
        }
        if (!url || url.origin !== 'https://docs.google.com' || url.username || url.password
            || !/^\/spreadsheets\/(?:u\/\d+\/)?d\/[\w-]+(?:\/|$)/.test(url.pathname)) {
            current?.remove();
            return;
        }
        const anchor = current || template.content.firstElementChild.cloneNode(true);
        anchor.href = url.href;
        anchor.textContent = link;
        if (!current) template.after(anchor);
    }

    // Debounce typing, coalesce input/change, and bypass the saved result on edits and retries.
    function queueSheet(group, mode) {
        const link = group.querySelector('input[type="text"], input[type="url"]').value.trim();
        const previous = sheetRequests.get(group);
        if (previous && previous.link === link && mode !== 'retry') return;
        showSheetLink(group, link);
        if (previous) clearTimeout(previous.timer);
        const pending = { link: link };
        sheetRequests.set(group, pending);
        // Summary: show progress for this link immediately, before the network call.
        // Issue: retries left collapsed lists blank and the button still said Check again.
        // Solution: reset only these marks and let the latest request restore the Core button.
        group.querySelector('[data-smp-check-status]').textContent = '';
        group.querySelector('[data-smp-count]').textContent = link ? 'Checking…' : '';
        for (const row of group.querySelectorAll('.smp-column')) markColumn(row, 'Unchecked');
        if (!link) {
            resetSheetButton(group, true);
            showReadiness(group, 'Add the episodes sheet link.');
            return;
        }
        group.querySelector('details').open = true;
        const button = group.querySelector('[data-smp-check-sheet]');
        buttonStart(button, button.dataset.workingLabel);
        if (!window.HexaWpCoreDynamicButton) button.querySelector('.hpc-dynamic-button-label').textContent = button.dataset.workingLabel;
        showReadiness(group, 'Checking episodes sheet…', true);
        pending.timer = setTimeout(checkSheet, mode === 'edit' ? 250 : 0, group, pending, mode !== 'load');
    }

    // A stale response must never replace a newer selection or another tab's report.
    const scans = new WeakMap();

    // Source and site content stay plain text, including markup, long URLs and empty values.
    function scanText(tag, value, className = '') {
        const node = document.createElement(tag);
        node.className = className;
        node.textContent = value;
        return node;
    }

    // Display a single field per row and keep the two source labels beside their values.
    function scanDifference(change) {
        const field = scanText('div', '', 'smp-scan-field');
        field.append(scanText('strong', change.field));
        const pair = scanText('div', '', 'smp-scan-pair');
        for (const side of ['Site', 'Source']) {
            const value = side === 'Site' ? change.site : change.source;
            const cell = scanText('div', '');
            cell.append(scanText('strong', side), scanText(value === '' ? 'em' : 'span', value === '' ? 'Empty' : value));
            pair.append(cell);
        }
        field.append(pair);
        return field;
    }

    // Only changed records expand. Every row keeps its original sheet number.
    function scanRow(panel, row, problem) {
        const changed = row.changes.length > 0;
        const item = scanText(changed ? 'details' : 'div', '', 'smp-scan-item');
        const heading = scanText(changed ? 'summary' : 'div', '', 'smp-scan-line');
        heading.append(panel.querySelector('[data-smp-badge="' + row.status + '"]').content.cloneNode(true));
        heading.append(scanText('span', 'Row ' + row.row + (row.label ? ' · ' + row.label : '')));
        if (row.reason && row.reason !== problem) heading.append(scanText('span', row.reason, 'smp-scan-issue'));
        if (changed) heading.append(scanText('span', row.changes.length + (row.changes.length === 1 ? ' field' : ' fields')));
        if (row.publication && !['problems', 'failed'].includes(row.status)) heading.append(scanText('span', row.publication));
        item.append(heading);
        for (const change of row.changes) item.append(scanDifference(change));
        return item;
    }

    const runners = new WeakMap();
    const importAction = 'smp_core_podcast_integration_import';

    // Preserve source identity independently of the labels of the current form.
    function attribution(target, source, prefix = '') {
        target.replaceChildren(scanText('strong', source.provider + ' · ' + source.structure));
        const line = scanText('div', prefix);
        if (/^https?:\/\//i.test(source.link)) {
            const link = scanText('a', source.title);
            link.href = source.link;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            line.append(link);
        } else line.append(scanText('span', source.title));
        target.append(line);
    }

    // Only the active step has clickable controls.
    function importActions(panel, ...steps) {
        for (const block of panel.querySelectorAll('[data-smp-actions]')) block.hidden = !steps.includes(block.dataset.smpActions);
    }

    // Keep live feedback accessible and clear stale errors on recovery.
    function importStatus(panel, text, error = false) {
        const status = panel.querySelector('[data-smp-scan-status]');
        status.textContent = text;
        status.classList.toggle('smp-scan-issue', error);
    }

    // Display only nonzero counts except for an empty source.
    function totalsLine(totals) {
        return Object.entries(totals).filter(([, count]) => count).map(([key, count]) => count + ' ' + key).join(' · ') || 'No rows';
    }

    // Attach the persisted source to the report even after the saved provider changes.
    function history(panel, last) {
        const box = panel.querySelector('[data-smp-history]');
        box.replaceChildren();
        box.hidden = !last?.rows;
        if (box.hidden) return;
        const details = scanText('details', '');
        details.append(scanText('summary', (last.done ? 'Last import · ' : 'In progress · ') + totalsLine(last.totals)));
        const source = scanText('div', '');
        attribution(source, last.source, last.done ? 'Imported from ' : 'Importing from ');
        details.append(source);
        for (const row of last.rows) details.append(scanRow(panel, row));
        box.append(details);
    }

    // Create a fresh context on structure changes so late responses cannot overwrite another selection.
    async function resetScan(panel) {
        const source = panel.closest('[data-smp-source]');
        const sheet = panel.querySelector('[data-smp-structure]').value;
        const group = source.querySelector('[data-smp-sheet="' + sheet + '"]');
        const input = group?.querySelector('input[type="text"], input[type="url"]');
        const ready = !source.disabled && panel.dataset.savedSource === source.dataset.smpSource
            && (!input || (input.value.trim() && input.value.trim() === input.defaultValue.trim()));
        const state = { sheet, provider: source.dataset.smpSource, picked: new Set() };
        scans.set(panel, state);
        importActions(panel, 'scan');
        const button = panel.querySelector('[data-smp-import="scan"]');
        button.disabled = true;
        panel.querySelector('[data-smp-attribution]').replaceChildren();
        for (const block of panel.querySelectorAll('[data-smp-totals], [data-smp-rows], [data-smp-history]')) {
            block.replaceChildren();
            block.hidden = true;
        }
        panel.querySelector('[data-hpc-runner-progress]').hidden = true;
        panel.classList.remove('is-scanning');
        importStatus(panel, ready ? 'Reading source…' : 'Save this source and link first.');
        if (!ready) return;
        try {
            if (!runners.has(panel)) runners.set(panel, window.HexaWpCoreTaskRunner.create(panel, window.smpPodcastAdmin));
            const overview = await runners.get(panel).post(importAction, {phase: 'overview', sheet, provider: state.provider});
            if (scans.get(panel) !== state) return;
            state.source = overview.source;
            attribution(panel.querySelector('[data-smp-attribution]'), overview.source);
            history(panel, overview.last);
            importStatus(panel, 'Ready to scan');
            if (overview.last?.rows && !overview.last.done) {
                state.run = overview.last;
                importActions(panel, 'resume', 'scan');
                importStatus(panel, 'Interrupted · ' + state.run.processed + ' of ' + state.run.total);
            }
        } catch (error) {
            if (scans.get(panel) === state) importStatus(panel, error.message, true);
        } finally {
            if (scans.get(panel) === state) button.disabled = false;
        }
    }

    // Keep the selection count synchronized with checkboxes and bulk controls.
    function updatePicked(panel, state) {
        const review = panel.querySelector('[data-smp-import="review"]');
        review.disabled = !state.picked.size;
        for (const input of panel.querySelectorAll('[data-smp-pick]')) input.checked = state.picked.has(Number(input.dataset.smpPick));
        importStatus(panel, state.picked.size + ' selected');
    }

    // A review is rendered from the server ticket, never from browser-edited fields.
    function renderImport(panel, state, data, phase) {
        const rows = panel.querySelector('[data-smp-rows]');
        const totals = panel.querySelector('[data-smp-totals]');
        const pick = phase === 'scan';
        const finished = phase === 'finished';
        rows.replaceChildren();
        rows.hidden = !data.rows.length;
        totals.hidden = false;
        totals.textContent = data.totals ? totalsLine(data.totals) : data.rows.length + ' selected';
        attribution(panel.querySelector('[data-smp-attribution]'), data.source, finished ? 'Imported from ' : '');
        for (const row of data.rows) {
            const item = scanRow(panel, row, data.problem);
            if (pick && ['new', 'changed'].includes(row.status)) {
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.dataset.smpPick = row.row;
                checkbox.setAttribute('aria-label', 'Select row ' + row.row + ' ' + row.label);
                // Summary: keep selection inside the record heading.
                // Issue: a second text line repeated the row label and split the control from the row.
                // Solution: retain the full accessible name and stop a checkbox click toggling details.
                checkbox.addEventListener('click', event => event.stopPropagation());
                item.querySelector('.smp-scan-line').prepend(checkbox);
            }
            rows.append(item);
        }
        if (finished) {
            history(panel, null);
            importActions(panel, 'scan');
            importStatus(panel, data.totals.failed ? 'Finished with failed rows' : 'Import finished', !!data.totals.failed);
        } else if (!pick) {
            importActions(panel, 'review');
            importStatus(panel, 'Review these rows before importing.');
        } else if (data.totals.new || data.totals.changed) {
            importActions(panel, 'scan', 'pick');
            for (const kind of ['new', 'changed']) panel.querySelector('[data-smp-import="' + kind + '"]').disabled = !data.totals[kind];
            updatePicked(panel, state);
        } else {
            importActions(panel, 'scan');
            importStatus(panel, data.problem || (data.totals.problems ? 'Check problem rows.' : data.rows.length ? 'Up to date' : 'No rows found'), !!data.totals.problems);
        }
    }

    // Run only a separately confirmed server-side selection, one Core batch at a time.
    async function runImport(panel, action) {
        const state = scans.get(panel);
        if (!state || state.busy) return;
        if (!state.source) return resetScan(panel);
        const runner = runners.get(panel);
        const payload = {sheet: state.sheet, provider: state.provider};
        const current = () => scans.get(panel) === state && panel.isConnected;
        if (['new', 'changed', 'clear'].includes(action)) {
            if (action === 'clear') state.picked.clear();
            else for (const row of state.scan.rows) if (row.status === action) state.picked.add(row.row);
            return updatePicked(panel, state);
        }
        if (action === 'back') return renderImport(panel, state, state.scan, 'scan');
        const select = panel.querySelector('[data-smp-structure]');
        state.busy = select.disabled = true;
        importActions(panel);
        const progress = panel.querySelector('[data-hpc-runner-progress]');
        try {
            if (action === 'scan') {
                state.picked.clear();
                state.run = null;
                panel.querySelector('[data-smp-rows]').replaceChildren();
                panel.querySelector('[data-smp-totals]').hidden = true;
                attribution(panel.querySelector('[data-smp-attribution]'), state.source);
                importStatus(panel, 'Scanning…');
                panel.classList.add('is-scanning');
                runner.progress(0, 0, state.source.title, state.source.structure);
                state.scan = await runner.post('smp_core_podcast_integration_scan_sheet', payload);
                if (current()) renderImport(panel, state, state.scan, 'scan');
            } else if (action === 'review') {
                importStatus(panel, 'Preparing review…');
                state.review = await runner.post(importAction, {...payload, phase: 'review', ticket: state.scan.token, rows: [...state.picked].join(',')});
                if (current()) renderImport(panel, state, state.review, 'review');
                if (current()) panel.scrollIntoView({block: 'start'});
            } else if (action === 'confirm' || action === 'resume') {
                if (action === 'confirm') {
                    importStatus(panel, 'Checking for changes…');
                    state.run = await runner.post(importAction, {...payload, phase: 'confirm', ticket: state.review.token});
                }
                if (!current()) return;
                runner.begin();
                importStatus(panel, 'Importing…');
                const progressStep = result => {
                    if (!current()) return runner.cancel();
                    state.run = result;
                    runner.progress(result.processed, result.total, result.source.title, result.source.structure);
                };
                progressStep(state.run);
                const result = await runner.loop(importAction, {...payload, phase: 'step', ticket: state.run.token},
                    {maxSteps: state.run.total + 1, onStep: progressStep});
                if (!current()) return;
                if (result.done) renderImport(panel, state, result, 'finished');
                else {
                    importStatus(panel, 'Paused · ' + state.run.processed + ' of ' + state.run.total);
                    importActions(panel, 'resume', 'scan');
                }
            }
        } catch (error) {
            if (current()) {
                importActions(panel, 'scan', state.run && !state.run.done ? 'resume' : '');
                importStatus(panel, error.message, true);
            }
        } finally {
            runner.end();
            state.busy = select.disabled = false;
            panel.classList.remove('is-scanning');
            progress.hidden = true;
        }
    }

    // Source, structure and unsaved field changes invalidate the corresponding selection.
    document.addEventListener('change', function (event) {
        const form = event.target.closest('.smp-settings');
        if (!form) return;
        if (event.target.matches('[data-smp-pick]')) {
            const panel = event.target.closest('[data-smp-scan]');
            const state = scans.get(panel);
            const n = Number(event.target.dataset.smpPick);
            if (event.target.checked) state.picked.add(n);
            else state.picked.delete(n);
            updatePicked(panel, state);
        } else if (event.target.closest('[data-smp-structure], [data-smp-sources]')) {
            for (const panel of form.querySelectorAll('[data-smp-scan]')) resetScan(panel);
        }
    });

    // Disable stale previews while a saved link is being edited.
    document.addEventListener('input', function (event) {
        const group = event.target.closest('[data-smp-sheet]');
        const panel = group?.closest('[data-smp-source]')?.querySelector('[data-smp-scan]');
        if (panel && group.dataset.smpSheet === panel.querySelector('[data-smp-structure]').value) resetScan(panel);
    });

    // Core buttons do not submit the enclosing settings form.
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-smp-import]');
        if (button && !button.disabled) runImport(button.closest('[data-smp-scan]'), button.dataset.smpImport);
    });

    // Check both saved links once when Core mounts the form, including inactive source panels.
    function initializeSheets(root) {
        for (const panel of root.querySelectorAll('.smp-settings [data-smp-scan]')) resetScan(panel);
        for (const group of root.querySelectorAll('.smp-settings [data-smp-sheet]')) queueSheet(group, 'load');
    }

    // A field can change by typing, pasting or a browser autocomplete selection.
    function editSheet(event) {
        const group = event.target.closest('.smp-settings [data-smp-sheet]');
        if (group && event.target.matches('input')) queueSheet(group, 'edit');
    }
    document.addEventListener('input', editSheet);
    document.addEventListener('change', editSheet);

    // The retry is a non-submit button, independent of saving the settings form.
    document.addEventListener('click', function (event) {
        const button = event.target.closest('.smp-settings [data-smp-check-sheet]');
        if (button && !button.disabled) queueSheet(button.closest('[data-smp-sheet]'), 'retry');
    });

    // Reuse the dashboard's authenticated request and error handling for all read and save actions.
    function request(data) {
        var body = new URLSearchParams();
        Object.keys(data).forEach(function (key) {
            body.set(key, data[key]);
        });
        return fetch(window.smpPodcastAdmin.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString()
        }).then(function (response) {
            return response.json().then(function (payload) {
                if (!response.ok || !payload || !payload.success) {
                    var message = payload && payload.data && payload.data.message ? payload.data.message : 'Request failed.';
                    throw new Error(message);
                }
                return payload.data || {};
            });
        });
    }

    function buttonStart(button, label) {
        button.disabled = true;
        if (window.HexaWpCoreDynamicButton) {
            window.HexaWpCoreDynamicButton.start(button, label);
        }
    }

    function buttonDone(button, message, passed) {
        button.disabled = false;
        if (!window.HexaWpCoreDynamicButton) return;
        if (passed) window.HexaWpCoreDynamicButton.success(button, message);
        else window.HexaWpCoreDynamicButton.error(button, message, false);
    }

    function text(value) {
        if (value === null || typeof value === 'undefined') return '';
        if (typeof value === 'object') return JSON.stringify(value);
        return String(value);
    }

    function appendRow(log, report) {
        var row = document.createElement('div');
        row.className = 'smp-podcast-operation-row ' + (report.changed ? 'is-changed' : 'is-skipped');

        var icon = document.createElement('span');
        icon.className = 'dashicons ' + (report.changed ? 'dashicons-yes-alt' : 'dashicons-minus');
        icon.setAttribute('aria-hidden', 'true');

        var main = document.createElement('div');
        var title = document.createElement('strong');
        title.textContent = report.title || ('Post #' + report.post_id);
        var message = document.createElement('span');
        message.textContent = report.message || '';
        var comparison = document.createElement('code');
        comparison.textContent = 'Before: ' + text(report.before) + ' | After: ' + text(report.after);
        main.appendChild(title);
        main.appendChild(message);
        main.appendChild(comparison);

        var link = document.createElement('a');
        link.className = 'hpc-button secondary hpc-external';
        link.href = report.edit_url || '#';
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.textContent = 'Edit';

        row.appendChild(icon);
        row.appendChild(main);
        row.appendChild(link);
        log.appendChild(row);
        log.scrollTop = log.scrollHeight;
    }

    function runOperation(button) {
        var root = button.closest('[data-smp-operation]');
        if (!root) return;
        var operation = root.getAttribute('data-smp-operation') || '';
        var status = root.querySelector('[data-smp-operation-status]');
        var progressRoot = root.querySelector('.smp-podcast-operation-progress');
        var progress = progressRoot.querySelector('progress');
        var progressLabel = progressRoot.querySelector('span');
        var log = root.querySelector('.smp-podcast-operation-log');

        log.innerHTML = '';
        log.hidden = false;
        progressRoot.hidden = false;
        status.textContent = 'Scanning podcast content...';
        buttonStart(button, 'Scanning...');

        request({ action: 'smp_podcast_operation_index', nonce: window.smpPodcastAdmin.nonce, operation: operation })
            .then(function (index) {
                var ids = Array.isArray(index.ids) ? index.ids.slice() : [];
                var total = ids.length;
                var completed = 0;
                progress.max = Math.max(total, 1);
                progress.value = 0;
                progressLabel.textContent = '0 / ' + total;
                status.textContent = index.message || (total + ' item(s) queued.');

                function next() {
                    if (!ids.length) {
                        status.textContent = 'Completed ' + completed + ' item(s).';
                        buttonDone(button, 'Completed', true);
                        return;
                    }
                    var id = ids.shift();
                    request({ action: 'smp_podcast_operation_item', nonce: window.smpPodcastAdmin.nonce, operation: operation, post_id: id })
                        .then(function (report) {
                            appendRow(log, report);
                        })
                        .catch(function (error) {
                            appendRow(log, { post_id: id, title: 'Post #' + id, changed: false, message: error.message, before: '', after: '' });
                        })
                        .finally(function () {
                            completed += 1;
                            progress.value = completed;
                            progressLabel.textContent = completed + ' / ' + total;
                            status.textContent = 'Processing ' + completed + ' of ' + total + '...';
                            next();
                        });
                }
                next();
            })
            .catch(function (error) {
                status.textContent = error.message;
                buttonDone(button, 'Failed', false);
            });
    }

    function savePlayback(button) {
        var form = button.closest('[data-smp-playback-form]');
        if (!form) return;
        var status = form.querySelector('[data-smp-playback-status]');
        var data = {
            action: 'smp_podcast_save_playback_settings',
            nonce: window.smpPodcastAdmin.nonce
        };
        var checkboxNames = [
            'enabled', 'ajax_player', 'video_enabled', 'show_mode_switch', 'sync_media_position', 'show_cover', 'show_skip',
            'show_rate', 'show_volume', 'show_download', 'show_close', 'media_session',
            'remember_preferences'
        ];
        checkboxNames.forEach(function (name) {
            var field = form.querySelector('[name="' + name + '"]');
            data[name] = field && field.checked ? '1' : '0';
        });
        ['skip_back', 'skip_forward'].forEach(function (name) {
            var field = form.querySelector('[name="' + name + '"]');
            data[name] = field ? field.value : '';
        });

        buttonStart(button, 'Saving...');
        if (status) status.textContent = 'Saving player settings...';
        request(data)
            .then(function (report) {
                if (status) status.textContent = report.message || 'Saved.';
                buttonDone(button, report.changed ? 'Saved' : 'Unchanged', true);
            })
            .catch(function (error) {
                if (status) status.textContent = error.message;
                buttonDone(button, 'Failed', false);
            });
    }

    document.addEventListener('click', function (event) {
        var operation = event.target.closest('.smp-podcast-operation-run');
        if (operation) {
            event.preventDefault();
            runOperation(operation);
            return;
        }
        var playback = event.target.closest('.smp-podcast-save-playback');
        if (playback) {
            event.preventDefault();
            savePlayback(playback);
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('[data-smp-playback-form]');
        if (!form) return;
        event.preventDefault();
        var button = form.querySelector('.smp-podcast-save-playback');
        if (button && !button.disabled) savePlayback(button);
    });

    // Core can deliver the settings form directly or through its host tab event.
    initializeSheets(document);
    document.addEventListener('hexa-core-host-tab-loaded', function (event) {
        initializeSheets((event.detail && event.detail.panel) || document);
    });
})();
