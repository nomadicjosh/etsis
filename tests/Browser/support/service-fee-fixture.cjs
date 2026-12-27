const id = n => String(n).padStart(26, '0');
const person = id(3), student = id(4), feeId = id(5);
const program = '01K00000000000000000000001', term = '01K00000000000000000000002';
/** Server-shaped facts of a staff entry corrected as recorded in error. */
function correctionDetails(state, data) {
    const kind = data.action.slice(5), key = `${kind}_id`;
    const entry = (state.correctable || []).find(item => item.action === data.action && item.id === data.details[key]);
    if (!entry) return data.details;
    if (kind === 'payment') return { payment_id: entry.id, minor: entry.minor };
    if (kind === 'refund') return { refund_id: entry.id, payment_id: entry.payment_id, minor: entry.minor };
    return { credit_id: entry.id, payment_id: entry.payment_id, minor: entry.minor, currency: 'USD', account_id: entry.account_id, student_id: student };
}
async function fixture(page, purpose = 'application') {
    const state = { calls: [], errors: [], cleared: false, waived: false, used: false, methods: ['card'], pending: null, denied: false, bankReturns: [], faults: {}, gates: {}, payments: [], refunds: [], credits: [], receipts: new Set(), netMinor: null, version: 1, reviews: 0, transcriptRequests: [] };
    const policy = { revision: 1, minor: 2500, currency: 'USD', waivers: true };
    state.policy = policy;
    state.policies = { application: { ...policy, purpose: 'application' }, transcript: { ...policy, purpose: 'transcript' } };
    const fee = () => ({ person_id: person, ...(state.linkedStudent ? { linked_student_id: state.linkedStudent } : {}),
        required: true, fee_id: feeId, purpose, labels: { title: 'Fictional <b>program</b>', term: purpose === 'application' ? '26/FA' : '' },
        target: purpose === 'application' ? { program_id: program, term_id: term } : { student_id: student }, policy,
        ...(state.waived && state.waiverId ? { correctable_waiver_id: state.waiverId } : {}),
        cleared: state.cleared, waived: state.waived, net_minor: state.netMinor ?? (state.cleared && !state.waived ? 2500 : 0),
        applied_to: state.used ? id(6) : null, version: state.version, payments: state.payments, refunds: state.refunds, credits: state.credits, bank_returns: state.bankReturns, methods: state.methods, pending: state.pending, available_minor: state.pending ? 0 : 2500,
        ...(state.creditAccounts ? { credit_accounts: state.creditAccounts } : {}), ...(state.creditBlock ? { credit_block: state.creditBlock } : {}),
        ...(state.serviceEnded ? { service_ended: state.serviceEnded } : {}),
        ...(state.correctable?.length ? { correctable: state.correctable } : {}),
        ...(state.corrected?.length ? { corrected: state.corrected } : {}) });
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const r = route.request(), path = new URL(r.url()).pathname;
        const data = r.postData() ? JSON.parse(new URLSearchParams(r.postData()).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, data, csrf: r.headers()['x-csrf-token'] });
        if (path.startsWith(`/sis/service-fees/${feeId}/`) || path === `/sis/people/${person}/service-fees/page/`) {
            const stage = path === `/sis/service-fees/${feeId}/` ? 'current' : path.split('/').at(-2);
            if (state.gates[stage]) await state.gates[stage];
            if (state.faults[stage]) return route.fulfill({ status: state.faults[stage],
                json: { error: 'Fictional unavailable private fee source.' }, headers: { 'Cache-Control': 'private, no-store' } });
        }
        if (path.startsWith('/portal/api/service-fees/')) {
            const stage = path.endsWith('/history/') ? 'ownerHistory' : path.endsWith('/page/') ? 'ownerPage' : '';
            if (state.gates[stage]) await state.gates[stage];
            if (state.faults[stage]) return route.fulfill({ status: state.faults[stage],
                json: { error: 'Fictional unavailable private fee source.' } });
        }
        if (state.denied && path.startsWith(`/portal/api/service-fees/${feeId}/`)) {
            return route.fulfill({ status: 403, json: { error: 'Fictional fee access changed.' } });
        }
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/')) {
            const source = path.split('/')[4];
            result.items = source === 'people' ? [{ id: person, given_name: 'Fictional', family_name: 'Applicant', institutional_id: 'S-FICTIONAL' }]
                : source === 'programs' ? [{ id: program, code: 'UG', title: 'Fictional program' }] : source === 'terms' ? [{ id: term, code: '26/FA' }] : [];
        } else if (path === `/sis/ui/people/${person}/`) result = { person: { id: { value: person }, givenName: 'Fictional', familyName: 'Applicant', institutionalId: { value: 'S-FICTIONAL' }, ownerUserId: { value: id(9) } } };
        else if (path === '/sis/service-fees/policies/') result = state.policies;
        else if (/^\/sis\/service-fees\/policies\//.test(path)) {
            const purpose = path.split('/').at(-2);
            if (state.policies[purpose].revision !== data.version) return route.fulfill({ status: 409, json: {} });
            const { minor, currency, waivers, version } = data;
            result = { purpose, minor, currency, waivers, revision: version + 1 };
            state.policies[purpose] = result;
            if (state.losePolicySave) { state.losePolicySave = false; return route.abort('failed'); }
        }
        else if (path.endsWith('/service-fees/page/')) {
            result = { person_id: state.wrongPerson ? id(99) : person, after: data.after ?? null, items: [fee()], next_after: null };
            if (path.startsWith('/portal/')) Object.assign(result, { person_id: person, purpose });
            if (data.fee_id) {
                result.fee_id = data.fee_id;
                result.items = data.fee_id === feeId ? [fee()] : [];
                Object.assign(result, state.lookupOverride);
            } else if (state.feePages && !data.after) {
                result.items = Array.from({ length: 10 }, (_, i) => ({ ...fee(), fee_id: id(20 - i) }));
                result.next_after = id(11);
            }
        }
        else if (path.includes('/payment-activity/')) result = { items: [{ id: id(15), currency: 'USD',
            authorized_minor: 2500, capture_minor: 2500, received_minor: state.cleared ? 2500 : null,
            state: state.cleared ? 'paid' : 'reserved', can_retry: !state.cleared, collection: 'card', origin: 'owner', receipts: [] }],
            target: {kind:'fee',id:feeId,after:null,channel:path.startsWith('/sis/') ? 'staff' : 'owner',
                ...(path.startsWith('/sis/') ? { person_id: person, linked_student_id: state.linkedStudent } : {}),
                student_id: purpose === 'transcript' ? student : null, ...state.activityOverride },
            held_minor: state.cleared ? 0 : 2500, next_after: null };
        else if (path.endsWith('/service-fees/prepare/')) result = fee();
        else if (path.endsWith(`/service-fees/${feeId}/`)) result = { ...fee(), ...state.detailOverride };
        else if (path.endsWith('/history/')) {
            result = { items: [{ version: 1, action: 'assess', policy: fee().policy, minor: null, net_minor: 0, payment_version: null, recorded_at: '2026-08-10T10:00:00Z',
                reason: path.startsWith('/sis/') ? 'Fictional assessment.' : null }], next_before: null };
            Object.assign(result, { fee_id: state.wrongHistory ? id(99) : path.split('/').at(-3), before: data.before ?? 201 });
            if (state.historyItems) result.items = state.historyItems;
            if (state.historyPages && data.before === 201) {
                result.items = Array.from({ length: 20 }, (_, i) => ({ version: 21 - i, action: 'payment', currency: 'USD', minor: 10, net_minor: (20 - i) * 10, payment_version: null,
                    balance_after: { basis: 'quote', quote_minor: 2500, due_minor: 2500 - (20 - i) * 10, excess_minor: 0 },
                    recorded_at: '2026-08-11T10:00:00Z', reason: 'Fictional private amount evidence' }));
                result.next_before = 2;
            }
        }
        else if (path.endsWith(`/service-fees/${feeId}/review/`)) result = { fee_id: feeId, operation_id: id(20 + ++state.reviews), action: data.action,
            details: data.action === 'credit' ? { ...data.details, currency: 'USD', student_id: student }
                : data.action?.startsWith('void_') && data.action !== 'void_waiver' ? correctionDetails(state, data) : data.details,
            reason: data.reason, revision: 'a'.repeat(64), review_token: `fictional-fee-review-${state.reviews}`, summary: fee() };
        else if (path.endsWith(`/service-fees/${feeId}/confirm/`)) {
            if (!state.receipts.has(data.operation_id)) {
                state.receipts.add(data.operation_id); state.version++;
                if (data.action === 'waive') { state.waived = true; state.waiverId = data.operation_id; }
                else if (data.action === 'void_waiver') { state.waived = false; state.waiverId = null; }
                else if (data.action === 'payment') {
                    state.payments.push({ ...data.details, payment_id: data.operation_id, currency: 'USD' });
                    state.netMinor = (state.netMinor || 0) + data.details.minor;
                } else if (data.action?.startsWith('void_')) {
                    const entry = state.correctable.find(item => item.action === data.action && item.id === Object.values(data.details).find(v => v === item.id));
                    const kind = data.action.slice(5), list = state[kind === 'payment' ? 'payments' : kind + 's'];
                    state.correctable = state.correctable.filter(item => item !== entry);
                    list.splice(list.findIndex(item => item.payment_id === entry.payment_id && item.minor === entry.minor), 1);
                    state.corrected = [...(state.corrected || []), { action: kind, payment_id: entry.payment_id, minor: entry.minor, id: entry.id }];
                    state.netMinor += kind === 'payment' ? -entry.minor : entry.minor;
                } else if (data.action === 'credit') {
                    const { payment_id, minor, account_id } = data.details;
                    state.credits.push({ payment_id, minor, account_id }); state.netMinor -= minor;
                } else {
                    state.refunds.push(data.details); state.netMinor -= data.details.minor;
                }
                state.cleared = state.waived || state.netMinor >= 2500;
            }
            result = { status: 'recorded', fee_id: feeId, action: data.action, operation_id: data.operation_id };
        }
        else if (path.endsWith(`/service-fees/${feeId}/receipt/`)) {
            if (!state.receipts.has(data.operation_id)) return route.fulfill({ status: 404, json: {} });
            result = { status: 'recorded', fee_id: feeId, action: data.action,
                operation_id: state.wrongReceipt ? id(97) : data.operation_id };
        }
        else if (path.endsWith(`/service-fees/${feeId}/checkout/`)) result = { url: 'https://checkout.stripe.com/c/pay/fictional', cleared: false };
        else if (['/portal/api/me/', '/portal/api/transcript-context/'].includes(path)) result = { person: { id: person, given_name: 'Fictional', family_name: 'Applicant' }, students: purpose === 'transcript' ? [{ id: student, primary_program_id: program }] : [],
            applications: [], accounts: [], contact: {}, news: [], transcript_requests: state.transcriptRequests, request_id: id(10) };
        else if (path === '/portal/api/applications/') result = { person_id: person, items: [] };
        else if (path.includes('/forms/programs/')) result = { id: id(8), submission_id: id(11), application_program_id: program, name: 'Fictional application', fields: [{ key: 'statement', label: 'Fictional plans', type: 'textarea', required: true }], layout: [] };
        else if (path === `/sis/forms/${id(8)}/submissions/`) { state.used = true; result = { id: id(13), submission_id: feeId, status: 'submitted' }; }
        else if (path === '/portal/api/transcripts/') { state.used = true; state.transcriptRequests = [{ id: data.request_id, student_id: data.student_id, delivery: data.delivery, status: 'pending', requested_at: '2026-08-10T17:00:00Z', version: 0 }]; result = { status: 'submitted' }; }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return state;
}

module.exports = { fixture, id, person, student, feeId, program, term };
