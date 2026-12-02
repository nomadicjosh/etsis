/* Federal wire bytes remain in private custody. Page state contains reviewed metadata and proofs only. */
window.createFederalExchanges = ui => {
    'use strict';
    const { node, request, requestFile, can, openDrawer, labels: t } = ui;
    const base = '/sis/federal-exchanges/';
    const sensitive = () => can('sis:aid:exchange:submit') && can('sis:person:ssn:read');
    const submit = () => can('sis:aid:exchange:submit');
    const money = amount => new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(amount / 100);
    const text = value => node('p', { class: 'mb-2 text-break' }, String(value));
    const title = label => node('h3', { class: 'h5', tabindex: '-1' }, label);
    const actions = (...children) => node('div', { class: 'd-flex flex-wrap gap-2 my-3' }, ...children);
    let body = null, epoch = 0, busyRoot = null, sequence = 0, student = null, year = null, back = null;
    let inventory = null, award = null, record = null, pending = null;
    let queueYear = 2027, queueFilter = 'pending', queueAfter = null, queuePrevious = [], queueClose = null;
    let fromQueue = false, queueMode = 'files';
    function closeQueue() {
        const close = queueClose;
        ++epoch; pending = record = inventory = award = null; student = year = null;
        queueAfter = null; queuePrevious = []; queueClose = null; fromQueue = false;
        body.replaceChildren(); close?.();
    }
    const valid = (root, ticket) => root === body && root.isConnected && ticket === epoch;
    const button = (label, run, primary = false) => node('button', {
        type: 'button', class: `btn ${primary ? 'btn-primary' : 'btn-outline-primary'}`, onclick: () => work(run)
    }, label);
    function message(value) {
        const target = body?.querySelector('[data-federal-status]');
        if (target) { target.textContent = value; target.focus(); }
    }
    function frame(label, contents, navigation = null, intro = t.intro) {
        body.replaceChildren(title(label), ...(intro ? [text(intro)] : []), node('p', {
            id: `federal-status-${++sequence}`, 'data-federal-status': '', role: 'status', 'aria-live': 'polite',
            tabindex: '-1', class: 'text-break'
        }), ...(navigation ? [actions(navigation)] : []), ...contents);
        body.querySelector('h3').focus();
    }
    async function work(run) {
        if (!body?.isConnected || busyRoot === body) return;
        const root = body;
        busyRoot = root; root.setAttribute('aria-busy', 'true');
        root.querySelectorAll('button').forEach(control => { control.disabled = true; });
        try { await run(); }
        catch (error) {
            if (root !== body || !root.isConnected) return;
            if ([401, 403].includes(error.status)) {
                ++epoch; pending = null; record = null; inventory = null; award = null;
                queueAfter = null; queuePrevious = [];
                queueClose = null; fromQueue = false;
                frame(t.title, []); message(t.denied);
            } else {
                message((error.fields || []).map(f => f.message).join(' ') || error.message || t.failure);
                for (const field of error.fields || []) {
                    const input = typeof field.field === 'string' ? root.querySelector(`[name="${CSS.escape(field.field)}"]`) : null;
                    if (input) {
                        input.setAttribute('aria-invalid', 'true');
                        input.setAttribute('aria-describedby', root.querySelector('[data-federal-status]').id);
                    }
                }
            }
        } finally {
            if (busyRoot === root) busyRoot = null;
            root.removeAttribute('aria-busy');
            if (root === body) root.querySelectorAll('button').forEach(control => { control.disabled = false; });
        }
    }
    const details = entries => node('dl', { class: 'text-break' }, ...entries.flatMap(([label, value]) => [
        node('dt', {}, label), node('dd', {}, String(value))]));
    async function loadQueue(after = null) {
        const root = body, ticket = ++epoch;
        queueAfter = after; inventory = award = record = pending = null;
        student = year = null;
        const form = node('form'), results = node('div'), navigation = node('div');
        const field = (label, control) => {
            const id = `federal-queue-${++sequence}`; control.id = id;
            form.append(node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label text-break' }, label), control));
            return control;
        };
        const allId = `federal-queue-${++sequence}`;
        const all = node('input', { id: allId, type: 'checkbox', class: 'form-check-input', checked: queueYear === null });
        form.append(node('div', { class: 'form-check mb-3' }, all,
            node('label', { for: allId, class: 'form-check-label text-break' }, t.queue_all_years)));
        const selectedYear = field(t.year, node('input', { type: 'number', class: 'form-control', min: 2000, max: 2200,
            required: true, value: String(queueYear ?? 2027), disabled: queueYear === null }));
        const selectedMode = field(t.queue_view, node('select', { class: 'form-select', required: true },
            ...Object.entries(t.queue_views).map(([value, label]) => node('option', { value }, label))));
        selectedMode.value = queueMode;
        const selectedFilter = field(t.queue_filter, node('select', { class: 'form-select', required: true }));
        const filterChoices = mode => Object.entries(mode === 'reporting' ? t.reporting_filters : t.queue_filters)
            .map(([value, label]) => node('option', { value }, label));
        selectedFilter.replaceChildren(...filterChoices(queueMode));
        selectedFilter.value = queueFilter;
        selectedMode.addEventListener('change', () => {
            selectedFilter.replaceChildren(...filterChoices(selectedMode.value)); selectedFilter.value = 'pending';
        });
        form.append(node('button', { type: 'submit', class: 'btn btn-primary mb-3' }, t.queue_load));
        const changed = () => { ++epoch; selectedYear.disabled = all.checked; results.replaceChildren(); navigation.replaceChildren(); };
        form.addEventListener('input', changed); form.addEventListener('change', changed);
        form.addEventListener('submit', event => {
            event.preventDefault(); if (!form.reportValidity()) return;
            return work(async () => {
                queueYear = all.checked ? null : Number(selectedYear.value); queueFilter = selectedFilter.value;
                queueMode = selectedMode.value;
                queuePrevious = []; await loadQueue(null);
            });
        });
        frame(t.queue_title, [text(t.queue_help), form, results, navigation], button(t.queue_close, closeQueue), null);
        const query = new URLSearchParams({ filter: queueFilter });
        if (queueYear !== null) query.set('year', queueYear);
        if (after) query.set('after', after);
        const reporting = queueMode === 'reporting';
        const result = await request(`${base}${reporting ? 'reporting-queue' : 'queue'}/?${query}`);
        if (!valid(root, ticket)) return;
        if (result.year !== queueYear || result.filter !== queueFilter) throw new Error(t.queue_changed);
        if (!result.items.length) results.append(text(result.next_after ? t.queue_more_empty : t.queue_empty));
        for (const item of result.items) results.append(node('section', { class: 'border rounded bg-white p-3 my-3 text-break' },
            node('h4', { class: 'h6' }, `${item.student.name} · ${item.student.institutional_id}`),
            details([[t.year, `${item.year}–${String(item.year + 1).slice(-2)}`], ...(reporting
                ? [...Object.entries(item.counts).map(([kind, count]) => [t.reporting_counts[kind], count]),
                    ...(item.initial_reporting_due_on ? [[t.reporting_initial_due, item.initial_reporting_due_on]] : [])]
                : [[t.queue_filter, t.queue_kinds[item.queue_kind]],
                [t.result, t.statuses[item.status]], [t.queue_purpose, t.kinds[item.purpose === 'origination' ? 'prepare' : 'disbursement']],
                [t.document_id, item.document_id], [t.transport, item.transport === 'saig' ? t.saig : item.transport],
                [t.prepared_on, item.prepared_on]])]),
            button(reporting ? t.reporting_open : `${t.queue_open} · ${item.document_id}`, async () => {
                student = item.student_id; year = item.year; back = () => loadQueue(queueAfter);
                if (await loadInventory()) {
                    if (reporting) {
                        if (award.id !== item.id) throw new Error(t.queue_changed);
                        return;
                    }
                    if (!inventory.items.some(file => file.id === item.id)) throw new Error(t.queue_changed);
                    await loadFile(item.id);
                }
            })));
        if (queuePrevious.length) navigation.append(button(t.queue_previous, async () => {
            const previous = queuePrevious.pop(); await loadQueue(previous);
        }));
        if (result.next_after) navigation.append(button(t.queue_next, async () => {
            queuePrevious.push(queueAfter); await loadQueue(result.next_after);
        }));
        navigation.append(button(t.refresh, () => loadQueue(queueAfter)));
    }
    function preview(p, masked = false) {
        const entries = [[t.year, `${p.year}–${String(p.year + 1).slice(-2)}`], [t.amount, money(p.amount_minor)],
            [t.attendance_cost, money(p.attendance_cost_minor)], [t.fps_transaction, p.fps_transaction_number],
            [t.enrollment_date, p.enrollment_date], [t.student_eligibility_code, t.eligibility_codes[p.student_eligibility_code] || t.unknown],
            [t.verification_status, t[`verification_${p.verification_status.toLowerCase() || 'blank'}`]]];
        if (masked && p.ssn_last_four) entries.push([t.masked_identity, `•••• ${p.ssn_last_four}`]);
        return node('section', { class: 'border rounded bg-white p-3 mb-3' }, details(entries), ...(p.no_disbursements ? [text(t.no_disbursements)] : [text(t.report_intro), details([
                [t.report_previous_sequence, p.disbursement.previous_sequence ?? t.report_initial],
                ...['number', 'sequence', 'disbursed_on', 'period_starts_on', 'period_ends_on', 'awareness_on', 'reporting_due_on', 'reviewed_on', 'timezone']
                    .map(key => [t[`report_${key}`], p.disbursement[key]]),
                ...['gross_minor', 'reduced_minor', 'amount_minor'].map(key => [t[`report_${key}`], money(p.disbursement[key])]),
                [t.report_timeliness, t.report_timing[p.disbursement.timeliness]]])]));
    }
    function fileSummary(item) {
        return node('section', { class: 'border rounded bg-white p-3 mb-3' },
            node('h4', { class: 'h6' }, t.statuses[item.status] || t.unknown),
            details([[t.document_id, item.file.external_id], [t.message_class, item.file.message_class],
                [t.schema_protocol, item.file.protocol || t.unknown],
                [t.transport, item.transport === 'saig' ? t.saig : item.transport], [t.prepared_on, item.prepared_on],
                [t.version, item.version]]),
            ...(item.rejection_resolution_current === null ? [] :
                [text(item.rejection_resolution_current ? t.rejection_current : t.rejection_stale)]),
            ...(item.retry_resolution_current === null ? [] :
                [text(item.retry_resolution_current ? t.retry_current : t.retry_stale)]),
            ...(item.correction_reconciliation_current == null ? [] :
                [text(item.correction_reconciliation_current ? t.correction_current : t.correction_stale)]),
            ...(item.web_reconciliation_current === null ? [] :
                [text(item.web_reconciliation_current ? t.web_current : t.web_stale)]));
    }
    function checkpoints() {
        return inventory.items.flatMap(file => file.purpose === 'disbursement' && file.status !== 'released'
            ? [{ ...(file.school_checkpoint || {}), id: file.id, source_kind: 'school', origin_id: file.reporting.origin_id,
                number: file.preview.disbursement.number, sequence: file.preview.disbursement.sequence,
                credit_ids: file.reporting.credit_ids, reporting: file.school_checkpoint?.reporting || file.reporting, status: file.status }]
            : file.web_checkpoints.map(checkpoint => ({ ...checkpoint, status: file.status })));
    }
    function checkpointLabel(source) {
        return `${t.report_number} ${source.number} · ${t.report_sequence} ${source.sequence} · ${source.source_kind === 'web' ? t.web_result : t.statuses[source.status]} · ${source.id}`;
    }
    async function loadInventory() {
        const root = body, ticket = ++epoch, query = new URLSearchParams({ student_id: student, year });
        const result = await request(`${base}?${query}`);
        const financial = await request(`/sis/pell-awards/?${query}`);
        if (!valid(root, ticket)) return;
        inventory = result; award = financial; pending = null; record = null;
        const contents = [title(t.inventory)];
        if (inventory.disbursements.length) {
            contents.push(title(t.disbursements), text(t.disbursements_help));
            for (const credit of inventory.disbursements) contents.push(node('section', { class: 'border rounded p-3 mb-3' },
                details([[t.credit, credit.credit_id], [t.disbursed_on, `${credit.disbursed_on} · ${credit.timezone}`],
                    [t.period_dates, `${credit.period_starts_on} – ${credit.period_ends_on}`],
                    ...['gross_minor', 'reduced_minor', 'net_minor'].map(key => [t[key], money(credit[key])]),
                    [t.reporting_due_on, credit.reporting_due_on],
                    ...credit.reductions.map(r => [t.reduction_on, `${r.posted_on} · ${r.timezone} · ${money(r.amount_minor)}`])])));
            contents.push(text(t.reconciliation_help));
        }
        if (sensitive() && inventory.disbursements.length === 0 && award.summary?.status === 'authorized' && award.sources_current && !award.federal_blocked &&
            award.version === inventory.award_version && award.version < 64 && inventory.items.length < 16) {
            contents.push(actions(button(t.prepare, () => editor('prepare'), true)));
        } else if (sensitive()) contents.push(text(t.unavailable));
        if (sensitive() && inventory.disbursements.length && award.version === inventory.award_version &&
            award.version < 64 && inventory.items.length < 63 && inventory.items.some(f => f.purpose === 'origination' && f.origination_accepted)) {
            contents.push(actions(button(t.report_prepare, () => editor('disbursement'), true)));
        }
        if (!inventory.items.length) contents.push(text(t.empty));
        for (const item of inventory.items) contents.push(fileSummary(item), button(t.open, () => loadFile(item.id)));
        contents.push(actions(button(t.refresh, loadInventory)));
        frame(t.title, contents, button(fromQueue ? t.queue_back : t.back, back),
            inventory.disbursements.length ? t.reporting_inventory_intro : t.intro);
        return true;
    }
    function responseSummary(result) {
        const list = node('ul', { class: 'text-break' });
        for (const row of result.records) list.append(node('li', {},
            `${t.record_kinds[row.kind] || t.record} · ${row.position} · ${t.codes[row.code] || t.unknown}${row.previous_sequence != null ? ` · ${t.report_previous_sequence}: ${row.previous_sequence}` : ''}`));
        return node('section', { class: 'border rounded bg-white p-3 my-3' }, node('h4', { class: 'h6' }, t.result),
            details([[t.result, t.outcomes[result.status] || t.unknown],
                [t.document_result, result.document_status == null ? t.not_reported : t.codes[result.document_status] || t.unknown],
                [t.document_edits, result.document_edits.length ? result.document_edits.map(code => code || t.unknown).join(', ') : t.not_reported],
                [t.unmatched, result.unmatched_records]]), list, ...(result.correction ? [correctionSummary(result.correction)] : []));
    }
    function qualifiableWebResponse(observation) {
        const result = observation.result, c = result.checkpoint;
        return result.status === 'accepted' && c.actual === true && c.sequence >= 66 && c.sequence <= 90 &&
            ['previous_sequence', 'amount_minor', 'disbursed_on', 'period_starts_on', 'period_ends_on']
                .every(key => c[key] !== null);
    }
    function webSummary(result) {
        const c = result.checkpoint, known = value => value === null ? t.not_reported : value;
        const list = node('ul', { class: 'text-break' }, ...result.records.map(row =>
            node('li', {}, `${t.record_kinds[row.kind]} · ${t.codes[row.code] || t.unknown}`)));
        return node('section', { class: 'border rounded bg-white p-3 my-3' }, node('h4', { class: 'h6' }, t.web_result),
            text(result.status === 'accepted' ? t.web_accepted : t.web_review),
            details([[t.web_document, result.document_id], [t.web_process_on, known(result.process_on)],
                [t.document_result, t.codes[result.document_status] || t.not_reported],
                [t.document_edits, result.document_edits.length ? result.document_edits.map(code => code || t.unknown).join(', ') : t.not_reported],
                [t.report_number, c.number], [t.web_sequence, known(c.sequence)],
                [t.report_previous_sequence, known(c.previous_sequence)],
                [t.web_amount, c.amount_minor === null ? t.not_reported : money(c.amount_minor)],
                [t.report_disbursed_on, known(c.disbursed_on)],
                [t.web_actual, c.actual === null ? t.not_reported : c.actual ? t.web_true : t.web_false]]), list,
            ...(result.correction ? [correctionSummary(result.correction)] : []));
    }
    function correctionSummary(correction) {
        const v = correction.values, p = v.reporting?.program;
        const entries = [[t.result, t.correction_statuses[correction.status]],
            [t.web_process_on, correction.process_on ?? t.not_reported],
            ...['number', 'sequence', 'previous_sequence', 'disbursed_on', 'period_starts_on', 'period_ends_on']
                .map(key => [t[`report_${key}`], v[key] ?? t.not_reported]),
            [t.report_amount_minor, v.amount_minor === null ? t.not_reported : money(v.amount_minor)],
            [t.web_actual, v.actual === null ? t.not_reported : v.actual ? t.web_true : t.web_false],
            ...['enrollment_school_code', 'enrollment_status', 'enrollment_intensity']
                .map(key => [t[key], v.reporting?.[key] ?? t.not_reported]),
            ...['cip_code', 'credential', 'special', 'length_unit', 'length', 'academic_weeks']
                .map(key => [t[key], p?.[key] ?? t.not_reported])];
        if (correction.echo_conflicts.length) entries.push([t.correction_echo, t.correction_statuses.contradictory]);
        return node('section', { class: 'border rounded p-3 my-3' },
            node('h4', { class: 'h6' }, t.correction_values), details(entries));
    }
    function webQualification(action) {
        const p = action.preview;
        return node('section', { class: 'border rounded p-3 my-3' }, node('h4', { class: 'h6' }, t[action.kind]),
            details([[action.kind === 'reconcile_correction' ? t.response_id : t.web_id, action.web_id || action.response_id], [t.previous_id, action.previous_id ?? t.web_opening],
                [t.last_school_sequence, action.last_school_sequence],
                ...['number', 'sequence', 'previous_sequence', 'disbursed_on', 'period_starts_on', 'period_ends_on', 'timezone']
                    .map(key => [t[`report_${key}`], p[key] ?? t.not_reported]),
                ...['gross_minor', 'reduced_minor', 'amount_minor'].map(key => [t[`report_${key}`], money(p[key])]),
                [t.credit_ids, action.credit_ids.join(', ')]]), text(t[`${action.kind}_help`]),
            ...(action.kind === 'reconcile_correction' ? [text(t.correction_sources[action.source_kind]),
                correctionSummary({ status: 'complete', process_on: null, echo_conflicts: [],
                    values: { ...p, actual: true } })] : []));
    }
    async function loadFile(id, before = null) {
        const root = body, ticket = ++epoch;
        const result = await request(`${base}${encodeURIComponent(id)}/${before ? `?before=${before}` : ''}`);
        if (!valid(root, ticket)) return;
        record = result; pending = null;
        const contents = [fileSummary(record), preview(record.preview)];
        if (submit() && record.version < 64) {
            const controls = [], handoff = ['prepared', 'handed_off'].includes(record.status);
            if (sensitive() && record.purpose === 'origination') controls.push(button(t.web_response, () => editor('web_response')));

            if (sensitive() && handoff && record.transport === 'saig') controls.push(button(t.handoff, () => editor('handoff')));
            if (record.status !== 'prepared') {
                controls.push(button(t.transfer, () => editor('transfer')));
                if (sensitive()) controls.push(button(t.response, () => editor('response')));
            }
            if (can('sis:aid:exchange:resolve') && record.purpose === 'origination' && record.origination_accepted && record.web_reconciliation_current !== true &&
                record.web_responses.some(qualifiableWebResponse)) {
                controls.push(button(t.reconcile_web, () => editor('reconcile_web')));
            }
            if (can('sis:aid:exchange:resolve') && record.correction_reconciliation_current !== true &&
                record.correction_sources?.some(o => o.qualifiable)) {
                controls.push(button(t.reconcile_correction, () => editor('reconcile_correction')));
            }
            if (can('sis:aid:exchange:resolve') && record.purpose === 'origination' && record.rejection_level !== null && record.status === 'review_required') {
                controls.push(button(t.resolve_rejection, () => editor('resolve_rejection')));
            }
            if (can('sis:aid:exchange:resolve') && record.purpose === 'disbursement' &&
                (record.status === 'review_required' || (record.status === 'resolved_retry' && !record.retry_resolution_current))) {
                controls.push(button(t.resolve_retry, () => editor('resolve_retry')));
            }
            if (can('sis:aid:exchange:resolve') && handoff) controls.push(button(t.release, () => editor('release')));
            if (controls.length) contents.push(actions(...controls));
            if (record.transport !== 'saig' && handoff) contents.push(text(t.provider));
        }
        if (sensitive() && record.status === 'handed_off') contents.push(actions(button(t.download, async () => {
            await requestFile(`${base}${record.id}/download/`, {}, `${record.file.message_class}-${record.id}.xml`, {
                type: 'application/xml', maximum: 32768
            });
            if (body === root && root.isConnected) message(t.downloaded);
        })));
        if (record.status === 'handed_off' && sensitive()) contents.push(text(t.download_help));
        contents.push(title(t.history));
        for (const item of record.history) {
            const a = item.action;
            const entries = [[t.version, item.version], [t.action_on, item.on], [t.recorded_at, item.recorded_at]];
            if (a.reference) entries.push([t.reference, a.reference]);
            if (a.received_on) entries.push([t.received_on, a.received_on]);
            if (a.occurred_on) entries.push([t.occurred_on, a.occurred_on]);
            if (a.accepted_id) entries.push([t.accepted_id, a.accepted_id]);
            if (a.file) entries.push([t.schema_protocol, a.file.protocol || t.unknown]);
            contents.push(node('article', { class: 'border rounded bg-white p-3 mb-3' },
                node('h4', { class: 'h6' }, t.kinds[a.kind] || t.unknown), details(entries), text(item.reason),
                ...(a.result ? [a.kind === 'web_response' ? webSummary(a.result) : responseSummary(a.result)] : []),
                ...(['reconcile_web', 'reconcile_correction'].includes(a.kind) ? [webQualification(a)] : [])));
        }
        contents.push(actions(button(t.refresh, () => loadFile(id))));
        if (record.next_before) contents.push(button(t.more, () => loadFile(id, record.next_before)));
        frame(t.title, contents, fromQueue ? actions(button(t.queue_back, () => loadQueue(queueAfter)),
            button(t.back_files, loadInventory)) : button(t.back_files, loadInventory));
    }
    function editor(kind, values = {}) {
        ++epoch; pending = null;
        const preparing = ['prepare', 'disbursement'].includes(kind);
        const form = node('form', { class: 'border rounded bg-white p-3' }), controls = {};
        const field = (key, control, help = '', parent = form) => {
            const id = `federal-field-${++sequence}`; control.id = id; control.name = key; controls[key] = control;
            if (values[key] != null) control.value = values[key];
            const row = node('div', { class: 'mb-3' }, node('label', { for: id, class: 'form-label' }, t[key]), control);
            if (help) { control.dataset.help = `${id}-help`; control.setAttribute('aria-describedby', control.dataset.help);
                row.append(node('p', { id: control.dataset.help, class: 'form-text' }, help)); }
            parent.append(row); return control;
        };
        const input = (key, type = 'text', maximum = 200, help = '', parent = form) => field(key,
            node('input', { type, class: 'form-control', maxlength: String(maximum), required: true, autocomplete: 'off' }), help, parent);
        const choice = (key, options, required = true, parent = form) => field(key, node('select', { class: 'form-select', required },
            node('option', { value: '' }, required ? t.choose : t.verification_blank),
            ...Object.entries(options).map(([value, label]) => node('option', { value }, label))), '', parent);
        const check = (key, label = t[key]) => {
            const id = `federal-field-${++sequence}`, control = node('input', {
                id, name: key, type: 'checkbox', class: 'form-check-input', required: true
            }); controls[key] = control;
            form.append(node('div', { class: 'form-check mb-3' }, control, node('label', { for: id, class: 'form-check-label' }, label)));
        };
        if (kind === 'prepare') {
            const source = choice('source_id', Object.fromEntries(award.definition.periods.map(p => [p.source.id,
                `${p.source.starts_on} – ${p.source.ends_on} · ${money(p.amount_minor)}`])));
            if (!values.source_id && award.definition.periods.length === 1) source.value = award.definition.periods[0].source.id;
            form.append(text(t.source_help)); input('enrollment_date', 'date', 10);
            const eligibility = choice('student_eligibility_code', t.eligibility_codes);
            choice('verification_status', { V: t.verification_v, S: t.verification_s, W: t.verification_w }, false);
            form.append(text(t.verification_help));
            const atb = node('fieldset', { class: 'border rounded p-3 mb-3' }, node('legend', { class: 'float-none w-auto px-1 fs-6' }, t.atb_help));
            form.append(atb);
            const administrator = choice('atb_administrator', { '01': '01', '02': '02' }, true, atb);
            const test = input('atb_test', 'text', 2, '', atb); test.pattern = '[0-9]{2}'; test.inputMode = 'numeric';
            const state = choice('atb_state', Object.fromEntries(['CA', 'IA', 'IL', 'MN', 'MS', 'WA', 'WI'].map(c => [c, c])), true, atb);
            const completed = input('atb_completed_on', 'date', 10, '', atb);
            const relevant = () => {
                const tested = ['01', '12'].includes(eligibility.value), stateProcess = eligibility.value === '03';
                atb.hidden = !tested && !stateProcess;
                for (const [control, enabled] of [[administrator, tested], [test, tested], [state, stateProcess], [completed, tested || stateProcess]]) {
                    control.disabled = !enabled; control.required = enabled; control.parentElement.hidden = !enabled;
                    if (!enabled) control.value = '';
                }
            };
            eligibility.addEventListener('change', () => {
                for (const control of [administrator, test, state, completed]) control.value = '';
                relevant();
            });
            relevant();
        } else if (kind === 'disbursement') {
            form.append(text(t.report_intro));
            choice('origin_id', Object.fromEntries(inventory.items.filter(f => f.purpose === 'origination' && f.origination_accepted)
                .map(f => [f.id, f.file.external_id])));
            const previous = choice('previous_id', { __new: t.report_initial, ...Object.fromEntries(
                checkpoints().map(source => [source.id, checkpointLabel(source)])) });
            input('number', 'number', 2); controls.number.min = '1'; controls.number.max = '20'; controls.number.step = '1';
            const credits = field('credit_ids', node('select', { class: 'form-select', required: true, multiple: true, size: '5' },
                ...inventory.disbursements.map(c => node('option', { value: c.credit_id },
                    `${c.disbursed_on} · ${money(c.net_minor)} · ${c.credit_id}`))), t.report_credit_help);
            if (values.credit_ids) for (const option of credits.options) option.selected = values.credit_ids.includes(option.value);
            input('enrollment_school_code', 'text', 8, t.report_school_help).pattern = '[0-9]{8}';
            choice('enrollment_status', t.report_enrollment_statuses);
            input('enrollment_intensity', 'number', 3); controls.enrollment_intensity.min = '0'; controls.enrollment_intensity.max = '100'; controls.enrollment_intensity.step = '1';
            input('cip_code', 'text', 7).pattern = '[0-9]{2}\\.[0-9]{4}';
            const cipYear = choice('cip_year', { 2020: '2020' }); cipYear.value = '2020';
            choice('credential', t.report_credentials); choice('special', t.report_specials);
            choice('length_unit', t.report_length_units);
            for (const key of ['length', 'academic_weeks']) input(key, 'text', 7).pattern = '(0|[1-9][0-9]{0,2})\\.[0-9]{3}';
            input('awareness_on', 'date', 10, t.report_awareness_help);
            previous.addEventListener('change', () => {
                const source = checkpoints().find(source => source.id === previous.value);
                if (!source) return;
                controls.origin_id.value = source.origin_id; controls.number.value = source.number;
                for (const key of ['enrollment_school_code', 'enrollment_status', 'enrollment_intensity']) controls[key].value = source.reporting?.[key] ?? '';
                for (const key of ['cip_code', 'credential', 'special', 'length_unit', 'length', 'academic_weeks']) controls[key].value = source.reporting?.program[key] ?? '';
                controls.cip_year.value = '2020';
                for (const option of credits.options) option.selected = source.credit_ids.includes(option.value);
            });
        } else if (kind === 'reconcile_web') {
            form.append(text(t.reconcile_web_help));
            const web = choice('web_id', Object.fromEntries(record.web_responses.filter(qualifiableWebResponse)
                .map(o => [o.id, `${o.document_id} · ${t.report_number} ${o.result.checkpoint.number} · ${t.web_sequence} ${o.result.checkpoint.sequence}`])));
            choice('previous_id', { __new: t.web_opening, ...Object.fromEntries(checkpoints().map(source => [source.id, checkpointLabel(source)])) });
            const credits = field('credit_ids', node('select', { class: 'form-select', required: true, multiple: true, size: '5' },
                ...inventory.disbursements.map(c => node('option', { value: c.credit_id },
                    `${c.disbursed_on} · ${money(c.net_minor)} · ${c.credit_id}`))), t.report_credit_help);
            if (values.credit_ids) for (const option of credits.options) option.selected = values.credit_ids.includes(option.value);
            const school = input('last_school_sequence', 'number', 2, t.web_school_help);
            school.min = '0'; school.max = '65'; school.step = '1';
            web.addEventListener('change', () => {
                const known = record.web_checkpoints.find(c => c.id === web.value);
                controls.previous_id.value = known ? known.previous_id ?? '__new' : '';
                school.value = known?.last_school_sequence ?? '';
                for (const option of credits.options) option.selected = known?.credit_ids.includes(option.value) ?? false;
            });
        } else if (kind === 'reconcile_correction') {
            form.append(text(t.reconcile_correction_help));
            const sources = record.correction_sources.filter(o => o.qualifiable);
            const response = choice('response_id', Object.fromEntries(sources.map(o => [o.id,
                `${t.correction_sources[o.source_kind]} · ${o.document_id} · ${t.report_sequence} ${o.correction.values.sequence}`])));
            const sourceKind = choice('source_kind', t.correction_sources);
            const previous = choice('previous_id', { __new: t.web_opening,
                ...Object.fromEntries(checkpoints().filter(c => c.id !== record.id).map(c => [c.id, checkpointLabel(c)])) });
            const credits = field('credit_ids', node('select', { class: 'form-select', required: true, multiple: true, size: '5' },
                ...inventory.disbursements.map(c => node('option', { value: c.credit_id },
                    `${c.disbursed_on} · ${money(c.net_minor)} · ${c.credit_id}`))), t.report_credit_help);
            if (values.credit_ids) for (const option of credits.options) option.selected = values.credit_ids.includes(option.value);
            const school = input('last_school_sequence', 'number', 2, t.web_school_help);
            school.min = '0'; school.max = '65'; school.step = '1';
            const shown = node('div', { 'aria-live': 'polite' }); form.append(shown);
            const update = () => {
                const selected = sources.find(o => o.id === response.value);
                shown.replaceChildren(...(selected ? [correctionSummary(selected.correction)] : []));
                sourceKind.value = selected?.source_kind ?? '';
                if (selected?.source_kind === 'school') {
                    school.value = selected.correction.values.sequence;
                    previous.value = record.reporting.previous_id ?? '__new';
                    for (const option of credits.options) option.selected = record.reporting.credit_ids.includes(option.value);
                }
            };
            response.addEventListener('change', update); update();
        } else if (kind === 'resolve_retry') {
            form.append(text(t.resolve_retry_help));
            choice('accepted_id', Object.fromEntries(inventory.items.filter(f => f.purpose === 'disbursement' &&
                f.status === 'accepted' && f.reporting?.number === record.reporting.number &&
                f.preview.disbursement.sequence === record.preview.disbursement.sequence).map(f => [f.id,
                    `${t.report_number} ${f.preview.disbursement.number} · ${t.report_sequence} ${f.preview.disbursement.sequence} · ${f.file.external_id}`])));
        } else if (['response', 'web_response'].includes(kind)) {
            form.append(text(kind === 'web_response' ? t.web_response_help : t.response_help));
            const upload = field('response_file', node('input', { type: 'file', accept: '.xml,application/xml,text/xml', class: 'form-control', required: true }));
            upload.name = 'response'; input('received_on', 'date', 10);
        } else if (kind === 'transfer') input('occurred_on', 'date', 10);
        else form.append(text(t[`${kind}_help`]));
        if (kind !== 'handoff') input('reference', 'text', 200, t.reference_help);
        field('reason', node('textarea', { class: 'form-control', rows: '3', maxlength: '1000', required: true }));
        if (kind === 'disbursement') for (const key of Object.keys(t.report_flags)) if (key !== 'qualified') check(key, t.report_flags[key]);
        if (kind === 'prepare') for (const key of ['identity_qualified', 'address_qualified', 'origination_basis_qualified', 'new_award_qualified']) check(key);
        if (kind === 'release') for (const key of ['not_transmitted_qualified', 'copies_controlled_qualified']) check(key);
        if (['response', 'web_response'].includes(kind)) check('source_qualified');
        if (kind === 'reconcile_correction') for (const key of Object.keys(t.correction_flags)) if (key !== 'qualified') check(key, t.correction_flags[key]);
        if (kind === 'reconcile_web') for (const key of Object.keys(t.web_flags)) if (key !== 'qualified') check(key, t.web_flags[key]);
        if (kind === 'resolve_rejection') for (const key of Object.keys(t.rejection_flags)) if (key !== 'qualified') check(key, t.rejection_flags[key]);
        if (kind === 'resolve_retry') for (const key of Object.keys(t.retry_flags)) if (key !== 'qualified') check(key, t.retry_flags[key]);
        check('qualified', kind === 'reconcile_correction' ? t.correction_flags.qualified : kind === 'reconcile_web' ? t.web_flags.qualified : kind === 'resolve_rejection' ? t.rejection_flags.qualified : kind === 'disbursement' ? t.report_flags.qualified : kind === 'resolve_retry' ? t.retry_flags.qualified : t[`${kind}_qualified`]);
        form.append(node('button', { type: 'submit', class: 'btn btn-primary' }, t.review));
        const capture = () => Object.fromEntries(Object.entries(controls).filter(([key]) => key !== 'response_file').map(([key, control]) => [key,
            control.type === 'checkbox' ? control.checked : control.multiple ? [...control.selectedOptions].map(o => o.value) : control.disabled ? null : key === 'previous_id' && control.value === '__new' ? null : control.value]));
        const invalidate = event => {
            ++epoch; pending = null;
            if (event.target.type !== 'checkbox') Object.values(controls).filter(c => c.type === 'checkbox').forEach(c => { c.checked = false; });
            event.target.removeAttribute('aria-invalid');
            if (event.target.dataset.help) event.target.setAttribute('aria-describedby', event.target.dataset.help);
            else event.target.removeAttribute('aria-describedby');
        };
        form.addEventListener('input', invalidate); form.addEventListener('change', invalidate);
        form.addEventListener('submit', event => {
            event.preventDefault(); work(async () => {
                if (!form.reportValidity()) return;
                const root = body, ticket = ++epoch, draft = capture();
                let input = preparing ? { ...draft, purpose: kind === 'disbursement' ? 'disbursement' : 'origination', student_id: student, year, award_version: award.version }
                    : { ...draft, kind, version: record.version };
                let result;
                if (['response', 'web_response'].includes(kind)) {
                    const file = controls.response_file.files[0];
                    if (!file || file.size < 1 || file.size > 2097152) {
                        const error = new Error(t.file_error); error.fields = [{ field: 'response', message: t.file_error }]; throw error;
                    }
                    const data = new FormData();
                    for (const [key, value] of Object.entries(input)) data.append(key, String(value));
                    data.append('response', file);
                    result = await request(`${base}${record.id}/${kind === 'web_response' ? 'web' : 'response'}/review/`, 'POST', data);
                    input = { ...result.input, version: record.version, reason: draft.reason };
                } else result = await request(preparing ? `${base}prepare/review/` : `${base}${record.id}/review/`, 'POST', input);
                if (!valid(root, ticket)) { if (root === body && root.isConnected) message(t.changed); return; }
                pending = { kind, draft, proposal: result.proposal,
                    path: preparing ? `${base}prepare/confirm/` : `${base}${record.id}/confirm/`,
                    input: { ...input, operation_id: result.operation_id, review_token: result.review_token,
                        ...(preparing ? { file_id: result.file_id, document_id: result.document_id } : {}) },
                    id: preparing ? result.file_id : record.id, uncertain: false };
                confirmation();
            });
        });
        frame(t.kinds[kind], [form], button(t.back_files, preparing ? loadInventory : () => loadFile(record.id)));
    }
    function confirmation() {
        const current = pending, action = current.proposal.action, entries = [];
        if (action.accepted_id) entries.push([t.accepted_id, action.accepted_id]);
        if (action.kind === 'resolve_rejection') entries.push([t.rejection_level, t.rejection_levels[action.preview.level]]);
        if (action.kind === 'resolve_retry') {
            for (const key of ['number', 'sequence', 'disbursed_on']) entries.push([t[`report_${key}`], action.preview[key]]);
            entries.push([t.retry_accepted_amount, money(action.preview.accepted_amount_minor)],
                [t.retry_current_id, action.preview.current_id], [t.retry_current_sequence, action.preview.current_sequence],
                [t.retry_current_amount, money(action.preview.amount_minor)], [t.credit_ids, action.preview.credit_ids.join(', ')]);
        }
        if (action.file) entries.push([t.document_id, action.file.external_id], [t.message_class, action.file.message_class],
            [t.schema_protocol, action.file.protocol || t.unknown]);
        for (const key of ['reference', 'occurred_on', 'received_on']) if (action[key]) entries.push([t[key], action[key]]);
        if (action.facts) for (const key of ['reference', 'atb_administrator', 'atb_test', 'atb_state', 'atb_completed_on']) {
            if (action.facts[key]) entries.push([t[key], action.facts[key]]);
        }
        if (action.facts?.purpose === 'disbursement') {
            for (const key of ['origin_id', 'previous_id', 'enrollment_school_code', 'enrollment_status', 'enrollment_intensity']) entries.push([t[key], action.facts[key] ?? t.report_initial]);
            for (const [key, value] of Object.entries(action.facts.program)) entries.push([t[key], value]);
            entries.push([t.credit_ids, action.facts.credit_ids.join(', ')]);
        }
        if (action.facts) {
            const source = award.definition.periods.find(p => p.source.id === action.facts.source_id);
            if (source) entries.push([t.source_id, `${source.source.starts_on} – ${source.source.ends_on}`]);
        }
        const confirm = async () => {
            const root = body;
            let accepted = false;
            try {
                await request(current.path, 'POST', current.input);
                accepted = true;
                if (root !== body || !root.isConnected || pending !== current) return;
                await loadFile(current.id); message(t.saved);
            } catch (error) {
                if (root !== body || !root.isConnected || pending !== current || [401, 403].includes(error.status)) throw error;
                if (accepted || !error.status || error.status >= 500) { current.uncertain = true; confirmation(); message(t.uncertain); }
                else { editor(current.kind, current.draft); throw error; }
            }
        };
        const buttons = [button(current.uncertain ? t.retry : t.confirm, confirm, true)];
        buttons.push(current.uncertain ? button(t.check_saved, () => loadFile(current.id)) : button(t.edit, () => editor(current.kind, current.draft)));
        frame(t.review, [
            ...(action.preview && !['resolve_retry', 'resolve_rejection', 'reconcile_web', 'reconcile_correction'].includes(action.kind) ? [preview(action.preview, true)] : []), details(entries),
            ...(['reconcile_web', 'reconcile_correction'].includes(action.kind) ? [webQualification(action)] : []),
            ...(action.result ? [action.kind === 'web_response' ? webSummary(action.result) : responseSummary(action.result)] : []), text(current.proposal.reason),
            ...(['prepare', 'disbursement'].includes(current.kind) ? [text(t.prepare_fence)] : []), actions(...buttons)
        ]);
    }
    return { queue(returnToWorkspace) {
        ++epoch; fromQueue = true; queueClose = returnToWorkspace; queuePrevious = []; queueAfter = null;
        inventory = null; award = null; record = null; pending = null;
        student = year = null;
        const host = openDrawer(t.queue_title);
        body = node('div', { 'data-federal-workflow': '' }); host.append(body);
        frame(t.queue_title, [], null, null);
        return work(() => loadQueue(null));
    }, open(studentId, awardYear, returnToAward) {
        ++epoch; fromQueue = false; queueClose = null; student = studentId; year = awardYear; back = returnToAward;
        inventory = null; award = null; record = null; pending = null;
        const host = openDrawer(t.title);
        body = node('div', { 'data-federal-workflow': '' }); host.append(body);
        frame(t.title, []);
        return work(loadInventory);
    } };
};
