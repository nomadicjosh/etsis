const { expect } = require('@playwright/test');
const { chooseAction } = require('./workspace-actions.cjs');
const id = (n) => String(n).padStart(26, '0');
const stamp = '2026-08-10T17:00:00Z';
const catalog = (n, title = 'Fictional <b>Curriculum</b>') => ({
    catalog_id: id(n),
    program_id: id(20),
    year_id: id(20000 + n),
    year_code: `${2020 + (n % 10)}-${2021 + (n % 10)}`,
    revision: n,
    program_code: 'BA.ART',
    program_title: title,
});
const entry = (before, after) => ({
    kind: 'cohort',
    status: null,
    previous_catalog: before,
    catalog: after,
    earlier_history_unknown: false,
    effective_at: stamp,
    recorded_at: stamp,
});
async function fixture(page, options = {}) {
    let current = catalog(100),
        version = 0,
        closed = false,
        counter = 30000;
    let events = [{ kind: 'assignment' }],
        choices = Array.from({ length: 53 }, (_, n) => catalog(5000 - n)),
        receipts = [];
    const calls = [],
        errors = [],
        faults = new Map(),
        damage = new Map(),
        gates = new Map(),
        plans = new Map(),
        saved = new Map(),
        cursors = new Map();
    const bound = { student_id: id(1), assignment_id: id(10) };
    const source = () => ({
        ...bound,
        program: { id: id(20), code: 'BA.ART', title: 'Fictional Arts' },
        entry_term: { id: id(3), code: '26/FA' },
        status: closed ? 'closed' : 'active',
        version,
        stream_version: events.length,
        current,
        history_recorded: version > 0,
        earlier_history_unknown: false,
    });
    function later(value) {
        if (!events.length) events.push({ kind: 'observation' });
        events.push(entry(current, value));
        current = value;
        version++;
    }
    const f = {
        calls,
        errors,
        source,
        later,
        unassigned: () => {
            current = null;
            version = -1;
            events = [];
        },
        close: () => {
            closed = true;
            events.push({ kind: 'decision' });
        },
        seed: (rows) => {
            events = rows;
        },
        choices: (rows) => {
            choices = rows;
        },
        receipts: (rows) => {
            receipts = rows;
        },
        fault: (phase, code, commit = code >= 500) =>
            faults.set(phase, { code, commit }),
        damage: (phase, fn) => damage.set(phase, fn),
        gate: (phase) => {
            let release, arrive;
            const waiting = new Promise((r) => {
                    release = r;
                }),
                requested = new Promise((r) => {
                    arrive = r;
                });
            gates.set(phase, { waiting, arrive });
            return { release, requested };
        },
    };
    page.on('pageerror', (error) => errors.push(error.message));
    await page.route('**/sis/**', async (route) => {
        const req = route.request(),
            path = new URL(req.url()).pathname,
            data = req.postData()
                ? JSON.parse(
                      new URLSearchParams(req.postData()).get(
                          '_workspace_json',
                      ),
                  )
                : null;
        calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null },
            phase = null;
        if (path === '/sis/ui/metrics/')
            result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/')
            result = {
                items: [
                    {
                        id: id(1),
                        person_id: id(2),
                        given_name: 'Fictional Cohort',
                        family_name: 'Student',
                        institutional_id: 'S-FICTIONAL',
                        active: true,
                    },
                ],
                next_after: null,
            };
        else if (path.endsWith('/record/'))
            result = {
                id: id(1),
                person_id: id(2),
                given_name: 'Fictional Cohort',
                family_name: 'Student',
                institutional_id: 'S-FICTIONAL',
                active: true,
                primary_program: {
                    id: id(20),
                    code: 'BA.ART',
                    title: 'Fictional Arts',
                },
                entry_term: { id: id(3), code: '26/FA' },
                revision: 'a'.repeat(64),
            };
        else if (path === `/sis/students/${id(1)}/programs/`)
            result = {
                items: [
                    {
                        id: id(10),
                        program_id: id(20),
                        entry_term_id: id(3),
                        program_code: 'BA.ART',
                        program_title: 'Fictional Arts',
                        term_code: '26/FA',
                        status: 'active',
                        is_primary: true,
                    },
                ],
                next_after: null,
            };
        else if (path.endsWith('/catalog/')) {
            phase = 'source';
            result = source();
        } else if (path.endsWith('/catalog/choices/')) {
            phase = 'choices';
            const rows = choices.filter(
                (row) => !data.after || row.catalog_id < data.after,
            );
            const items = rows.slice(0, 50);
            result = {
                ...bound,
                program_id: id(20),
                after: data.after ?? null,
                items,
                next_after: rows.length > 50 ? items.at(-1).catalog_id : null,
            };
        } else if (path.endsWith('/catalog/review/')) {
            phase = 'review';
            const selected = choices.find(
                (row) => row.catalog_id === data.catalog_id,
            );
            result = {
                ...bound,
                before: current,
                after: selected,
                version,
                stream_version: events.length,
                earlier_history_unknown: false,
                operation_id: id(++counter),
                review_token: `fictional-cohort-proof-${counter}`,
            };
            plans.set(result.review_token, {
                ...result,
                input: structuredClone(data),
            });
        } else if (path.endsWith('/catalog/commit/')) {
            phase = 'commit';
            const plan = plans.get(data.review_token),
                fault = faults.get(phase);
            if (saved.has(data.review_token))
                result = saved.get(data.review_token);
            else if (plan && plan.stream_version === events.length && !closed) {
                result = {
                    ...bound,
                    operation_id: plan.operation_id,
                    catalog: plan.after,
                    binding_version: version + 1,
                    stream_version: events.length ? events.length + 1 : 2,
                    effective_at: stamp,
                };
                if (!fault || fault.commit) {
                    later(plan.after);
                    saved.set(data.review_token, result);
                }
            } else
                return route.fulfill({
                    status: 409,
                    json: { error: 'Fictional private stale source.' },
                });
        } else if (path.endsWith('/catalog/history/')) {
            phase = 'history';
            let head = events.length,
                offset = 0;
            if (data.cursor) {
                const position = cursors.get(data.cursor);
                if (!position) return route.fulfill({ status: 422, json: {} });
                ({ head, offset } = position);
            }
            const slice = events.slice(offset, Math.min(head, offset + 10));
            let next = null;
            if (offset + 10 < head) {
                next = `fictional-cohort-${head}-${offset + 10}`;
                cursors.set(next, { head, offset: offset + 10 });
            }
            const raw = receipts.filter(
                    (row) => !data.after || row.id < data.after,
                ),
                pageRows = raw.slice(0, 50);
            result = {
                ...bound,
                program_id: id(20),
                stream_version: events.length,
                items: slice.filter((row) => row.kind === 'cohort'),
                next_cursor: next,
                earlier_receipts: pageRows
                    .filter((row) => !row.modern)
                    .map(({ id, modern, ...row }) => row),
                next_after: raw.length > 50 ? pageRows.at(-1).id : null,
            };
        }
        const fault = faults.get(phase),
            corrupt = damage.get(phase),
            gate = gates.get(phase);
        faults.delete(phase);
        damage.delete(phase);
        gates.delete(phase);
        result = structuredClone(result);
        if (gate) {
            gate.arrive();
            await gate.waiting;
        }
        if (fault)
            return route.fulfill({
                status: fault.code,
                json: {
                    error: 'Fictional private upstream cohort text. <img src=x>',
                },
            });
        if (corrupt) result = corrupt(result);
        await route.fulfill({
            json: result,
            headers: { 'Cache-Control': 'private, no-store' },
        });
    });
    await page.goto('/admin/workspace/students/');
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page
        .getByRole('button', { name: 'Fictional Cohort Student', exact: true })
        .click();
    if (options.sourceStatus) f.fault('source', options.sourceStatus);
    await chooseAction(
        page.getByRole('article').filter({ hasText: 'BA.ART' }),
        'Matriculation cohort',
    );
    if (!options.sourceStatus)
        await expect(
            page.getByRole('button', {
                name: 'Review cohort change',
                exact: true,
            }),
        ).toBeVisible();
    return f;
}
module.exports = { fixture, id, catalog, entry, stamp };
