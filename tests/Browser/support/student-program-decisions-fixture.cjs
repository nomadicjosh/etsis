const { expect } = require('@playwright/test');
const { chooseAction, recordAction } = require('./workspace-actions.cjs');
const id = (n) => String(n).padStart(26, '0');
const stamp = '2026-08-10T17:00:00Z';
const entry = (primary, value, kind = primary ? 'selection' : 'decision') =>
    primary
        ? { kind, selection: value, effective_at: stamp, recorded_at: stamp }
        : {
              kind,
              status: value,
              replacement_assignment_id: null,
              effective_at: stamp,
              recorded_at: stamp,
          };
async function fixture(page, primary = false, options = {}) {
    let status = 'active',
        selected = 0,
        counter = 800;
    const events = { status: [], primary: [] },
        calls = [],
        errors = [],
        faults = new Map(),
        damage = new Map(),
        gates = new Map(),
        plans = new Map(),
        receipts = new Map(),
        cursors = new Map();
    const selection = (index) => ({
        assignment_id: id(10 + index),
        program_id: id(20 + index),
        entry_term_id: id(3),
        program_code: index ? 'BA.ART' : 'BS.CS',
        program_title: index ? 'Fictional <b>Arts</b>' : 'Computer Science',
        entry_term_code: '26/FA',
    });
    const target = () => ({
        ...selection(1),
        status,
        is_primary: selected === 1,
        revision: (status === 'active' ? 'c' : 'd').repeat(64),
    });
    const record = () => ({
        id: id(1),
        person_id: id(2),
        given_name: 'Fictional Program',
        family_name: 'Student',
        institutional_id: 'S-FICTIONAL',
        active: true,
        primary_program: {
            id: selection(selected).program_id,
            code: selection(selected).program_code,
            title: selection(selected).program_title,
        },
        entry_term: { id: id(3), code: '26/FA' },
        revision: (selected ? 'b' : 'a').repeat(64),
    });
    function append(isPrimary, value) {
        const rows = events[isPrimary ? 'primary' : 'status'];
        if (!rows.length)
            rows.push(
                entry(
                    isPrimary,
                    isPrimary ? selection(selected) : status,
                    'observation',
                ),
            );
        rows.push(entry(isPrimary, isPrimary ? selection(value) : value));
        if (isPrimary) selected = value;
        else status = value;
    }
    const phase = primary ? 'primaryHistory' : 'targetHistory';
    const f = {
        calls,
        errors,
        phase,
        selection,
        record,
        target,
        events: () => events,
        later: (value) => append(primary, value),
        close: () => append(false, 'closed'),
        seed: (rows) => {
            events[primary ? 'primary' : 'status'] = rows;
        },
        fault: (key, code, commit = code >= 500) =>
            faults.set(key, { code, commit }),
        damage: (key, fn) => damage.set(key, fn),
        gate: (key) => {
            let release, arrive;
            const waiting = new Promise((r) => {
                    release = r;
                }),
                requested = new Promise((r) => {
                    arrive = r;
                });
            gates.set(key, { waiting, arrive });
            return { release, requested };
        },
    };
    page.on('pageerror', (e) => errors.push(e.message));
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
        calls.push({
            path,
            data,
            method: req.method(),
            csrf: req.headers()['x-csrf-token'],
        });
        let result = { items: [], next_after: null },
            stage = null;
        if (path === '/sis/ui/metrics/')
            result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/')
            result = { items: [record()], next_after: null };
        else if (path.endsWith('/record/')) result = record();
        else if (path === `/sis/students/${id(1)}/programs/`)
            result = {
                items: [
                    {
                        ...selection(0),
                        id: id(10),
                        term_code: '26/FA',
                        status: 'active',
                        is_primary: selected === 0,
                        revision: 'e'.repeat(64),
                    },
                    { ...target(), id: id(11), term_code: '26/FA' },
                ],
                next_after: null,
            };
        else if (path.endsWith('/history/')) {
            const isPrimary = path.includes('/primary-program/'),
                rows = events[isPrimary ? 'primary' : 'status'];
            stage = isPrimary ? 'primaryHistory' : 'targetHistory';
            let head = rows.length,
                offset = 0;
            if (data.cursor) {
                const parsed = cursors.get(data.cursor);
                if (!parsed)
                    return route.fulfill({
                        status: 422,
                        json: { error: 'Fictional private expired cursor.' },
                    });
                ({ head, offset } = parsed);
            }
            let next = null;
            if (offset + 10 < head) {
                next = `fictional-program-${stage}-${head}-${offset + 10}`;
                cursors.set(next, { head, offset: offset + 10 });
            }
            result = {
                student_id: id(1),
                person_id: id(2),
                today: '2026-08-10',
                version: rows.length,
                history_recorded: rows.length > 0,
                earlier_history_unknown: true,
                items: rows.slice(offset, Math.min(head, offset + 10)),
                next_cursor: next,
                ...(isPrimary
                    ? {
                          record_revision: record().revision,
                          current_selection: selection(selected),
                      }
                    : {
                          assignment_id: id(11),
                          status,
                          current_assignment: target(),
                          assignment_source: null,
                      }),
            };
        } else if (path.endsWith('/review/')) {
            stage = 'review';
            const isPrimary = path.includes('/primary-program/'),
                rows = events[isPrimary ? 'primary' : 'status'];
            result = {
                student_id: id(1),
                person_id: id(2),
                assignment_id: id(11),
                operation_id: id(++counter),
                version: rows.length,
                review_token: `fictional-program-proof-${counter}`,
                effective_on: '2026-08-10',
                earlier_history_unknown: true,
                ...(isPrimary
                    ? {
                          before: selection(selected),
                          after: selection(1),
                          target_version: events.status.length,
                      }
                    : {
                          before: status,
                          after: data.active ? 'active' : 'closed',
                          program: {
                              id: id(21),
                              code: 'BA.ART',
                              title: 'Fictional <b>Arts</b>',
                          },
                          entry_term: { id: id(3), code: '26/FA' },
                      }),
            };
            plans.set(result.review_token, { ...result, isPrimary });
        } else if (path.endsWith('/commit/')) {
            stage = 'commit';
            const plan = plans.get(data.review_token),
                previous = receipts.get(data.review_token),
                fault = faults.get(stage);
            if (previous) result = previous;
            else if (plan) {
                const rows = events[plan.isPrimary ? 'primary' : 'status'];
                if (rows.length !== plan.version)
                    return route.fulfill({
                        status: 409,
                        json: { error: 'Fictional stale source.' },
                    });
                result = {
                    student_id: id(1),
                    person_id: id(2),
                    operation_id: plan.operation_id,
                    version: rows.length ? rows.length + 1 : 2,
                    effective_at: stamp,
                    ...(plan.isPrimary
                        ? { selection: plan.after }
                        : { assignment_id: id(11), status: plan.after }),
                };
                if (!fault || fault.commit) {
                    append(plan.isPrimary, plan.isPrimary ? 1 : plan.after);
                    receipts.set(data.review_token, result);
                }
            }
        }
        const fault = faults.get(stage),
            corrupt = damage.get(stage),
            gate = gates.get(stage);
        faults.delete(stage);
        damage.delete(stage);
        gates.delete(stage);
        result = structuredClone(result);
        if (gate) {
            gate.arrive();
            await gate.waiting;
        }
        if (fault)
            return route.fulfill({
                status: fault.code,
                json: {
                    error: 'Fictional private upstream program text. <img src=x>',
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
        .getByRole('button', { name: 'Fictional Program Student', exact: true })
        .click();
    f.open = () =>
        chooseAction(
            page.getByRole('article').filter({ hasText: 'BA.ART' }),
            primary ? 'Make primary' : 'Close assignment',
        );
    f.openHistory = () =>
        primary
            ? recordAction(page, 'Primary-program history')
            : chooseAction(
                  page.getByRole('article').filter({ hasText: 'BA.ART' }),
                  'Program status history',
              );
    if (options.sourceStatus) f.fault(phase, options.sourceStatus);
    await f.open();
    if (!options.sourceStatus)
        await expect(
            page.getByLabel('Reason for this program decision', {
                exact: true,
            }),
        ).toBeVisible();
    return f;
}
module.exports = { fixture, entry, id };
