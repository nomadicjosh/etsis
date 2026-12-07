const { test, expect } = require('@playwright/test');
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const b = (page, name) => page.getByRole('button', { name, exact: true });
const payload = (request) =>
    JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
async function json(page, path, data, headers = staff, status = 200) {
    const response =
        data === undefined
            ? await page.request.get(path, {
                  headers: { Accept: 'application/json', ...headers },
              })
            : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    return response.json();
}
async function student(state) {
    const { office } = state;
    await office.goto('/admin/workspace/students/');
    await office
        .getByRole('searchbox', { name: 'Search this workspace', exact: true })
        .fill('Fictional');
    await b(office, 'Search').click();
    await b(office, 'Fictional Browser Student').click();
}
async function register(page, section) {
    await page.goto(`/portal/student/registration/?section=${section}`);
    await b(page, 'Review & register').click();
    const requested = page.waitForRequest(
            (r) => new URL(r.url()).pathname === '/portal/api/register/',
        ),
        responded = page.waitForResponse(
            (r) => new URL(r.url()).pathname === '/portal/api/register/',
        );
    await page
        .getByRole('dialog')
        .getByRole('button', { name: 'Confirm registration', exact: true })
        .click();
    const command = payload(await requested),
        response = await responded;
    expect(response.status()).toBe(200);
    await expect(page.getByRole('dialog')).toBeHidden();
    return { command, receipt: await response.json() };
}
async function setup(page) {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const ids = await start(page, '?hiatus=1&hold_follow_up=1&hold_handoff=1'),
        registration = await register(page, ids.section),
        office = await page.context().newPage();
    office.on('pageerror', (error) => errors.push(error.message));
    await office.setExtraHTTPHeaders(staff);
    return {
        page,
        office,
        ids,
        errors,
        registration,
        before: await facts(page),
    };
}

async function endApi(state, date, reason) {
    const current = await json(state.office, state.base),
        operation = await json(state.office, '/sis/ui/operation-id/');
    const command = {
        operation_id: operation.id,
        revision: current.revision,
        ends_on: date,
        reason,
    };
    return {
        command,
        receipt: await json(state.office, state.base + 'end/', command),
    };
}
async function noteApi(state, note) {
    const operation = await json(state.office, '/sis/ui/operation-id/'),
        command = { operation_id: operation.id, note };
    return {
        command,
        receipt: await json(
            state.office,
            state.base + 'notes/append/',
            command,
        ),
    };
}
const input = (page, name) => page.getByLabel(name, { exact: true });
const raw = 'Fictional private read-recovery evidence. <img src=x>';
async function placeApi(state, code, severity = 0) {
    const operation = await json(state.office, '/sis/ui/operation-id/');
    const command = {
        operation_id: operation.id,
        person_id: state.ids.person,
        office_id: state.ids.hold_office,
        code,
        severity,
        starts_on: '2026-08-01',
        ends_on: null,
        blocks_staff: severity >= 99,
        note: raw,
    };
    const receipt = await json(
        state.office,
        '/sis/restrictions/',
        command,
        staff,
        201,
    );
    return receipt.id;
}
async function open(state) {
    await student(state);
    const row = state.office
        .getByRole('table', { name: 'Student restrictions' })
        .getByRole('row')
        .filter({
            has: state.office.getByRole('cell', {
                name: state.code,
                exact: true,
            }),
        });
    await row
        .getByRole('button', { name: 'Review restriction', exact: true })
        .click();
    await expect(b(state.office, 'Add staff note')).toBeVisible();
}
async function history(state) {
    await recordAction(state.office, 'Review hold history');
}
function bind(state, hold, code) {
    state.hold = hold;
    state.code = code;
    state.base = `/sis/restrictions/${hold}/`;
}

