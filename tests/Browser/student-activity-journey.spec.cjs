const { recordAction } = require('./support/workspace-actions.cjs');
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
    const ids = await start(page, '?hiatus=1'),
        registration = await register(page, ids.section),
        office = await page.context().newPage();
    office.on('pageerror', (error) => errors.push(error.message));
    await office.setExtraHTTPHeaders(staff);
    await office.goto('/admin/workspace/students/');
    return {
        page,
        office,
        ids,
        errors,
        registration,
        before: await facts(page),
    };
}

const input = (p, n) => p.getByLabel(n, { exact: true });
const raw = '  Fictional protected activity reason. <img src=x>\n';
async function open(state) {
    await student(state);
    await recordAction(state.office, 'Change student activity');
    await expect(input(state.office, 'Reason for this decision')).toBeVisible();
}
async function decide(state, active, on = '2026-08-10') {
    const current = await json(
        state.office,
        `/sis/students/${state.ids.student}/record/`,
    );
    const review = await json(
        state.office,
        `/sis/students/${state.ids.student}/activity/review/`,
        {
            active,
            effective_on: on,
            reason: 'Fictional separately authorized activity decision.',
            revision: current.revision,
        },
    );
    const command = { review_token: review.review_token };
    return {
        command,
        receipt: await json(
            state.office,
            `/sis/students/${state.ids.student}/activity/commit/`,
            command,
        ),
    };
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
        'Fictional protected activity reason.',
    );
}
function unchangedStudentWork(value) {
    const { events, history_digest, student_active, ...rest } = value;
    return rest;
}

test('uncertain activity deactivation recovers its original proof after later reactivation and billed registration without changing either outcome', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await setup(page),
        { office, ids, registration, before } = state;
    const base = `/sis/students/${ids.student}/activity/`;
    expect(before).toMatchObject({
        persons: 2,
        students: 1,
        credits: 1,
        balance_minor: 10000,
    });
    await open(state);
    await input(office, 'Active student record').uncheck();
    await input(office, 'Reason for this decision').fill(raw);
    await b(office, 'Review activity decision').click();
    await b(office, 'Revise decision').click();
    await expect(input(office, 'Reason for this decision')).toHaveValue(raw);
    await b(office, 'Refresh student activity source').click();
    await b(office, 'Review activity decision').click();
    const writes = [];
    await office.route(`**${base}commit/`, async (route) => {
        writes.push(payload(route.request()));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (writes.length === 1) return route.abort('failed');
        await route.fulfill({ response });
    });
    await b(office, 'Confirm activity decision').click();
    await expect(b(office, 'Retry original request')).toBeVisible();
    const inactive = await facts(page);
    expect(unchangedStudentWork(inactive)).toEqual(
        unchangedStudentWork(before),
    );
    expect(
        (await json(office, `/sis/students/${ids.student}/record/`)).active,
    ).toBe(false);
    await blocked(state);
    expect(await facts(page)).toEqual(inactive);
    await decide(state, true);
    await register(page, ids.next_section);
    const final = await facts(page);
    expect(final).toMatchObject({
        persons: 2,
        students: 1,
        credits: 2,
        enrollment_id: before.enrollment_id,
        credit_id: before.credit_id,
        balance_minor: 17500,
    });
    await b(office, 'Retry original request').click();
    await expect(
        office.getByRole('region', { name: 'Accepted activity decision' }),
    ).toContainText('Inactive');
    await expect(
        office.getByRole('region', { name: 'Current student activity' }),
    ).toContainText('Active');
    expect(writes[0]).toEqual(writes[1]);
    expect(await facts(page)).toEqual(final);
    await json(office, base + 'commit/', writes[0]);
    expect(await facts(page)).toEqual(final);
    expect(
        await json(page, '/portal/api/register/', registration.command, {}),
    ).toEqual(registration.receipt);
    expect(await facts(page)).toEqual(final);
    const history = await json(office, base + 'history/', {});
    expect(history.items.map((row) => row.active)).toEqual([true, false, true]);
    expect(JSON.stringify(history)).not.toContain('protected activity reason');
    expect(history.student_id).toBe(ids.student);
    expect(history.person_id).toBe(ids.person);
    expect((await post(page, base + 'history/', {})).status()).toBe(403);
    expect((await post(page, base + 'commit/', writes[0])).status()).toBe(403);
    expect(
        (
            await office.request.post(base + 'commit/', {
                form: { _workspace_json: JSON.stringify(writes[0]) },
            })
        ).status(),
    ).toBe(403);
    expect(state.errors).toEqual([]);
});

