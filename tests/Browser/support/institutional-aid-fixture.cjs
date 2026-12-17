const { recordAction } = require('./workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
async function fixture(page, portal = false, status = 'offered', options = {}) {
    const account = { id: id(1), student_id: id(2), term_id: id(3), currency: 'USD', balance_minor: 12345,
        institutional_id: 'FICT.001', title: 'Fictional account' };
    const liability = { id: id(4), code: 'AID', title: 'Fictional grant liability', kind: 'liability', currency: 'USD' };
    const fund = { id: id(5), version: 1, event_id: id(15), definition: { name: 'Fictional institutional grant',
        currency: 'USD', source: 'institutional_grant', liability: { id: liability.id, code: liability.code, title: liability.title },
        verify_enrollment: true, active: true } };
    const otherFund = { ...fund, id: id(7), definition: { ...fund.definition, name: 'Fictional second institutional grant' } };
    const initialVersions = { offered: 1, accepted: 2, declined: 2, cancelled: 2, disbursed: 3, returned: 4 };
    const state = { alter: options.alter, faults: options.faults || {}, gates: options.gates || {}, paged: options.paged || false, proofs: new Map(), accepted: new Map(), calls: [], errors: [], status, version: initialVersions[status], denied: false, stale: false, late: false, fund, account };
    const definition = () => ({ ...(portal ? {} : { student_id: account.student_id }), account_id: account.id, title: 'Fictional fall aid', terms: 'Fictional terms <script>stay plain text</script>',
        currency: 'USD', total_minor: 3000, deadline: '2026-09-01', available_on: '2026-08-10', status: state.status,
        ...state.package, status: state.status,
        ...(portal ? { disbursed_on: ['disbursed', 'returned'].includes(state.status) ? '2026-08-12' : null,
            returned_on: state.status === 'returned' ? '2026-08-13' : null } : {}),
        lines: state.package?.lines || (portal ? [{ name: fund.definition.name, minor: 3000 }] : [{ fund_id: fund.id, fund: fund.definition, minor: 3000 }]) });
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const req = route.request(), u = new URL(req.url()), path = u.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, url: path + u.search, data, csrf: req.headers()['x-csrf-token'] });
        if (path.includes('/aid/') && state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access changed.' } });
        const stage = path.endsWith('/confirm/') ? 'commit' : path.endsWith('/review/') || path.endsWith('/offer/') ? 'review'
            : /\/aid\/funds\/[^/]+\/$/.test(path) ? 'fund' : path.includes('/aid/packages/') ? 'package'
            : path.includes('/aid/accounts/') ? 'scope' : path.endsWith('/aid/funds/') ? 'choices' : path.endsWith('/aid/chart/') ? 'chart' : 'other';
        if (state.gates[stage]) await state.gates[stage];
        if (state.faults[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional interrupted aid response.' } });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/accounts/') result = { items: [account], next_after: null };
        else if (path === `/sis/accounts/${account.id}/`) result = { ...account, entries: state.status === 'disbursed'
            ? [{ operation_id: id(20), type: 'payment', minor: 3000, currency: 'USD', aid_package_id: id(6), reversed: false }] : [], position: 2 };
        else if (path === '/portal/api/accounts/context/') result = {
            students: [{ id: account.student_id, institutional_id: account.institutional_id }], accounts: [account], payment_id: id(18),
        };
        else if (path === '/portal/api/me/') result = { person: { id: id(8), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], applications: [], restrictions: [],
            accounts: [account], transcript_requests: [], news: [] };
        else if (path.endsWith(`/aid/funds/${fund.id}/`)) result = fund;
        else if (path.endsWith(`/aid/funds/${otherFund.id}/`)) result = otherFund;
        else if (path.endsWith('/aid/funds/')) {
            result.after = u.searchParams.get('after') || null;
            result.items = state.paged ? u.searchParams.has('after') ? [otherFund] : [fund] : [fund, otherFund];
            if (state.paged && !u.searchParams.has('after')) result.next_after = fund.id;
        }
        else if (path.endsWith('/aid/chart/')) result.items = [liability];
        else if (path.endsWith(`/aid/accounts/${account.id}/`)) {
            const after = u.searchParams.get('after');
            const ids = portal && state.packagePages ? after ? [41] : Array.from({ length: 20 }, (_, i) => 21 + i) : [6];
            result = { items: ids.map(value => ({ id: id(value), version: state.version, definition: definition() })),
                next_after: portal && state.packagePages && !after ? id(40) : null,
                after,
                ...(portal ? {} : { student_id: account.student_id }), currency: 'USD', term_code: 'Fictional fall', account_id: account.id };
        } else if (path.endsWith(`/aid/packages/${id(6)}/`) || portal && state.packagePages && /\/aid\/packages\/[^/]+\/$/.test(path)) {
            result = { id: path.split('/').at(-2), version: state.version, definition: definition(),
                term_code: 'Fictional fall', balance_minor: 12345,
                history: Array.from({ length: state.version }, (_, i) => ({ version: i + 1,
                    status: i === state.version - 1 ? state.status : ['offered', 'accepted', 'disbursed'][i], recorded_on: '2026-08-10' })) };
        }
        else if (path.includes('/aid/') && (path.endsWith('/review/') || path.endsWith('/offer/'))) {
            if (state.late) await new Promise(resolve => setTimeout(resolve, 150));
            state.action = path.includes('/funds/') ? 'funds' : path.endsWith('/offer/') ? 'offer' : data.action;
            const d = state.action === 'funds' ? { ...fund.definition, name: data.name } : { ...definition(), ...(state.action === 'offer' ? { title: data.title, terms: data.terms, deadline: data.deadline, available_on: data.available_on, total_minor: data.lines.reduce((sum, l) => sum + l.minor, 0), lines: data.lines.map(l => ({ fund_id: l.fund_id, minor: l.minor, fund: (l.fund_id === fund.id ? fund : otherFund).definition })) } : {}), status: ({ accept: 'accepted', decline: 'declined', cancel: 'cancelled', disburse: 'disbursed', return: 'returned' })[state.action] || 'offered' };
            result = { id: state.action === 'funds' ? fund.id : id(6), definition: d, reason: portal ? undefined : data.reason, review_token: state.proofs.size ? `fictional-aid-review-${state.proofs.size}` : 'fictional-aid-review', basis: ['disburse', 'return'].includes(state.action)
                ? { balance_minor: 12345, sources: { accounting: { posted_on: '2026-08-10' } } } : {} };
            result.operation_id = id(100 + state.proofs.size);
            result.decision_version = state.action === 'offer' ? 1 : data.version + 1;
            state.proofs.set(result.review_token, { action: state.action, data, definition: d });
        } else if (path.endsWith('/aid/confirm/')) {
            if (state.stale) { state.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional source changed.' } }); }
            if (state.accepted.has(data.review_token)) return route.fulfill({ json: state.accepted.get(data.review_token) });
            const reviewed = state.proofs.get(data.review_token); state.action = reviewed.action;
            if (state.action === 'offer') { state.package = reviewed.definition; state.version = 0; }
            if (state.action === 'funds') { fund.definition = reviewed.definition; fund.version = reviewed.data.version + 1; }
            state.status = ({ accept: 'accepted', decline: 'declined', cancel: 'cancelled', disburse: 'disbursed', return: 'returned' })[state.action] || 'offered';
            ++state.version; result = { id: state.action === 'funds' ? fund.id : id(6), version: state.action === 'funds' ? fund.version : state.version, event_id: id(16) };
            state.accepted.set(data.review_token, result);
        }
        if (state.alter?.[stage]) result = state.alter[stage](result);
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    if (portal) {
        await page.goto('/portal/student/accounts/');
        await page.getByRole('button', { name: 'Institutional financial aid', exact: true }).click();
    } else {
        await page.goto('/admin/workspace/accounts/'); await page.locator('.record-link').first().click();
        await recordAction(page, 'Institutional financial aid');
    }
    return state;
}

module.exports = { fixture, id };
