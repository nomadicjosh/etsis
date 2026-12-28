'use strict';
const { expect } = require('@playwright/test');
const baseFixture = require('../helpers/notification-person.cjs');
const id = n => String(n).padStart(26, '0');
const actor = '01K00000000000000000000011', actorPerson = '01K00000000000000000000010';
async function fixture(page, options = {}) {
    const base = await baseFixture(page), posts = [], queries = [];
    const state = { version: 0, assignee: null, pin: null, name: 'Unassigned', denied: false, conflict: false,
        requestVersion: 0, status: 'pending', faults: {}, gates: {}, calls: [], alter: {}, loseSave: false, ...options };
    const colleagues = Array.from({ length: 25 }, (_, n) => ({ id: id(300 + n), person_id: id(400 + n),
        given_name: 'Fictional', family_name: `Registrar ${n + 1}`, institutional_id: `STAFF-${n + 1}` }));
    const context = () => ({ request_id: id(100), version: state.version, request_version: state.requestVersion, status: state.status,
        assignee_id: state.assignee, assignee_person_id: state.pin, assignee_name: state.name, actor_id: actor, actor_person_id: actorPerson,
        can_assign: ['pending', 'ready'].includes(state.status) });
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        const stage = path.endsWith('/assignment/') ? req.method() === 'POST' ? 'save' : 'current' : path.endsWith('/assignees/') ? 'search' : 'page';
        state.calls.push({ path, stage, data, query: Object.fromEntries(url.searchParams) });
        if (state.gates[stage]) await state.gates[stage];
        if (state.faults[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional private office diagnostic.' } });
        if (state.denied && ['current', 'save', 'search'].includes(stage)) return route.fulfill({ status: 403, json: { error: 'Fictional denied office.' } });
        if (path === '/sis/transcript-worklist/') {
            queries.push(Object.fromEntries(url.searchParams));
            const scope = url.searchParams.get('scope'), status = url.searchParams.get('status'), held = url.searchParams.get('held') || 'all';
            const rows = state.queueRows || [{ id: id(100), student_id: id(200), status: state.status, delivery: 'pickup', requested_at: '2026-11-25T12:00:00Z', version: state.requestVersion },
                { id: id(99), student_id: id(201), status: 'ready', delivery: 'electronic', requested_at: '2026-11-24T12:00:00Z', version: 1 }];
            const items = rows.filter(row => (!url.searchParams.get('after') || row.id < url.searchParams.get('after'))
                && (scope !== 'mine' || row.id === id(100) && state.assignee === actor)
                && (scope !== 'unassigned' || row.id === id(100) && !state.assignee)
                && (held !== 'held' || row.on_hold?.length)
                && (status === 'all' || status === 'active' && ['pending', 'ready'].includes(row.status) || status === 'finished' && ['fulfilled', 'cancelled'].includes(row.status) || row.status === status));
            const result = { scope, status, held, hold_rules: true, search: url.searchParams.get('search') || '', after: url.searchParams.get('after') || null,
                items: items.slice(0, 20).map(row => ({ on_hold: [], ...row, assignee_name: row.id === id(100) ? state.name : 'Fictional Colleague' })),
                next_after: items.length > 20 ? items[19].id : null };
            return route.fulfill({ json: state.alter.page ? state.alter.page(result) : result });
        }
        if (stage === 'search') {
            const after = url.searchParams.get('after') || null, search = url.searchParams.get('search') || '';
            const items = search.length < 2 ? [] : colleagues.filter(row => !after || row.id > after);
            return route.fulfill({ json: { actor_id: actor, actor_person_id: actorPerson, search, after,
                items: items.slice(0, 20), next_after: items.length > 20 ? items[19].id : null,
                search_required: search.length < 2 } });
        }
        if (['current', 'save'].includes(stage)) {
            if (stage === 'save') {
                posts.push(data); expect(req.headers()['x-csrf-token']).toBe('fictional-test-token');
                if (state.conflict) { state.conflict = false; state.version++; state.name = 'Fictional Colleague'; return route.fulfill({ status: 409, json: { error: 'Fictional stale assignment.' } }); }
                if (data.version !== state.version || data.request_version !== state.requestVersion || !context().can_assign) return route.fulfill({ status: 409, json: { error: 'Fictional changed request.' } });
                if (data.assignee_id !== state.assignee || data.assignee_person_id !== state.pin) state.version++;
                state.assignee = data.assignee_id; state.pin = data.assignee_person_id;
                state.name = state.assignee === null ? 'Unassigned' : state.assignee === actor ? 'Fictional Operator'
                    : `${colleagues.find(row => row.id === state.assignee).given_name} ${colleagues.find(row => row.id === state.assignee).family_name}`;
                if (state.loseSave) { state.loseSave = false; return route.fulfill({ status: 503, json: { error: 'Fictional lost accepted reply.' } }); }
            }
            const result = state.alter[stage] ? state.alter[stage](context()) : context();
            return route.fulfill({ json: result });
        }
        if (path.endsWith('/fulfillment/')) return route.fulfill({ json: { request_id: id(100), status: state.status, version: state.requestVersion, document: null } });
        return route.fallback();
    });
    await page.route('**/portal/api/transcripts/**', route => route.fulfill({ json: { id: id(100), student_id: id(200), status: state.status, delivery: 'pickup', recipient: '' } }));
    await page.locator('[data-workspace="transcripts"].workspace-nav-link').click(); await expect(page.locator('#directory-results')).toContainText(state.name);
    const open = async (wait = true) => {
        await page.locator('#directory-results button[aria-label^="Open "]').first().click();
        if (wait) { await expect(page.getByRole('heading', { name: 'Work assignment', exact: true })).toBeVisible(); await expect(page.getByRole('button', { name: 'Save assignment', exact: true })).toBeVisible(); }
    };
    return { ...base, posts, queries, state, open, save: () => page.getByRole('button', { name: 'Save assignment', exact: true }).click(),
        deny: () => { state.denied = true; }, conflict: () => { state.conflict = true; }, get: () => ({ version: state.version, assignee: state.assignee, pin: state.pin }) };
}
module.exports = { fixture, id, actor, actorPerson };
