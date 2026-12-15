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
    const ids = await start(page, '?hiatus=1&degree_assignment_recovery=1'),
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
async function ready(page) {
    const state = await prepare(page);
    state.degree = `/sis/students/${state.ids.student}/programs/${state.assignment}/degree-requirements/`;
    return state;
}
async function openAssignment(state) {
    await student(state);
    await recordAction(state.office, 'Degree requirements');
    await b(state.office, 'Assign published requirements').click();
    await expect(
        state.office.getByRole('radio', {
            name: /Version 1 · Fictional degree requirements 1/,
        }),
    ).toBeVisible();
}
async function assign(state, version, started = '2026-02-01') {
    const reviewed = await json(state.office, state.degree + 'review/', {
            template_id: state.ids.degree_template,
            requirements_version_id: version,
            pursuit_started_on: started,
            reason: 'Fictional separately approved degree assignment.',
        }),
        command = { review_token: reviewed.review_token };
    return {
        command,
        receipt: await json(state.office, state.degree + 'assign/', command),
    };
}
const note = (page) =>
    page.getByLabel('Reason for requirement assignment', { exact: true });
const date = (page) =>
    page.getByLabel('Program pursuit start date', { exact: true });
async function draft(page, ordinal = 1) {
    await page
        .getByRole('radio', {
            name: new RegExp(
                `Version ${ordinal} · Fictional degree requirements ${ordinal}`,
            ),
        })
        .check();
    await date(page).fill('2026-08-01');
    await note(page).fill(raw);
}
test('accepted degree assignment recovers its original proof after genuine replacement and another billed registration', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await ready(page),
        { office, ids, degree } = state;
    await openAssignment(state);
    await draft(office);
    await b(office, 'Review requirement assignment').click();
    await expect(office.getByRole('dialog')).toContainText(
        'Fictional degree requirements 1',
    );
    await b(office, 'Change selection').click();
    await expect(note(office)).toHaveValue(raw);
    await expect(date(office)).toHaveValue('2026-08-01');
    await b(office, 'Review requirement assignment').click();
    const commands = [];
    await office.route(`**${degree}assign/`, async (route) => {
        commands.push(payload(route.request()));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (commands.length === 1) return route.abort('failed');
        await route.fulfill({ response });
    });
    await b(office, 'Assign reviewed requirements').click();
    await expect(b(office, 'Retry original request')).toBeVisible();
    await expect(b(office, 'Change selection')).toBeDisabled();
    await assign(state, ids.degree_requirements_2);
    await register(page, ids.next_section);
    const later = await facts(page);
    expect(later).toMatchObject({
        persons: 2,
        students: 1,
        credits: 2,
        balance_minor: 17500,
    });
    let fail = true;
    await office.route(`**${degree}`, async (route) => {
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
    await expect(
        office.getByRole('region', {
            name: 'Accepted degree requirement assignment',
        }),
    ).toContainText('Fictional degree requirements 1');
    await expect(office.getByRole('dialog')).toContainText(
        'retry only this read',
    );
    await b(office, 'Retry current degree assignment').click();
    const current = office.getByRole('region', {
        name: 'Current degree requirement assignment',
    });
    await expect(current).toContainText('Fictional degree requirements 2');
    await expect(current).toContainText('2026-02-01');
    expect(commands).toHaveLength(2);
    expect(commands[0]).toEqual(commands[1]);
    const original = await json(office, degree + 'assign/', commands[0]);
    expect(original).toMatchObject({
        student_id: ids.student,
        person_id: ids.person,
        assignment_id: state.assignment,
        first_version: 1,
        last_version: 1,
    });
    expect(await facts(page)).toEqual(later);
    const owner = await json(page, degree, undefined, {});
    expect(owner.selection.requirements_version_id).toBe(
        ids.degree_requirements_2,
    );
    await json(page, degree + 'assign/', commands[0], {}, 403);
    const csrf = await office.request.post(degree + 'assign/', {
        form: { _workspace_json: JSON.stringify(commands[0]) },
        headers: staff,
    });
    expect(csrf.status()).toBe(403);
    expect(
        await json(
            page,
            '/portal/api/register/',
            state.registration.command,
            {},
        ),
    ).toEqual(state.registration.receipt);
    expect(await facts(page)).toEqual(later);
    expect(state.errors).toEqual([]);
});
test('real degree publications and independent duty loss preserve a refused draft and retire held source', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await ready(page),
        { office, ids, degree } = state,
        original = await assign(state, ids.degree_requirements_1),
        before = await facts(page);
    await openAssignment(state);
    await draft(office, 2);
    const reads = [];
    let fail = true;
    await office.route(`**${degree}choices/`, async (route) => {
        reads.push(payload(route.request()));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (fail) {
            fail = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional unavailable continuation.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Next page').click();
    await b(office, 'Retry degree publication page').click();
    await expect(
        office.getByRole('radio', { name: /Version 11 ·/ }),
    ).toBeVisible();
    expect(reads[0]).toEqual(reads[1]);
    await b(office, 'Review requirement assignment').click();
    await office.request.post('/fixture/specialization-authority/');
    await b(office, 'Assign reviewed requirements').click();
    await expect(office.getByRole('dialog')).toContainText(
        'Private workflow details have been cleared',
    );
    await json(office, degree + 'assign/', original.command, staff, 403);
    expect(await facts(page)).toEqual(before);
    await office.request.post('/fixture/specialization-authority/?restore=1');
    await office.unroute(`**${degree}choices/`);
    await openAssignment(state);
    await draft(office, 2);
    let release,
        arrive,
        once = true;
    const gate = new Promise((resolve) => (release = resolve)),
        held = new Promise((resolve) => (arrive = resolve));
    await office.route(`**${degree}`, async (route) => {
        const response = await route.fetch();
        if (once) {
            once = false;
            arrive();
            await gate;
        }
        await route.fulfill({ response });
    });
    await b(office, 'Refresh degree assignment source').click();
    await held;
    await b(office, 'Resume degree assignment draft').click();
    await expect(b(office, 'Next page')).toBeEnabled();
    await office.request.post('/fixture/specialization-authority/?read=1');
    await b(office, 'Refresh degree assignment source').click();
    await expect(office.getByRole('dialog')).toContainText(
        'Private workflow details have been cleared',
    );
    const returned = office.waitForResponse(
        (response) =>
            new URL(response.url()).pathname === degree &&
            response.status() === 200,
    );
    release();
    await returned;
    await expect(note(office)).toHaveCount(0);
    await expect(office.getByRole('dialog')).not.toContainText(raw.trim());
    expect(await facts(page)).toEqual(before);
    expect(state.errors).toEqual([]);
});

test('assignment receipt survives a lost reply and replacement without another assignment', async ({ page }) => {
    test.setTimeout(180000);
    const state = await ready(page);
    const { office, ids, degree } = state;
    await openAssignment(state);
    await draft(office);
    await b(office, 'Review requirement assignment').click();
    const operation = await office.getByText('Degree assignment reference', { exact: false })
        .locator('code').textContent();
    let writes = 0;
    await office.route(`**${degree}assign/`, async route => {
        writes++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    });
    await b(office, 'Assign reviewed requirements').click();
    await expect(b(office, 'Check saved assignment')).toBeVisible();
    await assign(state, ids.degree_requirements_2);
    const after = await facts(page);
    const verify = async () => {
        const accepted = office.getByRole('region', { name: 'Accepted degree requirement assignment' });
        await expect(accepted).toContainText('Fictional degree requirements 1');
        await expect(accepted).toContainText('2026-08-01');
        await expect(accepted).toContainText(operation);
        await expect(accepted).not.toContainText(raw.trim());
        const latest = office.getByRole('region', { name: 'Current degree requirement assignment' });
        await expect(latest).toContainText('Fictional degree requirements 2');
        await expect(latest).toContainText('2026-02-01');
        expect(writes).toBe(1);
        expect(await facts(page)).toEqual(after);
    };
    await b(office, 'Check saved assignment').press('Enter');
    await verify();
    await student(state);
    await recordAction(office, 'Degree requirements');
    await office.locator('summary').filter({ hasText: 'Find an assignment receipt' }).press('Enter');
    await office.getByLabel('Degree assignment reference', { exact: true }).fill(operation.toLowerCase());
    await b(office, 'Find an assignment receipt').press('Enter');
    await verify();
    const input = { operation_id: operation };
    const saved = await json(office, degree + 'receipt/', input);
    expect(JSON.stringify(saved)).not.toMatch(/review_token|actor_id|reason|previous_decision_id/);
    await json(page, degree + 'receipt/', input, {}, 403);
    expect((await post(office, degree + 'receipt/', input, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(office.url()).not.toContain(operation);
    expect(await office.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});
