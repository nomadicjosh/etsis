const {
    recordAction,
    revealRecordAction,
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
    const ids = await start(page, '?hiatus=1&cohort_recovery=1'),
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

const raw = '  Fictional protected cohort reason. <img src=x>\n';
async function prepare(page) {
    const state = await setup(page),
        programs = await json(
            state.office,
            `/sis/students/${state.ids.student}/programs/`,
            {},
        );
    state.assignment = programs.items.find((row) => row.is_primary).id;
    state.base = `/sis/students/${state.ids.student}/programs/${state.assignment}/catalog/`;
    state.a = (
        await json(state.office, state.base + 'choices/', {})
    ).items.find((row) => row.catalog_id === state.ids.cohort_a);
    return state;
}
async function decide(state, catalog) {
    const source = await json(state.office, state.base, {});
    const plan = await json(state.office, state.base + 'review/', {
        catalog_id: catalog,
        version: source.version,
        note: 'Fictional separate approved cohort change.',
    });
    const command = {
        catalog_id: catalog,
        version: plan.version,
        note: 'Fictional separate approved cohort change.',
        operation_id: plan.operation_id,
        review_token: plan.review_token,
    };
    return {
        command,
        receipt: await json(state.office, state.base + 'commit/', command),
    };
}
async function open(state) {
    await student(state);
    await recordAction(state.office, 'Matriculation cohort');
    await expect(b(state.office, 'Review cohort change')).toBeVisible();
}
function stable(value) {
    const { events, history_digest, ...rest } = value;
    return rest;
}
test('lost cohort confirmation and unavailable accepted-source read retain later genuine cohort and billed enrollment', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await prepare(page),
        { office, ids, base } = state;
    const before = await facts(page),
        record = await json(office, `/sis/students/${ids.student}/record/`);
    expect(before).toMatchObject({
        persons: 2,
        students: 1,
        credits: 1,
        balance_minor: 10000,
    });
    await open(state);
    await b(office, 'Review cohort change').click();
    await office.locator('#cohort-' + ids.cohort_a).check();
    await office
        .getByLabel('Reason for cohort change', { exact: true })
        .fill(raw);
    await b(office, 'Review change').click();
    await b(office, 'Revise change').click();
    await expect(
        office.getByLabel('Reason for cohort change', { exact: true }),
    ).toHaveValue(raw);
    await b(office, 'Refresh cohort').click();
    await b(office, 'Review change').click();
    const commands = [];
    await office.route(`**${base}commit/`, async (route) => {
        commands.push(payload(route.request()));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (commands.length === 1) return route.abort('failed');
        await route.fulfill({ response });
    });
    await b(office, 'Confirm change').click();
    await expect(b(office, 'Retry original request')).toBeVisible();
    await expect(b(office, 'Revise change')).toBeDisabled();
    expect(stable(await facts(page))).toEqual(stable(before));
    await decide(state, ids.cohort_b);
    await register(page, ids.next_section);
    const final = await facts(page);
    expect(final).toMatchObject({
        persons: 2,
        students: 1,
        credits: 2,
        balance_minor: 17500,
        enrollment_id: before.enrollment_id,
        credit_id: before.credit_id,
    });
    let fail = true;
    await office.route(`**${base}`, async (route) => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (fail) {
            fail = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional unavailable cohort source.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Retry original request').click();
    await expect(
        office.getByRole('region', { name: 'Accepted cohort decision' }),
    ).toContainText(state.a.year_code);
    await expect(office.locator('#drawer-body')).toContainText(
        'The cohort source could not be read.',
    );
    await b(office, 'Retry cohort source').click();
    await expect(
        office.getByRole('region', { name: 'Current matriculation cohort' }),
    ).toContainText('2032-2033');
    expect(commands).toHaveLength(2);
    expect(commands[1]).toEqual(commands[0]);
    expect(await facts(page)).toEqual(final);
    const receipt = await json(office, base + 'commit/', commands[0]);
    expect(receipt.catalog.catalog_id).toBe(ids.cohort_a);
    expect(await facts(page)).toEqual(final);
    expect(
        await json(
            page,
            '/portal/api/register/',
            state.registration.command,
            {},
        ),
    ).toEqual(state.registration.receipt);
    expect(await facts(page)).toEqual(final);
    const current = await json(office, `/sis/students/${ids.student}/record/`);
    expect(current).toMatchObject({
        id: ids.student,
        person_id: ids.person,
        entry_term: record.entry_term,
        primary_program: record.primary_program,
        active: true,
    });
    const history = await json(office, base + 'history/', {});
    expect(history.items.map((row) => row.catalog.catalog_id)).toEqual([
        ids.cohort_a,
        ids.cohort_b,
    ]);
    expect(JSON.stringify(history)).not.toContain('protected cohort reason');
    expect((await post(page, base, {})).status()).toBe(403);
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
test('frozen protected cohort pages and sparse original receipts recover independently and real duty loss retires a held private source', async ({
    page,
}) => {
    test.setTimeout(240000);
    const state = await prepare(page),
        { office, ids, base } = state;
    let original;
    for (let n = 0; n < 52; n++)
        original = await decide(state, ids[n % 2 ? 'cohort_b' : 'cohort_a']);
    const before = await facts(page),
        first = await json(office, base + 'history/', {});
    expect(first.items).toHaveLength(9);
    expect(first.next_cursor).toBeTruthy();
    expect(first.earlier_receipts).toEqual([]);
    expect(first.next_after).toBeTruthy();
    await open(state);
    await b(office, 'Cohort history').click();
    await expect(b(office, 'Next Earlier cohort receipts page')).toBeEnabled();
    const reads = [];
    let fail = 'journal';
    await office.route(`**${base}history/`, async (route) => {
        const command = payload(route.request());
        reads.push(command);
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (
            (fail === 'journal' && command.cursor) ||
            (fail === 'receipts' && command.after)
        ) {
            fail = null;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional unavailable cohort history.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Next Protected cohort decisions page').click();
    await b(office, 'Retry Protected cohort decisions page').click();
    expect(reads[0]).toEqual(reads[1]);
    fail = 'receipts';
    await b(office, 'Next Earlier cohort receipts page').click();
    await expect(b(office, 'Retry Earlier cohort receipts page')).toBeVisible();
    const retained = reads.at(-1);
    await b(office, 'Retry Earlier cohort receipts page').click();
    await expect(b(office, 'Retry Earlier cohort receipts page')).toBeHidden();
    await expect(
        b(office, 'Refresh Earlier cohort receipts page'),
    ).toBeEnabled();
    expect(reads.at(-1)).toEqual(retained);
    await expect(
        office.getByRole('region', {
            name: 'Earlier cohort receipts',
            exact: true,
        }),
    ).toContainText('No earlier receipts on this page.');
    await decide(state, ids.cohort_a);
    const later = await facts(page);
    await b(office, 'Refresh Protected cohort decisions page').click();
    expect(reads.at(-1).after).toBeUndefined();
    await expect(
        office
            .getByRole('table', { name: 'Cohort decisions', exact: true })
            .locator('tbody tr'),
    ).toHaveCount(10);
    expect(await facts(page)).toEqual(later);
    await b(office, 'Refresh Earlier cohort receipts page').click();
    await expect(
        b(office, 'Refresh Earlier cohort receipts page'),
    ).toBeEnabled();
    expect(reads.at(-1)).toEqual(retained);
    await b(office, 'Back to cohort').click();
    await expect(
        office.getByRole('region', { name: 'Current matriculation cohort' }),
    ).toContainText('2031-2032');
    await office.unroute(`**${base}history/`);
    let release, arrived;
    const held = new Promise((resolve) => {
            release = resolve;
        }),
        requested = new Promise((resolve) => {
            arrived = resolve;
        });
    let once = true;
    await office.route(`**${base}`, async (route) => {
        if (!once) return route.continue();
        once = false;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        arrived();
        await held;
        await route.fulfill({ response });
    });
    await b(office, 'Refresh cohort').click();
    await requested;
    await b(office, 'Back to student programs').click();
    const reopen = await revealRecordAction(office, 'Matriculation cohort');
    expect((await office.request.post('/fixture/hiatus-authority/')).ok()).toBeTruthy();
    await reopen.click();
    await expect(office.locator('#drawer-body')).toContainText(
        'Private workflow details have been cleared',
    );
    const released = office.waitForResponse(
        (response) =>
            new URL(response.url()).pathname === base &&
            response.status() === 200,
    );
    release();
    await released;
    await office.unroute(`**${base}`);
    await expect(office.locator('#drawer-body')).not.toContainText('2031-2032');
    expect((await post(office, base + 'history/', {}, staff)).status()).toBe(
        403,
    );
    expect(
        (
            await post(office, base + 'commit/', original.command, staff)
        ).status(),
    ).toBe(403);
    expect(await facts(page)).toEqual(later);
    expect(stable(later)).toEqual(stable(before));
    expect(state.errors).toEqual([]);
});

test('cohort receipt lookup preserves the original curriculum after a later change and tab closure', async ({ page }) => {
    test.setTimeout(180000);
    const state = await prepare(page), { office, ids, base } = state;
    const root = office.locator('#drawer-body');
    await open(state);
    await b(office, 'Review cohort change').click();
    await office.locator('#cohort-' + ids.cohort_a).check();
    await office.getByLabel('Reason for cohort change', { exact: true }).fill(raw);
    await b(office, 'Review change').click();
    const operation = await root.locator('code').last().textContent(), data = { operation_id: operation };
    expect(await json(office, base + 'receipt/', data)).toEqual({ receipt: null });
    let writes = 0;
    await office.route('**' + base + 'commit/', async route => {
        writes++;
        expect((await route.fetch()).status()).toBe(200);
        await route.abort('failed');
    });
    await b(office, 'Confirm change').press('Enter');
    const check = b(office, 'Check saved cohort decision');
    await expect(check).toBeVisible();
    await decide(state, ids.cohort_b);
    const final = await facts(page);
    await office.route('**' + base + 'receipt/', route => route.abort('failed'), { times: 1 });
    await check.press('Enter');
    await expect(root.getByText(/cohort decision could not be confirmed/)).toBeFocused();
    await check.press('Enter');
    const saved = office.getByRole('region', { name: 'Accepted cohort decision' });
    await expect(saved).toContainText(state.a.year_code);
    await expect(saved).toContainText(operation);
    await expect(office.getByRole('region', { name: 'Current matriculation cohort' })).toContainText('2032-2033');
    const { receipt } = await json(office, base + 'receipt/', data);
    expect(receipt.catalog.catalog_id).toBe(ids.cohort_a);
    for (const key of ['note', 'actor_id', 'review_revision', 'reason']) expect(receipt).not.toHaveProperty(key);
    await open(state);
    await root.locator('summary').filter({ hasText: 'Find cohort decision receipt' }).click();
    const input = root.getByLabel('Cohort decision reference');
    await input.fill(operation.toLowerCase());
    await input.press('Enter');
    await expect(saved).toContainText(operation);
    await expect(saved).toContainText(state.a.year_code);
    expect((await post(page, base + 'receipt/', data)).status()).toBe(403);
    expect((await post(office, base + 'receipt/', data, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    await office.request.post('/fixture/hiatus-authority/');
    expect((await post(office, base + 'receipt/', data, staff)).status()).toBe(403);
    await office.request.post('/fixture/hiatus-authority/?restore=1');
    expect(await facts(page)).toEqual(final);
    expect(writes).toBe(1);
    expect(state.errors).toEqual([]);
});
