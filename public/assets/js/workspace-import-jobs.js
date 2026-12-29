/* Private server import activity and create-only people intake. No browser persistence. */
'use strict';
window.createWorkspaceImportJobs = ({ node, request, task, openDrawer, can, notify, table, labels }) => {
    const text = key => labels[key] || key;
    const targetName = value => value === 'isir' ? text('isir_target') : value === 'students' ? text('students_target')
        : value.replaceAll('_', ' ');
    const icon = name => node('i', { class: `bi bi-${name}`, 'aria-hidden': 'true' });
    const button = (key, glyph, run, primary = false) => {
        const el = node('button', { type: 'button', class: `btn btn-${primary ? 'primary' : 'outline-secondary'}` }, icon(glyph), text(key));
        el.addEventListener('click', () => task(run, el));
        return el;
    };
    const wrap = content => node('div', { class: 'table-responsive', tabindex: '0', role: 'region', 'aria-label': text('review') }, content);
    const sentence = (key, data) => text(key).replace(/\{(\w+)\}/g, (_, field) => String(data[field] ?? ''));
    const reference = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const unavailable = () => Object.assign(new Error(), { status: 403 });
    const live = body => window.privateWorkflowActive(body);
    function readFailure(body, error, label, retry, back = null) {
        if (!live(body)) return;
        const denied = [401, 403, 404].includes(error.status);
        const message = node('p', { role: 'alert', tabindex: '-1' }, text(denied ? 'activity_denied' : label));
        body.replaceChildren(message);
        if (back) body.append(button('back_activity', 'arrow-left', back));
        if (!denied) body.append(button('refresh', 'arrow-clockwise', retry));
        message.focus();
    }
    async function activity(after = null, previous = []) {
        const body = openDrawer(text('activity'));
        body.append(node('p', { role: 'status' }, text('loading')));
        const revisit = () => activity(after, previous);
        let result;
        try {
            result = await request(`/sis/imports/jobs/${after ? '?after=' + encodeURIComponent(after) : ''}`);
            if (!live(body)) return;
            if (result?.after !== after || !Array.isArray(result.items) || result.items.length > 20
                || !result.items.every((item, index) => reference(item?.id)
                    && (index ? item.id < result.items[index - 1].id : !after || item.id < after)
                    && typeof item.target === 'string'
                    && Number.isSafeInteger(item.processed) && Number.isSafeInteger(item.total))
                || result.next_after !== null && (result.items.length !== 20 || result.next_after !== result.items.at(-1).id)) {
                throw unavailable();
            }
        } catch (error) {
            readFailure(body, error, 'activity_failed', revisit);
            return;
        }
        const rows = result.items.map(item => [targetName(item.target), text(item.state), `${item.processed} / ${item.total}`,
            button('details', 'arrow-right', () => detail(item.id, () => activity(after, previous)))]);
        const paging = node('nav', { class: 'd-flex flex-wrap gap-2', 'aria-label': text('pages') });
        if (previous.length) paging.append(button('previous', 'arrow-left', () => {
            const stack = [...previous]; return activity(stack.pop(), stack);
        }));
        if (result.next_after) paging.append(button('next', 'arrow-right', () => activity(result.next_after, [...previous, after])));
        body.replaceChildren(node('p', { class: 'form-text' }, text('server')),
            button('refresh', 'arrow-clockwise', revisit),
            result.items.length ? wrap(table([text('destination'), text('state'), text('processed'), ''], rows)) : node('p', { class: 'mt-3' }, text('empty')), paging);
    }
    async function detail(id, back = activity) {
        const body = openDrawer(text('progress'));
        body.append(node('p', { role: 'status' }, text('loading')));
        let item;
        try {
            item = await request(`/sis/imports/jobs/${encodeURIComponent(id)}/`);
            if (!live(body)) return;
            if (!reference(id) || item?.id !== id) throw unavailable();
        } catch (error) {
            readFailure(body, error, 'progress_failed', () => detail(id, back), back);
            return;
        }
        const summary = node('dl', { class: 'record-summary record-summary-paired' });
        for (const key of ['state', 'processed', 'total', 'imported', 'linked', 'skipped', 'omitted']) {
            summary.append(node('div', {}, node('dt', {}, text(key === 'imported' ? 'created' : key === 'total' ? 'rows' : key)),
                node('dd', {}, key === 'state' ? text(item.state) : String(item[key]))));
        }
        body.replaceChildren(button('back_activity', 'arrow-left', back), summary,
            node('p', { class: item.state === 'needs_attention' ? 'alert alert-warning' : 'alert alert-info', role: 'status' },
                item.state === 'needs_attention' ? sentence('stopped', item) : text(item.state === 'completed'
                    ? 'completed' : item.state === 'cancelled' ? 'cancelled_help' : 'queued_help')));
        if (item.error_code) body.append(node('p', {}, text(item.error_code)));
        const refresh = button('refresh', 'arrow-clockwise', () => detail(id, back));
        body.append(refresh);
        if (['queued', 'running'].includes(item.state)) {
            const cancel = button('cancel', 'stop-circle', async () => {
                if (!live(body)) return;
                refresh.disabled = true;
                try {
                    const result = await request(`/sis/imports/jobs/${encodeURIComponent(id)}/cancel/`, 'POST', {});
                    if (!live(body)) return;
                    if (result?.id !== id) throw unavailable();
                } catch (error) {
                    if (!live(body)) return;
                    if ([401, 403, 404].includes(error.status)) {
                        readFailure(body, error, 'progress_failed', () => detail(id, back), back);
                        return;
                    }
                    const message = node('p', { role: 'alert', tabindex: '-1' }, text('cancellation_uncertain'));
                    const check = button('check_cancellation', 'arrow-clockwise', () => detail(id, back));
                    cancel.remove();
                    refresh.remove();
                    body.append(message, check);
                    message.focus();
                    return;
                }
                await detail(id, back);
            });
            body.append(node('p', { class: 'form-text mt-3' }, text('cancel_help')), cancel);
        }
    }
    function people() {
        if (!can('sis:person:manage')) return;
        const body = openDrawer(text('people'), text('setup'));
        let csv = '', headers = [], rows = [], page = 0, generation = 0;
        const file = node('input', { type: 'file', id: 'people-import-file', class: 'form-control', accept: '.csv,text/csv', required: true });
        const delimiter = node('select', { id: 'people-import-delimiter', class: 'form-select' },
            [',', ';', '\t'].map((value, i) => node('option', { value }, text(['comma', 'semicolon', 'tab'][i]))));
        const reason = node('textarea', { id: 'people-import-reason', class: 'form-control', maxlength: '500', rows: '3', required: true });
        const field = (key, control) => node('div', { class: 'mb-3' }, node('label', { for: control.id, class: 'form-label' }, text(key)), control);
        const setup = node('fieldset', { class: 'record-form-section' }, node('legend', {}, text('setup')),
            field('file', file), field('delimiter', delimiter), field('reason', reason),
            node('a', { href: '/assets/examples/people.csv', download: '', class: 'btn btn-outline-secondary' }, icon('download'), text('sample')));
        const mapping = node('fieldset', { class: 'record-form-section', hidden: true }, node('legend', {}, text('map')));
        const plan = node('div', { hidden: true });
        const status = node('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        const actions = node('div');
        const recovery = window.createPrivateDecisionControls({
            node, task, root: body, status,
            onDenied: () => { csv = ''; headers = []; rows = []; file.value = ''; reason.value = ''; },
        });
        const invalidate = () => {
            if (recovery.pending) return;
            generation++; actions.replaceChildren(); plan.hidden = true; status.textContent = '';
        };
        const read = button('inspect', 'table', async () => {
            if (!file.reportValidity() || !reason.reportValidity()) return;
            const selected = file.files[0];
            if (!selected || selected.size > 2097152) throw new Error(text('large'));
            invalidate();
            const turn = generation;
            const value = await selected.text();
            if (!live(body) || turn !== generation) return;
            const result = await request('/sis/imports/people/preview/', 'POST', { csv: value, delimiter: delimiter.value, mapping: {}, reason: reason.value });
            if (!live(body) || turn !== generation) return;
            csv = value; headers = result.headers;
            mapping.replaceChildren(node('legend', {}, text('map')));
            for (const key of ['given_name', 'family_name', 'email']) {
                const select = node('select', { class: 'form-select', id: `people-import-${key}`, name: key, required: true },
                    node('option', { value: '' }, text('choose')), headers.map((label, i) => node('option', { value: String(i) }, label)));
                select.addEventListener('change', invalidate);
                mapping.append(field(key, select));
            }
            mapping.hidden = false;
            mapping.append(button('review', 'list-check', review, true));
            mapping.querySelector('select').focus();
        }, true);
        async function review() {
            const fields = {};
            for (const select of mapping.querySelectorAll('select')) {
                if (!select.reportValidity()) return;
                fields[select.name] = Number(select.value);
            }
            if (!reason.reportValidity()) return;
            invalidate();
            const turn = generation;
            const result = await request('/sis/imports/people/preview/', 'POST', { csv, mapping: fields, delimiter: delimiter.value, reason: reason.value });
            if (!live(body) || turn !== generation) return;
            if (result.ready && (!reference(result.job_id) || result.target !== 'people'
                || typeof result.review_token !== 'string' || !result.review_token || !Array.isArray(result.rows))) {
                throw unavailable();
            }
            rows = result.rows; page = 0;
            status.textContent = result.ready ? text('server') : text('correct');
            render();
            if (result.ready) {
                const verify = packet => {
                    if (packet?.id !== result.job_id || packet.target !== 'people' || packet.total !== result.rows.length) {
                        throw unavailable();
                    }
                    if (!['queued', 'running', 'completed', 'needs_attention', 'cancelled'].includes(packet.state)) {
                        throw new Error(text('queue_unverified'));
                    }
                    return packet;
                };
                recovery.mount(actions, {
                    label: text('queue'),
                    revise: [file, delimiter, reason, read, ...mapping.querySelectorAll('select, button')],
                    beforeConfirm: () => live(body) && generation === turn,
                    commit: () => recovery.guard(async () => verify(await request('/sis/imports/people/commit/', 'POST', {
                        review_token: result.review_token,
                    }))),
                    checkSaved: {
                        label: text('check_queue'), failed: text('queue_unverified'),
                        read: async () => verify(await request(`/sis/imports/jobs/${result.job_id}/`)),
                    },
                    saved: async job => {
                        if (!live(body)) return;
                        csv = ''; rows = []; file.value = ''; reason.value = '';
                        if (['queued', 'running'].includes(job.state)) notify(text('queued_help'), { tone: 'info' });
                        await detail(job.id);
                    },
                });
            }
            status.focus();
        }
        function render() {
            plan.hidden = false;
            const start = page * 25;
            const view = rows.slice(start, start + 25).map(row => [String(row.row), `${row.given_name} ${row.family_name}`, row.email,
                row.issues.length ? node('span', { class: 'text-danger' }, row.issues.join(' ')) : text('ready')]);
            const previous = button('previous', 'arrow-left', () => { page--; render(); });
            const next = button('next', 'arrow-right', () => { page++; render(); });
            previous.disabled = page === 0; next.disabled = start + 25 >= rows.length;
            plan.replaceChildren(node('p', { role: 'status' }, sentence('count', { from: start + 1, to: Math.min(start + 25, rows.length), total: rows.length })),
                wrap(table([text('record'), text('name'), text('email'), text('issues')], view)),
                node('nav', { class: 'd-flex flex-wrap gap-2 my-3', 'aria-label': text('pages') }, previous, next));
        }
        for (const control of [file, delimiter, reason]) control.addEventListener('input', () => {
            invalidate(); if (control !== reason) { csv = ''; mapping.hidden = true; }
        });
        body.append(node('p', {}, text('help')), setup, read, mapping, status, plan, actions);
    }
    return { activity, detail, people };
};

window.createImportUpdates = ({ node, request, labels, changed = () => {}, notificationsOnly = false }) => {
    const text = key => labels[key] || key;
    let host = null, disposed = false, serial = 0;
    const icon = name => node('i', { class: `bi bi-${name}`, 'aria-hidden': 'true' });
    const button = (key, glyph, action) => {
        const el = node('button', { type: 'button', class: 'btn btn-outline-secondary btn-sm' }, icon(glyph), text(key));
        el.addEventListener('click', action); return el;
    };
    let include = null, status = null, content = null;
    async function load(after = null, stack = []) {
        const turn = ++serial;
        status.textContent = text('loading');
        try {
            const query = new URLSearchParams({ scope: include.checked ? 'all' : 'unread' });
            if (after) query.set('after', after);
            const result = await request(`/sis/imports/notices/?${query}`);
            if (disposed || turn !== serial || !host?.isConnected) return;
            const list = node('ul', { class: 'list-unstyled' });
            for (const item of result.items) {
                const actions = node('div', { class: 'd-flex flex-wrap gap-2' });
                const mutate = async action => {
                    actions.querySelectorAll('button').forEach(el => { el.disabled = true; });
                    try { await request(`/sis/imports/notices/${action}/`, 'POST', { id: item.id }); await load(after, stack); changed(); }
                    catch { if (!disposed) status.textContent = text('failed'); }
                    finally { actions.querySelectorAll('button').forEach(el => { el.disabled = false; }); }
                };
                if (item.unread && !notificationsOnly) actions.append(button('mark', 'check2', () => mutate('read')));
                actions.append(button('delete', 'trash', () => mutate('remove')));
                list.append(node('li', { class: 'registration-update-card border rounded mb-3 text-start' },
                    node('h3', { class: 'h6' }, text(item.state)),
                    node('p', { class: 'text-break' }, `${targetName(item.target)} · ${item.processed} / ${item.total}`),
                    node('time', { class: 'form-text d-block mb-2', datetime: item.recorded_at }, new Date(item.recorded_at).toLocaleString()), actions));
            }
            const paging = node('nav', { class: 'd-flex flex-wrap gap-2', 'aria-label': text('notices_pages') });
            if (stack.length) paging.append(button('previous', 'arrow-left', () => { const prev = [...stack]; load(prev.pop(), prev); }));
            if (result.next_after) paging.append(button('next', 'arrow-right', () => load(result.next_after, [...stack, after])));
            content.replaceChildren(result.items.length ? list : node('p', {}, text('notice_empty')), paging);
            status.textContent = text('loaded');
        } catch { if (!disposed && turn === serial) status.textContent = text('failed'); }
    }
    return {
        mount(target) {
            host = target;
            include = node('input', { type: 'checkbox', class: 'form-check-input', id: 'import-updates-include' });
            include.checked = notificationsOnly;
            include.addEventListener('change', () => load());
            status = node('p', { role: 'status', class: 'form-text' }); content = node('div');
            host.replaceChildren(node('p', {}, text('notice_help')), node('div', { class: 'form-check mb-3' }, include,
                node('label', { class: 'form-check-label', for: include.id }, text('include'))), button('refresh', 'arrow-clockwise', () => load()), status, content);
            if (notificationsOnly) {
                include.parentElement.hidden = true;
                host.querySelector(':scope > button').hidden = true;
                host.querySelector(':scope > p').remove();
            }
            load();
        },
        destroy() { disposed = true; serial++; host?.replaceChildren(); host = null; },
    };
};
