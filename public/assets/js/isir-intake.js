window.createIsirIntake = function (ui) {
    'use strict';
    const { node, request, task, labels: L } = ui;
    const recovery = JSON.parse(document.getElementById('workflow-recovery-labels').textContent);
    let sequence = 0;
    const button = (label, run, icon = 'arrow-right') => node('button', { type: 'button', class: 'btn btn-outline-primary',
        onclick: event => task(run, event.currentTarget) }, node('i', { class: `bi bi-${icon} me-2`, 'aria-hidden': 'true' }), label);
    const text = value => node('p', { class: 'text-break mb-2' }, String(value ?? L.unknown));
    const yearLabel = year => `${year}–${String(year + 1).slice(-2)}`;
    const card = (title, ...children) => node('section', { class: 'card bg-white border mb-3' },
        node('div', { class: 'card-body text-break' }, node('h3', { class: 'h6' }, title), ...children));
    const reference = value => typeof value === 'string' && /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value);
    function retire(body) {
        const status = node('p', { class: 'alert alert-warning', role: 'status', tabindex: '-1' }, L.denied);
        body.replaceChildren(status);
        status.focus();
    }
    function exactPage(data, after, items, referenceFor) {
        if (data?.after !== after || !Array.isArray(items) || items.length > 20) return false;
        let previous = after ?? '';
        for (const row of items) {
            const current = referenceFor(row);
            if (!reference(current) || current <= previous) return false;
            previous = current;
        }
        return data.next_after === null || items.length === 20 && data.next_after === previous;
    }
    async function call(body, path, method = 'GET', data) {
        try { return await request(`/sis/isir/${path}`, method, data); }
        catch (error) {
            if ([401, 403, 404].includes(error.status) && body.isConnected) {
                retire(body);
            }
            throw error;
        }
    }
    function validReceipt(receipt, application, operation) {
        return receipt?.application_id === application && receipt.operation_id === operation
            && typeof L[receipt.action] === 'string' && Number.isSafeInteger(receipt.version) && receipt.version > 1
            && Number.isSafeInteger(receipt.current_version) && receipt.current_version >= receipt.version
            && typeof receipt.recorded_at === 'string' && Number.isFinite(Date.parse(receipt.recorded_at));
    }
    function receiptPath(application) {
        return `${encodeURIComponent(application)}/decision/receipt/`;
    }
    function showReceipt(status, receipt) {
        status.textContent = `${L.receipt_saved} · ${L[receipt.action]} · ${new Date(receipt.recorded_at).toLocaleString()}`
            + (receipt.current_version > receipt.version ? ` ${L.receipt_later}` : '');
        status.focus();
    }
    function receiptFinder(body, application) {
        const form = node('form', { class: 'mb-3' });
        const input = field(form, L.receipt_reference);
        input.maxLength = 26;
        input.autocomplete = 'off';
        input.spellcheck = false;
        const submit = node('button', { type: 'submit', class: 'btn btn-outline-primary' }, L.receipt_check);
        const status = node('p', { role: 'status', tabindex: '-1' });
        form.append(submit, status);
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!form.isConnected || submit.disabled) return;
            const operation = input.value.trim().toUpperCase();
            if (!reference(operation)) { status.textContent = L.receipt_unverified; status.focus(); return; }
            input.value = operation;
            submit.disabled = input.readOnly = true;
            void task(async () => {
                try {
                    const result = await call(body, receiptPath(application), 'POST', { operation_id: operation });
                    if (!form.isConnected) return;
                    if (result?.receipt === null) { status.textContent = L.receipt_unverified; status.focus(); }
                    else if (validReceipt(result?.receipt, application, operation)) showReceipt(status, result.receipt);
                    else retire(body);
                } catch (error) {
                    if (form.isConnected) { status.textContent = L.receipt_unverified; status.focus(); }
                } finally {
                    submit.disabled = input.readOnly = false;
                }
            });
        });
        return node('details', { class: 'card card-body bg-white mb-3' }, node('summary', {}, L.receipt_find), form);
    }
    function confirmation({ body, form, preview, path, record, proof, back, invalidate }) {
        const status = node('p', { role: 'status', tabindex: '-1' });
        const checkSaved = button(L.receipt_check, () => save(true));
        const confirm = button(L.confirm, () => save(false), 'check2-circle');
        const controls = node('div', {}, text(`${L.receipt_reference} · ${proof.operation_id}`), confirm, checkSaved, status);
        checkSaved.hidden = true;
        let busy = false;
        const active = () => body.isConnected && preview.contains(controls);
        async function save(checking) {
            if (!active() || busy) return;
            busy = form.inert = confirm.disabled = checkSaved.disabled = true;
            status.textContent = recovery.confirmation_saving;
            try {
                if (checking) {
                    const result = await call(body, receiptPath(record.id), 'POST', { operation_id: proof.operation_id });
                    if (!active()) return;
                    const receipt = result?.receipt;
                    if (receipt === null) { status.textContent = L.receipt_unverified; status.focus(); return; }
                    if (!validReceipt(receipt, record.id, proof.operation_id) || receipt.action !== proof.action
                        || receipt.version !== proof.version + 1) return retire(body);
                    confirm.hidden = checkSaved.hidden = true;
                    showReceipt(status, receipt);
                    return;
                }
                const saved = await call(body, path, 'POST', proof);
                if (!active()) return;
                if (saved?.id !== record.id || saved.version !== proof.version + 1) {
                    throw new Error();
                }
                invalidate();
                await back();
            } catch (error) {
                if (!active()) return;
                if (!checking && [400, 409, 422].includes(error.status)) {
                    form.inert = false;
                    invalidate();
                    throw error;
                }
                confirm.textContent = recovery.retry;
                checkSaved.hidden = false;
                status.textContent = checking ? L.receipt_unverified : recovery.uncertain;
                status.focus();
            } finally {
                busy = confirm.disabled = checkSaved.disabled = false;
            }
        }
        return { controls, confirm };
    }
    function field(form, label, type = 'text') {
        const id = `isir-${++sequence}`;
        const input = node(type === 'textarea' ? 'textarea' : 'input', { id, class: 'form-control', required: true,
            ...(type === 'textarea' ? { rows: 4, maxLength: 1000 } : { type, maxLength: 191 }) });
        form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, label), input));
        return input;
    }
    function check(form, label, checked = false, required = false) {
        const id = `isir-${++sequence}`, input = node('input', { id, type: 'checkbox', class: 'form-check-input', checked, required });
        form.append(node('div', { class: 'form-check mb-3' }, input,
            node('label', { for: id, class: 'form-check-label' }, label)));
        return input;
    }
    function sourceCard(s) {
        return card(`${L.transaction} ${s.number}`, text(`${s.given_name} ${s.family_name}`),
            text(`${L.award_year}: ${yearLabel(s.year)}`),
            text(`${L.birth_date}: ${s.birth_date}`), text(`${L.processed_on}: ${s.processed_on}`),
            ...(s.processed_at ? [text(`${L.processed_at}: ${s.processed_at}`)] : []),
            text(`${L.sai}: ${s.sai ?? L.unknown}`), text(`${L.verification}: ${s.verification || L.none}`),
            text(`${L.c_flag}: ${s.c_flag ? L.yes : L.no}`), text(`${L.rejects}: ${s.rejects.join(', ') || L.none}`),
            text(`${L.source_status}: ${s.status === 'Processed' ? L.processed : L.action_required}`),
            text(`${L.reference}: ${s.source_reference}`));
    }
    async function open(back = () => {}, after = null) {
        const body = ui.open(L.title);
        body.append(button(L.back_workspace, back, 'arrow-left'), text(L.intro),
            card(L.server_intake, text(L.server_help)), node('div', { 'aria-live': 'polite' }));
        const r = await call(body, after ? `?after=${encodeURIComponent(after)}` : '');
        if (!body.isConnected) return;
        if (!exactPage(r, after, r?.items, row => row?.id)) return retire(body);
        for (const item of r.items) body.append(card(`${item.given_name} ${item.family_name}`,
            text(`${yearLabel(item.year)} · ${L.transaction} ${item.latest}`),
            text(item.matched ? L.matched : L.unmatched), text(L[item.disposition]),
            button(L.view, () => show(item.id, () => open(back, after)), 'person-vcard')));
        if (!r.items.length) body.append(text(L.empty));
        if (r.next_after) body.append(button(L.more, () => open(back, r.next_after), 'chevron-right'));
    }
    async function show(id, back) {
        const body = ui.open(L.record);
        body.append(button(L.back_queue, back, 'arrow-left'));
        const r = await call(body, `${encodeURIComponent(id)}/`);
        if (!body.isConnected) return;
        if (r?.id !== id) return retire(body);
        const state = r.state, latest = state.transactions[state.latest];
        body.append(text(L.intro), sourceCard(latest));
        body.append(button(L.verification_title, () => verification(id, () => show(id, back)), 'clipboard-check'));
        body.append(button(L.resolution_title, () => resolution(id, () => show(id, back)), 'shield-check'));
        if (state.person) body.append(button(L.coordination_title,
            () => conflicts(state.person.person_id, () => show(id, back)), 'collection'));
        const person = state.person;
        body.append(card(L.person, person ? text(`${person.institutional_id} · ${person.given_name} ${person.family_name}`) : text(L.unmatched),
            text(L[state.disposition])));
        if (ui.can('sis:isir:review')) {
            const controls = node('div', { class: 'd-flex flex-wrap gap-2 mb-3' },
                button(person ? L.rematch : L.match, () => decision(r, 'matched', () => show(id, back)), 'person-check'));
            if (person) controls.append(button(L.remove_match, () => decision(r, 'unmatched', () => show(id, back)), 'person-dash'));
            controls.append(button(L.review, () => decision(r, 'reviewed', () => show(id, back)), 'journal-check'));
            body.append(controls);
        }
        const corrections = node('details', { class: 'card card-body bg-white mb-3' }, node('summary', { class: 'fw-semibold' }, L.transactions));
        for (const s of Object.values(state.transactions).sort((a, b) => b.number - a.number)) corrections.append(sourceCard(s));
        const history = node('details', { class: 'card card-body bg-white' }, node('summary', { class: 'fw-semibold' }, L.history));
        for (const event of r.history) history.append(card(`${event.version} · ${L[event.action] || L.history}`,
            text(`${event.recorded_at} · ${L.actor}: ${event.actor_name || L.actor_unknown}`), text(event.reason),
            ...(event.action.startsWith('verification_') || ['conflict_opened', 'conflict_decided', 'conflict_year_added', 'source_clearance', 'exclusion_voided'].includes(event.action) ? [
                ...['requested_on', 'voided_on', 'reviewed_on', 'reported_on', 'aware_on', 'acted_on'].filter(key => event.data[key])
                    .map(key => text(`${L[key]}: ${event.data[key]}`)),
                ...(event.data.reference ? [text(event.data.reference)] : []),
                ...(event.data.ground ? [text(L[`ex_${event.data.ground}`]), text(L[`scope_${event.data.scope}`])] : []),
                ...(event.data.title ? [text(event.data.title)] : []),
                ...(event.data.decision ? [text(L[`issue_${event.data.decision}`])] : []),
                ...(event.data.review_year ? [text(`${L.award_year}: ${yearLabel(event.data.review_year)}`)] : []),
                ...(event.data.affected_years ? [text(`${L.affected_years}: ${event.data.affected_years.map(yearLabel).join(', ')}`)] : []),
                ...(event.data.c_resolved ? [text(L.c_attestation)] : []),
                ...(event.data.identity_requested !== undefined ? [text(`${L.identity_requested}: ${event.data.identity_requested ? L.yes : L.no}`)] : []),
                ...(event.data.identity_code ? [text(L[`identity_${event.data.identity_code}`])] : []),
                ...(event.data.code ? [text(L[`identity_${event.data.code}`])] : [])] : []),
            ...(event.action === 'matched' ? [text(`${event.data.institutional_id} · ${event.data.given_name} ${event.data.family_name}`)] : []),
            ...(event.action === 'reviewed' ? [text(L[event.data.disposition])] : [])));
        body.append(receiptFinder(body, id), corrections, history);
    }
    function decision(r, action, back) {
        const body = ui.open(action === 'matched' ? L.match : action === 'unmatched' ? L.remove_match : L.review);
        body.append(button(L.back_record, back, 'arrow-left'), text(action === 'matched' ? L.match_help :
            action === 'unmatched' ? L.remove_help : L.review_help),
            sourceCard(r.state.transactions[r.state.latest]));
        const form = node('form', { class: 'card card-body bg-white border mb-3' });
        let choice, verified = null;
        if (action === 'matched') {
            choice = field(form, L.institutional_id);
            const id = `isir-${++sequence}`;
            verified = node('input', { id, type: 'checkbox', class: 'form-check-input', required: true });
            form.append(node('div', { class: 'form-check mb-3' }, verified,
                node('label', { for: id, class: 'form-check-label' }, L.verified)));
        } else if (action === 'unmatched') {
            choice = { value: 'remove' };
            form.append(text(L.remove_help));
        } else {
            const id = `isir-${++sequence}`;
            const flagged = !r.resolution_summary.intake_ready;
            choice = node('select', { id, required: true, class: 'form-select' },
                node('option', { value: '' }, L.choose),
                ...['needs_followup', 'reviewed', 'excluded'].map(value => node('option',
                    { value, disabled: value === 'reviewed' && Boolean(flagged) }, L[value])));
            form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, L.disposition), choice));
        }
        const reason = field(form, L.reason, 'textarea');
        form.append(node('p', { class: 'form-text' }, L.private_help));
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.preview),
            preview = node('div', { 'aria-live': 'polite' });
        let revision = 0;
        const invalidate = () => { ++revision; preview.replaceChildren(); };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.append(submit); body.append(form, preview);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.isConnected || form.inert || !form.reportValidity()) return;
            task(async () => {
                const at = revision, data = { version: r.version, action, choice: choice.value, reason: reason.value, verified: verified?.checked || false };
                const review = await call(body, `${encodeURIComponent(r.id)}/review/`, 'POST', data);
                if (!body.isConnected || at !== revision) return;
                const proof = { ...data, operation_id: review.operation_id, review_token: review.review_token };
                const d = review.proposal.data;
                const { controls, confirm } = confirmation({ body, form, preview, record: r, proof, back, invalidate,
                    path: `${encodeURIComponent(r.id)}/confirm/` });
                preview.replaceChildren(card(L.preview, text(action === 'matched' ?
                    `${d.institutional_id} · ${d.given_name} ${d.family_name}` : action === 'unmatched' ? L.unmatched : L[d.disposition]),
                    text(`${L.award_year}: ${yearLabel(r.state.transactions[r.state.latest].year)}`),
                    text(review.proposal.reason), text(L.confirm_help)), controls);
                confirm.focus();
            }, submit);
        });
    }
    function verificationSummary(summary, today) {
        const reporting = summary.reporting;
        const panel = card(L.verification_status, text(summary.ready ? L.verification_ready : L.verification_pending));
        if (reporting?.first_requested_on) panel.append(text(`${L.first_request}: ${reporting.first_requested_on}`));
        if (reporting?.due_on) panel.append(node('p', { class: reporting.due_on < today ? 'alert alert-warning' : 'text-break' },
            `${L.reporting_due}: ${reporting.due_on}${reporting.due_on < today ? ` · ${L.overdue}` : ''}`));
        if (reporting?.latest_report) {
            const report = reporting.latest_report;
            panel.append(text(`${L.reported_on}: ${report.reported_on} · ${L[`identity_${report.code}`]}`));
            if (report.due_on && report.reported_on > report.due_on) panel.append(text(L.late_receipt));
        }
        if (summary.current_exclusion) panel.append(text(`${L.current_exclusion}: ${L[`ex_${summary.current_exclusion.ground}`]}`),
            text(L[`scope_${summary.current_exclusion.scope}`]));
        return panel;
    }
    async function verification(id, back, backLabel = L.back_record) {
        const body = ui.open(L.verification_title);
        body.append(button(backLabel, back, 'arrow-left'), text(L.verification_help));
        const r = await call(body, `${encodeURIComponent(id)}/verification/`);
        if (!body.isConnected) return;
        if (r?.id !== id) return retire(body);
        const source = r.state.transactions[r.state.latest];
        body.append(sourceCard(source), verificationSummary(r.summary, r.today));
        const done = () => verification(id, back, backLabel);
        if (ui.can('sis:isir:verify') && r.state.person && ['V1', 'V4', 'V5'].includes(source.verification)) {
            body.append(node('div', { class: 'd-flex flex-wrap gap-2 mb-3' },
                button(L.new_request, () => verificationForm(r, 'verification_request', done), 'envelope-check'),
                button(L.new_result, () => verificationForm(r, 'verification_result', done), 'clipboard-check'),
                ...(!r.summary.current_exclusion ? [button(L.new_exclusion, () => exclusionForm(r, done), 'shield-check')] : [])));
        }
        const requests = card(L.requests);
        for (const q of r.summary.requests) {
            const row = card(`${q.group} · ${q.requested_on}`, text(q.reference), text(`${L.person}: ${q.person_id}`),
                text(`${L.identity_requested}: ${q.identity_requested ? L.yes : L.no}`),
                text(q.voided ? L.voided : L.request_active));
            if (ui.can('sis:isir:verify') && !q.voided) row.append(node('div', { class: 'd-flex flex-wrap gap-2' },
                button(L.correct_request, () => verificationForm(r, 'verification_request', done, q), 'pencil'),
                button(L.void_request, () => verificationForm(r, 'verification_void', done, q), 'x-circle')));
            requests.append(row);
        }
        const results = card(L.results), latest = new Map();
        for (const item of r.summary.results) if (item.identity_code !== null) latest.set(item.person_id, item.result_id);
        for (const item of r.summary.results) {
            const row = card(`${item.group} · ${item.reviewed_on}`, text(item.reference),
                text(`${L.person}: ${item.person_id}`),
                text(item.financial_complete ? L.financial_complete : L.financial_pending),
                ...(item.existing_evidence ? [text(L.existing_evidence)] : []),
                ...(item.identity_code === null ? [] : [text(L[`identity_${item.identity_code}`])]),
                ...(item.aware_on ? [text(`${L.aware_on}: ${item.aware_on}`)] : []));
            if (ui.can('sis:isir:report') && latest.get(item.person_id) === item.result_id)
                row.append(button(L.new_report, () => verificationForm(r, 'verification_report', done, item), 'journal-check'));
            results.append(row);
        }
        const reports = card(L.reports);
        for (const report of r.summary.reports) reports.append(card(`${report.reported_on} · ${L[`identity_${report.code}`]}`,
            text(report.reference), text(`${L.person}: ${report.person_id}`),
            ...(report.due_on ? [text(`${L.reporting_due}: ${report.due_on}`)] : []),
            ...(report.due_on && report.reported_on > report.due_on ? [text(L.late_receipt)] : [])));
        const exclusions = card(L.exclusions, text(L.exclusion_help));
        for (const item of r.summary.exclusions || []) {
            const row = exclusionCard(item);
            if (item.voided) row.append(text(`${L.acted_on}: ${item.voided_on}`), text(item.void_reference));
            row.append(text(item.voided ? L.exclusion_is_voided :
                (r.summary.current_exclusion?.exclusion_id === item.exclusion_id ? L.current_exclusion : L.retained_exclusion)));
            if (!item.voided && ui.can('sis:isir:verify')) row.append(
                button(L.void_exclusion, () => exclusionForm(r, done, item), 'x-circle'));
            exclusions.append(row);
        }
        body.append(exclusions, requests, results, reports);
    }
    function exclusionCard(item) {
        return card(L[`ex_${item.ground}`], text(L[`scope_${item.scope}`]),
            text(`${L.acted_on}: ${item.acted_on}`), text(item.reference),
            text(`${L.person}: ${item.person_id}`), text(`${L.verification}: ${item.group}`),
            ...(item.external_transaction ? [text(`${L.external_transaction}: ${item.external_transaction}`)] : []),
            ...item.facts.map(fact => text(L[`fact_${fact}`])));
    }
    function exclusionForm(r, back, existing = null) {
        const action = existing ? 'exclusion_voided' : 'verification_excluded';
        const body = ui.open(L[action]), source = r.state.transactions[r.state.latest];
        body.append(button(L.back_verification, back, 'arrow-left'), text(L.exclusion_help),
            sourceCard(source));
        if (existing) body.append(exclusionCard(existing));
        const form = node('form', { class: 'card card-body bg-white border mb-3', autocomplete: 'off' });
        let ground = null, facts = [], external = null;
        if (!existing) {
            const id = `isir-${++sequence}`;
            ground = node('select', { id, class: 'form-select', required: true }, node('option', { value: '' }, L.choose),
                ...Object.keys(r.exclusion_catalog).map(key => node('option', { value: key }, L[`ex_${key}`])));
            form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, L.exclusion_ground), ground));
            const criteria = node('div'); form.append(criteria);
            ground.addEventListener('change', () => {
                facts = []; external = null; criteria.replaceChildren();
                const rule = r.exclusion_catalog[ground.value];
                if (!rule) return;
                criteria.append(text(L[`scope_${rule.scope}`]));
                for (const fact of rule.facts) facts.push([fact, check(criteria, L[`fact_${fact}`], false, true)]);
                if (ground.value === 'verified_elsewhere') {
                    external = field(criteria, L.external_transaction, 'number'); external.min = 1; external.max = 99;
                }
            });
        }
        const date = field(form, L.acted_on, 'date'); date.max = r.today;
        const reference = field(form, L.external_reference); reference.maxLength = 100;
        const reason = field(form, L.reason, 'textarea');
        form.append(text(L.private_help));
        const actual = check(form, L.actual_attestation, false, true);
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.preview);
        const preview = node('div', { 'aria-live': 'polite' });
        let generation = 0;
        const invalidate = () => { ++generation; preview.replaceChildren(); };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.append(submit); body.append(form, preview);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.isConnected || form.inert || !form.reportValidity()) return;
            task(async () => {
                const at = generation;
                const data = { version: r.version, action, acted_on: date.value, reference: reference.value,
                    reason: reason.value, confirmed: actual.checked,
                    ...(existing ? { exclusion_id: existing.exclusion_id } : { ground: ground.value,
                        facts: facts.filter(([, control]) => control.checked).map(([key]) => key),
                        external_transaction: external ? Number(external.value) : null }) };
                const reviewed = await call(body, `${encodeURIComponent(r.id)}/verification/review/`, 'POST', data);
                if (!body.isConnected || at !== generation) return;
                const proof = { ...data, operation_id: reviewed.operation_id, review_token: reviewed.review_token };
                const { controls, confirm } = confirmation({ body, form, preview, record: r, proof, back, invalidate,
                    path: `${encodeURIComponent(r.id)}/verification/confirm/` });
                preview.replaceChildren(card(L.preview, text(L[action]),
                    text(`${L.award_year}: ${yearLabel(source.year)}`),
                    existing ? exclusionCard(existing) : exclusionCard(reviewed.proposal.data),
                    ...(existing ? [text(`${L.acted_on}: ${data.acted_on}`), text(data.reference)] : []), text(data.reason)),
                    verificationSummary(reviewed.summary, r.today), controls);
                confirm.focus();
            }, submit);
        });
    }
    function verificationForm(r, action, back, existing = null) {
        const body = ui.open(L[action]), source = r.state.transactions[r.state.latest];
        body.append(button(L.back_verification, back, 'arrow-left'), text(L.verification_help),
            text(`${L.award_year}: ${yearLabel(source.year)}`));
        if (existing) body.append(card(L.retained_scope, text(`${L.person}: ${existing.person_id}`),
            text(`${L.verification}: ${existing.group}`), text(existing.reference)));
        const form = node('form', { class: 'card card-body bg-white border mb-3', autocomplete: 'off' });
        const values = {}, dateKey = { verification_request: 'requested_on', verification_void: 'voided_on',
            verification_result: 'reviewed_on', verification_report: 'reported_on' }[action];
        const date = field(form, L[dateKey], 'date'); date.max = r.today;
        if (action === 'verification_request' && existing) date.value = existing.requested_on;
        const reference = action === 'verification_void' ? null : field(form, L.external_reference);
        if (reference) { reference.maxLength = 100; if (action === 'verification_request' && existing) reference.value = existing.reference; }
        let financial = null, identity = null, aware = null, identityRequest = null, evidence = null;
        if (action === 'verification_request') {
            const group = existing?.group || source.verification;
            if (group !== 'V1') identityRequest = check(form, L.identity_requested,
                existing?.identity_requested ?? group === 'V4', group === 'V4');
        }
        if (action === 'verification_result') {
            evidence = check(form, L.existing_evidence);
            if (source.verification !== 'V4') {
                const id = `isir-${++sequence}`;
                financial = node('input', { id, type: 'checkbox', class: 'form-check-input' });
                form.append(node('div', { class: 'form-check mb-3' }, financial,
                    node('label', { for: id, class: 'form-check-label' }, r.summary.current_exclusion && ['parents', 'spouse'].includes(r.summary.current_exclusion.scope)
                        ? L.remaining_financial_attestation : L.financial_attestation)));
            }
            if (source.verification !== 'V1') {
                const id = `isir-${++sequence}`;
                identity = node('select', { id, class: 'form-select', required: true }, node('option', { value: '' }, L.choose),
                    ...[1, 2, 3, 5].map(code => node('option', { value: String(code) }, L[`identity_${code}`])));
                form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, L.identity_result), identity));
                aware = field(form, L.aware_on, 'date'); aware.max = r.today; aware.required = false;
                const update = () => {
                    const previous = r.summary.reporting?.latest_report;
                    const needed = Boolean(previous && identity.value && Number(identity.value) !== previous.code);
                    aware.required = needed; aware.closest('.mb-3').hidden = !needed;
                    if (!needed) aware.value = '';
                };
                identity.addEventListener('change', update); update();
            }
        }
        const reason = field(form, L.reason, 'textarea');
        form.append(text(L.private_help));
        const id = `isir-${++sequence}`, confirmed = node('input', { id, type: 'checkbox', class: 'form-check-input', required: true });
        form.append(node('div', { class: 'form-check mb-3' }, confirmed,
            node('label', { for: id, class: 'form-check-label' }, L.actual_attestation)));
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.preview), preview = node('div', { 'aria-live': 'polite' });
        let generation = 0;
        const invalidate = () => { ++generation; preview.replaceChildren(); };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.append(submit); body.append(form, preview);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.isConnected || form.inert || !form.reportValidity()) return;
            task(async () => {
                const at = generation;
                values[dateKey] = date.value;
                if (reference) values.reference = reference.value;
                if (action === 'verification_request') {
                    values.request_id = existing?.request_id || null;
                    values.identity_requested = identityRequest?.checked || false;
                }
                if (action === 'verification_void') values.request_id = existing.request_id;
                if (action === 'verification_result') {
                    values.financial_complete = financial?.checked || false;
                    values.identity_code = identity ? Number(identity.value) : null;
                    values.aware_on = aware?.value || null;
                    values.existing_evidence = evidence.checked;
                }
                if (action === 'verification_report') values.result_id = existing.result_id;
                const data = { ...values, version: r.version, action, reason: reason.value, confirmed: confirmed.checked };
                const response = await call(body, `${encodeURIComponent(r.id)}/verification/review/`, 'POST', data);
                if (!body.isConnected || at !== generation) return;
                const proof = { ...data, operation_id: response.operation_id, review_token: response.review_token };
                const d = response.proposal.data;
                const scope = action === 'verification_void' ? r.summary.requests.find(q => q.request_id === d.request_id) : d;
                const { controls, confirm } = confirmation({ body, form, preview, record: r, proof, back, invalidate,
                    path: `${encodeURIComponent(r.id)}/verification/confirm/` });
                preview.replaceChildren(card(L.preview, text(L[action]), text(`${L.award_year}: ${yearLabel(source.year)}`),
                    text(d[dateKey]), ...(d.reference ? [text(d.reference)] : []),
                    ...(scope?.person_id ? [text(`${L.person}: ${scope.person_id}`)] : []),
                    ...(scope?.group ? [text(`${L.verification}: ${scope.group}`)] : []),
                    ...(action === 'verification_void' ? [text(scope.reference), text(`${L.requested_on}: ${scope.requested_on}`)] : []),
                    ...(d.identity_requested !== undefined ? [text(`${L.identity_requested}: ${d.identity_requested ? L.yes : L.no}`)] : []),
                    ...(d.existing_evidence ? [text(L.existing_evidence)] : []),
                    ...(d.financial_complete !== undefined ? [text(d.financial_complete ? L.financial_complete : L.financial_pending)] : []),
                    ...(d.identity_code !== undefined && d.identity_code !== null ? [text(L[`identity_${d.identity_code}`])] : []),
                    ...(d.code ? [text(L[`identity_${d.code}`])] : []),
                    ...(d.due_on ? [text(`${L.reporting_due}: ${d.due_on}`)] : []),
                    text(response.proposal.reason)), verificationSummary(response.summary, r.today), controls);
                confirm.focus();
            }, submit);
        });
    }
    function resolutionStatus(summary) {
        return card(L.intake_checks, text(summary.intake_ready ? L.source_ready : L.source_pending),
            ...summary.blockers.map(code => text(L[`block_${code}`])));
    }
    function casePerson(r, personId) {
        return r.state.person?.person_id === personId ?
            `${r.state.person.institutional_id} · ${r.state.person.given_name} ${r.state.person.family_name}` : personId;
    }
    async function resolution(id, back, backLabel = L.back_record) {
        const body = ui.open(L.resolution_title);
        body.append(button(backLabel, back, 'arrow-left'), text(L.resolution_help));
        const r = await call(body, `${encodeURIComponent(id)}/resolution/`);
        if (!body.isConnected) return;
        if (r?.id !== id) return retire(body);
        const source = r.state.transactions[r.state.latest], done = () => resolution(id, back, backLabel);
        if (r.state.person) body.append(button(L.coordination_title,
            () => conflicts(r.state.person.person_id, done), 'collection'));
        body.append(sourceCard(source), resolutionStatus(r.resolution_summary),
            button(L.verification_title, () => verification(id, done, L.back_resolution), 'clipboard-check'));
        if (ui.can('sis:isir:resolve') && r.state.person) {
            const complete = button(L.source_clearance, () => resolutionForm(r, 'source_clearance', done), 'shield-check');
            complete.disabled = r.resolution_summary.blockers.some(code => !['c_flag_review', 'clearance_required', 'cross_year_review'].includes(code));
            body.append(node('div', { class: 'd-flex flex-wrap gap-2 mb-3' },
                button(L.conflict_opened, () => resolutionForm(r, 'conflict_opened', done), 'plus-circle'),
                complete));
        }
        const issues = card(L.issues);
        for (const issue of r.resolution_summary.issues) {
            const person = casePerson(r, issue.person_id);
            const row = card(issue.title, text(issue.years ? `${L.case_status}: ${L[`issue_${issue.status}`]}` : L[`issue_${issue.status}`]),
                text(`${L.person}: ${person}`),
                text(`${L.issue_opened_on}: ${issue.opened_on}`), text(issue.reference),
                ...(issue.decision_reference ? [text(`${L.acted_on}: ${issue.acted_on}`), text(issue.decision_reference)] : []));
            if (issue.person_id !== r.state.person?.person_id) row.firstElementChild.append(
                button(L.coordination_title, () => conflicts(issue.person_id, done), 'collection'));
            if (issue.years) {
                for (const [year, position] of Object.entries(issue.years)) {
                    const item = card(yearLabel(Number(year)), text(L[`issue_${position.status}`]),
                        text(`${L.acted_on}: ${position.acted_on}`), text(position.reference));
                    if (ui.can('sis:isir:resolve') && issue.status !== 'voided') item.firstElementChild.append(
                        node('div', { class: 'd-flex flex-wrap gap-2' },
                            button(position.status === 'open' ? L.resolve_issue : L.reopen_issue,
                                () => resolutionForm(r, 'conflict_decided', done, issue,
                                    position.status === 'open' ? 'resolved' : 'reopened', Number(year)), 'pencil-square'),
                            ...(position.status === 'open' ? [button(L.not_affected,
                                () => resolutionForm(r, 'conflict_decided', done, issue, 'not_affected', Number(year)), 'shield-check')] : [])));
                    row.firstElementChild.append(item);
                }
            } else if (ui.can('sis:isir:resolve') && issue.status !== 'voided') row.firstElementChild.append(
                button(issue.status === 'open' ? L.resolve_issue : L.reopen_issue,
                    () => resolutionForm(r, 'conflict_decided', done, issue, issue.status === 'open' ? 'resolved' : 'reopened'), 'pencil-square'));
            if (ui.can('sis:isir:resolve') && issue.status !== 'voided') row.firstElementChild.append(
                node('div', { class: 'd-flex flex-wrap gap-2' },
                    button(L.conflict_year_added, () => resolutionForm(r, 'conflict_year_added', done, issue), 'calendar-plus'),
                    button(L.void_issue, () => resolutionForm(r, 'conflict_decided', done, issue, 'voided'), 'x-circle')));
            issues.append(row);
        }
        if (!r.resolution_summary.issues.length) issues.append(text(L.no_issues));
        const completions = card(L.source_reviews);
        for (const item of r.resolution_summary.clearances) completions.append(card(item.acted_on,
            text(item.reference), text(`${L.person}: ${casePerson(r, item.person_id)}`),
            text(item.clearance_id === r.resolution_summary.current_clearance?.clearance_id ? L.current_source_review : L.retained_source_review)));
        body.append(issues, completions, text(L.resolution_history_help));
    }
    function affectedYears(form, initial) {
        const fields = node('fieldset', { class: 'border rounded p-3 mb-3' },
            node('legend', { class: 'h6 float-none w-auto px-1' }, L.affected_years), text(L.affected_years_help));
        const rows = node('div'); fields.append(rows); form.append(fields);
        const controls = new Map();
        const changed = () => form.dispatchEvent(new Event('input', { bubbles: true }));
        const add = value => {
            if (controls.size >= 20) return;
            const row = node('div', { class: 'border rounded bg-white p-2 mb-2' });
            const input = field(row, L.year_start, 'number'); input.min = 1900; input.max = 9998;
            input.value = value;
            const remove = button(L.remove_year, () => { controls.delete(row); row.remove(); changed(); }, 'dash-circle');
            row.append(remove); rows.append(row); controls.set(row, input); changed();
        };
        add(String(initial));
        fields.append(button(L.add_year, () => add(''), 'plus-circle'));
        return () => [...controls.values()].map(input => Number(input.value));
    }
    async function conflicts(person, back, after = null) {
        const body = ui.open(L.coordination_title);
        body.append(button(L.back_record, back, 'arrow-left'), text(L.coordination_help));
        const r = await call(body, `people/${encodeURIComponent(person)}/conflicts/${after ? `?after=${encodeURIComponent(after)}` : ''}`);
        if (!body.isConnected) return;
        if (r?.person?.person_id !== person || !exactPage(r, after, r.issues, row => row?.issue?.issue_id)) return retire(body);
        body.append(card(L.person, text(`${r.person.institutional_id} · ${r.person.given_name} ${r.person.family_name}`)));
        const done = () => conflicts(person, back, after);
        const related = card(L.related_applications);
        for (const source of r.applications) related.append(card(`${yearLabel(source.year)} · ${L.transaction} ${source.number}`,
            text(source.currently_matched ? L.matched : L.historical_match),
            button(L.view_source_case, () => resolution(source.id, done, L.back_coordination), 'box-arrow-in-right')));
        if (!r.applications.length) related.append(text(L.no_related_applications));
        const issues = card(L.coordinated_issues);
        for (const { application_id: application, issue } of r.issues) {
            const years = issue.years || { [issue.year]: { status: issue.status } };
            issues.append(card(issue.title, text(L[`issue_${issue.status}`]),
                ...Object.entries(years).map(([year, position]) => text(`${yearLabel(Number(year))} · ${L[`issue_${position.status}`]}`)),
                text(issue.reference), button(L.view_source_case, () => resolution(application, done, L.back_coordination), 'journal-check')));
        }
        if (!r.issues.length) issues.append(text(L.no_issues));
        if (r.next_after) issues.append(button(L.more, () => conflicts(person, back, r.next_after), 'chevron-right'));
        body.append(issues, related);
    }
    function resolutionForm(r, action, back, issue = null, decision = null, reviewYear = null) {
        const title = decision ? { resolved: L.resolve_issue, reopened: L.reopen_issue, voided: L.void_issue, not_affected: L.not_affected }[decision] : L[action];
        const body = ui.open(title);
        const source = r.state.transactions[r.state.latest];
        body.append(button(L.back_resolution, back, 'arrow-left'), text(L.resolution_help),
            sourceCard(source), resolutionStatus(r.resolution_summary));
        if (issue) body.append(card(L.retained_issue, text(issue.title), text(`${L.person}: ${casePerson(r, issue.person_id)}`),
            text(`${L.issue_opened_on}: ${issue.opened_on}`), text(issue.reference)));
        const form = node('form', { class: 'card card-body bg-white border mb-3', autocomplete: 'off' });
        const acted = field(form, L.acted_on, 'date'); acted.max = r.today;
        if (issue) acted.min = issue.acted_on;
        if (action === 'source_clearance') acted.min = source.processed_on;
        const reference = field(form, L.external_reference); reference.maxLength = 100;
        const summary = action === 'conflict_opened' ? field(form, L.issue_title) : null;
        if (summary) summary.maxLength = 120;
        const years = summary ? affectedYears(form, source.year) : null;
        const additionalYear = action === 'conflict_year_added' ? field(form, L.year_start, 'number') : null;
        if (additionalYear) { additionalYear.min = 1900; additionalYear.max = 9998; }
        if (reviewYear !== null) form.append(text(`${L.award_year}: ${yearLabel(reviewYear)}`), text(L.year_review_help));
        const cFlag = action === 'source_clearance' && source.c_flag ? check(form, L.c_attestation, false, true) : null;
        const reason = field(form, L.reason, 'textarea');
        form.append(text(L.private_help));
        const confirmed = check(form, L.actual_attestation, false, true);
        const submit = node('button', { type: 'submit', class: 'btn btn-primary' }, L.preview);
        const preview = node('div', { 'aria-live': 'polite' });
        let generation = 0;
        const invalidate = () => { ++generation; preview.replaceChildren(); };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.append(submit); body.append(form, preview);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.isConnected || form.inert || !form.reportValidity()) return;
            task(async () => {
                const at = generation, data = { version: r.version, action, reason: reason.value,
                    confirmed: confirmed.checked, acted_on: acted.value, reference: reference.value };
                if (summary) { data.title = summary.value; data.affected_years = years(); }
                if (issue) data.issue_id = issue.issue_id;
                if (decision) data.decision = decision;
                if (reviewYear !== null) data.review_year = reviewYear;
                if (additionalYear) data.review_year = Number(additionalYear.value);
                if (action === 'source_clearance') data.c_resolved = cFlag?.checked || false;
                const response = await call(body, `${encodeURIComponent(r.id)}/resolution/review/`, 'POST', data);
                if (!body.isConnected || at !== generation) return;
                const proof = { ...data, operation_id: response.operation_id, review_token: response.review_token };
                const d = response.proposal.data;
                const { controls, confirm } = confirmation({ body, form, preview, record: r, proof, back, invalidate,
                    path: `${encodeURIComponent(r.id)}/resolution/confirm/` });
                preview.replaceChildren(card(L.preview, text(title), text(`${L.award_year}: ${yearLabel(d.year)}`),
                    text(`${L.person}: ${casePerson(r, d.person_id)}`), text(`${L.acted_on}: ${d.acted_on}`), text(d.reference),
                    ...(d.title ? [text(d.title)] : []), ...(issue ? [text(issue.title)] : []),
                    ...(d.affected_years ? [text(`${L.affected_years}: ${d.affected_years.map(yearLabel).join(', ')}`)] : []),
                    ...(d.review_year ? [text(`${L.review_year}: ${yearLabel(d.review_year)}`)] : []),
                    ...(d.decision ? [text(L[`issue_${d.decision}`])] : []),
                    ...(d.c_resolved ? [text(L.c_attestation)] : []), text(response.proposal.reason)),
                    resolutionStatus(response.resolution_summary), controls);
                confirm.focus();
            }, submit);
        });
    }
    return { open, conflicts };
};
