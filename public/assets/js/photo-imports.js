'use strict';
window.createPhotoImports = ({ node, request, can, privacyLabels, labels: L, openDrawer, task, jobs }) => {
    const button = (text, icon, run, primary = false) => node('button', { type: 'button',
        class: `btn btn-${primary ? 'primary' : 'outline-secondary'}`, onclick: event => task(run, event.currentTarget) },
        node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), text);
    async function open() {
        const body = openDrawer(L.imports);
        const form = node('fieldset', { class: 'card border bg-white' });
        const inner = node('div', { class: 'card-body' }, node('p', { class: 'form-text' }, L.import_help),
            node('p', { class: 'form-text' }, L.import_limits));
        form.append(inner);
        const file = node('input', { id: 'photo-import-file', class: 'form-control mb-3', type: 'file', accept: '.png,.jpg,.zip' });
        const match = node('select', { id: 'photo-import-match', class: 'form-select mb-3' },
            node('option', { value: 'id' }, L.match_id), node('option', { value: 'name' }, L.match_name));
        const reason = node('textarea', { id: 'photo-import-reason', class: 'form-control mb-3', required: true, maxlength: '500' });
        const preview = node('div', { 'aria-live': 'polite' });
        const status = node('p', { role: 'status' });
        const recovery = window.createPrivateWorkflowAction({ root: preview });
        let selected = null, revision = 0, proof = null;
        function lock(value) {
            form.disabled = value;
            body.toggleAttribute('data-private-confirmation-pending', value);
        }
        const invalidate = () => { revision++; proof = null; preview.replaceChildren(); };
        const dispose = () => { recovery.reset(); lock(false); selected = null; proof = null; revision++; file.value = ''; reason.value = '';
            preview.replaceChildren(); observer.disconnect(); window.removeEventListener('pagehide', dispose); };
        const observer = new MutationObserver(() => { if (!body.isConnected) dispose(); });
        observer.observe(document.body, { subtree: true, childList: true });
        window.addEventListener('pagehide', dispose);
        file.addEventListener('change', () => { selected = file.files[0]; invalidate(); });
        form.addEventListener('input', invalidate);
        form.addEventListener('change', invalidate);
        inner.addEventListener('dragover', event => event.preventDefault());
        inner.addEventListener('drop', event => { event.preventDefault(); if (!form.disabled && event.dataTransfer.files.length === 1) {
            selected = event.dataTransfer.files[0]; invalidate(); status.textContent = selected.name;
        } });
        const privateRequest = async (path, data) => {
            try { return await request(path, 'POST', data); }
            catch (error) {
                proof = null;
                if (body.isConnected && [401,403].includes(error.status)) body.replaceChildren(
                    node('p', { class: 'alert alert-warning', role: 'status' }, L.denied));
                throw error;
            }
        };
        const review = button(L.import_review, 'eye', async () => {
            if (!selected || selected.size > 10485760 || !/\.(png|jpg|zip)$/i.test(selected.name)) throw new Error(L.import_limits);
            if (!reason.reportValidity()) return;
            invalidate(); const requested = revision;
            const data = new FormData(); data.append('photo', selected, selected.name);
            data.append('_workspace_json', JSON.stringify({ match: match.value, reason: reason.value }));
            const result = await privateRequest('/sis/people/photos/import/review/', data);
            if (!body.isConnected || requested !== revision) return;
            const validId = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
            if (!Array.isArray(result?.plan) || !result.plan.length || result.plan.length > 200
                || result.ready !== result.plan.every(item => item?.issue === null)
                || result.plan.some(item => typeof item?.filename !== 'string' || (item.issue === null
                    ? !validId(item.basis?.person_id) || typeof item.basis.person_label !== 'string'
                    : !['unmatched', 'duplicate'].includes(item.issue) || item.basis !== null))
                || (result.ready && (!validId(result.job_id) || typeof result.review_token !== 'string' || !result.review_token))) {
                throw new Error(L.error);
            }
            proof = result.review_token;
            const summary = node('p', { class: `alert alert-${result.ready ? 'success' : 'warning'}`, role: 'status' },
                result.ready ? (result.plan.length === 1 ? L.import_ready_one : L.import_ready.replace('{count}', result.plan.length)) : L.import_blocked);
            const list = node('div');
            const active = () => requested === revision && proof === result.review_token
                && !form.disabled && window.privateWorkflowActive(list);
            const checks = window.createStudentPrivacyChecks({ node, request, can, privacyLabels }, list, active);
            function page(offset = 0) {
                checks?.clear();
                const table = node('table', { class: 'table align-middle mb-0' },
                    node('caption', { class: 'visually-hidden' }, L.import_review),
                    node('thead', {}, node('tr', {}, ...[L.filename,L.person,L.match].map(label => node('th', { scope: 'col' }, label)))));
                const rows = node('tbody');
                for (const item of result.plan.slice(offset, offset + 20)) {
                    const person = node('td', { style: 'overflow-wrap:anywhere;' }, item.basis?.person_label || '—');
                    if (checks && !item.issue && item.basis?.person_id) {
                        person.append(checks.button(item.basis.person_id, item.basis.person_label, { photoImport: true }));
                    }
                    rows.append(node('tr', {},
                        node('td', { style: 'overflow-wrap:anywhere;' }, item.filename),
                        person, node('td', {}, item.issue ? L[item.issue] : L.matched)));
                }
                table.append(rows);
                list.replaceChildren(...(checks ? [checks.panel] : []), node('div', {
                    class: 'table-responsive border rounded bg-white', role: 'region', tabindex: '0', 'aria-label': L.import_review,
                }, table));
                const paging = node('div', { class: 'd-flex flex-wrap gap-2 my-3' });
                if (offset) paging.append(button(L.previous, 'arrow-left', () => page(offset - 20)));
                if (offset + 20 < result.plan.length) paging.append(button(L.next, 'arrow-right', () => page(offset + 20)));
                list.append(paging);
            }
            preview.replaceChildren(summary, list); page();
            if (!result.ready) return;
            const confirm = button(L.import_queue, 'cloud-upload', async () => {
                if (!proof || requested !== revision || !window.privateWorkflowActive(confirm)) return;
                checks?.clear();
                lock(true);
                try {
                    const queued = await recovery.submit({ review_token: proof }, async original => {
                        const job = await request('/sis/imports/commit/', 'POST', original);
                        if (job?.id !== result.job_id || job.target !== 'photos' || job.total !== result.plan.length
                            || !['queued', 'running', 'completed', 'needs_attention', 'cancelled'].includes(job.state)) {
                            throw new Error(L.error);
                        }
                        return job;
                    }, confirm);
                    if (!queued || requested !== revision || !window.privateWorkflowActive(confirm)) return;
                    proof = null; selected = null; file.value = ''; reason.value = ''; status.textContent = '';
                    const message = queued.state === 'queued' ? L.import_saved : L.import_found;
                    const saved = node('p', { class: 'alert alert-info', role: 'status', tabindex: '-1' }, message);
                    preview.replaceChildren(saved, button(L.activity, 'list-check', () => jobs.detail(queued.id)));
                    saved.focus();
                } catch (error) {
                    if (requested !== revision || !window.privateWorkflowActive(confirm)) return;
                    if (recovery.pending) throw error;
                    invalidate();
                    if ([401, 403, 404].includes(error.status)) {
                        dispose();
                        body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'alert' }, recovery.labels.denied));
                        return;
                    }
                    throw error;
                } finally {
                    lock(recovery.pending);
                }
            }, true);
            preview.append(confirm);
        }, true);
        inner.append(node('label', { for: 'photo-import-file', class: 'form-label' }, L.import_file), file,
            node('label', { for: 'photo-import-match', class: 'form-label' }, L.match), match,
            node('p', { class: 'form-text' }, L.match_help),
            node('label', { for: 'photo-import-reason', class: 'form-label' }, L.import_reason), reason, review,
            button(L.import_discard, 'x-circle', () => { selected = null; file.value = ''; invalidate(); }));
        body.append(form, status, preview);
        return body;
    }
    return { open };
};
