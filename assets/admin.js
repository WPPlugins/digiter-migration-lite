/* global dgmltConfig, wp */
(function () {
    'use strict';
    const { __, sprintf } = wp.i18n;
    const status = document.getElementById('dgmlt-status');
    let busy = false;
    async function request(operation, id = '') {
        const body = new URLSearchParams({ action: 'dgmlt_backup', nonce: dgmltConfig.nonce, operation, id });
        const response = await fetch(dgmltConfig.url, { method: 'POST', credentials: 'same-origin', body });
        let result;
        try { result = await response.json(); } catch (_) { throw new Error(__('The server interrupted the request. Reload this page, sign in if necessary, and resume the backup. If it fails again, check PHP limits and available disk space.', 'digiter-migration-lite')); }
        if (!response.ok || !result.success) throw new Error(result.data?.message || __('The request failed. Reload the page to renew your session.', 'digiter-migration-lite'));
        return result.data;
    }
    function setBusy(value) {
        busy = value;
        document.querySelectorAll('#dgmlt-start, [data-dgmlt-resume], [data-dgmlt-remove]').forEach(button => { button.disabled = value; });
    }
    async function run(id) {
        if (busy) return;
        setBusy(true);
        try {
            status.textContent = __('Preparing your local backup…', 'digiter-migration-lite');
            let job = id ? { id, phase: 'database' } : await request('start');
            while (job.phase === 'database' || job.phase === 'files') {
                job = await request('step', job.id);
                /* translators: 1: database row count, 2: file count, 3: excluded entry count. */
                status.textContent = sprintf(__('Processed: %1$d database rows · %2$d files · %3$d excluded entries.', 'digiter-migration-lite'), job.rows, job.files, job.skipped);
            }
            if (job.phase !== 'done') throw new Error(job.error || __('Backup did not complete.', 'digiter-migration-lite'));
            window.location.reload();
        } catch (error) { status.textContent = error.message; } finally { setBusy(false); }
    }
    document.getElementById('dgmlt-start').addEventListener('click', () => run(''));
    document.querySelectorAll('[data-dgmlt-resume]').forEach(button => button.addEventListener('click', () => run(button.dataset.dgmltResume)));
    document.querySelectorAll('[data-dgmlt-remove]').forEach(button => button.addEventListener('click', async () => {
        if (busy || !window.confirm(__('Remove this temporary backup from the server? Downloaded copies will remain on your computer.', 'digiter-migration-lite'))) return;
        setBusy(true);
        try { await request('remove', button.dataset.dgmltRemove); window.location.reload(); }
        catch (error) { status.textContent = error.message; setBusy(false); }
    }));
}());
