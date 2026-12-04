const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const drawer = page => page.locator('#drawer-body');
const dialog = page => page.locator('#campus-dialog');
test.use({ timezoneId: 'UTC' });

async function issued(page) {
    const ids = await start(page, '?payment_plan=1');
    await page.clock.setFixedTime(new Date('2026-08-10T17:00:00Z'));
    await register(page);
    expect(await facts(page)).toMatchObject({ credits: 1, balance_minor: null });
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click();
    const reply = page.waitForResponse(r => /\/sis\/tuition\/bills\/[^/]+\/$/.test(new URL(r.url()).pathname));
    await drawer(page).getByRole('button', { name: 'Review term bill', exact: true }).click();
    const bill = await (await reply).json();
    await drawer(page).getByRole('button', { name: 'Review and issue invoice', exact: true }).click();
    await page.getByLabel('Invoice due date', { exact: false }).fill('2026-08-31');
    await page.getByLabel('Reason for this billing decision', { exact: false }).fill('Fictional invoice after actual registration.');
    await drawer(page).getByRole('button', { name: 'Review billing decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Confirm billing decision', exact: true }).click();
    await expect(drawer(page)).toContainText('INV-');
    const printed = drawer(page).getByRole('link', { name: /print/i });
    const originalInvoice = await (await page.request.get(await printed.getAttribute('href'))).text();
    expect((await facts(page)).balance_minor).toBe(40000);
    return { ...ids, bill: bill.id, originalInvoice, print: await printed.getAttribute('href') };
}

async function ownerPlan(page) {
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    await dialog(page).getByRole('button', { name: 'Payment plan', exact: true }).click();
}

async function request(page, note = 'Fictional private installment request.') {
    await dialog(page).getByRole('button', { name: 'Request a payment plan', exact: true }).click();
    await page.getByLabel('Preferred number of installments', { exact: true }).fill('3');
    await page.getByLabel('Preferred first payment date', { exact: true }).fill('2026-08-31');
    await page.getByLabel('Note for the finance team', { exact: true }).fill(note);
    await dialog(page).getByRole('button', { name: 'Send payment plan request', exact: true }).click();
}

async function staffRequest(page) {
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click();
    await drawer(page).getByRole('button', { name: 'Payment plan requests', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'View payment plan', exact: true }).click();
}

