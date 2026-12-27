const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction, workspaceTool } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional private external completion evidence.';
const reference = 'Fictional completed receipt reference.';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const identity = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id,
    credit: f.credit_id, account: f.account_id, balance: f.balance_minor, financial: f.financial_digest });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function openPersonFees(page) {
    await page.goto('/admin/workspace/people/');
    await page.locator('#directory-search').fill('Fictional'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(page, 'Application and transcript fees');
}
async function feeView(page, assessment = null) {
    await openPersonFees(page);
    if (assessment) {
        const field = body(page).getByLabel('Fee assessment reference', { exact: true });
        await field.fill(assessment.toLowerCase());
        await field.press('Enter');
        await expect(button(page, 'Back to fees')).toBeVisible();
        await expect(body(page)).toContainText(assessment);
    }
    await button(page, 'View fee').click();
    await expect(body(page)).toContainText('Quoted fee');
}
async function setup(page) {
    const ids = await start(page, '?fees=1'); await register(page);
    const before = await facts(page); expect(before).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 });
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('$25.00');
    expect((await json(page, '/portal/api/transcript-context/', undefined, {})).transcript_requests).toEqual([]);
    const fees = await json(page, '/portal/api/service-fees/page/', { purpose: 'transcript', person_id: ids.person }, {});
    expect(fees.items).toHaveLength(1); const fee = fees.items[0].fee_id;
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await feeView(office);
    return { ids, before, fee, base: `/sis/service-fees/${fee}/`, office };
}
async function review(page, action, amount = null, payment = null, receiptReference = reference) {
    await button(page, { payment: 'Record received payment', waive: 'Review fee waiver', void_waiver: 'Correct a mistaken waiver', refund: 'Record completed refund' }[action]).click();
    if (amount !== null) await body(page).getByLabel('Amount', { exact: false }).fill(amount);
    if (action === 'payment') await body(page).getByLabel('Payment method', { exact: false }).selectOption('check');
    if (action === 'refund') await body(page).locator('select[name="payment_id"]').selectOption(payment);
    if (['payment', 'refund'].includes(action)) await body(page).getByLabel(action === 'payment' ? 'Receipt reference' : 'Completed refund reference', { exact: false }).fill(receiptReference);
    await body(page).getByLabel('Reason', { exact: false }).fill(reason);
    await button(page, 'Review decision').click(); await expect(button(page, 'Confirm decision')).toBeVisible();
}
async function confirm(page, base, recovery = null) {
    let command, receipt, attempts = 0, failRead = false;
    if (recovery === 'current') await page.route('**' + base, async route => {
        if (failRead) { failRead = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current read.' } }); }
        await route.continue();
    });
    await page.route('**' + base + 'confirm/', async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            command = data; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            if (recovery === 'lost') return route.abort('failed');
            failRead = recovery === 'current'; return route.fulfill({ response });
        }
        expect(data).toEqual(command); await route.continue();
    });
    await button(page, 'Confirm decision').click();
    if (recovery) {
        const retry = button(page, recovery === 'current' ? 'Reload current fee' : 'Check recorded fee decision'); await expect(retry).toBeEnabled();
        await expect(button(page, 'Back to fee')).toBeDisabled();
        await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible();
        await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    }
    await expect(button(page, 'Confirm decision')).toHaveCount(0); await expect(body(page)).toContainText('Quoted fee');
    await page.unroute('**' + base + 'confirm/'); if (recovery === 'current') await page.unroute('**' + base);
    expect(attempts).toBe(1); return { command, receipt };
}
async function accept(page, fee) {
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('pending');
    const requests = (await json(page, '/portal/api/transcript-context/', undefined, {})).transcript_requests;
    expect(requests).toHaveLength(1); expect(requests[0].id).toBe(fee); return requests[0];
}
async function artifacts(page, base, id) {
    const path = `${base}documents/${id}/`;
    const html = await page.request.get(path + 'view/', { headers: staff });
    expect(html.status()).toBe(200); expect(html.headers()['cache-control']).toContain('no-store');
    const pdf = await post(page, path + 'pdf/', {}, staff); expect(pdf.status()).toBe(200);
    const bytes = await pdf.body(); expect(bytes.subarray(0, 5).toString()).toBe('%PDF-');
    return { html: await html.body(), pdf: bytes };
}
async function minimized(page, fee) {
    const owner = await json(page, `/portal/api/service-fees/${fee}/`, undefined, {});
    expect(JSON.stringify(owner)).not.toContain(reason); expect(JSON.stringify(owner)).not.toContain(reference);
    const history = await json(page, `/portal/api/service-fees/${fee}/history/`, {}, {});
    expect(JSON.stringify(history)).not.toContain(reason); expect(JSON.stringify(history)).not.toContain(reference);
    return owner;
}

test('a lost fee policy save refreshes the published figures and preserves the outstanding quote', async ({ page }) => {
    const { office, fee } = await setup(page);
    expect((await office.request.post('/fixture/fee-authority/?configure=1&restore=1')).status()).toBe(200);
    const recorded = await minimized(page, fee);
    const before = await facts(page);
    await office.goto('/admin/workspace/applications/');
    await workspaceTool(office, 'Service fee policies');
    const form = body(office).locator('form').last();
    await form.getByLabel('Amount', { exact: false }).fill('30.00');
    let writes = 0;
    await office.route('**/sis/service-fees/policies/transcript/', async route => {
        ++writes;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    });
    await form.getByRole('button', { name: 'Save policy', exact: true }).press('Enter');
    await form.getByRole('button', { name: 'Refresh current fee policy', exact: true }).press('Enter');
    await expect(form).toContainText('The current fee policy matches this draft.');
    await expect(form).toContainText('Current fee policy · $30.00');
    expect(writes).toBe(1);
    const outstanding = await minimized(page, fee);
    expect(outstanding.policy).toEqual(recorded.policy);
    expect(outstanding.policy_changed).toBe(true);
    expect(identity(await facts(page))).toEqual(identity(before));
});

test('an outstanding transcript fee retains its quote after a fee policy change and a new request uses the new policy', async ({ page }) => {
    const { ids, office, base, fee } = await setup(page);
    const notice = 'The fee policy has changed. This assessment keeps its original amount and currency.';
    const policyPath = '/sis/service-fees/policies/';
    await json(office, policyPath, undefined, staff, 403);
    await office.request.post('/fixture/fee-authority/?configure=1&restore=1');
    const policies = await json(office, policyPath);
    expect((await minimized(page, fee)).policy_changed).toBe(false);
    await json(office, '/sis/service-fees/policies/transcript/', {
        version: policies.transcript.revision, minor: 0, currency: 'EUR', waivers: false,
    });
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    const gate = page.getByRole('region', { name: 'Payment required', exact: true });
    await expect(gate).toContainText(notice);
    await expect(gate).toContainText('$25.00');
    expect(await minimized(page, fee)).toMatchObject({ policy_changed: true, policy: { minor: 2500, currency: 'USD' } });
    expect((await json(page, '/portal/api/service-fees/page/', { purpose: 'transcript', person_id: ids.person }, {}))
        .items.map(item => item.fee_id)).toEqual([fee]);
    await feeView(office);
    await expect(body(office)).toContainText(notice);
    await review(office, 'payment', '25');
    await confirm(office, base);
    await accept(page, fee);
    const newQuote = await json(page, '/portal/api/service-fees/prepare/', { purpose: 'transcript', student_id: ids.student }, {});
    expect(newQuote).toEqual({ required: false, fee_id: null, cleared: true });
    expect((await minimized(page, fee)).applied_to).toBe(fee);
});

test('staff reassess an unused quote in a new currency and retain both quotes after payment and acceptance', async ({ page }) => {
    const { office, base, fee, before } = await setup(page);
    const draft = await page.context().newPage();
    await draft.setExtraHTTPHeaders(staff);
    await feeView(draft, fee);
    await review(draft, 'payment', '10');
    const earlier = await page.context().newPage();
    await earlier.goto('/portal/student/transcripts/?fee=' + fee);
    await expect(earlier.locator('#campus-service-content')).toContainText('$25.00');
    await office.request.post('/fixture/fee-authority/?configure=1&restore=1');
    const policies = await json(office, '/sis/service-fees/policies/');
    await json(office, '/sis/service-fees/policies/transcript/', {
        version: policies.transcript.revision, minor: 1200, currency: 'EUR', waivers: false,
    });
    await feeView(office, fee);
    await button(office, 'Review fee reassessment').click();
    await body(office).getByLabel('Reason', { exact: false }).fill('Fictional reviewed change to the current policy.');
    await button(office, 'Review decision').click();
    await expect(body(office)).toContainText('Previous quote');
    await expect(body(office)).toContainText('New quote');
    await expect(body(office)).toContainText('€12.00');
    const saved = await confirm(office, base, 'lost');
    await expect(body(office)).toContainText('€12.00');
    await button(draft, 'Back to fee').press('Enter');
    await expect(body(draft).getByRole('alert').filter({ hasText: 'The assessed fee changed' })).toBeFocused();
    const oldPayment = body(draft).getByRole('region', { name: 'Unsubmitted draft under the previous quote' });
    await expect(oldPayment).toContainText('$10.00 · USD');
    await expect(oldPayment).not.toContainText('€10.00');
    await expect(button(draft, 'Confirm decision')).toHaveCount(0);
    await button(draft, 'Back to fee').press('Enter');
    await button(draft, 'Record received payment').press('Enter');
    await expect(body(draft).getByLabel('Amount', { exact: false })).toHaveValue('0');
    await expect(body(draft)).toContainText('€12.00');
    await expect(button(office, 'Review fee reassessment')).toHaveCount(0);
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('€12.00');
    expect(await minimized(page, fee)).toMatchObject({
        reassessed: true, policy: { minor: 1200, currency: 'EUR' }, net_minor: 0, payments: [], refunds: [],
    });
    await review(office, 'payment', '12');
    await confirm(office, base);
    await earlier.getByRole('button', { name: 'Fee decision history', exact: true }).press('Enter');
    const paymentRow = earlier.getByRole('listitem').filter({ hasText: 'Payment received' });
    await expect(paymentRow).toContainText('Fee at the time of the payment · €12.00');
    await expect(paymentRow).not.toContainText('$12.00');
    await paymentRow.getByRole('button', { name: 'View payment breakdown 3' }).press('Enter');
    await expect(earlier.getByRole('heading', { name: 'Original fee payment' })).toBeFocused();
    await expect(earlier.locator('#campus-service-content')).toContainText('€12.00');
    await earlier.close();
    const accepted = await accept(page, fee);
    expect(await minimized(page, fee)).toMatchObject({
        applied_to: accepted.id, net_minor: 1200, payments: [{ minor: 1200, currency: 'EUR' }], refunds: [],
    });
    expect(identity(await facts(page))).toEqual(identity(before));
    await page.reload();
    await page.getByRole('button', { name: 'Fee decision history', exact: true }).click();
    await expect(page.getByRole('listitem').filter({ hasText: 'Fee assessed' })).toContainText(/Fee assessed · [\d-]+ · \$25\.00/);
    await expect(body(office).locator('[data-fee-history]')).toContainText(/Fee assessed · [\d-]+ · \$25\.00/);
    await expect(page.getByRole('listitem').filter({ hasText: 'Fee reassessed' }))
        .toContainText('Previous quote $25.00 · New quote €12.00');
    await expect(page.getByRole('listitem').filter({ hasText: 'Fee reassessed' }))
        .toContainText('Remaining fee after reassessment · €12.00');
    expect(await json(office, base + 'confirm/', saved.command)).toEqual(saved.receipt);
});

