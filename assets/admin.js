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

    // A readable saved sheet is sufficient. Surface any other failure beside its own link.
    function showReadiness(group, reason, hideReason = false) {
        group.dataset.readable = reason ? 'no' : 'yes';
        const form = group.closest('.smp-settings');
        const ready = group.closest('[data-smp-source]').querySelector('[data-readable="yes"]');
        form.querySelector('[data-smp-readiness]').replaceChildren(sheetPill(group, ready ? 'ready' : 'setup'));
        form.querySelector('[data-smp-reason]').textContent = ready || hideReason ? '' : (reason || '');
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
            showReadiness(group, 'Check the sheet.', true);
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
            showReadiness(group, 'Add the sheet link.');
            return;
        }
        group.querySelector('details').open = true;
        const button = group.querySelector('[data-smp-check-sheet]');
        buttonStart(button, button.dataset.workingLabel);
        if (!window.HexaWpCoreDynamicButton) button.querySelector('.hpc-dynamic-button-label').textContent = button.dataset.workingLabel;
        showReadiness(group, 'Checking sheet…', true);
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

    // Stack each comparison and make addresses usable in the review as well as the result.
    function scanDifference(panel, change) {
        const field = scanText('div', '', 'smp-scan-field');
        field.append(scanText('strong', change.field));
        const pair = scanText('div', '', 'smp-scan-pair');
        for (const side of ['Site', 'Source']) {
            const value = side === 'Site' ? change.site : change.source;
            const cell = scanText('div', '');
            cell.append(scanText('strong', side), value === '' ? scanText('em', 'Empty') : resultText(panel, value));
            pair.append(cell);
        }
        field.append(pair);
        if (change.keep) field.append(scanText('strong', 'Empty source · Keep site value'));
        return field;
    }

    // Treat all source content as text and allow navigation only to web addresses.
    function resultLink(panel, url, label = url) {
        if (!/^https?:\/\/[^\s]+$/i.test(url || '')) return scanText('span', url || '');
        const link = component(panel, 'external');
        link.href = url;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.textContent = label;
        return link;
    }

    // Link individual web addresses inside multi-value fields and warnings without parsing source HTML.
    function resultText(panel, value) {
        // Preserve punctuation that belongs to a complete address, including a closing parenthesis.
        if (/^https?:\/\/[^\s<>"']+$/i.test(value)) return resultLink(panel, value);
        const text = scanText('span', '');
        for (const part of String(value ?? '').split(/(https?:\/\/[^\s<>"']*[^\s<>"'.,;!?)])/gi)) {
            if (part) text.append(/^https?:\/\//i.test(part) ? resultLink(panel, part) : part);
        }
        return text;
    }

    // Keep complete addresses visible, including previews of unpublished records.
    function objectLine(panel, object, title) {
        const line = scanText('div', '', 'smp-result-object');
        line.append(scanText('strong', title + ' #' + object.id));
        if (object.edit) line.append(resultLink(panel, object.edit, 'Edit'));
        if (object.url) line.append(scanText('span', object.preview ? 'Preview' : 'Public'), resultLink(panel, object.url));
        return line;
    }

    // Render the same server readbacks for a new result and the saved report.
    function rowDetails(panel, row) {
        const body = scanText('div', '', 'smp-result');
        if (row.reason) {
            const note = resultText(panel, row.reason);
            if (row.warning || row.status === 'failed') note.classList.add('smp-scan-issue');
            body.append(note);
        }
        if (row.record) body.append(objectLine(panel, row.record, 'Record'));
        for (const field of row.kept || []) body.append(scanText('strong', field + ' · Empty source · Site value kept'));
        if (row.hasImages === false) body.append(scanText('strong', 'No image'));
        for (const asset of row.assets || []) {
            const line = scanText('div', '', 'smp-result-asset');
            line.append(scanText('strong', asset.field + ' · ' + asset.status + (asset.id ? ' #' + asset.id : '')));
            if (asset.reason) {
                const note = resultText(panel, asset.reason);
                note.classList.add('smp-scan-issue');
                line.append(note);
            }
            const photo = asset.display || asset.url;
            if (/^https?:\/\//i.test(photo || '')) {
                const image = document.createElement('img');
                image.alt = asset.field;
                image.loading = 'lazy';
                // Summary: reserve a readable frame before starting the download.
                // Issue: late images displaced the row being read during a run.
                // Solution: fixed dimensions and contain fit keep the same space at both widths.
                // Test: import-screen.php verifies the frame precedes the image request.
                image.width = 300;
                image.height = 240;
                image.src = photo;
                const full = resultLink(panel, asset.url, '');
                // The photo itself is the link. Keep Core's arrow on text links only.
                full.classList.add('smp-photo-link');
                full.append(image);
                line.append(full);
            }
            if (asset.previous?.url) line.append(scanText('span', 'Previous #' + asset.previous.id), resultLink(panel, asset.previous.url));
            if (asset.edit) line.append(resultLink(panel, asset.edit, 'Media library'));
            if (asset.url) line.append(resultLink(panel, asset.url));
            if (asset.page) line.append(scanText('span', 'Source'), resultLink(panel, asset.page));
            const label = asset.provider || (asset.page ? 'og:image' : (asset.source ? 'Source image' : 'Site image'));
            line.append(scanText('span', label + imageSize(asset)));
            if (asset.source) line.append(resultLink(panel, asset.source));
            for (const size of asset.sizes || []) {
                line.append(scanText('strong', size.name + ' · ' + size.width + ' × ' + size.height), resultLink(panel, size.url));
            }
            body.append(line);
        }
        for (const [field, value] of Object.entries(row.fields || {})) {
            const line = scanText('div', '', 'smp-result-field');
            line.append(scanText('strong', field), resultText(panel, value));
            body.append(line);
        }
        for (const person of row.people || []) body.append(objectLine(panel, person, person.field + ' · ' + person.name));
        for (const term of row.terms || []) {
            body.append(scanText('div', term.taxonomy + ' · ' + term.name + ' #' + term.id + (term.created ? ' · created and assigned' : ' · assigned')));
        }
        if (!body.childElementCount) body.append(scanText('span', 'No fields written.'));
        return body;
    }

    // Keep the original sheet position on every row, including skipped and failed records.
    function scanRow(panel, row, problem) {
        const finished = ['created', 'updated', 'skipped', 'failed'].includes(row.status);
        const changed = finished || row.changes.length > 0;
        const item = scanText(changed ? 'details' : 'div', '', 'smp-scan-item');
        item.dataset.smpRow = row.row;
        item.dataset.smpState = row.status;
        // Summary: present the entire receipt as soon as a result exists.
        // Issue: successful writes hid every field and image behind a closed summary.
        // Solution: open terminal rows in the one renderer used by steps, reloads and history.
        // Test: import-live.php checks receipts and import-screen.php checks disclosure defaults.
        if (finished) item.open = true;
        const heading = scanText(changed ? 'summary' : 'div', '', 'smp-scan-line');
        heading.append(panel.querySelector('[data-smp-badge="' + row.status + '"]').content.cloneNode(true));
        heading.append(scanText('span', 'Row ' + row.row + (row.label ? ' · ' + row.label : '')));
        if (!finished && row.reason && row.reason !== problem) heading.append(scanText('span', row.reason, 'smp-scan-issue'));
        if (finished) heading.append(scanText('span', row.record ? 'Record #' + row.record.id : 'Details'));
        if (row.warning) heading.append(scanText('span', 'Warning', 'smp-scan-issue'));
        if (row.changes.length) heading.append(scanText('span', row.changes.length + (row.changes.length === 1 ? ' field' : ' fields')));
        if (row.publication && !['problems', 'failed'].includes(row.status)) {
            const status = scanText('span', ({publish: 'Published', draft: 'Draft'})[row.publication] || row.publication);
            if (row.status === 'new' || (row.status === 'pending' && !row.id)) status.dataset.smpNewStatus = '';
            heading.append(status);
        }
        for (const link of row.links || []) {
            heading.append(scanText('span', link.label, 'smp-link-note' + (link.warning ? ' smp-scan-issue' : '')));
        }
        item.append(heading);
        if (finished) item.append(rowDetails(panel, row));
        if ((!finished || row.status === 'pending') && row.imageChoice) {
            const choice = row.imageChoice;
            const origin = scanText('div', '', 'smp-result');
            if (choice.page) origin.append(resultLink(panel, choice.page));
            if (choice.url) {
                const source = scanText('strong', (choice.provider || (choice.page ? 'og:image' : 'Source image')) + imageSize(choice));
                origin.append(source, resultLink(panel, choice.url));
                // Use the browser's natural dimensions for an external sheet photo without a local attachment.
                if (!choice.width && !choice.page && /^https?:\/\//i.test(choice.url)) {
                    const photo = new Image();
                    photo.referrerPolicy = 'no-referrer';
                    photo.onload = () => { source.textContent += imageSize({width: photo.naturalWidth, height: photo.naturalHeight}); };
                    photo.onerror = () => { source.textContent += ' · size unavailable'; };
                    photo.src = choice.url;
                }
            }
            else origin.append(scanText('span', choice.warning || (choice.retained ? (choice.provider || 'Site image') + ' kept' + imageSize(choice) : 'No source image')));
            item.append(origin);
        }
        for (const change of row.changes) item.append(scanDifference(panel, change));
        return item;
    }

    // Use the full file size, independent of the selected WordPress derivative.
    function imageSize(image) {
        return image.width && image.height ? ' · ' + image.width + ' × ' + image.height : '';
    }

    const runners = new WeakMap();
    const importAction = 'smp_core_podcast_integration_import';

    // Use the Core-rendered templates for both active results and saved history.
    function component(panel, name) {
        return panel.querySelector('[data-smp-' + name + ']').content.firstElementChild.cloneNode(true);
    }

    // Display trusted workbook URLs as Core external links, with plain text for other providers.
    function sheetTitle(panel, source) {
        if (!/^https?:\/\//i.test(source.link)) return scanText('span', source.title);
        return resultLink(panel, source.link, source.title);
    }

    // Keep source errors distinct from individual problem rows.
    function counts(panel, target, section) {
        const problem = section.problem || section.source.problem;
        const totals = problem ? {problems: 1} : section.totals || {};
        for (const [status, count] of Object.entries(totals)) {
            if (!count) continue;
            const pill = component(panel, 'badge="' + status + '"');
            pill.textContent = problem || count + ' ' + (status === 'problems' && count === 1 ? 'problem' : status);
            target.append(pill);
        }
    }

    // Render one heading per registered structure, in the order returned by the server.
    function attribution(panel, sections) {
        const box = panel.querySelector('[data-smp-attribution]');
        box.replaceChildren();
        for (const section of Object.values(sections)) {
            const line = scanText('div', '', 'smp-scan-heading');
            line.append(scanText('strong', section.source.structure), sheetTitle(panel, section.source));
            box.append(line);
        }
    }

    // Only the active step has clickable controls.
    function importActions(panel, ...steps) {
        for (const block of panel.querySelectorAll('[data-smp-actions]')) block.hidden = !steps.includes(block.dataset.smpActions);
    }

    // Leave no idle status line or empty grid space.
    function importStatus(panel, text = '', error = false) {
        const status = panel.querySelector('[data-smp-scan-status]');
        status.hidden = !text;
        status.textContent = text;
        status.classList.toggle('smp-scan-issue', error);
    }

    // Keep selection reasons visible on the rows pulled in by another record.
    function selectableRow(panel, id, row) {
        const item = scanRow(panel, row);
        if (['new', 'changed'].includes(row.status)) {
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.dataset.smpPick = id + ':' + row.row;
            checkbox.setAttribute('aria-label', 'Select ' + row.label);
            const reason = scanText('span', '', 'smp-link-note');
            reason.dataset.smpRequired = '';
            item.querySelector('.smp-scan-line').prepend(checkbox);
            item.querySelector('.smp-scan-line').append(reason);
        }
        return item;
    }

    // Reuse the same open section for selection, review, completion and history.
    function sectionView(panel, id, section, phase) {
        const fold = component(panel, 'section');
        fold.dataset.smpSectionId = id;
        fold.querySelector('.hpc-detail-card-title').textContent = section.source.structure;
        counts(panel, fold.querySelector('[data-smp-counts]'), section);
        const body = fold.querySelector('.hpc-detail-card-body');
        if (phase === 'finished' && section.source.title) {
            const origin = scanText('div', 'Imported from ');
            origin.append(sheetTitle(panel, section.source));
            body.append(origin);
        }
        if (section.problem) return fold;
        if (phase === 'scan') {
            const tools = component(panel, 'toolbar');
            for (const kind of ['new', 'changed']) {
                tools.querySelector('[data-smp-import="' + kind + '"]').disabled = !section.totals[kind];
            }
            body.append(tools);
        }
        const quiet = [];
        for (const row of section.rows) {
            if (row.status === 'unchanged' && !row.links?.some(link => link.warning)) quiet.push(row);
            else body.append(phase === 'scan' ? selectableRow(panel, id, row) : scanRow(panel, row));
        }
        if (quiet.length) {
            const details = component(panel, 'fold');
            details.querySelector('summary').textContent = quiet.length + ' unchanged';
            const list = details.querySelector('.hpc-inline-details-body');
            for (const row of quiet) list.append(scanRow(panel, row));
            body.append(details);
        }
        return fold;
    }

    // Show exactly the source and results from the completed run after reload.
    function history(panel, last) {
        const box = panel.querySelector('[data-smp-history]');
        box.hidden = !last?.done;
        box.replaceChildren();
        if (box.hidden) return;
        const fold = component(panel, 'section');
        fold.open = true;
        fold.querySelector('.hpc-detail-card-title').textContent = 'Last import';
        for (const [id, section] of Object.entries(last.sections)) {
            fold.querySelector('.hpc-detail-card-body').append(sectionView(panel, id, section, 'finished'));
        }
        box.append(fold);
    }

    // A changed or unsaved link invalidates the whole preview. An empty saved link is allowed.
    async function resetScan(panel) {
        const source = panel.closest('[data-smp-source]');
        const inputs = source.querySelectorAll('[data-smp-sheet] input:is([type="text"], [type="url"])');
        const ready = !source.disabled && panel.dataset.savedSource === source.dataset.smpSource
            && Array.from(inputs).every(input => input.value.trim() === input.defaultValue.trim());
        const state = {provider: source.dataset.smpSource, picked: new Set()};
        clearTimeout(scans.get(panel)?.timer);
        scans.set(panel, state);
        importActions(panel, 'scan');
        const button = panel.querySelector('[data-smp-import="scan"]');
        button.disabled = true;
        panel.querySelector('[data-smp-attribution]').replaceChildren();
        for (const block of panel.querySelectorAll('[data-smp-rows], [data-smp-history]')) {
            block.replaceChildren();
            block.inert = false;
            block.hidden = true;
        }
        panel.querySelector('[data-hpc-runner-progress]').hidden = true;
        importStatus(panel, ready ? '' : 'Save the source and links first.');
        if (!ready) return;
        try {
            if (!runners.has(panel)) runners.set(panel, window.HexaWpCoreTaskRunner.create(panel, window.smpPodcastAdmin));
            const overview = await runners.get(panel).post(importAction, {phase: 'overview', provider: state.provider});
            if (scans.get(panel) !== state) return;
            state.sources = overview.sections;
            const video = panel.querySelector('[data-smp-image-options] input');
            if (video && !video.value && overview.testLink) video.value = overview.testLink;
            attribution(panel, state.sources);
            history(panel, overview.last);
            if (overview.last?.sections && !overview.last.done) {
                observeRun(panel, state, overview.last);
            }
        } catch (error) {
            if (scans.get(panel) === state) importStatus(panel, error.message, true);
        } finally {
            if (scans.get(panel) === state) button.disabled = false;
        }
    }

    // Recompute prerequisites on every edit so shared and explicitly selected rows survive Clear.
    function updatePicked(panel, state) {
        const selected = new Set(state.picked);
        const reasons = new Map();
        for (const key of selected) {
            const row = state.index.get(key);
            for (const link of row.links || []) {
                if (!link.requires) continue;
                selected.add(link.requires);
                if (!reasons.has(link.requires)) reasons.set(link.requires, new Set());
                reasons.get(link.requires).add(row.label);
            }
        }
        const review = panel.querySelector('[data-smp-import="review"]');
        review.disabled = !selected.size;
        review.querySelector('.hpc-dynamic-button-label').textContent = 'Review import (' + selected.size + ')';
        for (const input of panel.querySelectorAll('[data-smp-pick]')) {
            const key = input.dataset.smpPick;
            input.checked = selected.has(key);
            input.disabled = reasons.has(key);
            input.parentElement.querySelector('[data-smp-required]').textContent = reasons.has(key)
                ? 'Required by ' + [...reasons.get(key)].join(', ') : '';
        }
    }

    // Use server-issued rows and the registered labels for the complete review.
    function renderImport(panel, state, data, phase) {
        const rows = panel.querySelector('[data-smp-rows]');
        runners.get(panel).hideProgress();
        rows.replaceChildren();
        rows.hidden = false;
        importStatus(panel);
        if (phase === 'scan') {
            state.index = new Map();
            for (const [id, section] of Object.entries(data.sections)) {
                for (const row of section.rows) state.index.set(id + ':' + row.row, row);
            }
        } else if (phase === 'review') {
            const labels = Object.values(data.sections).map(part => part.source.structure);
            if (labels.length > 1) rows.append(scanText('div', labels[0] + ' are imported first, then ' + labels.slice(1).join(', then ').toLowerCase() + '.'));
        } else {
            panel.querySelector('[data-smp-history]').hidden = true;
        }
        for (const [id, section] of Object.entries(data.sections)) rows.append(sectionView(panel, id, section, phase));
        if (phase === 'scan') {
            importActions(panel, 'scan', 'pick');
            updatePicked(panel, state);
        } else if (phase === 'running') importActions(panel);
        else importActions(panel, phase === 'review' ? 'review' : 'scan');
    }

    // Advance the server's single ordered scan, naming the actual section before each read.
    async function readSections(panel, state, runner, payload) {
        const sources = Object.values(state.sources || {});
        let result;
        do {
            const index = result ? result.index : 0;
            runner.progress(index, sources.length, 'Reading ' + (sources[index]?.source.structure || 'source') + '…');
            result = await runner.post('smp_core_podcast_integration_scan_sheet',
                {...payload, incremental: 1, ticket: result?.token || ''});
            result.index = index + 1;
        } while (!result.done && scans.get(panel) === state);
        return result;
    }

    // Show the reviewed selection immediately while the server revalidates the ticket.
    function pendingReview(panel, review) {
        const sections = {};
        for (const [id, section] of Object.entries(review.sections)) {
            const rows = section.rows.map(row => ({...row, status: 'pending', changes: [], links: []}));
            sections[id] = {...section, rows, totals: {pending: rows.length}};
        }
        renderImport(panel, null, {sections}, 'running');
    }

    // Summary: hold the visible row still when an earlier result expands.
    // Issue: following each working row took readers away from completed media and fields.
    // Solution: compensate only for displacement of the same visible record during a synchronous update.
    // Test: import-screen.php guards against automatic following.
    function keepPlace(panel, update, transition = false) {
        const rows = panel.querySelector('[data-smp-rows]');
        const stage = panel.querySelector('.smp-import-stage');
        const edge = stage.getBoundingClientRect().bottom;
        const selecting = transition && rows.querySelector('[data-smp-pick]');
        let anchor;
        if (edge > 0 && edge < innerHeight && rows.getBoundingClientRect().top < edge) {
            for (const item of rows.querySelectorAll('[data-smp-row]')) {
                const rect = item.getBoundingClientRect();
                if (!rect.height || rect.bottom <= edge) continue;
                if (rect.top >= innerHeight) break;
                // A deselected row disappears from review. Prefer a checked neighbor still in view.
                if (selecting && !item.querySelector('[data-smp-pick]:checked')) continue;
                const section = item.closest('[data-smp-section-id]').dataset.smpSectionId;
                anchor = {section, row: item.dataset.smpRow, top: rect.top};
                // A clipped summary can vanish behind the sticky controls as it shrinks.
                // Prefer the next complete row on a phase change, unless reading an open detail.
                if (!transition || item.open || rect.top >= edge) break;
            }
        }
        update();
        const target = anchor && rows.querySelector('[data-smp-section-id="' + CSS.escape(anchor.section)
            + '"] [data-smp-row="' + CSS.escape(anchor.row) + '"]');
        if (target?.getClientRects().length) {
            const delta = target.getBoundingClientRect().top - anchor.top;
            if (Math.abs(delta) >= 1) window.scrollBy({top: delta, behavior: 'instant'});
            return;
        }
        // Only a press can reveal a missing list, never a background update. Cover a button
        // pressed at the bottom edge and a review that removed every visible row.
        if (!transition || edge <= 0) return;
        const first = rows.querySelector('[data-smp-state="working"]') || rows.querySelector('[data-smp-row]');
        if (!first) return;
        const top = first.getBoundingClientRect().top;
        const bottom = stage.getBoundingClientRect().bottom;
        if (top >= innerHeight || rows.getBoundingClientRect().bottom <= bottom || stage.getBoundingClientRect().top < 0) {
            const offset = parseFloat(getComputedStyle(stage).top) || 0;
            const start = first.dataset.smpState === 'working' ? top : rows.getBoundingClientRect().top;
            window.scrollBy({top: start - stage.offsetHeight - offset, behavior: 'instant'});
        }
    }

    // Replace only a row with a new state so expanded results stay open as the run advances.
    function paintRow(panel, fold, row, working) {
        const previous = fold.querySelector('[data-smp-row="' + Number(row.row) + '"]');
        const status = working ? 'working' : row.status;
        if (!previous || previous.dataset.smpState === status) return;
        const item = scanRow(panel, {...row, status});
        previous.replaceWith(item);
    }

    // Use the checkpoint to reconcile both single-step replies and a complete reloaded overview.
    function showRun(panel, state, run, active) {
        // On confirmation the server adds unselected rows back. Reveal the first working row
        // if those rows put the entire selection below the viewport, once for this ticket.
        const starting = active && state.review?.token === run.token && state.renderedRun !== run.token;
        keepPlace(panel, () => updateRun(panel, state, run, active), starting);
    }

    // Apply the authoritative checkpoint without replacing unchanged completed cards.
    function updateRun(panel, state, run, active) {
        const runner = runners.get(panel);
        const rows = panel.querySelector('[data-smp-rows]');
        if (state.renderedRun !== run.token) {
            renderImport(panel, state, run, 'running');
            state.renderedRun = run.token;
        }
        state.run = run;
        for (const fold of rows.querySelectorAll('[data-smp-section-id]')) {
            const id = fold.dataset.smpSectionId;
            const section = run.sections[id];
            const target = fold.querySelector('[data-smp-counts]');
            target.replaceChildren();
            counts(panel, target, section);
            const next = run.next?.section === id ? run.next.row : null;
            const changed = run.finished?.section === id ? [run.finished.row] : [];
            const updates = section.rows || changed.concat(next ? [next] : []);
            for (const row of updates) {
                paintRow(panel, fold, row, active && row.row === next?.row);
            }
        }
        importActions(panel);
        importStatus(panel);
        if (active && run.current) {
            const part = run.sections[run.current];
            runner.progress(part.processed, part.total, part.source.structure + ' ' + (part.processed + 1) + ' of ' + part.total);
        } else {
            runner.hideProgress();
            importActions(panel, run.done ? 'scan' : 'resume');
            const suffix = run.recovery ? ' · Original source expired. Resume uses the current values shown below.' : '';
            importStatus(panel, run.recoveryError || (run.done ? 'Completed' : 'Paused') + ' · ' + run.processed + ' of ' + run.total + suffix, !!run.recoveryError);
            if (run.recoveryError) importActions(panel, 'scan');
        }
    }

    // A second tab observes the same private run without issuing a write or taking its lock.
    function observeRun(panel, state, run) {
        clearTimeout(state.timer);
        showRun(panel, state, run, !!run.working && !run.done);
        if (run.done) return;
        const current = () => scans.get(panel) === state && panel.isConnected && !state.busy && state.run === run;
        state.timer = setTimeout(async () => {
            if (!current()) return;
            try {
                const overview = await runners.get(panel).post(importAction, {phase: 'overview', poll: 1, provider: state.provider});
                if (!current()) return;
                if (overview.last?.token !== run.token) return resetScan(panel);
                // Preserve the operator's read-only recovery review until a tab advances the cursor.
                const hold = (run.recovery || run.recoveryError) && run.processed === overview.last.processed && !overview.last.working;
                observeRun(panel, state, hold ? run : overview.last);
            } catch (error) {
                if (!current()) return;
                showRun(panel, state, run, false);
                importStatus(panel, error.message, true);
            }
        }, run.working ? 1000 : 2200);
    }

    // Show per-section progress while Core owns cancellation and checkpoint requests.
    async function runImport(panel, button) {
        const state = scans.get(panel);
        if (!state || state.busy || state.saving) return;
        const action = button.dataset.smpImport;
        const hadFocus = document.activeElement === button;
        const runner = runners.get(panel);
        const payload = {provider: state.provider};
        const current = () => scans.get(panel) === state && panel.isConnected;
        if (['new', 'changed', 'clear'].includes(action)) {
            const id = button.closest('[data-smp-section-id]').dataset.smpSectionId;
            for (const row of state.scan.sections[id].rows) {
                const key = id + ':' + row.row;
                if (action === 'clear') state.picked.delete(key);
                else if (row.status === action) state.picked.add(key);
            }
            return updatePicked(panel, state);
        }
        if (action === 'back') return keepPlace(panel, () => renderImport(panel, state, state.scan, 'scan'));
        state.busy = true;
        importActions(panel);
        importStatus(panel);
        clearTimeout(state.timer);
        const rows = panel.querySelector('[data-smp-rows]');
        // Summary: keep selection rows visible until the review has arrived.
        // Issue: hiding the list collapsed the page onto unrelated settings during the request.
        // Solution: only a fresh scan clears results. Review and Confirm swap in place.
        // Test: import-screen.php covers the transition and progress layout.
        if (action === 'scan') {
            state.renderedRun = null;
            rows.hidden = true;
        }
        try {
            if (action === 'scan') {
                state.picked.clear();
                state.run = null;
                if (state.sources) attribution(panel, state.sources);
                state.scan = await readSections(panel, state, runner, payload);
                if (current()) {
                    // Summary: initialize all eligible rows exactly once per completed scan.
                    // Issue: an empty selection hid the full count and made every import opt-in.
                    // Solution: use server eligibility and preserve manual edits when returning from review.
                    // Test: import-live.php covers all four scan states.
                    const link = panel.querySelector('[data-smp-image-options] input');
                    const first = Object.values(state.scan.sections).flatMap(part => part.rows).find(row => row.imageChoice?.link);
                    if (link) link.value = first?.imageChoice.link || '';
                    state.picked = new Set(state.scan.selected);
                    renderImport(panel, state, state.scan, 'scan');
                }
            } else if (action === 'review') {
                // Prevent changing the selection after its ticket has been sent.
                rows.inert = true;
                runner.progress(0, 0, 'Preparing review…');
                state.review = await runner.post(importAction, {...payload, phase: 'review', ticket: state.scan.token, rows: [...state.picked].join(',')});
                if (current()) {
                    keepPlace(panel, () => renderImport(panel, state, state.review, 'review'), true);
                    if (hadFocus && document.activeElement === document.body) {
                        panel.querySelector('[data-smp-import="confirm"]').focus({preventScroll: true});
                    }
                }
            } else {
                if (action === 'confirm') {
                    keepPlace(panel, () => pendingReview(panel, state.review), true);
                    runner.progress(0, 0, 'Checking for changes…');
                    state.run = await runner.post(importAction, {...payload, phase: 'confirm', ticket: state.review.token});
                }
                if (!current()) return;
                runner.begin();
                const progressStep = result => {
                    if (!current()) return runner.cancel();
                    showRun(panel, state, result, !result.done && !runner.cancelled());
                };
                progressStep(state.run);
                const result = await runner.loop(importAction, {...payload, phase: 'step', ticket: state.run.token, recovery: state.run.recovery || ''},
                    {maxSteps: state.run.total + 1, onStep: progressStep});
                if (!current()) return;
                if (!result.done) observeRun(panel, state, {...state.run, working: false});
            }
        } catch (error) {
            if (current()) {
                if (state.run && !state.run.done) observeRun(panel, state, {...state.run, working: false});
                else {
                    if (action === 'confirm') keepPlace(panel, () => renderImport(panel, state, state.review, 'review'), true);
                    else if (action === 'review') importActions(panel, 'scan', 'pick');
                    else importActions(panel, 'scan');
                }
                importStatus(panel, error.message, true);
            }
        } finally {
            runner.end();
            state.busy = false;
            if (current()) {
                rows.inert = false;
                runner.hideProgress();
            }
        }
    }

    // Save only the status field through Core and leave the run and scroll position intact.
    async function savePublication(input) {
        const panel = input.closest('[data-smp-scan]');
        const state = scans.get(panel);
        const status = input.closest('[data-smp-publication]').querySelector('[role="status"]');
        const previous = Array.from(input.options).find(option => option.defaultSelected);
        if (!state || state.busy || state.saving || !runners.has(panel)) {
            input.value = previous.value;
            status.textContent = 'Wait for the import or save the source first.';
            return;
        }
        input.disabled = true;
        state.saving = true;
        status.textContent = 'Saving…';
        try {
            const saved = await runners.get(panel).post(importAction, {
                phase: 'publication', provider: state.provider, publication: input.value
            });
            for (const option of input.options) option.defaultSelected = option.value === saved.publication;
            input.value = saved.publication;
            for (const model of [state.scan, state.review]) {
                for (const section of Object.values(model?.sections || {})) {
                    for (const row of section.rows) if (row.status === 'new') row.publication = saved.publication;
                }
            }
            for (const label of panel.querySelectorAll('[data-smp-new-status]')) label.textContent = input.selectedOptions[0].text;
            status.textContent = 'Saved';
        } catch (error) {
            input.value = previous.value;
            status.textContent = error.message;
        } finally {
            input.disabled = false;
            state.saving = false;
        }
    }

    // Image tests share the authenticated runner but never scan, advance or save a record.
    async function imageControl(input, test) {
        const panel = input.closest('[data-smp-scan]');
        const group = input.closest('[data-smp-image-options]');
        const state = scans.get(panel);
        const output = group.querySelector('[role="status"]');
        const select = group.querySelector('select');
        const button = group.querySelector('button');
        const previous = Array.from(select.options).find(option => option.defaultSelected);
        if (!state || state.busy || state.saving || !runners.has(panel)) {
            select.value = previous.value;
            output.textContent = 'Wait for the import or save the source first.';
            return;
        }
        state.saving = true;
        select.disabled = button.disabled = true;
        output.textContent = test ? 'Checking…' : 'Saving…';
        try {
            const reply = await runners.get(panel).post(importAction, {
                provider: state.provider, phase: test ? 'image-test' : 'image-mode',
                mode: select.value, link: group.querySelector('input').value.trim()
            });
            if (test) {
                const photo = document.createElement('img');
                photo.alt = reply.provider;
                photo.width = 300;
                photo.height = 240;
                photo.referrerPolicy = 'no-referrer';
                // Summary: show the same processed pixels as the library.
                // Issue: loading the source URL showed the uncropped remote thumbnail.
                // Solution: use the prepared Test response and keep the original link separate.
                photo.src = reply.preview;
                output.replaceChildren(scanText('strong', reply.provider), resultLink(panel, reply.url), photo,
                    scanText('strong', reply.width + ' × ' + reply.height + ' · ' + reply.type.toUpperCase()));
            } else {
                for (const option of select.options) option.defaultSelected = option.value === reply.imageMode;
                select.value = reply.imageMode;
                output.textContent = 'Saved';
                if (state.scan && !state.run) resetScan(panel);
            }
        } catch (error) {
            select.value = previous.value;
            output.textContent = error.message;
        } finally {
            state.saving = false;
            select.disabled = button.disabled = false;
        }
    }

    // An edited source invalidates both sections together.
    document.addEventListener('change', function (event) {
        const form = event.target.closest('.smp-settings');
        if (!form) return;
        if (event.target.matches('[data-smp-image-options] select')) return imageControl(event.target, false);
        if (event.target.matches('[data-smp-publication] select')) return savePublication(event.target);
        if (event.target.matches('[data-smp-pick]')) {
            const panel = event.target.closest('[data-smp-scan]');
            const state = scans.get(panel);
            const key = event.target.dataset.smpPick;
            if (event.target.checked) state.picked.add(key);
            else state.picked.delete(key);
            updatePicked(panel, state);
        } else if (event.target.closest('[data-smp-sources]')) {
            for (const panel of form.querySelectorAll('[data-smp-scan]')) resetScan(panel);
        }
    });

    // Disable stale previews while a saved link is being edited.
    document.addEventListener('input', function (event) {
        const group = event.target.closest('[data-smp-sheet]');
        const panel = group?.closest('[data-smp-source]')?.querySelector('[data-smp-scan]');
        if (panel) resetScan(panel);
    });

    // Core buttons do not submit the enclosing settings form.
    document.addEventListener('click', function (event) {
        const test = event.target.closest('[data-smp-image-test]');
        if (test) {
            event.preventDefault();
            return imageControl(test, true);
        }
        const button = event.target.closest('[data-smp-import]');
        if (button && !button.disabled) runImport(button.closest('[data-smp-scan]'), button);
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

    /* Saves the Press Feed tab and shows the key a first save made. */
    function savePressFeed(button) {
        var form = button.closest('[data-smp-press-feed-form]');
        if (!form) return;
        var status = form.querySelector('[data-smp-press-feed-status]');
        var enabled = form.querySelector('[name="enabled"]');
        var data = { action: 'smp_podcast_save_press_feed', nonce: window.smpPodcastAdmin.nonce, enabled: enabled && enabled.checked ? '1' : '0' };
        ['location', 'publication', 'contact_name', 'contact_url', 'contact_email', 'notice_url'].forEach(function (name) {
            var field = form.querySelector('[name="' + name + '"]');
            data[name] = field ? field.value : '';
        });
        buttonStart(button, 'Saving...');
        request(data)
            .then(function (report) {
                var key = form.querySelector('[data-smp-press-feed-key]');
                if (key && report.key) key.textContent = report.key;
                if (status) status.textContent = report.message || '';
                buttonDone(button, 'Press feed settings saved', true);
            })
            .catch(function (error) {
                if (status) status.textContent = error.message;
                buttonDone(button, 'Not saved', false);
            });
    }

    /* Makes a new press feed key after a yes, and shows it once. */
    function newPressFeedKey(button) {
        var form = button.closest('[data-smp-press-feed-form]');
        if (!form || !window.confirm('Make a new key? The reader stops working until it gets the new one.')) return;
        var status = form.querySelector('[data-smp-press-feed-status]');
        buttonStart(button, 'Making...');
        request({ action: 'smp_podcast_new_press_feed_key', nonce: window.smpPodcastAdmin.nonce })
            .then(function (report) {
                var key = form.querySelector('[data-smp-press-feed-key]');
                if (key && report.key) key.textContent = report.key;
                if (status) status.textContent = report.message || '';
                buttonDone(button, 'New key made', true);
            })
            .catch(function (error) {
                if (status) status.textContent = error.message;
                buttonDone(button, 'No new key', false);
            });
    }

    /* Asks Hexa PR Wire to take this podcast, or how the request stands, and shows the answer. */
    function connectPressWire(button) {
        var form = button.closest('[data-smp-press-feed-form]');
        if (!form) return;
        var status = form.querySelector('[data-smp-press-wire-status]');
        buttonStart(button, 'Asking...');
        request({
            action: 'smp_podcast_connect_press_wire',
            nonce: window.smpPodcastAdmin.nonce,
            owner_name: form.querySelector('[name="owner_name"]').value,
            owner_email: form.querySelector('[name="owner_email"]').value
        })
            .then(function (report) {
                form.querySelector('[data-smp-press-wire-state]').textContent = report.state;
                form.querySelector('[name="notice_url"]').value = report.notice_url || '';
                status.textContent = report.message || '';
                buttonDone(button, 'Hexa PR Wire answered', true);
            })
            .catch(function (error) {
                status.textContent = error.message;
                buttonDone(button, 'Not connected', false);
            });
    }

    document.addEventListener('click', function (event) {
        var pressWire = event.target.closest('.smp-podcast-connect-press-wire');
        if (pressWire) {
            event.preventDefault();
            connectPressWire(pressWire);
            return;
        }
        var pressSave = event.target.closest('.smp-podcast-save-press-feed');
        if (pressSave) {
            event.preventDefault();
            savePressFeed(pressSave);
            return;
        }
        var pressKey = event.target.closest('.smp-podcast-press-feed-new-key');
        if (pressKey) {
            event.preventDefault();
            newPressFeedKey(pressKey);
            return;
        }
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
        if (event.target.closest('[data-smp-press-feed-form]')) { event.preventDefault(); return; }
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
