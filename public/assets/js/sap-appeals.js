window.createSapAppeals = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui, base = `${ui.staff ? '/sis' : '/portal/api'}/sap-outcomes/`;
    let serial = 0;
    const text = s => node('p', { class: 'mb-2 text-break', style: 'white-space: pre-wrap' }, String(s));
    const card = (title, ...items) => node('section', { class: 'card card-body bg-white border mb-3 text-break' }, node('h3', { class: 'h6' }, title), ...items);
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: e => task(run, e.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const allowed = p => ui.staff && ui.can(p);
    function retire(body) {
        if (!window.privateWorkflowActive(body)) return;
        body.removeAttribute('data-private-confirmation-pending');
        ui.invalidate?.(body);
        const status = node('p', { class: 'alert alert-warning', role: 'alert', tabindex: '-1' }, L.denied_access);
        body.replaceChildren(status);
        status.focus();
    }
    async function call(body, path, data, other = false) {
        try { return await request(other ? path : base + path, data ? 'POST' : 'GET', data); }
        catch (e) {
            if ([401, 403, 404].includes(e.status)) retire(body);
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
    function mount(r, student, back, verify = null) {
        const body = node('div'), a = r.summary.appeal, p = r.summary.plan, options = r.summary.appeal_options;
        const edit = (kind, preset = {}) => form(student, r, back, kind, preset, verify);
        if (a) {
            const info = card(L.title, text(L[a.status]), text(`${L.submitted_on}: ${a.submitted_on}`));
            if (a.why_failed) info.append(node('details', {}, node('summary', {}, L.why), text(a.why_failed), node('h4', { class: 'h6 mt-3' }, L.changed), text(a.what_changed)));
            else if (ui.staff) info.append(text(L.private_review));
            body.append(info);
        }
        if (p) body.append(plan(p), text(L[p.status]));
        if (a?.status === 'offered') body.append(plan(a.offer.plan), text(a.offer.message));
        const actions = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' }); body.append(actions);
        if (!ui.staff && verify && r.summary.outcome !== 'voided') {
            if (options?.enabled && r.summary.source_current && !r.summary.period_elapsed && !['pending', 'offered'].includes(a?.status)) {
                if (r.summary.outcome === 'ineligible' && p?.status !== 'active') actions.append(button(L.submit, () => edit('appeal_submitted'), 'send'));
                if (p?.status === 'active') actions.append(button(L.amend, () => edit('appeal_submitted', { purpose: 'plan_change' }), 'pencil-square'));
            }
            if (a?.status === 'pending') actions.append(button(L.withdraw, () => edit('appeal_withdrawn'), 'x-circle'));
            if (a?.status === 'offered') {
                if (r.summary.source_current && !r.summary.period_elapsed) actions.append(button(L.agree, () => edit('plan_agreed', { accept: true }), 'check2-circle'));
                actions.append(button(L.decline, () => edit('plan_agreed', { accept: false }), 'x-circle'));
            }
        }
        if (allowed('sis:aid:sap:appeal') && a && r.summary.outcome !== 'voided') {
            if (a.status === 'pending' && r.summary.source_current) actions.append(button(L.review, () => edit('appeal_decided'), 'clipboard-check'));
            if (a.status !== 'voided') actions.append(button(L.void, () => edit('appeal_voided'), 'x-circle'));
            if (p?.status === 'active' && p.id !== a.id) actions.append(button(L.void_plan, () => edit('appeal_voided', { appeal_id: p.id }), 'x-circle'));
        }
        if (allowed('sis:aid:sap:decide') && p?.status === 'active' && !['pending', 'offered'].includes(a?.status)) {
            actions.append(button(L.monitor, () => edit('plan_reviewed'), 'clipboard-data'));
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
    async function form(student, old, back, kind, preset = {}, verify = null) {
        let current = old;
        const a = old.summary.appeal, p = old.summary.plan;
        const body = ui.open(L[kind], student); body.append(button(L.back, () => back(), 'arrow-left'));
        const f = node('form', { class: 'card card-body bg-white border', autocomplete: 'off' });
        let why, changed, approve, recovery, feasible, terms, finish, goal, message, reference, date, assessment, period, complete, conditions, coverage;
        const versions = new Map();
        let reloadSources = null, loadChoices = null;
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
                const sourcesNavigation = node('div', { class: 'mb-2' });
                const periodsNavigation = node('div', { class: 'mb-2' });
                f.append(sourcesNavigation);
                period = select(f, L.period, []);
                f.append(periodsNavigation);
                const assessmentPath = `/sis/sap-assessments/?student_id=${encodeURIComponent(student)}`;
                const periodPath = '/sis/sap-assessments/choices/?kind=terms';
                const option = (select, value, label) => {
                    if (![...select.options].some(item => item.value === value)) select.append(node('option', { value }, label));
                };
                const url = (path, after) => after ? `${path}&after=${encodeURIComponent(after)}` : path;
                let sourceTurn = 0;
                async function sources(after = null, reset = false) {
                    const turn = ++sourceTurn;
                    const result = await call(body, url(assessmentPath, after), undefined, true);
                    if (!body.isConnected || turn !== sourceTurn) return;
                    if (result?.student_id !== student || !Array.isArray(result.items)
                        || result.items.some(item => item?.definition?.student_id !== student)) return retire(body);
                    const previousId = assessment.value, previousVersion = versions.get(previousId);
                    if (reset) {
                        versions.clear();
                        assessment.replaceChildren(node('option', { value: '' }, L.choose));
                    }
                    for (const item of result.items) {
                        const d = item.definition;
                        if (d.voided || d.student_id !== student || d.term.id !== old.summary.period.id
                            || d.pursuit_id !== old.state.decision.pursuit_id) continue;
                        if (versions.has(item.id)) continue;
                        versions.set(item.id, item.version);
                        option(assessment, item.id, `${d.term.code} · ${d.name} · ${item.version}`);
                    }
                    if (reset && previousVersion !== undefined && previousVersion === versions.get(previousId)) assessment.value = previousId;
                    sourcesNavigation.replaceChildren(...(result.next_after ? [button(L.next, () => sources(result.next_after))] : []));
                }
                reloadSources = () => sources(null, true);
                async function periods(after = null) {
                    const result = await call(body, url(periodPath, after), undefined, true);
                    if (!body.isConnected) return;
                    for (const t of result.items) option(period, t.id, t.code);
                    periodsNavigation.replaceChildren(...(result.next_after ? [button(L.next, () => periods(result.next_after))] : []));
                }
                async function initial(load, navigation) {
                    try { await load(); }
                    catch (error) {
                        if (body.isConnected && ![401, 403, 404].includes(error.status)) {
                            navigation.replaceChildren(node('p', { role: 'alert' }, L.owner_read_failed),
                                button(L.progress_retry_choices, () => initial(load, navigation)));
                        }
                    }
                }
                loadChoices = async () => {
                    await initial(sources, sourcesNavigation);
                    if (f.isConnected) await initial(periods, periodsNavigation);
                };
                complete = check(f, L.complete); conditions = check(f, L.conditions); coverage = check(f, L.coverage, true);
                complete.addEventListener('change', () => { period.disabled = complete.checked; period.required = !complete.checked; conditions.required = complete.checked; });
            } else f.append(text(L.void_help));
            date = field(f, L.date, old.today, 'date'); date.max = old.today;
            if (kind !== 'appeal_voided') reference = field(f, L.reference);
            message = field(f, L.message, '', 'textarea');
        }
        const reason = ui.staff ? field(f, L.reason, '', 'textarea') : null;
        if (reason) reason.maxLength = 1000;
        function values() {
            let d = { kind, appeal_id: preset.appeal_id || a?.id };
            if (kind === 'appeal_submitted') d = { kind, notice_id: current.summary.notice_id, purpose: preset.purpose || 'reconsideration', why_failed: why.value, what_changed: changed.value };
            else if (kind === 'appeal_withdrawn' || kind === 'plan_agreed') Object.assign(d, { notice_id: current.summary.notice_id, ...(kind === 'plan_agreed' ? { accept: preset.accept } : {}) });
            else {
                Object.assign(d, { occurred_on: date.value, message: message.value });
                if (reference) d.reference = reference.value.trim();
                if (kind === 'appeal_decided') Object.assign(d, { approved: approve.checked, recovery: approve.checked ? recovery.value : null,
                    feasible: approve.checked && feasible.checked, ...(approve.checked && recovery.value === 'academic_plan' ? { plan_terms: terms.value, finish_on: finish.value, finish_kind: goal.value } : {}) });
                if (kind === 'plan_reviewed') Object.assign(d, { appeal_id: p.id, plan_version: p.accepted_version, assessment_id: assessment.value,
                    period_id: complete.checked ? null : period.value, complete: complete.checked, conditions_met: conditions.checked, periods_reviewed: coverage.checked });
            }
            return { ...d, id: old.id, version: current.version, student_id: student,
                reason: reason ? reason.value : kind === 'appeal_submitted' ? L.submit_reason : kind === 'appeal_withdrawn' ? L.withdraw_reason : L.agree_reason };
        }
        if (verify && (!ui.staff || ['appeal_decided', 'appeal_voided', 'plan_reviewed'].includes(kind))) {
            const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' });
            body.append(status);
            const controls = window.createPrivateDecisionControls({
                node, task, root: body, status, deniedMessage: L.denied_access,
                onDenied: () => { body.removeAttribute('data-private-confirmation-pending'); ui.invalidate?.(body); },
            });
            const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
            const denied = () => Object.assign(new Error(L.denied_access), { status: 403 });
            const handled = async run => {
                try { return await controls.guard(run); }
                catch (error) {
                    if (![401, 403, 404].includes(error.status)) throw error;
                    return null;
                }
            };
            const read = async () => {
                let fresh;
                try { fresh = await request(base + `${old.id}/`); }
                catch (error) {
                    if ([401, 403, 404].includes(error.status)) throw denied();
                    throw new Error(L.owner_read_failed);
                }
                if (!verify(fresh, kind)) throw denied();
                if (fresh.version < current.version) throw new Error(L.owner_read_failed);
                return fresh;
            };
            const stillAvailable = s => {
                if (s.notice_id !== old.summary.notice_id || s.outcome === 'voided') return false;
                if (kind === 'plan_reviewed') {
                    return s.plan?.id === p.id && s.plan.accepted_version === p.accepted_version && s.plan.status === 'active'
                        && s.source_current && s.period.id === old.summary.period.id && !['pending', 'offered'].includes(s.appeal?.status);
                }
                if (kind === 'appeal_decided') {
                    return s.appeal?.id === a.id && s.appeal.status === 'pending' && s.source_current && !s.period_elapsed;
                }
                if (kind === 'appeal_voided') {
                    return preset.appeal_id ? s.plan?.id === preset.appeal_id && s.plan.status === 'active'
                        : s.appeal?.id === a.id && s.appeal.status !== 'voided';
                }
                if (kind === 'appeal_submitted') {
                    return s.appeal_options?.enabled && s.source_current && !s.period_elapsed
                        && !['pending', 'offered'].includes(s.appeal?.status)
                        && (preset.purpose === 'plan_change' ? s.plan?.id === p?.id && s.plan?.status === 'active'
                            : s.outcome === 'ineligible' && s.plan?.status !== 'active');
                }
                if (s.appeal?.id !== a?.id) return false;
                return kind === 'appeal_withdrawn' ? s.appeal.status === 'pending'
                    : s.appeal.status === 'offered' && (!preset.accept || s.source_current && !s.period_elapsed);
            };
            function bindsDecision(d, input, sourceVersion) {
                if (d?.kind !== kind) return false;
                if (!ui.staff && d.notice_id !== input.notice_id) return false;
                if (kind === 'appeal_submitted') {
                    return d.purpose === input.purpose && d.why_failed === input.why_failed && d.what_changed === input.what_changed;
                }
                if (d.appeal_id !== input.appeal_id) return false;
                if (kind === 'plan_agreed') return d.accept === input.accept;
                if (!ui.staff) return true;
                if (d.occurred_on !== input.occurred_on || d.message !== input.message) return false;
                if (kind === 'appeal_voided') return true;
                if (kind === 'plan_reviewed') {
                    return d.plan_version === input.plan_version && d.conditions_met === input.conditions_met
                        && d.complete === input.complete && d.reference === input.reference
                        && d.decision?.assessment?.id === input.assessment_id
                        && d.decision.assessment.version === sourceVersion
                        && d.decision.assessment.definition?.term?.id === old.summary.period.id
                        && d.decision.period?.id === (input.complete ? old.summary.period.id : input.period_id)
                        && d.decision.periods_reviewed === input.periods_reviewed;
                }
                return d.approved === input.approved && d.recovery === input.recovery && d.feasible === input.feasible
                    && d.reference === input.reference && (input.recovery === 'academic_plan'
                        ? d.plan?.terms === input.plan_terms && d.plan.finish_on === input.finish_on && d.plan.finish_kind === input.finish_kind
                        : d.plan === null);
            }
            const receiptFor = async (endpoint, command) => {
                const receipt = await request(base + endpoint, 'POST', command);
                if (receipt?.id !== command.id || receipt.version !== command.version + 1
                    || receipt.operation_id !== command.operation_id) throw new Error(L.owner_read_failed);
                return receipt;
            };
            window.mountPrivateReviewForm({
                node, task, button, root: body, form: f, controls,
                labels: { review: L.review_action, refresh: L.owner_refresh, confirm: L.confirm },
                send: () => handled(async () => {
                    const data = values();
                    const sourceVersion = versions.get(data.assessment_id);
                    const result = await request(base + 'review/', 'POST', data);
                    const proposal = result?.proposal, d = proposal?.definition;
                    if (!id(result?.operation_id) || typeof result.review_token !== 'string'
                        || !result.review_token.length || result.review_token.length > 131072
                        || proposal?.id !== data.id || proposal.version !== data.version) throw denied();
                    if (kind === 'plan_reviewed' && d?.decision?.assessment?.id === data.assessment_id
                        && d.decision.assessment.version !== sourceVersion) {
                        throw new Error(L.progress_source_changed);
                    }
                    if (!bindsDecision(d, data, sourceVersion)) throw denied();
                    return { ...result, review_token: { ...data, operation_id: result.operation_id, review_token: result.review_token } };
                }),
                comparison: result => [actionDetails(result.proposal.definition),
                    ...(kind === 'plan_reviewed' && ui.staff ? [text(
                        `${L.assessment} · ${result.proposal.definition.decision.assessment.definition.term.code} · ${result.proposal.definition.decision.assessment.version}`)] : []),
                    ...(ui.staff ? [text(result.proposal.reason ?? reason.value)] : [])],
                commit: command => receiptFor('confirm/', command),
                checkSaved: {
                    label: L.check_saved,
                    failed: L.saved_unverified,
                    read: reviewed => receiptFor('receipt/', reviewed.review_token),
                },
                readRecovery: { label: L.owner_retry_current, message: L.owner_current_failed },
                current: async receipt => {
                    const fresh = await read();
                    if (fresh.version < receipt.version) throw new Error(L.owner_read_failed);
                    return fresh;
                },
                saved: fresh => back(fresh),
                capture: () => null,
                refresh: async () => {
                    try {
                        return await handled(async () => {
                            const fresh = await read();
                            if (!window.privateWorkflowActive(body) || !f.isConnected) return;
                            if (!stillAvailable(fresh.summary)) return back(fresh);
                            if (reloadSources) await reloadSources();
                            if (!window.privateWorkflowActive(body) || !f.isConnected) return;
                            current = fresh;
                            if (date) date.max = fresh.today;
                            status.setAttribute('role', 'status');
                            status.textContent = L.owner_refreshed;
                            status.focus();
                        });
                    } catch {
                        if (!window.privateWorkflowActive(body) || !f.isConnected) return false;
                        status.setAttribute('role', 'alert');
                        status.textContent = L.owner_read_failed;
                        status.focus();
                        return false;
                    }
                },
            });
            await loadChoices?.();
            return;
        }
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.review_action);
        const review = node('div', { 'aria-live': 'polite' });
        f.append(submit);
        let generation = 0;
        const invalidate = () => { ++generation; review.replaceChildren(); };
        f.addEventListener('input', invalidate);
        f.addEventListener('change', invalidate);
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
