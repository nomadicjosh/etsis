/* Reviewed LMS observations; drafts and encrypted review proofs remain in page memory. */
window.createMoodleGradeImports = function (ui) {
    'use strict';
    const { node, request, task, openDrawer, buildForm, formData, notify, active, bindPrivacy, labels: l } = ui;
    const base = section => `/sis/moodle/grade-imports/${encodeURIComponent(section)}/`;
    const button = (label, action, glyph = 'arrow-right', primary = false) => node('button', {
        type: 'button', class: `btn ${primary ? 'btn-primary' : 'btn-outline-secondary'} text-start`,
        onclick: event => task(action, event.currentTarget),
    }, node('i', { class: `bi bi-${glyph} me-2`, 'aria-hidden': 'true' }), label);
    const drawer = title => openDrawer(title, '', { skipPrivacy: true });
    const reference = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    function deny(host) {
        ui.clearPrivacy(host);
        const status = node('p', { class: 'alert alert-warning', role: 'alert', tabindex: '-1' }, ui.privacyLabels.unavailable);
        host.replaceChildren(status);
        status.focus();
    }
    function validRecord(host, record, section, candidate, student = null) {
        if (record?.id === candidate && record.section_id === section
            && reference(record.student_id) && (!student || record.student_id === student)) return true;
        deny(host);
        return false;
    }
    function validPage(page, section, after, seen = new Set()) {
        return page?.section_id === section && page.after === after && Array.isArray(page.items) && page.items.length <= 10
            && page.items.every((item, index) => reference(item?.id) && reference(item.student_id) && item.section_id === section
                && !seen.has(item.id) && (index > 0 ? item.id > page.items[index - 1].id : !after || item.id > after))
            && (page.next_after === null || (page.items.length === 10 && page.next_after === page.items.at(-1).id));
    }
    function returns(host, back, parent = null) {
        host.append(button(l.back_record, back, 'arrow-left'));
        if (parent) host.append(node('section', { class: 'mt-3', 'aria-label': l.back_results },
            button(l.back_results, parent, 'arrow-left')));
    }
    function card(title, values) {
        const body = node('dl', { class: 'row g-2 mb-0' });
        for (const [label, value] of values) body.append(node('dt', { class: 'col-12 col-sm-5' }, label),
            node('dd', { class: 'col-12 col-sm-7 text-break mb-0' }, String(value ?? l.none)));
        return node('section', { class: 'bg-white border rounded-3 p-3 my-3 text-start' },
            node('h3', { class: 'h6 mb-3' }, title), body);
    }
    function evidence(record) {
        const grade = record.grade;
        return card(l.source, [[l.student, record.identity.name], [l.institutional_id, record.identity.institutional_id],
            [l.total, grade?.state === 'available' ? grade.grade : grade ? l[grade.state] : l.source_unavailable],
            [l.scale, grade?.state === 'available' ? `${grade.minimum} – ${grade.maximum}` : grade ? l[grade.state] : l.source_unavailable],
            [l.observed, new Date(record.observed_at).toLocaleString()]]);
    }
    function receiptFinder(host, section, back) {
        return window.privateReceiptFinder({
            node, task, body: host, labels: l, paired: true,
            read: async value => {
                const [candidate, operation] = value.split('/');
                if (!reference(candidate) || !reference(operation)) throw new Error(l.receipt_missing);
                const result = await request(base(section) + `${candidate}/receipt/find/`, 'POST', { operation_id: operation });
                if (result?.section_id !== section || result.candidate_id !== candidate || result.operation_id !== operation
                    || !reference(result.student_id) || !['accepted', 'requested', 'dismissed'].includes(result.state)
                    || !Number.isFinite(Date.parse(result.decided_at))) throw Object.assign(new Error(), { status: 403 });
                return result;
            },
            render: saved => [
                node('h3', { class: 'h6' }, l.receipt_title),
                node('p', {}, l[saved.state] + ' · ' + new Date(saved.decided_at).toLocaleString()),
                button(l.record, () => detail(section, saved.candidate_id, back, {}, saved.student_id, null, saved.operation_id), 'journal-check'),
            ],
            denied: () => deny(host),
        });
    }
    async function open(section, back) {
        const host = drawer(l.title); returns(host, back);
        host.append(node('p', { class: 'text-secondary mt-3' }, l.help));
        const data = await request(base(section) + 'page/', 'POST', {}); if (!active(host)) return;
        if (!validPage(data, section, null)) return deny(host);
        host.append(node('h3', { class: 'h5 mt-3 text-break' }, `${data.section.code} · ${data.section.title}`));
        host.append(receiptFinder(host, section, back));
        if (data.job) host.append(card(l.state, [[l.state, l[data.job.state]], [l.processed, data.job.processed], [l.ready, data.job.ready]]));
        if (data.job?.issue !== 'none' && data.job) host.append(node('p', { role: 'status' }, l.issue));
        const controls = node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, button(l.refresh, () => open(section, back), 'arrow-clockwise'));
        host.append(controls);
        if (['queued', 'running'].includes(data.job?.state)) {
            controls.append(button(l.cancel, async () => { await request(base(section) + 'cancel/', 'POST', { revision: data.revision });
                if (active(host)) await open(section, back); }, 'stop-circle'));
        } else if (data.enabled) {
            const fields = [['reason', l.reason, 'textarea']];
            const form = await buildForm(fields, {}); if (!active(host)) return;
            form.elements.reason.required = true; form.elements.reason.maxLength = 1000;
            const submit = node('button', { class: 'btn btn-primary mt-3', type: 'submit' },
                node('i', { class: 'bi bi-cloud-download me-2', 'aria-hidden': 'true' }), l.queue);
            form.append(node('p', { class: 'form-text' }, l.queue_help), submit); host.append(form);
            form.addEventListener('submit', event => { event.preventDefault(); task(async () => {
                if (!form.reportValidity()) return;
                await request(base(section) + 'request/', 'POST', { ...formData(form, fields), revision: data.revision, request_id: data.request_id });
                notify(l.queued); if (active(host)) await open(section, back);
            }, submit); });
        } else host.append(node('p', { role: 'status', class: 'alert alert-info' }, l.disabled));
        const list = node('div', { class: 'mt-4' });
        const checks = window.createStudentPrivacyChecks(ui, host, () => active(host) && !more.disabled);
        if (checks) host.append(checks.panel);
        const status = node('p', { role: 'status', class: 'form-text', tabindex: '-1' });
        host.append(list, status);
        const seen = new Set();
        const more = button(l.more, async () => {
            checks?.clear();
            status.textContent = '';
            const cursor = after;
            try {
                const next = await request(base(section) + 'page/', 'POST', { after: cursor });
                if (!active(host)) return;
                if (!validPage(next, section, cursor, seen)) return deny(host);
                append(next.items);
                after = next.next_after;
                more.hidden = !after;
                if (!after) list.lastElementChild?.querySelector('button:last-child')?.focus();
            } catch (error) {
                if (!active(host)) return;
                if ([401, 403, 404].includes(error.status)) return deny(host);
                status.textContent = l.page_retry;
                status.focus();
            }
        }, 'chevron-down');
        let after = data.next_after;
        function append(items) {
            for (const item of items) {
                seen.add(item.id);
                const entry = card(item.identity.name, [[l.institutional_id, item.identity.institutional_id],
                    [l.state, l[item.state]], [l.total, item.grade?.state === 'available' ? item.grade.grade : l[item.grade?.state] ?? l.source_unavailable]]);
                if (checks && reference(item.student_id)) entry.append(checks.button(item.student_id, item.identity.name));
                entry.append(button(l.record, () => detail(section, item.id, back, {}, item.student_id), 'journal-check'));
                list.append(entry);
            }
        }
        if (!data.items.length) list.append(node('p', { role: 'status' }, l.empty));
        append(data.items); more.hidden = !after; host.append(more);
    }
    async function detail(section, candidate, back, draft = {}, student = null, current = null, expectedOperation = null) {
        const host = drawer(l.title); returns(host, back, () => open(section, back));
        const record = current ?? await request(base(section) + `${candidate}/${draft.assignment_id ? '?assignment_id=' + encodeURIComponent(draft.assignment_id) : ''}`);
        if (!active(host) || !validRecord(host, record, section, candidate, student)) return;
        if (expectedOperation !== null && record.decision_operation_id !== expectedOperation) {
            host.append(node('p', { class: 'alert alert-warning', role: 'alert' }, l.receipt_missing));
            return;
        }
        bindPrivacy(host, record.student_id);
        host.append(evidence(record), node('p', { class: 'fw-semibold', role: 'status' }, l[record.state]));
        if (record.disposition) host.append(card(l.state, [[l.reason, record.disposition.reason],
            [l.recorded, new Date(record.disposition.decided_at).toLocaleString()]]));
        if (record.stale) host.append(node('p', { class: 'alert alert-warning' }, l.stale));
        if (record.grade_change_request_id) host.append(button(l.open_correction,
            () => ui.openGradeChange(record.grade_change_request_id, () => detail(section, candidate, back, {}, record.student_id)), 'clipboard-check'));
        if (!['pending', 'unavailable'].includes(record.state)) return;
        const choices = record.choices;
        const fields = [];
        if (choices?.pursuits?.length) fields.push(['assignment_id', l.pursuit, 'choice', choices.pursuits.map(p => ({ value: p.id, label: `${p.program_code || p.code} · ${p.program_title || p.title}` }))]);
        if (choices) fields.push(['grade_id', l.grade, 'choice', choices.items.map(g => ({ value: g.id, label: g.code }))], ['effective_on', l.effective, 'date']);
        fields.push(['reason', l.reason, 'textarea']);
        const form = await buildForm(fields, { effective_on: choices?.effective_on_default, ...draft }); if (!active(host)) return;
        form.elements.reason.required = true; form.elements.reason.maxLength = 1000;
        if (form.elements.assignment_id) form.elements.assignment_id.required = !!choices.needs_assignment;
        form.elements.assignment_id?.addEventListener('change', () => task(() => detail(section, candidate, back, formData(form, fields), record.student_id)));
        host.append(node('p', { class: 'form-text' }, l.review_help), form);
        if (choices) host.append(card(l.before, [[l.before, choices.current_grade_code || l.none]]));
        const actions = node('div', { class: 'd-flex flex-wrap gap-2 mt-3' }); form.append(actions);
        if (choices?.items?.length) actions.append(button(l.accept, () => review('accept'), 'journal-check', true));
        actions.append(button(l.dismiss, () => review('dismiss'), 'x-circle'));
        const reviewStatus = node('p', { role: 'status', class: 'form-text' });
        form.append(reviewStatus);
        let reviewEpoch = 0;
        async function review(action) {
            if (form.elements.grade_id) form.elements.grade_id.required = action === 'accept';
            if (!form.reportValidity()) return;
            const draft = formData(form, fields);
            const turn = ++reviewEpoch;
            reviewStatus.textContent = '';
            const value = await request(base(section) + `${candidate}/review/`, 'POST', { ...draft, action, revision: record.revision });
            if (!active(host) || !form.isConnected || turn !== reviewEpoch) return;
            if (JSON.stringify(draft) !== JSON.stringify(formData(form, fields))) {
                reviewStatus.textContent = l.review_changed;
                return;
            }
            const proposed = value?.grade_review;
            const reason = draft.reason.replace(/^[ \t\r\n\0\v]+|[ \t\r\n\0\v]+$/g, '');
            if (value?.action !== action || value.reason !== reason || !reference(value.operation_id)
                || typeof value.review_token !== 'string' || !value.review_token
                || (action === 'accept') !== Boolean(proposed)
                || (proposed && (proposed.student_id !== record.student_id || proposed.section_id !== section
                    || proposed.operation_id !== value.operation_id || proposed.grade?.id !== draft.grade_id
                    || typeof proposed.requires_approval !== 'boolean'
                    || typeof proposed.effective_at !== 'string' || !Number.isFinite(Date.parse(proposed.effective_at))
                    || (draft.effective_on && proposed.effective_at.slice(0, 10) !== draft.effective_on)
                    || (draft.assignment_id && proposed.assignment_id !== draft.assignment_id)))) {
                reviewStatus.textContent = l.review_changed;
                return;
            }
            const confirm = drawer(l.review); returns(confirm, back);
            if (!validRecord(confirm, value?.record, section, candidate, record.student_id)) return;
            if (value.record.revision !== record.revision) {
                confirm.append(node('p', { class: 'alert alert-warning', role: 'status' }, l.review_changed));
                return;
            }
            bindPrivacy(confirm, record.student_id);
            confirm.append(button(l.revise, () => detail(section, candidate, back, draft, record.student_id), 'arrow-left'), evidence(value.record),
                node('p', { class: 'mt-3' }, value.reason), node('p', { class: 'text-break' },
                    l.receipt_reference + ' ', node('code', {}, candidate + '/' + value.operation_id)));
            if (value.grade_review) {
                confirm.append(card(l.after, [[l.grade, value.grade_review.grade.code], [l.effective, value.grade_review.effective_at]]));
                if (value.grade_review.requires_approval) confirm.append(node('p', { class: 'alert alert-info' }, l.approval));
            } else confirm.append(node('p', {}, l.dismissed));
            const status = node('p', { role: 'status', tabindex: '-1' });
            const recovery = window.createPrivateDecisionControls({ node, task, root: confirm, status,
                onDenied: () => {
                    ui.clearPrivacy(confirm);
                    confirm.removeAttribute('data-private-confirmation-pending');
                },
            });
            recovery.protect(undefined, { navigation: true });
            const expectedState = action === 'dismiss' ? 'dismissed'
                : value.grade_review.requires_approval ? 'requested' : 'accepted';
            let accepted = false;
            const resolve = check => recovery.guard(async () => {
                confirm.setAttribute('data-private-confirmation-pending', '');
                try {
                    if (!accepted) {
                        const saved = await request(base(section) + `${candidate}/${check ? 'receipt' : 'confirm'}/`, 'POST',
                            { review_token: value.review_token });
                        if (!active(confirm)) return null;
                        if (saved?.candidate_id !== candidate || saved.operation_id !== value.operation_id
                            || saved.state !== expectedState) throw new Error(l.receipt_missing);
                        accepted = true;
                    }
                    let latest;
                    try {
                        latest = await request(base(section) + `${candidate}/`);
                    } catch (error) {
                        if (![401, 403, 404].includes(error.status)) error.status = 503;
                        throw error;
                    }
                    if (latest?.id !== candidate || latest.student_id !== record.student_id || latest.section_id !== section) {
                        throw Object.assign(new Error(), { status: 403 });
                    }
                    if (latest.state !== expectedState || latest.decision_operation_id !== value.operation_id
                        || latest.revision !== record.revision + 1) throw new Error(l.receipt_missing);
                    return latest;
                } catch (error) {
                    if (!check && [400, 401, 403, 404, 409, 410, 422].includes(error.status)) {
                        confirm.removeAttribute('data-private-confirmation-pending');
                    }
                    throw error;
                }
            });
            recovery.mount(confirm, {
                label: l.confirm,
                revise: [...confirm.querySelectorAll('button')],
                commit: () => resolve(false),
                checkSaved: { label: l.receipt_check, failed: l.receipt_missing, available: () => !accepted, read: () => resolve(true) },
                readRecovery: () => accepted ? { label: l.receipt_reload, message: l.receipt_saved } : null,
                saved: latest => {
                    confirm.removeAttribute('data-private-confirmation-pending');
                    if (!latest || !active(confirm)) return;
                    notify(l.saved);
                    return detail(section, candidate, back, {}, record.student_id, latest);
                },
            });
        }
    }
    return { open, detail };
};
