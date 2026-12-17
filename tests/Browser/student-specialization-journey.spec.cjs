const {
    recordAction,
    chooseAction,
} = require('./support/workspace-actions.cjs');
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
async function register(page, section, assignment = null) {
    await page.goto(`/portal/student/registration/?section=${section}`);
    await b(page, 'Review & register').click();
    if (assignment)
        await page
            .getByRole('dialog')
            .getByLabel('Program pursuit for this registration', {
                exact: true,
            })
            .selectOption(assignment);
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
    const ids = await start(page, '?hiatus=1&specialization_recovery=1'),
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

const raw = '  Fictional protected selection reason. <img src=x>\n';
async function prepare(page) {
    const state = await setup(page),
        { office, ids } = state;
    const programs = await json(
        office,
        `/sis/students/${ids.student}/programs/`,
        {},
    );
    state.assignment = programs.items.find((row) => row.is_primary).id;
    const catalog = `/sis/students/${ids.student}/programs/${state.assignment}/catalog/`,
        source = await json(office, catalog, {});
    const plan = await json(office, catalog + 'review/', {
        catalog_id: ids.specialization_catalog,
        version: source.version,
        note: 'Fictional separately approved curriculum.',
    });
    await json(office, catalog + 'commit/', {
        catalog_id: ids.specialization_catalog,
        version: plan.version,
        note: 'Fictional separately approved curriculum.',
        operation_id: plan.operation_id,
        review_token: plan.review_token,
    });
    state.base = `/sis/students/${ids.student}/programs/${state.assignment}/specializations/`;
    return state;
}
async function decide(state, specialization_ids) {
    const source = await json(state.office, state.base),
        plan = await json(state.office, state.base + 'review/', {
            revision: source.revision,
            specialization_ids,
            reason: 'Fictional separate selection decision.',
        });
    const command = { review_token: plan.review_token };
    return {
        command,
        receipt: await json(state.office, state.base + 'commit/', command),
    };
}
async function open(state) {
    await student(state);
    await recordAction(state.office, 'Specializations');
    await expect(
        state.office.getByLabel('Reason for this selection change', {
            exact: true,
        }),
    ).toBeVisible();
}
function stable(value) {
    const { events, history_digest, ...rest } = value;
    return rest;
}
test('original specialization proof survives later empty removal and billed enrollment with separate accepted and current results', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await prepare(page),
        { office, ids, base } = state,
        before = await facts(page),
        record = await json(office, `/sis/students/${ids.student}/record/`);
    expect(before).toMatchObject({
        persons: 2,
        students: 1,
        credits: 1,
        balance_minor: 10000,
    });
    await open(state);
    await office
        .locator('#student-specialization-' + ids.specialization_a)
        .check();
    await office
        .getByLabel('Reason for this selection change', { exact: true })
        .fill(raw);
    await b(office, 'Review specialization selection').click();
    await b(office, 'Revise selection').click();
    await expect(
        office.getByLabel('Reason for this selection change', { exact: true }),
    ).toHaveValue(raw);
    await b(office, 'Refresh specialization source').click();
    await b(office, 'Review specialization selection').click();
    const commands = [];
    await office.route(`**${base}commit/`, async (route) => {
        commands.push(payload(route.request()));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (commands.length === 1) return route.abort('failed');
        await route.fulfill({ response });
    });
    await b(office, 'Confirm specialization selection').click();
    await expect(b(office, 'Retry original request')).toBeVisible();
    await expect(b(office, 'Revise selection')).toBeDisabled();
    expect(stable(await facts(page))).toEqual(stable(before));
    await decide(state, []);
    await register(page, ids.next_section);
    const later = await facts(page);
    expect(later).toMatchObject({
        persons: 2,
        students: 1,
        credits: 2,
        balance_minor: 17500,
        credit_id: before.credit_id,
        enrollment_id: before.enrollment_id,
    });
    let fail = true;
    await office.route(`**${base}`, async (route) => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (fail) {
            fail = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional unavailable current choices.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Retry original request').click();
    await expect(
        office.getByRole('region', {
            name: 'Accepted specialization selection',
        }),
    ).toContainText('Fictional ART');
    await expect(office.locator('#drawer-body')).toContainText(
        'The specialization source could not be read.',
    );
    await b(office, 'Retry specialization source').click();
    await expect(
        office.getByRole('region', {
            name: 'Current specialization selection',
        }),
    ).toContainText('No specializations selected.');
    expect(commands[0]).toEqual(commands[1]);
    expect(commands).toHaveLength(2);
    expect(await facts(page)).toEqual(later);
    const original = await json(office, base + 'commit/', commands[0]);
    expect(original).toMatchObject({
        student_id: ids.student,
        person_id: ids.person,
        assignment_id: state.assignment,
        first_version: 1,
        last_version: 1,
    });
    expect(await facts(page)).toEqual(later);
    expect(
        await json(
            page,
            '/portal/api/register/',
            state.registration.command,
            {},
        ),
    ).toEqual(state.registration.receipt);
    expect(await facts(page)).toEqual(later);
    const current = await json(office, `/sis/students/${ids.student}/record/`);
    expect(current).toMatchObject({
        id: ids.student,
        person_id: ids.person,
        primary_program: record.primary_program,
        entry_term: record.entry_term,
        active: true,
    });
    const history = await json(office, base + 'history/', {});
    expect(
        history.items.map((row) => row.selection.specializations.length),
    ).toEqual([1, 0]);
    expect(JSON.stringify(history)).not.toContain('protected selection reason');
    expect((await page.request.get(base)).status()).toBe(403);
    expect((await post(page, base + 'commit/', commands[0])).status()).toBe(
        403,
    );
    expect(
        (
            await office.request.post(base + 'commit/', {
                form: { _workspace_json: JSON.stringify(commands[0]) },
            })
        ).status(),
    ).toBe(403);
    expect(state.errors).toEqual([]);
});
test('frozen specialization history and retained drafts reject actual assignment-duty loss and retire a held source after read-duty loss', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await prepare(page),
        { office, ids, base } = state;
    let original;
    for (let n = 0; n < 12; n++)
        original = await decide(state, n % 2 ? [] : [ids.specialization_a]);
    const before = await facts(page);
    await open(state);
    await office
        .locator('#student-specialization-' + ids.specialization_b)
        .check();
    await office
        .getByLabel('Reason for this selection change', { exact: true })
        .fill(raw);
    await b(office, 'Specialization history').click();
    await expect(b(office, 'Next specialization history page')).toBeEnabled();
    const reads = [],
        pages = [];
    let fail = true;
    await office.route(`**${base}history/`, async (route) => {
        const command = payload(route.request());
        reads.push(command);
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (command.cursor && fail) {
            fail = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional unavailable history.' },
            });
        }
        pages.push(await response.json());
        await route.fulfill({ response });
    });
    await b(office, 'Next specialization history page').click();
    await b(office, 'Retry specialization history page').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'Decisions on this page: 2.',
    );
    expect(reads[0]).toEqual(reads[1]);
    await decide(state, [ids.specialization_a]);
    const later = await facts(page);
    await b(office, 'Refresh specialization history page').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'Decisions on this page: 2.',
    );
    expect(pages.map(({ version, through_version }) => [version, through_version])).toEqual([
        [12, 12],
        [13, 12],
    ]);
    expect(pages.map(({ items }) => items.map(({ version }) => version))).toEqual([
        [11, 12],
        [11, 12],
    ]);
    await b(office, 'Back to specializations').click();
    await expect(
        office.getByLabel('Reason for this selection change', { exact: true }),
    ).toHaveValue(raw);
    await b(office, 'Refresh specialization source').click();
    await b(office, 'Review specialization selection').click();
    await office.request.post('/fixture/specialization-authority/');
    await b(office, 'Confirm specialization selection').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    expect(
        (
            await post(office, base + 'commit/', original.command, staff)
        ).status(),
    ).toBe(403);
    expect(await facts(page)).toEqual(later);
    await office.request.post('/fixture/specialization-authority/?restore=1');
    await office.unroute(`**${base}history/`);
    await open(state);
    let release,
        arrive,
        once = true;
    const held = new Promise((resolve) => {
            release = resolve;
        }),
        requested = new Promise((resolve) => {
            arrive = resolve;
        });
    await office.route(`**${base}`, async (route) => {
        if (!once) return route.continue();
        once = false;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        arrive();
        await held;
        await route.fulfill({ response });
    });
    await b(office, 'Refresh specialization source').click();
    await requested;
    await b(office, 'Resume selection draft').click();
    await office.request.post('/fixture/specialization-authority/?read=1');
    await b(office, 'Refresh specialization source').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    const completed = office.waitForResponse(
        (response) =>
            new URL(response.url()).pathname === base &&
            response.status() === 200,
    );
    release();
    await completed;
    await office.unroute(`**${base}`);
    await expect(
        office.getByLabel('Reason for this selection change', { exact: true }),
    ).toHaveCount(0);
    expect((await post(office, base + 'history/', {}, staff)).status()).toBe(
        403,
    );
    expect(stable(later)).toEqual(stable(before));
    expect(await facts(page)).toEqual(later);
    expect(state.errors).toEqual([]);
});
