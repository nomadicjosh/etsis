const { test, expect } = require('@playwright/test');
const { start, facts, post } = require('./student-workflows-helpers.cjs');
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
    const ids = await start(
            page,
            '?hiatus=1&hold_follow_up=1&hold_handoff=1&initial_routing=1',
        ),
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
async function setupOffices(state) {
    await state.office.goto('/admin/workspace/holds/');
    await b(state.office, 'Offices & delegation').click();
    await expect(
        state.office.getByRole('list', {
            name: 'Institution offices',
            exact: true,
        }),
    ).toBeVisible();
}
async function place(state, officeId) {
    const operation = await json(state.office, '/sis/ui/operation-id/');
    const receipt = await json(
        state.office,
        '/sis/restrictions/',
        {
            operation_id: operation.id,
            person_id: state.ids.person,
            office_id: officeId,
            code: 'FICTIONAL.CONFIG',
            severity: 99,
            starts_on: '2026-08-01',
            ends_on: null,
            blocks_staff: true,
            note: 'Fictional retained hold evidence.',
        },
        staff,
        201,
    );
    state.hold = receipt.id;
    state.base = `/sis/restrictions/${receipt.id}/`;
}
async function blocked(state) {
    const { page, ids } = state;
    await page.goto(
        `/portal/student/registration/?section=${ids.next_section}`,
    );
    const plan = await json(
        page,
        '/portal/api/registration/review/',
        {
            student_id: ids.student,
            section_id: ids.next_section,
            basis: 'standard',
        },
        {},
    );
    expect(plan.students[0].issues.length).toBeGreaterThan(0);
    await json(
        page,
        '/portal/api/register/',
        {
            student_id: ids.student,
            section_id: ids.next_section,
            basis: 'standard',
            operation_id: plan.operation_id,
            revision: plan.revision,
            review_token: plan.review_token,
        },
        {},
        422,
    );
    await expect(page.locator('main')).not.toContainText(
        'Fictional retained hold evidence.',
    );
}
async function selectedOffice(state, id) {
    const value = (await json(state.office, '/sis/offices/', {})).items.find(
        (row) => row.id === id,
    );
    expect(value).toBeTruthy();
    return value;
}
async function manage(state, value) {
    const list = state.office.getByRole('list', {
        name: 'Institution offices',
        exact: true,
    });
    const card = list.locator('li').filter({
        has: state.office.getByRole('heading', {
            name: value.name,
            exact: true,
        }),
    });
    await card
        .getByRole('button', { name: 'Manage delegates', exact: true })
        .click();
    await expect(b(state.office, 'Refresh delegate page')).toBeEnabled();
}
async function config(state, officeId, userId) {
    return json(
        state.office,
        `/sis/offices/${officeId}/delegates/${userId}/`,
        {},
    );
}
async function changeDelegate(state, officeId, userId, values) {
    const current = await config(state, officeId, userId);
    return json(state.office, `/sis/offices/${officeId}/delegates/save/`, {
        user_id: userId,
        starts_on: current.delegation?.starts_on || '2026-08-01',
        ends_on: current.delegation?.ends_on || null,
        active: current.delegation
            ? Boolean(Number(current.delegation.active))
            : true,
        revision: current.delegation ? Number(current.delegation.revision) : -1,
        ...values,
    });
}
async function finalRegistration(state, before) {
    await endApi(
        state,
        '2026-08-09',
        'Fictional independent clearance after configuration recovery.',
    );
    await register(state.page, state.ids.next_section);
    const final = await facts(state.page);
    expect(final).toMatchObject({
        persons: 4,
        students: 1,
        credits: 2,
        enrollment_id: before.enrollment_id,
        credit_id: before.credit_id,
        balance_minor: 17500,
    });
    expect(
        await json(
            state.page,
            '/portal/api/register/',
            state.registration.command,
            {},
        ),
    ).toEqual(state.registration.receipt);
    expect(await facts(state.page)).toEqual(final);
    return final;
}

