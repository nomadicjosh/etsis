const { expect } = require('@playwright/test');
const id = n => String(n).padStart(26, '0');
const token = `${id(1)}.${'a'.repeat(43)}`;
const fault = status => ({ status, json: { error: 'Fictional private upstream diagnostic.' } });
async function publicFixture(page, currency = 'USD', methods = ['card']) {
    const state = { calls: [], errors: [], phase: null, collection: 'card', methods, access: true, denied: false, replies: {}, queues: {} };
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/payer/api/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname, stage = path.split('/').filter(Boolean).at(-1);
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        state.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        const reply = state.queues[stage]?.shift() || state.replies[stage];
        if (reply?.gate) await reply.gate;
        if (reply?.status) return route.fulfill(fault(reply.status));
        if (state.denied) return route.fulfill(fault(403));
        let result = { ready: true };
        if (path.endsWith('/state/')) result = { access_active: state.access, term_label: state.access ? 'Fictional past term' : null, currency,
            due_minor: state.access ? 12345 : null, available_minor: 12345, enabled: true, methods: state.methods, can_start: !state.phase && state.access,
            can_next: state.phase === 'paid' && state.access, can_resume: state.phase === 'open' && state.access, payment: state.phase ? { state: state.phase, collection: state.collection, authorized_minor: 3456, received_minor: state.phase === 'paid' ? 3456 : 0,
                can_verify: state.phase !== 'paid' } : null, receipts: state.phase === 'paid' ? [{ role: 'payer', status: 'queued' }] : [] };
        else if (path.endsWith('/checkout/')) { state.phase = 'open'; state.collection = data.collection || state.collection; result = { url: 'https://checkout.stripe.com/c/pay/fictional-payer' }; }
        else if (path.endsWith('/verify/')) { state.phase = 'paid'; result = { status: 'queued' }; }
        await route.fulfill({ json: { ...result, ...reply?.json }, headers: { 'Cache-Control': 'private, no-store', 'Referrer-Policy': 'no-referrer' } });
    });
    await page.goto(`/payer/#${token}`); await expect(page.getByLabel('Payment amount', { exact: true })).toBeVisible(); return state;
}
async function ownerFixture(page, active = false, options = {}) {
    const state = { calls: [], errors: [], active, version: active ? 1 : 0, faults: {}, gates: {}, proofs: new Map(), accepted: new Set(), ...options };
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/portal/api/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        const stage = path.endsWith('/payer-link/') ? 'current' : path.endsWith('/payer-link/review/') ? 'review' : path.endsWith('/payer-link/confirm/') ? 'commit' : null;
        state.calls.push({ path, data });
        if (state.gates[stage]) await state.gates[stage];
        if (state.faults[stage]) return route.fulfill(fault(state.faults[stage]));
        let result = { items: [], next_after: null };
        if (path === '/portal/api/me/') result = { person: { id: id(2), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' }, contact: { preferred_name: '', phone: '', address: '', version: 0 },
            students: [], applications: [], restrictions: [], accounts: [{ id: id(1), term_id: id(3), balance_minor: 12345, currency: 'USD' }], transcript_requests: [], news: [] };
        else if (stage === 'current') {
            result = { account_id: id(1), term_id: id(3), version: state.version, status: state.active ? 'active' : state.version ? 'revoked' : 'none',
                url: state.active ? `https://campus.example.invalid/payer/#${id(1)}.${String(state.version).padStart(43, 'x')}` : null };
            if (state.alter) result = state.alter(result);
        } else if (stage === 'review') {
            const proof = `fictional-link-${state.proofs.size + 1}`; state.proofs.set(proof, { ...data }); result = { action: data.action, review_token: proof };
        } else if (stage === 'commit') {
            if (!state.accepted.has(data.review_token)) {
                const proof = state.proofs.get(data.review_token);
                if (!proof || proof.version !== state.version) return route.fulfill(fault(409));
                state.active = proof.action !== 'revoke'; state.version++; state.accepted.add(data.review_token);
            }
            result = { accepted: true };
        }
        await route.fulfill({ json: result });
    });
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Share a payment link', exact: true }).click();
    if (!state.gates.current && !state.faults.current) await expect(page.getByRole('button', { name: 'Refresh payment link details', exact: true })).toBeVisible();
    return state;
}
module.exports = { id, token, publicFixture, ownerFixture };