test('backdated activity, frozen history continuations and real registration-duty loss preserve student work and later current activation', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await setup(page),
        { office, ids, registration, before } = state,
        base = `/sis/students/${ids.student}/activity/`;
    for (let i = 0; i < 12; i++) await decide(state, i % 2 !== 0);
    await open(state);
    await input(office, 'Active student record').uncheck();
    await input(office, 'Effective date').fill('2026-08-01');
    await input(office, 'Reason for this decision').fill(raw);
    await b(office, 'Review activity decision').click();
    await expect(office.locator('#drawer-body')).toContainText(
        "A later effective decision continues to control today's status",
    );
    let fail = true;
    const writes = [];
    await office.route(`**${base}commit/`, async (route) => {
        writes.push(payload(route.request()));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (fail) {
            fail = false;
            return route.fulfill({ response });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Confirm activity decision').click();
    await expect(
        office.getByRole('region', { name: 'Current student activity' }),
    ).toContainText('Active');
    const after = await facts(page);
    expect(unchangedStudentWork(after)).toEqual(unchangedStudentWork(before));
    await b(office, 'Activity history').click();
    const reads = [];
    let fault = true;
    await office.route(`**${base}history/`, async (route) => {
        const command = payload(route.request());
        reads.push(command);
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (command.cursor && fault) {
            fault = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional unavailable activity continuation.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Next activity page').click();
    await b(office, 'Retry activity page').click();
    expect(reads[0]).toEqual(reads[1]);
    await expect(
        office
            .getByRole('table', { name: 'Student activity decisions' })
            .locator('tbody tr'),
    ).toHaveCount(4);
    await decide(state, true, '2026-08-02');
    const later = await facts(page);
    await b(office, 'Refresh activity page').click();
    await expect(
        office
            .getByRole('table', { name: 'Student activity decisions' })
            .locator('tbody tr'),
    ).toHaveCount(4);
    await b(office, 'First activity page').click();
    await b(office, 'Next activity page').click();
    await expect(
        office
            .getByRole('table', { name: 'Student activity decisions' })
            .locator('tbody tr'),
    ).toHaveCount(5);
    expect(await facts(page)).toEqual(later);
    await office.unroute(`**${base}history/`);
    await b(office, 'Back to accepted activity decision').click();
    await b(office, 'Record another activity decision').click();
    await input(office, 'Active student record').uncheck();
    await input(office, 'Reason for this decision').fill(
        'Fictional retained draft after duty loss.',
    );
    let release, arrive;
    const waiting = new Promise((r) => {
            release = r;
        }),
        requested = new Promise((r) => {
            arrive = r;
        });
    let count = 0;
    await office.route(
        `**/sis/students/${ids.student}/record/`,
        async (route) => {
            if (++count === 1) {
                const response = await route.fetch();
                expect(response.status()).toBe(200);
                arrive();
                await waiting;
                return route.fulfill({ response });
            }
            await route.continue();
        },
    );
    await b(office, 'Refresh student activity source').click();
    await requested;
    await b(office, 'Resume activity draft').click();
    await page.request.post('/fixture/hiatus-authority/');
    await b(office, 'Refresh student activity source').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    release();
    await expect(input(office, 'Reason for this decision')).toHaveCount(0);
    expect(await facts(page)).toEqual(later);
    await page.request.post('/fixture/hiatus-authority/?restore=1');
    await office.unroute(`**/sis/students/${ids.student}/record/`);
    await json(office, base + 'commit/', writes[0]);
    expect(await facts(page)).toEqual(later);
    await register(page, ids.next_section);
    const final = await facts(page);
    expect(final).toMatchObject({
        persons: 2,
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
    expect(state.errors).toEqual([]);
});
