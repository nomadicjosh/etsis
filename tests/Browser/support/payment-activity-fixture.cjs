const { expect } = require('@playwright/test');
const { recordAction } = require('./workspace-actions.cjs');
const id = n => `01K${String(n).padStart(23, '0')}`;
const account = id(6), term = id(2), student = id(4), payment = id(15);
async function fixture(page, portal = false, options = {}) {
    const state = { phase: 'reserved', collection: 'card', denied: false, next: false, calls: [], errors: [], faults: {}, gates: {}, receipt: false, receiptStatus: 'uncertain', receiptVersion: 2, proofs: new Map(), accepted: new Set(), ...options };
    const row = { id: account, student_id: student, term_id: term, currency: 'USD', balance_minor: 12345,
        institutional_id: 'FICT.001', title: 'Fictional account' };
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const r = route.request(), u = new URL(r.url()), path = u.pathname;
        const data = r.postData() ? JSON.parse(new URLSearchParams(r.postData()).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, query: u.search, data, csrf: r.headers()['x-csrf-token'] });
        const stage = path.includes('/payment-receipts/') ? path.endsWith('/confirm/') ? 'commit' : path.endsWith('/status/') ? 'status' : 'review' : path.includes('/payment-activity/') ? path.endsWith('/retry/') ? 'verify' : 'activity' : null;
        if (state.gates[stage]) await state.gates[stage];
        if (state.faults[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional private provider diagnostic.' } });
        let result = { items: [], next_after: null };
        if (stage === 'review') {
            const proof = `fictional-receipt-${state.proofs.size + 1}`; state.proofs.set(proof, { ...data });
            result = { review_token: proof, role: 'student', reason: data.reason.trim(), receipt_id: id(16),
                payment_id: state.next ? id(14) : payment, version: data.version, attempt_id: id(100 + state.proofs.size) };
        } else if (stage === 'status') {
            if (!state.accepted.has(data.review_token)) return route.fulfill({ status: 409, json: {} });
            result = { receipt_id: id(16), payment_id: state.next ? id(14) : payment, role: 'student', status: state.receiptStatus,
                attempt_id: state.wrongAttempt ? id(900) : id(100 + state.proofs.size), version: state.receiptVersion };
        } else if (stage === 'commit') {
            if (!state.accepted.has(data.review_token)) {
                const proof = state.proofs.get(data.review_token);
                if (proof.version !== state.receiptVersion) return route.fulfill({ status: 409, json: { error: 'Fictional changed receipt.' } });
                state.accepted.add(data.review_token); state.receiptStatus = 'queued'; state.receiptVersion++;
            }
            result = { receipt_id: id(16), payment_id: state.next ? id(14) : payment, role: 'student', status: state.receiptStatus,
                attempt_id: state.wrongConfirmation ? id(900) : id(100 + state.proofs.size), version: state.receiptVersion };
        } else if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/accounts/') result = { items: [row], next_after: null };
        else if (path === `/sis/accounts/${account}/` || path === `/portal/api/accounts/${account}/`) result = { ...row, entries: [], position: 4 };
        else if (path === '/portal/api/accounts/context/') result = { students:[{id:student}], accounts:[row], payment_id:payment };
        else if (path === '/portal/api/me/') result = { person: { id: id(3), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], applications: [], restrictions: [],
            accounts: [row], transcript_requests: [], news: [], payment_id: payment };
        else if (path.endsWith('/payments/status/')) result = { enabled: true, methods: ['card'] };
        else if (path.includes('/payment-activity/') && path.endsWith('/retry/')) result = { status: 'queued' };
        else if (path.includes('/payment-activity/')) {
            if (state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access lost.' } });
            const after = u.searchParams.get('after');
            const [kind,targetId] = path.split('/payment-activity/')[1].split('/');
            const item = { id: state.next && after ? id(14) : payment, currency: 'USD', authorized_minor: 12345, capture_minor: 11345,
                received_minor: ['received', 'paid', 'returned', 'return_pending', 'return_review'].includes(state.phase) ? 11345 : null,
                collection: state.collection, state: state.phase, origin: 'owner',
                receipts: state.receipt && (!state.next || after) ? [{ id: id(16), role: 'student', status: state.receiptStatus, version: state.receiptVersion }] : [],
                can_retry: state.phase !== 'returned' };
            result = { items: state.next && !after ? Array.from({length:20}, (_,i) => ({...item,id:id(34-i)})) : [item],
                target: {kind,id:targetId,after,channel:portal ? 'owner' : 'staff', ...(portal ? {} : {student_id: student})},
                held_minor: 11345, next_after: state.next && !after ? payment : null };
        }
        if (stage === 'activity' && state.alter) result = state.alter(result);
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    if (portal) {
        await page.goto('/portal/student/accounts/');
        await page.getByRole('button', { name: 'Payment activity', exact: true }).click();
    } else {
        await page.goto('/admin/workspace/accounts/');
        await page.locator('.record-link').first().click();
        await recordAction(page, 'Payment activity');
    }
    if (!state.gates.activity && !state.faults.activity) await expect(page.getByRole('button', { name: 'Refresh payment activity', exact: true })).toBeVisible();
    return state;
}


module.exports = { fixture, id, account, payment };
