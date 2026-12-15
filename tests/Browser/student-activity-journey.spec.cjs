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
async function setup(page, extra = '') {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const ids = await start(page, '?hiatus=1' + extra),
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

test('student record retries are read only and a revoked program read clears the entire drawer', async ({ page }) => {
    test.setTimeout(90000);
    const state = await setup(page);
    const { office, ids, before, errors } = state;
    const drawer = office.locator('#record-drawer');
    const base = `/sis/students/${ids.student}/`;
    for (const path of ['record/', 'programs/']) {
        await office.route('**' + base + path, route => route.fulfill({
            status: 503, json: { error: 'Private upstream details' },
        }), { times: 1 });
    }
    await student(state);
    await expect(drawer).not.toContainText('Private upstream details');
    await b(office, 'Retry student record').click();
    const retry = b(office, 'Retry program page');
    await expect(retry).toBeFocused();
    await retry.press('Enter');
    await expect(drawer.locator('.record-program-card').first()).toBeVisible();
    await expect(drawer).toContainText('Fictional Browser Student');
    await office.route('**' + base + 'programs/', async route => {
        const headers = { ...route.request().headers(), 'x-fictional-outsider': '1' };
        delete headers['x-fictional-staff'];
        const response = await route.fetch({ headers });
        expect(response.status()).toBe(403);
        await route.fulfill({ response });
    });
    await student(state);
    await expect(drawer.getByRole('alert')).toContainText('Private student details have been cleared');
    await expect(drawer).not.toContainText('Fictional Browser Student');
    await expect(drawer.locator('.record-program-card, .record-link, .record-task-content button')).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
    expect(errors).toEqual([]);
});

test('a retry of the student registration list rechecks access without changing the billed enrollment', async ({ page }) => {
    test.setTimeout(90000);
    const state = await setup(page);
    const { office, ids, before, errors } = state;
    let reads = 0;
    await office.route(`**/sis/ui/context/enrollments/${ids.student}/`, async route => {
        reads++;
        if (reads === 1) return route.fulfill({ status: 503, json: { error: 'Private interruption' } });
        const headers = { ...route.request().headers(), 'x-fictional-outsider': '1' };
        delete headers['x-fictional-staff'];
        const response = await route.fetch({ headers });
        expect(response.status()).toBe(403);
        await route.fulfill({ response });
    });
    await student(state);
    const drawer = office.locator('#record-drawer');
    await expect(drawer).toContainText('The requested registrations could not be loaded');
    await expect(drawer).not.toContainText('Private interruption');
    await b(office, 'Retry registration list').click();
    await expect(drawer.getByRole('alert')).toContainText('Private student details have been cleared');
    await expect(drawer).not.toContainText('Fictional Browser Student');
    await expect(b(office, 'Register for a section')).toHaveCount(0);
    expect(reads).toBe(2);
    await office.unroute(`**/sis/ui/context/enrollments/${ids.student}/`);
    await student(state);
    await expect(drawer.getByRole('button', { name: 'Drop / withdraw', exact: true })).toBeVisible();
    expect(await facts(page)).toEqual(before);
    expect(errors).toEqual([]);
});

test('student report privacy stays with one row and an activity change blocks a stale CSV', async ({ page }) => {
    const state = await setup(page, '&student_reports=1');
    const { office, ids, errors } = state;
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await b(choice, 'Request directory restriction').click();
    await choice.getByRole('checkbox').check();
    await b(choice, 'Confirm directory restriction').click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const report = await json(office, '/sis/reports/', { name: 'Fictional activity report' }, staff, 201);
    const base = '/sis/reports/' + report.id + '/';
    const reads = [], files = [];
    office.on('request', req => {
        if (req.url().endsWith('/directory-privacy/')) reads.push(new URL(req.url()).pathname);
    });
    office.on('download', file => files.push(file));
    await office.goto('/admin/workspace/reports/');
    await b(office, 'Fictional activity report').click();
    const run = b(office, 'Run report');
    const download = b(office, 'Download this results page (CSV)');
    const table = office.getByRole('table', { name: 'Student report results' });
    const notice = office.getByRole('region', { name: 'Student directory privacy' });
    await run.click();
    await expect(table.getByRole('cell', { name: 'Active', exact: true })).toBeVisible();
    expect(reads).toEqual([]);
    const check = table.getByRole('button', { name: /^Check directory privacy for / });
    await check.press('Enter');
    await expect(notice).toContainText('Fictional Browser Student');
    await expect(notice).toContainText('FERPA directory restriction recorded');
    expect(reads).toEqual(['/sis/students/' + ids.student + '/directory-privacy/']);
    await b(office, 'Close privacy notice').press('Enter');
    await expect(check).toBeFocused();
    await check.click();
    await expect(notice).toContainText('Fictional Browser Student');
    await decide(state, false);
    const current = await facts(page);
    const stale = office.waitForResponse(response => new URL(response.url()).pathname === base + 'export/');
    await download.click();
    expect((await stale).status()).toBe(409);
    await expect(office.getByText(/^Results changed\. Run the report again/)).toBeFocused();
    await expect(download).toBeDisabled();
    await expect(table).toHaveCount(0);
    await expect(notice).toHaveCount(0);
    expect(files).toHaveLength(0);
    await run.click();
    await expect(table.getByRole('cell', { name: 'Inactive', exact: true })).toBeVisible();
    const saved = office.waitForEvent('download');
    await download.click();
    const file = await saved;
    const csv = await require('node:fs/promises').readFile(await file.path(), 'utf8');
    await file.delete();
    expect(csv).toContain(',Inactive');
    expect(csv).not.toContain(ids.student);
    expect(csv).not.toMatch(/Fictional Browser Student|restricted|privacy/i);
    expect(await facts(page)).toEqual(current);
    expect(errors).toEqual([]);
});

test('Report Studio blocks an older definition even with identical results and exports the reviewed capture', async ({ page }) => {
    const { office, errors, ids } = await setup(page, '&student_reports=1');
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await b(choice, 'Request directory restriction').click();
    await choice.getByRole('checkbox').check();
    await b(choice, 'Confirm directory restriction').click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const report = '01K00000000000000000000055';
    const name = 'Fictional activity snapshot';
    const base = '/sis/report-studio/' + report + '/';
    const save = (operation, version) => json(office, '/sis/report-studio/save/', {
        report_id: report, operation_id: operation, version, name,
        definition: { dataset: 'students', columns: [
            { field: 'student_id', label: 'Student reference', aggregate: 'none' },
            { field: 'institutional_id', label: 'Student ID', aggregate: 'none' },
        ] },
    }, staff, 201);
    await save(report, -1);
    const open = async () => {
        await office.goto('/admin/workspace/reports/');
        await b(office, name).click();
        await expect(b(office, 'Export page')).toBeVisible();
    };
    const reads = [];
    office.on('request', req => {
        if (req.url().endsWith('/directory-privacy/')) reads.push(new URL(req.url()).pathname);
    });
    await open();
    const privacy = b(office, 'Check directory privacy for report row 1');
    expect(reads).toEqual([]);
    await privacy.press('Enter');
    const notice = office.getByRole('region', { name: 'Student directory privacy' });
    await expect(notice).toContainText('FERPA directory restriction recorded');
    expect(reads).toEqual(['/sis/students/' + ids.student + '/directory-privacy/']);
    await b(office, 'Close privacy notice').press('Enter');
    await expect(privacy).toBeFocused();
    await privacy.press('Enter');
    await expect(notice).toContainText('FERPA directory restriction recorded');
    const files = [];
    office.on('download', file => files.push(file));
    await save('01K00000000000000000000056', 0);
    const stale = office.waitForResponse('**/report-studio/*/export/');
    await b(office, 'Export page').click();
    expect((await stale).status()).toBe(409);
    await expect(office.getByText(/^The report changed/)).toBeFocused();
    expect(files).toHaveLength(0);
    await expect(notice).toHaveCount(0);
    await b(office, 'Reopen report').click();
    await expect(b(office, 'Export page')).toBeVisible();
    await json(office, base + 'settings/', {
        operation_id: '01K00000000000000000000057', version: 1, mode: 'static',
    });
    await open();
    await expect(office.locator('.report-workbench')).toContainText('Static report');
    await expect(privacy).toHaveCount(0);
    const finished = office.waitForEvent('download');
    await b(office, 'Export page').press('Enter');
    const file = await finished;
    expect(file.suggestedFilename()).toBe('report-studio-page.csv');
    const csv = await require('node:fs/promises').readFile(await file.path(), 'utf8');
    await file.delete();
    expect(csv.trim().split(/\r?\n/)).toHaveLength(2);
    expect(csv).toContain('Student ID');
    expect(csv).not.toMatch(/FERPA|directory privacy/i);
    expect(files).toHaveLength(1);
    expect(errors).toEqual([]);

    const account = (await facts(page)).account_id;
    const accountReport = '01K00000000000000000000059';
    const accountReportName = 'Fictional account reference report';
    await json(office, '/sis/report-studio/save/', {
        report_id: accountReport, operation_id: accountReport, version: -1, name: accountReportName,
        definition: { dataset: 'accounts', columns: [
            { field: 'account_id', label: 'Account reference', aggregate: 'none' },
        ] },
    }, staff, 201);
    await office.goto('/admin/workspace/reports/');
    await b(office, accountReportName).click();
    await privacy.press('Enter');
    await expect(notice).toContainText('FERPA directory restriction recorded');
    expect(reads.at(-1)).toBe('/sis/accounts/' + account + '/directory-privacy/');
    const accountNotice = await json(office, reads.at(-1));
    expect(accountNotice).toMatchObject({ account_id: account, student_id: ids.student });
    expect(accountNotice.balance_minor).toBeUndefined();
    await json(office, reads.at(-1) + '?student_id=01K00000000000000000000060', undefined, staff, 403);
    const accountExport = office.waitForEvent('download');
    await b(office, 'Export page').press('Enter');
    const accountFile = await accountExport;
    const accountCsv = await require('node:fs/promises').readFile(await accountFile.path(), 'utf8');
    await accountFile.delete();
    expect(accountCsv).toContain(account);
    expect(accountCsv).not.toMatch(/FERPA|directory privacy|Fictional Browser Student/i);
});

test('a report shortlist checks the selected student privacy before a separate group registration review', async ({ page }) => {
    const { office, ids, errors } = await setup(page, '&student_reports=1');
    const report = '01K00000000000000000000058';
    await json(office, '/sis/report-studio/save/', {
        report_id: report, operation_id: report, version: -1, name: 'Fictional registration shortlist',
        definition: { dataset: 'students', columns: [
            { field: 'institutional_id', label: 'Student ID', aggregate: 'none' },
        ] },
    }, staff, 201);
    const before = await facts(page);
    await office.goto('/admin/workspace/reports/');
    await b(office, 'Fictional registration shortlist').click();
    await b(office, 'Use students').click();
    const loaded = office.waitForResponse('**/report-studio/*/population/');
    await b(office, 'Choose students for registration').click();
    const population = await (await loaded).json();
    expect(population).toMatchObject({ report_id: report, action: 'registration', items: [{ id: ids.student, active: true }] });
    const studio = office.locator('dialog.report-studio');
    const row = studio.getByRole('table');
    const privacy = scope => scope.getByRole('button', { name: /^Check directory privacy for / });
    const notice = studio.getByRole('region', { name: 'Student directory privacy' });
    await privacy(row).click();
    await expect(notice).toContainText('Fictional Browser Student');
    await row.getByRole('checkbox').check();
    await expect(notice).toHaveCount(0);
    const selected = studio.getByRole('region', { name: 'Selected report students' });
    await privacy(selected).press('Enter');
    await expect(notice).toContainText('Fictional Browser Student');
    await b(studio, 'Close privacy notice').press('Enter');
    await expect(privacy(selected)).toBeFocused();
    const handoff = office.waitForResponse('**/report-studio/*/population/select/');
    await b(studio, 'Review selected students for registration').click();
    const result = await handoff;
    expect(payload(result.request())).toEqual({ student_ids: [ids.student], report_version: 0, action: 'registration' });
    expect((await result.json()).items).toEqual(population.items);
    await expect(office.locator('#record-drawer')).toContainText('Fictional Browser Student');
    expect(await facts(page)).toEqual(before);
    expect(errors).toEqual([]);
});

test('activity receipt lookup checks the original decision without resetting a later reactivation or losing a draft', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids } = state;
    const base = `/sis/students/${ids.student}/activity/`;
    await open(state);
    await input(office, 'Active student record').uncheck();
    await input(office, 'Reason for this decision').fill(raw);
    await b(office, 'Review activity decision').click();
    const drawer = office.locator('#drawer-body');
    const operation = await drawer.locator('code').last().textContent();
    const data = { operation_id: operation };
    expect(await json(office, base + 'receipt/', data)).toEqual({ receipt: null });
    let writes = 0;
    await office.route('**' + base + 'commit/', async route => {
        writes++;
        expect((await route.fetch()).status()).toBe(200);
        await route.abort('failed');
    });
    await b(office, 'Confirm activity decision').press('Enter');
    const check = b(office, 'Check saved activity decision');
    await expect(check).toBeVisible();
    await decide(state, true);
    const after = await facts(page);
    await office.route('**' + base + 'receipt/', route => route.abort('failed'), { times: 1 });
    await check.press('Enter');
    await expect(drawer.getByText(/activity decision could not be confirmed/)).toBeFocused();
    await check.press('Enter');
    const saved = office.getByRole('region', { name: 'Accepted activity decision' });
    await expect(saved).toContainText('Inactive');
    await expect(saved).toContainText(operation);
    await expect(office.getByRole('region', { name: 'Current student activity' })).toContainText('Active');
    const { receipt } = await json(office, base + 'receipt/', data);
    expect(receipt).toMatchObject({ ...data, student_id: ids.student, requested_active: false, resulting_active: false });
    expect(receipt).not.toHaveProperty('reason');
    await json(page, base + 'receipt/', data, {}, 403);
    await json(office, base + 'receipt/', data, { ...staff, 'X-CSRF-Token': '' }, 403);
    await open(state);
    await input(office, 'Reason for this decision').fill('Fictional unfinished draft.');
    await drawer.locator('summary').filter({ hasText: 'Find activity receipt' }).click();
    const reference = input(office, 'Activity decision reference');
    await reference.fill(operation.toLowerCase());
    await reference.press('Enter');
    await expect(saved).toContainText(operation);
    await b(office, 'Resume activity draft').click();
    await expect(input(office, 'Reason for this decision')).toHaveValue('Fictional unfinished draft.');
    await b(office, 'Activity history').click();
    await drawer.locator('summary').filter({ hasText: 'Find activity receipt' }).click();
    await reference.fill(operation);
    await page.request.post('/fixture/hiatus-authority/');
    await reference.press('Enter');
    await expect(drawer).toContainText('Private workflow details have been cleared');
    await expect(drawer).not.toContainText(operation);
    await page.request.post('/fixture/hiatus-authority/?restore=1');
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(after);
    expect(state.errors).toEqual([]);
});