test('unknown office creation preserves later retirement and real hold effects while acknowledged delegation reads recover without resending', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await setup(page),
        { office, ids } = state;
    await setupOffices(state);
    await b(office, 'Add office').click();
    await office.getByLabel('Office code', { exact: true }).fill('FIC.NEW');
    await office
        .getByLabel('Office name', { exact: true })
        .fill('Fictional original office');
    const writes = [];
    await office.route('**/sis/offices/*/save/', async (route) => {
        writes.push({
            path: new URL(route.request().url()).pathname,
            data: payload(route.request()),
        });
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        return route.abort('failed');
    });
    await b(office, 'Create office').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'result is unknown',
    );
    const officeId = writes[0].path.split('/')[3];
    await place(state, officeId);
    const before = await facts(page);
    expect(before).toMatchObject({
        persons: 4,
        students: 1,
        credits: 1,
        balance_minor: 10000,
    });
    const created = await selectedOffice(state, officeId);
    await json(office, `/sis/offices/${officeId}/save/`, {
        code: created.code,
        name: 'Fictional later retired office',
        active: false,
        revision: Number(created.revision),
    });
    await blocked(state);
    expect(await facts(page)).toEqual(before);
    await b(office, 'Compare current configuration').click();
    await expect(
        office.getByRole('region', { name: 'Current access configuration' }),
    ).toContainText('Fictional later retired office');
    await expect(
        office.getByRole('region', { name: 'Your configuration proposal' }),
    ).toContainText('Fictional original office');
    await expect(
        office.getByRole('region', { name: 'Acknowledged configuration' }),
    ).toHaveCount(0);
    expect(writes).toHaveLength(1);
    await json(office, writes[0].path, writes[0].data, staff, 409);
    expect(await facts(page)).toEqual(before);
    await b(office, 'Use current configuration').click();
    await expect(
        office.getByLabel('Active office', { exact: true }),
    ).not.toBeChecked();
    await b(office, 'Back to offices').click();
    const retired = await selectedOffice(state, officeId);
    await manage(state, retired);
    await b(office, 'Add delegate').click();
    await office
        .getByRole('searchbox', { name: 'Find an enabled account' })
        .fill('Fictional Follow-up Colleague');
    const accountRead = office.waitForResponse(
        (response) =>
            new URL(response.url()).pathname === '/sis/offices/accounts/',
    );
    await b(office, 'Search people').click();
    const accountResponse = await accountRead;
    expect(accountResponse.status()).toBe(200);
    const selected = (await accountResponse.json()).items.find(
        (row) => row.owner_user_id === ids.hold_colleague,
    );
    expect(selected).toMatchObject({
        given_name: 'Fictional',
        family_name: 'Follow-up Colleague',
    });
    const accountLabel = `${selected.given_name} ${selected.family_name}${selected.institutional_id ? ' · ' + selected.institutional_id : ''}`;
    await b(office, accountLabel).click();
    await expect(
        office.getByLabel('Delegation starts', { exact: true }),
    ).toHaveValue('2026-08-10');
    let failRead = false;
    const delegationWrites = [];
    const source = `/sis/offices/${officeId}/delegates/${ids.hold_colleague}/`;
    await office.route(`**${source}`, async (route) => {
        if (failRead) {
            failRead = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional unavailable current delegation.' },
            });
        }
        await route.continue();
    });
    await office.route(
        `**/sis/offices/${officeId}/delegates/save/`,
        async (route) => {
            delegationWrites.push(payload(route.request()));
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            failRead = true;
            await route.fulfill({ response });
        },
    );
    await b(office, 'Save office delegation').click();
    await expect(
        office.getByRole('region', { name: 'Acknowledged configuration' }),
    ).toBeVisible();
    await expect(office.locator('#drawer-body')).toContainText(
        'Configuration could not be read',
    );
    await b(office, 'Retry configuration read').click();
    await expect(
        office.getByRole('list', { name: 'Office delegates', exact: true }),
    ).toContainText('Fictional Follow-up Colleague');
    expect(delegationWrites).toHaveLength(1);
    expect(
        (
            await office.request.get(state.base, {
                headers: { 'X-Fictional-Hold-Colleague': '1' },
            })
        ).status(),
    ).toBe(403);
    expect(await facts(page)).toEqual(before);
    const current = await selectedOffice(state, officeId);
    await json(office, `/sis/offices/${officeId}/save/`, {
        code: current.code,
        name: current.name,
        active: true,
        revision: Number(current.revision),
    });
    expect(
        (
            await office.request.get(state.base, {
                headers: { 'X-Fictional-Hold-Colleague': '1' },
            })
        ).status(),
    ).toBe(200);
    await changeDelegate(state, officeId, ids.hold_colleague, {
        active: false,
    });
    expect(
        (
            await office.request.get(state.base, {
                headers: { 'X-Fictional-Hold-Colleague': '1' },
            })
        ).status(),
    ).toBe(403);
    await blocked(state);
    expect(await facts(page)).toEqual(before);
    const history = await json(office, state.base + 'history/', {});
    expect(history.items[0].office_name).toBe('Fictional original office');
    const final = await finalRegistration(state, before);
    expect((await post(page, source, {})).status()).toBe(403);
    expect(
        (
            await office.request.post(source, {
                form: { _workspace_json: '{}' },
            })
        ).status(),
    ).toBe(403);
    expect(await facts(page)).toEqual(final);
    expect(state.errors).toEqual([]);
});