test('staff reassess a manually paid unapplied fee and record the completed excess refund separately', async ({ page }) => {
    const { office, base, fee } = await setup(page);
    await review(office, 'payment', '25');
    const payment = await confirm(office, base);
    await office.request.post('/fixture/fee-authority/?configure=1&restore=1');
    const policies = await json(office, '/sis/service-fees/policies/');
    const beforeCurrencyChange = await facts(page);
    await json(office, '/sis/service-fees/policies/transcript/', {
        version: policies.transcript.revision, minor: 1500, currency: 'EUR', waivers: true,
    });
    await feeView(office, fee);
    await expect(body(office)).toContainText('Recorded payments keep their original currency. This fee cannot be reassessed.');
    const staffAmount = label => body(office).locator('.service-fee-summary').getByText(label, { exact: true })
        .locator('xpath=following-sibling::dd[1]');
    await expect(staffAmount('Quoted fee')).toHaveText('$25.00');
    await expect(staffAmount('Currently published fee')).toHaveText('€15.00 · Waivers allowed');
    await expect(button(office, 'Review fee reassessment')).toHaveCount(0);
    expect(await json(office, base)).toMatchObject({
        reassessment_block: 'currency', policy: { currency: 'USD' },
        published_policy: { currency: 'EUR', minor: 1500, waivers: true },
    });
    const ownerQuote = await minimized(page, fee);
    expect(ownerQuote).not.toHaveProperty('reassessment_block');
    expect(ownerQuote).not.toHaveProperty('published_policy');
    await json(office, base + 'review/', { action: 'reassess', details: {}, reason }, staff, 422);
    expect(identity(await facts(page))).toEqual(identity(beforeCurrencyChange));
    await json(office, '/sis/service-fees/policies/transcript/', {
        version: policies.transcript.revision + 1, minor: 1500, currency: 'USD', waivers: true,
    });
    await feeView(office, fee);
    await button(office, 'Review fee reassessment').click();
    await body(office).getByLabel('Reason', { exact: false }).fill('Fictional reviewed adjustment without a cash movement.');
    await button(office, 'Review decision').click();
    await expect(body(office)).toContainText('Excess payment after reassessment · $10.00');
    const reassessed = await confirm(office, base, 'lost');
    await expect(staffAmount('Currently published fee')).toHaveCount(0);
    expect(await minimized(page, fee)).toMatchObject({ policy: { minor: 1500 }, net_minor: 2500, refunds: [] });
    const feePage = await page.context().newPage();
    await feePage.goto('/portal/student/transcripts/?fee=' + fee);
    const summary = feePage.locator('.service-fee-summary');
    const amount = label => summary.getByText(label, { exact: true }).locator('xpath=following-sibling::dd[1]');
    await expect(amount('Quoted fee')).toHaveText('$15.00');
    await expect(amount('Total payments received')).toHaveText('$25.00');
    await expect(amount('Excess payment on this fee')).toHaveText('$10.00');
    await expect(amount('Total completed refunds')).toHaveCount(0);
    const accepted = await accept(page, fee);
    await review(office, 'refund', '10', payment.command.operation_id);
    await confirm(office, base);
    const final = await minimized(page, fee);
    expect(final).toMatchObject({ policy: { minor: 1500 }, net_minor: 1500, applied_to: accepted.id });
    expect(final.refunds).toHaveLength(1);
    await feePage.goto('/portal/student/transcripts/?fee=' + fee);
    await expect(amount('Total completed refunds')).toHaveText('$10.00');
    await expect(amount('Excess payment on this fee')).toHaveCount(0);
    await expect(amount('Quoted fee')).toHaveText('$15.00');
    await feePage.getByRole('button', { name: 'Fee decision history', exact: true }).press('Enter');
    const historical = feePage.getByRole('listitem').filter({ hasText: 'Fee reassessed' });
    await expect(historical).toContainText('Payments less refunds, account credits and returns at that time $25.00');
    await expect(historical).toContainText('Excess payment after reassessment · $10.00');
    await feePage.getByRole('button', { name: 'View payment breakdown 2', exact: true }).press('Enter');
    await expect(feePage.getByRole('heading', { name: 'Original fee payment', exact: true })).toBeFocused();
    await expect(feePage.locator('#campus-service-content')).toContainText('Fee at the time of the payment · $25.00');
    await expect(feePage.locator('#campus-service-content')).toContainText('Remaining fee after the payment · $0.00');
    await feePage.close();
    const referenceField = body(office).getByLabel('Fee decision reference', { exact: true });
    await referenceField.fill(reassessed.command.operation_id);
    await referenceField.press('Enter');
    const receipt = body(office).getByRole('heading', { name: 'Recorded fee decision', exact: true });
    await expect(receipt.locator('..')).toContainText('Excess payment after reassessment · $10.00');
    await referenceField.fill(payment.command.operation_id);
    await referenceField.press('Enter');
    await expect(receipt.locator('..')).toContainText('Fee at the time of the payment · $25.00');
    await expect(receipt.locator('..')).toContainText('Remaining fee after the payment · $0.00');
    expect(await json(office, base + 'confirm/', reassessed.command)).toEqual(reassessed.receipt);
    expect(await minimized(page, fee)).toEqual(final);
});

test('refund balances keep their own quotes through reassessment and a later refund', async ({ page }) => {
    test.setTimeout(150000);
    const { before, office, base, fee } = await setup(page);
    await review(office, 'payment', '25');
    const paid = await confirm(office, base);
    const refund = async amount => {
        await review(office, 'refund', amount, paid.command.operation_id, 'Fictional completed refund ' + amount);
        return confirm(office, base, 'lost');
    };
    const first = await refund('5');
    await office.request.post('/fixture/fee-authority/?configure=1&restore=1');
    const policies = await json(office, '/sis/service-fees/policies/');
    await json(office, '/sis/service-fees/policies/transcript/', {
        version: policies.transcript.revision, minor: 1000, currency: 'USD', waivers: true,
    });
    await feeView(office, fee);
    await button(office, 'Review fee reassessment').click();
    await body(office).getByLabel('Reason', { exact: false }).fill('Fictional updated policy.');
    await button(office, 'Review decision').click();
    await confirm(office, base);
    const second = await refund('3');
    await refund('7');
    const trace = body(office).locator('details').filter({ hasText: 'View original payment 2 · Fee decision 5' });
    await trace.locator('summary').press('Enter');
    const verifyRefunds = async host => {
        const changes = host.getByRole('list', { name: 'Refunds, account credits and bank returns for this payment' }).getByRole('listitem');
        await expect(changes).toHaveCount(3);
        for (const [index, net] of ['20', '17', '10'].entries()) {
            await expect(changes.nth(index)).toContainText('Net from this payment after this decision · $' + net + '.00');
        }
    };
    await verifyRefunds(trace);
    await expect(trace).toContainText('Fee at the time of the payment · $25.00');
    await expect(trace.getByText('Net from this payment immediately after this decision', { exact: true })
        .locator('..')).toContainText('$17.00');
    await expect(trace.getByText('Net from this payment', { exact: true }).locator('..')).toContainText('$10.00');
    await trace.locator('summary').press('Enter');
    await expect(trace.locator('dl')).toHaveCount(0);
    const current = await minimized(page, fee);
    expect(current).toMatchObject({ policy: { minor: 1000 }, net_minor: 1000, applied_to: null });
    const saved = await facts(page);
    expect(saved.balance_minor).toEqual(before.balance_minor);
    await page.goto('/portal/student/transcripts/?fee=' + fee);
    await page.getByRole('button', { name: 'Fee decision history', exact: true }).press('Enter');
    const earlier = 'Fee at the time of the refund · $25.00 · Remaining payment on this fee after the refund · $5.00';
    const later = 'Fee at the time of the refund · $10.00 · Remaining payment on this fee after the refund · $0.00 · Excess payment on this fee after the refund · $7.00';
    const items = page.getByRole('listitem');
    await expect(items.filter({ hasText: 'Refund recorded' })).toHaveCount(3);
    await expect(items.filter({ hasText: earlier })).toHaveCount(1);
    const selected = items.filter({ hasText: later });
    await selected.getByRole('button', { name: 'View original payment 2' }).press('Enter');
    await expect(page.getByRole('heading', { name: 'Original fee payment' })).toBeFocused();
    await verifyRefunds(page);
    await expect(page.locator('#campus-service-content')).toContainText(later);
    const reopened = await page.context().newPage();
    await reopened.setExtraHTTPHeaders(staff);
    await openPersonFees(reopened);
    for (const [refund, comparison] of [[first, earlier], [second, later]]) {
        const lookup = body(reopened).getByLabel('Fee decision reference', { exact: true });
        await lookup.fill(refund.command.operation_id);
        await lookup.press('Enter');
        await expect(body(reopened)).toContainText(comparison);
    }
    expect((await json(page, '/portal/api/transcript-context/', undefined, {})).transcript_requests).toEqual([]);
    expect(await facts(page)).toEqual(saved);
});

