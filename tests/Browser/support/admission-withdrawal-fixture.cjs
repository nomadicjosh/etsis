const path = require('node:path');
const recovery = require('../admission-recovery-setup.cjs');
const labels = require('./admission-labels.cjs');
async function fixture(page, action = 'request', staff = false, queue = false) {
    const markup = `<!doctype html><html lang="en"><head><title>Fictional application withdrawal</title></head><body>
        <main class="container py-4"><h1>Fictional application</h1><a href="#other">Another workflow</a>
        ${staff ? '<aside id="record-drawer" class="offcanvas offcanvas-end" tabindex="-1" aria-labelledby="record-title"><h2 id="record-title">Fictional application</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close record"></button>' : ''}
        <div id="requests" class="${staff ? 'offcanvas-body' : ''}"></div>${staff ? '</aside>' : ''}</main></body></html>`;
    await page.route('**/withdrawal-browser-fixture/', route => route.fulfill({ contentType: 'text/html', body: markup,
        headers: { 'Cache-Control': 'private, no-store' } })); await page.goto('/withdrawal-browser-fixture/');
    await page.addStyleTag({ path: path.resolve('public/assets/vendor/bootstrap.min.css') });
    await page.addScriptTag({ path: path.resolve('public/assets/vendor/bootstrap.bundle.min.js') });
    await recovery(page); await labels(page, 'admission-withdrawal-labels'); await page.addScriptTag({ path: path.resolve('public/assets/js/admission-withdrawals.js') });
    if (queue) {
        await labels(page, 'admission-office-queue-labels', '/admin/workspace/applications/');
        await page.addScriptTag({ path: path.resolve('public/assets/js/admission-office-queue.js') });
    }
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    await page.evaluate(({ action, staff, queue }) => {
        const node = (tag, attributes = {}, ...children) => {
            const element = document.createElement(tag);
            for (const [key, value] of Object.entries(attributes)) {
                if (value === null || value === undefined) continue;
                if (key.startsWith('on') && typeof value === 'function') element.addEventListener(key.slice(2), value);
                else if (typeof value === 'boolean') element[key] = value; else element.setAttribute(key, value);
            }
            element.append(...children.flat(Infinity).filter(value => value !== null && value !== undefined)); return element;
        };
        const pending = !['request', 'direct'].includes(action);
        const row = { id: '8'.padStart(26, '1'), reason: 'Fictional original applicant reason.', status: 'pending', requested_at: '2026-08-10T10:00:00-07:00', response: null, version: 1 };
        const s = window.withdrawalState = { calls: [], faults: {}, gates: {}, release: {}, reviews: {}, receipts: {}, serial: 0, lost: false,
            callbackFailure: false, notices: [], outcomes: [], opened: [], mismatch: false,
            data: { application_id: 'fictional-application', channel: staff ? 'staff' : 'owner', after: null, items: pending ? [row] : [], next: null, policy: { mode: action === 'direct' ? 'direct' : 'request', revision: 0 },
                application_status: 'accepted', has_pending: pending, pending_id: pending ? row.id : null },
            older: [{ id: '0'.repeat(26), reason: 'Fictional older request reason.', status: 'declined', requested_at: '2026-08-09T10:00:00-07:00', response: 'Fictional older response.' }] };
        s.pause = stage => { s.gates[stage] = new Promise(resolve => { s.release[stage] = () => { delete s.gates[stage]; resolve(); }; }); };
        const editor = window.createAdmissionWithdrawals({ node, notify: text => s.notices.push(text), task: run => Promise.resolve().then(run),
            request: async (url, method, data) => {
                const stage = url.includes('/withdrawal-requests/') ? 'queue' : url.endsWith('/review/') ? 'review' : url.endsWith('/commit/') ? 'commit' : 'current';
                s.calls.push({ stage, url, data: structuredClone(data || {}) }); if (s.gates[stage]) await s.gates[stage];
                if (s.faults[stage]) throw Object.assign(new Error('Fictional private upstream diagnostic.'), { status: s.faults[stage] });
                if (stage === 'queue') {
                    const id = n => String(n).padStart(26, '0'), later = url.includes('after=');
                    return { after: new URL(url, location.origin).searchParams.get('after') || null, items: Array.from({ length: later ? 1 : 20 }, (_, n) => ({ id: id(later ? 21 : n + 1),
                        application_id: id(later ? 121 : n + 101), given_name: 'Fictional',
                        family_name: later ? 'Older applicant' : n ? `Additional applicant ${n}` : 'Current applicant', application_status: 'accepted' })),
                    next: later ? null : id(20) };
                }
                if (url.includes('/receipts/')) {
                    const path = new URL(url, location.origin);
                    const operation = path.pathname.split('/').at(-2);
                    const token = Object.keys(s.reviews).find(key => s.reviews[key].reviewed.operation_id === operation);
                    if (!s.receipts[token]) throw Object.assign(new Error(), { status: 404 });
                    const saved = s.receipts[token];
                    const item = [...s.data.items, ...s.older].find(row => row.id === saved.request_id);
                    const comparison = path.searchParams.get('compare') === '1' && item
                        ? { current: { request_id: item.id, version: item.version, status: item.status,
                            updated_at: '2026-08-10T10:00:00-07:00' } } : {};
                    return { operation_id: operation, channel: s.data.channel, application_id: s.data.application_id,
                        result: { ...saved, effective_at: '2026-08-10T10:00:00-07:00' }, ...comparison, ...s.receiptOverride };
                }
                if (stage === 'review') {
                    const token = `fictional-withdrawal-proof-${++s.serial}`;
                    const current = data.request_id ? [...s.data.items, ...s.older].find(r => r.id === data.request_id) : null;
                    const operation = String(50 + s.serial).padStart(26, '0');
                    const reviewed = { application_id: s.data.application_id, channel: s.data.channel, operation_id: operation,
                        request_id: data.request_id || operation, action: data.action, reason: data.reason, request: current ? { ...current, ...(s.mismatch ? { id: 'wrong-request' } : {}) } : null,
                        application_status: s.data.application_status, review_token: token };
                    s.reviews[token] = { reviewed, id: reviewed.request_id }; return structuredClone(reviewed);
                }
                if (stage === 'commit') {
                    if (!s.receipts[data.review_token]) {
                        const { reviewed: r, id } = s.reviews[data.review_token], status = ({ request: 'pending', direct: 'withdrawn', cancel: 'cancelled', approve: 'approved', decline: 'declined' })[r.action];
                        let item = [...s.data.items, ...s.older].find(row => row.id === id);
                        if (!item) { item = { id, reason: r.reason, requested_at: '2026-08-10T10:00:00-07:00', version: 0 }; s.data.items.unshift(item); }
                        item.status = status; item.version++; if (staff) item.response = r.reason;
                        if (['direct', 'approve'].includes(r.action)) s.data.application_status = 'withdrawn';
                        s.data.has_pending = status === 'pending'; s.data.pending_id = status === 'pending' ? id : null;
                        s.receipts[data.review_token] = { request_id: id, status, application_status: s.data.application_status, version: item.version };
                    }
                    if (s.lost) { s.lost = false; throw Object.assign(new Error('Fictional discarded accepted reply.'), { status: 503 }); }
                    return structuredClone(s.receipts[data.review_token]);
                }
                const after = new URL(url, location.origin).searchParams.get('after');
                const items = after ? s.older : [...s.data.items];
                if (!after) {
                    while (items.length < 10) items.push({ ...s.older[0], status: 'cancelled', reason: 'Fictional past request.',
                        id: String(10 - items.length).padStart(26, '0'), response: null });
                }
                return structuredClone({ ...s.data, after, items, next: after ? null : items.at(-1).id, ...s.override });
            } });
        if (staff) bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show();
        if (queue) editor.queue(document.getElementById('requests'), row => s.opened.push(row));
        else editor.mount(document.getElementById('requests'), 'fictional-application', { staff, canResolve: staff,
            onOutcome: async result => { s.outcomes.push(result); if (s.callbackFailure) throw new Error('Fictional private callback diagnostic.'); } });
    }, { action, staff, queue }); return { errors };
}
module.exports = { fixture };
