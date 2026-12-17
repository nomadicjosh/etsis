const { expect } = require('@playwright/test');
const { recordAction } = require('./workspace-actions.cjs');
const id = (n) => String(n).padStart(26, '0');
const facts = {
    id: id(3),
    person_id: id(4),
    code: 'FICTIONAL.READ',
    severity: 99,
    starts_on: '2026-08-01',
    ends_on: null,
    blocks_staff: true,
};
const note = (n) => ({
    id: id(n),
    actor_id: id(8),
    actor_name: 'Fictional <b>Staff</b>',
    created_at: '2026-08-10T12:00:00Z',
    content: `Fictional private note ${n}. <img src=x>`,
});
const entry = (n) =>
    n === 0
        ? {
              action: 'placed',
              facts: { ...facts },
              office_name: 'Registrar',
              recorded_at: '2026-08-10T12:00:00Z',
              effective_on: '2026-08-01',
          }
        : {
              action: 'office_changed',
              facts: null,
              from_office: n % 2 ? 'Registrar' : 'Library',
              to_office: n % 2 ? 'Library' : 'Registrar',
              recorded_at: '2026-08-10T12:00:00Z',
              effective_on: '2026-08-10',
          };
async function fixture(page, options = {}) {
    const calls = [],
        errors = [],
        faults = new Map(),
        damage = new Map(),
        gates = new Map(),
        cursors = new Map();
    let base = { ...facts },
        owner = id(1);
    let notes = Array.from({ length: 51 }, (_, i) => note(5000 - i)),
        events = Array.from({ length: 41 }, (_, i) => ({
            include: true,
            value: entry(i),
        }));
    const current = () => ({
        ...base,
        office_id: owner,
        office_name: owner === id(1) ? 'Registrar' : 'Library',
        follow_up: {
            assigned_user_id: null,
            assignee_name: null,
            follow_up_on: null,
        },
        revision: 'a'.repeat(64),
        today: '2026-08-10',
        timezone: 'UTC',
        state: base.ends_on && base.ends_on < '2026-08-10' ? 'ended' : 'active',
    });
    const f = {
        calls,
        errors,
        current,
        notes: (rows) => {
            notes = rows;
        },
        sparse: () => {
            events.forEach((row, i) => {
                row.include = i >= 40;
            });
        },
        longHistory: () => {
            events = Array.from({ length: 1001 }, (_, i) => ({
                include: false,
                value: entry(i),
            }));
        },
        appendHistory: () => {
            events.push({ include: true, value: entry(events.length) });
        },
        change: (patch) => {
            base = { ...base, ...patch };
        },
        fault: (phase, status) => faults.set(phase, status),
        damage: (phase, run) => damage.set(phase, run),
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
        const request = route.request(),
            path = new URL(request.url()).pathname,
            data = request.postData()
                ? JSON.parse(
                      new URLSearchParams(request.postData()).get(
                          '_workspace_json',
                      ),
                  )
                : null;
        calls.push({ path, data, csrf: request.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null },
            phase = null;
        if (path === '/sis/ui/metrics/')
            result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/restrictions/queue/')
            result = {
                items: [
                    {
                        ...current(),
                        assigned_user_id: null, assignee_name: '', follow_up_on: null,
                        person_name: 'Fictional Student',
                        institutional_id: 'P-FICTIONAL',
                    },
                ],
                next_after: null,
            };
        else if (path === `/sis/restrictions/${id(3)}/`) {
            phase = 'source';
            result = current();
        } else if (path.endsWith('/notes/')) {
            phase = 'notes';
            const offset = data.after
                    ? notes.findIndex((row) => row.id === data.after) + 1
                    : 0,
                items = notes.slice(offset, offset + 50);
            result = {
                items,
                next_after: offset + 50 < notes.length ? items.at(-1).id : null,
            };
        } else if (path.endsWith('/handoff/find/')) {
            phase = 'find';
            result = {
                id: id(3), operation_id: data.operation_id,
                from_office_id: id(2), to_office_id: id(1),
                from_office: 'Earlier Library', to_office: 'Registrar',
                recorded_at: '2026-08-12T08:45:00+00:00',
                ...(data.compare ? { current: { id: id(3), office_id: id(1), office_name: 'Registrar' } } : {}),
            };
        } else if (path.endsWith('/history/')) {
            phase = 'history';
            const position = data.cursor
                ? cursors.get(data.cursor)
                : { head: events.length, offset: 0 };
            const next =
                position.offset + 20 < position.head
                    ? `fictional-cursor-${position.head}-${position.offset + 20}`
                    : null;
            if (next)
                cursors.set(next, {
                    head: position.head,
                    offset: position.offset + 20,
                });
            result = {
                items: events
                    .slice(position.offset, position.offset + 20)
                    .filter((row) => row.include)
                    .map((row) => row.value),
                next_cursor: next,
            };
        }
        if (phase) {
            result = structuredClone(result);
            const gate = gates.get(phase);
            if (gate) {
                gates.delete(phase);
                gate.arrive();
                await gate.waiting;
            }
            const status = faults.get(phase);
            faults.delete(phase);
            if (status)
                return route.fulfill({
                    status,
                    json: { error: 'Fictional private upstream read payload.' },
                });
            const run = damage.get(phase);
            damage.delete(phase);
            if (run) result = run(result);
        }
        await route.fulfill({
            json: result,
            headers: { 'Cache-Control': 'private, no-store' },
        });
    });
    await page.goto('/admin/hold-handoff-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="holds"]').click();
    if (options.openingStatus) faults.set('source', options.openingStatus);
    if (options.notesStatus) faults.set('notes', options.notesStatus);
    await page
        .getByRole('button', { name: 'Review hold', exact: true })
        .click();
    if (!options.openingStatus)
        await expect(
            page.getByRole('button', { name: 'Add staff note', exact: true }),
        ).toBeVisible();
    return f;
}
async function history(page) {
    await recordAction(page, 'Review hold history');
}
module.exports = { fixture, id, note, facts, history };
