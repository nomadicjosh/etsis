/* Course history import (phase 2): past grades and transfer credit, then staff verification. No browser persistence. */
'use strict';
window.createWorkspaceCourseHistoryImports = ({ node, request, task, openDrawer, can, notify, table, labels, jobs }) => {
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
    const wrap = (content, label) => node('div', { class: 'table-responsive', tabindex: '0', role: 'region', 'aria-label': label }, content);
    const field = (key, control, help = null) => node('div', { class: 'mb-3' },
        node('label', { for: control.id, class: 'form-label' }, text(key)), control,
        ...(help ? [node('div', { class: 'form-text', id: `${control.id}-help` }, text(help))] : []));
    const credits = milli => Number.isSafeInteger(milli) ? (milli / 1000).toFixed(3).replace(/\.?0+$/, '') || '0' : '';
    const targets = ['course_history', 'transfer_history'];
    const canVerify = target => can('sis:gradebook:amend') && can('sis:student:read')
        && (target === 'course_history' || can('sis:transfer:manage'));

    function open() {
        if (!(can('sis:import:manage') && can('sis:student:read'))) return;
        const body = openDrawer(text('title'), text('setup'));
        let csv = '', plan = [], page = 0, generation = 0, fields = { required: [], optional: [] };
        const choices = new Set();
        const target = node('select', { id: 'history-import-target', class: 'form-select', 'aria-describedby': 'history-import-target-help' },
            targets.map(value => node('option', { value }, text(`target_${value}`))));
        const source = node('input', { id: 'history-import-source', class: 'form-control', maxlength: '80', required: true,
            pattern: '[A-Za-z0-9._\\-]{1,80}', value: 'legacy-sis', 'aria-describedby': 'history-import-source-help' });
        const mode = node('select', { id: 'history-import-mode', class: 'form-select', 'aria-describedby': 'history-import-mode-help' },
            node('option', { value: 'add' }, text('mode_add')), node('option', { value: 'update' }, text('mode_update')));
        const file = node('input', { type: 'file', id: 'history-import-file', class: 'form-control', accept: '.csv,text/csv', required: true });
        const delimiter = node('select', { id: 'history-import-delimiter', class: 'form-select' },
            [',', ';', '\t'].map((value, i) => node('option', { value }, text(['comma', 'semicolon', 'tab'][i]))));
        const reason = node('textarea', { id: 'history-import-reason', class: 'form-control', maxlength: '500', rows: '3', required: true });
        const verifyAll = node('input', { type: 'checkbox', id: 'history-import-verify', class: 'form-check-input',
            'aria-describedby': 'history-import-verify-help' });
        const verifyBox = node('div', { class: 'form-check mb-3' }, verifyAll,
            node('label', { for: 'history-import-verify', class: 'form-check-label' }, text('verify_all')),
            node('div', { class: 'form-text', id: 'history-import-verify-help' }, text('verify_all_help')));
        const syncVerify = () => {
            verifyBox.hidden = !canVerify(target.value) || mode.value !== 'add';
            if (verifyBox.hidden) verifyAll.checked = false;
        };
        syncVerify();
        const setup = node('fieldset', { class: 'record-form-section' }, node('legend', {}, text('setup')),
            field('target', target, 'target_help'), field('source', source, 'source_help'), field('mode', mode, 'mode_help'),
            field('file', file), field('delimiter', delimiter), field('reason', reason), verifyBox);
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
        const base = () => ({ target: target.value, source: source.value, mode: mode.value, delimiter: delimiter.value,
            reason: reason.value, verify: verifyAll.checked && mode.value === 'add' });
        const read = button('inspect', 'table', async () => {
            if (!source.reportValidity() || !file.reportValidity() || !reason.reportValidity()) return;
            const selected = file.files[0];
            if (!selected || selected.size > 2097152) throw new Error(text('large'));
            invalidate();
            const turn = generation;
            const value = await selected.text();
            if (!live(body) || turn !== generation) return;
            const result = await request('/sis/imports/history/preview/', 'POST', { ...base(), csv: value, mapping: {}, choices: [] });
            if (!live(body) || turn !== generation) return;
            if (!Array.isArray(result?.headers) || !Array.isArray(result.fields?.required)) throw unavailable();
            csv = value; choices.clear(); fields = result.fields;
            mapping.replaceChildren(node('legend', {}, text('map')));
            for (const key of [...fields.required, ...fields.optional]) {
                const isRequired = fields.required.includes(key);
                const select = node('select', { class: 'form-select', id: `history-import-${key}`, name: key, required: isRequired },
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
            const map = {};
            for (const select of mapping.querySelectorAll('select')) if (select.value !== '') map[select.name] = Number(select.value);
            return { ...base(), csv, mapping: map, choices: [...choices].map(external_id => ({ external_id, action: 'skip' })) };
        }
        async function review() {
            for (const select of mapping.querySelectorAll('select')) if (!select.reportValidity()) return;
            if (!reason.reportValidity() || !source.reportValidity()) return;
            invalidate();
            const turn = generation;
            const chosen = target.value;
            const result = await request('/sis/imports/history/preview/', 'POST', payload());
            if (!live(body) || turn !== generation) return;
            if (!Array.isArray(result?.plan) || result.ready && (!reference(result.job_id) || result.target !== chosen
                || typeof result.review_token !== 'string' || !result.review_token)) {
                throw unavailable();
            }
            plan = result.plan; page = 0;
            summary.replaceChildren(...['create', 'hold', 'update', 'skip', 'omitted', 'conflict', 'invalid'].map(key =>
                node('div', {}, node('dt', {}, text(`action_${key}`)), node('dd', {}, String(result.summary?.[key] ?? 0)))));
            summary.hidden = false;
            status.textContent = result.ready ? text(result.verify ? 'server_verify' : 'server') : text('resolve');
            render();
            if (result.ready) {
                const verify = packet => {
                    if (packet?.id !== result.job_id || packet.target !== chosen || packet.total !== result.plan.length) throw unavailable();
                    if (!['queued', 'running', 'completed', 'needs_attention', 'cancelled'].includes(packet.state)) {
                        throw new Error(text('queue_unverified'));
                    }
                    return packet;
                };
                recovery.mount(actions, {
                    label: text('queue'),
                    revise: [target, source, mode, file, delimiter, reason, verifyAll, read,
                        ...mapping.querySelectorAll('select, button'), ...planBox.querySelectorAll('button')],
                    beforeConfirm: () => live(body) && generation === turn,
                    commit: () => recovery.guard(async () => verify(await request('/sis/imports/history/commit/', 'POST', {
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
        function controls(row) {
            const box = node('div', { class: 'd-flex flex-wrap gap-2' });
            const label = `${row.row} ${row.external_id}`;
            if (choices.has(row.external_id)) {
                box.append(button('include', 'arrow-counterclockwise', () => { choices.delete(row.external_id); return review(); },
                    false, `${text('include')} ${label}`));
            } else if (row.external_id && ['conflict', 'invalid', 'create', 'update'].includes(row.action)) {
                box.append(button('leave_out', 'dash-circle', () => { choices.add(row.external_id); return review(); },
                    false, `${text('leave_out')} ${label}`));
            }
            return box;
        }
        function render() {
            planBox.hidden = false;
            const start = page * 25;
            const view = plan.slice(start, start + 25).map(row => {
                const values = row.values || {};
                const action = row.hold ? 'hold' : row.action;
                return [String(row.row), row.external_id || text('missing'),
                    [values.student_source_id || values.institutional_id, values.term_code, values.course_code].filter(Boolean).join(' · '),
                    values.grade ? `${values.grade} · ${credits(values.credits_milli)}` : '',
                    node('div', {}, node('strong', {}, text(`action_${action}`)), node('p', { class: 'mb-0' }, row.message)),
                    controls(row)];
            });
            const previous = button('previous', 'arrow-left', () => { page--; render(); });
            const next = button('next', 'arrow-right', () => { page++; render(); });
            previous.disabled = page === 0; next.disabled = start + 25 >= plan.length;
            planBox.replaceChildren(node('p', {}, sentence('count', { from: plan.length ? start + 1 : 0, to: Math.min(start + 25, plan.length), total: plan.length })),
                wrap(table([text('record'), text('field_external_id'), text('student_term_course'), text('grade_credits'), text('review_column'), text('actions')], view), text('plan')),
                node('nav', { class: 'd-flex flex-wrap gap-2 my-3', 'aria-label': text('pages') }, previous, next));
        }
        target.addEventListener('change', syncVerify);
        mode.addEventListener('change', syncVerify);
        verifyAll.addEventListener('change', invalidate);
        for (const control of [target, source, mode, file, delimiter, reason]) control.addEventListener('input', () => {
            invalidate(); choices.clear(); if (control !== reason) { csv = ''; mapping.hidden = true; }
        });
        body.append(node('p', {}, text('help')), setup, read, mapping, status, summary, planBox, actions);
    }

    const reasonField = id => node('textarea', { id, class: 'form-control', rows: '2', maxlength: '1000', required: true });
    const failed = (body, error) => {
        const message = node('p', { role: 'alert', tabindex: '-1' }, text([401, 403, 404].includes(error.status) ? 'review_denied' : 'review_failed'));
        body.replaceChildren(message);
        message.focus();
    };

    async function student(id, job = null) {
        const body = openDrawer(text('student_title'));
        body.append(node('p', { role: 'status' }, text('loading')));
        let result;
        try {
            result = await request(`/sis/imports/history/students/${encodeURIComponent(id)}/${job ? `?job=${encodeURIComponent(job)}` : ''}`);
            if (!live(body)) return;
            if (result?.student_id !== id || !Array.isArray(result.items)) throw unavailable();
        } catch (error) {
            if (live(body)) failed(body, error);
            return;
        }
        const rows = result.items.map(item => [`${item.term_code}`, `${item.course_code}${item.kind === 'transfer' ? ` · ${item.institution_name} ${item.external_course_code}` : ''}`,
            item.grade_code, credits(item.attempted_milli), item.grade_problem || credits(item.completed_milli)]);
        const parts = [node('p', {}, text('student_help')),
            node('dl', { class: 'record-summary record-summary-paired' },
                node('div', {}, node('dt', {}, text('rows_pending')), node('dd', {}, String(result.items.length))),
                node('div', {}, node('dt', {}, text('gpa_before')), node('dd', {}, result.gpa_before ?? text('none'))),
                node('div', {}, node('dt', {}, text('gpa_after')), node('dd', {}, result.gpa_after ?? text('none')))),
            node('p', { class: 'form-text' }, text('gpa_estimate')),
            result.items.length ? wrap(table([text('term'), text('course'), text('grade'), text('attempted'), text('earned')], rows), text('student_title'))
                : node('p', {}, text('review_empty'))];
        const transfer = result.items.some(item => item.kind === 'transfer');
        if (result.items.length && result.can_verify && (!transfer || result.can_verify_transfer)) {
            const box = reasonField('history-student-reason');
            parts.push(node('div', { class: 'record-form-section mt-3' }, node('h3', { class: 'h6' }, sentence('student_verify_heading', { count: result.items.length })),
                field('verify_reason', box), button('confirm_verify', 'check2-all', async () => {
                    if (!box.reportValidity()) return;
                    const saved = await request(`/sis/imports/history/students/${encodeURIComponent(id)}/verify/`, 'POST', {
                        expected: result.items.length, reason: box.value, ...(job ? { job } : {}),
                    });
                    if (!live(body)) return;
                    if (saved?.student_id !== id) throw unavailable();
                    notify(sentence('verified_notice', { count: result.items.length }), { tone: 'success' });
                    await student(id, job);
                }, true)));
        }
        body.replaceChildren(...parts);
    }

    async function correct(item) {
        const body = openDrawer(text('correct_title'));
        let view;
        try {
            view = await request(`/sis/imports/history/records/${encodeURIComponent(item.id)}/coursework/`);
            if (!live(body)) return;
            if (view?.id !== item.id || !Number.isSafeInteger(view.version)) throw unavailable();
        } catch (error) {
            if (live(body)) failed(body, error);
            return;
        }
        const grade = node('input', { id: 'history-correct-grade', class: 'form-control', maxlength: '40', required: true, value: view.grade_code ?? '' });
        const attempted = node('input', { id: 'history-correct-credits', class: 'form-control', type: 'number', min: '0', max: '999.999',
            step: '0.001', required: true, value: credits(view.attempted_milli) });
        const box = reasonField('history-correct-reason');
        body.replaceChildren(node('p', {}, sentence('correct_help', { course: view.course_code,
            grade: view.original_grade_code ?? '', credits: credits(view.original_attempted_milli) })),
        field('grade', grade), field('attempted', attempted), field('correct_reason', box),
        button('confirm_correct', 'check2', async () => {
            if (!grade.reportValidity() || !attempted.reportValidity() || !box.reportValidity()) return;
            const saved = await request(`/sis/imports/history/records/${encodeURIComponent(item.id)}/correct/`, 'POST', {
                version: view.version, grade: grade.value, attempted_milli: Math.round(Number(attempted.value) * 1000), reason: box.value,
            });
            if (!live(body)) return;
            if (saved?.id !== item.id || saved.version !== view.version + 1) throw unavailable();
            notify(text('corrected_notice'), { tone: 'success' });
            await correct(item);
        }, true));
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
            result = await request(`/sis/imports/history/records/?${query}`);
            if (!live(body)) return;
            if (result?.state !== state || !Array.isArray(result.items) || result.items.length > 25
                || !result.items.every(item => reference(item?.id) && Number.isSafeInteger(item.version))) {
                throw unavailable();
            }
        } catch (error) {
            if (live(body)) failed(body, error);
            return;
        }
        const filter = node('select', { id: 'imported-history-state', class: 'form-select' },
            ['unverified', 'verified', 'rejected'].map(value => node('option', { value, ...(value === state ? { selected: true } : {}) }, text(`state_${value}`))));
        filter.addEventListener('change', () => review(filter.value, job));
        const rejectForm = item => {
            const box = reasonField(`history-reject-${item.id}`);
            return node('div', { class: 'border rounded p-2 mt-2' }, field('reject_reason', box),
                button('confirm_reject', 'x-circle', async () => {
                    if (!box.reportValidity()) return;
                    await request(`/sis/imports/history/records/${encodeURIComponent(item.id)}/reject/`, 'POST', {
                        version: item.version, reason: box.value,
                    });
                    if (!live(body)) return;
                    notify(text('rejected_notice'), { tone: 'success' });
                    await review(state, job, after, previous);
                }, true));
        };
        const rows = result.items.map(item => {
            const actions = node('div', { class: 'd-flex flex-wrap gap-2' });
            const holder = node('div');
            const person = `${item.given_name} ${item.family_name}`;
            const name = `${person} ${item.course_code} ${item.term_code}`;
            if (item.state === 'unverified') {
                actions.append(button('open_student', 'person-check', () => student(item.student_id, job), false, `${text('open_student')} ${name}`));
                if (result.can_verify) {
                    actions.append(button('reject', 'x-lg', () => { holder.replaceChildren(rejectForm(item)); holder.querySelector('textarea').focus(); },
                        false, `${text('reject')} ${name}`));
                }
            }
            if (item.state === 'verified' && item.kind === 'course' && can('sis:gradebook:amend') && can('sis:gradebook:closed')) {
                actions.append(button('correct', 'pencil', () => correct(item), false, `${text('correct')} ${name}`));
            }
            if (!job) actions.append(button('this_import', 'funnel', () => review(state, item.job_id), false, `${text('this_import')} ${name}`));
            return [node('div', {}, node('strong', {}, person), node('div', { class: 'form-text' }, item.institutional_id)),
                `${text(`kind_${item.kind}`)} · ${item.source} · ${item.external_id}`,
                `${item.term_code} · ${item.course_code}${item.kind === 'transfer' ? ` (${item.institution_name} ${item.external_course_code})` : ''}`,
                `${item.grade_code} · ${credits(item.attempted_milli)}`, node('div', {}, actions, holder)];
        });
        const paging = node('nav', { class: 'd-flex flex-wrap gap-2', 'aria-label': text('pages') });
        if (previous.length) paging.append(button('previous', 'arrow-left', () => { const stack = [...previous]; return review(state, job, stack.pop(), stack); }));
        if (result.next_after) paging.append(button('next', 'arrow-right', () => review(state, job, result.next_after, [...previous, after])));
        const parts = [node('p', {}, text('review_help')), field('state_filter', filter)];
        if (job) {
            parts.push(node('p', { class: 'form-text' }, sentence('job_filter', { count: result.job_students ?? 0 })),
                button('all_imports', 'x', () => review(state)));
            if (result.can_verify && state === 'unverified' && result.job_students > 0) {
                const expected = Math.min(result.job_students, 100);
                const box = reasonField('history-bulk-reason');
                parts.push(node('div', { class: 'record-form-section mt-3' }, node('h3', { class: 'h6' }, sentence('bulk_heading', { count: expected })),
                    node('p', { class: 'form-text' }, text('bulk_help')), field('verify_reason', box),
                    button('bulk_verify', 'check2-all', async () => {
                        if (!box.reportValidity()) return;
                        const saved = await request(`/sis/imports/history/jobs/${encodeURIComponent(job)}/verify/`, 'POST', {
                            expected, reason: box.value,
                        });
                        if (!live(body)) return;
                        if (saved?.job_id !== job) throw unavailable();
                        notify(sentence('bulk_notice', { count: expected }), { tone: 'success' });
                        await review(state, job);
                    }, true)));
            }
        }
        body.replaceChildren(...parts,
            result.items.length
                ? wrap(table([text('name'), text('source_row'), text('term_course'), text('grade_credits'), text('actions')], rows), text('review_title'))
                : node('p', { class: 'mt-3' }, text('review_empty')),
            paging);
    }
    return { open, review, student };
};
