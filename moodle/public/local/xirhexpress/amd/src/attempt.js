// XIRH Academy. GNU GPL v3 or later.
define(['quizaccess_cdexamsave/monitor'], function(Monitor) {
    'use strict';
    return {init: function(id, monitored) {
        const form = document.getElementById('xe-answer-form');
        if (!form || form.dataset.xeReady) { return; }
        form.dataset.xeReady = '1';
        const monitor = monitored ? Monitor.init() : null;
        const status = document.getElementById('xe-save-status');
        const config = M.local_xirhexpressStrings;
        let dirty = false;
        let saving = null;
        let timer = null;
        let submitting = false;
        let readyToSubmit = false;
        const endpoint = M.cfg.wwwroot + '/local/xirhexpress/save.php';
        async function save() {
            if (submitting || !dirty || saving) { return saving; }
            const body = new FormData(form);
            body.set('id', String(id));
            dirty = false;
            status.textContent = config.saving;
            saving = window.fetch(endpoint, {method: 'POST', credentials: 'same-origin', body})
                .then(async response => {
                    if (!response.ok) { throw new Error('Save rejected'); }
                    const data = await response.json();
                    if (!data.ok) { throw new Error('Save rejected'); }
                    Object.entries(data.sequences || {}).forEach(([name, value]) => {
                        const field = form.elements.namedItem(name);
                        if (field) { field.value = value; }
                    });
                    status.textContent = dirty ? config.pending : config.saved;
                    if (data.state === 'submitted') { window.location.reload(); }
                }).catch(() => { dirty = true; status.textContent = config.failed; })
                .finally(() => { saving = null; });
            return saving;
        }
        function changed() {
            if (submitting) { return; }
            dirty = true; status.textContent = config.pending;
            window.clearTimeout(timer);
            timer = window.setTimeout(save, 900);
        }
        form.addEventListener('input', changed);
        form.addEventListener('change', changed);
        window.setInterval(save, 15000);
        window.addEventListener('online', save);
        form.addEventListener('submit', async function(event) {
            if (readyToSubmit) { return; }
            event.preventDefault();
            if (submitting || !window.confirm(config.confirm)) { return; }
            submitting = true;
            window.clearTimeout(timer);
            try {
                if (saving) { await saving; }
                if (monitor) { await monitor.flush(); }
                readyToSubmit = true;
                // Leave the original submit dispatch before asking the browser to submit again.
                // Browsers ignore requestSubmit while the first submission event is still firing.
                window.setTimeout(() => form.requestSubmit(), 0);
            } catch (error) {
                submitting = false; status.textContent = config.failed;
            }
        });
        window.addEventListener('beforeunload', function(event) {
            if (dirty && !readyToSubmit) { event.preventDefault(); event.returnValue = ''; }
        });
    }};
});
