const { expect } = require('@playwright/test');
const { recordAction } = require('./workspace-actions.cjs');
const id = (n) => String(n).padStart(26, '0');
const stamp = '2026-08-10T17:00:00Z';
const entry = (
    active,
    on = '2026-08-10',
    kind = 'decision',
    source = 'registrar',
) => ({ active, effective_on: on, kind, source, recorded_at: stamp });
async function fixture(page, options = {}) {
    let active = true,
        events = [],
        counter = 600,
        forceCurrent = null;
    const calls = [],
        errors = [],
        faults = new Map(),
        damage = new Map(),
        gates = new Map(),
        plans = new Map(),
        receipts = new Map(),
        cursors = new Map();
    const record = () => ({
        id: id(1),
        person_id: id(2),
        given_name: 'Fictional Activity',
        family_name: 'Student',
        institutional_id: 'S-FICTIONAL',
        active,
        primary_program: null,
        entry_term: null,
        revision: (active ? 'a' : 'b').repeat(64),
    });
    function append(value, on) {
        if (!events.length)
            events.push(
                entry(active, '2026-08-10', 'observation', 'observed_existing'),
            );
        events.push(entry(value, on));
        if (on === '2026-08-10') active = value;
    }
    const f = {
        calls,
        errors,
        record,
        events: () => events,
        later: (value, on = '2026-08-10') => append(value, on),
        history: (rows) => {
            events = rows;
        },
        backdated: (value) => {
            forceCurrent = value;
        },
        fault: (phase, status, commit = status >= 500) =>
            faults.set(phase, { status, commit }),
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
        calls.push({
            path,
            data,
            method: request.method(),
            csrf: request.headers()['x-csrf-token'],
        });
        let result = { items: [], next_after: null },
            phase = null;
        if (path === '/sis/ui/metrics/')
            result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/')
            result = { items: [record()], next_after: null };
        else if (path === `/sis/students/${id(1)}/record/`) {
            phase = 'source';
            result = record();
        } else if (path.endsWith('/activity/history/')) {
            phase = 'history';
            let head = events.length,
                offset = 0;
            if (data.cursor) {
                const parsed = cursors.get(data.cursor);
                if (!parsed)
                    return route.fulfill({
                        status: 422,
                        json: { error: 'Fictional cursor expired.' },
                    });
                ({ head, offset } = parsed);
            }
            const items = events.slice(offset, Math.min(head, offset + 10));
            let next = null;
            if (offset + 10 < head) {
                next = `fictional-activity-${head}-${offset + 10}`;
                cursors.set(next, { head, offset: offset + 10 });
            }
            result = {
                student_id: id(1),
                person_id: id(2),
                active,
                today: '2026-08-10',
                version: events.length,
                history_recorded: events.length > 0,
                earlier_history_unknown: true,
                items,
                next_cursor: next,
            };
        } else if (path.endsWith('/activity/review/')) {
            phase = 'review';
            if (data.revision !== record().revision)
                return route.fulfill({
                    status: 409,
                    json: { error: 'Fictional stale student source.' },
                });
            const operation = id(++counter),
                token = `fictional-activity-review-${counter}`,
                current =
                    forceCurrent ??
                    (data.effective_on === '2026-08-10' ? data.active : active);
            result = {
                student_id: id(1),
                person_id: id(2),
                operation_id: operation,
                version: events.length,
                current_active: active,
                active_on_date: data.active ? false : true,
                requested_active: data.active,
                resulting_active: current,
                effective_on: data.effective_on,
                earlier_history_unknown: true,
                review_token: token,
            };
            plans.set(token, { ...result, input: structuredClone(data) });
        } else if (path.endsWith('/activity/commit/')) {
            phase = 'commit';
            const original = receipts.get(data.review_token),
                plan = plans.get(data.review_token),
                fault = faults.get(phase);
            if (original) result = original;
            else if (!plan || plan.version !== events.length)
                return route.fulfill({
                    status: 409,
                    json: { error: 'Fictional changed activity history.' },
                });
            else {
                result = {
                    student_id: id(1),
                    person_id: id(2),
                    operation_id: plan.operation_id,
                    effective_on: plan.effective_on,
                    requested_active: plan.requested_active,
                    resulting_active: plan.resulting_active,
                    version: events.length === 0 ? 2 : events.length + 1,
                };
                if (!fault || fault.commit) {
                    append(plan.requested_active, plan.effective_on);
                    active = plan.resulting_active;
                    receipts.set(data.review_token, result);
                }
            }
        }
        const fault = faults.get(phase);
        faults.delete(phase);
        const corrupt = damage.get(phase);
        damage.delete(phase);
        result = structuredClone(result);
        const gate = gates.get(phase);
        if (gate) {
            gates.delete(phase);
            gate.arrive();
            await gate.waiting;
        }
        if (fault)
            return route.fulfill({
                status: fault.status,
                json: {
                    error: 'Fictional private upstream activity text. <img src=x>',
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
        .getByRole('button', {
            name: 'Fictional Activity Student',
            exact: true,
        })
        .click();
    if (options.sourceStatus) f.fault('source', options.sourceStatus);
    f.open = () => recordAction(page, 'Change student activity');
    f.openHistory = () => recordAction(page, 'Activity history');
    await f.open();
    if (!options.sourceStatus)
        await expect(
            page.getByLabel('Reason for this decision', { exact: true }),
        ).toBeVisible();
    return f;
}
module.exports = { fixture, id, entry };
