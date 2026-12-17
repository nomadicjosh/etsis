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
    const ids = await start(page, '?hiatus=1&program_decisions=1'),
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

const raw = '  Fictional protected program reason. <img src=x>\n';
async function prepare(page) {
    const state = await setup(page),
        { office, ids } = state;
    const current = await json(office, `/sis/students/${ids.student}/record/`);
    const plan = await json(
        office,
        `/sis/students/${ids.student}/programs/assign/review/`,
        {
            program_id: ids.next_program,
            entry_term_id: ids.term,
            revision: current.revision,
            reason: 'Fictional additional pursuit recorded through HTTP.',
        },
    );
    await json(
        office,
        `/sis/students/${ids.student}/programs/assign/commit/`,
        { review_token: plan.review_token },
        staff,
        201,
    );
    const programs = await json(
        office,
        `/sis/students/${ids.student}/programs/`,
        {},
    );
    state.target = programs.items.find(
        (row) => row.program_id === ids.next_program,
    ).id;
    state.initial = programs.items.find((row) => row.is_primary).id;
    state.base = `/sis/students/${ids.student}/`;
    return state;
}
async function decide(state, primary, target, active = false) {
    const base =
        state.base +
        (primary ? 'primary-program/' : `programs/${target}/status/`);
    const source = await json(
        state.office,
        state.base +
            (primary
                ? 'primary-program/history/'
                : `programs/${target}/status/history/`),
        {},
    );
    const review = await json(
        state.office,
        base + 'review/',
        primary
            ? {
                  assignment_id: target,
                  reason: 'Fictional separately authorized primary decision.',
                  revision: source.record_revision,
              }
            : {
                  active,
                  reason: 'Fictional separately authorized status decision.',
                  revision: source.current_assignment.revision,
              },
    );
    return json(
        state.office,
        base + 'commit/',
        primary
            ? { assignment_id: target, review_token: review.review_token }
            : { review_token: review.review_token },
    );
}
function stable(value) {
    const { events, history_digest, ...rest } = value;
    return rest;
}
for (const primary of [false, true])
    test(`${primary ? 'primary selection' : 'program closure'} recovers original proof after real later decisions and registration, with frozen pages and duty loss`, async ({
        page,
    }) => {
        test.setTimeout(180000);
        const state = await prepare(page),
            { office, ids, target, initial } = state;
        const original = await facts(page),
            before = await json(office, state.base + 'record/');
        expect(original).toMatchObject({
            persons: 2,
            students: 1,
            credits: 1,
            balance_minor: 10000,
        });
        await student(state);
        await chooseAction(
            office.getByRole('article').filter({ hasText: 'OTHER' }),
            primary ? 'Make primary' : 'Close assignment',
        );
        await office
            .getByLabel('Reason for this program decision', { exact: true })
            .fill(raw);
        await b(
            office,
            primary ? 'Review primary selection' : 'Review program status',
        ).click();
        await b(office, 'Revise decision').click();
        await expect(
            office.getByLabel('Reason for this program decision', {
                exact: true,
            }),
        ).toHaveValue(raw);
        await b(office, 'Refresh program source').click();
        await b(
            office,
            primary ? 'Review primary selection' : 'Review program status',
        ).click();
        const base =
                state.base +
                (primary ? 'primary-program/' : `programs/${target}/status/`),
            commands = [];
        await office.route(`**${base}commit/`, async (route) => {
            commands.push(payload(route.request()));
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            if (commands.length === 1) return route.abort('failed');
            await route.fulfill({ response });
        });
        await b(
            office,
            primary ? 'Confirm primary selection' : 'Confirm program status',
        ).click();
        await expect(b(office, 'Retry original request')).toBeVisible();
        await expect(b(office, 'Revise decision')).toBeDisabled();
        expect(stable(await facts(page))).toEqual(stable(original));
        if (primary) {
            await decide(state, true, initial);
            await decide(state, false, target);
        } else await decide(state, false, target, true);
        await register(page, ids.next_section, initial);
        const later = await facts(page);
        expect(later).toMatchObject({
            persons: 2,
            students: 1,
            credits: 2,
            balance_minor: 17500,
            credit_id: original.credit_id,
            enrollment_id: original.enrollment_id,
        });
        let failSource = true;
        const sourcePattern = `**${state.base}programs/${target}/status/history/`;
        await office.route(sourcePattern, async (route) => {
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            if (failSource) {
                failSource = false;
                return route.fulfill({
                    status: 503,
                    json: { error: 'Fictional unavailable current source.' },
                });
            }
            await route.fulfill({ response });
        });
        await b(office, 'Retry original request').click();
        await expect(office.locator('#drawer-body')).toContainText(
            'Program source could not be read.',
        );
        await expect(
            office.getByRole('region', { name: 'Accepted program decision' }),
        ).toBeVisible();
        await b(office, 'Retry program source').click();
        await office.unroute(sourcePattern);

        await expect(
            office.getByRole('region', { name: 'Accepted program decision' }),
        ).toContainText(primary ? 'OTHER' : 'Closed');
        await expect(
            office.getByRole('region', { name: 'Current program decisions' }),
        ).toContainText(primary ? before.primary_program.code : 'Active');
        if (primary)
            await expect(
                office.getByRole('region', {
                    name: 'Current program decisions',
                }),
            ).toContainText('Closed');
        expect(commands).toHaveLength(2);
        expect(commands[1]).toEqual(commands[0]);
        expect(await facts(page)).toEqual(later);
        const accepted = await json(office, base + 'commit/', commands[0]);
        expect(accepted.operation_id).toBeTruthy();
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
        await office.unroute(`**${base}commit/`);
        if (primary) await decide(state, false, target, true);
        for (let i = 0; i < 12; i++)
            await decide(
                state,
                primary,
                primary ? (i % 2 ? initial : target) : target,
                !primary && i % 2 !== 0,
            );
        const full = await json(office, base + 'history/', {});
        expect(full.items).toHaveLength(10);
        expect(full.next_cursor).toBeTruthy();
        expect(JSON.stringify(full)).not.toContain('protected program reason');
        expect(full).toMatchObject({
            student_id: ids.student,
            person_id: ids.person,
        });
        await b(
            office,
            primary ? 'Primary-program history' : 'Program status history',
        ).click();
        await expect(b(office, 'Next program history page')).toBeEnabled();
        const reads = [];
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
                    json: { error: 'Fictional unavailable program page.' },
                });
            }
            await route.fulfill({ response });
        });
        await b(office, 'Next program history page').click();
        await b(office, 'Retry program history page').click();
        expect(reads[0]).toEqual(reads[1]);
        await expect(
            office
                .getByRole('table', {
                    name: primary
                        ? 'Primary-program history'
                        : 'Program status history',
                    exact: true,
                })
                .locator('tbody tr'),
        ).toHaveCount(full.version - 10);
        await decide(state, primary, target, false);
        const final = await facts(page);
        await b(office, 'Refresh program history page').click();
        await expect(
            office
                .getByRole('table', {
                    name: primary
                        ? 'Primary-program history'
                        : 'Program status history',
                    exact: true,
                })
                .locator('tbody tr'),
        ).toHaveCount(full.version - 10);
        await b(office, 'Back to accepted program decision').click();
        await expect(
            office.getByRole('region', { name: 'Current program decisions' }),
        ).toContainText(primary ? 'OTHER' : 'Closed');
        expect(await facts(page)).toEqual(final);
        const current = await json(office, state.base + 'record/');
        expect(current).toMatchObject({
            id: ids.student,
            person_id: ids.person,
            entry_term: before.entry_term,
            active: true,
        });
        expect((await post(page, base + 'history/', {})).status()).toBe(403);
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
        await office.unroute(`**${base}history/`);
        await office.request.post('/fixture/hiatus-authority/');
        await b(
            office,
            primary ? 'Primary-program history' : 'Program status history',
        ).click();
        await expect(office.locator('#drawer-body')).toContainText(
            'Private workflow details have been cleared',
        );
        await expect(office.locator('#drawer-body')).not.toContainText(
            'Fictional additional program',
        );
        expect(
            (await post(office, base + 'commit/', commands[0], staff)).status(),
        ).toBe(403);
        expect(await facts(page)).toEqual(final);
        expect(state.errors).toEqual([]);
    });

