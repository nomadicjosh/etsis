const path = require('node:path');
const labels = require('./admission-labels.cjs');
const { expect } = require('@playwright/test');
async function fixture(page, kind = 'casework', staff = true) {
    const markup = `<!doctype html><html lang="en"><head><title>Fictional admissions handoff</title></head><body><main class="container py-4">
        <h1>Fictional application</h1><a href="#other">Another workflow</a>
        ${staff ? '<aside id="record-drawer" class="offcanvas offcanvas-end record-drawer" tabindex="-1" aria-labelledby="record-title"><h2 id="record-title">Fictional application</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close record"></button>' : ''}
        <div id="casework" class="${staff ? 'offcanvas-body' : ''}"></div>${staff ? '</aside>' : ''}</main></body></html>`;
    await page.route('**/casework-browser-fixture/', route => route.fulfill({ contentType: 'text/html', body: markup }));
    await page.goto('/casework-browser-fixture/');
    for (const file of ['vendor/bootstrap.min.css', 'css/application-form.css', ...(staff ? ['css/workspace.css'] : [])])
        await page.addStyleTag({ path: path.resolve('public/assets', file) });
    await page.addScriptTag({ path: path.resolve('public/assets/vendor/bootstrap.bundle.min.js') });
    await labels(page, 'admission-casework-labels');
    await labels(page, 'admission-change-labels');
    if (kind === 'queue') {
        await labels(page, 'admission-office-queue-labels', '/admin/workspace/applications/');
        await page.addScriptTag({ path: path.resolve('public/assets/js/admission-office-queue.js') });
    }
    await page.addScriptTag({ path: path.resolve('public/assets/js/admission-change-requests.js') });
    await page.addScriptTag({ path: path.resolve('public/assets/js/private-workflow-actions.js') });
    await page.addScriptTag({ path: path.resolve('public/assets/js/admission-readiness.js') });
    await page.addScriptTag({ path: path.resolve('public/assets/js/admission-casework.js') });
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    await page.evaluate(({ staff, kind }) => {
        const node = (tag, attributes = {}, ...children) => {
            const e = document.createElement(tag);
            for (const [key, value] of Object.entries(attributes)) {
                if (key.startsWith('on')) e.addEventListener(key.slice(2), value);
                else if (['value', 'hidden', 'disabled', 'checked'].includes(key)) e[key] = value;
                else if (value !== null) e.setAttribute(key, value);
            }
            e.append(...children.flat(Infinity).filter(value => value !== null && value !== undefined)); return e;
        };
        const item = { key: 'fictional', label: 'Fictional public item', instructions: 'Fictional original instructions.', needed: true,
            visible: true, status: 'pending', due_on: '2026-12-05' };
        const s = window.caseState = { calls: [], faults: {}, gates: {}, release: {}, lost: false, receipts: {}, notices: [], opened: [],
            record: { application_id: 'fictional', version: 0, assigned_to: null, office: 'Fictional office', work_status: 'open',
                follow_up_on: '2026-12-05', private_notes: 'Fictional original staff note.', next_step: 'Fictional original next step.', items: [item] },
            preset: { id: 'preset', version: 0, values: { name: 'Fictional preset', program_id: 'program', enabled: true,
                items: [{ key: item.key, label: item.label, instructions: item.instructions, needed: true, visible: true }] } } };
        s.pause = stage => { s.gates[stage] = new Promise(resolve => { s.release[stage] = () => { delete s.gates[stage]; resolve(); }; }); };
        for (const name of ['createAdmissionDocuments', 'createAdmissionOffers', 'createAdmissionWithdrawals', 'createAdmissionChangeRequests'])
            window[name] = () => ({ mount: () => ({ beforeLeave: () => true, refresh: () => {} }) });
        const work = window.createAdmissionCasework({ node, task: run => Promise.resolve().then(run), notify: message => s.notices.push(message),
            request: async (url, method, body) => {
                const preset = url.includes('/checklists/'), stage = url.includes('/follow-ups/') ? 'queue' : method === 'POST' ? 'write' : url.includes('/next-steps/') ? 'guidance'
                    : url.includes('/assignees/') ? 'colleagues' : preset && url.endsWith('/preset/') ? 'preset' : preset ? 'library' : 'current';
                s.calls.push({ stage, url, body: structuredClone(body || {}) }); if (s.gates[stage]) await s.gates[stage];
                if (s.faults[stage]) throw Object.assign(new Error('Fictional private upstream diagnostic.'), { status: s.faults[stage] });
                if (stage === 'write') {
                    const intent = JSON.stringify({ url, body });
                    if (!s.receipts[intent]) {
                        if (preset) s.preset = { id: 'preset', version: body.version + 1, values: body.values };
                        else s.record = { ...s.record, ...body.values, version: body.version + 1, assigned_to: body.assignee_id };
                        s.receipts[intent] = { status: 'saved', new_id: 'another-preset' };
                    }
                    if (s.lost) { s.lost = false; throw Object.assign(new Error('Fictional lost accepted reply.'), { status: 503 }); }
                    return s.receipts[intent];
                }
                if (stage === 'preset') return structuredClone(s.mismatchPreset ? { ...s.preset, id: 'another-preset' } : s.preset);
                if (stage === 'queue') {
                    const application = '00000000000000000000000001';
                    const criteria = new URL(url, location.origin).searchParams;
                    return { scope: criteria.get('scope') ?? 'all', due: criteria.get('due') === '1',
                        after: criteria.get('after'), items: [{ id: application, application_id: application, given_name: 'Fictional',
                        family_name: 'Queue applicant', institutional_id: 'F-APP', office: 'Admissions',
                        work_status: 'open', assignee_name: 'Fictional assigned colleague', requests_pending: 0,
                        casework_missing: false, next_due_on: null }], next_after: null, today: '2026-12-05' };
                }
                const query = new URL(url, location.origin).searchParams;
                if (stage === 'library') return { actor_id: 'registrar', application_id: query.get('application_id'),
                    program_id: s.foreignPresetPage ? 'foreign-program' : 'program',
                    search: query.get('search'), after: query.get('after'),
                    items: [{ id: 'preset', name: s.preset.values.name, program_id: 'program', enabled: true }], next_after: null };
                if (stage === 'colleagues') return { actor_id: 'registrar', search: query.get('search'), after: query.get('after'),
                    items: [{ id: 'colleague', person_id: 'colleague-person', given_name: 'Fictional', family_name: 'Colleague',
                        institutional_id: 'F-STF' }],
                    next_after: null, search_required: false };
                if (stage === 'guidance') return { application_id: s.record.application_id, office: s.record.office, next_step: s.record.next_step,
                    program_id: '00000000000000000000000001', entry_term_id: '00000000000000000000000002',
                    application_status: s.stage || 'submitted', ...s.progress, today: s.today || '2026-12-05',
                    items: s.record.items.filter(item => item.visible).map(({ key, visible, ...item }) => ({ ...item,
                        reference: Array.from(new TextEncoder().encode(key), value => value.toString(16).padStart(2, '0')).join('').padEnd(64, '0'),
                    })), readiness: null };
                return structuredClone({ case: s.mismatchCurrent ? { ...s.record, application_id: 'another-application' } : s.record,
                    assignee_name: 'Fictional assigned colleague', actor_id: 'registrar', program_id: 'program', new_preset_id: 'preset' });
            } });
        if (staff) { bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show();
            if (kind === 'queue') work.queue(document.getElementById('casework'), row => s.opened.push(row));
            else window.caseEditor = work.mount(document.getElementById('casework'), 'fictional', { managePresets: true }); }
        else work.applicant(document.getElementById('casework'), { id: 'fictional', program_id: '00000000000000000000000001', entry_term_id: '00000000000000000000000002' });
    }, { staff, kind });
    if (kind === 'queue') { await expect(page.getByText('Fictional Queue applicant', { exact: true })).toBeVisible(); return { errors }; }
    const region = page.getByRole('region', { name: staff ? 'Application checklist and follow-up' : 'Application next steps', exact: true });
    await page.getByRole('button', { name: staff ? 'Checklist & follow-up' : 'Next steps', exact: true }).click();
    await expect(region).toContainText(staff ? 'Routing & next steps' : 'Your next steps');
    if (staff) {
        await region.getByText('Routing & next steps', { exact: true }).click();
        await region.getByLabel('Private staff notes', { exact: true }).fill('Fictional retained confidential working note.');
        await region.getByLabel('Next step shown to applicant', { exact: true }).fill('Fictional retained owner instructions.');
        if (kind === 'preset') {
            await region.getByText('Reusable checklists', { exact: true }).click();
            await region.getByRole('button', { name: 'Create preset from draft', exact: true }).click();
            await region.getByLabel('Preset name', { exact: true }).fill('Fictional retained reusable checklist.');
        }
    }
    return { errors, region };
}
module.exports = { fixture };
