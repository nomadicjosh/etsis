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
    const receiptFor = async (endpoint, command, failed) => {
        const receipt = await request(base + endpoint, 'POST', command);
        if (receipt?.id !== command.id || receipt.version !== command.version + 1
            || receipt.operation_id !== command.operation_id) throw new Error(failed);
        return receipt;
    };
    const checkSaved = failed => ({ label: L.check_saved, failed: L.saved_unverified,
        read: reviewed => receiptFor('receipt/', reviewed.review_token, failed) });
    function retire(body) {
        if (!window.privateWorkflowActive(body)) return;
        body.removeAttribute('data-private-confirmation-pending');
        ui.invalidate?.(body);
        const status = node('p', { class: 'alert alert-warning', role: 'alert', tabindex: '-1' }, L.denied);
        body.replaceChildren(status);
        status.focus();
    }
    async function call(body, path = '', method = 'GET', data, other = false) {
        try { return await request((other ? '/sis/sap-assessments/' : base) + path, method, data); }
        catch (e) {
            if ([401, 403, 404].includes(e.status)) retire(body);
            throw e;
        }
    }
    function summary(s) {
        return card(L[s.outcome], text(`${L.program}: ${s.program.code}`),
            text(`${L.review_period}: ${s.assessment_period.code}`), text(`${L.period}: ${s.period.code} · ${s.period.starts_on} – ${s.period.ends_on}`),
            text(`${L.decided_on}: ${s.decided_on}`), ...(s.source_current ? [] : [text(L.stale)]),
            ...(s.period_elapsed ? [text(L.elapsed)] : []), ...(s.outcome === 'voided' ? [] : [text(s.notice_pending ? L.pending : L.delivered)]));
    }
    function ownerList(student, back) {
        const { view, navigation, focusRow, page, first, id } = window.createOwnerBillingReader({
            node, request, task, labels: L, prefix: base,
        });
        const states = ['satisfactory', 'warning', 'ineligible', 'voided', 'probation', 'plan_pending', 'plan', 'plan_completed'];
        const actions = ['decision', 'delivery', 'delivery_voided', 'acknowledgment', 'void', 'appeal_submitted',
            'appeal_withdrawn', 'appeal_decided', 'plan_agreed', 'appeal_voided', 'plan_reviewed'];
        const label = (value, max = 500) => typeof value === 'string' && value.trim() !== '' && value.length <= max;
        const date = value => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)
            && Number.isFinite(Date.parse(value)) && new Date(value).toISOString().slice(0, 10) === value;
        const period = p => label(p?.code) && date(p.starts_on) && date(p.ends_on) && p.starts_on <= p.ends_on;
        const row = r => {
            const s = r?.summary;
            return id(r?.id) && r.student_id === student && Number.isInteger(r.version) && r.version >= 1 && r.version <= 128
                && states.includes(s?.outcome) && label(s.program?.code) && period(s.assessment_period) && period(s.period)
                && date(s.decided_on) && label(s.instructions, 4000) && id(s.notice_id)
                && ['source_current', 'period_elapsed', 'notice_pending', 'acknowledged'].every(key => typeof s[key] === 'boolean');
        };
        const channels = ['email', 'postal', 'in_person', 'approved_system'];
        function retainedHistory(history) {
            if (history[0]?.kind !== 'decision') return false;
            const voided = new Set();
            for (const [index, item] of history.entries()) {
                if (item?.version !== index + 1 || !actions.includes(item.kind) || !date(item.occurred_on)
                    || !label(item.recorded_at, 40) || !Number.isFinite(Date.parse(item.recorded_at))) return false;
                if (item.kind === 'decision' && (!states.includes(item.outcome)
                    || !period(item.period) || !label(item.instructions, 4000))) return false;
                if (item.kind === 'plan_reviewed' && !period(item.period)) return false;
                if (item.kind === 'delivery' && !channels.includes(item.channel)) return false;
                if (item.kind === 'delivery_voided') {
                    const reference = item.receipt_version;
                    if (!Number.isInteger(reference) || reference < 1 || reference >= item.version || voided.has(reference)) return false;
                    const receipt = history[reference - 1];
                    if (receipt?.kind !== 'delivery' || item.occurred_on < receipt.occurred_on) return false;
                    voided.add(reference);
                }
            }
            return true;
        }
        const bound = (r, selected) => row(r) && r.id === selected && Array.isArray(r.history)
            && r.history.length === r.version && retainedHistory(r.history);
        const directory = (body, source = first(), selected = null) => {
            const v = view(body, back, L.back_assessments);
            const load = (target = source, focus = null) => {
                const params = new URLSearchParams({ student_id: student, ...(target.after ? { after: target.after } : {}) });
                return v.run(`?${params}`, r => r?.student_id === student && r.after === target.after
                    && page(r.items, r.next_after, target, row, true), r => {
                    v.content.replaceChildren(text(L.owner_help), ...r.items.flatMap(item => [summary(item.summary),
                        v.button(L.view, () => record(body, item.id, target), false, { 'data-owner-billing-row': item.id })]),
                        ...(r.items.length ? [] : [text(L.empty)]));
                    navigation(v, target, r.next_after, load, L.next);
                    focusRow(v, focus, L.owner_missing);
                }, () => load(target, focus));
            };
            v.start(() => load(source, selected));
        };
        function record(body, selected, source, observed = null, replaced = false) {
            const v = view(body, () => directory(body, source, selected), L.back_list);
            const resume = (fresh = null, changed = false) => record(ui.open(L.title), selected, source, fresh, changed);
            const render = r => {
                v.content.replaceChildren(text(L.owner_help),
                    ...(replaced ? [node('p', { role: 'status' }, L.owner_earlier_ack)] : []),
                    summary(r.summary), card(L.instructions, text(r.summary.instructions)),
                    appeals.mount(r, student, resume, current => bound(current, selected)));
                if (r.summary.outcome !== 'voided') {
                    v.content.append(r.summary.acknowledged ? text(L.acknowledged) : v.button(L.ack, () => {
                        v.retire();
                        return acknowledge(r, resume, current => bound(current, selected));
                    }));
                }
                v.content.append(historyPanel(r));
                v.controls.replaceChildren(v.button(L.owner_refresh, load));
                v.say(L.owner_loaded);
                v.status.focus();
            };
            const load = () => v.run(`${selected}/`, r => bound(r, selected), render, load);
            v.start(() => {
                if (!observed) return load();
                if (bound(observed, selected)) render(observed);
                else v.deny();
            });
        }
        const body = ui.open(L.title);
        if (id(student)) directory(body);
        else view(body).deny(false);

        function acknowledge(old, resume, verify) {
            const body = ui.open(L.ack);
            const v = view(body, () => resume(), L.back_record, L.ack);
            const backControl = body.querySelector('button');
            const input = { id: old.id, version: old.version, student_id: student, kind: 'acknowledgment',
                notice_id: old.summary.notice_id, reason: L.ack_reason };
            const recovery = window.createPrivateDecisionControls({
                node, task, root: body, status: v.status, deniedMessage: L.owner_denied,
                onDenied: () => { body.removeAttribute('data-private-confirmation-pending'); ui.invalidate?.(body); },
            });
            recovery.protect();
            let receipt = null;
            const reject = () => Object.assign(new Error(L.owner_denied), { status: 403 });
            const load = () => v.run('review/', proof => id(proof?.operation_id) && typeof proof.review_token === 'string'
                && proof.review_token.length > 0 && proof.review_token.length <= 131072 && proof.proposal?.id === old.id
                && proof.proposal.version === old.version && proof.proposal.definition?.kind === 'acknowledgment'
                && proof.proposal.definition.notice_id === input.notice_id, proof => {
                const reviewed = { ...input, operation_id: proof.operation_id, review_token: proof.review_token };
                const readCurrent = async () => {
                    const current = await request(base + `${old.id}/`);
                    if (!v.active()) return null;
                    if (!verify(current)) throw reject();
                    if (current.version < receipt.version
                        || (current.summary.notice_id === input.notice_id && !current.summary.acknowledged)) {
                        throw new Error(L.owner_current_failed);
                    }
                    return current;
                };
                v.content.replaceChildren(summary(old.summary), card(L.instructions, text(old.summary.instructions)), text(L.ack_help));
                const confirm = recovery.mount(v.content, {
                    label: L.confirm_ack, revise: [backControl],
                    checkSaved: { label: L.check_saved, failed: L.saved_unverified, available: () => receipt === null,
                        read: () => recovery.guard(async () => {
                            receipt = await receiptFor('receipt/', reviewed, L.owner_failed);
                            if (v.active()) return readCurrent();
                        }) },
                    readRecovery: () => receipt ? { label: L.owner_retry_current, message: L.owner_current_failed } : null,
                    commit: () => recovery.guard(async () => {
                        body.setAttribute('data-private-confirmation-pending', '');
                        try {
                            receipt ??= await receiptFor('confirm/', reviewed, L.owner_failed);
                            return v.active() ? await readCurrent() : null;
                        } catch (error) {
                            if (receipt && ![401, 403, 404].includes(error.status)) error.status = 503;
                            if ([400, 401, 403, 404, 409, 410, 422].includes(error.status)) {
                                body.removeAttribute('data-private-confirmation-pending');
                            }
                            throw error;
                        }
                    }),
                    saved: current => {
                        body.removeAttribute('data-private-confirmation-pending');
                        if (current && v.active()) return resume(current, current.summary.notice_id !== input.notice_id);
                    },
                });
                v.controls.replaceChildren();
                v.say(L.owner_loaded);
                confirm.focus();
            }, load, input);
            v.start(load);
        }
    }
    const belongs = (r, student) => r?.state?.decision?.student_id === student && Array.isArray(r.history)
        && r.history.every(row => row?.definition && (row.definition.kind !== 'decision' || row.definition.student_id === student));
    async function list(student, back, after = null) {
        if (!ui.staff) return ownerList(student, back);
        const body = ui.open(L.title); body.append(button(L.back_assessments, back, 'arrow-left'), text(ui.staff ? L.help : L.owner_help));
        const r = await call(body, `?student_id=${encodeURIComponent(student)}${after ? `&after=${encodeURIComponent(after)}` : ''}`);
        if (!body.isConnected) return;
        if (r?.student_id !== student || !Array.isArray(r.items)
            || !r.items.every(item => belongs(item, student))) return retire(body);
        ui.setStudentPrivacy(body, student);
        const again = () => list(student, back, after);
        if (allowed('sis:aid:sap:decide')) body.append(button(L.create, () => edit(student, null, again, 'decision', r.today), 'plus-circle'));
        if (!r.items.length) body.append(text(L.empty));
        for (const item of r.items) body.append(summary(item.summary), button(L.view, () => show(item.id, student, again), 'eye'));
        if (r.next_after) body.append(button(L.next, () => list(student, back, r.next_after), 'chevron-right'));
    }
    async function show(id, student, back, observed = null) {
        const body = ui.open(L.title); body.append(button(L.back_list, back, 'arrow-left'), text(ui.staff ? L.help : L.owner_help));
        const r = observed ?? await call(body, `${encodeURIComponent(id)}/`); if (!body.isConnected) return;
        if (r?.id !== id || !belongs(r, student)) return retire(body);
        ui.setStudentPrivacy(body, student);
        body.append(summary(r.summary), card(L.instructions, text(r.summary.instructions)));
        const again = (current = null) => show(id, student, back, current);
        body.append(appeals.mount(r, student, again, (fresh, kind) =>
            fresh?.id === id && (kind === 'plan_reviewed' ? fresh.can_record_outcomes === true : fresh.can_review_appeals === true)
            && fresh.state?.decision?.student_id === student
            && Number.isInteger(fresh.version) && fresh.version >= 1 && fresh.version <= 128
            && typeof fresh.summary?.notice_id === 'string' && Array.isArray(fresh.history)));
        const actions = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' });
        if (allowed('sis:aid:sap:decide') && !appeals.locked(r)) {
            actions.append(button(L.revise, () => edit(student, r, again, 'decision', r.today), 'pencil-square'));
            if (r.summary.outcome !== 'voided' && r.summary.appeal?.status !== 'approved') actions.append(button(L.void, () => edit(student, r, again, 'void', r.today), 'x-circle'));
        }
        if (allowed('sis:aid:sap:notify') && r.summary.outcome !== 'voided') actions.append(button(L.record_delivery, () => delivery(student, r, again), 'envelope-check'));
        if (allowed('sis:aid:sap:notify') && r.summary.outcome !== 'voided') {
            for (const receipt of r.state.deliveries) if (!receipt.voided) actions.append(button(
                `${L.correct_delivery} · ${receipt.version}`, () => delivery(student, r, again, receipt.version), 'pencil-square'));
        }
        body.append(actions, historyPanel(r));
    }
    function historyPanel(r) {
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
        return history;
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
    function delivery(student, original, back, receiptVersion = null) {
        const kind = receiptVersion === null ? 'delivery' : 'delivery_voided';
        const body = ui.open(receiptVersion === null ? L.record_delivery : L.correct_delivery, student);
        const form = node('form', { class: 'card card-body bg-white border', autocomplete: 'off' });
        const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' });
        let current = original;
        body.append(button(L.back_record, () => back(), 'arrow-left'), status, summary(original.summary),
            card(L.instructions, text(original.summary.instructions)));
        const date = field(form, L.occurred_on, original.today, 'date');
        date.max = original.today;
        let channel, reference, matches;
        if (receiptVersion === null) {
            form.append(text(L.delivery_help));
            channel = select(form, L.channel, ['email', 'postal', 'in_person', 'approved_system'].map(value => ({ value, label: L[value] })));
            reference = field(form, L.reference);
            matches = checkbox(form, L.matches_notice, true);
        } else {
            const r = original.state.deliveries.find(item => item.version === receiptVersion).receipt;
            form.append(card(L.correct_delivery, text(L[r.channel]), text(r.occurred_on), text(r.reference)));
        }
        const reason = field(form, L.reason, '', 'textarea');
        const recovery = window.createPrivateDecisionControls({ node, task, root: body, status, deniedMessage: L.denied,
            onDenied: () => { body.removeAttribute('data-private-confirmation-pending'); ui.invalidate?.(body); } });
        const denied = () => Object.assign(new Error(L.denied), { status: 403 });
        const handle = async run => {
            try { return await recovery.guard(run); }
            catch (error) {
                if (![401, 403, 404].includes(error.status)) throw error;
                return null;
            }
        };
        async function read() {
            let fresh;
            try { fresh = await request(base + `${original.id}/`); }
            catch (error) {
                if ([401, 403, 404].includes(error.status)) throw denied();
                throw new Error(L.delivery_read_failed);
            }
            if (fresh?.id !== original.id || fresh.state?.decision?.student_id !== student
                || !Array.isArray(fresh.state.deliveries) || !fresh.summary?.notice_id || !Array.isArray(fresh.history)) throw denied();
            if (!Number.isInteger(fresh.version) || fresh.version < current.version) throw new Error(L.delivery_read_failed);
            return fresh;
        }
        window.mountPrivateReviewForm({
            node, task, button, root: body, form, controls: recovery,
            labels: { review: L.review, confirm: L.confirm, refresh: L.delivery_refresh },
            send: () => handle(async () => {
                const input = { id: original.id, version: current.version, student_id: student,
                    kind, notice_id: original.summary.notice_id, occurred_on: date.value, reason: reason.value,
                    ...(receiptVersion === null ? { channel: channel.value, reference: reference.value.trim(), matches_notice: matches.checked }
                        : { receipt_version: receiptVersion }) };
                const r = await request(base + 'review/', 'POST', input);
                const d = r?.proposal?.definition;
                if (r?.proposal?.id !== input.id || r.proposal.version !== input.version || d?.kind !== kind
                    || d.notice_id !== input.notice_id || d.occurred_on !== input.occurred_on
                    || (receiptVersion === null ? d.channel !== input.channel || d.reference !== input.reference || d.matches_notice !== true
                        : d.receipt_version !== receiptVersion)
                    || typeof r.operation_id !== 'string' || !/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(r.operation_id)
                    || typeof r.review_token !== 'string' || !r.review_token.length || r.review_token.length > 131072) throw denied();
                return { ...r, review_token: { ...input, operation_id: r.operation_id, review_token: r.review_token } };
            }),
            comparison: r => {
                const d = r.proposal.definition;
                return [card(L[kind], text(d.occurred_on),
                    ...(d.channel ? [text(L[d.channel]), text(d.reference)] : [text(`${L.receipt_version}: ${receiptVersion}`)])),
                    text(r.proposal.reason ?? reason.value)];
            },
            commit: command => receiptFor('confirm/', command, L.delivery_read_failed),
            checkSaved: checkSaved(L.delivery_read_failed),
            readRecovery: { label: L.delivery_retry_current, message: L.delivery_current_failed },
            current: async receipt => {
                const fresh = await read();
                if (fresh.version < receipt.version) throw new Error(L.delivery_read_failed);
                return fresh;
            },
            saved: fresh => back(fresh),
            capture: () => null,
            refresh: async () => {
                try {
                    return await handle(async () => {
                        const fresh = await read();
                        if (!window.privateWorkflowActive(body) || !form.isConnected) return;
                        if (fresh.summary.notice_id !== original.summary.notice_id || fresh.summary.outcome === 'voided'
                            || (receiptVersion !== null && !fresh.state.deliveries.some(r => r.version === receiptVersion && !r.voided))) {
                            return back(fresh);
                        }
                        current = fresh;
                        date.max = fresh.today;
                        status.setAttribute('role', 'status');
                        status.textContent = L.delivery_refreshed;
                        status.focus();
                    });
                } catch {
                    if (window.privateWorkflowActive(body) && form.isConnected) {
                        status.setAttribute('role', 'alert');
                        status.textContent = L.delivery_read_failed;
                        status.focus();
                    }
                    return false;
                }
            },
        });
    }
    async function edit(student, old, back, kind, today) {
        const body = ui.open(L[kind], student);
        const status = node('p', { role: 'status', tabindex: '-1', 'aria-live': 'polite' });
        body.append(button(old ? L.back_record : L.back_list, () => back(), 'arrow-left'), status,
            text(kind === 'void' ? L.void_help : L.help));
        if (old && kind === 'void') body.append(summary(old.summary), card(L.instructions, text(old.summary.instructions)));
        const form = node('form', { class: 'card card-body bg-white border', autocomplete: 'off' });
        const previous = old?.state.decision, selections = new Map();
        const recovery = window.createPrivateDecisionControls({ node, task, root: body, status, deniedMessage: L.denied,
            onDenied: () => { body.removeAttribute('data-private-confirmation-pending'); ui.invalidate?.(body); } });
        const id = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
        const denied = () => Object.assign(new Error(L.denied), { status: 403 });
        async function guard(run) {
            try { return await recovery.guard(run); }
            catch (error) {
                if (![401, 403, 404].includes(error.status)) throw error;
                return null;
            }
        }
        const active = () => window.privateWorkflowActive(body) && form.isConnected;
        const message = (value, error = false) => {
            if (!active()) return;
            status.setAttribute('role', error ? 'alert' : 'status');
            status.textContent = value;
            status.focus();
        };
        let current = old, reviewedTarget = null, sync = () => {};
        let assessment, period, prior, reference, warning, coverage, loadChoices;
        const eligible = item => id(item?.id) && Number.isInteger(item.version) && item.definition?.student_id === student
            && !item.definition.voided && !!item.definition.policy?.definition?.outcomes
            && (!previous || item.definition.pursuit_id === previous.pursuit_id);
        const choice = item => node('option', { value: item.id },
            `${item.definition.program.code} · ${item.definition.term.code} · ${item.definition.name} · ${item.version}`);
        if (kind === 'decision') {
            assessment = select(form, L.assessment, []);
            const sourceControls = node('div', { class: 'mb-2' });
            form.append(sourceControls);
            period = select(form, L.period, previous ? [{ value: previous.period.id, label: previous.period.code }] : [], previous?.period.id || '');
            const periodControls = node('div', { class: 'mb-2' });
            form.append(periodControls);
            const sourcePath = `/sis/sap-assessments/?student_id=${encodeURIComponent(student)}`;
            const periodPath = '/sis/sap-assessments/choices/?kind=terms';
            const query = (path, after) => after ? `${path}&after=${encodeURIComponent(after)}` : path;
            async function load(loadPage, controls, after = null) {
                try {
                    await guard(async () => {
                        const next = await loadPage(after);
                        if (!active()) return;
                        if (next !== null && !id(next)) throw denied();
                        controls.replaceChildren(...(next ? [button(L.next, () => load(loadPage, controls, next))] : []));
                    });
                } catch {
                    if (!active()) return;
                    controls.replaceChildren(button(L.decision_retry_choices, () => load(loadPage, controls, after)));
                    message(L.decision_read_failed, true);
                }
            }
            async function sources(after) {
                const r = await request(query(sourcePath, after));
                if (!active()) return null;
                if (r?.student_id !== student || !Array.isArray(r.items) || r.items.length > 20
                    || r.items.some(item => item?.definition?.student_id !== student)) throw denied();
                for (const item of r.items) {
                    if (!eligible(item) || selections.has(item.id)) continue;
                    selections.set(item.id, item);
                    assessment.append(choice(item));
                }
                if (!after && previous && selections.has(previous.assessment.id) && !assessment.value) assessment.value = previous.assessment.id;
                sync();
                return r.next_after;
            }
            async function periods(after) {
                const r = await request(query(periodPath, after));
                if (!active()) return null;
                if (!Array.isArray(r?.items) || r.items.length > 20) throw denied();
                for (const t of r.items) if (id(t.id) && ![...period.options].some(o => o.value === t.id)) {
                    period.append(node('option', { value: t.id }, t.code));
                }
                return r.next_after;
            }
            loadChoices = async () => {
                await load(sources, sourceControls);
                if (active()) await load(periods, periodControls);
            };
            prior = select(form, L.prior_status, [{ value: 'unknown', label: L.unknown }, { value: 'first_evaluation', label: L.first_evaluation },
                { value: 'satisfactory', label: L.prior_satisfactory }], previous?.baseline.status || 'unknown');
            reference = field(form, L.prior_reference, previous?.baseline.reference || '', 'text', false);
            const priorInfo = text(L.baseline_help);
            form.append(priorInfo);
            sync = () => {
                const s = selections.get(assessment.value)?.definition;
                const same = previous && s?.term.id === previous.assessment.definition.term.id;
                const recorded = previous && (!same || previous.baseline.decision_version !== null);
                prior.disabled = !!recorded;
                reference.disabled = !!recorded;
                priorInfo.textContent = recorded ? L.prior_recorded : L.baseline_help;
                reference.required = !recorded && prior.value !== 'unknown';
                period.disabled = !!(same && !current.state.voided);
                if (same) period.value = previous.period.id;
            };
            assessment.addEventListener('change', sync);
            prior.addEventListener('change', sync);
            warning = checkbox(form, L.grant_warning);
            coverage = checkbox(form, L.coverage, true);
            sync();
        }
        const date = field(form, kind === 'decision' ? L.decided_on : L.occurred_on, today || '', 'date');
        if (today) date.max = today;
        const reason = field(form, L.reason, '', 'textarea');
        function values() {
            const draft = { kind, occurred_on: date.value };
            if (kind === 'decision') Object.assign(draft, { assessment_id: assessment.value, period_id: period.value, warning: warning.checked,
                prior_status: prior.disabled ? null : prior.value, prior_reference: reference.disabled || prior.value === 'unknown' ? null : reference.value.trim(),
                periods_reviewed: coverage.checked });
            else draft.notice_id = old.summary.notice_id;
            return { ...draft, id: old?.id ?? null, version: current?.version ?? 0, student_id: student, reason: reason.value };
        }
        const readCase = async (key, absent = false) => {
            let fresh;
            try { fresh = await request(base + `${key}/`); }
            catch (error) {
                if (absent && error.status === 404) return null;
                throw error;
            }
            if (fresh?.id !== key || fresh.state?.decision?.student_id !== student || fresh.can_record_outcomes !== true
                || !Number.isInteger(fresh.version) || !id(fresh.summary?.notice_id) || !Array.isArray(fresh.history)) throw denied();
            return fresh;
        };
        const resume = fresh => old ? back(fresh) : show(fresh.id, student, back, fresh);
        window.mountPrivateReviewForm({
            node, task, button, root: body, form, controls: recovery,
            labels: { review: L.review, confirm: L.confirm, refresh: L.decision_refresh },
            send: () => guard(async () => {
                const data = values(), chosen = selections.get(data.assessment_id);
                const r = await request(base + 'review/', 'POST', data);
                const p = r?.proposal, d = p?.definition;
                if (!id(p?.id) || (data.id && p.id !== data.id) || p.version !== data.version || d?.kind !== kind
                    || !id(r.operation_id) || typeof r.review_token !== 'string' || !r.review_token.length
                    || r.review_token.length > 131072) throw denied();
                if (kind === 'void') {
                    if (d.notice_id !== data.notice_id || d.occurred_on !== data.occurred_on) throw denied();
                } else {
                    if (!chosen || d.student_id !== student || d.pursuit_id !== chosen.definition.pursuit_id
                        || d.assessment?.id !== data.assessment_id || d.period?.id !== data.period_id || d.decided_on !== data.occurred_on
                        || d.periods_reviewed !== data.periods_reviewed || d.notice_id !== r.operation_id
                        || !['satisfactory', 'warning', 'ineligible'].includes(d.outcome) || (data.warning && d.outcome !== 'warning')) throw denied();
                    if (d.assessment.version !== chosen.version) throw new Error(L.decision_source_changed);
                }
                reviewedTarget = p.id;
                return { ...r, review_token: { ...data, id: p.id, operation_id: r.operation_id, review_token: r.review_token } };
            }),
            comparison: r => {
                const a = r.proposal.definition;
                return [a.kind === 'decision' ? card(L[a.outcome], text(`${L.program}: ${a.assessment.definition.program.code}`),
                    text(`${L.review_period}: ${a.assessment.definition.term.code}`), text(`${L.source_revision}: ${a.assessment.version}`),
                    text(`${L.prior_status}: ${L[a.baseline.status]}`), text(`${L.decided_on}: ${a.decided_on}`),
                    text(`${L.period}: ${a.period.code} · ${a.period.starts_on} – ${a.period.ends_on}`),
                    text(a.assessment.definition.policy.definition.outcomes.student_instructions)) : card(L[a.kind], text(a.occurred_on)),
                    text(r.proposal.reason ?? reason.value)];
            },
            commit: input => receiptFor('confirm/', input, L.decision_read_failed),
            checkSaved: checkSaved(L.decision_read_failed),
            readRecovery: { label: L.decision_retry_current, message: L.decision_current_failed },
            current: async receipt => {
                const fresh = await readCase(receipt.id);
                if (fresh.version < receipt.version) throw new Error(L.decision_read_failed);
                return fresh;
            },
            saved: resume,
            capture: () => null,
            refresh: async () => {
                try {
                    return await guard(async () => {
                        const listing = old ? null : await request(base + `?student_id=${encodeURIComponent(student)}`);
                        if (listing && (listing.student_id !== student || listing.can_record_outcomes !== true)) throw denied();
                        const key = old?.id ?? reviewedTarget;
                        const fresh = key ? await readCase(key, !old) : null;
                        if (!active()) return;
                        if (fresh && (!old || fresh.summary.notice_id !== old.summary.notice_id || appeals.locked(fresh)
                            || (kind === 'void' && (fresh.summary.outcome === 'voided' || fresh.summary.appeal?.status === 'approved')))) {
                            return resume(fresh);
                        }
                        if (fresh && fresh.version < current.version) throw new Error(L.decision_read_failed);
                        if (assessment?.value) {
                            const selected = assessment.value;
                            const latest = await request(`/sis/sap-assessments/${selected}/`);
                            if (!active()) return;
                            if (latest?.id !== selected || latest.definition?.student_id !== student) throw denied();
                            if (!eligible(latest) || latest.version !== selections.get(selected)?.version) {
                                const previousOption = [...assessment.options].find(o => o.value === selected);
                                if (eligible(latest)) {
                                    selections.set(selected, latest);
                                    previousOption.replaceWith(choice(latest));
                                } else {
                                    selections.delete(selected);
                                    previousOption.remove();
                                }
                                assessment.value = '';
                                coverage.checked = false;
                                sync();
                            }
                        }
                        current = fresh ?? old;
                        date.max = fresh?.today ?? listing?.today ?? today;
                        message(L.decision_refreshed);
                    });
                } catch {
                    message(L.decision_read_failed, true);
                    return false;
                }
            },
        });
        await loadChoices?.();
    }
    return { list, show };
};