test('uncertain delegation changes preserve a later revocation and genuine administrative loss retires an earlier successful source', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await setup(page),
        { office, ids } = state;
    await setupOffices(state);
    await place(state, ids.hold_office);
    const before = await facts(page);
    await manage(state, await selectedOffice(state, ids.hold_office));
    const card = office
        .getByRole('list', { name: 'Office delegates', exact: true })
        .locator('li')
        .filter({
            has: office.getByRole('heading', {
                name: 'Fictional Follow-up Colleague',
                exact: true,
            }),
        });
    await card
        .getByRole('button', { name: 'Edit delegation', exact: true })
        .click();
    await office
        .getByLabel('Delegation ends', { exact: true })
        .fill('2026-08-20');
    const writes = [];
    const savePath = `/sis/offices/${ids.hold_office}/delegates/save/`;
    await office.route(`**${savePath}`, async (route) => {
        writes.push(payload(route.request()));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        return route.abort('failed');
    });
    await b(office, 'Save office delegation').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'result is unknown',
    );
    await changeDelegate(state, ids.hold_office, ids.hold_colleague, {
        ends_on: '2026-08-09',
        active: false,
    });
    const revoked = await config(state, ids.hold_office, ids.hold_colleague);
    expect(
        (
            await office.request.get(state.base, {
                headers: { 'X-Fictional-Hold-Colleague': '1' },
            })
        ).status(),
    ).toBe(403);
    await blocked(state);
    expect(await facts(page)).toEqual(before);
    await b(office, 'Compare current configuration').click();
    await expect(
        office.getByRole('region', { name: 'Current access configuration' }),
    ).toContainText('2026-08-09');
    await expect(
        office.getByRole('region', { name: 'Your configuration proposal' }),
    ).toContainText('2026-08-20');
    expect(writes).toHaveLength(1);
    await b(office, 'Use current configuration').click();
    await expect(b(office, 'Save office delegation')).toBeDisabled();
    await office
        .getByLabel('Delegation ends', { exact: true })
        .fill('2026-08-25');
    await office.getByLabel('Enable this delegation', { exact: true }).check();
    let release, arrive;
    const waiting = new Promise((r) => {
            release = r;
        }),
        requested = new Promise((r) => {
            arrive = r;
        });
    let count = 0;
    const source = `/sis/offices/${ids.hold_office}/delegates/${ids.hold_colleague}/`;
    await office.route(`**${source}`, async (route) => {
        if (++count === 1) {
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            arrive();
            await waiting;
            return route.fulfill({ response });
        }
        await route.continue();
    });
    await b(office, 'Compare current configuration').click();
    await requested;
    await b(office, 'Resume configuration draft').click();
    await expect(b(office, 'Save office delegation')).toBeDisabled();
    await page.request.post('/fixture/initial-routing-authority/');
    await office.unroute(`**${savePath}`);
    await json(
        office,
        savePath,
        {
            user_id: ids.hold_colleague,
            starts_on: revoked.delegation.starts_on,
            ends_on: '2026-08-25',
            active: true,
            revision: Number(revoked.delegation.revision),
        },
        staff,
        403,
    );
    await b(office, 'Compare current configuration').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    release();
    await expect(
        office.getByLabel('Delegation ends', { exact: true }),
    ).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/initial-routing-authority/?restore=1');
    expect(await config(state, ids.hold_office, ids.hold_colleague)).toEqual(
        revoked,
    );
    await json(office, savePath, writes[0], staff, 409);
    expect(await facts(page)).toEqual(before);
    await finalRegistration(state, before);
    expect(state.errors).toEqual([]);
});
