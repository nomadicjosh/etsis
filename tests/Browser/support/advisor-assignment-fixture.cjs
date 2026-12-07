'use strict';
const { expect } = require('@playwright/test');
const path = require('node:path');
async function fixture(page, { existing = false, stage = 'review', initialFailure = null } = {}) {
    const response = await page.request.get('/admin/');
    const html = await response.text();
    const script = html.match(/<script[^>]*id="workspace-config"[^>]*>([\s\S]*?)<\/script>/)?.[1];
    if (!script) throw new Error('The workspace labels were not rendered.');
    const config = JSON.parse(script), labels = config.advising_assignment_labels, historyLabels = config.history_check_labels;
    await page.route('**/advisor-assignment-fixture/', route => route.fulfill({ contentType: 'text/html', body: '<!doctype html><html lang="en"><head><title>Fictional assignments</title></head><body><main><h1>Fictional advising office</h1><button id="other">Another student</button><aside id="record-drawer" class="record-drawer offcanvas offcanvas-end" tabindex="-1" aria-labelledby="record-title"><h2 id="record-title">Fictional advisor assignments</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close record"></button><div id="assignments" class="offcanvas-body"></div></aside></main></body></html>' }));
    await page.goto('/advisor-assignment-fixture/');
    const privateLabels = await page.evaluate(html => {
        const document = new DOMParser().parseFromString(html, 'text/html');
        return ['history-check-recovery-labels', 'registration-change-labels', 'workflow-recovery-labels']
            .map(id => [id, document.getElementById(id)?.textContent]);
    }, html);
    await page.evaluate(entries => { for (const [id, value] of entries) {
        if (!value) throw new Error(`A production history-check label block is missing: ${id}.`);
        const script = document.createElement('script'); script.id = id; script.type = 'application/json'; script.textContent = value; document.body.append(script);
    } }, privateLabels);
    for (const file of ['vendor/bootstrap.min.css', 'css/workspace.css', 'css/application-form.css']) await page.addStyleTag({ path: path.resolve('public/assets', file) });
    await page.addScriptTag({ path: path.resolve('public/assets/vendor/bootstrap.bundle.min.js') });
    for (const file of ['private-workflow-actions.js', 'registration-change-recovery.js', 'workspace-history-checks.js', 'workspace-advising.js']) await page.addScriptTag({ path: path.resolve('public/assets/js', file) });
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    await page.evaluate(({ labels, historyLabels, existing, initialFailure }) => {
        const node = (tag, attrs = {}, ...children) => {
            const e = document.createElement(tag);
            for (const [key, value] of Object.entries(attrs)) {
                if (key.startsWith('on')) e.addEventListener(key.slice(2), value);
                else if (['hidden', 'disabled', 'required', 'value', 'open'].includes(key)) e[key] = value;
                else e.setAttribute(key, value);
            }
            e.append(...children.flat(Infinity).filter(value => value !== null && value !== undefined)); return e;
        };
        const id = n => String(n).padStart(26, '0');
        const first = { id: id(10), advisor_person_id: id(6), name: 'Fictional Advisor', role: 'primary', starts_on: '2026-08-01', ends_on: null };
        const s = window.assignmentState = { calls: [], faults: initialFailure ? { view: initialFailure } : {}, gates: {}, release: {}, rows: existing ? [first] : [], version: 0, sequence: 20, editable: true,
            receipts: {}, lost: false, damage: null, denied: 0, back: false, switched: false };
        s.pause = stage => { s.gates[stage] = new Promise(resolve => { s.release[stage] = () => { delete s.gates[stage]; resolve(); }; }); };
        document.getElementById('other').onclick = () => { s.switched = true; };
        const facts = rows => rows.map(({ id, advisor_person_id, role, starts_on, ends_on }) => ({ id, advisor_person_id, role, starts_on, ends_on })).sort((a, b) => a.id.localeCompare(b.id));
        const request = async (url, method, body) => {
            const stage = url.includes('/history-checks/') ? 'checkHistory' : url.endsWith('/advisors/') ? 'view' : url.endsWith('/candidates/') ? 'candidates' : url.endsWith('/operation-id/') ? 'identity' : url.endsWith('/history/') ? 'history' : url.endsWith('/review/') ? 'review' : 'commit';
            s.calls.push({ stage, url, body: structuredClone(body) });
            const gate = s.gates[stage], fault = s.faults[stage];
            let result;
            if (stage === 'checkHistory') result = { items: [], next_after: null };
            else if (stage === 'view') result = { rows: structuredClone(s.rows), revision: `revision-${s.version}`, editable: s.editable, known_history: !!s.rows.length,
                status: 'active', program: { id: s.damage === 'current' ? id(99) : id(4), code: 'ARTS', title: 'Fictional arts' } };
            else if (stage === 'identity') result = { id: s.damage === 'identity' ? '../another-record' : id(s.sequence++) };
            else if (stage === 'candidates') result = { items: [{ id: id(body.after ? 7 : 6), given_name: 'Fictional', family_name: body.after ? 'Second Advisor' : 'Advisor' }], next_after: body.after ? null : 'next-candidates' };
            else if (stage === 'history') result = { items: [{ version: body.cursor ? 1 : 2, recorded_at: '2026-08-10T17:00:00Z', reason: body.cursor ? 'Fictional older decision.' : 'Fictional latest decision.', rows: structuredClone(s.rows) }], next_cursor: body.cursor ? null : 'older-history' };
            else if (stage === 'review') {
                const rows = facts(body.rows);
                result = { operation_id: id(s.sequence++), revision: body.revision, rows, before: structuredClone(s.rows),
                    after: rows.map(row => ({ ...row, name: 'Fictional Advisor' })), reason: body.reason.replace(/^[ \t\n\r\0\v]+|[ \t\n\r\0\v]+$/g, ''), review_token: 'fictional-private-proof' };
                if (s.damage === 'reason') result.reason = 'Fictional replaced reason.';
                if (s.damage === 'before') result.before = [first];
                if (s.damage === 'after') result.after[0].advisor_person_id = id(99);
                if (s.damage === 'operation') result.operation_id = '../another-record';
            }
            if (s.damage === 'candidates' && stage === 'candidates') result.next_after = 42;
            if (s.damage === 'history' && stage === 'history') result.items[0].rows = [{}];
            if (gate) await gate;
            if (fault) throw Object.assign(new Error('Fictional PRIVATE upstream diagnostic.'), { status: fault });
            if (stage === 'commit') {
                const intent = JSON.stringify(body);
                if (!s.receipts[intent]) { s.rows = body.rows.map(row => ({ ...row, name: 'Fictional Advisor' })); s.version++; s.receipts[intent] = { status: 'updated', version: s.version }; }
                if (s.lost) { s.lost = false; throw Object.assign(new Error('Fictional lost accepted response.'), { status: 503 }); }
                result = s.receipts[intent];
            }
            return result;
        };
        bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show();
        const openDrawer = () => { const body = node('div'); document.getElementById('assignments').replaceChildren(body); return body; };
        const checks = window.createWorkspaceHistoryChecks({ node, request, task: run => Promise.resolve().then(run), openDrawer, labels: historyLabels });
        const studio = window.createWorkspaceAdvising({ node, request, assignmentLabels: labels,
            can: permission => permission === 'sis:audit:read' || !!s.verify && ['sis:history:verify', 'sis:student:read', 'sis:advising:manage'].includes(permission),
            historyCheckLabels: historyLabels, historyChecks: () => checks,
            active: element => window.privateWorkflowActive(element), invalidate: () => { s.denied++; }, task: run => Promise.resolve().then(run), openDrawer });
        window.assignmentOpen = () => { window.assignmentEditor = studio.open(id(1), id(3), () => { s.back = true; document.getElementById('assignments').replaceChildren(node('p', {}, 'Fictional student programs.')); }); };
        assignmentOpen();
    }, { labels, historyLabels, existing, initialFailure });
    if (initialFailure) {
        await expect(page.locator('.advising-assignments')).toContainText(initialFailure === 403 ? 'Private academic decision details have been cleared' : 'could not be read');
        return { errors };
    }
    await expect(page.getByRole('button', { name: 'Add advisor', exact: true })).toBeEnabled();
    if (stage !== 'initial') {
        if (existing) await page.getByText('Fictional Advisor · Primary', { exact: false }).click();
        else {
            await page.getByRole('button', { name: 'Add advisor', exact: true }).click();
            await page.getByRole('button', { name: 'Choose advisor', exact: true }).click();
        }
        await page.getByLabel('Starts on', { exact: true }).fill('2026-08-02');
        await page.getByLabel('Reason for change', { exact: true }).fill('Fictional retained assignment proposal.');
        if (stage === 'review') await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    }
    return { errors };
}
module.exports = { fixture };
