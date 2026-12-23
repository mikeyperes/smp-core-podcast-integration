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

    // Clone the Core-rendered badge so all result states use the dashboard's markup.
    function sheetPill(group, state) {
        return group.closest('[data-smp-source]').querySelector('[data-smp-pill="' + state + '"]').content.cloneNode(true);
    }

    // Preview the episode result without changing the stored source or allowing guests to override it.
    function showReadiness(group, reason) {
        if (group.dataset.smpSheet !== 'episodes') return;
        const form = group.closest('.smp-settings');
        form.querySelector('[data-smp-readiness]').replaceChildren(sheetPill(group, reason ? 'setup' : 'ready'));
        form.querySelector('[data-smp-reason]').textContent = reason || '';
    }

    // Only a public response can establish whether individual columns are present.
    function showSheet(group, data) {
        const status = group.querySelector('[data-smp-check-status]');
        const fold = group.querySelector('details');
        showReadiness(group, data.reason);
        if (!data.public) {
            status.textContent = 'Public: no, set General access to Anyone with the link';
            fold.open = true;
            return;
        }
        status.textContent = 'Public: yes';
        const missing = new Set(data.missing);
        const rows = group.querySelectorAll('.smp-column');
        group.querySelector('[data-smp-count]').textContent = (rows.length - missing.size) + ' of ' + rows.length + ' columns found';
        for (const row of rows) {
            const name = row.querySelector('[data-smp-name]').textContent;
            const result = row.querySelector('[data-smp-result]');
            result.replaceChildren(sheetPill(group, missing.has(name) ? 'missing' : 'found'));
            if (row.hasAttribute('data-smp-required')) result.append(sheetPill(group, 'required'));
        }
        fold.open = missing.size > 0;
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
            group.querySelector('[data-smp-check-status]').textContent = error.message;
            group.querySelector('details').open = true;
            showReadiness(group, 'Check the episodes sheet.');
        } finally {
            if (sheetRequests.get(group) === pending) group.querySelector('[data-smp-check-sheet]').disabled = false;
        }
    }

    // Debounce typing, coalesce input/change, and bypass the saved result on edits and retries.
    function queueSheet(group, mode) {
        const link = group.querySelector('input[type="text"], input[type="url"]').value.trim();
        const previous = sheetRequests.get(group);
        if (previous && previous.link === link && mode !== 'retry') return;
        if (previous) clearTimeout(previous.timer);
        const pending = { link: link };
        sheetRequests.set(group, pending);
        group.querySelector('[data-smp-check-sheet]').disabled = true;
        group.querySelector('[data-smp-check-status]').textContent = link ? 'Checking…' : '';
        group.querySelector('[data-smp-count]').textContent = '';
        for (const result of group.querySelectorAll('[data-smp-result]')) result.replaceChildren();
        if (!link) {
            group.querySelector('details').open = false;
            showReadiness(group, 'Add the episodes sheet link.');
            return;
        }
        showReadiness(group, 'Checking episodes sheet…');
        pending.timer = setTimeout(checkSheet, mode === 'edit' ? 250 : 0, group, pending, mode !== 'load');
    }

    // Check both saved links once when Core mounts the form, including inactive source panels.
    function initializeSheets(root) {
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
