const { expect } = require('@playwright/test');
const id = n => String(n).padStart(26, '0');
const person = id(1), student = id(2), feeId = id(3);
async function fixture(page, options = {}) {
    const s = { calls: [], errors: [], requests: [], paid: false, cleared: false, reads: 0, lostRequest: false, lostCancel: false,
        faults: {}, gates: {}, alters: {}, ...options };
    const fee = () => ({ required: true, fee_id: feeId, purpose: 'transcript', target: { student_id: student },
        labels: { title: 'Fictional transcript fee', term: '' }, policy: { revision: 1, minor: 2500, currency: 'USD', waivers: true },
        cleared: s.cleared, net_minor: s.cleared ? 2500 : 0, waived: false, applied_to: s.requests.find(row => row.id === feeId)?.id || null,
        version: 1, payments: [], refunds: [], bank_returns: [], methods: ['card'], available_minor: s.cleared ? 0 : 2500 });
    page.on('pageerror', error => s.errors.push(error.message));
    await page.route('**/portal/api/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        const stage = path === '/portal/api/transcript-context/' ? 'me' : path.endsWith('/service-fees/prepare/') ? 'prepare'
            : path === `/portal/api/service-fees/${feeId}/` ? 'fee' : path === '/portal/api/transcripts/' ? 'request'
                : path.includes('/transcripts/') && path.endsWith('/status/') ? 'cancel' : 'other';
        s.calls.push({ stage, path, data, csrf: req.headers()['x-csrf-token'] });
        if (s.gates[stage]) await s.gates[stage];
        if (s.faults[stage]) return route.fulfill({ status: s.faults[stage], json: { error: 'Fictional private request diagnostic.' } });
        let result = { items: [], next_after: null };
        if (stage === 'me') result = { person: { id: person, given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            students: [{ id: student, primary_program_id: '01K00000000000000000000001' }], applications: [], contact: {}, restrictions: [], accounts: [], news: [],
            request_id: id(100 + ++s.reads), transcript_requests: s.requests.map(({ recipient, ...row }) => row) };
        else if (path.endsWith('/service-fees/page/')) result = { purpose: 'transcript', items: s.paid ? [fee()] : [], next_after: null, person_id: person, after: data.after ?? null };
        else if (stage === 'prepare') result = s.paid ? fee() : { required: false, fee_id: null, cleared: true };
        else if (stage === 'fee') result = fee();
        else if (stage === 'request') {
            const old = s.requests.find(row => row.id === data.request_id);
            if (old && (old.student_id !== data.student_id || old.delivery !== data.delivery || old.recipient !== data.recipient)) return route.fulfill({ status: 400, json: { error: 'Fictional changed original intent.' } });
            if (!old) s.requests.unshift({ id: data.request_id, student_id: data.student_id, delivery: data.delivery, recipient: data.recipient,
                requested_at: '2026-08-10T17:00:00Z', status: 'pending', version: 0 });
            result = { id: data.request_id, status: 'pending' };
            if (s.lostRequest) { s.lostRequest = false; return route.fulfill({ status: 503, json: { error: 'Fictional lost accepted reply.' } }); }
        } else if (stage === 'cancel') {
            const row = s.requests.find(item => item.id === path.split('/')[4]);
            if (row.status !== 'pending') return route.fulfill({ status: 400, json: { error: 'Fictional prepared or finished request.' } });
            if (row.version !== data.version) return route.fulfill({ status: 409, json: { error: 'Fictional changed request.' } });
            row.status = 'cancelled'; row.version++; result = { status: 'changed' };
            if (s.lostCancel) { s.lostCancel = false; return route.fulfill({ status: 503, json: { error: 'Fictional lost cancellation reply.' } }); }
        } else if (path.includes('/transcript/')) result = { items: [] };
        else if (path === '/portal/api/enrollment-verification/') result = s.verification ?? { enabled: false, note: null };
        if (s.alters[stage]) result = s.alters[stage](result);
        await route.fulfill({ status: stage === 'request' ? 201 : 200, json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/portal/student/transcripts/'); await expect(page.getByRole('button', { name: 'Request official transcript', exact: true })).toBeVisible(); return s;
}
module.exports = { fixture, id, person, student, feeId };
