/* global rpPersonaMigration */
(function () {
    'use strict';

    const form = document.getElementById('rp-persona-migration');
    if (!form || typeof window.fetch !== 'function' || typeof rpPersonaMigration === 'undefined') {
        return;
    }

    const pause = document.getElementById('rp-migration-pause');
    const status = document.getElementById('rp-migration-status');
    const progress = document.getElementById('rp-migration-progress');
    const backup = form.elements.rp_migration_backup;
    const buttons = Array.from(form.querySelectorAll('[name="rp_migration_action"]'));
    let running = false;
    let pauseRequested = false;

    pause.addEventListener('click', function () {
        pauseRequested = true;
        pause.disabled = true;
        status.textContent = rpPersonaMigration.pausing;
    });

    form.addEventListener('submit', async function (event) {
        const button = event.submitter;
        if (!button || !buttons.includes(button)) {
            return;
        }

        event.preventDefault();
        if (running) {
            return;
        }

        running = true;
        pauseRequested = false;
        pause.hidden = false;
        pause.style.display = '';
        pause.disabled = false;
        status.className = '';
        status.textContent = '';
        buttons.forEach(function (item) { item.disabled = true; });
        backup.disabled = true;

        const request = new URLSearchParams({
            action: 'rp_persona_migration_step',
            _wpnonce: form.elements._wpnonce.value,
            rp_migration_backup: '1',
            rp_migration_action: button.value
        });
        let processed = 0;
        let finished = false;

        try {
            while (!pauseRequested) {
                const response = await window.fetch(rpPersonaMigration.url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: request
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.data && result.data.message || rpPersonaMigration.failed);
                }

                const step = result.data;
                processed += step.processed;
                progress.textContent = rpPersonaMigration.progress.replace('%s', String(processed));
                if (step.state === 'complete') {
                    finished = true;
                    window.location.replace(window.location.href);
                    return;
                }
                if (step.state === 'rolled_back') {
                    finished = true;
                    status.className = 'notice notice-success inline';
                    status.textContent = rpPersonaMigration.rolledBack;
                    return;
                }

                button.textContent = button.value === 'rollback' ? rpPersonaMigration.continueRollback : rpPersonaMigration.continueRun;
                if (button.value === 'rollback') {
                    const migrate = buttons.find(function (item) { return item.value === 'run'; });
                    if (migrate) {
                        migrate.hidden = true;
                    }
                }
            }
            status.textContent = rpPersonaMigration.paused;
        } catch (error) {
            status.className = 'notice notice-error inline';
            const reason = error.message && error.name === 'Error' ? error.message : rpPersonaMigration.failed;
            status.textContent = rpPersonaMigration.errorTitle + ' ' + reason;
        } finally {
            running = false;
            pause.hidden = true;
            pause.style.display = 'none';
            if (!finished) {
                backup.disabled = false;
                buttons.forEach(function (item) { item.disabled = false; });
            }
        }
    });
}());
