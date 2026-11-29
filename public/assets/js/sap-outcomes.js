window.createSapOutcomes = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui, base = `${ui.staff ? '/sis' : '/portal/api'}/sap-outcomes/`;
    const appeals = window.createSapAppeals({ ...ui, labels: L.appeals });
    let serial = 0;
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: e => task(run, e.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const text = s => node('p', { class: 'mb-2 text-break', style: 'white-space: pre-wrap' }, String(s));
    const card = (title, ...items) => node('section', { class: 'card bg-white border mb-3' }, node('div', { class: 'card-body text-break' },
        node('h3', { class: 'h6' }, title), ...items));
    const allowed = p => ui.staff && ui.can(p);
    async function call(body, path = '', method = 'GET', data, other = false) {
        try { return await request((other ? '/sis/sap-assessments/' : base) + path, method, data); }
        catch (e) {
            if ([401, 403, 404].includes(e.status) && body.isConnected) body.replaceChildren(node('p', { class: 'alert alert-warning', role: 'status' }, L.denied));
            throw e;
        }
    }
    function summary(s) {
        return card(L[s.outcome], text(`${L.program}: ${s.program.code}`),
            text(`${L.review_period}: ${s.assessment_period.code}`), text(`${L.period}: ${s.period.code} · ${s.period.starts_on} – ${s.period.ends_on}`),
            text(`${L.decided_on}: ${s.decided_on}`), ...(s.source_current ? [] : [text(L.stale)]),
            ...(s.period_elapsed ? [text(L.elapsed)] : []), ...(s.outcome === 'voided' ? [] : [text(s.notice_pending ? L.pending : L.delivered)]));
    }
    async function list(student, back, after = null) {
        const body = ui.open(L.title); body.append(button(L.back_assessments, back, 'arrow-left'), text(ui.staff ? L.help : L.owner_help));
        const r = await call(body, `?student_id=${encodeURIComponent(student)}${after ? `&after=${encodeURIComponent(after)}` : ''}`);
        if (!body.isConnected) return;
        const again = () => list(student, back, after);
        if (allowed('sis:aid:sap:decide')) body.append(button(L.create, () => edit(student, null, again, 'decision', r.today), 'plus-circle'));
        if (!r.items.length) body.append(text(L.empty));
        for (const item of r.items) body.append(summary(item.summary), button(L.view, () => show(item.id, student, again), 'eye'));
        if (r.next_after) body.append(button(L.next, () => list(student, back, r.next_after), 'chevron-right'));
    }
    async function show(id, student, back) {
        const body = ui.open(L.title); body.append(button(L.back_list, back, 'arrow-left'), text(ui.staff ? L.help : L.owner_help));
        const r = await call(body, `${encodeURIComponent(id)}/`); if (!body.isConnected) return;
        body.append(summary(r.summary), card(L.instructions, text(r.summary.instructions)));
        const again = () => show(id, student, back);
        body.append(appeals.mount(r, student, again));
        const actions = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' });
        if (allowed('sis:aid:sap:decide') && !appeals.locked(r)) {
            actions.append(button(L.revise, () => edit(student, r, again, 'decision', r.today), 'pencil-square'));
            if (r.summary.outcome !== 'voided' && r.summary.appeal?.status !== 'approved') actions.append(button(L.void, () => edit(student, r, again, 'void', r.today), 'x-circle'));
        }
        if (allowed('sis:aid:sap:notify') && r.summary.outcome !== 'voided') actions.append(button(L.record_delivery, () => edit(student, r, again, 'delivery', r.today), 'envelope-check'));
        if (!ui.staff && r.summary.outcome !== 'voided') {
            if (r.summary.acknowledged) body.append(text(L.acknowledged));
            else actions.append(button(L.ack, () => acknowledge(student, r, again), 'check2-circle'));
        }
        if (allowed('sis:aid:sap:notify') && r.summary.outcome !== 'voided') {
            for (const receipt of r.state.deliveries) if (!receipt.voided) actions.append(button(
                `${L.correct_delivery} · ${receipt.version}`, () => edit(student, r, again, 'delivery_voided', r.today, receipt.version), 'pencil-square'));
        }
        body.append(actions);
        const history = node('details', { class: 'card card-body bg-white border' }, node('summary', { class: 'fw-semibold' }, L.history));
        for (const h of [...r.history].reverse()) {
            const a = ui.staff ? h.definition : h;
            if (['appeal_submitted', 'appeal_withdrawn', 'appeal_decided', 'plan_agreed', 'appeal_voided', 'plan_reviewed'].includes(a.kind)) {
                history.append(appeals.actionDetails(a), text(`${h.version} · ${h.recorded_at}`));
                if (ui.staff && h.reason) history.append(text(h.reason));
                continue;
            }
            const row = card(L[a.kind], text(`${h.version} · ${h.recorded_at}`));
            const content = row.firstElementChild;
            if (a.kind === 'decision') {
                content.append(text(L[a.outcome]), text(`${L.period}: ${a.period.code}`));
                if (!ui.staff) content.append(text(a.instructions));
            } else content.append(text(a.occurred_on));
            if (a.receipt_version) content.append(text(`${L.receipt_version}: ${a.receipt_version}`));
            if (a.channel) content.append(text(`${L.channel}: ${L[a.channel]}`));
            if (ui.staff) content.append(text(h.reason), ...(a.reference ? [text(a.reference)] : []));
            history.append(row);
        }
        body.append(history);
    }
    function field(form, label, value = '', type = 'text', required = true) {
        const id = `sap-outcome-${++serial}`, c = node(type === 'textarea' ? 'textarea' : 'input', { id, class: 'form-control', required,
            ...(type === 'textarea' ? { rows: 3, maxLength: 1000 } : { type, maxLength: 100 }), value });
        form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), c)); return c;
    }
    function select(form, label, options, value = '') {
        const id = `sap-outcome-${++serial}`, c = node('select', { id, class: 'form-select', required: true }, node('option', { value: '' }, L.choose),
            ...options.map(o => node('option', { value: o.value }, o.label)));
        c.value = value;
        form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), c)); return c;
    }
    function checkbox(form, label, required = false) {
        const id = `sap-outcome-${++serial}`, c = node('input', { id, type: 'checkbox', class: 'form-check-input', required });
        form.append(node('div', { class: 'form-check mb-3' }, c, node('label', { for: id, class: 'form-check-label' }, label))); return c;
    }
    async function edit(student, old, back, kind, today, receiptVersion = null) {
        const body = ui.open(L[kind]); body.append(button(old ? L.back_record : L.back_list, back, 'arrow-left'), text(kind === 'delivery' ? L.delivery_help : kind === 'void' ? L.void_help : L.help));
        if (old && kind !== 'decision') body.append(summary(old.summary), card(L.instructions, text(old.summary.instructions)));
        const form = node('form', { class: 'card card-body bg-white border', autocomplete: 'off' });
        const previous = old?.state.decision, selections = new Map(); let assessment, period, prior, reference, warning, coverage, channel, matches;
        if (kind === 'decision') {
            assessment = select(form, L.assessment, []);
            const selected = previous?.assessment.id;
            async function loadSources(after = null) {
                const r = await call(body, `?student_id=${encodeURIComponent(student)}${after ? `&after=${encodeURIComponent(after)}` : ''}`, 'GET', undefined, true);
                if (!body.isConnected) return;
                for (const item of r.items) {
                    const d = item.definition;
                    if (d.voided || !d.policy.definition.outcomes || (previous && d.pursuit_id !== previous.pursuit_id)) continue;
                    selections.set(item.id, item);
                    assessment.append(node('option', { value: item.id }, `${d.program.code} · ${d.term.code} · ${d.name} · ${item.version}`));
                }
                if (selected && selections.has(selected) && !assessment.value) assessment.value = selected;
                if (r.next_after) { const more = button(L.next, async () => { await loadSources(r.next_after); more.remove(); }); form.append(more); }
            }
            await loadSources();
            period = select(form, L.period, previous ? [{ value: previous.period.id, label: previous.period.code }] : [], previous?.period.id || '');
            async function loadTerms(after = null) {
                const r = await call(body, `choices/?kind=terms${after ? `&after=${encodeURIComponent(after)}` : ''}`, 'GET', undefined, true);
                if (!body.isConnected) return;
                for (const t of r.items) if (!previous || t.id !== previous.period.id) period.append(node('option', { value: t.id }, t.code));
                if (r.next_after) { const more = button(L.next, async () => { await loadTerms(r.next_after); more.remove(); }); form.append(more); }
            }
            await loadTerms();
            prior = select(form, L.prior_status, [{ value: 'unknown', label: L.unknown }, { value: 'first_evaluation', label: L.first_evaluation },
                { value: 'satisfactory', label: L.prior_satisfactory }], previous?.baseline.status || 'unknown');
            reference = field(form, L.prior_reference, previous?.baseline.reference || '', 'text', false);
            const priorInfo = text(L.baseline_help); form.append(priorInfo);
            function sync() {
                const s = selections.get(assessment.value)?.definition;
                const same = previous && s?.term.id === previous.assessment.definition.term.id;
                const recorded = previous && (!same || previous.baseline.decision_version !== null);
                prior.disabled = !!recorded; reference.disabled = !!recorded; priorInfo.textContent = recorded ? L.prior_recorded : L.baseline_help;
                reference.required = !recorded && prior.value !== 'unknown';
                period.disabled = !!(same && !old.state.voided);
                if (same) period.value = previous.period.id;
            }
            assessment.addEventListener('change', sync); prior.addEventListener('change', sync); sync();
            warning = checkbox(form, L.grant_warning); coverage = checkbox(form, L.coverage, true);
        } else if (kind === 'delivery') channel = select(form, L.channel, ['email', 'postal', 'in_person', 'approved_system'].map(value => ({ value, label: L[value] })));
        const date = field(form, kind === 'decision' ? L.decided_on : L.occurred_on, today || '', 'date');
        if (today) date.max = today;
        const receipt = kind === 'delivery' ? field(form, L.reference) : null;
        if (kind === 'delivery') matches = checkbox(form, L.matches_notice, true);
        if (kind === 'delivery_voided') {
            const original = old.state.deliveries.find(r => r.version === receiptVersion).receipt;
            form.append(card(L.correct_delivery, text(L[original.channel]), text(original.occurred_on), text(original.reference)));
        }
        const reason = field(form, L.reason, '', 'textarea');
        const review = node('div', { 'aria-live': 'polite' }), submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review);
        form.append(submit); let generation = 0;
        function invalidate() { ++generation; review.replaceChildren(); }
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        function values() {
            const draft = { kind, occurred_on: date.value };
            if (kind === 'decision') Object.assign(draft, { assessment_id: assessment.value, period_id: period.value, warning: warning.checked,
                prior_status: prior.disabled ? null : prior.value, prior_reference: reference.disabled || prior.value === 'unknown' ? null : reference.value,
                periods_reviewed: coverage.checked });
            else { draft.notice_id = old.summary.notice_id; if (kind === 'delivery') Object.assign(draft, { channel: channel.value, reference: receipt.value, matches_notice: matches.checked }); }
            if (kind === 'delivery_voided') draft.receipt_version = receiptVersion;
            return { ...draft, id: old?.id || null, version: old?.version || 0, student_id: student, reason: reason.value };
        }
        form.addEventListener('submit', e => {
            e.preventDefault(); if (!form.reportValidity()) return;
            task(async () => {
                const data = values(), n = ++generation; review.replaceChildren();
                const r = await call(body, 'review/', 'POST', data);
                if (!body.isConnected || n !== generation) return;
                const a = r.proposal.definition;
                const content = a.kind === 'decision' ? card(L[a.outcome], text(`${L.program}: ${a.assessment.definition.program.code}`),
                    text(`${L.review_period}: ${a.assessment.definition.term.code}`),
                    text(`${L.source_revision}: ${a.assessment.version}`), text(`${L.prior_status}: ${L[a.baseline.status]}`),
                    text(`${L.decided_on}: ${a.decided_on}`), text(`${L.period}: ${a.period.code} · ${a.period.starts_on} – ${a.period.ends_on}`),
                    text(a.assessment.definition.policy.definition.outcomes.student_instructions)) : card(L[a.kind], text(a.occurred_on), ...(a.channel ? [text(L[a.channel]), text(a.reference)] : []));
                review.replaceChildren(content, text(reason.value), button(L.confirm, async () => {
                    if (n !== generation) return;
                    try {
                        const saved = await call(body, 'confirm/', 'POST', { ...data, id: r.proposal.id, operation_id: r.operation_id, review_token: r.review_token });
                        if (body.isConnected) { if (old) await back(); else await show(saved.id, student, back); }
                    } catch (error) { invalidate(); throw error; }
                }, 'check2-circle'));
            }, submit);
        });
        if (body.isConnected) body.append(form, review);
    }
    async function acknowledge(student, old, back) {
        const body = ui.open(L.ack); body.append(button(L.back_record, back, 'arrow-left'), summary(old.summary), card(L.instructions, text(old.summary.instructions)), text(L.ack_help));
        const data = { id: old.id, version: old.version, student_id: student, kind: 'acknowledgment', notice_id: old.summary.notice_id, reason: L.ack_reason };
        const r = await call(body, 'review/', 'POST', data); if (!body.isConnected) return;
        body.append(button(L.confirm_ack, async () => {
            try { await call(body, 'confirm/', 'POST', { ...data, operation_id: r.operation_id, review_token: r.review_token }); if (body.isConnected) await back(); }
            catch (e) { if (body.isConnected && ![401, 403, 404].includes(e.status)) body.replaceChildren(button(L.back_record, back, 'arrow-left'), text(L.stale)); throw e; }
        }, 'check2-circle'));
    }
    return { list, show };
};
