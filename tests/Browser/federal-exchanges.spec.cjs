const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');

async function fixture(page, options = {}) {
    const s = { calls: [], errors: [], files: [], version: 1, disbursements: [], accepted: new Map(), reject: null, uncertain: false, reloadFail: false };
    const student = { id: id(1), name: 'Alex Example', given_name: 'Alex', family_name: 'Example',
        institutional_id: 'FICT.001', active: true, primary_program_id: id(2) };
    const period = { starts_on: '2027-01-05', ends_on: '2027-05-20' };
    const definition = { year: 2026, institution: { attended_routing_id: '22222222', participation_reference: 'FICTIONAL.PRIVATE.PARTICIPATION' },
        periods: [{ source: { id: id(6), version: 1, ...period }, amount_minor: 369750 }],
        reference: 'FICTIONAL.PRIVATE.AUTHORIZATION', cancelled: false, action_on: '2026-12-21', total_minor: 369750 };
    const preview = facts => ({ year: 2026, financial_award_year: 2027, amount_minor: 369750, attendance_cost_minor: 1000000,
        fps_transaction_number: 1, enrollment_date: facts.enrollment_date, student_eligibility_code: facts.student_eligibility_code,
        verification_status: facts.verification_status, additional_eligibility: false, currency: 'USD', no_disbursements: true });
    const preparedPreview = facts => facts.purpose !== 'disbursement' ? preview(facts) : {
        ...preview({ enrollment_date: '2026-08-15', student_eligibility_code: '06', verification_status: '' }),
        no_disbursements: false, disbursement: { number: Number(facts.number), sequence: facts.previous_id === id(62) ? 2 : 1, previous_sequence: facts.previous_id === id(62) ? 66 : null,
            previous_id: facts.previous_id, credit_ids: facts.credit_ids, disbursed_on: '2027-01-06',
            period_starts_on: period.starts_on, period_ends_on: period.ends_on, amount_minor: options.webQualification ? 0 : 15000,
            gross_minor: 20000, reduced_minor: options.webQualification ? 20000 : 5000, awareness_on: facts.awareness_on,
            reporting_due_on: '2027-01-21', timeliness: 'within_window', reviewed_on: '2027-01-08', timezone: 'America/Los_Angeles' }
    };
    const blocked = () => s.files.some(f => !['released', 'resolved_rejection'].includes(f.status));
    const award = () => ({ id: id(40), version: s.version, selected_version: s.version, definition, federal_blocked: blocked(), sources_current: true,
        summary: { year: 2026, action_on: definition.action_on, status: 'authorized', reserved_minor: 369750,
            periods: [{ ...period, authorized_minor: 369750 }] }, history: [], next_before: null });
    const response = (file, status = 'matched') => ({ file_id: file.id, status, document_status: 'A', document_edits: [], correction: null, unmatched_records: 0,
        records: ['reporting_school', 'attended_school', 'student', 'pell_award'].map((kind, n) => ({
            position: ['r0', 'r0.a0', 'r0.a0.s0', 'r0.a0.s0.p0'][n], kind, code: status === 'matched' || n < 3 ? 'A' : 'C' })) });
    const webResponse = file => ({ origin_id: file.id, document_id: '2027-01-07T12:00:00.0011111111',
        document_type: 'WB', correction: null, document_status: 'A', document_edits: [], process_on: '2027-01-07',
        status: 'accepted', records: [...response(file).records.map(({ kind, code }) => ({ kind, code })),
            { kind: 'pell_disbursement', code: 'A' }],
        checkpoint: { number: 1, sequence: 66, previous_sequence: 1, amount_minor: 0, disbursed_on: '2027-01-06',
            actual: s.webUnknown ? null : true, period_starts_on: period.starts_on, period_ends_on: period.ends_on } });
    s.reply = 'matched';
    if (options.seeded || options.report || options.retry || options.rejection || options.duplicate || options.webQualification || options.correction) {
        const count = options.paginated ? 12 : 1;
        s.version = 2;
        s.files.push({ id: id(50), version: count, student_id: student.id, year: 2026,
            purpose: 'origination', reporting: null, web_responses: [], web_checkpoints: [], web_reconciliation_current: null, origination_accepted: false, rejection_level: null, rejection_resolution_current: null, retry_resolution_current: null, status: options.report || options.retry || options.webQualification ? 'accepted' : count === 1 ? 'prepared' : 'handed_off', transport: options.provider || 'saig', prepared_on: '2026-12-21',
            award: { id: id(40), version: 1, event_id: id(41), source_hash: 'a'.repeat(64) },
            file: { protocol: 'cod-5.0d', id: id(50), external_id: '2026-12-21T12:00:00.0011111111', message_class: 'CRPG27IN', bytes: 4000 },
            preview: preview({ enrollment_date: '2026-08-20', student_eligibility_code: '06', verification_status: 'V' }),
            history: Array.from({ length: count }, (_, n) => ({ version: count - n, on: '2026-12-21',
                recorded_at: '2026-12-21T12:00:00Z', reason: 'FICTIONAL.PRIVATE.RETAINED.REVIEW',
                action: count - n === 1 ? { kind: 'prepare' } : { kind: 'handoff', qualified: true } })) });
    }
    if (options.rejection || options.duplicate) {
        s.files[0].rejection_level = options.duplicate ? null : 'student'; s.files[0].version = 4; s.files[0].status = 'review_required';
        s.files[0].history = [{ version: 4, on: '2026-12-21', recorded_at: '2026-12-21T12:00:00Z',
            reason: 'Fictional actual rejection.', action: { kind: 'response', result: {
                ...response(s.files[0]), status: 'review_required', records: response(s.files[0]).records.map((r, n) =>
                    ({ ...r, code: n < 2 ? 'A' : n === 2 ? 'R' : null }))
            } } }];
    }
    if (options.duplicate) {
        const r = s.files[0].history[0].action.result;
        r.status = 'document_rejected'; r.document_status = 'R'; r.document_edits = ['003'];
        r.records.forEach(record => { record.code = null; });
    }
    if (options.report) {
        s.version = 3;
        s.disbursements = [{ credit_id: id(600), source_id: id(6), disbursed_on: '2027-01-06', timezone: 'America/Los_Angeles',
            period_starts_on: period.starts_on, period_ends_on: period.ends_on, gross_minor: 20000,
            reduced_minor: 5000, net_minor: 15000, reporting_due_on: '2027-01-21', reductions: [] }];
    }
    if (options.retry) {
        s.version = 5;
        const facts = { purpose: 'disbursement', origin_id: id(50), previous_id: null, number: 1, credit_ids: [id(600)] };
        s.files.push(...['review_required', 'accepted'].map((status, index) => ({
            ...structuredClone(s.files[0]), id: id(51 + index), version: 3, status, purpose: 'disbursement',
            reporting: { ...facts, previous_id: index ? id(51) : null },
            preview: preparedPreview({ ...facts, previous_id: index ? id(51) : null }),
            file: { ...s.files[0].file, id: id(51 + index), external_id: `2027-01-08T12:00:0${index}.0011111111` },
            history: [{ version: 3, on: '2027-01-08', recorded_at: '2027-01-08T12:00:02Z',
                reason: 'Fictional independently verified response.', action: { kind: 'response', result: {
                    file_id: id(51 + index), status: index ? 'matched' : 'review_required', document_status: 'A', document_edits: [], correction: null, unmatched_records: 0,
                    records: [...response(s.files[0]).records, { kind: 'pell_disbursement', position: 'r0.a0.s0.p0.d0',
                        code: index ? 'A' : 'R', previous_sequence: null }]
                } } }]
        })));
    }
    if (options.adjustedRetry) {
        s.files[1].preview.disbursement.amount_minor = 20000;
        s.files[2].preview.disbursement.amount_minor = 20000;
        const later = structuredClone(s.files[2]); later.id = id(53); later.file.id = later.id;
        later.file.external_id = '2027-01-08T12:00:02.0011111111';
        later.reporting.previous_id = id(52); later.preview.disbursement.previous_id = id(52);
        later.preview.disbursement.sequence = 2; later.preview.disbursement.previous_sequence = 1;
        later.preview.disbursement.amount_minor = 15000; s.files.push(later); s.version++;
    }
    if (options.webQualification) {
        const file = s.files[0]; file.version = 4; file.status = 'web_review_required';
        file.web_responses.push({ id: id(62), version: 4, document_id: webResponse(file).document_id,
            received_on: '2027-01-07', result: webResponse(file) });
        s.disbursements = [{ credit_id: id(600), source_id: id(6), disbursed_on: '2027-01-06', timezone: 'America/Los_Angeles',
            period_starts_on: period.starts_on, period_ends_on: period.ends_on, gross_minor: 20000,
            reduced_minor: 20000, net_minor: 0, reporting_due_on: '2027-01-21', reductions: [] }];
    }
    if (options.correction) {
        const program = { cip_code: '24.0101', cip_year: 2020, credential: 3, special: 'N',
            length_unit: 'years', length: '4.000', academic_weeks: '30.000' };
        const reporting = { origin_id: id(50), previous_id: null, number: 1, credit_ids: [id(600)],
            enrollment_school_code: '00111111', enrollment_status: 'F', enrollment_intensity: 100, program };
        const correction = { status: 'complete', process_on: '2027-01-07', echo_conflicts: [],
            edits: [{ code: '201', field: 'amount_minor', state: 'value', value: 10000 }],
            values: { number: 1, sequence: options.correction === 'web' ? 66 : 1,
                previous_sequence: options.correction === 'web' ? 1 : null, amount_minor: 10000,
                disbursed_on: '2027-01-06', actual: true, period_starts_on: period.starts_on,
                period_ends_on: period.ends_on, reporting } };
        const origin = s.files[0]; origin.status = 'accepted';
        let target = origin;
        if (options.correction === 'school') {
            target = { ...structuredClone(origin), id: id(51), purpose: 'disbursement', reporting,
                file: { ...origin.file, id: id(51) }, preview: preparedPreview({ purpose: 'disbursement', ...reporting }) };
            target.preview.disbursement.amount_minor = 20000; target.preview.disbursement.reduced_minor = 0;
            s.files.push(target);
        }
        target.status = options.correction === 'school' ? 'review_required' : 'web_review_required';
        target.version = 4;
        const result = options.correction === 'web' ? webResponse(origin) : { ...response(target),
            records: [...response(target).records, { kind: 'pell_disbursement', position: 'r0.a0.s0.p0.d0', code: 'C', previous_sequence: null }] };
        result.status = 'review_required'; result.correction = correction;
        result.records[result.records.length - 1].code = 'C';
        target.correction_sources = [{ id: id(63), source_kind: options.correction,
            document_id: '2027-01-07T12:00:00.0011111111', correction, qualifiable: true, current: false }];
        target.correction_reconciliation_current = null;
        if (options.correction === 'web') target.web_responses = [{ id: id(63), result }];
        target.history = [{ version: 4, on: '2027-01-07', recorded_at: '2027-01-07T12:00:00Z',
            reason: 'Fictional actual corrected response.', action: { kind: options.correction === 'web' ? 'web_response' : 'response', result } }];
        s.disbursements = [{ credit_id: id(600), source_id: id(6), disbursed_on: '2027-01-06', timezone: 'America/Los_Angeles',
            period_starts_on: period.starts_on, period_ends_on: period.ends_on, gross_minor: 20000,
            reduced_minor: 10000, net_minor: 10000, reporting_due_on: '2027-01-21', reductions: [] }];
    }
    for (const file of s.files) file.origination_accepted = file.purpose === 'origination' &&
        ['accepted', 'web_review_required', 'web_reconciled'].includes(file.status);
    let release;
    const delayed = new Promise(resolve => { release = resolve; });
    s.release = release;
    if (options.queuePaging) {
        const original = structuredClone(s.files[0]);
        s.files = Array.from({ length: 11 }, (_, index) => ({ ...structuredClone(original), id: id(50 + index),
            status: index < 10 ? 'released' : 'prepared',
            file: { ...original.file, id: id(50 + index), external_id: `2026-12-21T12:00:${String(index).padStart(2, '0')}.0011111111` } }));
    }
    s.reportingItems = options.reporting ? [{ id: id(40), version: s.version, student_id: student.id, year: 2026,
        student: { name: student.name, institutional_id: student.institutional_id },
        counts: { unreported: 1, adjustment: 0, file_followup: 0, review: 0, current: 0 },
        initial_reporting_due_on: '2027-01-21' }] : [];
    if (options.reportingPaging) s.reportingItems = Array.from({ length: 11 }, (_, index) => ({
        ...structuredClone(s.reportingItems[0]), id: id(40 + index), student_id: id(1 + index),
        student: { name: `Fictional Student ${index + 1}`, institutional_id: `FICT.${index + 1}` },
        counts: { unreported: index === 10 ? 1 : 0, adjustment: 0, file_followup: 0, review: 0, current: index === 10 ? 0 : 1 },
        initial_reporting_due_on: index === 10 ? '2027-01-21' : null
    }));
    page.on('pageerror', error => s.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname, raw = req.postData() || '';
        const multipart = req.headers()['content-type']?.startsWith('multipart/form-data');
        let input = {};
        if (multipart) {
            for (const match of raw.matchAll(/name="([^"\r\n]+)"\r\n\r\n([^\r]*)\r\n/g)) input[match[1]] = match[2];
        } else if (raw) input = JSON.parse(new URLSearchParams(raw).get('_workspace_json') || '{}');
        s.calls.push({ path, input, query: Object.fromEntries(new URL(req.url()).searchParams), csrf: req.headers()['x-csrf-token'], multipart });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/ui/data/students/') result.items = [student];
        if (path === `/sis/students/${student.id}/record/`) result = { ...student, person_id: id(9), primary_program: { id: id(2), code: 'FICT.UG', title: 'Fictional program' }, entry_term: period };
        if (path === '/sis/aid-eligibility/') result = { items: [], next_after: null, years: [2026], calculation_years: [2026] };
        if (path === '/sis/pell-awards/') result = award();
        if (path.startsWith('/sis/federal-exchanges/')) {
            if (s.reject) { const rejection = s.reject; s.reject = null; return route.fulfill({ status: rejection, json: { error: 'Fictional current federal scope denied.' } }); }
            const prepare = path.includes('/prepare/');
            const file = s.files.find(f => path.includes(f.id));
            if (path.endsWith('/reporting-queue/')) {
                const query = new URL(req.url()).searchParams, selectedYear = query.has('year') ? Number(query.get('year')) : null;
                const filter = query.get('filter');
                const rows = s.reportingItems.filter(item => (selectedYear === null || selectedYear === item.year) &&
                    (!query.has('after') || item.id > query.get('after')));
                result = { year: selectedYear, filter, next_after: rows.length > 10 ? rows[9].id : null,
                    items: rows.slice(0, 10).filter(item => filter === 'all' || (filter === 'pending'
                        ? Object.entries(item.counts).some(([key, value]) => key !== 'current' && value > 0) : item.counts[filter] > 0)) };
                if (s.queueDelayed) await delayed;
            } else if (path.endsWith('/queue/')) {
                const query = new URL(req.url()).searchParams, selectedYear = query.has('year') ? Number(query.get('year')) : null;
                const selectedFilter = query.get('filter');
                const candidates = s.files.filter(file => (selectedYear === null || selectedYear === file.year) &&
                    (!query.has('after') || file.id > query.get('after')));
                const kind = file => [file.rejection_resolution_current, file.retry_resolution_current,
                    file.correction_reconciliation_current, file.web_reconciliation_current].includes(false) ? 'review'
                    : ({ prepared: file.transport === 'saig' ? 'handoff' : 'dispatch', handed_off: 'transfer', transferred: 'response', received: 'response',
                        review_required: 'review', web_review_required: 'review' })[file.status] || 'recorded';
                result = { year: selectedYear, filter: selectedFilter,
                    next_after: candidates.length > 10 ? candidates[9].id : null,
                    items: candidates.slice(0, 10).map(file => ({ ...Object.fromEntries(['id', 'version', 'student_id', 'year', 'status', 'purpose', 'transport', 'prepared_on'].map(key => [key, file[key]])),
                        queue_kind: kind(file), document_id: file.file.external_id,
                        student: { name: student.name, institutional_id: student.institutional_id } }))
                        .filter(item => selectedFilter === 'all' || (selectedFilter === 'pending' ? item.queue_kind !== 'recorded' : item.queue_kind === selectedFilter)) };
                if (s.queueDelayed) await delayed;
            } else if (path.endsWith('/review/')) {
                if (s.delayed) await delayed;
                const action = prepare ? { kind: 'prepare', facts: input,
                    file: { protocol: 'cod-5.0d', id: id(50 + s.files.length), external_id: input.purpose === 'disbursement' ? '2027-01-08T12:00:00.0011111111' : '2026-12-21T12:00:00.0011111111', message_class: 'CRPG27IN', bytes: 4000 },
                    award: { id: id(40), version: s.version, event_id: id(41), source_hash: 'a'.repeat(64) },
                    preview: { ...preparedPreview(input), ssn_last_four: '1234' } }
                    : multipart ? { kind: 'response', received_on: input.received_on, reference: input.reference,
                        source_qualified: true, qualified: true, result: response(file, s.reply),
                        file: { protocol: 'cod-5.0d', id: id(61), external_id: file.file.external_id, message_class: 'CRPG27OP', bytes: 4000 } }
                        : Object.fromEntries(Object.entries(input).filter(([key]) => !['version', 'reason'].includes(key)));
                if (path.endsWith('/web/review/')) {
                    Object.assign(action, { kind: 'web_response', result: webResponse(file),
                        file: { protocol: 'cod-' + (options.webSchema || '5.0d'), id: id(62), external_id: '2027-01-07T12:00:00.0011111111', message_class: 'CRPG27OP', bytes: 4000 } });
                }
                if (prepare && input.purpose === 'disbursement') {
                    action.facts = { ...input, number: Number(input.number), enrollment_intensity: Number(input.enrollment_intensity),
                        program: Object.fromEntries(['cip_code', 'cip_year', 'credential', 'special', 'length_unit', 'length', 'academic_weeks'].map(key => [key,
                            ['cip_year', 'credential'].includes(key) ? Number(input[key]) : input[key]])) };
                }
                if (input.kind === 'reconcile_correction') {
                    action.last_school_sequence = Number(input.last_school_sequence);
                    action.preview = { ...file.correction_sources[0].correction.values,
                        gross_minor: 20000, reduced_minor: 10000, timezone: 'America/Los_Angeles' };
                }
                if (input.kind === 'reconcile_web') {
                    action.last_school_sequence = Number(input.last_school_sequence);
                    action.preview = { number: 1, sequence: 66, previous_sequence: 1, disbursed_on: '2027-01-06',
                        period_starts_on: period.starts_on, period_ends_on: period.ends_on, timezone: 'America/Los_Angeles',
                        gross_minor: 20000, reduced_minor: 20000, amount_minor: 0 };
                }
                if (input.kind === 'resolve_rejection') action.preview = { level: 'student' };
                if (input.kind === 'resolve_retry') action.preview = {
                    number: 1, sequence: 1, current_id: id(options.adjustedRetry ? 53 : 52), current_source: 'school',
                    current_sequence: options.adjustedRetry ? 2 : 1, accepted_amount_minor: options.adjustedRetry ? 20000 : 15000,
                    credit_ids: [id(600)], amount_minor: 15000, disbursed_on: '2027-01-06'
                };
                const proposal = { id: prepare ? id(50 + s.files.length) : file.id, version: prepare ? 0 : file.version, action, reason: input.reason };
                s.proposal = proposal;
                result = { proposal, operation_id: id(100 + s.accepted.size), review_token: 'FICTIONAL.PRIVATE.FEDERAL.PROOF',
                    ...(prepare ? { file_id: id(50 + s.files.length), document_id: action.file.external_id } : {}),
                    ...(multipart ? { input: { kind: path.endsWith('/web/review/') ? 'web_response' : 'response', file_id: id(61), received_on: input.received_on,
                        reference: input.reference, source_qualified: true, qualified: true } } : {}) };
            } else if (path.endsWith('/confirm/')) {
                if (!s.accepted.has(input.operation_id)) {
                    const proposal = structuredClone(s.proposal);
                    let item = file;
                    if (prepare) {
                        const action = proposal.action;
                        item = { id: id(50 + s.files.length), version: 0, web_responses: [], web_checkpoints: [], web_reconciliation_current: null, origination_accepted: false, rejection_level: null, rejection_resolution_current: null, retry_resolution_current: null, purpose: action.facts.purpose,
                            reporting: action.facts.purpose === 'disbursement' ? action.facts : null, student_id: student.id, year: 2026, status: 'prepared', award: action.award,
                            file: action.file, preview: preparedPreview(action.facts), transport: options.provider || 'saig', prepared_on: '2026-12-21', history: [], next_before: null };
                        s.files.push(item); s.version++;
                    }
                    item.version++;
                    const action = proposal.action;
                    const wasReleased = item.status === 'released';
                    item.status = ({ prepare: 'prepared', handoff: 'handed_off', transfer: 'transferred', release: 'released',
                        response: action.result?.status === 'matched' ? 'accepted' : 'review_required', resolve_retry: 'resolved_retry', resolve_rejection: 'resolved_rejection', web_response: 'web_review_required', reconcile_web: 'web_reconciled' })[action.kind];
                    if (action.kind === 'reconcile_correction') {
                        item.status = action.source_kind === 'school' ? 'corrected_reconciled' : 'web_reconciled';
                        item.correction_reconciliation_current = true;
                        item.correction_sources[0].current = true;
                    }
                    if (action.kind === 'web_response') item.web_responses.push({ id: action.file.id, version: item.version,
                        event_id: id(200 + item.version), document_id: action.file.external_id,
                        received_on: action.received_on, result: action.result });
                    if (action.kind === 'response' && item.purpose === 'origination' && action.result.status === 'matched') item.origination_accepted = true;
                    if (action.kind === 'reconcile_web') {
                        item.web_reconciliation_current = true;
                        item.web_checkpoints.push({ id: action.web_id, source_kind: 'web', origin_id: item.id,
                            previous_id: action.previous_id, credit_ids: action.credit_ids, last_school_sequence: action.last_school_sequence,
                            ...action.preview, code: 'A', returned_previous_sequence: 1 });
                    }
                    if (action.kind === 'resolve_rejection') item.rejection_resolution_current = true;
                    if (action.kind === 'resolve_retry') item.retry_resolution_current = true;
                    if (wasReleased && ['transfer', 'response'].includes(action.kind)) item.status = 'review_required';
                    item.history.unshift({ version: item.version, on: '2026-12-21', recorded_at: '2026-12-21T12:00:00Z',
                        reason: proposal.reason, action: action.kind === 'prepare' ? { kind: 'prepare' } : action });
                    s.accepted.set(input.operation_id, { id: item.id, version: item.version, event_id: id(200 + item.version) });
                }
                result = s.accepted.get(input.operation_id);
                if (s.uncertain) { s.uncertain = false; return route.abort('failed'); }
            } else if (path.endsWith('/download/')) {
                return route.fulfill({ contentType: 'application/xml; charset=UTF-8', body: '<FictionalPrivateWire>NEVER-RENDER</FictionalPrivateWire>',
                    headers: { 'Cache-Control': 'private, no-store' } });
            } else if (file) {
                if (s.reloadFail) { s.reloadFail = false; return route.fulfill({ status: 503, json: { error: 'Fictional saved status reload failed.' } }); }
                const before = Number(new URL(req.url()).searchParams.get('before') || 65);
                const history = file.history.filter(item => item.version < before);
                result = { ...file, history: history.slice(0, 10), next_before: history.length > 10 ? history[9].version : null };
            } else result = { award_version: s.version, items: s.files, disbursements: s.disbursements };
        }
        return route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(`/admin/workspace/students/${options.role ? `?pell_exchange_role=${options.role}` : ''}`, { waitUntil: 'domcontentloaded' });
    if (options.queue) {
        await page.getByRole('button', { name: 'Federal exchange work queue', exact: true }).click();
        await expect(page.locator('#record-drawer')).toHaveClass(/(?:^|\s)show(?:\s|$)/);
        await expect(page.locator('[data-federal-workflow]')).not.toHaveAttribute('aria-busy', 'true');
        await expect(page.locator('[data-federal-workflow]')).toBeVisible();
        return s;
    }
    await page.getByRole('searchbox', { name: 'Search this workspace' }).fill('Alex');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.locator('.record-link').first().click(); await recordAction(page, 'Federal aid eligibility');
    await page.getByRole('button', { name: 'Pell award authorization', exact: true }).click();
    await page.getByRole('button', { name: 'Load Pell award', exact: true }).click();
    if (options.role !== 'denied') await page.getByRole('button', { name: 'Pell federal exchange', exact: true }).click();
    return s;
}
const drawer = page => page.locator('#drawer-body');
async function queueYear(page, year = '2026') {
    await drawer(page).getByLabel('Award year', { exact: true }).fill(year);
    await page.getByRole('button', { name: 'Load exchange queue', exact: true }).click();
}

test('exchange queue defaults to 2027 and opens the current private operation with a preserved return filter', async ({ page }) => {
    const s = await fixture(page, { queue: true, seeded: true });
    await expect(drawer(page).getByLabel('Award year', { exact: true })).toHaveValue('2027');
    await expect(page.getByText('No matching exchange operations on this page.', { exact: true })).toBeVisible();
    await queueYear(page);
    await expect(page.getByRole('heading', { name: 'Alex Example · FICT.001', exact: true })).toBeVisible();
    const queueText = await drawer(page).innerText();
    for (const privateText of ['PRIVATE', '$', '1234', 'CommonRecord', '2005-03-19']) expect(queueText).not.toContain(privateText);
    s.files[0].status = 'handed_off'; s.files[0].version = 2;
    await page.getByRole('button', { name: /^Open exchange operation ·/ }).click();
    await expect(page.getByRole('heading', { name: 'Private handoff recorded', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Back to exchange queue', exact: true }).click();
    await expect(drawer(page).getByLabel('Award year', { exact: true })).toHaveValue('2026');
    await expect(drawer(page).getByLabel('Exchange work status', { exact: true })).toHaveValue('pending');
    expect(s.calls.filter(call => call.path.startsWith('/sis/federal-exchanges/')).every(call => !Object.keys(call.input).length)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('exchange queue continues past an empty filtered candidate page without losing cursor history', async ({ page }) => {
    const s = await fixture(page, { queue: true, seeded: true, queuePaging: true });
    await queueYear(page);
    await expect(page.getByText('No matching operations on this page. Continue to the next queue page.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Next queue page', exact: true }).click();
    await expect(page.getByRole('button', { name: /^Open exchange operation ·/ })).toHaveCount(1);
    expect(s.calls.filter(call => call.path.endsWith('/queue/')).at(-1).query.after).toBe(id(59));
    await page.getByRole('button', { name: 'Previous queue page', exact: true }).click();
    await expect(page.getByRole('button', { name: /^Open exchange operation ·/ })).toHaveCount(0);
    await drawer(page).getByLabel('Exchange work status', { exact: true }).selectOption('all');
    await page.getByRole('button', { name: 'Load exchange queue', exact: true }).click();
    await expect(page.getByRole('button', { name: /^Open exchange operation ·/ })).toHaveCount(10);
    await expect(page.getByRole('button', { name: 'Previous queue page', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('exchange queue discards late results after a filter change and clears the former private rows', async ({ page }) => {
    const s = await fixture(page, { queue: true, seeded: true }); await queueYear(page);
    await expect(page.getByRole('heading', { name: 'Alex Example · FICT.001', exact: true })).toBeVisible();
    s.queueDelayed = true;
    await page.getByRole('button', { name: 'Refresh federal files', exact: true }).click();
    await expect.poll(() => s.calls.filter(call => call.path.endsWith('/queue/')).length).toBe(3);
    await drawer(page).getByLabel('Exchange work status', { exact: true }).selectOption('recorded');
    s.queueDelayed = false; s.release();
    await expect(drawer(page).locator('[data-federal-workflow]')).not.toHaveAttribute('aria-busy', 'true');
    await expect(page.getByRole('heading', { name: 'Alex Example · FICT.001', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Load exchange queue', exact: true }).click();
    await expect(page.getByRole('button', { name: /^Open exchange operation ·/ })).toHaveCount(0);
    expect(s.calls.filter(call => call.path.endsWith('/queue/')).at(-1).query.filter).toBe('recorded');
    expect(s.errors).toEqual([]);
});

test('exchange queue clears denied student summaries and controls without a mutation', async ({ page }) => {
    const s = await fixture(page, { queue: true, seeded: true }); await queueYear(page);
    await expect(page.getByRole('heading', { name: 'Alex Example · FICT.001', exact: true })).toBeVisible();
    s.reject = 403;
    await page.getByRole('button', { name: 'Refresh federal files', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Alex Example · FICT.001', exact: true })).toHaveCount(0);
    await expect(drawer(page).getByLabel('Exchange work status', { exact: true })).toHaveCount(0);
    expect(s.calls.filter(call => call.path.startsWith('/sis/federal-exchanges/')).every(call => !Object.keys(call.input).length)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('exchange queue read-only staff can inspect operations without SSN, submission or wire access', async ({ page }) => {
    const s = await fixture(page, { queue: true, seeded: true, role: 'read' }); await queueYear(page);
    await page.getByRole('button', { name: /^Open exchange operation ·/ }).click();
    await expect(page.getByRole('button', { name: 'Prepare unpaid Pell origination', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Review private SAIG handoff', exact: true })).toHaveCount(0);
    await expect(drawer(page).locator('input[type=file]')).toHaveCount(0);
    expect((await drawer(page).innerText())).not.toContain('••••');
    expect(s.errors).toEqual([]);
});

test('exchange queue entry requires its independent exchange-read duty', async ({ page }) => {
    const s = await fixture(page, { role: 'denied' });
    await expect(page.getByRole('button', { name: 'Federal exchange work queue', exact: true })).toHaveCount(0);
    expect(s.calls.some(call => call.path.endsWith('/queue/'))).toBe(false); expect(s.errors).toEqual([]);
});

test('exchange queue identifies optional provider dispatch separately from institution-managed SAIG handoff', async ({ page }) => {
    const s = await fixture(page, { queue: true, seeded: true, provider: 'existing-provider' }); await queueYear(page);
    await drawer(page).getByLabel('Exchange work status', { exact: true }).selectOption('dispatch');
    await page.getByRole('button', { name: 'Load exchange queue', exact: true }).click();
    await expect(drawer(page).locator('dd').filter({ hasText: 'Optional provider dispatch needed' })).toHaveCount(1);
    await page.getByRole('button', { name: /^Open exchange operation ·/ }).click();
    await expect(page.getByRole('button', { name: 'Review private SAIG handoff', exact: true })).toHaveCount(0);
    expect(s.calls.filter(call => call.path.startsWith('/sis/federal-exchanges/')).every(call => !Object.keys(call.input).length)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('exchange queue labels, keyboard and results support enlarged narrow screens', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, { queue: true, seeded: true, role: 'read' });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await expect(drawer(page).locator('[data-federal-workflow] > form')).toBeVisible();
    const all = drawer(page).getByLabel('Include all award years', { exact: true });
    await all.scrollIntoViewIfNeeded();
    await all.focus(); await expect(all).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(drawer(page).getByLabel('Award year', { exact: true })).toBeFocused();
    await all.focus(); await page.keyboard.press('Space'); await page.keyboard.press('Tab');
    await expect(drawer(page).getByLabel('Queue view', { exact: true })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(drawer(page).getByLabel('Exchange work status', { exact: true })).toBeFocused();
    await expect(drawer(page).getByLabel('Award year', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Load exchange queue', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Alex Example · FICT.001', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await drawer(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('reporting queue starts with the release year and opens fresh award reporting without borrowing a version', async ({ page }) => {
    const s = await fixture(page, { queue: true, report: true, reporting: true, role: 'read' });
    await drawer(page).getByLabel('Queue view', { exact: true }).selectOption('reporting');
    await page.getByRole('button', { name: 'Load exchange queue', exact: true }).click();
    await expect(drawer(page).getByLabel('Award year', { exact: true })).toHaveValue('2027');
    await expect(page.getByRole('button', { name: 'Open award reporting workflow', exact: true })).toHaveCount(0);
    await queueYear(page);
    await expect(page.getByRole('heading', { name: 'Alex Example · FICT.001', exact: true })).toBeVisible();
    await expect(drawer(page)).toContainText('2027-01-21');
    const minimized = await drawer(page).innerText();
    for (const privateText of ['PRIVATE', '$', '1234', 'CommonRecord', id(600)]) expect(minimized).not.toContain(privateText);
    s.version += 2;
    await page.getByRole('button', { name: 'Open award reporting workflow', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Protected Pell account credits for federal reporting', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Prepare actual COD disbursement report', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Back to exchange queue', exact: true }).click();
    await expect(drawer(page).getByLabel('Queue view', { exact: true })).toHaveValue('reporting');
    await expect(drawer(page).getByLabel('Award year', { exact: true })).toHaveValue('2026');
    expect(s.calls.some(call => call.path === '/sis/pell-awards/')).toBe(true);
    expect(s.calls.filter(call => call.path.startsWith('/sis/federal-exchanges/')).every(call => !Object.keys(call.input).length)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('reporting queue preserves scanned-page cursors through empty results and resets them on a filter change', async ({ page }) => {
    const s = await fixture(page, { queue: true, report: true, reporting: true, reportingPaging: true });
    await drawer(page).getByLabel('Queue view', { exact: true }).selectOption('reporting');
    await queueYear(page);
    await expect(page.getByText('No matching operations on this page. Continue to the next queue page.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Next queue page', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Fictional Student 11 · FICT.11', exact: true })).toBeVisible();
    expect(s.calls.filter(call => call.path.endsWith('/reporting-queue/')).at(-1).query.after).toBe(id(49));
    await page.getByRole('button', { name: 'Previous queue page', exact: true }).click();
    await drawer(page).getByLabel('Exchange work status', { exact: true }).selectOption('current');
    await page.getByRole('button', { name: 'Load exchange queue', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Open award reporting workflow', exact: true })).toHaveCount(10);
    await expect(page.getByRole('button', { name: 'Previous queue page', exact: true })).toHaveCount(0);
    expect(s.calls.filter(call => call.path.endsWith('/reporting-queue/')).at(-1).query.after).toBeUndefined();
    expect(s.errors).toEqual([]);
});

test('reporting queue ignores late rows after changing views and clears denied private reporting state', async ({ page }) => {
    const s = await fixture(page, { queue: true, report: true, reporting: true });
    await drawer(page).getByLabel('Queue view', { exact: true }).selectOption('reporting'); await queueYear(page);
    s.queueDelayed = true;
    await page.getByRole('button', { name: 'Refresh federal files', exact: true }).click();
    await expect.poll(() => s.calls.filter(call => call.path.endsWith('/reporting-queue/')).length).toBe(2);
    await drawer(page).getByLabel('Queue view', { exact: true }).selectOption('files');
    s.queueDelayed = false; s.release();
    await expect(drawer(page).locator('[data-federal-workflow]')).not.toHaveAttribute('aria-busy', 'true');
    await expect(page.getByRole('button', { name: 'Open award reporting workflow', exact: true })).toHaveCount(0);
    await drawer(page).getByLabel('Queue view', { exact: true }).selectOption('reporting');
    await page.getByRole('button', { name: 'Load exchange queue', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Open award reporting workflow', exact: true })).toBeVisible();
    s.reject = 403;
    await page.getByRole('button', { name: 'Refresh federal files', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Alex Example · FICT.001', exact: true })).toHaveCount(0);
    await expect(drawer(page).getByLabel('Queue view', { exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('reporting queue supports keyboard choices and accessible enlarged narrow credit summaries', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, { queue: true, report: true, reporting: true, role: 'read' });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await expect(drawer(page).locator('[data-federal-workflow] > form')).toBeVisible();
    const view = drawer(page).getByLabel('Queue view', { exact: true });
    await view.scrollIntoViewIfNeeded(); await view.focus(); await expect(view).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await expect(view).toHaveValue('reporting');
    await page.keyboard.press('Tab');
    await expect(drawer(page).getByLabel('Exchange work status', { exact: true })).toBeFocused();
    await queueYear(page);
    await expect(page.getByRole('button', { name: 'Open award reporting workflow', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await drawer(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    expect(s.errors).toEqual([]);
});

async function qualify(page) {
    for (const input of await drawer(page).locator('form input[type=checkbox][required]').all()) await input.check();
}
async function prepare(page) {
    await page.getByRole('button', { name: 'Prepare unpaid Pell origination', exact: true }).click();
    await page.getByLabel('Actual enrollment date for COD', { exact: true }).fill('2026-08-20');
    await page.getByLabel('Documented COD student eligibility basis', { exact: true }).selectOption('06');
    await page.getByLabel('COD verification status', { exact: true }).selectOption('V');
    await page.getByLabel('Private evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.ORIGINATION');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional exact approved annual preparation.');
    await qualify(page);
}
async function reviewConfirm(page) {
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('Federal action recorded;');
}
async function evidence(page, label, dateLabel = null) {
    await page.getByRole('button', { name: label, exact: true }).click();
    if (dateLabel) await page.getByLabel(dateLabel, { exact: true }).fill('2026-12-21');
    const reference = page.getByLabel('Private evidence reference', { exact: true });
    if (await reference.count()) await reference.fill('FICTIONAL.PRIVATE.EVIDENCE');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional independently verified evidence.');
    await qualify(page);
}
async function responseFile(page) {
    await evidence(page, 'Review actual COD response file', 'Actual COD response receipt date');
    await page.getByLabel('Actual COD response XML', { exact: true }).setInputFiles({
        name: 'fictional-cod.xml', mimeType: 'application/xml', buffer: Buffer.from('<FictionalResponse>PRIVATE-UPLOAD</FictionalResponse>') });
    await qualify(page);
}

async function fillDisbursement(page, previous = '__new') {
    await page.getByRole('button', { name: 'Prepare actual Pell disbursement report', exact: true }).click();
    await page.getByLabel('Accepted original Pell origination', { exact: true }).selectOption(id(50));
    await page.getByLabel('Actual prior report for this COD number', { exact: true }).selectOption(previous);
    await page.getByLabel('Actual COD disbursement number', { exact: true }).fill('1');
    await page.getByLabel('Protected credits for this disbursement', { exact: true }).selectOption([id(600)]);
    await page.getByLabel('Actual enrollment school OPEID code', { exact: true }).fill('00111111');
    await page.getByLabel('Enrollment status at original disbursement', { exact: true }).selectOption('F');
    await page.getByLabel('Enrollment intensity percentage at original disbursement', { exact: true }).fill('100');
    await page.getByLabel('Original program CIP code', { exact: true }).fill('11.0101');
    await page.getByLabel('Original program credential level', { exact: true }).selectOption('3');
    await page.getByLabel('Original special program classification', { exact: true }).selectOption('N');
    await page.getByLabel('Original published program length unit', { exact: true }).selectOption('years');
    await page.getByLabel('Original published program length, with three decimal places', { exact: true }).fill('4.000');
    await page.getByLabel('Original academic year weeks, with three decimal places', { exact: true }).fill('30.000');
    await page.getByLabel('Actual date aware that reporting or adjustment was required', { exact: true }).fill('2027-01-08');
    await page.getByLabel('Private evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.REPORT.INVENTORY');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional actual disbursement reporting.');
    await qualify(page);
}

test('Federal exchange staff prepare handoff download transfer and independently review actual responses', async ({ page }) => {
    const s = await fixture(page, { role: 'operator' }); await prepare(page);
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('•••• 1234'); await expect(drawer(page)).toContainText('$3,697.50');
    await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('Prepared; not recorded as sent'); await expect(drawer(page)).not.toContainText('••••');
    await evidence(page, 'Review private SAIG handoff'); await reviewConfirm(page);
    const downloaded = page.waitForEvent('download'); await page.getByRole('button', { name: 'Download original federal file', exact: true }).click();
    expect((await downloaded).suggestedFilename()).toBe(`CRPG27IN-${id(50)}.xml`);
    await evidence(page, 'Record actual transfer evidence', 'Actual completed transfer date'); await reviewConfirm(page);
    await expect(drawer(page)).toContainText('Actual transfer evidence recorded');
    await responseFile(page); await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('Every submitted record matched and accepted');
    await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('Submitted Pell records accepted; cash remains separate');
    s.reply = 'review_required'; await responseFile(page); await reviewConfirm(page);
    await expect(drawer(page)).toContainText('Reconciliation required'); await expect(drawer(page)).toContainText('C — corrected; review required');
    expect(s.files[0].history).toHaveLength(5); expect(s.errors).toEqual([]);
    const upload = s.calls.find(c => c.multipart);
    expect(upload.input).toMatchObject({ version: '3', source_qualified: 'true', qualified: 'true', received_on: '2026-12-21' });
    expect(upload.csrf).toBe('fictional-test-token');
    expect(s.calls.filter(c => c.path.endsWith('/download/')).map(c => c.csrf)).toEqual(['fictional-test-token']);
    expect(s.calls.some(c => c.path.includes('/pell-awards/confirm/'))).toBe(false);
    expect(await drawer(page).innerText()).not.toMatch(/NEVER-RENDER|PRIVATE-UPLOAD|<Fictional|undefined|NaN/);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('Federal exchange preserves exact accepted receipts through lost replies and failed saved-status retrieval', async ({ page }) => {
    const s = await fixture(page); await prepare(page);
    const confirm = page.getByRole('button', { name: 'Confirm federal action', exact: true });
    // Faults apply to the next matching request, so arm them only after the review has returned, and read the
    // retried requests only after the retry has been sent.
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(confirm).toBeVisible(); s.uncertain = true;
    await confirm.click();
    await expect(page.getByRole('button', { name: 'Edit federal action', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Retry exact confirmation', exact: true }).click();
    const preparations = () => s.calls.filter(c => c.path.endsWith('/prepare/confirm/'));
    await expect.poll(() => preparations().length).toBe(2);
    expect(s.files).toHaveLength(1); expect(s.version).toBe(2);
    expect(preparations()[0].input).toEqual(preparations()[1].input);
    await evidence(page, 'Review private SAIG handoff'); await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(confirm).toBeVisible(); s.reloadFail = true; await confirm.click();
    await page.getByRole('button', { name: 'Retry exact confirmation', exact: true }).click();
    const handoffs = () => s.calls.filter(c => c.path.endsWith(`/${id(50)}/confirm/`));
    await expect.poll(() => handoffs().length).toBe(2);
    expect(s.files[0].version).toBe(2);
    expect(handoffs()[0].input).toEqual(handoffs()[1].input); expect(s.errors).toEqual([]);
});

test('Federal exchange edits invalidate qualifications and ignore delayed reviews of older drafts', async ({ page }) => {
    const s = await fixture(page); await prepare(page); s.delayed = true;
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await page.getByLabel('Private evidence reference', { exact: true }).fill('FICTIONAL.CHANGED');
    await expect(drawer(page).locator('form input[type=checkbox]:checked')).toHaveCount(0);
    s.release(); await expect(drawer(page)).toContainText('The draft changed during review.');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toHaveCount(0);
    await qualify(page); await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await page.getByRole('button', { name: 'Edit federal action', exact: true }).click();
    await expect(drawer(page).locator('form input[type=checkbox]:checked')).toHaveCount(0);
    await expect(page.getByLabel('Private evidence reference', { exact: true })).toHaveValue('FICTIONAL.CHANGED');
    expect(s.files).toHaveLength(0); expect(s.errors).toEqual([]);
});

test('Federal exchange controlled resolution retains its original file and allows later contradictory evidence', async ({ page }) => {
    const s = await fixture(page); await prepare(page); await reviewConfirm(page);
    await evidence(page, 'Resolve an untransmitted controlled file'); await reviewConfirm(page);
    await expect(drawer(page)).toContainText('Controlled untransmitted-file resolution recorded');
    await responseFile(page); await reviewConfirm(page);
    await expect(drawer(page)).toContainText('Reconciliation required');
    await expect(drawer(page)).toContainText('Controlled-file resolution');
    await page.getByRole('button', { name: 'Back to federal files', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Prepare unpaid Pell origination', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Back to Pell award', exact: true }).click();
    await expect(drawer(page)).toContainText('A retained federal file controls this authorization.');
    await expect(page.getByRole('button', { name: 'Cancel this unpaid authorization', exact: true })).toHaveCount(0);
    expect(s.files).toHaveLength(1); expect(s.errors).toEqual([]);
});

test('Federal exchange read duty allows retained views without sensitive preparation or award mutation', async ({ page }) => {
    const s = await fixture(page, { role: 'read', seeded: true });
    await expect(drawer(page)).toContainText('Prepared; not recorded as sent');
    await expect(page.getByRole('button', { name: 'Prepare unpaid Pell origination', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Open retained file', exact: true }).click();
    await expect(drawer(page)).toContainText('FICTIONAL.PRIVATE.RETAINED.REVIEW');
    for (const name of ['Review private SAIG handoff', 'Record actual transfer evidence', 'Review actual COD response file', 'Download original federal file']) {
        await expect(page.getByRole('button', { name, exact: true })).toHaveCount(0);
    }
    await page.getByRole('button', { name: 'Back to federal files', exact: true }).click();
    await page.getByRole('button', { name: 'Back to Pell award', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Authorize or amend unpaid Pell periods', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('Federal exchange entry is absent without its independent read duty', async ({ page }) => {
    const s = await fixture(page, { role: 'denied' });
    await expect(page.getByRole('button', { name: 'Pell federal exchange', exact: true })).toHaveCount(0);
    expect(s.calls.some(c => c.path.startsWith('/sis/federal-exchanges/'))).toBe(false); expect(s.errors).toEqual([]);
});

test('Federal exchange clears private controls when sensitive download authority is revoked', async ({ page }) => {
    const s = await fixture(page); await prepare(page); await reviewConfirm(page);
    await evidence(page, 'Review private SAIG handoff'); await reviewConfirm(page);
    s.reject = 403; await page.getByRole('button', { name: 'Download original federal file', exact: true }).click();
    await expect(drawer(page)).toContainText('Private controls have been cleared.');
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE');
    await expect(drawer(page).locator('input')).toHaveCount(0);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

test('Federal exchange bounds actual file uploads before submission and clears denied multipart review', async ({ page }) => {
    const s = await fixture(page); await prepare(page); await reviewConfirm(page);
    await evidence(page, 'Review private SAIG handoff'); await reviewConfirm(page); await responseFile(page);
    const upload = page.getByLabel('Actual COD response XML', { exact: true });
    await upload.setInputFiles({ name: 'fictional-large.xml', mimeType: 'application/xml', buffer: Buffer.alloc(2097153, 'x') });
    await qualify(page); await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(upload).toHaveAttribute('aria-invalid', 'true'); expect(s.calls.some(c => c.multipart)).toBe(false);
    await upload.setInputFiles({ name: 'fictional-cod.xml', mimeType: 'application/xml', buffer: Buffer.from('<Fictional/>') });
    await qualify(page); s.reject = 403; await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('Private controls have been cleared.'); await expect(upload).toHaveCount(0);
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE'); expect(s.errors).toEqual([]);
});

test('Federal exchange uses conditional ATB facts with narrow enlarged keyboard review and accessible errors', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await fixture(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' }); await prepare(page);
    const code = page.getByLabel('Documented COD student eligibility basis', { exact: true }); await code.selectOption('01');
    await page.getByLabel('Approved ATB test administrator code', { exact: true }).selectOption('01');
    await page.getByLabel('Approved ATB test code', { exact: true }).fill('13');
    await page.getByLabel('Actual ATB completion date', { exact: true }).fill('2026-01-01');
    await code.selectOption('03'); await expect(page.getByLabel('Actual ATB completion date', { exact: true })).toHaveValue('');
    await page.getByLabel('Approved ATB state process', { exact: true }).selectOption('CA');
    await page.getByLabel('Actual ATB completion date', { exact: true }).fill('2026-01-01'); await qualify(page);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const checkbox = page.getByLabel(/^I authorize preparation of this exact/); await checkbox.uncheck(); await checkbox.focus(); await page.keyboard.press('Space');
    await page.keyboard.press('Tab'); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toBeVisible();
    const input = s.calls.find(c => c.path.endsWith('/prepare/review/')).input;
    expect(input).toMatchObject({ student_eligibility_code: '03', atb_test: null, atb_administrator: null, atb_state: 'CA', atb_completed_on: '2026-01-01' });
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await drawer(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true); expect(s.errors).toEqual([]);
});

test('Federal exchange late private review cannot overwrite a different open record', async ({ page }) => {
    const s = await fixture(page); await prepare(page); s.delayed = true;
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await page.locator('#record-drawer .btn-close').click(); await page.locator('.record-link').first().click();
    s.release(); await expect(drawer(page)).toContainText('FICT.001');
    await expect(page.getByRole('heading', { name: 'Alex Example', exact: true })).toBeVisible();
    await expect(drawer(page)).not.toContainText('Matched SSN ending');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toHaveCount(0);
    expect(s.files).toHaveLength(0); expect(s.errors).toEqual([]);
});

test('Federal exchange selected provider never uses a SAIG handoff or automatic browser dispatch', async ({ page }) => {
    const s = await fixture(page, { seeded: true, provider: 'fictional-gateway' });
    await page.getByRole('button', { name: 'Open retained file', exact: true }).click();
    await expect(drawer(page)).toContainText('This file uses its selected installed provider.');
    await expect(page.getByRole('button', { name: 'Review private SAIG handoff', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Download original federal file', exact: true })).toHaveCount(0);
    expect(s.calls.filter(c => c.path.startsWith('/sis/federal-exchanges/')).every(c => !Object.keys(c.input).length)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('Federal exchange read-only history pages earlier retained actions with current file status', async ({ page }) => {
    const s = await fixture(page, { role: 'read', seeded: true, paginated: true });
    await page.getByRole('button', { name: 'Open retained file', exact: true }).click();
    await expect(drawer(page).locator('article')).toHaveCount(10);
    await page.getByRole('button', { name: 'Earlier file actions', exact: true }).click();
    await expect(drawer(page).locator('article')).toHaveCount(2);
    await expect(drawer(page)).toContainText('Private handoff recorded'); await expect(drawer(page)).toContainText('Federal file preparation');
    await expect(page.getByRole('button', { name: 'Earlier file actions', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});


test('Federal reporting inventory preserves original credit dates and replacement amounts at enlarged width', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page);
    s.disbursements = [{ credit_id: id(600), disbursed_on: '2027-01-06', timezone: 'America/Los_Angeles',
        period_starts_on: '2027-01-05', period_ends_on: '2027-05-20', gross_minor: 20000,
        reduced_minor: 5000, net_minor: 15000, reporting_due_on: '2027-01-21',
        reductions: [{ posted_on: '2027-02-04', timezone: 'America/Los_Angeles', amount_minor: 5000 }] }];
    await page.getByRole('button', { name: 'Refresh federal files', exact: true }).click();
    const body = page.locator('[data-federal-workflow]');
    await expect(body).toContainText('Current net amount of this original credit');
    await expect(body).toContainText('$150.00');
    await expect(body).toContainText('2027-01-06');
    await expect(body).toContainText('2027-02-04');
    await expect(body).toContainText('Compare these local facts with the institution\'s actual COD records.');
    await expect(page.getByRole('button', { name: 'Prepare unpaid Pell origination', exact: true })).toHaveCount(0);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect((await new AxeBuilder({ page }).include('[data-federal-workflow]').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(s.errors).toEqual([]);
});


test('Actual disbursement preparation reviews genuine net credits and original reporting dates', async ({ page }) => {
    const s = await fixture(page, { report: true });
    await fillDisbursement(page);
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('Actual amount to report to COD');
    await expect(drawer(page)).toContainText('$150.00');
    await expect(drawer(page)).toContainText('2027-01-06');
    await expect(drawer(page)).not.toContainText('No disbursements are included');
    await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('Prepared; not recorded as sent');
    const body = s.calls.find(c => c.path.endsWith('/prepare/confirm/')).input;
    expect(body.purpose).toBe('disbursement'); expect(body.previous_id).toBeNull();
    expect(body.credit_ids).toEqual([id(600)]); expect(body).not.toHaveProperty('amount_minor');
    expect(s.errors).toEqual([]);
});

test('Actual disbursement uncertain confirmation reuses the exact operation without another report', async ({ page }) => {
    const s = await fixture(page, { report: true }); await fillDisbursement(page);
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry exact confirmation', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Edit federal action', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Retry exact confirmation', exact: true }).click();
    const calls = s.calls.filter(c => c.path.endsWith('/prepare/confirm/'));
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input);
    expect(s.files).toHaveLength(2); expect(s.errors).toEqual([]);
});

test('Actual disbursement review supports narrow enlarged keyboard access and clears denied evidence', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, { report: true }); await fillDisbursement(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByRole('button', { name: 'Review federal action', exact: true }).focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect((await new AxeBuilder({ page }).include('[data-federal-workflow]').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    s.reject = 403; await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE.REPORT.INVENTORY');
    expect(await page.evaluate(() => JSON.stringify([Object.entries(localStorage), Object.entries(sessionStorage)]))).not.toContain('REPORT.INVENTORY');
    expect(s.errors).toEqual([]);
});


test('Actual disbursement changed delayed reviews cannot confirm an older number or credit group', async ({ page }) => {
    const s = await fixture(page, { report: true }); await fillDisbursement(page); s.delayed = true;
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await page.getByLabel('Actual COD disbursement number', { exact: true }).fill('2');
    await expect(drawer(page).locator('form input[type=checkbox]:checked')).toHaveCount(0);
    s.release(); await expect(drawer(page)).toContainText('The draft changed during review.');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toHaveCount(0);
    expect(s.files).toHaveLength(1); expect(s.accepted.size).toBe(0); expect(s.errors).toEqual([]);
});


async function openRetryResolution(page) {
    const open = page.getByRole('button', { name: 'Open retained file', exact: true });
    await open.nth(1).click();
    await page.getByRole('button', { name: 'Reconcile rejection with accepted retry', exact: true }).click();
    await page.getByLabel('Genuine accepted retry file', { exact: true }).selectOption(id(52));
    await page.getByLabel('Private evidence reference', { exact: true }).fill('FICTIONAL.COMPLETE.RETRY.RESOLUTION');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional actual accepted retry reconciliation.');
    await qualify(page);
}

test('Accepted-retry reconciliation preserves original rejection and exact uncertain receipt', async ({ page }) => {
    const s = await fixture(page, { retry: true, adjustedRetry: true }); await openRetryResolution(page);
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('150.00');
    await expect(drawer(page)).toContainText('200.00');
    await expect(drawer(page)).toContainText('Latest accepted school sequence');
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await page.getByRole('button', { name: 'Retry exact confirmation', exact: true }).click();
    const calls = s.calls.filter(c => c.path.endsWith(`/${id(51)}/confirm/`));
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input);
    expect(calls[0].input).toMatchObject({ kind: 'resolve_retry', accepted_id: id(52),
        source_qualified: true, inventory_qualified: true, retry_qualified: true, qualified: true });
    expect(s.files).toHaveLength(4); expect(s.files[2].status).toBe('accepted');
    expect(s.files[1].history[1].action.result.records.at(-1).code).toBe('R');
    await expect(drawer(page)).toContainText('Original rejection reconciled with an accepted retry');
    await expect(drawer(page)).toContainText('Accepted-retry resolution matches current protected records');
    expect(s.errors).toEqual([]);
});

test('Accepted-retry resolution is keyboard accessible at narrow enlarged width and clears denied evidence', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, { retry: true }); await openRetryResolution(page);
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    await page.getByRole('button', { name: 'Review federal action', exact: true }).focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toBeVisible();
    const axe = await new AxeBuilder({ page }).include('#drawer-body').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(axe.violations).toEqual([]);
    s.reject = 403; await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).not.toContainText('FICTIONAL.COMPLETE.RETRY.RESOLUTION');
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]);
    expect(s.errors).toEqual([]);
});


async function openOriginationRejection(page) {
    await page.getByRole('button', { name: 'Open retained file', exact: true }).click();
    await page.getByRole('button', { name: 'Resolve a rejected unpaid origination', exact: true }).click();
    await page.getByLabel('Private evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.REJECTION.RESOLUTION');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional complete original rejection review.');
    await qualify(page);
}

test('Unpaid origination rejection resolution retains original facts and retries the exact uncertain decision without SSN authority', async ({ page }) => {
    const s = await fixture(page, { rejection: true, role: 'resolver' }); await openOriginationRejection(page);
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('Actual rejected record level');
    await expect(drawer(page)).toContainText('Student');
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await page.getByRole('button', { name: 'Retry exact confirmation', exact: true }).click();
    const calls = s.calls.filter(c => c.path.endsWith(`/${id(50)}/confirm/`));
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input);
    expect(calls[0].input).toMatchObject({ kind: 'resolve_rejection', source_qualified: true,
        inventory_qualified: true, unpaid_qualified: true, copies_controlled_qualified: true, qualified: true });
    expect(calls[0].csrf).toBe('fictional-test-token');
    await expect(drawer(page)).toContainText('The rejected origination has a current recorded resolution.');
    expect(s.files).toHaveLength(1); expect(s.files[0].history.at(-1).action.result.records[2].code).toBe('R');
    expect(s.accepted.size).toBe(1); expect(s.errors).toEqual([]);
});

test('Unpaid origination rejection review invalidates changed delayed qualifications', async ({ page }) => {
    const s = await fixture(page, { rejection: true, role: 'resolver' }); await openOriginationRejection(page); s.delayed = true;
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await page.getByLabel('Private evidence reference', { exact: true }).fill('FICTIONAL.CHANGED.REJECTION');
    await expect(drawer(page).locator('form input[type=checkbox]:checked')).toHaveCount(0);
    s.release(); await expect(drawer(page)).toContainText('The draft changed during review.');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toHaveCount(0);
    expect(s.accepted.size).toBe(0); expect(s.errors).toEqual([]);
});

test('Unpaid origination rejection controls support narrow enlarged keyboard use and clear denied private data', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, { rejection: true, role: 'resolver' }); await openOriginationRejection(page);
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    await page.getByRole('button', { name: 'Review federal action', exact: true }).focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#drawer-body').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await drawer(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    s.reject = 403; await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE.REJECTION.RESOLUTION');
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]); expect(s.errors).toEqual([]);
});

test('Unpaid origination rejection resolution requires its independent duty', async ({ page }) => {
    const s = await fixture(page, { rejection: true, role: 'submit' });
    await page.getByRole('button', { name: 'Open retained file', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Resolve a rejected unpaid origination', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});


test('Unpaid origination duplicate document edit003 remains restricted without offering rejection release', async ({ page }) => {
    const s = await fixture(page, { duplicate: true, role: 'resolver' });
    await page.getByRole('button', { name: 'Open retained file', exact: true }).click();
    await expect(drawer(page)).toContainText('Document edit codes');
    await expect(drawer(page)).toContainText('003');
    await expect(page.getByRole('button', { name: 'Resolve a rejected unpaid origination', exact: true })).toHaveCount(0);
    expect(s.accepted.size).toBe(0); expect(s.errors).toEqual([]);
});


async function fillWebResponse(page) {
    await page.getByRole('button', { name: 'Open retained file', exact: true }).click();
    await evidence(page, 'Review an independent COD web response', 'Actual COD response receipt date');
    await page.getByLabel('Actual COD response receipt date', { exact: true }).fill('2027-01-07');
    await page.getByLabel('Actual COD response XML', { exact: true }).setInputFiles({ name: 'fictional-web.xml',
        mimeType: 'application/xml', buffer: Buffer.from('<FictionalWebResponse>PRIVATE-WEB-BYTES</FictionalWebResponse>') });
    await qualify(page);
}

test('Independent COD web intake preserves its own zero amount and sequence without inventing a school submission', async ({ page }) => {
    const s = await fixture(page, { seeded: true }); await fillWebResponse(page);
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('2027-01-07T12:00:00.0011111111');
    await expect(drawer(page)).toContainText('Actual federal disbursement sequence');
    await expect(drawer(page)).toContainText('$0.00');
    await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('COD web activity observed; reconciliation required');
    expect(s.files).toHaveLength(1); expect(s.files[0].status).toBe('web_review_required');
    expect(s.files[0].history.at(-1).action.kind).toBe('prepare');
    const call = s.calls.find(c => c.path.endsWith('/web/review/'));
    expect(call.multipart).toBe(true); expect(call.csrf).toBe('fictional-test-token');
    expect(s.errors).toEqual([]);
});

test('COD 5.0e web review and exact retry retain the original 5.0d submission and distinct incoming protocol', async ({ page }) => {
    const s = await fixture(page, { seeded: true, webSchema: '5.0e' }); await fillWebResponse(page);
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(drawer(page).locator('dd').filter({ hasText: /^cod-5\.0e$/ })).toHaveCount(1);
    s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await page.getByRole('button', { name: 'Retry exact confirmation', exact: true }).click();
    await expect(drawer(page).locator('dd').filter({ hasText: /^cod-5\.0e$/ })).toHaveCount(1);
    await expect(drawer(page).locator('dd').filter({ hasText: /^cod-5\.0d$/ })).toHaveCount(1);
    expect(s.files[0].file.protocol).toBe('cod-5.0d');
    expect(s.files[0].history[0].action.file.protocol).toBe('cod-5.0e');
    const calls = s.calls.filter(call => call.path.endsWith(`/${id(50)}/confirm/`));
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input);
    expect(s.files).toHaveLength(1); expect(s.errors).toEqual([]);
});

test('COD 5.0e protocol review supports enlarged keyboard use and clears denied private history', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, { seeded: true, webSchema: '5.0e' }); await fillWebResponse(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    const review = page.getByRole('button', { name: 'Review federal action', exact: true });
    await review.scrollIntoViewIfNeeded(); await review.focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toBeVisible();
    await expect(drawer(page)).toContainText('cod-5.0e');
    expect((await new AxeBuilder({ page }).include('#drawer-body').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await drawer(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    s.reject = 403;
    await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).not.toContainText('cod-5.0e');
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE.EVIDENCE');
    expect(s.errors).toEqual([]);
});

test('Independent COD web confirmation recovers the exact frozen operation and preserves an unknown release indicator', async ({ page }) => {
    const s = await fixture(page, { seeded: true }); s.webUnknown = true; await fillWebResponse(page);
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('Reported disbursement release indicator');
    await expect(drawer(page)).not.toContainText('Actual disbursement record; bank money remains separate');
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await page.getByRole('button', { name: 'Retry exact confirmation', exact: true }).click();
    const calls = s.calls.filter(c => c.path.endsWith(`/${id(50)}/confirm/`));
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input);
    expect(calls[0].input.kind).toBe('web_response'); expect(s.files[0].web_responses).toHaveLength(1);
    expect(s.files[0].web_responses[0].result.checkpoint.actual).toBeNull(); expect(s.errors).toEqual([]);
});

test('Independent COD web intake supports narrow enlarged keyboard review and clears denied private evidence', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, { seeded: true }); await fillWebResponse(page);
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    await page.getByRole('button', { name: 'Review federal action', exact: true }).focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#drawer-body').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await drawer(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    s.reject = 403; await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE.EVIDENCE');
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]); expect(s.errors).toEqual([]);
});

test('Independent COD web intake requires current full-SSN source access separately from resolution duty', async ({ page }) => {
    const s = await fixture(page, { seeded: true, role: 'resolver' });
    await page.getByRole('button', { name: 'Open retained file', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review an independent COD web response', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});


async function fillWebQualification(page) {
    await page.getByRole('button', { name: 'Open retained file', exact: true }).click();
    await page.getByRole('button', { name: 'Qualify an observed COD web checkpoint', exact: true }).click();
    await page.getByLabel('Actual accepted COD web response', { exact: true }).selectOption(id(62));
    await page.getByLabel('Actual prior report for this COD number', { exact: true }).selectOption('__new');
    await page.getByLabel('Protected credits for this disbursement', { exact: true }).selectOption([id(600)]);
    await page.getByLabel('Last accepted school-assigned sequence in the complete federal history', { exact: true }).fill('1');
    await page.getByLabel('Private evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.COMPLETE.WEB.HISTORY');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional qualified genuine net zero and external counters.');
    await qualify(page);
}

test('Web financial qualification preserves source zero without a school submission and works under independent resolve without SSN read', async ({ page }) => {
    const s = await fixture(page, { webQualification: true, role: 'resolver' }); await fillWebQualification(page);
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('$0.00'); await expect(drawer(page)).toContainText('66');
    await expect(drawer(page)).toContainText('bank outcomes');
    await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('Recorded web qualification matches');
    expect(s.files).toHaveLength(1); expect(s.files[0].web_checkpoints[0].id).toBe(id(62));
    const review = s.calls.find(c => c.input.kind === 'reconcile_web');
    expect(review.csrf).toBe('fictional-test-token'); expect(review.input.previous_id).toBeNull();
    expect(review.input.last_school_sequence).toBe('1'); expect(s.errors).toEqual([]);
});

test('Web financial qualification freezes and retries its exact uncertain confirmation', async ({ page }) => {
    const s = await fixture(page, { webQualification: true, role: 'resolver' }); await fillWebQualification(page);
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click(); s.uncertain = true;
    await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Edit reviewed details', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Retry exact confirmation', exact: true }).click();
    const calls = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input);
    expect(s.files[0].web_checkpoints).toHaveLength(1); expect(s.errors).toEqual([]);
});

test('Web financial qualification supports narrow enlarged keyboard review and clears denied private references', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, { webQualification: true, role: 'resolver' }); await fillWebQualification(page);
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    await page.getByRole('button', { name: 'Review federal action', exact: true }).focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#drawer-body').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await drawer(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    s.reject = 403; await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE.COMPLETE.WEB.HISTORY');
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]); expect(s.errors).toEqual([]);
});

test('Qualified web checkpoints can supply the actual prior source for a subsequent school report', async ({ page }) => {
    const s = await fixture(page, { webQualification: true }); await fillWebQualification(page); await reviewConfirm(page);
    await page.getByRole('button', { name: 'Back to federal files', exact: true }).click();
    await fillDisbursement(page, id(62));
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    const action = s.proposal.action;
    expect(action.preview.disbursement.sequence).toBe(2); expect(action.preview.disbursement.previous_sequence).toBe(66);
    expect(action.facts.previous_id).toBe(id(62)); expect(action.preview.disbursement.amount_minor).toBe(0);
    expect(s.errors).toEqual([]);
});

test('Web financial qualification requires its independent resolution duty', async ({ page }) => {
    const s = await fixture(page, { webQualification: true, role: 'operator' });
    await page.getByRole('button', { name: 'Open retained file', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Qualify an observed COD web checkpoint', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});


test('Incomplete accepted web evidence cannot be selected for financial qualification or imply an absent predecessor', async ({ page }) => {
    const s = await fixture(page, { webQualification: true, role: 'resolver' });
    s.files[0].web_responses[0].result.checkpoint.previous_sequence = null;
    await page.getByRole('button', { name: 'Open retained file', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Qualify an observed COD web checkpoint', exact: true })).toHaveCount(0);
    await expect(drawer(page)).toContainText('COD web activity observed; reconciliation required');
    expect(s.errors).toEqual([]);
});


async function fillCorrection(page, kind) {
    await page.getByRole('button', { name: 'Open retained file', exact: true }).last().click();
    await page.getByRole('button', { name: 'Qualify corrected COD disbursement values', exact: true }).click();
    await page.getByLabel('Actual corrected federal response', { exact: true }).selectOption(id(63));
    if (kind === 'web') {
        await page.getByLabel('Actual prior report for this COD number', { exact: true }).selectOption('__new');
        await page.getByLabel('Protected credits for this disbursement', { exact: true }).selectOption([id(600)]);
        await page.getByLabel('Last accepted school-assigned sequence in the complete federal history', { exact: true }).fill('1');
    }
    await page.getByLabel('Private evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.CORRECTED.HISTORY');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional corrected net with independent original facts.');
    await qualify(page);
}

for (const kind of ['school', 'web']) test(`Corrected ${kind} values support private reviewed financial qualification without SSN access`, async ({ page }) => {
    const s = await fixture(page, { correction: kind, role: 'resolver' }); await fillCorrection(page, kind);
    await expect(drawer(page)).toContainText('Explicit corrected federal values');
    await expect(drawer(page)).toContainText('$100.00');
    await page.getByRole('button', { name: 'Review federal action', exact: true }).click();
    await expect(drawer(page)).toContainText('$200.00'); await expect(drawer(page)).toContainText('$100.00');
    s.uncertain = true; await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Edit reviewed details', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Retry exact confirmation', exact: true }).click();
    const confirms = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(confirms).toHaveLength(2); expect(confirms[0].input).toEqual(confirms[1].input);
    expect(confirms[0].input.kind).toBe('reconcile_correction'); expect(confirms[0].input.source_kind).toBe(kind);
    expect(confirms[0].csrf).toBe('fictional-test-token'); expect(confirms[0].input.previous_id).toBeNull();
    await expect(drawer(page)).toContainText('Corrected checkpoint qualification matches'); expect(s.errors).toEqual([]);
});

test('Corrected qualification reflows with keyboard review and clears private details on denied confirmation', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page, { correction: 'school', role: 'resolver' }); await fillCorrection(page, 'school');
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    await page.getByRole('button', { name: 'Review federal action', exact: true }).focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm federal action', exact: true })).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#drawer-body').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await drawer(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    s.reject = 403; await page.getByRole('button', { name: 'Confirm federal action', exact: true }).click();
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE.CORRECTED.HISTORY');
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]); expect(s.errors).toEqual([]);
});

test('Corrected qualification requires independent resolution duty', async ({ page }) => {
    const s = await fixture(page, { correction: 'school', role: 'operator' });
    await page.getByRole('button', { name: 'Open retained file', exact: true }).last().click();
    await expect(page.getByRole('button', { name: 'Qualify corrected COD disbursement values', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});