for (const primary of [false, true]) test(`recover a ${primary ? 'primary selection' : 'program closure'} by reference after a later change and tab closure`, async ({ page }) => {
    test.setTimeout(180000);
    const state = await prepare(page), { office, initial, target } = state;
    const root = office.locator('#drawer-body');
    const base = state.base + (primary ? 'primary-program/' : `programs/${target}/status/`);
    await student(state);
    await chooseAction(office.getByRole('article').filter({ hasText: 'OTHER' }), primary ? 'Make primary' : 'Close assignment');
    await office.getByLabel('Reason for this program decision', { exact: true }).fill(raw);
    await b(office, primary ? 'Review primary selection' : 'Review program status').click();
    const operation = await root.locator('code').last().textContent(), data = { operation_id: operation };
    expect(await json(office, base + 'receipt/', data)).toEqual({ receipt: null });
    let writes = 0;
    await office.route('**' + base + 'commit/', async route => {
        writes++;
        expect((await route.fetch()).status()).toBe(200);
        await route.abort('failed');
    });
    await b(office, primary ? 'Confirm primary selection' : 'Confirm program status').press('Enter');
    const check = b(office, 'Check saved program decision');
    await expect(check).toBeVisible();
    if (primary) {
        await decide(state, true, initial);
        await decide(state, false, target);
    } else await decide(state, false, target, true);
    const after = await facts(page);
    await office.route('**' + base + 'receipt/', route => route.abort('failed'), { times: 1 });
    await check.press('Enter');
    await expect(root.getByText(/program decision could not be confirmed/)).toBeFocused();
    await check.press('Enter');
    const saved = office.getByRole('region', { name: 'Accepted program decision' });
    await expect(saved).toContainText(operation);
    await expect(saved).toContainText(primary ? 'OTHER' : 'Closed');
    await expect(office.getByRole('region', { name: 'Current program decisions' })).toBeVisible();
    const { receipt } = await json(office, base + 'receipt/', data);
    expect(receipt.operation_id).toBe(operation);
    expect(receipt).not.toHaveProperty('reason');
    await json(page, base + 'receipt/', data, {}, 403);
    await json(office, base + 'receipt/', data, { ...staff, 'X-CSRF-Token': '' }, 403);
    await student(state);
    if (primary) await recordAction(office, 'Primary-program history');
    else await chooseAction(office.getByRole('article').filter({ hasText: 'OTHER' }), 'Program status history');
    await root.locator('summary').filter({ hasText: 'Find program decision receipt' }).click();
    const input = root.getByLabel('Program decision reference');
    await input.fill(operation.toLowerCase());
    await input.press('Enter');
    await expect(saved).toContainText(operation);
    await expect(saved).toContainText(primary ? 'OTHER' : 'Closed');
    const compare = b(office, 'Compare current program decision');
    await office.route('**' + base + 'history/', route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await compare.press('Enter');
    await expect(root.getByText('The current program decision could not be read. Try the same comparison again.')).toBeVisible();
    await expect(saved).toContainText(operation);
    const compared = office.waitForResponse('**' + base + 'history/');
    await compare.press('Enter');
    const current = await (await compared).json();
    expect(primary ? current.current_selection.assignment_id : current.current_assignment.status).toBe(primary ? initial : 'active');
    const currentHeading = root.getByRole('heading', { name: primary ? 'Current primary program' : 'Current pursuit status', exact: true });
    await expect(currentHeading).toBeFocused();
    await expect(currentHeading.locator('..')).toContainText(primary ? current.current_selection.program_code : 'Active');
    await b(office, primary ? 'Primary-program history' : 'Program status history').click();
    await office.request.post('/fixture/hiatus-authority/');
    await json(office, base + 'receipt/', data, staff, 403);
    await office.request.post('/fixture/hiatus-authority/?restore=1');
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(after);
    expect(state.errors).toEqual([]);
});
