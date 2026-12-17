const path = require('node:path');
const labels = require('./admission-labels.cjs');
const { expect } = require('@playwright/test');
async function fixture(page, action = 'record', owner = false, selected = false) {
    const markup = `<!doctype html><html lang="en"><head><title>Fictional advising follow-up</title></head><body><main class="container py-4">
        <h1>Fictional student program</h1><a href="#other">Another workflow</a><button type="button" id="other">Another pursuit</button>
        ${!owner ? '<aside id="record-drawer" class="record-drawer offcanvas offcanvas-end" tabindex="-1" aria-labelledby="record-title"><h2 id="record-title">Fictional advising</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close record"></button>' : ''}
        <div id="checkins" class="${!owner ? 'offcanvas-body' : ''}"></div>${!owner ? '</aside>' : ''}</main></body></html>`;
    await page.route('**/checkin-browser-fixture/', route => route.fulfill({ contentType: 'text/html', body: markup }));
    await page.goto('/checkin-browser-fixture/');
    for (const file of ['vendor/bootstrap.min.css', 'css/application-form.css', ...(!owner ? ['css/workspace.css'] : [])])
        await page.addStyleTag({ path: path.resolve('public/assets', file) });
    await page.addScriptTag({ path: path.resolve('public/assets/vendor/bootstrap.bundle.min.js') });
    // These labels are rendered by both real surfaces. The common loader fetches the portal layout.
    await labels(page, 'advising-checkin-labels');
    await page.addScriptTag({ path: path.resolve('public/assets/js/private-workflow-actions.js') });
    await page.addScriptTag({ path: path.resolve('public/assets/js/advising-checkins.js') });
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    await page.evaluate(({ action, owner, selected }) => {
        const node = (tag, attributes = {}, ...children) => {
            const e = document.createElement(tag);
            for (const [key, value] of Object.entries(attributes)) {
                if (['value', 'hidden', 'disabled', 'required'].includes(key)) e[key] = value; else e.setAttribute(key, value);
            }
            e.append(...children.flat(Infinity).filter(value => value !== null && value !== undefined)); return e;
        };
        const row = { id: 'original', version: 0, held_on: '2026-12-04', due_on: '2026-12-10', status: 'open', next_step: 'Fictional original student next step.',
            private_note: 'Fictional private advisor note.', response: null, resolution: null, created_at: '2026-12-04T10:00:00Z', responded_at: null, resolved_at: null, owner_changed: false };
        const s = window.checkinState = { calls: [], faults: {}, gates: {}, release: {}, receipts: {}, lost: false, switched: false, newId: 'new-record', canRecord: !owner,
            items: action === 'record' ? [] : [row], older: [{ ...row, id: 'older', next_step: 'Fictional older student next step.' }] };
        s.pause = stage => { s.gates[stage] = new Promise(resolve => { s.release[stage] = () => { delete s.gates[stage]; resolve(); }; }); };
        document.getElementById('other').addEventListener('click', () => { s.switched = true; });
        const mount = () => window.createAdvisingCheckIns({ node,
            request: async (url, method, body) => {
                const stage = url.includes('/receipts/') ? 'receipt' : url.endsWith('/list/') ? 'list' : 'write'; s.calls.push({ stage, url, body: structuredClone(body) });
                if (s.gates[stage]) await s.gates[stage];
                if (s.faults[stage]) throw Object.assign(new Error('Fictional private upstream diagnostic.'), { status: s.faults[stage] });
                if (stage === 'receipt') return s.receiptData;
                if (stage === 'write') {
                    const intent = JSON.stringify({ url, body });
                    if (!s.receipts[intent]) {
                        if (url.endsWith('/record/')) s.items.unshift({ ...row, id: body.checkin_id, held_on: body.held_on, due_on: body.due_on,
                            next_step: body.next_step, private_note: body.private_note });
                        else { const item = [...s.items, ...s.older].find(item => item.id === body.checkin_id); item.version++;
                            if (body.action === 'respond') { item.status = 'responded'; item.response = body.message; item.responded_at = '2026-12-05T10:00:00Z'; }
                            else { item.status = body.action === 'close' ? 'closed' : 'cancelled'; item.resolution = body.message; item.resolved_at = '2026-12-05T10:00:00Z'; } }
                        const {id, status, version} = [...s.items, ...s.older].find(item => item.id === body.checkin_id);
                    s.receipts[intent] = { id, status, version };
                    }
                    if (s.lost) { s.lost = false; throw Object.assign(new Error('Fictional lost accepted reply.'), { status: 503 }); }
                    return { ...s.receipts[intent], ...s.replyOverride };
                }
                const rows = body.checkin_id ? s.items.filter(item => item.id === body.checkin_id)
                    : (body.after ? s.older : s.items).filter(item => ['closed', 'cancelled'].includes(item.status) === body.finished);
                const items = rows.map(item => { const copy = structuredClone(item);
                    if (owner) { delete copy.private_note; delete copy.owner_changed; }
                    if (s.leakPrivate) copy.private_note = 'Fictional unverified private note.';
                    return s.mismatch ? { ...copy, id: 'another-checkin' } : copy; });
                const paged = owner && !body.after && !body.finished && !body.checkin_id && items.length === 1;
                if (paged) items.unshift(...Array.from({ length: 9 }, (_, i) => ({
                    ...items[0], id: 'z' + (9 - i), status: 'responded', response: 'Received.', next_step: 'Another check-in.'
                })));
                return { finished: s.wrongFilter ? !body.finished : body.finished, after: s.wrongPage ? 'other' : body.after,
                    selected_id: s.wrongSelection ? null : body.checkin_id ?? null, student_id: s.foreignStudent ? 'other' : 'student', pursuit_id: s.foreignPursuit ? 'other' : 'pursuit', items, new_id: s.newId, can_record: s.canRecord, next_after: s.wrongNext ? 'other' : paged ? items.at(-1).id : null, today: '2026-12-05' };
            } }).mount(document.getElementById('checkins'), '/fictional/checkins/', { student: 'student', pursuit: 'pursuit', owner, portal: owner, selectedCheckIn: selected ? 'original' : null });
        if (!owner) bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show();
        window.checkinEditor = mount();
    }, { action, owner, selected });
    await expect(page.getByRole('button', { name: 'Refresh check-ins', exact: true })).toBeEnabled();
    if (action === 'record') {
        await page.getByRole('button', { name: 'Record a check-in', exact: true }).click();
        await page.getByLabel('Held on', { exact: true }).fill('2026-12-04');
        await page.getByLabel('Follow-up due (optional)', { exact: true }).fill('2026-12-10');
        await page.getByLabel('Next step visible to the student', { exact: true }).fill('Fictional retained new student instructions.');
        await page.getByLabel('Private advising note (optional)', { exact: true }).fill('Fictional retained private check-in note.');
    } else {
        if (!owner) await page.getByLabel('Outcome type', { exact: true }).selectOption(action);
        await page.getByLabel(owner ? 'Your response' : 'Outcome visible to the student', { exact: true }).fill('Fictional retained response or outcome.');
    }
    return { errors };
}
module.exports = { fixture };
