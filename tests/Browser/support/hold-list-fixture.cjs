const { expect } = require('@playwright/test');
const id = (n) => String(n).padStart(26, '0');
function row(n) {
    return {
        id: id(n),
        person_id: id(2),
        code: `FIC.${n}`,
        severity: 0,
        starts_on: '2026-08-01',
        ends_on: null,
        blocks_staff: false,
        state: 'active',
        revision: 'a'.repeat(64),
        today: '2026-08-10',
        timezone: 'UTC',
        office_id: id(3),
        office_name: 'Registrar',
        person_name: `Fictional <b>Student</b> ${n}`,
        institutional_id: 'S-FICTIONAL',
        assigned_user_id: null,
        assignee_name: '',
        follow_up_on: null,
    };
}
async function fixture(page, options = {}) {
    let rows = Array.from({ length: 51 }, (_, i) => row(9000 - i));
    const calls = [],
        errors = [],
        faults = new Map(),
        damage = new Map(),
        gates = new Map();
    const f = {
        calls,
        errors,
        rows: (items) => {
            rows = items;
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
    if (options.openingStatus)
        faults.set(
            options.student ? 'restriction' : 'queue',
            options.openingStatus,
        );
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
            result = {
                items: [
                    {
                        id: id(1),
                        person_id: id(2),
                        given_name: 'Fictional List',
                        family_name: 'Student',
                        active: true,
                    },
                ],
                next_after: null,
            };
        else if (path === `/sis/students/${id(1)}/record/`)
            result = {
                id: id(1),
                person_id: id(2),
                given_name: 'Fictional List',
                family_name: 'Student',
                institutional_id: 'S-FICTIONAL',
                active: true,
                primary_program: null,
                entry_term: null,
                revision: 'a'.repeat(64),
            };
        else if (
            path === '/sis/restrictions/queue/' ||
            path === `/sis/persons/${id(2)}/restrictions/`
        ) {
            phase = path.includes('/queue/') ? 'queue' : 'restriction';
            let filtered = rows.filter((r) => !data.after || r.id < data.after);
            if (phase === 'queue')
                filtered = filtered.filter(
                    (r) =>
                        (!data.search ||
                            r.person_name
                                .toLowerCase()
                                .includes(data.search.toLowerCase()) ||
                            r.institutional_id
                                ?.toLowerCase()
                                .includes(data.search.toLowerCase())) &&
                        (data.assignment !== 'unassigned' ||
                            r.assigned_user_id === null) &&
                        (data.assignment !== 'mine' ||
                            r.assigned_user_id === id(8)) &&
                        (!data.due ||
                            (r.follow_up_on && r.follow_up_on <= '2026-08-10')),
                );
            const items = filtered.slice(0, 50);
            result = {
                items,
                next_after: filtered.length > 50 ? items.at(-1).id : null,
            };
        } else if (/^\/sis\/restrictions\/[^/]+\/$/.test(path)) {
            phase = 'detail';
            const item = rows.find((r) => r.id === path.split('/')[3]);
            result = {
                ...item,
                student_id: id(1),
                follow_up: {
                    assigned_user_id: item?.assigned_user_id,
                    assignee_name: item?.assignee_name || null,
                    follow_up_on: item?.follow_up_on,
                },
            };
        }
        const status = faults.get(phase);
        faults.delete(phase);
        const corrupt = damage.get(phase);
        damage.delete(phase);
        const gate = gates.get(phase);
        if (gate) {
            gates.delete(phase);
            gate.arrive();
            await gate.waiting;
        }
        if (status)
            return route.fulfill({
                status,
                json: {
                    error: 'Fictional private upstream list text. <img src=x>',
                },
            });
        if (corrupt) result = corrupt(result);
        await route.fulfill({
            json: result,
            headers: { 'Cache-Control': 'private, no-store' },
        });
    });
    if (options.student) {
        await page.goto('/admin/');
        await page.locator('[data-workspace="students"]').first().click();
        await page.locator('#directory-search').fill('Fictional');
        await page.locator('#directory-search').press('Enter');
        await page
            .getByRole('button', {
                name: 'Fictional List Student',
                exact: true,
            })
            .click();
    } else {
        await page.goto('/admin/hold-office-fixture/');
        await page.locator('[data-workspace="holds"]').first().click();
    }
    if (!options.openingStatus)
        await expect(
            page
                .getByRole('table', {
                    name: options.student
                        ? 'Student restrictions'
                        : 'Office hold worklist',
                    exact: true,
                })
                .locator('tbody tr'),
        ).toHaveCount(50);
    return f;
}
module.exports = { fixture, id, row };
