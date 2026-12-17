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

test('staff recover an exact payment plan publication after a lost reply and later revision', async ({ page }) => {
    await start(page, '?payment_plan=1');
    expect((await page.request.post('/fixture/account-authority/?ledger=1&restore=1')).status()).toBe(200);
    const before = await facts(page);
    const base = '/sis/tuition/plans/';
    const openTemplates = async () => {
        await page.goto('/admin/workspace/accounts/');
        await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click();
        await drawer(page).getByRole('button', { name: 'Payment plan templates', exact: true }).click();
    };
    await page.setExtraHTTPHeaders(staff);
    await openTemplates();
    const button = name => drawer(page).getByRole('button', { name, exact: true });
    await button('Create payment plan template').click();
    await drawer(page).getByRole('textbox', { name: 'Plan name', exact: true }).fill('Fictional original publication');
    await drawer(page).getByLabel('Reason for this payment plan decision').fill('Fictional reviewed original template.');
    const reviewed = page.waitForResponse(response => response.url().endsWith(base + 'template/review/'));
    await button('Review payment plan decision').press('Enter');
    const { operation_id: operation } = await (await reviewed).json();
    await expect(drawer(page)).toContainText(operation);
    let saved, confirmations = 0;
    await page.route(`**${base}confirm/`, async route => {
        ++confirmations;
        const result = await route.fetch();
        expect(result.status()).toBe(200);
        saved = await result.json();
        await route.abort('failed');
    });
    await button('Confirm payment plan decision').press('Enter');
    await expect(button('Check saved payment plan receipt')).toBeEnabled();
    await button('Check saved payment plan receipt').press('Enter');
    await expect(drawer(page).getByRole('heading', { name: 'Original payment plan publication', exact: true })).toBeFocused();
    await expect(drawer(page)).toContainText('Fictional original publication');
    expect(confirmations).toBe(1);
    await page.unroute(`**${base}confirm/`);

    const revised = await post(page, base + 'template/review/', {
        id: saved.id, version: 1, name: 'Fictional revised publication', currency: 'USD',
        term_tuition: true, term_fee: false, section_fee: false, credit_fee: false,
        periods: [{ due_day: 75, basis_points: 10000 }], reason: 'Fictional reviewed new installments.',
    }, staff);
    expect(revised.status()).toBe(200);
    expect((await post(page, base + 'confirm/', { review_token: (await revised.json()).review_token }, staff)).status()).toBe(200);
    await openTemplates();
    await drawer(page).locator('summary').filter({ hasText: /^Find a payment plan publication$/ }).press('Enter');
    await drawer(page).getByLabel('Payment plan reference', { exact: true }).fill(operation);
    await button('Check saved payment plan receipt').press('Enter');
    await expect(drawer(page)).toContainText('Fictional original publication');
    await expect(drawer(page).getByRole('heading', { name: 'Current payment plan settings', exact: true })).toBeVisible();
    await expect(drawer(page)).toContainText('Fictional revised publication');
    await expect(drawer(page)).not.toContainText('Fictional reviewed original template.');
    const after = await facts(page);
    expect(after.financial_digest).toBe(before.financial_digest);
    expect(after.balance_minor).toBe(before.balance_minor);
});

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
    const retry = drawer(page).getByRole('button', { name: 'Retry original request', exact: true });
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
    await expect(dialog(page)).toContainText('The original invoice may show different amounts and due dates.');
    const openInvoice = dialog(page).getByRole('button', { name: 'Open original invoice', exact: true });
    const invoicePath = `/portal/api/tuition/invoices/${plan.plan.sources[0].invoice_id}/`;
    const invoiceRead = page.waitForResponse(r => new URL(r.url()).pathname === invoicePath);
    await openInvoice.focus();
    await page.keyboard.press('Enter');
    const originalRead = await invoiceRead;
    expect(originalRead.headers()['cache-control']).toContain('no-store');
    expect(await originalRead.json()).toMatchObject({ bill_id: ids.bill, total_minor: 40000, due_on: '2026-08-31' });
    await expect(dialog(page)).toContainText('$400.00');
    const planPath = `/portal/api/tuition/plans/bills/${ids.bill}/`;
    await page.route(`**${planPath}`, route => route.fulfill({ status: 503 }), { times: 1 });
    await dialog(page).getByRole('button', { name: 'Back to payment plan', exact: true }).click();
    const retryRead = dialog(page).getByRole('button', { name: /retry/i });
    await expect(retryRead).toBeVisible();
    await expect(dialog(page)).not.toContainText('$400.00');
    await retryRead.focus();
    await page.keyboard.press('Enter');
    await expect(openInvoice).toBeFocused();
    await expect(dialog(page)).toContainText('$250.00');
    expect((await page.request.get(invoicePath, { headers: { 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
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
    await dialog(page).getByRole('button', { name: 'Retry original request', exact: true }).click();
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

const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
async function json(page,path,data,headers = staff) {
    const response = data === undefined ? await page.request.get(path,{headers}) : await post(page,path,data,headers);
    expect(response.status(),path).toBe(200); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
test('an accepted owner request survives an unavailable current read after genuine decline and a newer request',async ({page}) => {
    const errors = []; page.on('pageerror',error => errors.push(error.message)); const ids = await issued(page); await ownerPlan(page);
    const originalFacts = await facts(page), owner = `/portal/api/tuition/plans/bills/${ids.bill}/`, office = `/sis/tuition/plans/bills/${ids.bill}/`;
    let command, receipt, interrupt = false, attempts = 0, later;
    await page.route('**' + owner,async route => {
        if (interrupt) {interrupt = false;return route.fulfill({status:409,json:{error:'Fictional required current read interrupted.'}});}
        await route.continue();
    });
    await page.route('**' + owner + 'request/',async route => {
        const value = payload(route.request());
        if (++attempts === 1) {
            command = value; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            const current = await json(page,office), decline = await json(page,office + 'decline/',{request_id:current.request.request_id,
                version:current.request.version,reason:'Fictional separate later decision with a shared explanation.'});
            await json(page,'/sis/tuition/plans/confirm/',{review_token:decline.review_token});
            const fresh = await json(page,owner,undefined,{});
            later = {operation_id:fresh.request_operation_id,version:fresh.request.version,installment_count:4,first_due_on:'2026-09-15',note:'Fictional genuinely newer request.'};
            await json(page,owner + 'request/',later,{}); interrupt = true; return route.fulfill({response});
        }
        expect(value).toEqual(command); await route.continue();
    });
    await request(page,'  Fictional exact original owner note.\nRetain both lines.  ');
    const retry = dialog(page).getByRole('button',{name:'Retry original request',exact:true}); await expect(retry).toBeEnabled();
    await expect(dialog(page).getByLabel('Note for the finance team',{exact:true})).toBeDisabled();
    await expect(dialog(page).getByRole('button',{name:'Refresh payment plan details',exact:true})).toBeDisabled();
    await page.keyboard.press('Escape'); await page.locator('#campus-dialog [data-bs-dismiss="modal"]').click(); await expect(dialog(page)).toBeVisible();
    const beforeRetry = await facts(page); expect(beforeRetry.financial_digest).toBe(originalFacts.financial_digest);
    await retry.press('Enter'); await expect(dialog(page)).toContainText(later.note); expect(attempts).toBe(2);
    expect(await facts(page)).toEqual(beforeRetry); expect((await json(page,owner,undefined,{})).request.status).toBe('pending');
    expect(await json(page,owner + 'request/',command,{})).toEqual(receipt); expect(await facts(page)).toEqual(beforeRetry);
    expect((await post(page,owner + 'request/',command,{'X-CSRF-Token':''})).status()).toBe(403);
    expect((await post(page,owner + 'request/',command,{'X-Fictional-Outsider':'1'})).status()).toBe(403);
    await page.setExtraHTTPHeaders(staff); expect(await (await page.request.get(ids.print)).text()).toBe(ids.originalInvoice);
    expect(await facts(page)).toEqual(beforeRetry); expect(errors).toEqual([]);
});
test('an accepted arrangement recovers its original proof after later cancellation and preserves actual payment coverage',async ({page}) => {
    const errors = []; page.on('pageerror',error => errors.push(error.message)); const ids = await issued(page);
    await ownerPlan(page); await request(page); await staffRequest(page); await arrangement(page);
    const path = `/sis/tuition/plans/bills/${ids.bill}/`; let command, receipt, interrupt = false, attempts = 0;
    await page.route('**' + path,async route => {
        if (interrupt) {interrupt = false;return route.fulfill({status:409,json:{error:'Fictional interrupted current arrangement read.'}});}
        await route.continue();
    });
    await page.route('**/sis/tuition/plans/confirm/',async route => {
        const value = payload(route.request());
        if (++attempts === 1) {
            command = value; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            const current = await json(page,path), cancel = await json(page,path + 'cancel/',{version:current.version,
                reason:'Fictional separate cancellation after original arrangement acceptance.'});
            await json(page,'/sis/tuition/plans/confirm/',{review_token:cancel.review_token}); interrupt = true; return route.fulfill({response});
        }
        expect(value).toEqual(command); await route.continue();
    });
    await drawer(page).getByRole('button',{name:'Confirm payment plan decision',exact:true}).click();
    const retry = drawer(page).getByRole('button',{name:'Retry original request',exact:true}); await expect(retry).toBeEnabled();
    await expect(page.getByLabel('Reason for this payment plan decision',{exact:false})).toBeDisabled();
    await page.keyboard.press('Escape'); await page.getByRole('button',{name:'Close record',exact:true}).click(); await expect(drawer(page)).toBeVisible();
    const beforeRetry = await facts(page); await retry.press('Enter'); await expect(drawer(page)).toContainText('Cancelled');
    expect(attempts).toBe(2); expect(await facts(page)).toEqual(beforeRetry);
    expect(await json(page,'/sis/tuition/plans/confirm/',command)).toEqual(receipt); expect(await facts(page)).toEqual(beforeRetry);
    const accountPath = `/sis/accounts/${beforeRetry.account_id}/`, account = await json(page,accountPath);
    const payment = await json(page,accountPath + 'entries/review/',{type:'payment',amount_minor:15000,currency:'USD',position:account.position,
        reason:'Fictional received payment after separately cancelled installments.',payment_method:'cash',payment_reference:'FICT-CANCELLED-PLAN'});
    await json(page,accountPath + 'entries/commit/',{review_token:payment.review_token}); const paid = await facts(page);
    expect(paid.balance_minor).toBe(25000); expect(paid.credit_id).toBe(beforeRetry.credit_id); expect(paid.enrollment_id).toBe(beforeRetry.enrollment_id);
    expect(await (await page.request.get(ids.print)).text()).toBe(ids.originalInvoice);
    await ownerPlan(page); await expect(dialog(page)).toContainText('Cancelled'); await expect(dialog(page)).toContainText('$250.00');
    await expect(dialog(page)).toContainText('Scheduled amount before cancellation: $300.00');
    await expect(dialog(page)).toContainText('This installment schedule has ended.');
    await expect(dialog(page)).not.toContainText('To pay an installment');
    const billPath = `/portal/api/tuition/bills/${ids.bill}/`;
    await page.route('**' + billPath, route => route.abort('failed'), { times: 1 });
    await dialog(page).getByRole('button', { name: 'Back to term bill', exact: true }).press('Enter');
    await expect(dialog(page).getByRole('alert')).toBeFocused();
    const billRead = page.waitForResponse(response => new URL(response.url()).pathname === billPath);
    await dialog(page).getByRole('button', { name: 'Retry billing read', exact: true }).press('Enter');
    expect((await (await billRead).json()).id).toBe(ids.bill);
    await expect(dialog(page)).toContainText('INV-');
    await expect(dialog(page).getByRole('button', { name: 'Payment plan', exact: true })).toBeFocused();
    expect(await facts(page)).toEqual(paid); expect(errors).toEqual([]);
});

test('payment plan request privacy follows the selected arrangement and rejects another student on refresh', async ({ page }) => {
    test.setTimeout(180000);
    const ids = await issued(page);
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice' });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    await ownerPlan(page);
    await request(page);
    await expect(dialog(page)).toContainText('Awaiting staff review');
    const before = await facts(page);
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click();
    const scope = drawer(page);
    await scope.getByRole('button', { name: 'Payment plan requests', exact: true }).click();
    const notice = scope.getByRole('region', { name: 'Student directory privacy' });
    const restricted = () => expect(notice).toContainText('FERPA directory restriction recorded');
    await scope.getByRole('button', { name: /^Check directory privacy for / }).press('Enter');
    await restricted();
    await scope.getByRole('button', { name: 'View payment plan', exact: true }).click();
    await expect(scope).toContainText('Fictional private installment request.');
    await restricted();
    await arrangement(page);
    await restricted();
    await page.route('**/plans/bills/*/', async route => {
        const response = await route.fetch();
        await route.fulfill({ json: { ...await response.json(), student_id: ids.section, student_label: 'Unrelated fictional student' } });
    }, { times: 1 });
    await scope.getByRole('button', { name: /Refresh.*details/i }).click();
    await expect(scope).toContainText('Private workflow details have been cleared');
    await expect(scope).not.toContainText('Unrelated fictional student');
    await expect(scope).not.toContainText('FERPA directory restriction recorded');
    await expect(scope.locator('textarea')).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
});

test('payment plan receipts survive a decline, new request, arrangement and cancellation without repeating commands', async ({ page }) => {
    test.setTimeout(210000);
    const ids = await issued(page), before = await facts(page);
    const staffPath = '/sis/tuition/plans/', ownerPath = '/portal/api/tuition/plans/bills/' + ids.bill + '/';
    const decision = staffPath + 'confirm/', submit = ownerPath + 'request/';
    const button = (root, name) => root.getByRole('button', { name, exact: true });
    const staffRoot = drawer(page), ownerRoot = dialog(page);
    let writes = 0;
    page.on('request', req => { if ([submit, decision].includes(new URL(req.url()).pathname)) writes++; });
    async function recover(root, title) {
        const owner = root === ownerRoot;
        const path = owner ? ownerPath : staffPath + 'bills/' + ids.bill + '/';
        await page.route('**' + (owner ? submit : decision), async route => {
            expect((await route.fetch()).status()).toBe(200);
            await route.abort('failed');
        }, { times: 1 });
        if (owner) await request(page);
        else await button(root, 'Confirm payment plan decision').press('Enter');
        const check = button(root, 'Check saved payment plan receipt');
        await expect(check).toBeVisible();
        const operation = await root.locator('code').last().textContent();
        await page.route('**' + path + 'receipt/', route => route.abort('failed'), { times: 1 });
        await check.press('Enter');
        await expect(root.getByText(/receipt could not be confirmed/)).toBeFocused();
        const reading = page.waitForResponse('**' + path + 'receipt/');
        await check.press('Enter');
        const response = await reading;
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        const { receipt } = await response.json();
        expect(receipt).toMatchObject({ operation_id: operation, bill_id: ids.bill });
        for (const key of ['note', 'decision_note', 'actor', 'reason', 'account_id']) expect(receipt).not.toHaveProperty(key);
        if (owner) expect(receipt).not.toHaveProperty('student_id');
        await expect(root.getByRole('heading', { name: title })).toBeFocused();
        await button(root, 'Back to payment plan').click();
        return operation;
    }
    async function reopen(root, operation, title) {
        await root.locator('summary').filter({ hasText: 'Find payment plan receipt' }).click();
        const input = root.getByLabel('Payment plan reference');
        await input.fill(operation.toLowerCase());
        await input.press('Enter');
        await expect(root.getByRole('heading', { name: title })).toBeFocused();
        await expect(root).toContainText(operation);
        const path = root === ownerRoot ? ownerPath : staffPath + 'bills/' + ids.bill + '/';
        await page.route('**' + path, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
        await button(root, 'Check current payment plan').press('Enter');
        await expect(root.getByRole('alert')).toBeFocused();
        await expect(root.getByRole('heading', { name: title })).toBeVisible();
        await button(root, 'Check current payment plan').press('Enter');
        const current = root.getByRole('region', { name: 'Current payment plan', exact: true });
        await expect(current).toContainText('Cancelled');
        await expect(current).not.toContainText('Fictional reason for declining.');
        if (root === ownerRoot) await expect(current).toContainText('Latest request is a separate submission');
        await expect(root.getByRole('heading', { name: title })).toBeVisible();
        await button(root, 'Back to payment plan').click();
    }
    await ownerPlan(page);
    const original = await recover(ownerRoot, 'Request submission confirmed');
    await staffRequest(page);
    await button(staffRoot, 'Decline payment plan request').click();
    await page.getByLabel('Explanation for the student', { exact: false }).fill('Fictional reason for declining.');
    await button(staffRoot, 'Review payment plan decision').click();
    const decline = await recover(staffRoot, 'Request decline confirmed');
    await ownerPlan(page);
    await request(page, 'Fictional later request.');
    await expect(ownerRoot).toContainText('Awaiting staff review');
    await staffRequest(page);
    await arrangement(page);
    const plan = await recover(staffRoot, 'Arrangement recorded');
    await button(staffRoot, 'Cancel payment plan').click();
    await page.getByLabel('Reason for this payment plan decision', { exact: false }).fill('Fictional cancellation.');
    await button(staffRoot, 'Review payment plan decision').click();
    const cancel = await recover(staffRoot, 'Cancellation recorded');
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click();
    for (const name of ['All term bills and invoices', 'Review term bill', 'Payment plan']) await button(staffRoot, name).click();
    await reopen(staffRoot, plan, 'Arrangement recorded');
    await reopen(staffRoot, decline, 'Request decline confirmed');
    await reopen(staffRoot, cancel, 'Cancellation recorded');
    await staffRoot.locator('summary').filter({ hasText: 'Find payment plan receipt' }).click();
    await staffRoot.getByLabel('Payment plan reference').fill(plan);
    await staffRoot.getByLabel('Payment plan reference').press('Enter');
    await expect(staffRoot.getByRole('heading', { name: 'Arrangement recorded' })).toBeFocused();
    await page.route('**' + staffPath + 'bills/' + ids.bill + '/', async route => {
        const current = await route.fetch();
        await route.fulfill({ response: current, json: { ...await current.json(), student_id: ids.bill } });
    }, { times: 1 });
    await button(staffRoot, 'Check current payment plan').press('Enter');
    await expect(staffRoot.getByRole('heading', { name: 'Arrangement recorded' })).toHaveCount(0);
    await expect(staffRoot.getByRole('region', { name: 'Current payment plan' })).toHaveCount(0);
    await ownerPlan(page);
    await reopen(ownerRoot, original, 'Request submission confirmed');
    await expect(ownerRoot).toContainText('Cancelled');
    const data = { operation_id: original };
    for (const headers of [{ 'X-Fictional-Outsider': '1' }, { 'X-CSRF-Token': '' }]) {
        expect((await post(page, ownerPath + 'receipt/', data, headers)).status()).toBe(403);
    }
    expect(writes).toBe(5);
    expect((await facts(page)).financial_digest).toBe(before.financial_digest);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