async function arrangement(page) {
    await drawer(page).getByRole('button', { name: 'Review an arrangement for this request', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Load current eligible charges', exact: true }).click();
    await expect(page.getByRole('spinbutton', { name: 'Installment amount', exact: true })).toHaveCount(2);
    await page.getByLabel('Reason for this payment plan decision', { exact: false }).fill('Fictional reviewed two-installment arrangement.');
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
}

test('an owner request becomes a reviewed arrangement with exact recovery and conservative payment coverage', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const ids = await issued(page);
    await ownerPlan(page);
    const invoiced = await facts(page);
    await request(page);
    await expect(dialog(page)).toContainText('Awaiting staff review');
    await expect(dialog(page)).toContainText('Fictional private installment request.');
    await expect(dialog(page).locator('script')).toHaveCount(0);
    const requested = await facts(page);
    expect(requested.financial_digest).toBe(invoiced.financial_digest);
    await staffRequest(page);
    await arrangement(page);
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    let original, receipt, lost = false;
    await page.route('**/sis/tuition/plans/confirm/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!lost) {
            lost = true; original = command;
            const response = await route.fetch();
            expect(response.status()).toBe(200); receipt = await response.json();
            return route.abort('failed');
        }
        expect(JSON.stringify(command) === JSON.stringify(original)).toBe(true);
        await route.continue();
    });
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    const retry = drawer(page).getByRole('button', { name: 'Retry original payment plan decision', exact: true });
    await expect(retry).toBeEnabled();
    await expect(page.getByLabel('Reason for this payment plan decision', { exact: false })).toBeDisabled();
    const accepted = await facts(page);
    expect(accepted.financial_digest).toBe(invoiced.financial_digest);
    await retry.click();
    await expect(drawer(page)).toContainText('Accepted');
    expect(await facts(page)).toEqual(accepted);
    const accountPath = `/sis/accounts/${invoiced.account_id}`;
    const account = await (await page.request.get(`${accountPath}/`)).json();
    const payment = await post(page, `${accountPath}/entries/review/`, {
        type: 'payment', amount_minor: 15000, currency: 'USD', position: account.position,
        reason: 'Fictional cash already received at student accounts.', payment_method: 'cash',
        payment_reference: 'FICT-PLAN-CASH',
    }, staff);
    expect(payment.status()).toBe(200);
    const paymentCommand = { review_token: (await payment.json()).review_token };
    expect((await post(page, `${accountPath}/entries/commit/`, paymentCommand, staff)).status()).toBe(200);
    const paid = await facts(page);
    expect(paid).toMatchObject({ balance_minor: 25000, persons: invoiced.persons,
        students: invoiced.students, credit_id: invoiced.credit_id, enrollment_id: invoiced.enrollment_id });
    expect((await post(page, `${accountPath}/entries/commit/`, paymentCommand, staff)).status()).toBe(200);
    expect(await facts(page)).toEqual(paid);
    await ownerPlan(page);
    const status = await page.request.get(`/portal/api/tuition/plans/bills/${ids.bill}/`);
    expect(status.headers()['cache-control']).toContain('no-store');
    const plan = await status.json();
    expect(plan.request.status).toBe('accepted');
    expect(plan.plan).toMatchObject({ scheduled_minor: 30000, current_minor: 25000,
        installments: [{ minor: 15000, covered_minor: 5000, outstanding_minor: 10000 },
            { minor: 15000, covered_minor: 0, outstanding_minor: 15000 }] });
    expect(plan.account_id).toBeUndefined();
    expect(JSON.stringify(plan)).not.toContain('Fictional reviewed two-installment arrangement.');
    await expect(dialog(page)).toContainText('$250.00');
    await expect(dialog(page)).toContainText('Covered by account activity');
    expect(await facts(page)).toEqual(paid);
    const outsider = await page.request.get(`/portal/api/tuition/plans/bills/${ids.bill}/`,
        { headers: { 'X-Fictional-Outsider': '1' } });
    expect(outsider.status()).toBe(403);
    expect(outsider.headers()['cache-control']).toContain('no-store');
    expect((await post(page, '/sis/tuition/plans/confirm/', original)).status()).toBe(403);
    expect(await facts(page)).toEqual(paid);
    await page.setExtraHTTPHeaders(staff);
    expect(await (await post(page, '/sis/tuition/plans/confirm/', original, staff)).json()).toEqual(receipt);
    await page.unroute('**/sis/tuition/plans/confirm/');
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click();
    await drawer(page).getByRole('button', { name: 'All term bills and invoices', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Review term bill', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Payment plan', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Cancel payment plan', exact: true }).click();
    await page.getByLabel('Reason for this payment plan decision', { exact: false }).fill('Fictional separate cancellation after payment.');
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page)).toContainText('Cancelled');
    const cancelled = await facts(page);
    expect(cancelled.financial_digest).toBe(paid.financial_digest);
    expect(await (await post(page, '/sis/tuition/plans/confirm/', original, staff)).json()).toEqual(receipt);
    expect(await facts(page)).toEqual(cancelled);
    expect(await (await page.request.get(ids.print)).text()).toBe(ids.originalInvoice);
    expect(await facts(page)).toEqual(cancelled);
    await ownerPlan(page);
    await expect(dialog(page)).toContainText('Cancelled');
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('a lost owner request recovers its original instruction and a staff decline returns a private explanation', async ({ page }) => {
    const ids = await issued(page);
    await ownerPlan(page);
    const before = await facts(page);
    let original, lost = false;
    await page.route('**/portal/api/tuition/plans/bills/*/request/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!lost) {
            lost = true; original = command;
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            return route.abort('failed');
        }
        expect(JSON.stringify(command) === JSON.stringify(original)).toBe(true);
        await route.continue();
    });
    await request(page);
    await expect(page.getByLabel('Note for the finance team', { exact: true })).toBeDisabled();
    const requested = await facts(page);
    await dialog(page).getByRole('button', { name: 'Retry original payment plan request', exact: true }).click();
    await expect(dialog(page)).toContainText('Awaiting staff review');
    expect(await facts(page)).toEqual(requested);
    expect(requested.financial_digest).toBe(before.financial_digest);
    await staffRequest(page);
    await drawer(page).getByRole('button', { name: 'Decline payment plan request', exact: true }).click();
    await page.getByLabel('Explanation for the student', { exact: false }).fill('Fictional shared explanation: contact student accounts.');
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page)).toContainText('Declined');
    const declined = await facts(page);
    expect(declined.financial_digest).toBe(before.financial_digest);
    await ownerPlan(page);
    await expect(dialog(page)).toContainText('Fictional shared explanation: contact student accounts.');
    await expect(dialog(page)).toContainText('No payment plan has been activated.');
    const path = `/portal/api/tuition/plans/bills/${ids.bill}/request/`;
    expect((await post(page, path, original)).status()).toBe(200);
    expect(await facts(page)).toEqual(declined);
    const withoutCsrf = await post(page, path, original, { 'X-CSRF-Token': '' });
    expect(withoutCsrf.status()).toBe(403);
    expect((await post(page, path, original, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect(await facts(page)).toEqual(declined);
    await page.unroute('**/portal/api/tuition/plans/bills/*/request/');
    await request(page, 'Fictional later request after the shared explanation.');
    await expect(dialog(page)).toContainText('Awaiting staff review');
    const laterRequest = await facts(page);
    expect((await post(page, path, original)).status()).toBe(200);
    expect(await facts(page)).toEqual(laterRequest);
    await page.reload();
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    await dialog(page).getByRole('button', { name: 'Payment plan', exact: true }).click();
    await expect(dialog(page)).toContainText('Fictional later request after the shared explanation.');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
