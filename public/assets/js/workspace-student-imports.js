/* Student history import (phase 1) and staff verification of imported records. No browser persistence. */
'use strict';
window.createWorkspaceStudentImports = ({ node, request, task, openDrawer, can, notify, table, labels, jobs }) => {
    const text = key => labels[key] || key;
    const sentence = (key, data) => text(key).replace(/\{(\w+)\}/g, (_, field) => String(data[field] ?? ''));
    const icon = name => node('i', { class: `bi bi-${name}`, 'aria-hidden': 'true' });
    const button = (key, glyph, run, primary = false, name = null) => {
        const el = node('button', { type: 'button', class: `btn btn-sm btn-${primary ? 'primary' : 'outline-secondary'}`,
            ...(name ? { 'aria-label': name } : {}) }, icon(glyph), text(key));
        el.addEventListener('click', () => task(run, el));
        return el;
    };
    const reference = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    const unavailable = () => Object.assign(new Error(), { status: 403 });
    const live = body => window.privateWorkflowActive(body);
    const wrap = content => node('div', { class: 'table-responsive', tabindex: '0', role: 'region', 'aria-label': text('plan') }, content);
    const field = (key, control, help = null) => node('div', { class: 'mb-3' },
        node('label', { for: control.id, class: 'form-label' }, text(key)), control,
        ...(help ? [node('div', { class: 'form-text', id: `${control.id}-help` }, text(help))] : []));
    const required = ['external_id', 'given_name', 'family_name', 'email', 'program_code', 'start_term_code'];
    const optional = ['institutional_id', 'status', 'end_term_code'];

    function open() {
        if (!(can('sis:import:manage') && can('sis:person:manage') && can('sis:registration:manage'))) return;
        const body = openDrawer(text('title'), text('setup'));
        let csv = '', plan = [], page = 0, generation = 0;
        const choices = new Map();
        const source = node('input', { id: 'student-import-source', class: 'form-control', maxlength: '80', required: true,
            pattern: '[A-Za-z0-9._\\-]{1,80}', value: 'legacy-sis', 'aria-describedby': 'student-import-source-help' });
        const mode = node('select', { id: 'student-import-mode', class: 'form-select', 'aria-describedby': 'student-import-mode-help' },
            node('option', { value: 'add' }, text('mode_add')), node('option', { value: 'update' }, text('mode_update')));
        const file = node('input', { type: 'file', id: 'student-import-file', class: 'form-control', accept: '.csv,text/csv', required: true });
        const delimiter = node('select', { id: 'student-import-delimiter', class: 'form-select' },
            [',', ';', '\t'].map((value, i) => node('option', { value }, text(['comma', 'semicolon', 'tab'][i]))));
        const reason = node('textarea', { id: 'student-import-reason', class: 'form-control', maxlength: '500', rows: '3', required: true });
        const verifyAll = node('input', { type: 'checkbox', id: 'student-import-verify', class: 'form-check-input',
            'aria-describedby': 'student-import-verify-help' });
        const verifyBox = node('div', { class: 'form-check mb-3', hidden: !can('sis:student:read') },
            verifyAll, node('label', { for: 'student-import-verify', class: 'form-check-label' }, text('verify_all')),
            node('div', { class: 'form-text', id: 'student-import-verify-help' }, text('verify_all_help')));
        const setup = node('fieldset', { class: 'record-form-section' }, node('legend', {}, text('setup')),
            field('source', source, 'source_help'), field('mode', mode, 'mode_help'), field('file', file),
            field('delimiter', delimiter), field('reason', reason), verifyBox,
            node('a', { href: '/assets/examples/students.csv', download: '', class: 'btn btn-outline-secondary' }, icon('download'), text('sample')));
        const mapping = node('fieldset', { class: 'record-form-section', hidden: true }, node('legend', {}, text('map')));
        const summary = node('dl', { class: 'record-summary record-summary-paired', hidden: true });
        const planBox = node('div', { hidden: true });
        const status = node('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        const actions = node('div');
        const recovery = window.createPrivateDecisionControls({
            node, task, root: body, status,
            onDenied: () => { csv = ''; plan = []; file.value = ''; reason.value = ''; },
        });
        const invalidate = () => {
            if (recovery.pending) return;
            generation++; actions.replaceChildren(); planBox.hidden = true; summary.hidden = true; status.textContent = '';
        };
        const delimiterValue = () => delimiter.value;
        const read = button('inspect', 'table', async () => {
            if (!source.reportValidity() || !file.reportValidity() || !reason.reportValidity()) return;
            const selected = file.files[0];
            if (!selected || selected.size > 2097152) throw new Error(text('large'));
            invalidate();
            const turn = generation;
            const value = await selected.text();
            if (!live(body) || turn !== generation) return;
            const result = await request('/sis/imports/students/preview/', 'POST', { source: source.value, mode: mode.value,
                csv: value, delimiter: delimiterValue(), mapping: {}, reason: reason.value, choices: [] });
            if (!live(body) || turn !== generation) return;
            if (!Array.isArray(result?.headers)) throw unavailable();
            csv = value; choices.clear();
            mapping.replaceChildren(node('legend', {}, text('map')));
            for (const key of [...required, ...optional]) {
                const isRequired = required.includes(key);
                const select = node('select', { class: 'form-select', id: `student-import-${key}`, name: key, required: isRequired },
                    node('option', { value: '' }, text(isRequired ? 'choose' : 'not_in_file')),
                    result.headers.map((label, i) => node('option', { value: String(i) }, label)));
                const guess = result.headers.findIndex(label => label.toLowerCase().replace(/[^a-z]/g, '') === key.replace(/_/g, ''));
                if (guess >= 0) select.value = String(guess);
                select.addEventListener('change', invalidate);
                mapping.append(field(`field_${key}`, select));
            }
            mapping.hidden = false;
            mapping.append(button('review', 'list-check', review, true));
            mapping.querySelector('select').focus();
        }, true);
        function payload() {
            const fields = {};
            for (const select of mapping.querySelectorAll('select')) {
                if (select.value !== '') fields[select.name] = Number(select.value);
            }
            return { source: source.value, mode: mode.value, csv, mapping: fields, delimiter: delimiterValue(), reason: reason.value,
                verify: verifyAll.checked && mode.value === 'add',
                choices: [...choices].map(([external_id, choice]) => ({ external_id, ...choice })) };
        }
        async function review() {
            for (const select of mapping.querySelectorAll('select')) if (!select.reportValidity()) return;
            if (!reason.reportValidity() || !source.reportValidity()) return;
            invalidate();
            const turn = generation;
            const result = await request('/sis/imports/students/preview/', 'POST', payload());
            if (!live(body) || turn !== generation) return;
            if (!Array.isArray(result?.plan) || result.ready && (!reference(result.job_id) || result.target !== 'students'
                || typeof result.review_token !== 'string' || !result.review_token)) {
                throw unavailable();
            }
            plan = result.plan; page = 0;
            summary.replaceChildren(...['create', 'link', 'update', 'skip', 'omitted', 'conflict', 'invalid'].map(key =>
                node('div', {}, node('dt', {}, text(`action_${key}`)), node('dd', {}, String(result.summary?.[key] ?? 0)))));
            summary.hidden = false;
            status.textContent = result.ready ? text('server') : text('correct');
            render();
            if (result.ready) {
                const verify = packet => {
                    if (packet?.id !== result.job_id || packet.target !== 'students' || packet.total !== result.plan.length) {
                        throw unavailable();
                    }
                    if (!['queued', 'running', 'completed', 'needs_attention', 'cancelled'].includes(packet.state)) {
                        throw new Error(text('queue_unverified'));
                    }
                    return packet;
                };
                recovery.mount(actions, {
                    label: text('queue'),
                    revise: [source, mode, file, delimiter, reason, verifyAll, read, ...mapping.querySelectorAll('select, button'),
                        ...planBox.querySelectorAll('button')],
                    beforeConfirm: () => live(body) && generation === turn,
                    commit: () => recovery.guard(async () => verify(await request('/sis/imports/students/commit/', 'POST', {
                        review_token: result.review_token,
                    }))),
                    checkSaved: {
                        label: text('check_queue'), failed: text('queue_unverified'),
                        read: async () => verify(await request(`/sis/imports/jobs/${result.job_id}/`)),
                    },
                    saved: async job => {
                        if (!live(body)) return;
                        csv = ''; plan = []; file.value = ''; reason.value = ''; choices.clear();
                        if (['queued', 'running'].includes(job.state)) notify(text('queued_help'), { tone: 'info' });
                        await jobs.detail(job.id);
                    },
                });
            }
            status.focus();
        }
        function choose(row, choice) {
            if (choice) choices.set(row.external_id, choice); else choices.delete(row.external_id);
            return review();
        }
        function describe(row) {
            const cell = node('div', {}, node('strong', {}, text(`action_${row.action}`)), node('p', { class: 'mb-1' }, row.message));
            if (row.match) {
                cell.append(node('p', { class: 'form-text mb-1' }, sentence('existing_person', {
                    name: row.match.name, id: row.match.institutional_id })));
            }
            if (row.changes?.length || row.name) {
                const list = node('ul', { class: 'mb-1' });
                if (row.name) list.append(node('li', {}, sentence('change_line', { field: text('field_name'),
                    before: row.name.before.join(' '), after: row.name.after.join(' ') })));
                for (const change of row.changes || []) {
                    list.append(node('li', {}, sentence('change_line', { field: text(`fact_${change.field}`),
                        before: change.before ?? text('not_specified'), after: change.after ?? text('not_specified') })));
                }
                cell.append(node('p', { class: 'form-text mb-0' }, text('changes')), list);
            }
            return cell;
        }
        function controls(row) {
            const box = node('div', { class: 'd-flex flex-wrap gap-2' });
            const choice = choices.get(row.external_id);
            const label = `${row.row} ${row.external_id}`;
            if (choice) {
                box.append(button(choice.action === 'skip' ? 'include' : 'undo_link', 'arrow-counterclockwise',
                    () => choose(row, null), false, `${text(choice.action === 'skip' ? 'include' : 'undo_link')} ${label}`));
                return box;
            }
            if (row.match && row.action === 'conflict' && mode.value === 'add') {
                box.append(button('link', 'link-45deg', () => choose(row, { action: 'link', person_id: row.match.person_id }),
                    false, `${text('link')} ${label}`));
            }
            if (row.external_id && ['conflict', 'invalid', 'create', 'link', 'update'].includes(row.action)) {
                box.append(button('leave_out', 'dash-circle', () => choose(row, { action: 'skip' }), false, `${text('leave_out')} ${label}`));
            }
            return box;
        }
        function render() {
            planBox.hidden = false;
            const start = page * 25;
            const view = plan.slice(start, start + 25).map(row => {
                const values = row.values || {};
                return [String(row.row), row.external_id || text('missing'),
                    values.given_name ? `${values.given_name} ${values.family_name}` : '',
                    values.program_code ? `${values.program_code} · ${values.start_term_code} · ${text(`status_${values.status}`)}` : '',
                    describe(row), controls(row)];
            });
            const previous = button('previous', 'arrow-left', () => { page--; render(); });
            const next = button('next', 'arrow-right', () => { page++; render(); });
            previous.disabled = page === 0; next.disabled = start + 25 >= plan.length;
            planBox.replaceChildren(node('p', {}, sentence('count', { from: plan.length ? start + 1 : 0, to: Math.min(start + 25, plan.length), total: plan.length })),
                wrap(table([text('record'), text('field_external_id'), text('name'), text('program_term'), text('review_column'), text('actions')], view)),
                node('nav', { class: 'd-flex flex-wrap gap-2 my-3', 'aria-label': text('pages') }, previous, next));
        }
        verifyAll.addEventListener('change', invalidate);
        for (const control of [source, mode, file, delimiter, reason]) control.addEventListener('input', () => {
            invalidate(); choices.clear(); if (control !== reason) { csv = ''; mapping.hidden = true; }
        });
        body.append(node('p', {}, text('help')), setup, read, mapping, status, summary, planBox, actions);
    }

    async function review(state = 'unverified', job = null, after = null, previous = []) {
        if (!can('sis:student:read')) return;
        const body = openDrawer(text('review_title'));
        body.append(node('p', { role: 'status' }, text('loading')));
        let result;
        try {
            const query = new URLSearchParams({ state });
            if (job) query.set('job', job);
            if (after) query.set('after', after);
            result = await request(`/sis/imports/students/records/?${query}`);
            if (!live(body)) return;
            if (result?.state !== state || !Array.isArray(result.items) || result.items.length > 25
                || !result.items.every(item => reference(item?.id) && Number.isSafeInteger(item.version))) {
                throw unavailable();
            }
        } catch (error) {
            if (!live(body)) return;
            const message = node('p', { role: 'alert', tabindex: '-1' }, text([401, 403, 404].includes(error.status) ? 'review_denied' : 'review_failed'));
            body.replaceChildren(message);
            message.focus();
            return;
        }
        const reload = () => review(state, job, after, previous);
        const filter = node('select', { id: 'imported-students-state', class: 'form-select' },
            ['unverified', 'verified', 'rejected'].map(value => node('option', { value, ...(value === state ? { selected: true } : {}) }, text(`state_${value}`))));
        filter.addEventListener('change', () => review(filter.value, job));
        const status = node('p', { role: 'status', tabindex: '-1', class: 'form-text' });
        const decide = (item, kind) => {
            const reasonBox = node('textarea', { id: `imported-${kind}-${item.id}`, class: 'form-control', rows: '2', maxlength: '1000', required: true });
            const form = node('div', { class: 'border rounded p-2 mt-2' }, field(kind === 'verify' ? 'verify_reason' : 'reject_reason', reasonBox));
            const confirm = button(kind === 'verify' ? 'confirm_verify' : 'confirm_reject', kind === 'verify' ? 'check2-circle' : 'x-circle', async () => {
                if (!reasonBox.reportValidity()) return;
                const saved = await request(`/sis/imports/students/records/${encodeURIComponent(item.id)}/${kind}/`, 'POST', {
                    version: item.version, reason: reasonBox.value,
                });
                if (!live(body)) return;
                if (saved?.id !== item.id || saved.state !== (kind === 'verify' ? 'verified' : 'rejected')) throw unavailable();
                notify(text(kind === 'verify' ? 'verified_notice' : 'rejected_notice'), { tone: 'success' });
                await reload();
            }, true);
            form.append(confirm);
            return form;
        };
        const rows = result.items.map(item => {
            const actions = node('div', { class: 'd-flex flex-wrap gap-2' });
            const holder = node('div');
            const name = `${item.given_name} ${item.family_name}`;
            if (result.can_decide && item.state === 'unverified') {
                actions.append(button('verify', 'check2', () => { holder.replaceChildren(decide(item, 'verify')); holder.querySelector('textarea').focus(); }, false, `${text('verify')} ${name}`),
                    button('reject', 'x-lg', () => { holder.replaceChildren(decide(item, 'reject')); holder.querySelector('textarea').focus(); }, false, `${text('reject')} ${name}`));
            }
            if (!job) actions.append(button('this_import', 'funnel', () => review(state, item.job_id), false, `${text('this_import')} ${name}`));
            const person = node('div', {}, node('strong', {}, name), node('div', { class: 'form-text' }, item.institutional_id),
                ...(item.directory_restricted ? [node('span', { class: 'badge text-bg-secondary' }, text('restricted'))] : []));
            return [person, `${item.source} · ${item.external_id}`, `${item.program_code} · ${item.program_title}`,
                `${item.start_term_code}${item.end_term_code ? ' – ' + item.end_term_code : ''}`, text(`status_${item.status}`),
                node('div', {}, actions, holder)];
        });
        const paging = node('nav', { class: 'd-flex flex-wrap gap-2', 'aria-label': text('pages') });
        if (previous.length) paging.append(button('previous', 'arrow-left', () => { const stack = [...previous]; return review(state, job, stack.pop(), stack); }));
        if (result.next_after) paging.append(button('next', 'arrow-right', () => review(state, job, result.next_after, [...previous, after])));
        const parts = [node('p', {}, text('review_help')), field('state_filter', filter)];
        if (job) {
            parts.push(node('p', { class: 'form-text' }, sentence('job_filter', { count: result.job_unverified ?? 0 })),
                button('all_imports', 'x', () => review(state)));
            if (result.can_decide && state === 'unverified' && result.job_unverified > 0) {
                const expected = Math.min(result.job_unverified, 100);
                const reasonBox = node('textarea', { id: 'imported-bulk-reason', class: 'form-control', rows: '2', maxlength: '1000', required: true });
                parts.push(node('div', { class: 'record-form-section mt-3' }, node('h3', { class: 'h6' }, sentence('bulk_heading', { count: expected })),
                    node('p', { class: 'form-text' }, text('bulk_help')), field('verify_reason', reasonBox),
                    button('bulk_verify', 'check2-all', async () => {
                        if (!reasonBox.reportValidity()) return;
                        const saved = await request(`/sis/imports/students/jobs/${encodeURIComponent(job)}/verify/`, 'POST', {
                            expected, reason: reasonBox.value,
                        });
                        if (!live(body)) return;
                        if (saved?.job_id !== job) throw unavailable();
                        notify(sentence('bulk_notice', { count: expected }), { tone: 'success' });
                        await review(state, job);
                    }, true)));
            }
        }
        body.replaceChildren(...parts, status,
            result.items.length
                ? wrap(table([text('name'), text('field_external_id'), text('field_program_code'), text('terms'), text('field_status'), text('actions')], rows))
                : node('p', { class: 'mt-3' }, text('review_empty')),
            paging);
    }
    return { open, review };
};
