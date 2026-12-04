const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

async function start(page, query = '') {
    const response = await page.request.post(`/fixture/start/${query}`);
    expect(response.status()).toBe(200);
    return response.json();
}

async function facts(page) {
    const response = await page.request.get('/fixture/facts/');
    expect(response.status()).toBe(200);
    return response.json();
}

async function post(page, path, data, headers = {}) {
    const token = await page.locator('#campus-csrf input').inputValue();
    return page.request.post(path, { form: { _workspace_json: JSON.stringify(data) },
        headers: { Accept: 'application/json', 'X-CSRF-Token': token, ...headers } });
}

async function register(page) {
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
}

test('owner registration, billing, early drop and re-registration share actual protected decisions', async ({ page }) => {
    const ids = await start(page);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/portal/courses/');
    await expect(page.getByText(ids.course_code, { exact: false }).first()).toBeVisible();
    await page.getByRole('link', { name: 'View registration options', exact: true }).click();
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('$100.00');
    await dialog.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(dialog).toBeHidden();
    const first = await facts(page);
    expect(first).toMatchObject({ credits: 1, persons: 1, students: 1, balance_minor: 10000 });
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('$100.00');
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await expect(dialog).toContainText('cash refunds require a separate review');
    await dialog.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(dialog).toBeHidden();
    const dropped = await facts(page);
    expect(dropped).toMatchObject({ enrollment_id: null, credits: 0, balance_minor: 0 });
    expect(dropped.events).toBeGreaterThan(first.events);
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('$0.00');
    await page.goto('/portal/courses/');
    await page.getByRole('link', { name: 'View registration options', exact: true }).click();
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    await dialog.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(dialog).toBeHidden();
    const second = await facts(page);
    expect(second).toMatchObject({ credits: 1, persons: 1, students: 1, balance_minor: 10000 });
    expect(second.enrollment_id).not.toBe(first.enrollment_id);
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('$100.00');
    await page.setViewportSize({ width: 320, height: 800 });
    expect((await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.evaluate(() => ({ local: localStorage.length, session: sessionStorage.length }))).toEqual({ local: 0, session: 0 });
    expect(errors).toEqual([]);
});

test('an applicant submits, accepts the required offer and becomes the same student before registration', async ({ page }) => {
    const ids = await start(page, '?applicant=1');
    await page.goto('/portal/apply/');
    const before = await facts(page);
    expect(before).toMatchObject({ persons: 1, students: 0, credits: 0 });
    await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional private browser study plans.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
    const applications = await page.request.get('/portal/api/applications/');
    const application = (await applications.json()).items[0].id;
    const staff = { 'X-Fictional-Staff': '1' };
    const base = `/sis/applications/${application}`;
    const accept = await post(page, `${base}/decision/review/`, {
        decision: 'accept', reason: 'Fictional admission approval.', documents: [],
    }, staff);
    expect(accept.status()).toBe(200);
    const accepted = await post(page, `${base}/decision/commit/`, { review_token: (await accept.json()).review_token }, staff);
    expect(accepted.status()).toBe(200);
    const offer = await post(page, `${base}/offer/review/`, {
        action: 'issue', title: 'Fictional browser offer', message: 'Welcome to the fictional program.',
        respond_by: '', reason: 'Fictional required admission offer.',
    }, staff);
    expect(offer.status()).toBe(200);
    expect((await post(page, `${base}/offer/commit/`, { review_token: (await offer.json()).review_token }, staff)).status()).toBe(200);
    const premature = await post(page, `${base}/matriculate/review/`, { reason: 'Fictional pending offer check.' }, staff);
    expect(premature.status()).toBe(422);
    expect((await facts(page)).students).toBe(0);
    await page.reload();
    await page.getByRole('button', { name: /^Admission offer for / }).click();
    await page.getByRole('button', { name: 'Accept offer', exact: true }).click();
    await page.getByRole('button', { name: 'Review', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm', exact: true }).click();
    await expect(page.getByText('Offer accepted', { exact: true })).toBeVisible();
    const matriculate = await post(page, `${base}/matriculate/review/`, { reason: 'Fictional reviewed matriculation.' }, staff);
    expect(matriculate.status()).toBe(200);
    const command = { review_token: (await matriculate.json()).review_token };
    const result = await post(page, `${base}/matriculate/commit/`, command, staff);
    expect(result.status()).toBe(201);
    const current = await facts(page);
    expect(current).toMatchObject({ persons: 1, students: 1, credits: 0 });
    expect((await post(page, `${base}/matriculate/commit/`, command, staff)).status()).toBe(201);
    expect(await facts(page)).toEqual(current);
    await register(page);
    expect(await facts(page)).toMatchObject({ persons: 1, students: 1, credits: 1, balance_minor: 10000 });
});

test('missing CSRF and another owner cannot mutate or read the student’s records', async ({ page }) => {
    const ids = await start(page);
    await register(page);
    const before = await facts(page);
    const body = { student_id: ids.student, section_id: ids.section };
    const withoutToken = await post(page, '/portal/api/drop-review/', body, { 'X-CSRF-Token': '' });
    expect(withoutToken.status()).toBe(403);
    for (const path of ['/portal/api/drop-review/', '/portal/api/registration/review/']) {
        const denied = await post(page, path, body, { 'X-Fictional-Outsider': '1' });
        expect(denied.status()).toBe(404);
        expect(denied.headers()['cache-control']).toContain('no-store');
        expect(denied.headers()['phpdebugbar-id']).toBeUndefined();
    }
    const statement = await page.request.get(`/portal/api/accounts/${before.account_id}/`, {
        headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' },
    });
    expect(statement.status()).toBe(404);
    expect(await statement.text()).not.toContain(ids.student);
    expect(await facts(page)).toEqual(before);
});

test('a lost accepted drop reply recovers its original receipt and cannot undo re-registration', async ({ page }) => {
    await start(page);
    await register(page);
    const first = await facts(page);
    let original;
    await page.route('**/portal/api/drop/', async route => {
        original = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    }, { times: 1 });
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect.poll(async () => (await facts(page)).balance_minor).toBe(0);
    await dialog.getByRole('button', { name: 'Check saved drop', exact: true }).click();
    await expect(dialog).toBeHidden();
    await register(page);
    const readded = await facts(page);
    expect(readded.enrollment_id).not.toBe(first.enrollment_id);
    const retried = await post(page, '/portal/api/drop/', original);
    expect(retried.status()).toBe(200);
    expect(await retried.json()).toMatchObject({ academic_records_removed: true, cash_refund_issued: false });
    expect(await facts(page)).toEqual(readded);
    await page.reload();
    await expect(page.getByRole('table', { name: 'Your course registrations' })).toContainText('Registered');
});

test('a paid early drop leaves account credit until a separately authorized recorded refund', async ({ page }) => {
    await start(page);
    await register(page);
    const initial = await facts(page);
    const accountPath = `/sis/accounts/${initial.account_id}`;
    const staff = { 'X-Fictional-Staff': '1' };
    const account = async () => {
        const response = await page.request.get(`${accountPath}/`, { headers: { Accept: 'application/json', ...staff } });
        expect(response.status()).toBe(200);
        return response.json();
    };
    const payment = await post(page, `${accountPath}/entries/review/`, {
        type: 'payment', amount_minor: 10000, currency: 'USD', position: (await account()).position,
        reason: 'Fictional payment already received.', payment_method: 'cash', payment_reference: 'FICT-BROWSER-PAYMENT',
    }, staff);
    expect(payment.status()).toBe(200);
    const paid = await post(page, `${accountPath}/entries/commit/`, { review_token: (await payment.json()).review_token }, staff);
    expect(paid.status()).toBe(200);
    const paymentId = (await paid.json()).operation_id;
    expect((await facts(page)).balance_minor).toBe(0);
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(dialog).toBeHidden();
    expect(await facts(page)).toMatchObject({ credits: 0, balance_minor: -10000 });
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('cash refund');
    const refundPath = `${accountPath}/entries/${paymentId}/refund`;
    const refundInput = {
        amount_minor: 2500, currency: 'USD', position: (await account()).position,
        reason: 'Fictional completed partial refund.', payment_method: 'check', payment_reference: 'FICT-BROWSER-REFUND',
    };
    expect((await post(page, `${refundPath}/review/`, refundInput)).status()).toBe(403);
    const refund = await post(page, `${refundPath}/review/`, refundInput, staff);
    expect(refund.status()).toBe(200);
    const original = { review_token: (await refund.json()).review_token };
    const refunded = await post(page, `${refundPath}/commit/`, original, staff);
    expect(refunded.status()).toBe(200);
    expect((await facts(page)).balance_minor).toBe(-7500);
    await register(page);
    expect((await facts(page)).balance_minor).toBe(2500);
    const beforeRetry = await facts(page);
    expect((await post(page, `${refundPath}/commit/`, original, staff)).status()).toBe(200);
    expect(await facts(page)).toEqual(beforeRetry);
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('$25.00');
});
