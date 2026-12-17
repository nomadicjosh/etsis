const id = n => String(n).padStart(26, '0');
const drawer = page => page.locator('#drawer-body');
async function fixture(page) {
    const state = { calls: [], errors: [], deny: false, stale: false, definition: null, faults: {}, gates: {}, proofs: new Map(), accepted: new Map() };
    const income = { id: id(1), code: 'REV', title: 'Fictional income', kind: 'income', currency: 'USD' };
    const bill = { id: id(2), student_id: id(71), term_id: id(72), student_label: 'Fictional Alex', term_label: 'Fictional August', schedule_name: 'Fictional tuition',
        currency: 'USD', version: 2, credits_milli: 3000, pending_minor: 31000, adjustment_minor: 0, can_reprice: true,
        tuition_calculation: { bracket: { from_milli: 0, through_milli: 999999, flat_minor: 0, rate_from_milli: 0, rate_minor: 10000 },
            rated_milli: 3000, variable_minor: 30000, quote_minor: 30000, covered_minor: 0, increases_minor: 0, reductions_minor: 0, invoiced_minor: 0 },
        default_due_on: '2026-08-31', invoices: [], next_invoice_after: null, lines: [
            { key: 'tuition', name: 'Fictional tuition <script>', quoted_minor: 30000, minor: 30000 },
            { key: 'section:fictional', name: 'Section fee', quoted_minor: 1000, minor: 1000 }] };
    const schedule = { id: id(4), version: 1, definition: { name: 'Fictional schedule', currency: 'USD', income, brackets: [{ from_milli: 0, through_milli: 999999, flat_minor: 30000, rate_minor: 0, rate_from_milli: 0 }] } };
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        state.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        const stage = path.endsWith('/confirm/') ? 'commit' : (path.endsWith('/review/') || path.endsWith('/reprice/')) ? 'review'
            : path === `/sis/tuition/bills/${id(2)}/` ? 'bill' : path === `/sis/tuition/invoices/${id(3)}/` ? 'invoice'
            : path.endsWith('/assignment/') ? 'assignment' : /^\/sis\/tuition\/schedules\/[^/]+\/$/.test(path) ? 'schedule' : 'list';
        if (state.gates[stage]) await state.gates[stage];
        if (state.faults[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional interrupted private billing response.' } });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/ledger/') result.items = [income];
        else if (path === '/sis/ui/data/terms/') result.items = [{ id: id(5), code: 'Fictional August' }, { id: id(6), code: 'Fictional September' }];
        else if (path === '/sis/tuition/bills/') {
            if (state.deny) return route.fulfill({ status: 403, json: { error: 'Fictional access lost.' } });
            result.items = [bill];
        } else if (path === `/sis/tuition/bills/${bill.id}/`) result = bill;
        else if (path === '/sis/tuition/schedules/') {
            result.items = state.paged && url.searchParams.has('after') ? [{ ...schedule, id: id(14), definition: { ...schedule.definition, name: 'Fictional later-page schedule' } }] : [schedule];
            if (state.paged && !url.searchParams.has('after')) result.next_after = id(4);
        }
        else if (path === `/sis/tuition/schedules/${id(4)}/`) result = schedule;
        else if (path === '/sis/tuition/assignment/') result = { scope: url.searchParams.get('scope'),
            scope_id: url.searchParams.get('scope_id'), label: 'Fictional August', record: state.assignment || null };
        else if ((path.endsWith('/review/') || path.endsWith('/reprice/')) && path.startsWith('/sis/tuition/')) {
            state.definition = data;
            if (state.hold) await state.hold;
            const definition = { ...data, reference: `INV-${id(3)}`, income, snapshot: { definition: schedule.definition },
                ...(data.lines ? { lines: data.lines.map(l => ({ ...bill.lines.find(b => b.key === l.key), ...l })) } : {}) };
            result = { definition, reason: data.reason, review_token: `fictional-review-${state.proofs.size}` };
            state.proofs.set(result.review_token, { data, path });
        } else if (path === '/sis/tuition/confirm/') {
            if (state.stale) { state.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional source changed.' } }); }
            if (state.accepted.has(data.review_token)) return route.fulfill({ json: state.accepted.get(data.review_token) });
            const original = state.proofs.get(data.review_token); state.definition = original.data;
            if (original.path.includes('/schedule/review/')) { schedule.version++; schedule.definition = { ...original.data, income }; }
            if (original.path.includes('/assignment/review/')) state.assignment = { version: (state.assignment?.version || 0) + 1, definition: original.data };
            result = { id: original.path.includes('/schedule/review/') ? id(4) : original.path.includes('/reprice/') ? id(2) : id(3), bill_id: bill.id };
            state.accepted.set(data.review_token, result);
        } else if (path === `/sis/tuition/invoices/${id(3)}/`) result = {
            id: id(3), bill_id: id(2), student_id: id(71), term_id: id(72), reference: `INV-${id(3)}`, recipient: { name: 'Fictional Alex' }, term_label: bill.term_label,
            issued_at: '2026-08-10T12:00:00Z', due_on: '2026-08-31', currency: 'USD',
            lines: state.definition.lines.map(l => ({ ...l, name: bill.lines.find(b => b.key === l.key).name })), total_minor: 25000 };
        if (state.alter?.[stage]) result = state.alter[stage](result);
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click();
    state.bill = bill; state.schedule = schedule; return state;
}


async function ownerFixture(page, state = {}) {
    const errors = state.errors = []; state.calls = [];
    page.on('pageerror', e => errors.push(e.message));
    const issued = { id: id(3), reference: `INV-${id(3)}`, issued_at: '2026-08-10T12:00:00Z', total_minor: 30000 };
    const bill = { id: id(2), student_label: 'Fictional Alex', term_label: 'Fictional August', currency: 'USD', pending_minor: 1000,
        schedule_name: 'Fictional estimate', credits_milli: 0, adjustment_minor: 0,
        tuition_calculation: { bracket: null, rated_milli: 0, variable_minor: 0, quote_minor: 0, covered_minor: 0, increases_minor: 0, reductions_minor: 0, invoiced_minor: 0 },
        lines: [{ key: 'section', name: 'Fictional course', minor: 1000 }], invoices: [issued], next_invoice_after: null };
    await page.route('**/portal/api/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const stage = path === `/portal/api/tuition/bills/${id(2)}/` ? 'bill' : path === `/portal/api/tuition/invoices/${id(3)}/` ? 'invoice' : 'list';
        state.calls.push(path); if (state.gates?.[stage]) await state.gates[stage];
        if (state.faults?.[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional private billing denial.' } });
        let result = { items: [], next_after: null };
        if (path === '/portal/api/me/') result = { person: { id: id(1), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], applications: [], restrictions: [],
            accounts: [], transcript_requests: [], news: [] };
        else if (path === '/portal/api/accounts/context/') result = { students: [], accounts: [], payment_id: id(20) };
        else if (path === '/portal/api/tuition/bills/') result.items = [bill];
        else if (path === `/portal/api/tuition/bills/${id(2)}/`) result = bill;
        else if (path === `/portal/api/tuition/invoices/${id(3)}/`) result = { ...issued, bill_id: id(2), recipient: { name: 'Fictional Alex' },
            term_label: bill.term_label, due_on: '2026-08-31', currency: 'USD', lines: [{ name: 'Fictional tuition', minor: 30000 }] };
        if (state.alter?.[stage]) result = state.alter[stage](result);
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return state;
}

module.exports = { fixture, ownerFixture, id };