test('private detail and note reads retry exact pages, clear on real duty loss and preserve student facts through independent clearance', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await setup(page),
        { office, ids, registration } = state;
    await office.goto('/admin/workspace/students/');
    await office
        .getByRole('searchbox', { name: 'Search this workspace', exact: true })
        .fill('Fictional');
    await b(office, 'Search').click();
    await b(office, 'Fictional Browser Student').click();
    await b(office, 'Place a restriction').click();
    await input(office, 'Owning office').selectOption(ids.hold_office);
    await input(office, 'Restriction code').fill('FICTIONAL.READ');
    await input(office, 'Starts on').fill('2026-08-01');
    await input(office, 'Also block staff registration').check();
    await input(office, 'Initial staff note').fill(raw);
    const placed = office.waitForResponse(
        (r) =>
            new URL(r.url()).pathname === '/sis/restrictions/' &&
            r.request().method() === 'POST',
    );
    await b(office, 'Place restriction').click();
    const placement = await placed;
    expect(placement.status()).toBe(201);
    bind(state, (await placement.json()).id, 'FICTIONAL.READ');
    await expect(
        office.getByRole('region', { name: 'Current hold facts' }),
    ).toBeVisible();
    for (let i = 0; i < 50; i++)
        await noteApi(state, `Fictional additional private note ${i}.`);
    const before = await facts(page),
        allNotes = await json(office, state.base + 'notes/', {});
    expect(allNotes.items).toHaveLength(50);
    let sourceFail = true;
    await office.route(`**${state.base}`, async (route) => {
        if (sourceFail) {
            sourceFail = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional private source unavailable.' },
            });
        }
        await route.continue();
    });
    await b(office, 'Review current hold').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'Hold details could not be read',
    );
    await expect(b(office, 'Add staff note')).toHaveCount(0);
    await b(office, 'Retry hold details').click();
    await expect(office.locator('#drawer-body article')).toHaveCount(50);
    const cursors = [];
    let failPage = true;
    await office.route(`**${state.base}notes/`, async (route) => {
        const command = payload(route.request());
        cursors.push(command.after);
        if (command.after && failPage) {
            failPage = false;
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            expect(response.headers()['cache-control']).toContain('no-store');
            expect(response.headers()['phpdebugbar-id']).toBeUndefined();
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional note continuation unavailable.' },
            });
        }
        await route.continue();
    });
    await b(office, 'Next note page').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'The accepted page remains displayed',
    );
    await expect(office.locator('#drawer-body article')).toHaveCount(50);
    await b(office, 'Retry note page').click();
    await expect(office.locator('#drawer-body article')).toHaveCount(1);
    expect(cursors.slice(-2)).toEqual([cursors[0], cursors[0]]);
    await expect(
        office.getByRole('region', { name: 'Internal staff notes' }),
    ).toContainText(raw);
    await history(state);
    await expect(
        office.getByRole('table', { name: 'Retained hold decisions' }),
    ).toContainText('Hold placed');
    await b(office, 'Back to restriction').click();
    await expect(office.locator('#drawer-body article')).toHaveCount(1);
    expect(cursors.at(-1)).toBe(cursors[0]);
    expect(await facts(page)).toEqual(before);
    await office.unroute(`**${state.base}notes/`);
    let release, arrive;
    const waiting = new Promise((r) => {
            release = r;
        }),
        requested = new Promise((r) => {
            arrive = r;
        });
    let reads = 0;
    await office.route(`**${state.base}notes/`, async (route) => {
        if (++reads === 1) {
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            arrive();
            await waiting;
            return route.fulfill({ response });
        }
        await route.continue();
    });
    await b(office, 'Refresh note page').click();
    await requested;
    await page.request.post('/fixture/hold-follow-up-authority/');
    await b(office, 'Refresh hold details').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    release();
    await expect(office.locator('#drawer-body article')).toHaveCount(0);
    await expect(b(office, 'Add staff note')).toHaveCount(0);
    await expect(office.locator('#drawer-title')).toHaveText('Hold details');
    expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/hold-follow-up-authority/?restore=1');
    await b(office, 'Back to student').click();
    await office
        .getByRole('button', { name: 'Review restriction', exact: true })
        .click();
    await expect(office.locator('#drawer-body article')).toHaveCount(50);
    await b(office, 'Set or shorten end date').click();
    await input(office, 'Ends on').fill('2026-08-09');
    await input(office, 'Reason for ending the hold').fill(
        'Fictional separately authorized clearance after private read recovery.',
    );
    await b(office, 'Save restriction end date').click();
    await expect(
        office.getByRole('region', { name: 'Current hold facts' }),
    ).toContainText('ended');
    await register(page, ids.next_section);
    const final = await facts(page);
    expect(final).toMatchObject({
        persons: 4,
        students: 1,
        credits: 2,
        enrollment_id: before.enrollment_id,
        credit_id: before.credit_id,
        balance_minor: 17500,
    });
    expect(
        await json(page, '/portal/api/register/', registration.command, {}),
    ).toEqual(registration.receipt);
    expect(await facts(page)).toEqual(final);
    expect((await page.request.get(state.base)).status()).toBe(403);
    expect((await post(page, state.base + 'notes/', {})).status()).toBe(403);
    expect(
        (
            await office.request.post(state.base + 'notes/', {
                form: { _workspace_json: '{}' },
            })
        ).status(),
    ).toBe(403);
    expect(state.errors).toEqual([]);
});

