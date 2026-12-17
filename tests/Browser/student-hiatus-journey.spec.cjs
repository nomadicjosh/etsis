const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const { recordAction, workspaceTool } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const drawer = page => page.locator('#drawer-body');
test.use({ timezoneId: 'UTC' });

async function json(page, path, data, headers = staff, status = 200) {
    const response = await post(page, path, data, headers);
    expect(response.status()).toBe(status);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    return response.json();
}
async function student(page) {
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/workspace/students/');
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
}
async function register(page, section) {
    await page.setExtraHTTPHeaders({});
    await page.goto(`/portal/student/registration/?section=${section}`);
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
}
async function setup(page) {
    const ids = await start(page, '?hiatus=1');
    await page.clock.setFixedTime(new Date('2026-08-10T17:00:00Z'));
    await register(page, ids.section);
    const registered = await facts(page);
    expect(registered).toMatchObject({ credits: 1, student_credits: 1, balance_minor: 10000 });
    return { ids, registered };
}
async function hold(page) {
    await student(page);
    await page.getByRole('button', { name: 'Place a restriction', exact: true }).click();
    await page.getByLabel('Restriction code', { exact: false }).fill('FICTIONAL.RETURN');
    await page.getByLabel('Starts on', { exact: false }).fill('2026-08-01');
    await page.getByLabel('Also block staff registration', { exact: false }).check();
    await page.getByLabel('Initial staff note', { exact: false }).fill('Fictional private office clearance note.');
    const accepted = page.waitForResponse(r => new URL(r.url()).pathname === '/sis/restrictions/' && r.request().method() === 'POST');
    await page.getByRole('button', { name: 'Place restriction', exact: true }).click();
    const response = await accepted; expect(response.status()).toBe(201);
    return (await response.json()).id;
}
async function details(page, code = 'W — Withdrawal', date = '2026-08-19') {
    await student(page); await recordAction(page, 'Hiatus history');
    await page.getByRole('button', { name: 'Record a hiatus', exact: true }).click();
    await page.getByLabel('Hiatus type', { exact: false }).selectOption(code);
    await page.getByLabel('Effective start date', { exact: false }).fill(date);
    await page.getByLabel('Private staff comment', { exact: false }).fill('Fictional private withdrawal decision.');
    await page.getByRole('button', { name: 'Review hiatus plan', exact: true }).click();
}
async function lose(page, pattern) {
    const state = { pattern, command: null, accepted: null, sent: false };
    await page.route(pattern, async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!state.sent) {
            state.sent = true; state.command = command;
            const response = await route.fetch(); expect(response.ok()).toBe(true); state.accepted = await response.json();
            return route.abort('failed');
        }
        expect(JSON.stringify(command) === JSON.stringify(state.command)).toBe(true);
        await route.continue();
    });
    return state;
}
async function returnDetails(page, date) {
    await page.getByRole('button', { name: 'Review saved hiatus', exact: true }).click();
    await page.getByRole('button', { name: 'Review return / readmission', exact: true }).click();
    await page.getByLabel('Return effective date', { exact: false }).fill(date);
    await page.getByLabel('Reason for return decision', { exact: false }).fill('Fictional private readmission decision.');
    await page.getByRole('button', { name: 'Review return plan', exact: true }).click();
    await expect(page.getByLabel('Reactivate student record now', { exact: true })).not.toBeChecked();
}
async function refusedRegistration(page, section) {
    await page.setExtraHTTPHeaders({});
    await page.goto(`/portal/student/registration/?section=${section}`);
    const response = page.waitForResponse(r => r.url().includes('/portal/api/registration/review/') && r.request().method() === 'POST');
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    expect((await response).status()).toBe(200);
    await expect(page.getByRole('button', { name: 'Confirm registration', exact: true })).toBeDisabled();
    await expect(page.locator('main')).not.toContainText('Fictional private');
}

