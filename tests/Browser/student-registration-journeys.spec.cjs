const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const diagnostics = new WeakMap();

test.beforeEach(async ({ page }) => {
    const errors = [];
    diagnostics.set(page, errors);
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        const path = new URL(response.url()).pathname;
        if (response.status() >= 500 && /^\/(?:portal|sis|admin)\//.test(path)) errors.push(path);
    });
});

test.afterEach(async ({ page }, info) => {
    if (info.status === info.expectedStatus) expect(diagnostics.get(page)).toEqual([]);
});

async function json(page, path, data = undefined, headers = {}, status = 200) {
    const response = data === undefined
        ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    return response.json();
}

async function drop(page) {
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const response = page.waitForResponse(response => response.url().endsWith('/portal/api/drop/') && response.request().method() === 'POST');
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    const result = await response;
    expect(result.status()).toBe(200);
    await expect(page.getByRole('dialog')).toBeHidden();
    return result.json();
}

async function openReinstatement(page) {
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('Browser Student');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await page.getByRole('button', { name: 'Registration history', exact: true }).click();
    await page.getByRole('button', { name: 'Reinstate this withdrawal', exact: true }).click();
    await page.getByLabel('Reason for reinstating this withdrawal').fill('Fictional registrar withdrawal correction.');
    await page.getByRole('button', { name: 'Review reinstatement', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm reinstatement', exact: true })).toBeEnabled();
}

test('a portal waitlist withdrawal and rejoin retain facts and respect accepted FIFO before one billed enrollment', async ({ page }) => {
    const ids = await start(page, '?registration=waitlist');
    await page.goto('/portal/student/registration/');
    const policyBase = `/sis/sections/${ids.section}/waitlist/`;
    const before = await facts(page);
    expect(before).toMatchObject({ student_credits: 0, enrollment_id: null, balance_minor: null });
    const policy = await json(page, `${policyBase}policy/`, undefined, staff);
    expect(policy.policy.enabled).toBe(false);
    const policyReview = await json(page, `${policyBase}policy/review/`, {
        policy: { ...policy.policy, enabled: true }, version: policy.version,
        reason: 'Fictional explicit section waitlist approval.',
    }, staff);
    await json(page, `${policyBase}policy/confirm/`, policyReview, staff);
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await dialog.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    const originalConfirmation = page.waitForRequest(request => request.url().endsWith(
        `/portal/api/waitlists/${ids.student}/sections/${ids.section}/confirm/`
    ));
    await dialog.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    const original = JSON.parse(new URLSearchParams((await originalConfirmation).postData()).get('_workspace_json'));
    await expect(dialog).toContainText('Waitlist change recorded.');
    const ownerBase = `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`;
    const first = await json(page, ownerBase);
    expect(first.rank).toBe(1);
    const later = await json(page, `${policyBase}review/`, {
        student_id: ids.later_student, action: 'requested', entry_id: null,
    }, staff);
    await json(page, `${policyBase}confirm/`, { ...later, student_id: ids.later_student }, staff);
    expect(await facts(page)).toMatchObject({ student_credits: 0, enrollment_id: null, balance_minor: null });
    await dialog.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await dialog.getByRole('button', { name: 'Withdraw waitlist request', exact: true }).click();
    await dialog.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(dialog).toContainText('Waitlist change recorded.');
    await dialog.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await dialog.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await dialog.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(dialog).toContainText('Waitlist change recorded.');
    const rejoined = await json(page, ownerBase);
    expect(rejoined.entry_id).not.toBe(first.entry_id);
    expect(rejoined.rank).toBe(2);
    const beforeRetry = await facts(page);
    await json(page, `${ownerBase}confirm/`, original);
    expect(await facts(page)).toEqual(beforeRetry);
    expect((await json(page, ownerBase)).entry_id).toBe(rejoined.entry_id);
    const occupantBase = `/sis/students/${ids.occupant_student}/sections/${ids.section}`;
    const removal = await json(page, `${occupantBase}/drop-review/`, {}, staff);
    await json(page, '/sis/registrations/drop/', {
        ...removal, student_id: ids.occupant_student, section_id: ids.section,
    }, staff);
    const blocked = await json(page, '/portal/api/registration/review/', {
        student_id: ids.student, section_id: ids.section,
    });
    expect(blocked.students[0].issues.length).toBeGreaterThan(0);
    const beforeBlocked = await facts(page);
    await json(page, '/portal/api/register/', {
        student_id: ids.student, section_id: ids.section,
        operation_id: blocked.operation_id, revision: blocked.revision, review_token: blocked.review_token,
    }, {}, 422);
    expect(await facts(page)).toEqual(beforeBlocked);
    const next = await json(page, '/sis/registrations/review/', {
        student_id: ids.later_student, section_id: ids.section, by_staff: true,
    }, staff);
    await json(page, '/sis/registrations/', {
        student_id: ids.later_student, section_id: ids.section, ...next, by_staff: true,
    }, staff, 201);
    const laterBase = `/sis/students/${ids.later_student}/sections/${ids.section}`;
    const laterDrop = await json(page, `${laterBase}/drop-review/`, {}, staff);
    await json(page, '/sis/registrations/drop/', {
        ...laterDrop, student_id: ids.later_student, section_id: ids.section,
    }, staff);
    await dialog.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await dialog.getByRole('button', { name: 'Review registration and fees', exact: true }).click();
    await expect(dialog).toContainText('$100.00');
    await dialog.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(dialog).toBeHidden();
    const registered = await facts(page);
    expect(registered).toMatchObject({ student_credits: 1, balance_minor: 10000 });
    const history = await json(page, `/portal/api/waitlists/${ids.student}/`);
    expect(history.items.map(item => item.status).sort()).toEqual(['cancelled', 'registered']);
    await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    await expect(dialog).toContainText('Completed by registration');
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('#campus-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(registered.events).toBeGreaterThan(before.events);
});

test('a registrar reinstates the same late withdrawal with current duties, lost-response recovery and unchanged charges', async ({ page }) => {
    test.setTimeout(90000);
    const ids = await start(page, '?registration=withdrawal');
    await register(page);
    const original = await facts(page);
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await page.reload();
    const withdrawnReceipt = await drop(page);
    expect(withdrawnReceipt).toMatchObject({ academic_records_removed: false, cash_refund_issued: false, grade_code: 'W' });
    const withdrawn = await facts(page);
    expect(withdrawn).toMatchObject({ enrollment_id: original.enrollment_id, credit_id: original.credit_id,
        enrollment_status: 'W', student_credits: 1, balance_minor: 10000, financial_digest: original.financial_digest });
    const base = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${original.enrollment_id}/reinstatement/`;
    await json(page, `${base}review/`, { reason: 'Fictional owner cannot reinstate.' }, {}, 403);
    await page.setExtraHTTPHeaders(staff);
    await openReinstatement(page);
    await page.request.post('/fixture/reinstatement-authority/');
    await page.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Access to reinstatement changed.');
    await expect(page.getByLabel('Reason for reinstating this withdrawal')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm reinstatement', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(withdrawn);
    await page.request.post('/fixture/reinstatement-authority/?restore=1');
    await openReinstatement(page);
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    let accepted;
    await page.route(`**${base}confirm/`, async route => {
        accepted = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    }, { times: 1 });
    await page.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect.poll(async () => (await facts(page)).enrollment_status).toBe(original.enrollment_status);
    await page.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Enrollment reinstated.');
    expect(await facts(page)).toMatchObject({ enrollment_id: original.enrollment_id, credit_id: original.credit_id,
        balance_minor: 10000, financial_digest: original.financial_digest });
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/registration/');
    await expect(page.getByRole('table', { name: 'Your course registrations' })).toContainText('Registered');
    const grades = await json(page, `/portal/api/students/${ids.student}/transcript/`);
    expect(grades.items[0].grade_code).toBeNull();
    await drop(page);
    const laterWithdrawal = await facts(page);
    await json(page, `${base}confirm/`, accepted, staff);
    expect(await facts(page)).toEqual(laterWithdrawal);
    const history = await json(page, `/sis/students/${ids.student}/registration-history/`, {}, staff);
    expect(history.items[0].items.map(item => item.action)).toEqual(['registered', 'late_drop', 'reinstated', 'late_drop']);
});
