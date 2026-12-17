'use strict';
const { createHash } = require('node:crypto');
const { expect } = require('@playwright/test');
const id = n => String(n).padStart(26, '0');
const bands = min => ({ bands: [{ code: 'PART', label: 'Part time', min_credits_milli: 0 }, { code: 'FULL', label: 'Full time', min_credits_milli: min }] });
async function fixture(page) {
    const calls = [], errors = [], program = id(4), receipts = new Map();
    const state = { heads: new Map([[null, { position: 1, operation_id: id(100), definition: bands(3000) }]]),
        faults: {}, gates: {}, release: {}, damage: null, lost: false, many: null, empty: false, sequence: 200, accepted: 0,
        history: new Map([[null, [{ version: 1, definition: bands(3000), published_at: '2026-08-01T10:00:00Z', reason: 'Fictional original institutional bands.' }]]]) };
    const head = key => state.heads.get(key) || { position: 0, operation_id: null, definition: null };
    const view = key => ({ program_id: key, program: key === null ? null : { id: key, code: key === program ? 'FICT.UG' : 'FICT.NEXT', title: 'Fictional Computing <b>retained</b>' },
        state: head(key), global: head(null), revision: createHash('sha256').update(JSON.stringify([key, head(key), head(null)])).digest('hex') });
    state.pause = stage => { state.gates[stage] = new Promise(resolve => { state.release[stage] = resolve; }); };
    state.publish = command => {
        if (!receipts.has(command.operation_id)) {
            const next = head(command.program_id).position + 1;
            state.heads.set(command.program_id, { position: next, operation_id: command.operation_id, definition: command.definition });
            state.history.set(command.program_id, [...(state.history.get(command.program_id) || []), { version: next, definition: command.definition,
                published_at: '2026-08-10T10:00:00Z', reason: command.reason }]);
            receipts.set(command.operation_id, {
                program_id: command.program_id, operation_id: command.operation_id, version: next,
                definition: command.definition, published_at: '2026-08-10T10:00:00Z',
            }); state.accepted++;
        }
        const saved = receipts.get(command.operation_id);
        return { status: 'published', operation_id: saved.operation_id, version: saved.version };
    };
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname, raw = route.request().postData();
        const body = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        const stage = path.split('/').filter(Boolean).at(-1), gate = state.gates[stage], fault = state.faults[stage]; delete state.faults[stage];
        calls.push({ path, stage, body, csrf: route.request().headers()['x-csrf-token'] });
        if (fault && [400, 401, 403, 404, 409, 410, 422].includes(fault)) {
            if (gate) await gate;
            return route.fulfill({ status: fault, json: { error: 'Fictional private upstream policy details.' } });
        }
        let data = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') data = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.includes('/enrollment-load/policy/')) {
            if (stage === 'view') data = view(body.program_id);
            else if (stage === 'programs') data = { items: [{ id: body.after ? id(5) : program, code: body.after ? 'FICT.NEXT' : 'FICT.UG', title: 'Fictional Computing <b>retained</b>' }],
                next_after: state.many === stage ? id(++state.sequence) : body.after ? null : program };
            else if (stage === 'review') data = { ...body, reason: body.reason.trim(), program: view(body.program_id).program, operation_id: id(++state.sequence),
                before: head(body.program_id).definition, after: body.definition, fallback: head(null), review_token: 'fictional-policy-review-proof' };
            else if (stage === 'publish') {
                data = state.publish(body);
                if (state.lost) { state.lost = false; return route.abort('failed'); }
            } else if (stage === 'receipt') {
                const saved = receipts.get(body.operation_id);
                if (!saved || saved.program_id !== body.program_id) return route.fulfill({ status: 404, json: {} });
                data = { ...saved, current: head(body.program_id) };
            } else if (stage === 'history') data = { items: state.empty ? [] : state.history.get(body.program_id) || [],
                next_cursor: state.many === stage ? `opaque+${++state.sequence}/policy==` : body.cursor ? null : 'opaque+frozen/policy==' };
        }
        data = structuredClone(data);
        if (state.damage?.stage === stage) state.damage.change(data, body);
        if (gate) await gate;
        if (fault) return route.fulfill({ status: fault, json: { error: 'Fictional temporary policy outage.' } });
        await route.fulfill({ json: data, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/'); await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.getByRole('button', { name: 'Configure enrollment load policies', exact: true }).click();
    await expect(page.getByLabel('Classify enrollment load', { exact: true })).toBeVisible();
    return { calls, errors, state, program, view, bands, id };
}
async function enter(page, amount = '4') {
    await page.getByRole('group', { name: 'Band 2', exact: true }).getByLabel('Minimum credits', { exact: true }).fill(amount);
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional documented institutional policy change.');
}
async function preview(page) { await page.getByRole('button', { name: 'Review policy', exact: true }).click(); await expect(page.getByRole('button', { name: 'Publish policy', exact: true })).toBeEnabled(); }
module.exports = { fixture, enter, preview };
