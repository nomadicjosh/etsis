const { expect } = require('@playwright/test');
const { recordAction } = require('./workspace-actions.cjs');
const id = (n) => String(n).padStart(26, '0');
const office = () => ({
    id: id(1),
    code: 'LIB',
    name: 'Library <script>fictional</script>',
    active: 1,
    revision: 2,
});
const member = (n) => ({
    id: id(100 + n),
    office_id: id(1),
    user_id: id(200 + n),
    first_name: 'Fictional',
    last_name: `Colleague ${n}`,
    starts_on: '2026-08-01',
    ends_on: null,
    active: 1,
    revision: 3,
});
async function fixture(page, options = {}) {
    let offices = [office()],
        members = Array.from({ length: 51 }, (_, i) => member(i)),
        counter = 900,
        enabled = true;
    let accounts = [
        {
            id: id(501),
            owner_user_id: id(500),
            given_name: 'Jamie',
            family_name: 'Example',
            institutional_id: 'P-JAMIE',
        },
    ];
    const calls = [],
        errors = [],
        faults = new Map(),
        damage = new Map(),
        gates = new Map();
    const f = {
        calls,
        errors,
        office: () => offices[0],
        members: () => members,
        setMembers: (rows) => {
            members = rows;
        },
        officePatch: (patch) => {
            Object.assign(offices[0], patch);
            offices[0].revision++;
        },
        memberPatch: (user, patch) => {
            const row = members.find((r) => r.user_id === user);
            Object.assign(row, patch);
            row.revision++;
        },
        accounts: (rows) => {
            accounts = rows;
        },
        enabled: (value) => {
            enabled = value;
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
    if (options.openingStatus) f.fault('offices', options.openingStatus);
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
        else if (path === '/sis/offices/') {
            phase = 'offices';
            result = {
                items: offices,
                can_administer: true,
                today: '2026-08-10',
            };
        } else if (path === '/sis/ui/operation-id/') {
            phase = 'operation';
            result = { id: id(++counter) };
        } else if (path === '/sis/offices/accounts/') {
            phase = 'accounts';
            result = { items: accounts };
        } else if (path.endsWith('/delegates/save/')) {
            phase = 'delegationSave';
            const fault = faults.get(phase),
                current = members.find((row) => row.user_id === data.user_id);
            if (!fault || fault.commit) {
                if ((current ? current.revision : -1) !== data.revision)
                    return route.fulfill({
                        status: 409,
                        json: { error: 'Fictional changed delegation.' },
                    });
                if (current)
                    Object.assign(current, data, {
                        active: Number(data.active),
                        revision: current.revision + 1,
                    });
                else
                    members.push({
                        id: id(++counter),
                        office_id: id(1),
                        first_name: 'Jamie',
                        last_name: 'Example',
                        ...data,
                        active: Number(data.active),
                        revision: 0,
                    });
            }
            result = { status: 'saved' };
        } else if (path.endsWith('/save/')) {
            phase = 'officeSave';
            const fault = faults.get(phase),
                current = offices.find((row) => row.id === path.split('/')[3]);
            if (!fault || fault.commit) {
                if ((current ? current.revision : -1) !== data.revision)
                    return route.fulfill({
                        status: 409,
                        json: { error: 'Fictional changed office.' },
                    });
                const values = {
                    ...data,
                    code: data.code.trim().toUpperCase(),
                    name: data.name.trim(),
                    active: Number(data.active),
                    revision: data.revision + 1,
                };
                if (current) Object.assign(current, values);
                else offices.push({ id: path.split('/')[3], ...values });
            }
            result = { status: 'saved' };
        } else if (/\/sis\/offices\/[^/]+\/delegates\/[^/]+\/$/.test(path)) {
            phase = 'source';
            result = {
                office: offices.find((row) => row.id === path.split('/')[3]),
                user_id: path.split('/')[5],
                user_enabled: enabled,
                delegation:
                    members.find((row) => row.user_id === path.split('/')[5]) ||
                    null,
                today: '2026-08-10',
            };
        } else if (path.endsWith('/delegates/')) {
            phase = 'delegates';
            const rows = members
                    .filter((row) => !data.after || row.id > data.after)
                    .sort((a, b) => a.id.localeCompare(b.id)),
                items = rows.slice(0, 50);
            result = {
                office: offices.find((row) => row.id === path.split('/')[3]),
                items,
                next_after: rows.length > 50 ? items.at(-1).id : null,
                today: '2026-08-10',
            };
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
                    error: 'Fictional private upstream office text. <img src=x>',
                },
            });
        if (corrupt) result = corrupt(result);
        await route.fulfill({
            json: result,
            headers: { 'Cache-Control': 'private, no-store' },
        });
    });
    await page.goto('/admin/office-admin-fixture/');
    await page.locator('[data-workspace="holds"]').first().click();
    f.open = () =>
        page
            .getByRole('button', { name: 'Offices & delegation', exact: true })
            .click();
    f.manage = () =>
        page
            .getByRole('button', { name: 'Manage delegates', exact: true })
            .click();
    f.editOffice = () => recordAction(page, 'Edit office');
    f.editDelegate = async () => {
        await f.manage();
        await page
            .getByRole('button', { name: 'Edit delegation', exact: true })
            .first()
            .click();
        await expect(
            page.getByLabel('Delegation starts', { exact: true }),
        ).toBeVisible();
    };
    await f.open();
    if (!options.openingStatus)
        await expect(
            page.getByRole('list', {
                name: 'Institution offices',
                exact: true,
            }),
        ).toBeVisible();
    return f;
}
module.exports = { fixture, id, office, member };