test('partial receipts and completed refunds gate official requests while later refunds retain accepted transcripts and original receipts', async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page), { office, base, fee } = s;
    await page.getByRole('button', { name: /^View unofficial record/ }).click();
    await expect(page.getByRole('dialog')).toContainText(s.ids.course_code);
    await page.getByRole('dialog').getByRole('button', { name: 'Close details', exact: true }).click();
    await review(office, 'payment', '10'); const partial = await confirm(office, base, 'lost');
    expect((await minimized(page, fee)).cleared).toBe(false);
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('$15.00');
    expect((await json(page, '/portal/api/transcript-context/', undefined, {})).transcript_requests).toEqual([]);
    const refundAmount = label => body(office).getByText(label, { exact: true }).locator('xpath=following-sibling::dd[1]');
    await review(office, 'refund', '10', partial.command.operation_id);
    await expect(refundAmount('Net payments on this fee after the refund')).toHaveText('$0.00');
    await expect(refundAmount('Remaining payment on this fee after the refund')).toHaveText('$25.00');
    const beforeRefund = await confirm(office, base, 'current');
    expect(await minimized(page, fee)).toMatchObject({ cleared: false, net_minor: 0 });
    await review(office, 'payment', '25'); const paid = await confirm(office, base, 'lost');
    const request = await accept(page, fee); expect(identity(await facts(page))).toEqual(identity(s.before));
    const requestBase = `/sis/transcript-requests/${request.id}/`;
    const preparation = await json(office, requestBase + 'review/', {});
    const prepareCommand = { operation_id: preparation.operation_id, revision: preparation.revision,
        review_token: preparation.review_token, release_reviewed: true, layout_code: preparation.layout.code };
    const document = await json(office, requestBase + 'prepare/', prepareCommand, staff, 201);
    const original = await artifacts(office, requestBase, document.id);
    await review(office, 'refund', '10', paid.command.operation_id);
    await expect(body(office)).toContainText('Remaining on this receipt after the refund: $15.00');
    await expect(refundAmount('Net payments on this fee after the refund')).toHaveText('$15.00');
    await expect(refundAmount('Remaining payment on this fee after the refund')).toHaveText('$0.00');
    const split = await confirm(office, base, 'lost');
    expect(await minimized(page, fee)).toMatchObject({ applied_to: request.id, net_minor: 1500 });
    await button(office, 'Record completed refund').click();
    const source = body(office).locator('select[name="payment_id"]');
    await expect(source.locator('option[value="' + partial.command.operation_id + '"]')).toHaveCount(0);
    await source.selectOption(paid.command.operation_id);
    await expect(body(office)).toContainText('Available to refund: $15.00');
    const amount = body(office).getByLabel('Amount', { exact: false });
    await amount.fill('15.01');
    expect(await amount.evaluate(input => input.validity.rangeOverflow)).toBe(true);
    await amount.fill('15');
    const refundReference = body(office).getByLabel('Completed refund reference', { exact: false });
    await refundReference.fill(reference);
    await body(office).getByLabel('Reason', { exact: false }).fill(reason);
    await expect(body(office)).toContainText('This completed refund reference is already recorded for the selected payment.');
    expect(await refundReference.evaluate(input => input.validity.customError)).toBe(true);
    const duplicate = await json(office, base + 'review/', { action: 'refund',
        details: { payment_id: paid.command.operation_id, minor: 1500, reference }, reason }, staff, 422);
    expect(JSON.stringify(duplicate)).toContain('This completed refund reference is already recorded');
    expect(await minimized(page, fee)).toMatchObject({ applied_to: request.id, net_minor: 1500 });
    const competing = await json(office, base + 'review/', { action: 'refund',
        details: { payment_id: paid.command.operation_id, minor: 500, reference: 'Fictional independently recorded refund' },
        reason }, staff);
    delete competing.summary;
    await json(office, base + 'confirm/', competing);
    expect(await minimized(page, fee)).toMatchObject({ applied_to: request.id, net_minor: 1000 });
    await amount.fill('10');
    await refundReference.fill('Fictional separate refund reference');
    await button(office, 'Review decision').click();
    await expect(body(office)).toContainText('Remaining on this receipt after the refund: $0.00');
    await office.setViewportSize({ width: 320, height: 1000 });
    expect((await new AxeBuilder({ page: office }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(office).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    const refunded = await confirm(office, base, 'lost');
    const after = await facts(page); expect(identity(after)).toEqual(identity(s.before));
    expect(await minimized(page, fee)).toMatchObject({ applied_to: request.id, cleared: false, net_minor: 0 });
    expect(await json(page, `/portal/api/transcripts/${request.id}/owner-status/`, undefined, {}))
        .toMatchObject({ fee_id: fee, status: 'ready' });
    await expect(body(office)).toContainText('Applied to the accepted request');
    expect((await json(page, '/portal/api/transcript-context/', undefined, {})).transcript_requests).toHaveLength(1);
    expect(await artifacts(office, requestBase, document.id)).toEqual(original);
    await json(office, requestBase + 'prepare/', prepareCommand, staff, 201);
    for (const receipt of [partial, beforeRefund, paid, split, refunded]) expect(await json(office, base + 'confirm/', receipt.command)).toEqual(receipt.receipt);
    expect(await facts(page)).toEqual(after);
    await json(office, base + 'review/', { action: 'refund', details: { payment_id: paid.command.operation_id, minor: 1, reference }, reason }, staff, 422);
    expect(await json(office, base + 'receipt/', partial.command)).toEqual(partial.receipt);
    expect(await json(office, base + 'receipt/', refunded.command)).toEqual(refunded.receipt);
    await json(office, base + 'receipt/', { ...refunded.command, reason: 'Different refund reason.' }, staff, 422);
    expect((await post(page, base + 'receipt/', refunded.command)).status()).toBe(403);
    expect((await post(office, base + 'receipt/', refunded.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, base + 'confirm/', refunded.command)).status()).toBe(403);
    expect((await post(office, base + 'confirm/', refunded.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/service-fees/${fee}/`, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(after);
    const listPath = '/portal/api/service-fees/page/';
    const timelinePath = `/portal/api/service-fees/${fee}/history/`;
    const reads = [];
    page.on('request', request => {
        if ([listPath, timelinePath].includes(new URL(request.url()).pathname)) {
            reads.push({ path: new URL(request.url()).pathname, input: payload(request) });
        }
    });
    for (const path of [listPath, timelinePath]) {
        await page.route('**' + path, route => route.fulfill({ status: 409, json: { error: 'Fictional temporary fee read.' } }), { times: 1 });
    }
    await page.reload();
    const feeLink = page.getByRole('button', { name: 'Fee decision history', exact: true });
    const retry = page.getByRole('button', { name: 'Retry fee read', exact: true });
    await retry.press('Enter');
    const feeSummary = page.locator('.service-fee-summary');
    const amountAfter = label => feeSummary.getByText(label, { exact: true }).locator('xpath=following-sibling::dd[1]');
    await expect(amountAfter('Quoted fee')).toHaveText('$25.00');
    await expect(amountAfter('Total payments received')).toHaveText('$35.00');
    await expect(amountAfter('Total completed refunds')).toHaveText('$35.00');
    await expect(amountAfter('Net payments')).toHaveText('$0.00');
    await expect(amountAfter('Remaining payment')).toHaveText('$0.00');
    await expect(feeSummary).toContainText('The accepted application or transcript request is still recorded after the refund.');
    await feeLink.click();
    await retry.press('Enter');
    const lastRefund = page.getByRole('listitem').filter({ hasText: /^Refund recorded · [\d-]+ · \$10\.00 · Payment number 4/ })
        .filter({ hasText: 'Payments less refunds, account credits and returns at that time $0.00' });
    await expect(lastRefund).toContainText('Payments less refunds, account credits and returns at that time $0.00');
    await expect(lastRefund).toContainText('Remaining payment on this fee after the refund · $0.00');
    await expect(lastRefund).toContainText('The fee had already been used for an accepted request or application.');
    const earlierRefund = page.getByRole('listitem').filter({ hasText: /^Refund recorded .*Payment number 2/ });
    await expect(earlierRefund).toContainText('Remaining payment on this fee after the refund · $25.00');
    const link = lastRefund.getByRole('button', { name: 'View original payment 4', exact: true });
    await page.route('**' + timelinePath, route => route.abort('failed'), { times: 1 });
    await link.press('Enter');
    await expect(retry).toBeVisible();
    await retry.press('Enter');
    await expect(page.getByRole('heading', { name: 'Original fee payment' })).toBeFocused();
    await expect(page.locator('#campus-service-content')).toContainText('Payment received');
    await expect(page.locator('#campus-service-content')).toContainText('$25.00');
    const fromPayment = label => page.locator('#campus-service-content').getByText(label, { exact: true })
        .locator('xpath=following-sibling::dd[1]');
    const historical = fromPayment('Net from this payment immediately after this decision');
    await expect(historical).toHaveText('$0.00');
    await expect(fromPayment('Completed refunds for this payment')).toHaveText('$25.00');
    await expect(fromPayment('Verified bank returns for this payment')).toHaveText('$0.00');
    await expect(fromPayment('Net from this payment')).toHaveText('$0.00');
    await page.getByRole('button', { name: 'Back to fee history' }).press('Enter');
    await expect(link).toBeFocused();
    const earlier = page.getByRole('listitem').filter({ hasText: 'Payments less refunds, account credits and returns at that time $15.00' })
        .getByRole('button', { name: 'View original payment 4', exact: true });
    await earlier.press('Enter');
    await expect(historical).toHaveText('$15.00');
    await expect(fromPayment('Net from this payment')).toHaveText('$0.00');
    await page.getByRole('button', { name: 'Back to fee history' }).press('Enter');
    await expect(earlier).toBeFocused();
    await expect(page.locator('#campus-service-content')).not.toContainText(reason);
    await expect(page.locator('#campus-service-content')).not.toContainText(reference);
    await page.getByRole('button', { name: 'Back to fee list', exact: true }).press('Enter');
    await expect(feeLink).toBeFocused();
    expect(reads).toEqual([
        { path: listPath, input: { after: null, purpose: 'transcript', person_id: s.ids.person } }, { path: listPath, input: { after: null, purpose: 'transcript', person_id: s.ids.person } },
        { path: timelinePath, input: { before: 201 } }, { path: timelinePath, input: { before: 201 } },
        { path: timelinePath, input: { payment_version: 4, adjustment_version: 8 } },
        { path: timelinePath, input: { payment_version: 4, adjustment_version: 8 } },
        { path: timelinePath, input: { before: 201 } },
        { path: timelinePath, input: { payment_version: 4, adjustment_version: 6 } },
        { path: timelinePath, input: { before: 201 } },
        { path: listPath, input: { after: null, purpose: 'transcript', person_id: s.ids.person } },
    ]);
    const unrelated = await post(page, timelinePath, { payment_version: 2, adjustment_version: 6 });
    expect(unrelated.status()).toBe(404);
    expect(unrelated.headers()['cache-control']).toContain('no-store');
    const deniedHistory = await post(page, timelinePath, { before: 201 }, { 'X-Fictional-Outsider': '1' });
    expect(deniedHistory.status()).toBe(403);
    expect(deniedHistory.headers()['cache-control']).toContain('no-store');
    expect(await facts(page)).toEqual(after);
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('$25.00');
    const fees = await json(page, '/portal/api/service-fees/page/', { purpose: 'transcript', person_id: s.ids.person }, {});
    expect(fees.items).toHaveLength(2); expect(fees.items.find(row => row.fee_id !== fee).cleared).toBe(false);
    expect(identity(await facts(page))).toEqual(identity(s.before));
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('stale fee reviews and independently revoked duties require fresh work while an accepted waiver survives later refunds', async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page), { office, base, fee } = s;
    await review(office, 'waive');
    const competing = await json(office, base + 'review/', { action: 'payment', details: { minor: 500, method: 'cash', reference }, reason });
    const receipt = await json(office, base + 'confirm/', competing); const before = await facts(page);
    await button(office, 'Confirm decision').click(); await expect(button(office, 'Confirm decision')).toBeDisabled();
    expect(await facts(page)).toEqual(before);
    await button(office, 'Back to fee').click(); await expect(body(office).getByLabel('Reason', { exact: false })).toHaveValue(reason);
    await button(office, 'Review decision').click();
    await page.request.post('/fixture/fee-authority/?person=1');
    await json(office, base + 'receipt/', competing, staff, 403);
    await button(office, 'Confirm decision').click(); await expect(body(office)).toContainText('Private workflow details have been cleared');
    await expect(body(office)).not.toContainText(reason); await expect(body(office)).not.toContainText(reference); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/fee-authority/?person=1&restore=1'); await feeView(office); await review(office, 'waive');
    await page.request.post('/fixture/fee-authority/');
    await json(office, base + 'receipt/', competing, staff, 403);
    await button(office, 'Confirm decision').click(); await expect(body(office)).toContainText('Private workflow details have been cleared');
    expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/fee-authority/?restore=1'); await feeView(office); await review(office, 'waive');
    const visibleReference = await body(office).getByText(/^Fee decision reference /).textContent();
    const waived = await confirm(office, base, 'current'); const request = await accept(page, fee);
    expect(await minimized(page, fee)).toMatchObject({ waived: true, applied_to: request.id, net_minor: 500 });
    await review(office, 'refund', '5', competing.operation_id); const refunded = await confirm(office, base, 'lost');
    const final = await facts(page); expect(identity(final)).toEqual(identity(s.before));
    expect(await minimized(page, fee)).toMatchObject({ waived: true, cleared: true, applied_to: request.id, net_minor: 0 });
    expect(await json(office, base + 'receipt/', waived.command)).toEqual(waived.receipt);
    expect(await json(office, base + 'confirm/', competing)).toEqual(receipt);
    for (const older of [waived, refunded]) expect(await json(office, base + 'confirm/', older.command)).toEqual(older.receipt);
    expect(visibleReference).toContain(waived.command.operation_id);
    await office.close();
    const reopened = await page.context().newPage();
    await reopened.setExtraHTTPHeaders(staff);
    await reopened.setViewportSize({ width: 360, height: 800 });
    await feeView(reopened, fee);
    const assessmentPath = `/sis/people/${s.ids.person}/service-fees/page/`;
    await json(page, assessmentPath, { fee_id: fee }, {}, 403);
    expect((await post(reopened, assessmentPath, { fee_id: fee }, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    const field = body(reopened).getByLabel('Fee decision reference', { exact: true });
    const heading = body(reopened).getByRole('heading', { name: 'Recorded fee decision', exact: true });
    const lookup = base + 'find-receipt/';
    await json(page, lookup, { operation_id: competing.operation_id }, {}, 403);
    await field.fill(fee);
    await field.press('Enter');
    await expect(body(reopened)).toContainText('No matching recorded decision');
    await reopened.route('**' + lookup, route => route.abort('failed'), { times: 1 });
    await field.fill(competing.operation_id);
    await field.press('Enter');
    await expect(body(reopened)).toContainText('The receipt could not be verified.');
    for (const [command, description, net] of [
        [competing, 'Payment received · $5.00', 500],
        [waived.command, 'Balance waived · $20.00', 500],
        [refunded.command, 'Refund recorded · $5.00', 0],
    ]) {
        await field.fill(command.operation_id.toLowerCase());
        const response = reopened.waitForResponse('**' + lookup);
        await field.press('Enter');
        const found = await response;
        expect(found.status()).toBe(200);
        expect(found.headers()['cache-control']).toContain('no-store');
        expect(found.headers()['phpdebugbar-id']).toBeUndefined();
        expect(payload(found.request())).toEqual({ operation_id: command.operation_id });
        const evidence = await found.json();
        expect(evidence).toMatchObject({ operation_id: command.operation_id, fee_id: fee, action: command.action, net_minor: net });
        expect(JSON.stringify(evidence)).not.toContain(reason);
        expect(JSON.stringify(evidence)).not.toContain(reference);
        await expect(heading).toBeFocused();
        await expect(body(reopened)).toContainText(description);
        if (command === competing) {
            const currentRead = reopened.waitForResponse(response => new URL(response.url()).pathname === base
                && response.request().method() === 'GET');
            await button(reopened, 'Compare with the current fee').press('Enter');
            const current = await currentRead;
            expect(current.status()).toBe(200);
            expect(current.headers()['cache-control']).toContain('no-store');
            expect(await current.json()).toMatchObject({ fee_id: fee, applied_to: request.id, net_minor: 0 });
            await expect(body(reopened).getByRole('heading', { name: 'Current fee balance' })).toBeFocused();
            const balance = body(reopened).getByRole('region', { name: 'Current fee balance', exact: true });
            await expect(balance).toContainText('Total completed refunds');
            await expect(balance).toContainText('Net payments$0.00');
            await expect(body(reopened)).toContainText('Payment received · $5.00');
            await expect(balance).not.toContainText(reason);
            await expect(balance).not.toContainText(reference);
        }
    }
    await expect(body(reopened)).toContainText('Original payment ' + competing.operation_id);
    await expect(body(reopened)).toContainText('A waiver covered the remaining fee at that time.');
    await expect(body(reopened)).toContainText('Remaining payment on this fee after the refund · $0.00');
    expect((await new AxeBuilder({ page: reopened }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    await button(reopened, 'Clear fee receipt').click();
    await expect(field).toBeFocused();
    await expect(heading).toHaveCount(0);
    await openPersonFees(reopened);
    const personLookup = `/sis/people/${s.ids.person}/service-fees/find-receipt/`;
    const query = { operation_id: refunded.command.operation_id };
    await json(page, personLookup, query, {}, 403);
    expect((await post(reopened, personLookup, query, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    await field.fill(query.operation_id.toLowerCase());
    const pending = reopened.waitForResponse('**' + personLookup);
    await field.press('Enter');
    const saved = await pending;
    expect(saved.status()).toBe(200);
    expect(saved.headers()['cache-control']).toContain('no-store');
    expect(saved.headers()['phpdebugbar-id']).toBeUndefined();
    expect(payload(saved.request())).toEqual(query);
    expect(await saved.json()).toMatchObject({ ...query, person_id: s.ids.person, fee_id: fee, action: 'refund' });
    await expect(heading).toBeFocused();
    await expect(body(reopened)).toContainText('Original payment ' + competing.operation_id);
    await expect(body(reopened)).toContainText('A waiver covered the remaining fee at that time.');
    await expect(body(reopened)).toContainText('Remaining payment on this fee after the refund · $0.00');
    await button(reopened, 'Open original fee assessment').press('Enter');
    await button(reopened, 'View fee').press('Enter');
    await expect(field).toBeVisible();
    await page.request.post('/fixture/fee-authority/?person=1');
    await field.fill(competing.operation_id);
    await field.press('Enter');
    await expect(body(reopened)).toContainText('Private workflow details have been cleared');
    await expect(body(reopened)).not.toContainText(reference);
    await expect(field).toHaveCount(0);
    expect(await facts(page)).toEqual(final);
    expect((await json(page, '/portal/api/transcript-context/', undefined, {})).transcript_requests).toHaveLength(1);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

async function returningApplicant(page) {
    const ids = await start(page, '?fees=1&returning_applicant=1');
    await page.goto('/portal/apply/');
    await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required' })).toContainText('$25.00');
    const fees = await json(page, '/portal/api/service-fees/page/', { purpose: 'application', person_id: ids.person }, {});
    expect(fees.items).toHaveLength(1);
    const fee = fees.items[0], base = '/sis/service-fees/' + fee.fee_id + '/';
    expect(fee).not.toHaveProperty('linked_student_id');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await feeView(office);
    const current = await json(office, base, undefined, staff);
    expect(current.linked_student_id).toBe(ids.student);
    expect(current.target).toEqual({ program_id: ids.program, term_id: ids.term });
    return { ids, office, base };
}

for (const purpose of ['application', 'transcript']) test(
    'a directory restriction follows the selected ' + purpose + ' fee, payment activity and reviewed waiver', async ({ page }) => {
    test.setTimeout(150000);
    const { ids, office, base } = await (purpose === 'application' ? returningApplicant(page) : setup(page));
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const before = await facts(page);
    const reads = [];
    office.on('request', req => {
        const path = new URL(req.url()).pathname;
        if (path.endsWith('/directory-privacy/')) reads.push(path);
    });
    await button(office, 'Back to fees').click();
    const check = body(office).getByRole('button', { name: /^Check directory privacy for / });
    await expect(check).toBeVisible();
    expect(reads).toEqual([]);
    await check.press('Enter');
    const notice = office.getByRole('region', { name: 'Student directory privacy', exact: true });
    const restricted = () => expect(notice).toContainText('FERPA directory restriction recorded');
    await restricted();
    await button(office, 'Close privacy notice').press('Enter');
    await expect(check).toBeFocused();
    await button(office, 'View fee').press('Enter');
    await restricted();
    await button(office, 'Payment activity').click();
    await expect(button(office, 'Refresh payment activity')).toBeVisible();
    await restricted();
    await button(office, 'Back to record').click();
    await expect(button(office, 'Review fee waiver')).toBeVisible();
    await restricted();
    await button(office, 'Review fee waiver').click();
    await body(office).getByLabel('Reason', { exact: false }).fill(reason);
    await restricted();
    await button(office, 'Review decision').click();
    await expect(button(office, 'Confirm decision')).toBeVisible();
    await restricted();
    expect(reads).toEqual(Array(6).fill('/sis/students/' + ids.student + '/directory-privacy/'));
    const saved = await confirm(office, base, 'lost');
    await restricted();
    expect(await json(office, base + 'receipt/', saved.command)).toEqual(saved.receipt);
    await openPersonFees(office);
    const count = reads.length;
    const decision = body(office).getByLabel('Fee decision reference', { exact: true });
    await decision.fill(saved.command.operation_id);
    await decision.press('Enter');
    const privacy = button(office, 'Check directory privacy for Recorded fee decision');
    await expect(privacy).toBeVisible();
    expect(reads).toHaveLength(count);
    await privacy.press('Enter');
    await restricted();
    expect(reads.at(-1)).toBe('/sis/students/' + ids.student + '/directory-privacy/');
    await button(office, 'Clear fee receipt').press('Enter');
    await expect(decision).toBeFocused();
    await expect(notice).toHaveCount(0);
    await expect(privacy).toHaveCount(0);
    await button(office, 'View fee').press('Enter');
    await restricted();
    expect(identity(await facts(page))).toEqual(identity(before));
    await page.request.post('/fixture/fee-authority/');
    await button(office, 'Payment activity').click();
    await expect(body(office)).toContainText('Private workflow details have been cleared');
    await expect(body(office)).not.toContainText('FERPA directory restriction recorded');
    await expect(body(office)).not.toContainText('Fictional Browser Student');
    await expect(button(office, 'Back to record')).toHaveCount(0);
});

for (const correction of ['refund', 'void_waiver']) test(
    `application fee ${correction} returns the applicant to the same draft and preserves later submission clearance`,
    async ({ page }) => {
        test.setTimeout(180000);
        const ids = await start(page, '?applicant=1&fees=1' + (correction === 'refund' ? '&assisted_intake=1' : ''));
        await page.goto('/portal/apply/');
        const target = { purpose: 'application', program_id: ids.program, term_id: ids.term };
        const prepare = '/portal/api/service-fees/prepare/';
        await json(page, prepare, { ...target, person_id: ids.program }, {}, 403);
        await json(page, prepare, target, {}, 422);
        expect((await json(page, '/portal/api/service-fees/page/', { purpose: 'application', person_id: ids.person }, {})).items).toEqual([]);
        const quote = page.waitForRequest('**' + prepare);
        await page.getByLabel('Choose your academic program').selectOption(ids.program);
        await page.getByLabel('When would you like to begin?').selectOption(ids.term);
        await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
        const gate = page.getByRole('region', { name: 'Payment required', exact: true });
        await expect(gate).toContainText('$25.00');
        expect(payload(await quote)).toEqual({ ...target, person_id: ids.person });
        const field = page.getByRole('textbox', { name: 'Your study plans', exact: true });
        await expect(field).toHaveCount(0);
        const list = () => json(page, '/portal/api/service-fees/page/', { purpose: 'application', person_id: ids.person }, {});
        const { items } = await list();
        expect(items).toHaveLength(1);
        const fee = items[0].fee_id, base = `/sis/service-fees/${fee}/`;
        const earlier = await page.context().newPage();
        await earlier.goto('/portal/apply/');
        const resume = earlier.getByRole('button', { name: 'Resume application', exact: true });
        await expect(resume).toBeVisible();
        const office = await page.context().newPage();
        await office.setExtraHTTPHeaders(staff);
        await feeView(office);
        await review(office, 'payment', correction === 'refund' ? '25' : '15');
        const first = await confirm(office, base, 'lost');
        if (correction === 'void_waiver') {
            await review(office, 'waive');
            await confirm(office, base);
        }
        await gate.getByRole('button', { name: 'Refresh payment status' }).click();
        const answer = 'Fictional private study plans retained through a fee review.';
        await field.fill(answer);
        await page.getByText('Search all academic programs', { exact: true }).click();
        await page.getByLabel('Program code or title').fill('No matching fictional program');
        await page.getByRole('button', { name: 'Find programs' }).click();
        await expect(page.getByRole('status').filter({ hasText: 'matching programs loaded' })).toContainText('0');
        await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
        await expect(field).toHaveValue(answer);
        expect((await list()).items).toHaveLength(1);
        await page.getByRole('button', { name: 'Review answers', exact: true }).click();
        if (correction === 'refund') await review(office, 'refund', '10', first.command.operation_id);
        else await review(office, 'void_waiver');
        await confirm(office, base, correction === 'void_waiver' ? 'current' : null);
        const submit = page.getByRole('button', { name: 'Submit application', exact: true });
        const attempted = page.waitForResponse('**/submissions/');
        const attempts = [];
        page.on('request', request => {
            if (request.url().endsWith('/submissions/')) attempts.push(payload(request).submission_id);
        });
        await page.route(`**/portal/api/service-fees/${fee}/`, route => route.abort('failed'), { times: 1 });
        await submit.click();
        expect((await attempted).status()).toBe(422);
        const retry = page.getByRole('button', { name: 'Recheck application fee', exact: true });
        await expect(retry).toBeFocused();
        await retry.press('Enter');
        await expect(gate).toContainText('$10.00');
        await expect(page.locator('main')).not.toContainText(answer);
        expect((await json(page, '/portal/api/applications/', undefined, {})).items).toHaveLength(0);
        await review(office, 'payment', '10');
        const second = await confirm(office, base);
        await gate.getByRole('button', { name: 'Refresh payment status' }).press('Enter');
        await expect(field).toHaveValue(answer);
        await expect(field).toBeFocused();
        await expect(submit).toBeHidden();
        expect(attempts).toEqual([fee]);
        await page.getByRole('button', { name: 'Review answers', exact: true }).click();
        const lookup = '/sis/form-submissions/receipt/';
        let accepted;
        await page.route('**/submissions/', async route => {
            accepted = await route.fetch();
            await route.abort('failed');
        }, { times: 1 });
        await page.route('**' + lookup, route => route.abort('failed'), { times: 1 });
        await submit.click();
        const check = page.getByRole('button', { name: 'Check saved application', exact: true });
        await expect(check).toBeVisible();
        expect(accepted.status()).toBe(201);
        await expect(page.getByRole('button', { name: 'Edit answers' })).toBeDisabled();
        await check.press('Enter');
        await expect(page.getByText(/No receipt could be confirmed/)).toBeFocused();
        const confirmation = page.waitForResponse('**' + lookup);
        await check.press('Enter');
        const response = await confirmation;
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        const receipt = await response.json();
        expect(receipt.submission_id).toBe(fee);
        expect(Object.keys(receipt).sort()).toEqual(['entry_term_code', 'id', 'program_code', 'recorded_at', 'submission_id']);
        const draft = payload(response.request());
        expect(JSON.stringify(draft.expected.answers)).toContain(answer);
        // The admissions officer passes the role check but cannot see an applicant's submission receipt.
        await json(page, lookup, { submission_id: fee, person_id: draft.person_id }, staff, correction === 'refund' ? 404 : 403);
        await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
        expect(attempts).toEqual([fee, fee]);
        const submitted = await json(page, '/portal/api/applications/', undefined, {});
        expect(submitted.items).toHaveLength(1);
        const feeReads = [];
        earlier.on('request', req => {
            if (req.url().includes('/portal/api/service-fees/')) feeReads.push(new URL(req.url()).pathname);
        });
        await resume.press('Enter');
        await expect(earlier.getByText(/This fee was already used/)).toBeFocused();
        expect(feeReads).toEqual(['/portal/api/service-fees/' + fee + '/']);
        await earlier.close();
        expect((await list()).items).toHaveLength(1);
        await feeView(office);
        await review(office, 'refund', '10', second.command.operation_id);
        await confirm(office, base, 'lost');
        expect(await minimized(page, fee)).toMatchObject({ applied_to: submitted.items[0].id, net_minor: 1500 });
        await page.reload();
        const assessment = page.getByLabel('Fee assessment reference', { exact: true });
        await assessment.fill(fee);
        await assessment.press('Enter');
        await expect(page.getByRole('button', { name: 'Return to the previous fee page' })).toBeVisible();
        const targetRead = page.waitForResponse(res => res.url().endsWith('/portal/api/applications/?application=' + receipt.id));
        await page.getByRole('button', { name: 'View the application for this fee' }).press('Enter');
        expect((await targetRead).status()).toBe(200);
        await expect(page.getByRole('heading', { name: 'Your applications', exact: true })).toBeFocused();
        await expect(page.locator('main')).not.toContainText(answer);
        const beforeFeeRead = await facts(page);
        await page.getByRole('button', { name: /^Next steps for / }).press('Enter');
        const link = page.getByRole('link', { name: 'View application fee assessment in a new tab' });
        await expect(link).toHaveAttribute('href', '/portal/apply/?fee=' + fee);
        const popup = page.waitForEvent('popup');
        await link.press('Enter');
        const assessmentTab = await popup;
        const match = assessmentTab.locator('.service-fee-summary');
        await expect(match).toHaveCount(1);
        await expect(match).toContainText(fee);
        await expect(assessmentTab).toHaveURL(/\/portal\/apply\/$/);
        await expect(link).toBeVisible();
        await assessmentTab.close();
        expect(await facts(page)).toEqual(beforeFeeRead);
        const follow = page.getByRole('region', { name: 'Application correction requests', exact: true });
        await page.getByRole('button', { name: 'Review application fee questions', exact: true }).press('Enter');
        await expect(follow.getByLabel('What needs attention?', { exact: true })).toBeFocused();
        await expect(follow.getByLabel('What needs attention?', { exact: true })).toHaveValue('fee');
        const message = follow.getByLabel('Describe the correction you would like', { exact: true });
        const question = 'Fictional question about the fee applied at submission.';
        await message.fill(question);
        await follow.getByRole('button', { name: 'Check my application fee' }).press('Enter');
        await expect(link).toBeFocused();
        await expect(link).toHaveAttribute('href', '/portal/apply/?fee=' + fee);
        await expect(message).toHaveValue(question);
        await follow.getByRole('button', { name: 'Send request' }).press('Enter');
        await expect(follow.getByRole('article')).toContainText(question);
        await expect(follow.getByRole('button', { name: 'Send request' })).toBeDisabled();
        const changePath = '/sis/applications/' + receipt.id + '/change-requests/';
        if (correction === 'refund') {
            const staffPage = await json(office, changePath + '?finished=0');
            expect(JSON.stringify(staffPage)).not.toContain(fee);
            expect(staffPage.areas).not.toContain('fee');
            expect(staffPage.items[0]).toMatchObject({ area: 'fee', message: question });
            const reply = 'Fictional reply about the original assessment.';
            await json(office, changePath + 'close/', { request_id: staffPage.items[0].id, version: 0,
                application_revision: staffPage.application_revision, message: reply });
            await follow.getByRole('button', { name: 'Closed requests' }).press('Enter');
            await expect(follow.getByRole('article')).toContainText(reply);
        } else {
            await json(office, changePath + '?finished=0', undefined, staff, 403);
        }
        expect(await minimized(page, fee)).toMatchObject({ applied_to: receipt.id, net_minor: 1500 });
        expect(identity(await facts(page))).toEqual(identity(beforeFeeRead));
        await page.getByRole('button', { name: 'Return to latest applications' }).click();
        await expect(page.getByRole('button', { name: 'Return to latest applications' })).toHaveCount(0);
        await page.getByText('Find submission receipt', { exact: true }).first().press('Enter');
        const input = page.getByRole('textbox', { name: 'Application submission reference' });
        await input.fill(fee.toLowerCase());
        const found = page.waitForResponse('**' + lookup);
        await input.press('Enter');
        const reopened = await found;
        expect(payload(reopened.request())).toEqual({ submission_id: fee, person_id: draft.person_id });
        expect(await reopened.json()).toEqual(receipt);
        await expect(page.getByRole('heading', { name: 'Application submission confirmed' })).toBeVisible();
        await expect(page.locator('main')).not.toContainText(answer);
        expect(attempts).toEqual([fee, fee]);
        await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
        expect((await json(page, '/portal/api/applications/', undefined, {})).items).toEqual(submitted.items);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
        if (correction === 'refund') {
            const decision = '/sis/applications/' + receipt.id + '/decision/';
            const review = await json(office, decision + 'review/', {
                decision: 'reject', reason: 'Fictional reviewed admission outcome.', documents: [],
            });
            await json(office, decision + 'commit/', { review_token: review.review_token });
            const ownerPath = '/portal/api/applications/' + receipt.id + '/change-requests/';
            const afterDecision = await json(page, ownerPath + '?finished=0', undefined, {});
            expect(afterDecision).toMatchObject({ application_status: 'rejected', requestable_areas: ['fee', 'decision'] });
            await json(page, ownerPath + 'request/', { request_id: afterDecision.new_id, area: 'program',
                application_revision: afterDecision.application_revision, message: 'Fictional program change.' }, {}, 409);
            await page.reload();
            await page.getByRole('button', { name: /^Application correction requests/ }).press('Enter');
            await expect(follow.getByLabel('What needs attention?')).toHaveValue('fee');
            const followUp = 'Fictional question about my original fee after the decision.';
            await message.fill(followUp);
            await follow.getByRole('button', { name: 'Send request' }).press('Enter');
            await expect(follow.getByRole('article')).toContainText(followUp);
            const open = await json(office, changePath + '?finished=0');
            expect(open.items[0]).toMatchObject({ area: 'fee', message: followUp });
            expect(JSON.stringify(open)).not.toContain(fee);
            const reply = 'Fictional reply about the fee after the decision.';
            await json(office, changePath + 'close/', { request_id: open.items[0].id, version: 0,
                application_revision: open.application_revision, message: reply });
            await follow.getByRole('button', { name: 'Closed requests' }).press('Enter');
            await expect(follow.getByRole('article').filter({ hasText: followUp })).toContainText(reply);
            await page.getByRole('button', { name: /^Next steps for / }).press('Enter');
            const shortcut = page.getByRole('button', { name: 'Review decision questions', exact: true });
            await shortcut.press('Enter');
            await expect(follow.getByLabel('What needs attention?')).toBeFocused();
            await expect(follow.getByLabel('What needs attention?')).toHaveValue('decision');
            await follow.getByLabel('What needs attention?').selectOption('fee');
            await message.fill('Fictional unsent fee question.');
            await shortcut.press('Enter');
            await expect(follow.getByLabel('What needs attention?')).toBeFocused();
            await expect(follow.getByLabel('What needs attention?')).toHaveValue('fee');
            await expect(message).toHaveValue('Fictional unsent fee question.');
            await message.clear();
            await shortcut.press('Enter');
            await expect(follow.getByLabel('What needs attention?')).toHaveValue('decision');
            await expect(follow).toContainText('does not file an appeal');
            const nextSteps = 'Fictional question about next steps after the decision.';
            await message.fill(nextSteps);
            await follow.getByRole('button', { name: 'Send request' }).press('Enter');
            await expect(follow.getByRole('article')).toContainText(nextSteps);
            const pending = await json(office, changePath + '?finished=0');
            expect(pending.items[0]).toMatchObject({ area: 'decision', message: nextSteps });
            const guidance = 'Fictional admissions guidance for a future application.';
            await json(office, changePath + 'close/', { request_id: pending.items[0].id, version: 0,
                application_revision: pending.application_revision, message: guidance });
            await follow.getByRole('button', { name: 'Admissions replies', exact: true }).press('Enter');
            await expect(follow.getByRole('article').filter({ hasText: nextSteps })).toContainText(guidance);
            await expect(follow).not.toContainText('Fictional reviewed admission outcome.');
            expect((await json(page, ownerPath + '?finished=0', undefined, {})).application_status).toBe('rejected');
            expect(await minimized(page, fee)).toMatchObject({ applied_to: receipt.id, net_minor: 1500 });
            expect(identity(await facts(page))).toEqual(identity(beforeFeeRead));
        }
        expect((await facts(page)).students).toBe(0);
    },
);

test('staff-assisted application confirms the accepted review and reopens its receipt privately', async ({ page }) => {
    test.setTimeout(120000);
    const ids = await start(page, '?applicant=1&admission_return=1&assisted_intake=1');
    await page.goto('/portal/apply/');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    const drawer = body(office);
    async function open() {
        await office.goto('/admin/workspace/applications/');
        await office.locator('#directory-create').click();
        const search = drawer.getByRole('searchbox', { name: 'Search people options' });
        await search.fill('Browser Student');
        await search.press('Enter');
        await drawer.getByRole('combobox', { name: 'Person', exact: true }).selectOption(ids.person);
    }
    await open();
    await drawer.getByRole('combobox', { name: 'Academic program', exact: true }).selectOption(ids.program);
    await drawer.getByRole('combobox', { name: 'Entry term', exact: true }).selectOption(ids.term);
    await drawer.getByRole('button', { name: 'Open program application' }).click();
    const plans = 'Fictional private staff-assisted application.';
    await drawer.getByRole('textbox', { name: 'Your study plans', exact: true }).fill(plans);
    await button(office, 'Review answers').click();
    const submissions = [];
    await office.route('**/submissions/', async route => {
        submissions.push(payload(route.request()));
        const response = await route.fetch();
        expect(response.status()).toBe(201);
        await route.abort('failed');
    });
    await button(office, 'Submit application').click();
    const path = '/sis/form-submissions/receipt/';
    await expect(button(office, 'Check saved application')).toBeVisible();
    await expect(button(office, 'Back to application setup')).toBeDisabled();
    await expect(button(office, 'Back to Admissions')).toBeDisabled();
    const checked = office.waitForResponse('**' + path);
    await button(office, 'Check saved application').press('Enter');
    const receipt = await (await checked).json();
    await expect(drawer).toContainText('has been submitted');
    await expect(button(office, 'Start another application')).toBeEnabled();
    expect(submissions).toHaveLength(1);
    const lookup = { submission_id: submissions[0].submission_id, person_id: ids.person };
    await expect(drawer).toContainText(lookup.submission_id);
    await office.getByRole('button', { name: 'Close record', exact: true }).click();
    await open();
    await drawer.locator('summary').filter({ hasText: 'Find submission receipt' }).press('Enter');
    const input = drawer.getByRole('textbox', { name: 'Application submission reference' });
    await input.fill(lookup.submission_id);
    const found = office.waitForResponse('**' + path);
    await input.press('Enter');
    expect(await (await found).json()).toEqual(receipt);
    await expect(drawer.getByRole('heading', { name: 'Application submission confirmed' })).toBeVisible();
    await expect(drawer).not.toContainText(plans);
    await button(office, 'View this application').press('Enter');
    await expect(drawer.locator('.application-answer-review')).toContainText(plans);
    expect((await json(page, '/portal/api/applications/', undefined, {})).items.map(row => row.id)).toEqual([receipt.id]);
    await json(page, path, lookup, {}, 404);
    await json(office, path, lookup, { ...staff, 'X-CSRF-Token': '' }, 403);
    expect(submissions).toHaveLength(1);
});

test('admissions review without person directory access does not offer assisted intake', async ({ page }) => {
    await start(page, '?applicant=1&admission_return=1');
    await page.setExtraHTTPHeaders(staff);
    const directories = [];
    page.on('request', request => {
        if (request.url().includes('/sis/ui/data/people/')) directories.push(request.method());
    });
    await page.goto('/admin/workspace/applications/');
    await expect(page.locator('#directory-heading')).toHaveText('Admissions');
    await expect(page.locator('#directory-create')).toBeHidden();
    expect(directories).toHaveLength(0);
});

test('a corrected waiver permits a separate same-currency review and keeps both original decisions', async ({ page }) => {
    const { office, base, fee, before } = await setup(page);
    await review(office, 'payment', '5.00'); await confirm(office, base);
    await review(office, 'waive'); const waiver = await confirm(office, base);
    await office.request.post('/fixture/fee-authority/?configure=1&restore=1');
    const policies = await json(office, '/sis/service-fees/policies/');
    await json(office, '/sis/service-fees/policies/transcript/', {
        version: policies.transcript.revision, minor: 1500, currency: 'USD', waivers: false,
    });
    await feeView(office, fee);
    await expect(body(office)).toContainText('An active waiver prevents fee reassessment.');
    await expect(button(office, 'Review fee reassessment')).toHaveCount(0);
    await json(office, base + 'review/', { action: 'reassess', details: {}, reason }, staff, 422);
    await review(office, 'void_waiver');
    const correction = await confirm(office, base);
    await button(office, 'Review fee reassessment').press('Enter');
    await body(office).getByLabel('Reason', { exact: false }).fill('Fictional reviewed quote after correction.');
    await button(office, 'Review decision').press('Enter');
    await expect(body(office)).toContainText('Remaining fee after reassessment · $10.00');
    const quote = await confirm(office, base, 'lost');
    const waiverTrace = body(office).locator('[data-fee-history] details').filter({ hasText: 'View original waiver 3' });
    await waiverTrace.locator('summary').press('Enter');
    await expect(waiverTrace).toContainText('Fee at the time of the waiver · $25.00');
    await expect(waiverTrace).toContainText('Remaining payment after the waiver · $0.00');
    expect(await minimized(page, fee)).toMatchObject({
        waived: false, net_minor: 500, refunds: [], policy: { minor: 1500, waivers: false },
    });
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required' })).toContainText('$10.00');
    await review(office, 'payment', '10'); await confirm(office, base);
    await accept(page, fee);
    for (const saved of [waiver, correction, quote]) {
        expect(await json(office, base + 'confirm/', saved.command)).toEqual(saved.receipt);
    }
    expect(await minimized(page, fee)).toMatchObject({ applied_to: fee, net_minor: 1500, refunds: [] });
    expect((await facts(page)).balance_minor).toBe(before.balance_minor);
    await page.reload();
    await page.getByRole('button', { name: 'Fee decision history', exact: true }).press('Enter');
    const history = page.getByRole('listitem').filter({ hasText: 'Fee reassessed' });
    await expect(history).toContainText('New quote $15.00');
    await expect(history).toContainText('Payments less refunds, account credits and returns at that time $5.00');
    await expect(history).toContainText('Remaining fee after reassessment · $10.00');
    await page.getByRole('button', { name: 'View original waiver 3', exact: true }).press('Enter');
    const original = page.locator('#campus-service-content');
    await expect(original.getByRole('heading', { name: 'Original fee waiver', exact: true })).toBeFocused();
    await expect(original).toContainText('Fee at the time of the waiver · $25.00');
    await expect(original).toContainText('Remaining payment after the waiver · $0.00');
    await expect(original).toContainText('Remaining payment after the waiver correction · $20.00');
    await openPersonFees(office);
    const decision = body(office).getByLabel('Fee decision reference', { exact: true });
    await decision.fill(correction.command.operation_id);
    await decision.press('Enter');
    await expect(body(office)).toContainText('Fee at the time of the waiver correction · $25.00');
    await expect(body(office)).toContainText('Remaining payment after the waiver correction · $20.00');
    await decision.fill(waiver.command.operation_id);
    await decision.press('Enter');
    await expect(body(office)).toContainText('Remaining payment after the waiver · $0.00');
});

test('a mistaken transcript waiver reopens only the unpaid amount and cannot follow an accepted request', async ({ page }) => {
    test.setTimeout(180000);
    const { office, fee, base, before } = await setup(page);
    await review(office, 'payment', '5.00');
    await confirm(office, base);
    await review(office, 'waive');
    const waived = await confirm(office, base);
    await review(office, 'void_waiver');
    await expect(body(office)).toContainText('Balance after correction · $20.00');
    await expect(body(office)).toContainText(waived.command.operation_id);
    const voided = await confirm(office, base, 'lost');
    expect(voided.command.details).toEqual({ waiver_id: waived.command.operation_id, minor: 2000 });
    const reopened = await minimized(page, fee);
    expect(reopened).toMatchObject({ waived: false, cleared: false, net_minor: 500, applied_to: null });
    expect(reopened).not.toHaveProperty('correctable_waiver_id');
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required' })).toContainText('$20.00');
    expect((await json(page, '/portal/api/transcript-context/', undefined, {})).transcript_requests).toEqual([]);
    await office.close();
    const next = await page.context().newPage();
    await next.setExtraHTTPHeaders(staff);
    await feeView(next);
    const field = body(next).getByLabel('Fee decision reference', { exact: true });
    await field.fill(voided.command.operation_id);
    await field.press('Enter');
    await expect(body(next)).toContainText('Waiver corrected and balance reopened · $20.00');
    await expect(body(next)).toContainText(waived.command.operation_id);
    await review(next, 'payment', '20.00');
    await confirm(next, base);
    await accept(page, fee);
    const after = await facts(page);
    expect(after.balance_minor).toBe(before.balance_minor);
    expect(await json(next, base + 'confirm/', voided.command)).toEqual(voided.receipt);
    expect(await json(next, base + 'confirm/', waived.command)).toEqual(waived.receipt);
    expect(await minimized(page, fee)).toMatchObject({ waived: false, net_minor: 2500, applied_to: fee });
    await expect(button(next, 'Correct a mistaken waiver')).toHaveCount(0);
    await page.reload();
    await page.getByRole('button', { name: 'Fee decision history', exact: true }).press('Enter');
    const original = page.getByRole('button', { name: 'View original waiver 3', exact: true });
    await original.press('Enter');
    await expect(page.getByRole('heading', { name: 'Original fee waiver' })).toBeFocused();
    const region = page.locator('#campus-service-content');
    await expect(region).toContainText('Balance waived');
    await expect(region).toContainText('Waiver corrected and balance reopened');
    await expect(region).toContainText('Waiver number 3');
    await expect(region).not.toContainText(waived.command.operation_id);
    await expect(region).not.toContainText(waived.command.reason);
    await page.getByRole('button', { name: 'Back to fee history' }).press('Enter');
    await expect(original).toBeFocused();
    expect(await facts(page)).toEqual(after);
});

test('staff intake resumes the original draft after a corrected waiver and an interrupted clearance read', async ({ page }) => {
    test.setTimeout(180000);
    const ids = await start(page, '?applicant=1&fees=1&assisted_intake=1');
    await page.goto('/portal/apply/');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    const finance = await page.context().newPage();
    await finance.setExtraHTTPHeaders(staff);
    const drawer = body(office);
    await office.goto('/admin/workspace/applications/');
    await office.locator('#directory-create').click();
    const search = drawer.getByRole('searchbox', { name: 'Search people options' });
    await search.fill('Browser Student');
    await search.press('Enter');
    await drawer.getByRole('combobox', { name: 'Person', exact: true }).selectOption(ids.person);
    await drawer.getByRole('combobox', { name: 'Academic program', exact: true }).selectOption(ids.program);
    await drawer.getByRole('combobox', { name: 'Entry term', exact: true }).selectOption(ids.term);
    const path = '/sis/people/' + ids.person + '/service-fees/';
    const quote = office.waitForResponse('**' + path + 'prepare/');
    await button(office, 'Open program application').click();
    const fee = (await (await quote).json()).fee_id;
    const base = '/sis/service-fees/' + fee + '/';
    await review(office, 'waive');
    await confirm(office, base);
    await button(office, 'Return to application setup').click();
    await button(office, 'Open program application').click();
    const field = drawer.getByRole('textbox', { name: 'Your study plans', exact: true });
    const answer = 'Fictional staff-assisted study plans protected during clearance.';
    await field.fill(answer);
    await button(office, 'Review answers').click();
    await feeView(finance);
    await review(finance, 'void_waiver');
    await confirm(finance, base);
    const submissions = [], checks = [];
    office.on('request', req => {
        if (req.url().endsWith('/submissions/')) submissions.push(payload(req));
        if (req.url().endsWith('/application-clearance/')) checks.push(payload(req));
    });
    await office.route('**' + path + 'application-clearance/', route => route.abort('failed'), { times: 1 });
    await button(office, 'Submit application').click();
    const retry = button(office, 'Recheck application fee');
    await expect(retry).toBeFocused();
    await retry.press('Enter');
    await expect(drawer).toContainText('original fee still needs attention');
    await expect(drawer).not.toContainText(answer);
    await expect(button(office, 'Back to application setup')).toBeDisabled();
    await review(finance, 'payment', '25');
    await confirm(finance, base);
    await retry.press('Enter');
    await expect(field).toHaveValue(answer);
    await expect(field).toBeFocused();
    await button(office, 'Review answers').click();
    await button(office, 'Submit application').click();
    await expect(drawer).toContainText('has been submitted');
    expect(checks).toEqual(Array(3).fill({ fee_id: fee, program_id: ids.program, term_id: ids.term }));
    expect(submissions.map(command => command.submission_id)).toEqual([fee, fee]);
    expect(submissions[0]).toEqual(submissions[1]);
    expect((await json(page, '/portal/api/applications/', undefined, {})).items).toHaveLength(1);
    expect((await json(page, '/portal/api/service-fees/page/', { purpose: 'application', person_id: ids.person }, {})).items).toHaveLength(1);
});

test('a returning student reopens the exact fee after tab closure without mixing services or creating a quote', async ({ page, context }) => {
    test.setTimeout(150000);
    const { ids, base } = await returningApplicant(page);
    const application = base.split('/').at(-2);
    const transcript = await json(page, '/portal/api/service-fees/prepare/', {
        purpose: 'transcript', student_id: ids.student,
    }, {});
    expect(transcript.fee_id).not.toBe(application);
    const list = '/portal/api/service-fees/page/';
    const app = { purpose: 'application', person_id: ids.person };
    await json(page, list, {}, {}, 422);
    await json(page, list, { ...app, person_id: ids.student }, {}, 403);
    await json(page, list, { ...app, after: transcript.fee_id }, {}, 403);
    await json(page, list, { ...app, after: application, fee_id: application }, {}, 422);
    expect((await json(page, list, { ...app, fee_id: transcript.fee_id }, {})).items).toEqual([]);
    const before = await facts(page);
    const tab = await context.newPage();
    await page.close();
    const reads = [], prepares = [];
    tab.on('request', request => {
        const path = new URL(request.url()).pathname;
        if (path === list) reads.push(payload(request));
        if (path.endsWith('/service-fees/prepare/')) prepares.push(path);
    });
    for (const [purpose, reference, other, path] of [
        ['application', application, transcript.fee_id, '/portal/apply/'],
        ['transcript', transcript.fee_id, application, '/portal/student/transcripts/'],
    ]) {
        await tab.goto(path);
        const input = tab.getByLabel('Fee assessment reference', { exact: true });
        const summary = tab.locator('.service-fee-summary');
        await expect(summary).toHaveCount(1);
        await expect(summary).toContainText(reference);
        await expect(summary).not.toContainText(other);
        await input.fill(other);
        await input.press('Enter');
        await expect(tab.getByText('No matching fee was found for this service.', { exact: true })).toBeFocused();
        const back = tab.getByRole('button', { name: 'Return to the previous fee page' });
        await back.click();
        await expect(input).toBeFocused();
        await input.fill(reference.toLowerCase());
        await input.press('Enter');
        await expect(back).toBeVisible();
        await expect(summary).toContainText(reference);
        expect(reads.at(-1)).toEqual({ purpose, person_id: ids.person, fee_id: reference });
        const history = tab.getByRole('button', { name: 'Fee decision history', exact: true });
        await history.click();
        await tab.getByRole('button', { name: 'Back to fee list' }).click();
        await expect(history).toBeFocused();
        await expect(summary).toContainText(reference);
        expect(tab.url()).not.toContain(reference);
    }
    expect(prepares).toEqual([]);
    expect(await facts(tab)).toEqual(before);
    expect(await tab.evaluate(() => sessionStorage.length + localStorage.length)).toBe(0);
});

test('staff correct a refund and then a payment recorded in error while both originals stay in history', async ({ page }) => {
    test.setTimeout(150000);
    const { before, office, base, fee } = await setup(page);
    await review(office, 'payment', '25', null, 'Fictional mistaken receipt reference.');
    const paid = await confirm(office, base);
    await review(office, 'refund', '10', paid.command.operation_id, 'Fictional mistaken refund reference.');
    const refund = await confirm(office, base);
    const fixes = body(office).getByRole('region', { name: 'Entries recorded in error' });
    await expect(fixes.getByRole('button', { name: /^Correct payment/ })).toHaveCount(0);
    await fixes.getByRole('button', { name: /^Correct refund: Completed refund · \$10\.00/ }).press('Enter');
    await expect(body(office).getByRole('region', { name: 'Entry recorded in error' })).toContainText('Fictional mistaken refund reference.');
    await body(office).getByLabel('Reason', { exact: false }).fill(reason);
    await button(office, 'Review decision').press('Enter');
    const restored = await confirm(office, base, 'lost');
    expect(restored.command.details).toEqual({ refund_id: refund.command.operation_id,
        payment_id: paid.command.operation_id, minor: 1000 });
    expect(await minimized(page, fee)).toMatchObject({ net_minor: 2500, refunds: [],
        corrected: [{ action: 'refund', payment_id: paid.command.operation_id, minor: 1000 }] });
    await body(office).getByRole('region', { name: 'Entries recorded in error' })
        .getByRole('button', { name: /^Correct payment: Payment · \$25\.00/ }).press('Enter');
    await body(office).getByLabel('Reason', { exact: false }).fill(reason);
    await button(office, 'Review decision').press('Enter');
    const removed = await confirm(office, base, 'current');
    expect(removed.command.details).toEqual({ payment_id: paid.command.operation_id, minor: 2500 });
    expect(await json(office, base + 'confirm/', removed.command)).toEqual(removed.receipt);
    const owner = await minimized(page, fee);
    expect(owner).toMatchObject({ net_minor: 0, cleared: false, payments: [], refunds: [] });
    expect(owner.corrected.map(item => item.action)).toEqual(['payment', 'refund']);
    expect(JSON.stringify(owner)).not.toContain('Fictional mistaken');
    await page.goto('/portal/student/transcripts/?fee=' + fee);
    const summary = page.locator('.service-fee-summary');
    await expect(summary.getByRole('list', { name: 'Corrected as recorded in error' })).toContainText('Payment · $25.00');
    await expect(summary.getByRole('list', { name: 'Corrected as recorded in error' })).toContainText('Completed refund · $10.00');
    await page.getByRole('button', { name: 'Fee decision history', exact: true }).press('Enter');
    const items = page.getByRole('listitem');
    await expect(items.filter({ hasText: 'Payment corrected as recorded in error' })).toHaveCount(1);
    await expect(items.filter({ hasText: 'Refund corrected as recorded in error' })).toHaveCount(1);
    await expect(items.filter({ hasText: /^Refund recorded/ })).toHaveCount(1);
    await expect(items.filter({ hasText: /^Payment recorded|^Payment received/ })).toHaveCount(1);
    await items.filter({ hasText: 'Payment corrected as recorded in error' })
        .getByRole('button', { name: 'View original payment 2' }).press('Enter');
    await expect(page.getByRole('heading', { name: 'Original fee payment' })).toBeFocused();
    await expect(page.locator('#campus-service-content')).toContainText('This payment was corrected as recorded in error');
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    // The office can still read the original refund decision by reference.
    const lookup = body(office).getByLabel('Fee decision reference', { exact: true });
    await lookup.fill(refund.command.operation_id);
    await lookup.press('Enter');
    await expect(body(office).getByRole('heading', { name: 'Recorded fee decision', exact: true }).locator('..'))
        .toContainText('Refund recorded · $10.00');
    expect((await facts(page)).balance_minor).toEqual(before.balance_minor);
});
