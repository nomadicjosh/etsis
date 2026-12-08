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
async function openRequirements(state) {
    await student(state);
    await recordAction(state.office, 'Degree requirements');
    await expect(
        b(state.office, 'Refresh selected requirements'),
    ).toBeVisible();
}
const decision = (page, n) =>
    page.getByRole('heading', { name: `Decision ${n}`, exact: true });
test('actual degree history retains its cutoff through later correction and billing and current source retries without writes', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await ready(page),
        { office, ids, degree } = state;
    let failSource = true;
    await office.route(`**${degree}`, async (route) => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (failSource) {
            failSource = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional private upstream source.' },
            });
        }
        await route.fulfill({ response });
    });
    await student(state);
    await recordAction(office, 'Degree requirements');
    await expect(b(office, 'Retry selected requirements')).toBeEnabled();
    await expect(office.getByRole('dialog')).not.toContainText(
        'Fictional private upstream',
    );
    await b(office, 'Retry selected requirements').click();
    await expect(b(office, 'Refresh selected requirements')).toBeVisible();
    await expect(office.getByRole('dialog')).toContainText(
        'No published requirements have been assigned',
    );
    await office.unroute(`**${degree}`);
    const first = await assign(state, ids.degree_requirements_1, '2026-08-01');
    for (let n = 2; n <= 12; n++)
        await assign(
            state,
            n % 2 ? ids.degree_requirements_1 : ids.degree_requirements_2,
            n % 2 ? '2026-08-01' : '2026-07-01',
        );
    await b(office, 'Refresh selected requirements').click();
    await expect(b(office, 'Refresh selected requirements')).toBeVisible();
    await expect(office.getByRole('dialog')).toContainText(
        'Pursuit began 2026-07-01',
    );
    await b(office, 'Assignment history').click();
    await expect(decision(office, 1)).toBeVisible();
    let fail = true;
    const reads = [];
    await office.route(`**${degree}history/`, async (route) => {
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
    await expect(b(office, 'Retry assignment history page')).toBeVisible();
    await expect(decision(office, 1)).toBeVisible();
    await assign(state, ids.degree_requirements_1, '2026-03-01');
    await register(page, ids.next_section);
    const later = await facts(page);
    expect(later).toMatchObject({
        persons: 2,
        students: 1,
        credits: 2,
        balance_minor: 17500,
    });
    await b(office, 'Retry assignment history page').click();
    await expect(decision(office, 11)).toBeVisible();
    await expect(decision(office, 12)).toBeVisible();
    await expect(decision(office, 13)).toHaveCount(0);
    expect(reads[0]).toEqual(reads[1]);
    await expect(office.getByRole('dialog')).toContainText(
        'Current verified history position: 13',
    );
    await b(office, 'Refresh assignment history page').click();
    await expect(decision(office, 13)).toHaveCount(0);
    await b(office, 'First assignment history page').click();
    await expect(decision(office, 1)).toBeVisible();
    await b(office, 'Next page').click();
    await expect(decision(office, 13)).toBeVisible();
    failSource = true;
    await office.route(`**${degree}`, async (route) => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (failSource) {
            failSource = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional unavailable returned source.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Back to selected requirements').click();
    await expect(b(office, 'Retry selected requirements')).toBeEnabled();
    await b(office, 'Retry selected requirements').click();
    await expect(b(office, 'Refresh selected requirements')).toBeVisible();
    await expect(office.getByRole('dialog')).toContainText(
        'Pursuit began 2026-03-01',
    );
    expect(await facts(page)).toEqual(later);
    expect(await json(office, degree + 'assign/', first.command)).toEqual(
        first.receipt,
    );
    expect(
        await json(
            page,
            '/portal/api/register/',
            state.registration.command,
            {},
        ),
    ).toEqual(state.registration.receipt);
    const ownerHistory = await json(page, degree + 'history/', {}, {});
    expect(ownerHistory).toMatchObject({
        student_id: ids.student,
        person_id: ids.person,
        assignment_id: state.assignment,
        version: 13,
    });
    expect(JSON.stringify(ownerHistory)).not.toContain(
        'Fictional separately approved',
    );
    for (const item of ownerHistory.items) {
        expect(item.reason).toBeUndefined();
        expect(item.actor_id).toBeUndefined();
    }
    const csrf = await office.request.post(degree + 'history/', {
        form: { _workspace_json: '{}' },
        headers: staff,
    });
    expect(csrf.status()).toBe(403);
    expect(await facts(page)).toEqual(later);
    expect(state.errors).toEqual([]);
});

test('actual reduced assignment duty keeps degree reads while revoked read duty retires a held history success', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await ready(page),
        { office, ids, degree } = state,
        original = await assign(state, ids.degree_requirements_1, '2026-08-01'),
        before = await facts(page);
    await office.request.post('/fixture/specialization-authority/');
    await openRequirements(state);
    await expect(b(office, 'Assign published requirements')).toHaveCount(0);
    await b(office, 'Assignment history').click();
    await expect(decision(office, 1)).toBeVisible();
    await b(office, 'Back to selected requirements').click();
    await expect(b(office, 'Refresh selected requirements')).toBeVisible();
    expect(await facts(page)).toEqual(before);
    await office.request.post('/fixture/specialization-authority/?restore=1');
    await openRequirements(state);
    let release, arrive;
    const gate = new Promise((resolve) => (release = resolve)),
        held = new Promise((resolve) => (arrive = resolve));
    await office.route(`**${degree}history/`, async (route) => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        arrive();
        await gate;
        await route.fulfill({ response });
    });
    await b(office, 'Assignment history').click();
    await held;
    await office.request.post('/fixture/specialization-authority/?read=1');
    await b(office, 'Back to selected requirements').click();
    await expect(office.getByRole('dialog')).toContainText(
        'Private workflow details have been cleared',
    );
    const returned = office.waitForResponse(
        (response) =>
            new URL(response.url()).pathname === degree + 'history/' &&
            response.status() === 200,
    );
    release();
    await returned;
    await expect(decision(office, 1)).toHaveCount(0);
    await expect(office.getByRole('dialog')).not.toContainText('FICTIONAL-1');
    await json(office, degree, undefined, staff, 403);
    await json(office, degree + 'history/', {}, staff, 403);
    await json(office, degree + 'assign/', original.command, staff, 403);
    const owner = await json(page, degree, undefined, {});
    expect(owner.selection.requirements_version_id).toBe(
        ids.degree_requirements_1,
    );
    expect(await facts(page)).toEqual(before);
    expect(state.errors).toEqual([]);
});
