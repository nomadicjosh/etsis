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
    await office.goto('/admin/workspace/holds/');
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
async function place(state, code, severity = 0) {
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
        note: 'Fictional private list evidence.',
    };
    return (await json(state.office, '/sis/restrictions/', command, staff, 201))
        .id;
}
async function queue(state) {
    await state.office.goto('/admin/workspace/holds/');
    await expect(b(state.office, 'Refresh hold page')).toBeEnabled();
}
const officeTable = (p) =>
    p.getByRole('table', { name: 'Office hold worklist', exact: true });
const studentTable = (p) =>
    p.getByRole('table', { name: 'Student restrictions', exact: true });
async function criteria(page, assignment = 'all', due = false) {
    await page
        .getByRole('searchbox', { name: 'Find office holds' })
        .fill('  Fictional  ');
    await page
        .getByRole('combobox', { name: 'Assignment filter' })
        .selectOption(assignment);
    await page
        .getByLabel('Due today or earlier', { exact: true })
        .setChecked(due);
    await b(page, 'Find holds').click();
    await expect(b(page, 'Refresh hold page')).toBeEnabled();
}
async function denied(page, student = false) {
    await expect(
        page.locator(student ? '#drawer-body' : '#hold-queue'),
    ).toContainText(
        student
            ? 'Private student details have been cleared'
            : 'Private office hold results and filters have been cleared',
    );
    await expect(student ? studentTable(page) : officeTable(page)).toHaveCount(
        0,
    );
}

