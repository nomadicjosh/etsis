window.createSapAppeals = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui, base = `${ui.staff ? '/sis' : '/portal/api'}/sap-outcomes/`;
    let serial = 0;
    const text = s => node('p', { class: 'mb-2 text-break', style: 'white-space: pre-wrap' }, String(s));
    const card = (title, ...items) => node('section', { class: 'card card-body bg-white border mb-3 text-break' }, node('h3', { class: 'h6' }, title), ...items);
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: e => task(run, e.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const allowed = p => ui.staff && ui.can(p);
    async function call(body, path, data, other = false) {
        try { return await request(other ? path : base + path, data ? 'POST' : 'GET', data); }
        catch (e) {
            if ([401, 403, 404].includes(e.status) && body.isConnected) body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'status' }, L.denied_access));
            throw e;
        }
    }
    function field(form, label, value = '', type = 'text', required = true) {
        const id = `sap-appeal-${++serial}`, c = node(type === 'textarea' ? 'textarea' : 'input', { id, class: 'form-control', required,
            ...(type === 'textarea' ? { rows: 4, maxLength: 2000 } : { type, maxLength: 100 }), value });
        form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), c)); return c;
    }
    function select(form, label, options, value = '') {
        const id = `sap-appeal-${++serial}`, c = node('select', { id, class: 'form-select', required: true }, node('option', { value: '' }, L.choose),
            ...options.map(o => node('option', { value: o.value }, o.label)));
        c.value = value; form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), c)); return c;
    }
    function check(form, label, required = false) {
        const id = `sap-appeal-${++serial}`, c = node('input', { id, type: 'checkbox', class: 'form-check-input', required });
        form.append(node('div', { class: 'form-check mb-3' }, c, node('label', { for: id, class: 'form-check-label' }, label))); return c;
    }
    function plan(p) { return card(L.title, text(p.terms), text(`${L.finish_on}: ${p.finish_on}`), text(`${L.finish_kind}: ${L[p.finish_kind]}`)); }
    function locked(r) {
        return ['pending', 'offered'].includes(r.summary.appeal?.status) || r.summary.plan?.status === 'active';
    }
    function mount(r, student, back) {
        const body = node('div'), a = r.summary.appeal, p = r.summary.plan, options = r.summary.appeal_options;
        if (a) {
            const info = card(L.title, text(L[a.status]), text(`${L.submitted_on}: ${a.submitted_on}`));
            if (a.why_failed) info.append(node('details', {}, node('summary', {}, L.why), text(a.why_failed), node('h4', { class: 'h6 mt-3' }, L.changed), text(a.what_changed)));
            else if (ui.staff) info.append(text(L.private_review));
            body.append(info);
        }
        if (p) body.append(plan(p), text(L[p.status]));
        if (a?.status === 'offered') body.append(plan(a.offer.plan), text(a.offer.message));
        const actions = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }); body.append(actions);
        if (!ui.staff && r.summary.outcome !== 'voided') {
            if (options?.enabled && r.summary.source_current && !r.summary.period_elapsed && !['pending', 'offered'].includes(a?.status)) {
                if (r.summary.outcome === 'ineligible' && p?.status !== 'active') actions.append(button(L.submit, () => form(student, r, back, 'appeal_submitted'), 'send'));
                if (p?.status === 'active') actions.append(button(L.amend, () => form(student, r, back, 'appeal_submitted', { purpose: 'plan_change' }), 'pencil-square'));
            }
            if (a?.status === 'pending') actions.append(button(L.withdraw, () => form(student, r, back, 'appeal_withdrawn'), 'x-circle'));
            if (a?.status === 'offered') {
                if (r.summary.source_current && !r.summary.period_elapsed) actions.append(button(L.agree, () => form(student, r, back, 'plan_agreed', { accept: true }), 'check2-circle'));
                actions.append(button(L.decline, () => form(student, r, back, 'plan_agreed', { accept: false }), 'x-circle'));
            }
        }
        if (allowed('sis:aid:sap:appeal') && a && r.summary.outcome !== 'voided') {
            if (a.status === 'pending' && r.summary.source_current) actions.append(button(L.review, () => form(student, r, back, 'appeal_decided'), 'clipboard-check'));
            if (a.status !== 'voided') actions.append(button(L.void, () => form(student, r, back, 'appeal_voided'), 'x-circle'));
            if (p?.status === 'active' && p.id !== a.id) actions.append(button(L.void_plan, () => form(student, r, back, 'appeal_voided', { appeal_id: p.id }), 'x-circle'));
        }
        if (allowed('sis:aid:sap:decide') && p?.status === 'active' && !['pending', 'offered'].includes(a?.status)) {
            actions.append(button(L.monitor, () => form(student, r, back, 'plan_reviewed'), 'clipboard-data'));
        }
        return body;
    }
    function actionDetails(a) {
        const info = card(L[a.kind], text(a.occurred_on));
        if (a.why_failed) info.append(text(a.why_failed), text(a.what_changed));
        if (a.message) info.append(text(a.message));
        if (a.kind === 'appeal_decided') info.append(text(a.approved ? L.approved : L.denied));
        if (a.plan) info.append(plan(a.plan));
        if (a.kind === 'plan_agreed') info.append(text(a.accept ? L.agree : L.decline));
        if (a.kind === 'plan_reviewed') info.append(text(`${L.period}: ${a.decision?.period.code || a.period.code}`));
        return info;
    }
    async function form(student, old, back, kind, preset = {}) {
        const a = old.summary.appeal, p = old.summary.plan;
        const body = ui.open(L[kind]); body.append(button(L.back, back, 'arrow-left'));
        const f = node('form', { class: 'card card-body bg-white border', autocomplete: 'off' });
        let why, changed, approve, recovery, feasible, terms, finish, goal, message, reference, date, assessment, period, complete, conditions, coverage;
        if (kind === 'appeal_submitted') {
            f.append(text(L.privacy)); why = field(f, L.why, '', 'textarea'); changed = field(f, L.changed, '', 'textarea');
        } else if (kind === 'appeal_withdrawn') f.append(text(L.withdraw_help));
        else if (kind === 'plan_agreed') f.append(plan(a.offer.plan), text(a.offer.message), text(L.accept_help), text(preset.accept ? L.agree : L.decline));
        else {
            if (kind === 'appeal_decided') {
                if (a.why_failed) f.append(card(L.why, text(a.why_failed), text(a.what_changed)));
                approve = check(f, L.approved_label);
                recovery = select(f, L.recovery, ['one_period', 'academic_plan'].map(value => ({ value, label: L[value] })), 'one_period');
                feasible = check(f, L.feasible);
                terms = field(f, L.terms, '', 'textarea'); finish = field(f, L.finish_on, '', 'date');
                goal = select(f, L.finish_kind, ['standards', 'program_completion'].map(value => ({ value, label: L[value] })), 'standards');
                function sync() {
                    recovery.disabled = !approve.checked; recovery.parentElement.hidden = !approve.checked; feasible.disabled = !approve.checked; feasible.parentElement.hidden = !approve.checked; feasible.required = approve.checked;
                    for (const c of [terms, finish, goal]) { c.disabled = !approve.checked || recovery.value !== 'academic_plan'; c.required = !c.disabled; c.parentElement.hidden = c.disabled; }
                }
                approve.addEventListener('change', sync); recovery.addEventListener('change', sync); sync();
            } else if (kind === 'plan_reviewed') {
                f.append(plan(p)); assessment = select(f, L.assessment, []);
                async function sources(after = null) {
                    const result = await call(body, `/sis/sap-assessments/?student_id=${encodeURIComponent(student)}${after ? `&after=${encodeURIComponent(after)}` : ''}`, undefined, true);
                    if (!body.isConnected) return;
                    for (const item of result.items) if (!item.definition.voided && item.definition.term.id === old.summary.period.id && item.definition.pursuit_id === old.state.decision.pursuit_id) assessment.append(
                        node('option', { value: item.id }, `${item.definition.term.code} · ${item.definition.name} · ${item.version}`));
                    if (result.next_after) { const more = button(L.next, async () => { await sources(result.next_after); more.remove(); }); f.append(more); }
                }
                await sources(); period = select(f, L.period, []);
                async function periods(after = null) {
                    const result = await call(body, `/sis/sap-assessments/choices/?kind=terms${after ? `&after=${encodeURIComponent(after)}` : ''}`, undefined, true);
                    if (!body.isConnected) return;
                    for (const t of result.items) period.append(node('option', { value: t.id }, t.code));
                    if (result.next_after) { const more = button(L.next, async () => { await periods(result.next_after); more.remove(); }); f.append(more); }
                }
                await periods(); complete = check(f, L.complete); conditions = check(f, L.conditions); coverage = check(f, L.coverage, true);
                complete.addEventListener('change', () => { period.disabled = complete.checked; period.required = !complete.checked; conditions.required = complete.checked; });
            } else f.append(text(L.void_help));
            date = field(f, L.date, old.today, 'date'); date.max = old.today;
            if (kind !== 'appeal_voided') reference = field(f, L.reference);
            message = field(f, L.message, '', 'textarea');
        }
        const reason = ui.staff ? field(f, L.reason, '', 'textarea') : null;
        if (reason) reason.maxLength = 1000;
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review_action), review = node('div', { 'aria-live': 'polite' });
        f.append(submit); let generation = 0;
        const invalidate = () => { ++generation; review.replaceChildren(); }; f.addEventListener('input', invalidate); f.addEventListener('change', invalidate);
        function values() {
            let d = { kind, appeal_id: preset.appeal_id || a?.id };
            if (kind === 'appeal_submitted') d = { kind, notice_id: old.summary.notice_id, purpose: preset.purpose || 'reconsideration', why_failed: why.value, what_changed: changed.value };
            else if (kind === 'appeal_withdrawn' || kind === 'plan_agreed') Object.assign(d, { notice_id: old.summary.notice_id, ...(kind === 'plan_agreed' ? { accept: preset.accept } : {}) });
            else {
                Object.assign(d, { occurred_on: date.value, message: message.value });
                if (reference) d.reference = reference.value;
                if (kind === 'appeal_decided') Object.assign(d, { approved: approve.checked, recovery: approve.checked ? recovery.value : null,
                    feasible: approve.checked && feasible.checked, ...(approve.checked && recovery.value === 'academic_plan' ? { plan_terms: terms.value, finish_on: finish.value, finish_kind: goal.value } : {}) });
                if (kind === 'plan_reviewed') Object.assign(d, { appeal_id: p.id, plan_version: p.accepted_version, assessment_id: assessment.value,
                    period_id: complete.checked ? null : period.value, complete: complete.checked, conditions_met: conditions.checked, periods_reviewed: coverage.checked });
            }
            return { ...d, id: old.id, version: old.version, student_id: student,
                reason: reason ? reason.value : kind === 'appeal_submitted' ? L.submit_reason : kind === 'appeal_withdrawn' ? L.withdraw_reason : L.agree_reason };
        }
        f.addEventListener('submit', e => {
            e.preventDefault(); if (!f.reportValidity()) return;
            task(async () => {
                const data = values(), n = ++generation; review.replaceChildren();
                const result = await call(body, 'review/', data);
                if (!body.isConnected || generation !== n) return;
                review.replaceChildren(actionDetails(result.proposal.definition), button(L.confirm, async () => {
                    if (generation !== n) return;
                    try { await call(body, 'confirm/', { ...data, operation_id: result.operation_id, review_token: result.review_token }); if (body.isConnected) await back(); }
                    catch (error) { invalidate(); throw error; }
                }, 'check2-circle'));
            }, submit);
        });
        if (body.isConnected) body.append(f, review);
    }
    return { mount, locked, actionDetails };
};
