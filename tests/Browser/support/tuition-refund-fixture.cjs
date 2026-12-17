const id = n => String(n).padStart(26, '0');
const drawer = page => page.locator('#drawer-body');
async function fixture(page) {
    const state = { calls: [], errors: [], stale: false, denied: false, review: null, status: 'pending', faults: {}, gates: {}, version: 5, proofs: new Map(), accepted: new Map() };
    const policy = { id: id(3), version: 1, definition: { name: 'Fictional refund policy',
        periods: [{ through_day: 30, basis_points: 5000 }], sources: ['term_tuition', 'section_fee'] } };
    const proposal = () => ({ student_id: id(71), term_id: id(72), id: id(1), bill_id: id(2), version: state.version, status: state.status,
        student_label: 'Fictional Student', section_label: 'Fictional course <script>', term_label: 'Fictional August',
        effective_on: '2026-08-20', anchor_on: '2026-08-01', policy_name: policy.definition.name, currency: 'USD',
        basis_points: 5000, decision_minor: state.status === 'approved' ? 12500 : state.status === 'declined' ? 0 : null,
        lines: [{ source_id: id(4), invoice_id: id(5), name: 'Fictional tuition', original_minor: 30000,
            eligible_minor: 30000, offset_minor: 0, available_minor: 30000, minor: 15000,
            approved_minor: state.status === 'approved' ? 12500 : null }] });
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        state.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        const stage = path.endsWith('/confirm/') ? 'commit' : path.endsWith('/review/') ? 'review'
            : path === `/sis/tuition/refunds/${id(1)}/` ? 'case' : path.startsWith('/sis/tuition/refunds/policies/') && path !== '/sis/tuition/refunds/policies/' ? 'policy'
            : path.endsWith('/assignment/') ? 'assignment' : path.endsWith('/policies/') ? 'choices' : 'list';
        if (state.gates[stage]) await state.gates[stage];
        if (state.faults[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional safe interrupted response.' } });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/tuition/refunds/') {
            if (state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access changed.' } });
            Object.assign(result, { bill_id: url.searchParams.get('bill_id'), after: url.searchParams.get('after'), items: [proposal()] });
        } else if (path === `/sis/tuition/refunds/${id(1)}/`) result = proposal();
        else if (path === `/sis/tuition/invoices/${id(5)}/`) result = { id: id(5), bill_id: id(2), student_id: id(71), term_id: id(72), reference: 'INV-FICTIONAL',
            recipient: { name: 'Fictional Student' }, term_label: 'Fictional August', currency: 'USD',
            issued_at: '2026-08-10T12:00:00Z', due_on: '2026-08-31', total_minor: 30000,
            lines: [{ name: 'Fictional tuition', minor: 30000 }] };
        else if (path === '/sis/tuition/schedules/') result.items = [{ id: id(9), version: 1, definition: { name: 'Fictional schedule', currency: 'USD' } }];
        else if (path === '/sis/tuition/refunds/assignment/') result = { scope: url.searchParams.get('scope'), scope_id: url.searchParams.get('scope_id'), label: 'Fictional schedule', bill_id: null, record: state.assignment || null };
        else if (path === `/sis/tuition/refunds/policies/${id(3)}/`) result = policy;
        else if (path === `/sis/tuition/refunds/policies/${id(13)}/`) result = { ...policy, id: id(13), definition: { ...policy.definition, name: 'Fictional later-page policy' } };
        else if (path === '/sis/tuition/refunds/policies/') {
            result.after = url.searchParams.get('after');
            result.items = state.paged && url.searchParams.has('after') ? [{ ...policy, id: id(13), definition: { ...policy.definition, name: 'Fictional later-page policy' } }] : [policy];
            if (state.paged && !url.searchParams.has('after')) result.next_after = id(3);
        }
        else if (path.endsWith('/review/') && path.includes('/tuition/refunds/')) {
            state.review = data;
            if (state.hold) await state.hold;
            result = { definition: path.endsWith('/policy/review/') ? { name: data.name, periods: data.periods,
                sources: ['term_tuition', 'section_fee', 'credit_fee', 'term_fee'].filter(k => data[k]) } : data.action ? { ...data, case_id: id(1) } : data,
                reason: data.reason, review_token: `fictional-proof-${state.proofs.size}` };
            state.proofs.set(result.review_token, data);
        } else if (path === '/sis/tuition/refunds/confirm/') {
            if (state.stale) { state.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional source changed.' } }); }
            if (state.accepted.has(data.review_token)) return route.fulfill({ json: state.accepted.get(data.review_token) });
            state.review = state.proofs.get(data.review_token);
            if (state.review.action) state.status = state.review.action === 'approve' ? 'approved' : 'declined';
            else if (state.review.periods) {
                policy.definition = { name: state.review.name, periods: state.review.periods,
                    sources: ['term_tuition', 'section_fee', 'credit_fee', 'term_fee'].filter(k => state.review[k]) };
                policy.version++;
            }
            if (state.review.scope) state.assignment = { id: id(3), version: (state.assignment?.version || 0) + 1, definition: state.review };
            result = { id: state.review.action ? id(1) : id(3), kind: state.review.action ? 'credit' : state.review.scope ? 'assignments' : 'policies' };
            state.accepted.set(data.review_token, result);
        }
        if (state.alter?.[stage]) result = state.alter[stage](result);
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click();
    state.policy = policy; return state;
}

async function ownerFixture(page, state = {}) {
    const errors = state.errors = []; state.calls = []; page.on('pageerror', e => errors.push(e.message));
    const proposal = { id: id(1), bill_id: id(2), version: 6, status: 'approved', student_label: 'Fictional Student',
        section_label: 'Fictional course', term_label: 'Fictional August', effective_on: '2026-08-20', anchor_on: '2026-08-01',
        policy_name: 'Fictional refund policy', currency: 'USD', basis_points: 5000, decision_minor: 12500,
        lines: [{ name: 'Fictional tuition', original_minor: 30000, eligible_minor: 30000,
            offset_minor: 0, available_minor: 30000, minor: 15000, approved_minor: 12500 }] };
    const bill = { id: id(2), student_label: proposal.student_label, term_label: proposal.term_label, currency: 'USD',
        schedule_name: 'Fictional estimate', credits_milli: 0, adjustment_minor: 0,
        tuition_calculation: { bracket: null, rated_milli: 0, variable_minor: 0, quote_minor: 0, covered_minor: 0, increases_minor: 0, reductions_minor: 0, invoiced_minor: 0 },
        pending_minor: 0, lines: [], invoices: [], next_invoice_after: null };
    await page.route('**/portal/api/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const stage = path === '/portal/api/tuition/refunds/' ? 'list' : path === `/portal/api/tuition/refunds/${id(1)}/` ? 'detail' : 'other';
        state.calls.push(path);
        if (state.gates?.[stage]) await state.gates[stage];
        if (state.faults?.[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional private denial detail.' } });
        let result = { items: [], next_after: null };
        if (path === '/portal/api/me/') result = { person: { id: id(8), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], applications: [], restrictions: [],
            accounts: [], transcript_requests: [], news: [] };
        else if (path === '/portal/api/accounts/context/') result = { students: [], accounts: [], payment_id: id(20) };
        else if (path === '/portal/api/tuition/bills/') result.items = [bill];
        else if (path === `/portal/api/tuition/bills/${id(2)}/`) result = bill;
        else if (path === '/portal/api/tuition/refunds/') {
            const params = new URL(route.request().url()).searchParams;
            Object.assign(result, { bill_id: params.get('bill_id'), after: params.get('after'), items: [proposal] });
        }
        else if (path === `/portal/api/tuition/refunds/${id(1)}/`) result = proposal;
        if (state.alter?.[stage]) result = state.alter[stage](result);
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return state;
}

module.exports = { fixture, ownerFixture, id };