test('real 51-hold office and student pages recover exact continuations and return positions before separate clearance and billed registration', async ({
    page,
}) => {
    test.setTimeout(240000);
    const state = await setup(page),
        { office, ids, registration } = state;
    state.hold = await place(state, 'FICTIONAL.LIST', 99);
    state.base = `/sis/restrictions/${state.hold}/`;
    for (let i = 0; i < 50; i++)
        await place(state, `FIC.LIST.${String(i).padStart(2, '0')}`);
    const before = await facts(page);
    expect(before).toMatchObject({
        persons: 4,
        students: 1,
        credits: 1,
        balance_minor: 10000,
    });
    await queue(state);
    await expect(officeTable(office).locator('tbody tr')).toHaveCount(50);
    await criteria(office, 'unassigned');
    const requests = [];
    let fail = true;
    await office.route('**/sis/restrictions/queue/', async (route) => {
        const data = payload(route.request());
        requests.push(data);
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (data.after && fail) {
            fail = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional unavailable office continuation.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Next hold page').click();
    await expect(officeTable(office).locator('tbody tr')).toHaveCount(50);
    await expect(office.locator('#hold-queue')).toContainText(
        'The accepted page remains displayed',
    );
    await b(office, 'Retry hold page').click();
    await expect(officeTable(office).locator('tbody tr')).toHaveCount(1);
    expect(requests[0]).toEqual(requests[1]);
    expect(requests[1]).toMatchObject({
        search: 'Fictional',
        assignment: 'unassigned',
        due: false,
    });
    await b(office, 'Review hold').click();
    await expect(office.locator('#drawer-title')).toHaveText('FICTIONAL.LIST');
    await b(office, 'Back to holds').click();
    await expect(officeTable(office).locator('tbody tr')).toHaveCount(1);
    await expect(b(office, 'Review hold')).toBeFocused();
    expect(requests.at(-1)).toEqual(requests[1]);
    expect(await facts(page)).toEqual(before);
    await b(office, 'Review hold').click();
    const work = await json(office, state.base + 'follow-up/');
    await json(office, state.base + 'follow-up/save/', {
        office_id: work.office_id,
        work_revision: Number(work.work_revision),
        assigned_user_id: work.self_user_id,
        follow_up_on: '2026-08-10',
    });
    const afterWork = await facts(page);
    await b(office, 'Back to holds').click();
    await expect(officeTable(office)).toHaveCount(0);
    await expect(office.locator('#hold-queue')).toContainText(
        'The selected hold is not on this page under current filters and access',
    );
    expect(await facts(page)).toEqual(afterWork);
    await criteria(office, 'mine', true);
    await expect(officeTable(office).locator('tbody tr')).toHaveCount(1);
    await expect(officeTable(office)).toContainText('FICTIONAL.LIST');
    await student(state);
    await expect(studentTable(office).locator('tbody tr')).toHaveCount(50);
    let failStudent = true;
    const studentReads = [];
    await office.route(
        `**/sis/persons/${ids.person}/restrictions/`,
        async (route) => {
            const data = payload(route.request());
            studentReads.push(data);
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            if (data.after && failStudent) {
                failStudent = false;
                return route.fulfill({
                    status: 503,
                    json: {
                        error: 'Fictional unavailable student continuation.',
                    },
                });
            }
            await route.fulfill({ response });
        },
    );
    await b(office, 'Next restriction page').click();
    await expect(studentTable(office).locator('tbody tr')).toHaveCount(50);
    await b(office, 'Retry restriction page').click();
    await expect(studentTable(office).locator('tbody tr')).toHaveCount(1);
    expect(studentReads[0]).toEqual(studentReads[1]);
    await b(office, 'Review restriction').click();
    await b(office, 'Back to student').click();
    await expect(studentTable(office).locator('tbody tr')).toHaveCount(1);
    await expect(b(office, 'Review restriction')).toBeFocused();
    expect(studentReads.at(-1)).toEqual(studentReads[1]);
    expect(await facts(page)).toEqual(afterWork);
    await endApi(
        state,
        '2026-08-09',
        'Fictional separate clearance following list-only recovery.',
    );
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
    expect((await post(page, '/sis/restrictions/queue/', {})).status()).toBe(
        403,
    );
    expect(
        (
            await post(page, `/sis/persons/${ids.person}/restrictions/`, {})
        ).status(),
    ).toBe(403);
    expect(
        (
            await office.request.post('/sis/restrictions/queue/', {
                form: { _workspace_json: '{}' },
            })
        ).status(),
    ).toBe(403);
    expect(state.errors).toEqual([]);
});

test('genuine hold-duty loss clears a student parent and superseded office results without older successful pages restoring either context', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await setup(page),
        { office, ids, registration } = state;
    state.hold = await place(state, 'FICTIONAL.LIST', 99);
    state.base = `/sis/restrictions/${state.hold}/`;
    const before = await facts(page);
    await student(state);
    await expect(studentTable(office).locator('tbody tr')).toHaveCount(1);
    let release, arrive;
    let waiting = new Promise((r) => {
            release = r;
        }),
        requested = new Promise((r) => {
            arrive = r;
        }),
        count = 0;
    await office.route(
        `**/sis/persons/${ids.person}/restrictions/`,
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
    await b(office, 'Refresh restriction page').click();
    await requested;
    await page.request.post('/fixture/hold-follow-up-authority/');
    // Reopen through the existing directory so server duty loss is checked independently of cached controls.
    await office.locator('#record-drawer [data-bs-dismiss="offcanvas"]').click();
    await expect(office.locator('#record-drawer')).not.toHaveClass(/show/);
    await b(office, 'Fictional Browser Student').click();
    await denied(office, true);
    await expect(office.locator('#record-drawer')).not.toContainText(
        'Fictional Browser Student',
    );
    release();
    await expect(studentTable(office)).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/hold-follow-up-authority/?restore=1');
    await office.unroute(`**/sis/persons/${ids.person}/restrictions/`);
    await queue(state);
    await expect(officeTable(office).locator('tbody tr')).toHaveCount(1);
    waiting = new Promise((r) => {
        release = r;
    });
    requested = new Promise((r) => {
        arrive = r;
    });
    count = 0;
    await office.route('**/sis/restrictions/queue/', async (route) => {
        if (++count === 1) {
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            arrive();
            await waiting;
            return route.fulfill({ response });
        }
        await route.continue();
    });
    await b(office, 'Refresh hold page').click();
    await requested;
    await page.request.post('/fixture/hold-follow-up-authority/');
    await office
        .getByRole('searchbox', { name: 'Find office holds' })
        .fill('Fictional');
    await b(office, 'Find holds').click();
    await denied(office);
    release();
    await expect(officeTable(office)).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/hold-follow-up-authority/?restore=1');
    await office.unroute('**/sis/restrictions/queue/');
    await queue(state);
    await expect(officeTable(office).locator('tbody tr')).toHaveCount(1);
    await expect(
        office.getByRole('searchbox', { name: 'Find office holds' }),
    ).toHaveValue('');
    await endApi(
        state,
        '2026-08-09',
        'Fictional independently authorized clearance after restored list access.',
    );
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
    expect(state.errors).toEqual([]);
});

test('office holds load just the selected directory notice and retain the worklist return through history', async ({ page }) => {
    test.setTimeout(150000);
    const state = await setup(page);
    const { office, ids } = state;
    await place(state, 'FICTIONAL.PRIVACY');
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const before = await facts(page);
    const reads = [];
    office.on('request', r => {
        const path = new URL(r.url()).pathname;
        if (path.endsWith('/directory-privacy/')) reads.push(path);
    });
    await queue(state);
    const row = officeTable(office).getByRole('row').filter({ hasText: 'FICTIONAL.PRIVACY' });
    const check = row.getByRole('button', { name: /^Check directory privacy for / });
    await expect(check).toBeVisible();
    expect(reads).toEqual([]);
    const notice = office.getByRole('region', { name: 'Student directory privacy', exact: true });
    const restricted = () => expect(notice).toContainText('FERPA directory restriction recorded');
    await check.press('Enter');
    await restricted();
    await b(office, 'Close privacy notice').press('Enter');
    await expect(check).toBeFocused();
    await check.press('Enter');
    await restricted();
    await b(office, 'Refresh hold page').click();
    await expect(notice).toHaveCount(0);
    const review = row.getByRole('button', { name: 'Review hold', exact: true });
    await review.press('Enter');
    await restricted();
    await recordAction(office, 'Review hold history');
    await restricted();
    await b(office, 'Back to restriction').click();
    await restricted();
    for (const name of ['Add staff note', 'Follow-up & assignment', 'Set or shorten end date', 'Hand off to another office']) {
        await recordAction(office, name);
        await expect(b(office, 'Back to restriction')).toBeVisible();
        await restricted();
        await b(office, 'Back to restriction').click();
        await expect(b(office, 'Back to holds')).toBeVisible();
        await restricted();
    }
    await b(office, 'Back to holds').click();
    await expect(review).toBeFocused();
    await expect(notice).toHaveCount(0);
    expect(reads).toEqual(Array(13).fill('/sis/students/' + ids.student + '/directory-privacy/'));
    expect(await facts(page)).toEqual(before);
    expect(state.errors).toEqual([]);
});
