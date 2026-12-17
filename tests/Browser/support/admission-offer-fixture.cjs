const path = require('node:path');
const recovery = require('../admission-recovery-setup.cjs');
const labels = require('./admission-labels.cjs');
async function fixture(page, action = 'accept', staff = false) {
    const markup = `<!doctype html><html lang="en"><head><title>Fictional admission offer</title></head><body>
        <main class="container py-4"><h1>Fictional application</h1><a href="#other">Another workflow</a>
        ${staff ? '<aside id="record-drawer" class="offcanvas offcanvas-end" tabindex="-1" aria-labelledby="record-title"><h2 id="record-title">Fictional application</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close record"></button>' : ''}
        <div id="offer" class="${staff ? 'offcanvas-body' : ''}"></div>${staff ? '</aside>' : ''}</main></body></html>`;
    await page.route('**/offer-browser-fixture/', route => route.fulfill({ contentType: 'text/html', body: markup,
        headers: { 'Cache-Control': 'private, no-store' } }));
    await page.goto('/offer-browser-fixture/');
    await page.addStyleTag({ path: path.resolve('public/assets/vendor/bootstrap.min.css') });
    await page.addScriptTag({ path: path.resolve('public/assets/vendor/bootstrap.bundle.min.js') });
    await recovery(page); await labels(page, 'admission-offer-labels'); await page.addScriptTag({ path: path.resolve('public/assets/js/admission-offers.js') });
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    await page.evaluate(({ action, staff }) => {
        const node = (tag, attributes = {}, ...children) => {
            const element = document.createElement(tag);
            for (const [key, value] of Object.entries(attributes)) {
                if (typeof value === 'boolean') element[key] = value;
                else element.setAttribute(key, value);
            }
            element.append(...children); return element;
        };
        const s = window.offerState = { calls: [], faults: {}, gates: {}, release: {}, reviews: {}, accepted: [], lost: false, serial: 0,
            data: { application_id: 'fictional-application', channel: staff ? 'staff' : 'owner', application_status: 'accepted', response_open: action !== 'issue', entry_review_required: false, withdrawal_pending: false,
                policy: { require_acceptance: true, revision: 0 }, offer: action === 'issue' ? null : { id: '1'.repeat(26),
                    title: 'Fictional original letter', message: 'Fictional private offer wording.', status: 'pending', require_acceptance: true, respond_by: null } } };
        s.pause = stage => { s.gates[stage] = new Promise(resolve => { s.release[stage] = () => { delete s.gates[stage]; resolve(); }; }); };
        window.offerEditor = window.createAdmissionOffers({ node, notify() {}, task: run => Promise.resolve().then(run),
            request: async (url, method, data) => {
                const stage = url.endsWith('/review/') ? 'review' : url.endsWith('/commit/') ? 'commit' : 'current';
                s.calls.push({ stage, url, data: structuredClone(data || {}) }); if (s.gates[stage]) await s.gates[stage];
                if (s.faults[stage]) throw Object.assign(new Error('Fictional private upstream detail.'), { status: s.faults[stage] });
                if (url.includes('/receipts/')) {
                    const path = new URL(url, location.origin);
                    const operation = path.pathname.split('/').at(-2);
                    const review = Object.values(s.reviews).find(row => row.operation_id === operation);
                    const comparison = path.searchParams.get('compare') === '1'
                        ? { current: { application_id: s.data.application_id, offer_id: s.data.offer?.id ?? null,
                            status: s.data.offer?.status ?? null } } : {};
                    return { application_id: s.data.application_id, channel: s.data.channel, operation_id: operation,
                        offer_id: review.offer.id, action: review.action, status: review.offer.status,
                        effective_at: '2026-11-17T12:00:00Z', ...comparison, ...s.receiptOverride };
                }
                if (stage === 'review') {
                    const proof = `fictional-original-proof-${++s.serial}`;
                    const offer = data.action === 'issue' ? { id: String(s.serial).padStart(26, '0'), title: data.title, message: data.message,
                        respond_by: data.respond_by, require_acceptance: true, status: 'pending' }
                        : { ...s.data.offer, status: ({ accept: 'accepted', decline: 'declined', cancel: 'cancelled' })[data.action] };
                    const reviewed = { application_id: s.data.application_id, channel: s.data.channel,
                        operation_id: String(s.serial).padStart(26, '0'), action: data.action, offer, review_token: proof }; s.reviews[proof] = reviewed; return structuredClone(reviewed);
                }
                if (stage === 'commit') {
                    if (!s.accepted.includes(data.review_token)) {
                        s.data.offer = structuredClone(s.reviews[data.review_token].offer); s.accepted.push(data.review_token);
                        s.data.response_open = s.data.offer.status === 'pending';
                    }
                    if (s.lost) { s.lost = false; throw Object.assign(new Error('Fictional discarded accepted reply.'), { status: 503 }); }
                    return structuredClone(s.reviews[data.review_token]);
                }
                return structuredClone(s.data);
            } }).mount(document.getElementById('offer'), 'fictional-application', { staff, canIssue: staff, canPolicy: staff });
        if (staff) bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show();
    }, { action, staff });
    return { errors };
}
module.exports = { fixture };