test('real sparse history cursors retain their original cutoff across a later end decision until explicit current discovery', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await setup(page),
        { office, ids, registration } = state;
    await student(state);
    for (let i = 0; i < 20; i++)
        await placeApi(state, `FIC.INFO.${String(i).padStart(2, '0')}`);
    bind(
        state,
        await placeApi(state, 'FICTIONAL.HISTORY', 99),
        'FICTIONAL.HISTORY',
    );
    const before = await facts(page);
    await open(state);
    await history(state);
    await expect(office.locator('#drawer-body')).toContainText(
        'No changes for this hold on this page',
    );
    await expect(b(office, 'Next history page')).toBeEnabled();
    const cursors = [];
    let fail = true;
    await office.route(`**${state.base}history/`, async (route) => {
        const command = payload(route.request());
        cursors.push(command.cursor);
        if (command.cursor && fail) {
            fail = false;
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional history continuation unavailable.' },
            });
        }
        await route.continue();
    });
    await b(office, 'Next history page').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'The accepted page remains displayed',
    );
    await b(office, 'Retry history page').click();
    const table = office.getByRole('table', {
        name: 'Retained hold decisions',
    });
    await expect(table.locator('tbody tr')).toHaveCount(1);
    await expect(table).toContainText('Hold placed');
    expect(cursors[0]).toBeTruthy();
    expect(cursors[1]).toBe(cursors[0]);
    expect(await facts(page)).toEqual(before);
    await b(office, 'Back to restriction').click();
    await b(office, 'Set or shorten end date').click();
    await input(office, 'Ends on').fill('2026-08-09');
    await input(office, 'Reason for ending the hold').fill(
        'Fictional later end decision after a frozen history page.',
    );
    await b(office, 'Save restriction end date').click();
    await expect(
        office.getByRole('region', { name: 'Current hold facts' }),
    ).toContainText('ended');
    const ended = await facts(page);
    await b(office, 'Back to restriction').click();
    await history(state);
    await expect(table.locator('tbody tr')).toHaveCount(1);
    await expect(table).not.toContainText('End date changed');
    expect(cursors.at(-1)).toBe(cursors[0]);
    await b(office, 'First history page').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'No changes for this hold on this page',
    );
    await b(office, 'Next history page').click();
    await expect(table.locator('tbody tr')).toHaveCount(2);
    await expect(table).toContainText('End date changed');
    expect(await facts(page)).toEqual(ended);
    await register(page, ids.next_section);
    const final = await facts(page);
    expect(final).toMatchObject({
        persons: 4,
        students: 1,
        credits: 2,
        enrollment_id: before.enrollment_id,
        credit_id: before.credit_id,
        balance_minor: 17500,
    });
    expect(
        await json(page, '/portal/api/register/', registration.command, {}),
    ).toEqual(registration.receipt);
    expect(await facts(page)).toEqual(final);
    expect((await post(page, state.base + 'history/', {})).status()).toBe(403);
    expect(
        (
            await office.request.post(state.base + 'history/', {
                form: { _workspace_json: '{}' },
            })
        ).status(),
    ).toBe(403);
    expect(state.errors).toEqual([]);
});