test('withdrawal, readmission and hold clearance preserve the original attempt and charge before a new owner registration', async ({ page }) => {
    test.setTimeout(120000);
    const { ids, registered } = await setup(page);
    const restriction = await hold(page);
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await page.clock.setFixedTime(new Date('2026-08-20T17:00:00Z'));
    await details(page);
    await expect(page.getByLabel('Make student record inactive now', { exact: true })).toBeChecked();
    const closed = await lose(page, '**/hiatus-workflow/commit/');
    await page.getByRole('button', { name: 'Confirm hiatus plan', exact: true }).click();
    await expect(page.getByLabel('Make student record inactive now', { exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Change details', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry original academic decision', exact: true }).click();
    await page.unroute(closed.pattern);
    await expect(drawer(page)).toContainText('1 course changes recorded. Student record: Inactive.');
    const withdrawn = await facts(page);
    expect(withdrawn).toMatchObject({ enrollment_id: registered.enrollment_id, credit_id: registered.credit_id,
        enrollment_status: 'W', balance_minor: 10000, financial_digest: registered.financial_digest });
    await returnDetails(page, '2026-08-20');
    await expect(drawer(page)).toContainText('staff registration blocked; self-service registration blocked');
    await expect(drawer(page)).not.toContainText('Fictional private office clearance note.');
    await page.getByLabel('Reactivate student record now', { exact: true }).check();
    const returned = await lose(page, '**/return/commit/');
    await page.getByRole('button', { name: 'Confirm return decision', exact: true }).click();
    await expect(page.getByLabel('Reactivate student record now', { exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Change return details', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry original academic decision', exact: true }).click();
    await page.unroute(returned.pattern);
    await expect(drawer(page)).toContainText('Student record: Active.');
    const active = await facts(page);
    expect(active).toMatchObject({ enrollment_id: registered.enrollment_id, credit_id: registered.credit_id,
        enrollment_status: 'W', balance_minor: 10000, financial_digest: registered.financial_digest });
    await refusedRegistration(page, ids.next_section);
    expect(await facts(page)).toEqual(active);
    await student(page);
    await page.getByRole('button', { name: 'Review restriction', exact: true }).click();
    await page.getByRole('button', { name: 'Set or shorten end date', exact: true }).click();
    await page.getByLabel('Ends on', { exact: false }).fill('2026-08-19');
    await page.getByLabel('Reason for ending the hold', { exact: false }).fill('Fictional separate office clearance.');
    await page.getByRole('button', { name: 'Save restriction end date', exact: true }).click();
    await expect(drawer(page)).toContainText('ended');
    await register(page, ids.next_section);
    const final = await facts(page);
    expect(final).toMatchObject({ persons: registered.persons, students: registered.students,
        enrollment_id: registered.enrollment_id, credit_id: registered.credit_id, enrollment_status: 'W', credits: 2, balance_minor: 17500 });
    await json(page, `/sis/students/${ids.student}/hiatus-workflow/commit/`, closed.command, staff, 201);
    await json(page, `/sis/students/${ids.student}/hiatuses/${closed.accepted.id}/return/commit/`, returned.command, staff, 201);
    expect(await facts(page)).toEqual(final);
    expect((await post(page, `/sis/students/${ids.student}/hiatuses/`, {})).status()).toBe(403);
    expect((await post(page, `/sis/restrictions/${restriction}/history/`, {}, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect((await post(page, `/sis/students/${ids.student}/hiatus-workflow/commit/`, closed.command,
        { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('readmission requires a fresh hold review and current registrar authority without restoring or dropping an existing course', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, registered } = await setup(page);
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await page.clock.setFixedTime(new Date('2026-08-20T17:00:00Z'));
    await details(page, 'LOA — Leave of absence', '2026-08-19');
    await page.getByLabel('Make student record inactive now', { exact: true }).check();
    const created = await lose(page, '**/hiatus-workflow/commit/');
    await page.getByRole('button', { name: 'Confirm hiatus plan', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry original academic decision', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Check saved case', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Recorded hiatus effects', exact: true })).toContainText('No course enrollments were changed.');
    await page.unroute(created.pattern);
    await page.getByRole('button', { name: 'Review return / readmission', exact: true }).click();
    await page.getByLabel('Return effective date', { exact: false }).fill('2026-08-20');
    await page.getByLabel('Reason for return decision', { exact: false }).fill('Fictional private pending return.');
    await page.getByRole('button', { name: 'Review return plan', exact: true }).click();
    await page.getByLabel('Reactivate student record now', { exact: true }).check();
    await page.getByRole('button', { name: 'Check saved return', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm return decision', exact: true })).toBeVisible();
    const operation = await (await page.request.get('/sis/ui/operation-id/', { headers: { ...staff, Accept: 'application/json' } })).json();
    const office = await json(page, '/sis/offices/', {});
    const held = await post(page, '/sis/restrictions/', { operation_id: operation.id, person_id: ids.person,
        office_id: office.items[0].id, code: 'FICTIONAL.LATE', severity: 99, starts_on: '2026-08-01', ends_on: null,
        blocks_staff: true, note: 'Fictional private intervening hold.' }, staff);
    expect(held.status()).toBe(201);
    await page.getByRole('button', { name: 'Confirm return decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm return decision', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Change return details', exact: true }).click();
    await expect(page.getByLabel('Reason for return decision', { exact: false })).toHaveValue('Fictional private pending return.');
    await page.getByRole('button', { name: 'Review return plan', exact: true }).click();
    await expect(page.getByLabel('Reactivate student record now', { exact: true })).toBeChecked();
    await expect(drawer(page)).toContainText('self-service registration blocked');
    const beforeDenied = await facts(page);
    await page.request.post('/fixture/hiatus-authority/');
    await page.getByRole('button', { name: 'Confirm return decision', exact: true }).click();
    await expect(drawer(page)).not.toContainText('Fictional private pending return.');
    await expect(page.getByRole('button', { name: 'Confirm return decision', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(beforeDenied);
    await page.request.post('/fixture/hiatus-authority/?restore=1');
    await student(page); await recordAction(page, 'Hiatus history');
    await page.getByRole('button', { name: 'Review hiatus', exact: true }).click();
    await page.getByRole('button', { name: 'Review return / readmission', exact: true }).click();
    await page.getByLabel('Return effective date', { exact: false }).fill('2026-08-20');
    await page.getByLabel('Reason for return decision', { exact: false }).fill('Fictional fresh authorized return.');
    await page.getByRole('button', { name: 'Review return plan', exact: true }).click();
    await page.getByLabel('Reactivate student record now', { exact: true }).check();
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await page.getByRole('button', { name: 'Confirm return decision', exact: true }).click();
    await expect(drawer(page)).toContainText('Student record: Active.');
    const returned = await facts(page);
    expect(returned).toMatchObject({ enrollment_id: registered.enrollment_id, credit_id: registered.credit_id,
        enrollment_status: 'N', balance_minor: 10000, financial_digest: registered.financial_digest });
    await json(page, `/sis/students/${ids.student}/hiatus-workflow/commit/`, created.command, staff, 201);
    expect(await facts(page)).toEqual(returned);
});

test('finance follows a hiatus through private review, linked evidence and current account without posting money', async ({ page }) => {
    test.setTimeout(120000);
    const { registered } = await setup(page);
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await page.clock.setFixedTime(new Date('2026-08-20T17:00:00Z'));
    await details(page);
    const button = name => drawer(page).getByRole('button', { name, exact: true });
    await button('Confirm hiatus plan').click();
    await button('Review saved hiatus').click();
    await button('Request finance review').click();
    await expect(drawer(page)).toContainText('Responsible office: Finance');
    await expect(drawer(page)).not.toContainText('Fictional private review evidence.');
    for (const query of ['restore=1', 'restore=1&read=1']) {
        expect((await page.request.post('/fixture/account-authority/?' + query)).status()).toBe(200);
    }
    await page.goto('/admin/');
    await page.locator('#finance-reviews-open').click();
    const notice = drawer(page).getByRole('region', { name: 'Student directory privacy' });
    const verify = () => expect(notice).toContainText('Fictional Browser Student');
    await expect(notice).toHaveCount(0);
    const check = drawer(page).getByRole('button', { name: /^Check directory privacy for / });
    await check.press('Enter');
    await verify();
    await button('Close privacy notice').press('Enter');
    await expect(check).toBeFocused();
    await button('Review finance task').click();
    await verify();
    await button('Claim finance review').click();
    const note = drawer(page).getByLabel('Private finance reason / outcome');
    await note.fill('Fictional primary reviewer.');
    await verify();
    await button('Save finance review change').click();
    await button('Review student accounts').click();
    await verify();
    await drawer(page).getByRole('button', { name: /^Open .+ account$/ }).click();
    await expect(drawer(page)).toContainText('Balance: $100.00');
    await verify();
    await button('Back to billing accounts').click();
    await button('Back to finance task').click();
    await button('Complete finance review').click();
    await note.fill('Fictional private review evidence.');
    await drawer(page).getByRole('button', { name: /^Show .+ USD entries$/ }).click();
    await drawer(page).getByRole('checkbox').first().check();
    await verify();
    const lost = await lose(page, '**/finance-reviews/*/change/');
    await button('Save finance review change').click();
    await expect(button('Check saved finance decision')).toBeVisible();
    await expect(note).toBeDisabled();
    await expect(button('Back to finance task')).toBeDisabled();
    const path = '/sis/finance-reviews/' + lost.accepted.id + '/change/receipt/';
    expect((await post(page, path, { ...lost.command, note: 'Different evidence.' }, staff)).status()).toBe(409);
    const read = page.waitForResponse(response => new URL(response.url()).pathname === path);
    await button('Check saved finance decision').press('Enter');
    const saved = await read;
    expect(saved.headers()['cache-control']).toContain('no-store');
    expect(saved.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await saved.json()).toEqual(lost.accepted);
    await expect(drawer(page)).toContainText('Fictional private review evidence.');
    await button('Open current statement').click();
    await verify();
    await button('Back to finance task').click();
    await expect(drawer(page)).toContainText('Fictional private review evidence.');
    expect((await page.request.post('/fixture/account-authority/')).status()).toBe(200);
    await button('Refresh finance history page').click();
    await expect(drawer(page)).toContainText('no longer available with your current access');
    await expect(drawer(page)).not.toContainText('Fictional private review evidence.');
    await expect(drawer(page)).not.toContainText('Fictional Browser Student');
    await expect(button('Back to finance queue')).toHaveCount(0);
    expect((await facts(page)).financial_digest).toBe(registered.financial_digest);
});

test('registration hiatus history follows the selected privacy restriction and clears a mismatched review', async ({ page }) => {
    test.setTimeout(120000);
    const { ids } = await setup(page);
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice' });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const before = await facts(page);
    await page.setExtraHTTPHeaders(staff);
    const reads = [];
    page.on('request', request => {
        const path = new URL(request.url()).pathname;
        if (path.endsWith('/directory-privacy/')) reads.push(path);
    });
    await page.goto('/admin/workspace/registration/');
    await workspaceTool(page, /hiatus history/i);
    const scope = drawer(page);
    const notice = scope.getByRole('region', { name: 'Student directory privacy' });
    await expect(notice).toHaveCount(0);
    await scope.getByRole('combobox', { name: /^Student/ }).selectOption(ids.student);
    await scope.getByRole('button', { name: 'Open hiatus history' }).press('Enter');
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await expect(scope).toContainText('Fictional Browser Student');
    await scope.getByRole('button', { name: 'Record a hiatus' }).click();
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await page.clock.setFixedTime(new Date('2026-08-20T17:00:00Z'));
    await page.getByLabel('Hiatus type', { exact: false }).selectOption('W — Withdrawal');
    await page.getByLabel('Effective start date').fill('2026-08-19');
    await page.getByLabel('Private staff comment').fill('Fictional private hiatus review.');
    await page.route('**/hiatus-workflow/review/', async route => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        const data = await response.json();
        data.student.id = ids.section;
        data.student.given_name = 'Unrelated fictional student';
        await route.fulfill({ json: data });
    }, { times: 1 });
    await scope.getByRole('button', { name: 'Review hiatus plan' }).press('Enter');
    await expect(scope).toContainText('Private academic decision details have been cleared');
    await expect(scope).not.toContainText('Unrelated fictional student');
    await expect(scope).not.toContainText('FERPA directory restriction recorded');
    await expect(scope.locator('textarea, input')).toHaveCount(0);
    await expect(scope.getByRole('button', { name: 'Confirm hiatus plan' })).toHaveCount(0);
    expect(reads).toEqual(Array(2).fill(`/sis/students/${ids.student}/directory-privacy/`));
    expect(await facts(page)).toEqual(before);
});

test('a registrar reviews and recovers the exact audit designation after a hiatus withdrawal', async ({ page }) => {
    const ids = await start(page, '?auditing=1');
    await page.clock.setFixedTime(new Date('2026-08-10T17:00:00Z'));
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    await page.getByLabel('Enrollment basis', { exact: true }).selectOption('audit');
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    const before = await facts(page);
    expect(before.balance_minor).toBe(2500);
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await page.clock.setFixedTime(new Date('2026-08-20T17:00:00Z'));
    await details(page);
    await expect(drawer(page)).toContainText('The transcript will show AU/W for this withdrawn audit.');
    await expect(drawer(page)).not.toContainText('Retain course · grade W');
    const closed = await lose(page, '**/hiatus-workflow/commit/');
    await page.getByRole('button', { name: 'Confirm hiatus plan', exact: true }).click();
    await page.getByRole('button', { name: 'Retry original academic decision', exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Review saved hiatus', exact: true }).click();
    const effects = page.getByRole('region', { name: 'Recorded hiatus effects' });
    await expect(effects).toContainText('Withdrawn audit · AU/W · no academic credit or GPA contribution');
    const history = effects.getByRole('button', { name: /View enrollment history for/ });
    await history.press('Enter');
    await expect(drawer(page).locator('[data-enrollment-history="' + before.enrollment_id + '"]')).toBeFocused();
    await drawer(page).getByRole('button', { name: 'Back to saved hiatus' }).press('Enter');
    await expect(history).toBeFocused();
    await expect(effects).toContainText('Withdrawn audit · AU/W');
    expect(closed.accepted.impact.course_changes).toMatchObject([{
        section_id: ids.section, enrollment_id: before.enrollment_id, basis: 'audit', grade_code: null, status: 'W',
    }]);
    expect(await facts(page)).toMatchObject({ enrollment_id: before.enrollment_id, enrollment_status: 'W',
        balance_minor: 2500, financial_digest: before.financial_digest });
});
