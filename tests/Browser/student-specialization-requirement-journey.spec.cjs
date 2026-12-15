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
    const ids = await start(page, '?hiatus=1&specialization_requirements=1'),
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
async function openRequirements(state) {
    await open(state);
    await b(state.office, 'Requirements for ART').click();
    await expect(
        b(state.office, 'Choose a requirements publication'),
    ).toBeVisible();
}
async function ready(page) {
    const state = await prepare(page);
    await decide(state, [state.ids.specialization_a]);
    state.requirements =
        state.base + state.ids.specialization_a + '/requirements/';
    return state;
}
async function assign(state, version) {
    const source = await json(state.office, state.requirements),
        review = await json(state.office, state.requirements + 'review/', {
            revision: source.revision,
            template_id: state.ids.specialization_template,
            requirements_version_id: version,
            reason: 'Fictional separate requirements assignment.',
        }),
        command = { review_token: review.review_token };
    return {
        command,
        receipt: await json(
            state.office,
            state.requirements + 'commit/',
            command,
        ),
    };
}
const note = (page) =>
    page.getByLabel('Reason for assigning these requirements', { exact: true });
test('an actual accepted requirements proof survives replacement, removal and later billed enrollment', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await ready(page),
        { office, ids, requirements } = state;
    await openRequirements(state);
    await b(office, 'Choose a requirements publication').click();
    await note(office).fill(raw);
    await b(office, 'Review publication 1').click();
    const review = await office.waitForFunction(() =>
        document
            .querySelector('#drawer-body')
            ?.textContent.includes('Inspect reviewed requirements'),
    );
    await review.dispose();
    await b(office, 'Inspect reviewed requirements').click();
    const inspector = office.getByRole('dialog', {
        name: 'Requirements preview',
    });
    await expect(inspector).toContainText('Fictional ART requirements 1');
    await office.keyboard.press('Escape');
    await expect(inspector).toHaveCount(0);
    const commands = [];
    await office.route(`**${requirements}commit/`, async (route) => {
        commands.push(payload(route.request()));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (commands.length === 1) return route.abort('failed');
        await route.fulfill({ response });
    });
    await b(office, 'Confirm requirements assignment').click();
    await expect(b(office, 'Retry original request')).toBeVisible();
    await expect(b(office, 'Revise requirements assignment')).toBeDisabled();
    await assign(state, ids.specialization_requirements_2);
    await decide(state, []);
    await register(page, ids.next_section);
    const later = await facts(page);
    expect(later).toMatchObject({
        persons: 2,
        students: 1,
        credits: 2,
        balance_minor: 17500,
    });
    let fail = true;
    await office.route(`**${requirements}`, async (route) => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (fail) {
            fail = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional private upstream source.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Retry original request').click();
    const accepted = office.getByRole('region', {
        name: 'Accepted requirements assignment',
    });
    await expect(accepted).toContainText('Fictional ART requirements 1');
    await expect(office.locator('#drawer-body')).toContainText(
        'The requirements source could not be read.',
    );
    await b(office, 'Retry requirements source').click();
    await expect(
        office.getByRole('region', { name: 'Current requirements assignment' }),
    ).toContainText('No requirements publication');
    expect(commands).toHaveLength(2);
    expect(commands[0]).toEqual(commands[1]);
    expect(await facts(page)).toEqual(later);
    const original = await json(office, requirements + 'commit/', commands[0]);
    expect(original).toMatchObject({
        student_id: ids.student,
        person_id: ids.person,
        assignment_id: state.assignment,
        specialization_id: ids.specialization_a,
        first_version: 2,
        last_version: 2,
    });
    expect(
        await json(
            page,
            '/portal/api/register/',
            state.registration.command,
            {},
        ),
    ).toEqual(state.registration.receipt);
    await json(page, requirements, undefined, {}, 403);
    await json(page, requirements + 'commit/', commands[0], {}, 403);
    const csrf = await office.request.post(requirements + 'commit/', {
        form: { _workspace_json: JSON.stringify(commands[0]) },
        headers: staff,
    });
    expect(csrf.status()).toBe(403);
    expect(await facts(page)).toEqual(later);
    expect(state.errors).toEqual([]);
});

test('actual publication continuation, independent progress retry and lost duties preserve academic facts', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await ready(page),
        { office, ids, requirements } = state,
        original = await assign(state, ids.specialization_requirements_1),
        before = await facts(page);
    await openRequirements(state);
    let fail = true;
    const reads = [];
    await office.route(`**${requirements}choices/`, async (route) => {
        reads.push(payload(route.request()));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (reads.at(-1).cursor && fail) {
            fail = false;
            return route.fulfill({
                status: 503,
                json: {
                    error: 'Fictional unavailable publication continuation.',
                },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Choose a requirements publication').click();
    await note(office).fill(raw);
    await b(office, 'Next requirements page').click();
    await b(office, 'Retry requirements page').click();
    await expect(b(office, 'Review publication 11')).toBeVisible();
    expect(reads.at(-1)).toEqual(reads.at(-2));
    await b(office, 'Back to assigned requirements').click();
    let progressFail = true;
    await office.route(`**${requirements}progress/`, async (route) => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (progressFail) {
            progressFail = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional unavailable progress.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Review specialization progress').click();
    await expect(office.locator('dialog.degree-audit-studio')).toContainText(
        'Specialization progress could not be verified.',
    );
    await b(office, 'Retry specialization progress').click();
    await expect(office.locator('dialog.degree-audit-studio')).toContainText(
        'Fictional ART requirements 1',
    );
    await b(office, 'Back to specialization requirements').click();
    await b(office, 'Choose a requirements publication').click();
    await note(office).fill(raw);
    await b(office, 'Review publication 2').click();
    await office.request.post('/fixture/specialization-authority/');
    await b(office, 'Confirm requirements assignment').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    await json(office, requirements + 'commit/', original.command, staff, 403);
    expect(await facts(page)).toEqual(before);
    await office.request.post('/fixture/specialization-authority/?restore=1');
    await office.unroute(`**${requirements}choices/`);
    await office.unroute(`**${requirements}progress/`);
    await openRequirements(state);
    let release,
        arrive,
        once = true;
    const held = new Promise((resolve) => (arrive = resolve)),
        gate = new Promise((resolve) => (release = resolve));
    await office.route(`**${requirements}`, async (route) => {
        const response = await route.fetch();
        if (once) {
            once = false;
            arrive();
            await gate;
        }
        await route.fulfill({ response });
    });
    await b(office, 'Choose a requirements publication').click();
    await b(office, 'Refresh requirements source').click();
    await held;
    await b(office, 'Resume requirements draft').click();
    await expect(b(office, 'Next requirements page')).toBeEnabled();
    await office.request.post('/fixture/specialization-authority/?read=1');
    await b(office, 'Refresh requirements source').click();
    await expect(office.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    const returned = office.waitForResponse(
        (response) =>
            new URL(response.url()).pathname === requirements &&
            response.status() === 200,
    );
    release();
    await returned;
    await expect(office.locator('#drawer-body')).not.toContainText(
        'Fictional ART requirements 1',
    );
    await expect(
        office.getByLabel('Reason for assigning these requirements', {
            exact: true,
        }),
    ).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
    expect(state.errors).toEqual([]);
});

test('selection and assignment receipts survive removal and reopen independently without resubmitting', async ({ page }) => {
    test.setTimeout(180000);
    const state = await prepare(page);
    const { office, ids, base } = state;
    state.requirements = base + ids.specialization_a + '/requirements/';
    const drawer = office.locator('#drawer-body');
    let writes = 0;
    office.on('request', request => {
        if ([base, state.requirements].some(path => request.url().endsWith(path + 'commit/'))) writes++;
    });
    async function interrupted(path, confirm, accepted) {
        const operation = await drawer.getByText('Specialization decision reference', { exact: false })
            .locator('code').textContent();
        await office.route('**' + path + 'commit/', async route => {
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            await route.abort('failed');
        }, { times: 1 });
        await b(office, confirm).click();
        const check = b(office, 'Check saved specialization decision');
        await expect(check).toBeVisible();
        await expect(check).toBeEnabled();
        const observed = office.waitForResponse(response => response.url().endsWith(base + 'receipt/'));
        await check.press('Enter');
        expect((await observed).status()).toBe(200);
        await expect(office.getByRole('region', { name: accepted, exact: true })).toContainText('Fictional ART');
        return operation;
    }
    await open(state);
    await office.locator('#student-specialization-' + ids.specialization_a).check();
    await office.getByLabel('Reason for this selection change', { exact: true }).fill(raw);
    await b(office, 'Review specialization selection').click();
    const choice = await interrupted(base, 'Confirm specialization selection', 'Accepted specialization selection');
    await openRequirements(state);
    await b(office, 'Choose a requirements publication').click();
    await note(office).fill(raw);
    await b(office, 'Review publication 1').click();
    const assignment = await interrupted(state.requirements, 'Confirm requirements assignment', 'Accepted requirements assignment');
    expect(choice).not.toBe(assignment);
    await assign(state, ids.specialization_requirements_2);
    await decide(state, []);
    const after = await facts(page);
    await open(state);
    await b(office, 'Specialization history').click();
    for (const [operation, label] of [[assignment, 'Fictional ART requirements 1'], [choice, 'Fictional ART']]) {
        await drawer.locator('summary').filter({ hasText: 'Find a specialization receipt' }).press('Enter');
        await drawer.getByLabel('Specialization decision reference', { exact: true }).fill(operation.toLowerCase());
        await b(office, 'Find a specialization receipt').press('Enter');
        await expect(drawer.getByRole('heading', { name: 'Recorded specialization decision' })).toBeFocused();
        await expect(drawer).toContainText(operation);
        await expect(drawer).toContainText(label);
        await expect(drawer).not.toContainText('Fictional ART requirements 2');
        await expect(drawer).not.toContainText('Fictional protected selection reason');
        await b(office, 'Specialization history').click();
    }
    const input = { operation_id: assignment };
    await json(page, base + 'receipt/', input, {}, 403);
    const saved = await json(office, base + 'receipt/', input);
    expect(JSON.stringify(saved)).not.toMatch(/review_token|actor_id|reason/);
    expect((await post(office, base + 'receipt/', input, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(writes).toBe(2);
    expect(await facts(page)).toEqual(after);
    expect(state.errors).toEqual([]);
});
