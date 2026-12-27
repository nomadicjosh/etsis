'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction, workspaceTool } = require('./support/workspace-actions.cjs');
const { fixture, id, person, student, feeId, program, term } = require('./support/service-fee-fixture.cjs');
async function accessible(page, drawer = false) {
    const scan = new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']);
    if (drawer) scan.include('#record-drawer');
    expect((await scan.analyze()).violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.locator(drawer ? '#drawer-body' : '#campus-service-content').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
}
test('staff configures optional prices in major currency units', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/workspace/applications/');
    await workspaceTool(page, 'Service fee policies');
    const form = page.locator('#drawer-body form').first();
    await expect(form.getByLabel('Amount', { exact: false })).toHaveValue('25.00');
    await form.getByLabel('Amount', { exact: false }).fill('30');
    await form.getByRole('button', { name: 'Save policy', exact: true }).click();
    await expect.poll(() => state.calls.filter(c => c.path === '/sis/service-fees/policies/application/').length).toBe(1);
    expect(state.calls.find(c => c.path === '/sis/service-fees/policies/application/').data.minor).toBe(3000);
    await page.setViewportSize({ width: 320, height: 900 });
    await accessible(page, true); expect(state.errors).toEqual([]);
});
test('checking a fee policy after a lost reply keeps the draft and reads only the current policy', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/workspace/applications/');
    await workspaceTool(page, 'Service fee policies');
    const form = page.locator('#drawer-body form').first();
    const amount = form.getByLabel('Amount', { exact: false });
    const save = form.getByRole('button', { name: 'Save policy', exact: true });
    await amount.fill('30.00');
    state.losePolicySave = true;
    await save.press('Enter');
    await expect(form).toContainText('Check the current fee policy before saving this draft again.');
    await expect(save).toBeDisabled();
    await form.getByRole('button', { name: 'Refresh current fee policy', exact: true }).press('Enter');
    await expect(form).toContainText('The current fee policy matches this draft.');
    await expect(amount).toHaveValue('30.00');
    expect(state.calls.filter(call => call.path === '/sis/service-fees/policies/application/')).toHaveLength(1);

    state.policies.application = { ...state.policies.application, revision: 3, minor: 3100 };
    await amount.fill('32.00');
    await save.press('Enter');
    await expect(save).toBeDisabled();
    await form.getByRole('button', { name: 'Refresh current fee policy', exact: true }).press('Enter');
    await expect(form).toContainText('Current fee policy · $31.00');
    await expect(amount).toHaveValue('32.00');
    await save.press('Enter');
    await expect(form).toContainText('Current fee policy · $32.00');
    expect(state.calls.filter(call => call.path.endsWith('/policies/application/')).map(call => call.data.version))
        .toEqual([1, 2, 3]);
    expect(state.errors).toEqual([]);
});
test('person fee drawer reviews a waiver and returns to the person record', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/workspace/people/');
    await page.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await page.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Applicant', exact: true }).click();
    await recordAction(page, 'Application and transcript fees');
    await page.getByRole('button', { name: 'View fee', exact: true }).click();
    await page.getByRole('button', { name: 'Review fee waiver', exact: true }).click();
    await page.locator('#drawer-body').getByLabel('Reason', { exact: false }).fill('Fictional approved hardship waiver.');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional approved hardship waiver.');
    await page.getByRole('button', { name: 'Back to fee', exact: true }).click();
    await expect(page.locator('#drawer-body').getByLabel('Reason', { exact: false })).toHaveValue('Fictional approved hardship waiver.');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect(page.locator('#drawer-body b')).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 900 }); await accessible(page, true);
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Authorized waiver');
    await expect(page.locator('#drawer-body dt').filter({ hasText: 'Remaining payment' }).locator('xpath=following-sibling::dd[1]')).toHaveText('$0.00');
    const call = state.calls.find(c => c.path.endsWith('/confirm/'));
    expect(call.csrf).toBe('fictional-test-token');
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('tablist', { name: 'Person record sections' })).toBeVisible(); expect(state.errors).toEqual([]);
});
test('application fee clears before questions and uses the retained fee as submission receipt', async ({ page }) => {
    const state = await fixture(page);
    await page.goto(`/portal/apply/?program=${program}&term=${term}`);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review payment', exact: true })).toBeVisible();
    await expect(page.getByLabel('Fictional plans', { exact: false })).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 900 }); await accessible(page);
    state.cleared = true;
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await page.getByLabel('Fictional plans', { exact: false }).fill('Fictional plans for the coming year.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect.poll(() => state.used).toBe(true);
    const call = state.calls.find(c => c.path.endsWith('/submissions/'));
    expect(call.data.submission_id).toBe(feeId); expect(call.csrf).toBe('fictional-test-token'); expect(state.errors).toEqual([]);
});

test('applicant returns from payment activity to the same pending application fee', async ({ page }) => {
    const state = await fixture(page);
    await page.goto(`/portal/apply/?program=${program}&term=${term}`);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    const body = page.locator('#campus-dialog-body');
    const gate = page.getByRole('region', { name: 'Payment required', exact: true });
    await gate.getByRole('button', { name: 'Payment activity', exact: true }).click();
    await expect(body).toContainText('Capture reserved');
    await body.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.locator('#campus-dialog')).not.toBeVisible();
    await expect(gate.getByRole('button', { name: 'Review payment', exact: true })).toBeVisible();
    await expect(gate).toContainText('Fictional <b>program</b>');
    expect(state.calls.filter(c => c.path.endsWith('/service-fees/prepare/'))).toHaveLength(1);
    expect(state.errors).toEqual([]);
});

for (const issue of ['', 'different payment', 'duplicate refund', 'inconsistent total']) {
    const scenario = issue ? 'rejects ' + issue : 'opens its exact payment breakdown and returns to the same action';
    test('a posted fee checkout ' + scenario, async ({ page }) => {
        await fixture(page);
        const activity = `/portal/api/payment-activity/fee/${feeId}/`;
        await page.route('**' + activity, route => route.fulfill({ json: {
            target: { kind: 'fee', id: feeId, channel: 'owner', after: null }, held_minor: 0, next_after: null,
            items: [{ id: id(99), state: 'paid', origin: 'owner', collection: 'card', currency: 'USD',
                authorized_minor: 2500, capture_minor: 2500, received_minor: 2500, fee_payment_version: 4,
                can_retry: false, receipts: [] }],
        } }));
        let checks = 0;
        await page.route(`**/portal/api/service-fees/${feeId}/history/`, route => {
            expect(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')))
                .toEqual({ payment_version: 4 });
            if (++checks === 1) return route.fulfill({ status: 503, json: {} });
            const refund = { version: 5, payment_version: 4, action: 'refund', currency: 'USD', minor: 1000,
                recorded_at: '2026-08-11T12:00:00Z' };
            const adjustments = issue === 'different payment' ? [{ ...refund, payment_version: 3 }]
                : issue === 'duplicate refund' ? [refund, refund] : [refund];
            return route.fulfill({ json: { fee_id: feeId, refund_minor: issue === 'duplicate refund' ? 2000 : issue === 'inconsistent total' ? 900 : 1000,
                bank_return_minor: 0, adjustments,
                payment: { version: 4, action: 'payment', currency: 'USD', minor: 2500, net_minor: 2500,
                    balance_after: { basis: 'quote', quote_minor: 2500, due_minor: 0, excess_minor: 0 },
                    recorded_at: '2026-08-10T12:00:00Z', payment_version: null },
            } });
        });
        await page.goto(`/portal/apply/?program=${program}&term=${term}`);
        await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
        await page.getByRole('region', { name: 'Payment required', exact: true })
            .getByRole('button', { name: 'Payment activity', exact: true }).click();
        const body = page.locator('#campus-dialog-body');
        const viewPayment = body.getByRole('button', { name: 'View recorded fee payment', exact: true });
        await viewPayment.press('Enter');
        await body.getByRole('button', { name: 'Retry fee read', exact: true }).press('Enter');
        if (issue) {
            await expect(body).toContainText('Private workflow details have been cleared');
            await expect(body.getByRole('list', { name: 'Refunds, account credits and bank returns for this payment' })).toHaveCount(0);
            return;
        }
        await expect(body.getByRole('heading', { name: 'Original fee payment', exact: true })).toBeFocused();
        await expect(body).toContainText('$15.00');
        await body.getByRole('button', { name: 'Back to payment activity', exact: true }).press('Enter');
        await expect(viewPayment).toBeFocused();
        expect(checks).toBe(2);
    });
}

test('staff returns from payment activity to its fee and original person record', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/workspace/people/');
    await page.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await page.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Applicant', exact: true }).click();
    await recordAction(page, 'Application and transcript fees');
    await page.getByRole('button', { name: 'View fee', exact: true }).click();
    const body = page.locator('#drawer-body');
    await body.getByRole('button', { name: 'Payment activity', exact: true }).click();
    await expect(body).toContainText('Capture reserved');
    await body.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(body.getByRole('button', { name: 'Review fee waiver', exact: true })).toBeVisible();
    await body.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('tablist', { name: 'Person record sections' })).toBeVisible();
    expect(state.errors).toEqual([]);
});

test('completed transcript fee activity returns to the existing page without opening an old dialog', async ({ page }) => {
    const state = await fixture(page, 'transcript');
    state.cleared = true; state.used = true;
    await page.goto('/portal/student/transcripts/');
    const content = page.locator('#campus-service-content');
    await content.getByRole('button', { name: 'Payment activity', exact: true }).click();
    const body = page.locator('#campus-dialog-body');
    await expect(body).toContainText('Payment recorded');
    await body.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.locator('#campus-dialog')).not.toBeVisible();
    await expect(content).toContainText('Applied to the accepted request');
    expect(state.errors).toEqual([]);
});
test('official request waits for confirmed payment while unofficial transcripts stay available', async ({ page }) => {
    const state = await fixture(page, 'transcript');
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review payment', exact: true })).toBeVisible();
    expect(state.calls.filter(c => c.path === '/portal/api/transcripts/')).toHaveLength(0);
    await expect(page.getByRole('button', { name: /View unofficial record/ })).toBeVisible();
    state.cleared = true;
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect.poll(() => state.used).toBe(true);
    expect(state.calls.find(c => c.path === '/portal/api/transcripts/').data.request_id).toBe(feeId);
    expect(state.errors).toEqual([]);
});

test('applicants explicitly review ACH before checkout and changing method invalidates that review', async ({ page }) => {
    const state = await fixture(page); state.methods = ['card', 'ach'];
    await page.goto(`/portal/apply/?program=${program}&term=${term}`);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    const method = page.getByLabel('Payment method', { exact: true });
    await expect(method).toHaveValue('');
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    await expect(method).toBeFocused();
    await expect(page.getByRole('button', { name: 'Pay securely', exact: true })).toHaveCount(0);
    await method.selectOption('card');
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Pay securely', exact: true })).toBeVisible();
    await method.selectOption('ach');
    await expect(page.getByRole('button', { name: 'Pay securely', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Pay securely', exact: true })).toBeFocused();
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('This fee stays unpaid until the server verifies receipt.');
    await page.setViewportSize({ width: 320, height: 950 }); await accessible(page);
    await page.getByRole('button', { name: 'Pay securely', exact: true }).focus();
    if (process.env.ETSIS_FEE_BANK_SCREENSHOT) await page.getByRole('region', { name: 'Payment required', exact: true }).screenshot({ path: process.env.ETSIS_FEE_BANK_SCREENSHOT });
    await page.setViewportSize({ width: 640, height: 1000 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await accessible(page);
    expect(await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }))).not.toContain(feeId);
    await page.route('https://checkout.stripe.com/**', route => route.fulfill({ body: '<h1>Fictional bank checkout</h1>', contentType: 'text/html' }));
    await page.getByRole('button', { name: 'Pay securely', exact: true }).click();
    await expect(page).toHaveURL('https://checkout.stripe.com/c/pay/fictional');
    expect(state.calls.find(c => c.path.endsWith('/checkout/'))).toMatchObject({ data: { collection: 'ach' }, csrf: 'fictional-test-token' });
    expect(state.errors).toEqual([]);
});

test('pending transcript bank payments offer status and clear only after server receipt', async ({ page }) => {
    const state = await fixture(page, 'transcript'); state.methods = ['card', 'ach'];
    state.pending = { collection: 'ach', state: 'processing', amount_minor: 2500, can_resume: false };
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('A payment is being verified.');
    await expect(page.getByLabel('Payment method', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Resume original checkout', exact: true })).toHaveCount(0);
    expect(state.calls.filter(c => c.path.endsWith('/checkout/') || c.path === '/portal/api/transcripts/')).toHaveLength(0);
    state.cleared = true; state.pending = null;
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect.poll(() => state.used).toBe(true);
    expect(state.calls.filter(c => c.path === '/portal/api/transcripts/')).toHaveLength(1);
    expect(state.errors).toEqual([]);
});

test('an earlier card fee session resumes its original choice when only ACH is now offered', async ({ page }) => {
    const state = await fixture(page); state.methods = ['ach'];
    state.pending = { collection: 'card', state: 'open', amount_minor: 2500, can_resume: true };
    await page.goto(`/portal/apply/?program=${program}&term=${term}`);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await expect(page.getByLabel('Payment method', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('Credit or debit card');
    await page.route('https://checkout.stripe.com/**', route => route.fulfill({ body: '<h1>Fictional earlier checkout</h1>', contentType: 'text/html' }));
    await page.getByRole('button', { name: 'Resume original checkout', exact: true }).click();
    await expect(page).toHaveURL('https://checkout.stripe.com/c/pay/fictional');
    expect(state.calls.find(c => c.path.endsWith('/checkout/')).data).toEqual({});
    expect(state.errors).toEqual([]);
});

test('access loss removes a fee review and prevents an earlier confirmation from remaining actionable', async ({ page }) => {
    const state = await fixture(page);
    await page.goto(`/portal/apply/?program=${program}&term=${term}`);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    state.denied = true;
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('Your access to this fee changed.');
    await expect(page.getByRole('button', { name: 'Pay securely', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Payment method', { exact: true })).toHaveCount(0);
    expect(state.calls.filter(c => c.path.endsWith('/checkout/'))).toHaveLength(0);
});

test('a late checkout response cannot redirect after fee access was lost', async ({ page }) => {
    const state = await fixture(page);
    let release, pending = false;
    const held = new Promise(resolve => { release = resolve; });
    await page.route(`**/portal/api/service-fees/${feeId}/checkout/`, async route => {
        pending = true; await held;
        await route.fulfill({ json: { url: 'https://checkout.stripe.com/c/pay/fictional-late', cleared: false } });
    });
    await page.goto(`/portal/apply/?program=${program}&term=${term}`);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    await page.getByRole('button', { name: 'Pay securely', exact: true }).click();
    await expect.poll(() => pending).toBe(true);
    state.denied = true;
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('Your access to this fee changed.');
    const completed = page.waitForResponse(response => response.url().endsWith(`/service-fees/${feeId}/checkout/`));
    release(); await (await completed).finished();
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
    await expect(page).toHaveURL(/\/portal\/apply\//);
    await expect(page.getByRole('button', { name: 'Pay securely', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('a paid quote resumes the selected application after returning to the page', async ({ page }) => {
    const state = await fixture(page); state.cleared = true;
    await page.goto('/portal/apply/');
    await page.getByRole('button', { name: 'Resume application', exact: true }).click();
    await expect(page.getByLabel('Fictional plans', { exact: false })).toBeVisible();
    await expect(page.getByLabel('Choose your academic program', { exact: true })).toHaveValue(program);
    await expect(page.getByRole('button', { name: 'Review payment', exact: true })).toHaveCount(0);
    expect(state.calls.filter(c => c.path.endsWith('/checkout/'))).toHaveLength(0);
    expect(state.errors).toEqual([]);
});

test('owner fee paging and history retry exact reads and restore the selected fee', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page);
    s.feePages = true;
    s.historyPages = true;
    await page.goto('/portal/apply/');
    const scope = page.getByRole('region', { name: 'Application and transcript fees', exact: true });
    const control = name => scope.getByRole('button', { name, exact: true });
    const history = control('Fee decision history');
    // Each fee summary has its own region, so scope directory controls to the outer application section.
    const list = page.locator('#campus-service-content section').filter({
        has: page.getByRole('heading', { name: 'Application and transcript fees', exact: true }),
    }).last();
    const inList = name => list.getByRole('button', { name, exact: true });
    await expect(history).toHaveCount(10);
    s.faults.ownerPage = 503;
    await inList('Load more fees').click();
    await expect(inList('Keep the last loaded fee view')).toBeVisible();
    await expect(history.first()).toBeDisabled();
    await inList('Keep the last loaded fee view').click();
    await expect(history.first()).toBeEnabled();
    await inList('Load more fees').click();
    await expect(inList('Retry fee read')).toBeVisible();
    s.faults.ownerPage = 0;
    await inList('Retry fee read').click();
    await expect(history).toHaveCount(1);
    await history.click();
    await expect(page.getByRole('heading', { name: 'Fee decision history', exact: true })).toBeVisible();
    await expect(page.locator('#campus-service-content')).not.toContainText('Fictional private amount evidence');
    s.faults.ownerHistory = 409;
    await page.getByRole('button', { name: 'Earlier decisions', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry fee read', exact: true });
    await expect(retry).toBeVisible();
    s.faults.ownerHistory = 0;
    await retry.press('Enter');
    await expect(page.getByText('Fee assessed · 2026-08-10 · $25.00', { exact: true })).toBeVisible();
    await accessible(page);
    expect(s.calls.filter(c => c.path === `/portal/api/service-fees/${feeId}/history/`).map(c => c.data.before)).toEqual([201, 2, 2]);
    await page.getByRole('button', { name: 'Back to fee list', exact: true }).press('Enter');
    await expect(history).toBeFocused();
    expect(s.calls.filter(c => c.path === '/portal/api/service-fees/page/' && c.data.after).map(c => c.data.after)).toEqual(Array(4).fill(id(11)));
    s.wrongHistory = true;
    await history.click();
    await expect(page.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(page.getByRole('button', { name: 'Back to fee list', exact: true })).toHaveCount(0);
    await expect(page.getByText('Fictional <b>program</b>', { exact: false })).toHaveCount(0);
    expect(s.calls.filter(c => c.path.startsWith('/portal/api/service-fees/')).every(c => c.csrf)).toBe(true);
    expect(s.errors).toEqual([]);
});

test('a returned bank payment and earlier refund remain traceable across history pages with negative net payments', async ({ page }) => {
    const s = await fixture(page);
    s.payments = [{ payment_id: id(8), minor: 2500 }];
    s.refunds = [{ payment_id: id(8), minor: 500 }];
    s.bankReturns = [{ payment_id: id(8), minor: 2500 }];
    s.netMinor = -500;
    const path = `/portal/api/service-fees/${feeId}/history/`;
    const events = [];
    function add(action, minor, net_minor, payment_version = null) {
        events.unshift({ version: events.length + 1, action, currency: 'USD', recorded_at: '2026-08-10T10:00:00Z',
            minor, net_minor, payment_version, reason: null });
    }
    add('assess', null, 0);
    events[0].policy = { revision: 1, currency: 'USD', minor: 2500, waivers: true };
    add('capture_reserve', null, 0);
    add('payment', 2500, 2500);
    events[0].balance_after = { basis: 'quote', quote_minor: 2500, due_minor: 0, excess_minor: 0 };
    add('refund', 500, 2000, 3);
    events[0].balance_after = { basis: 'quote', quote_minor: 2500, due_minor: 500, excess_minor: 0 };
    for (let i = 0; i < 19; i++) add('capture_progress', null, 2000);
    add('bank_return', 2500, -500, 3);
    events[0].balance_after = { basis: 'quote', quote_minor: 2500, due_minor: 3000, excess_minor: 0 };
    let wrong = false;
    const requests = [];
    await page.route('**' + path, route => {
        const { before, payment_version, adjustment_version } = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        requests.push(payment_version ? { payment_version, adjustment_version } : before);
        if (payment_version) {
            const payment = events.find(event => event.version === payment_version);
            const adjustment = events.find(event => event.version === adjustment_version);
            return route.fulfill({ json: { fee_id: feeId, payment,
                adjustments: events.filter(entry => entry.payment_version === payment_version).reverse(),
                adjustment: wrong ? { ...adjustment, version: 5 } : adjustment,
                payment_net_after_minor: adjustment_version === 4 ? 2000 : -500,
                refund_minor: 500, bank_return_minor: 2500 } });
        }
        const rows = events.filter(event => event.version < before);
        const items = rows.slice(0, 20);
        return route.fulfill({ json: { fee_id: feeId, before, items, next_before: rows.length > 20 ? items.at(-1).version : null } });
    });
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/portal/apply/');
    const root = page.locator('#campus-service-content');
    const amount = label => root.locator('.service-fee-summary').getByText(label, { exact: true })
        .locator('xpath=following-sibling::dd[1]');
    await expect(amount('Quoted fee')).toHaveText('$25.00');
    await expect(amount('Total payments received')).toHaveText('$25.00');
    await expect(amount('Total completed refunds')).toHaveText('$5.00');
    await expect(amount('Total verified bank returns')).toHaveText('$25.00');
    await expect(amount('Net payments')).toHaveText('-$5.00');
    await expect(amount('Remaining payment')).toHaveText('$30.00');
    await accessible(page);
    const button = name => root.getByRole('button', { name, exact: true });
    await button('Fee decision history').press('Enter');
    await expect(root).toContainText('Verified bank payment return');
    await expect(root).toContainText('Fee at the time of the bank return · $25.00');
    await expect(root).toContainText('Remaining payment on this fee after the bank return · $30.00');
    const link = button('View original payment 3');
    await link.press('Enter');
    await expect(root.getByRole('heading', { name: 'Original fee payment' })).toBeFocused();
    await expect(root).toContainText('Payment received');
    const paymentAmount = label => root.getByText(label, { exact: true }).locator('xpath=following-sibling::dd[1]');
    await expect(paymentAmount('Net from this payment immediately after this decision')).toHaveText('-$5.00');
    const changes = root.getByRole('list', { name: 'Refunds, account credits and bank returns for this payment' }).getByRole('listitem');
    await expect(changes).toHaveCount(2);
    await expect(changes.first()).toContainText('Net from this payment after this decision · $20.00');
    await expect(changes.last()).toContainText('Net from this payment after this decision · -$5.00');
    await expect(paymentAmount('Completed refunds for this payment')).toHaveText('$5.00');
    await expect(paymentAmount('Verified bank returns for this payment')).toHaveText('$25.00');
    await expect(root).toContainText('Remaining payment on this fee after the bank return · $30.00');
    await expect(paymentAmount('Net from this payment')).toHaveText('-$5.00');
    await accessible(page);
    await button('Back to fee history').press('Enter');
    await expect(link).toBeFocused();
    await button('Earlier decisions').press('Enter');
    await expect(root).toContainText('Online payment reserved');
    await expect(root).toContainText('Refund recorded');
    await expect(root).toContainText('Remaining payment on this fee after the refund · $5.00');
    const breakdown = button('View payment breakdown 3');
    await breakdown.press('Enter');
    await expect(paymentAmount('Net from this payment')).toHaveText('-$5.00');
    await button('Back to fee history').press('Enter');
    await expect(breakdown).toBeFocused();
    await link.press('Enter');
    await expect(paymentAmount('Net from this payment immediately after this decision')).toHaveText('$20.00');
    await expect(paymentAmount('Net from this payment')).toHaveText('-$5.00');
    await button('Back to fee history').press('Enter');
    wrong = true;
    await link.press('Enter');
    await expect(root).toContainText('Private workflow details have been cleared');
    await expect(root).not.toContainText('Refund recorded');
    expect(requests).toEqual([201, { payment_version: 3, adjustment_version: 24 }, 201, 5,
        { payment_version: 3 }, 5, { payment_version: 3, adjustment_version: 4 }, 5,
        { payment_version: 3, adjustment_version: 4 }]);
    expect(s.errors).toEqual([]);
});

for (const failure of ['different fee', 'different term', 'denied', 'applied', 'selection changed']) {
    test('application fee recheck protects answers after ' + failure, async ({ page }) => {
        const s = await fixture(page);
        s.cleared = true;
        await page.goto(`/portal/apply/?program=${program}&term=${term}`);
        await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
        const draft = page.getByLabel('Fictional plans', { exact: false });
        const answer = 'Fictional plans only for the selected term.';
        await draft.fill(answer);
        await page.getByRole('button', { name: 'Review answers', exact: true }).click();
        let submitted = 0;
        await page.route('**/submissions/', route => {
            submitted++;
            return route.fulfill({ status: 422, json: { errors: [{ field: 'fee', message: 'Fictional changed fee.' }] } });
        });
        const path = `**/portal/api/service-fees/${feeId}/`;
        let release;
        const gate = new Promise(resolve => { release = resolve; });
        await page.route(path, async route => {
            if (failure === 'selection changed') await gate;
            if (failure === 'denied') return route.fulfill({ status: 403, json: {} });
            await route.fulfill({ json: {
                required: true, cleared: true, methods: [], purpose: 'application',
                fee_id: failure === 'different fee' ? id(88) : feeId,
                applied_to: failure === 'applied' ? id(77) : null,
                target: { program_id: program, term_id: failure === 'different term' ? id(66) : term },
            } });
        });
        const loading = page.waitForRequest(path);
        const checked = page.waitForResponse(path);
        await page.getByRole('button', { name: 'Submit application', exact: true }).click();
        await loading;
        try {
            if (failure === 'selection changed') {
                page.once('dialog', dialog => dialog.accept());
                await page.getByLabel('When would you like to begin?').selectOption({ index: 0 });
                await expect(page.getByLabel('When would you like to begin?')).toHaveValue('');
            }
        } finally {
            release();
        }
        await (await checked).finished();
        if (failure !== 'selection changed')
            await expect(page.locator('main')).toContainText('Private workflow details have been cleared');
        await expect(draft).toHaveCount(0);
        await expect(page.locator('main')).not.toContainText(answer);
        await expect(page.getByRole('button', { name: 'Submit application', exact: true })).toHaveCount(0);
        expect(submitted).toBe(1);
        expect(s.errors).toEqual([]);
    });
}

test('a correction links to the earlier waiver across pages even after partial refunds change the unpaid amount', async ({ page }) => {
    const s = await fixture(page);
    s.netMinor = 300;
    const events = [];
    function add(action, minor, net_minor, payment_version = null, waiver_version = null) {
        events.unshift({ version: events.length + 1, action, currency: 'USD', recorded_at: '2026-08-10T10:00:00Z',
            minor, net_minor, payment_version, waiver_version, reason: null });
    }
    add('assess', null, 0);
    events[0].policy = { revision: 1, currency: 'USD', minor: 2500, waivers: true };
    add('payment', 500, 500);
    events[0].balance_after = { basis: 'quote', quote_minor: 2500, due_minor: 2000, excess_minor: 0 };
    add('waive', 2000, 500);
    events[0].balance_after = { basis: 'waived', quote_minor: 2500, due_minor: 0, excess_minor: 0 };
    for (let i = 1; i <= 20; i++) {
        add('refund', 10, 500 - i * 10, 2);
        events[0].balance_after = { basis: 'waived', quote_minor: 2500, due_minor: 0, excess_minor: 0 };
    }
    add('void_waiver', 2200, 300, null, 3);
    events[0].balance_after = { basis: 'quote', quote_minor: 2500, due_minor: 2200, excess_minor: 0 };
    let wrong = false;
    const reads = [];
    await page.route('**/portal/api/service-fees/' + feeId + '/history/', route => {
        const { before } = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        reads.push(before);
        const rows = events.filter(row => row.version < before);
        const items = rows.slice(0, 20);
        if (wrong && before === 4) items[0] = { ...items[0], minor: 2200 };
        return route.fulfill({ json: { fee_id: feeId, before, items, next_before: rows.length > 20 ? items.at(-1).version : null } });
    });
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/portal/apply/');
    const root = page.locator('#campus-service-content');
    const button = name => root.getByRole('button', { name, exact: true });
    await button('Fee decision history').press('Enter');
    const link = button('View original waiver 3');
    await link.press('Enter');
    await expect(root.getByRole('heading', { name: 'Original fee waiver' })).toBeFocused();
    await expect(root).toContainText('$20.00');
    await expect(root).toContainText('Remaining payment after the waiver · $0.00');
    await expect(root).toContainText('Remaining payment after the waiver correction · $22.00');
    await accessible(page);
    await button('Back to fee history').press('Enter');
    await expect(link).toBeFocused();
    wrong = true;
    await link.press('Enter');
    await expect(root).toContainText('Private workflow details have been cleared');
    expect(reads).toEqual([201, 4, 201, 4]);
    expect(s.errors).toEqual([]);
});

test('resuming a fee used in another tab never assesses a replacement', async ({ page }) => {
    const state = await fixture(page);
    state.cleared = true;
    await page.goto('/portal/apply/');
    const resume = page.getByRole('button', { name: 'Resume application', exact: true });
    await expect(resume).toBeVisible();
    state.used = true;
    await resume.press('Enter');
    const used = page.getByText(/This fee was already used/);
    await expect(used).toBeFocused();
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await expect(used).toBeFocused();
    await expect(page.locator('.application-intake')).toHaveCount(0);
    expect(state.calls.filter(call => call.path.endsWith('/service-fees/prepare/'))).toHaveLength(0);
    expect(state.calls.filter(call => call.path.endsWith('/service-fees/' + feeId + '/'))).toHaveLength(2);
    expect(state.errors).toEqual([]);
});

test('owner fee lookup retries its exact reference, returns to the selected page and stays keyboard accessible', async ({ page }) => {
    const state = await fixture(page);
    state.feePages = true;
    await page.goto('/portal/apply/');
    const input = page.getByLabel('Fee assessment reference', { exact: true });
    const control = name => page.getByRole('button', { name, exact: true });
    const reads = () => state.calls.filter(call => call.path === '/portal/api/service-fees/page/').map(call => call.data);
    await expect(input).toBeVisible();
    await input.fill('missing');
    await input.press('Enter');
    expect(await input.evaluate(node => node.validity.customError)).toBe(true);
    expect(reads()).toHaveLength(1);
    await control('Load more fees').click();
    await expect(control('Fee decision history')).toHaveCount(1);
    state.faults.ownerPage = 503;
    await input.fill(feeId);
    await input.press('Enter');
    await expect(control('Retry fee read')).toBeVisible();
    state.faults.ownerPage = 0;
    await control('Retry fee read').press('Enter');
    const back = control('Return to the previous fee page');
    await expect(page.locator('.service-fee-summary h3')).toBeFocused();
    const query = { purpose: 'application', person_id: person, fee_id: feeId };
    expect(reads().slice(-2)).toEqual([query, query]);
    await page.setViewportSize({ width: 320, height: 800 });
    await accessible(page);
    await back.press('Enter');
    await expect(input).toBeFocused();
    expect(reads().at(-1)).toEqual({ person_id: person, purpose: 'application', after: id(11) });
    expect(state.errors).toEqual([]);
});

for (const problem of ['owner', 'purpose', 'reference', 'cursor', 'unexpected item', 'denied']) {
    test('owner fee lookup clears a response with ' + problem, async ({ page }) => {
        const state = await fixture(page);
        await page.goto('/portal/apply/');
        const input = page.getByLabel('Fee assessment reference', { exact: true });
        await expect(input).toBeVisible();
        if (problem === 'denied') state.faults.ownerPage = 403;
        else state.lookupOverride = { owner: { person_id: id(90) }, purpose: { purpose: 'transcript' },
            reference: { fee_id: id(99) }, cursor: { next_after: feeId }, 'unexpected item': { items: [{ fee_id: id(70) }] } }[problem];
        await input.fill(feeId);
        await input.press('Enter');
        await expect(page.locator('.service-fee-summary')).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Return to the previous fee page' })).toHaveCount(0);
        await expect(page.locator('#campus-service-content [role="alert"]').filter({ hasText: /access|cleared/i }).first()).toBeVisible();
        expect(state.errors).toEqual([]);
    });
}

for (const problem of ['application', 'person', 'late']) {
    test('opening the application for a used fee rejects a mismatched or retired result — ' + problem, async ({ page }) => {
        const state = await fixture(page);
        state.used = true;
        state.cleared = true;
        await page.goto('/portal/apply/');
        const host = page.locator('#campus-service-content');
        const link = host.getByRole('button', { name: 'View the application for this fee' });
        await expect(link).toBeVisible();
        await expect(host.getByRole('button', { name: 'Resume application', exact: true })).toHaveCount(0);
        const path = '/portal/api/applications/?application=' + id(6);
        await page.route('**' + path, async route => {
            if (problem === 'late') await host.getByRole('button', { name: 'Fee decision history' }).click();
            await route.fulfill({ json: { person_id: person, next_after: null, items: [{
                person_id: problem === 'person' ? id(8) : person, id: problem === 'application' ? id(7) : id(6),
                program_id: program, entry_term_id: term, status: 'submitted', program_title: 'Private unverified program',
            }] } });
        });
        const read = page.waitForResponse(res => res.url().endsWith(path));
        await link.press('Enter');
        await read;
        if (problem === 'late') {
            await expect(host.getByRole('button', { name: 'Back to fee list' })).toBeVisible();
            await expect(host).not.toContainText('Checking your application status');
        } else {
            await expect(host.getByRole('alert')).toContainText('could not verify the applicant');
            await expect(link).toHaveCount(0);
        }
        await expect(host).not.toContainText('Private unverified program');
        expect(state.calls.filter(call => call.path.endsWith('/service-fees/prepare/'))).toHaveLength(0);
        expect(state.errors).toEqual([]);
    });
}

for (const [description, net, currency] of [
    ['a negative reassessment balance from payments', -500, 'USD'],
    ['a payment moved between currencies', 500, 'EUR'],
]) test('fee history clears an inconsistent reassessment with ' + description, async ({ page }) => {
    const state = await fixture(page);
    const policy = { revision: 1, minor: 2500, currency: 'USD', waivers: true };
    const event = { action: 'reassess', version: 3, previous_policy: policy,
        policy: { ...policy, currency, revision: 2, minor: 1500 }, net_minor: net,
        minor: null, payment_version: null, recorded_at: '2026-08-10T10:00:00Z' };
    await page.route('**/portal/api/service-fees/' + feeId + '/history/', route => route.fulfill({
        json: { fee_id: feeId, before: 201, items: [event], next_before: null },
    }));
    await page.goto('/portal/apply/');
    const root = page.locator('#campus-service-content');
    await root.getByRole('button', { name: 'Fee decision history', exact: true }).press('Enter');
    await expect(root).toContainText('Private workflow details have been cleared');
    await expect(root).not.toContainText('Fee reassessed');
    expect(state.errors).toEqual([]);
});

for (const problem of ['missing balance', 'incorrect due', 'applied before return', 'changed quote on original payment', 'different payment currency']) {
    test(`bank return refuses ${problem} before displaying a fee balance`, async ({ page }) => {
        const s = await fixture(page);
        s.payments = [{ payment_id: id(8), minor: 2500 }];
        s.bankReturns = [{ payment_id: id(8), minor: 2500 }];
        s.netMinor = 0;
        const payment = { version: 3, action: 'payment', currency: 'USD', recorded_at: '2026-08-10T10:00:00Z',
            balance_after: { basis: 'quote', quote_minor: 2500, due_minor: 0, excess_minor: 0 },
            minor: 2500, net_minor: 2500, payment_version: null, reason: null };
        const item = { ...payment, action: 'bank_return', version: 4, payment_version: 3, net_minor: 0,
            balance_after: { basis: 'quote', quote_minor: 2500, due_minor: 2500, excess_minor: 0 } };
        if (problem === 'missing balance') delete item.balance_after;
        if (problem === 'incorrect due') item.balance_after.due_minor = 0;
        if (problem === 'applied before return') Object.assign(item.balance_after, { basis: 'applied', due_minor: 0 });
        await page.route(`**/portal/api/service-fees/${feeId}/history/`, route => {
            const request = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
            if (request.payment_version) {
                const adjustment = problem === 'different payment currency' ? item
                    : { ...item, balance_after: { ...item.balance_after, quote_minor: 2600, due_minor: 2600 } };
                if (problem === 'different payment currency') payment.currency = 'EUR';
                return route.fulfill({ json: { fee_id: feeId, payment, adjustment, payment_net_after_minor: 0,
                    adjustments: [adjustment], refund_minor: 0, bank_return_minor: 2500 } });
            }
            return route.fulfill({ json: { fee_id: feeId, before: request.before, items: [item, payment], next_before: null } });
        });
        await page.goto('/portal/apply/');
        const root = page.locator('#campus-service-content');
        await root.getByRole('button', { name: 'Fee decision history', exact: true }).click();
        if (problem === 'changed quote on original payment' || problem === 'different payment currency') {
            await root.getByRole('button', { name: 'View original payment 3', exact: true }).click();
        }
        await expect(root).toContainText('Private workflow details have been cleared');
        await expect(root).not.toContainText('Verified bank payment return');
        expect(s.errors).toEqual([]);
    });
}

for (const problem of ['incorrect remaining fee', 'changed original quote']) {
    test('payment history rejects a privately loaded ' + problem, async ({ page }) => {
        const s = await fixture(page);
        s.netMinor = 500;
        const payment = { version: 2, action: 'payment', currency: 'USD', recorded_at: '2026-08-10T10:00:00Z',
            minor: 500, net_minor: 500, payment_version: null, reason: null,
            balance_after: { basis: 'quote', quote_minor: 2500, due_minor: 2000, excess_minor: 0 } };
        if (problem === 'incorrect remaining fee') payment.balance_after.due_minor = 500;
        await page.route(`**/portal/api/service-fees/${feeId}/history/`, route => {
            const query = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
            if (query.payment_version) return route.fulfill({ json: {
                fee_id: feeId, adjustments: [], refund_minor: 0, bank_return_minor: 0, payment: { ...payment,
                    balance_after: { ...payment.balance_after, quote_minor: 1500, due_minor: 1000 } },
            } });
            return route.fulfill({ json: { fee_id: feeId, before: query.before, items: [payment], next_before: null } });
        });
        await page.goto('/portal/apply/');
        const root = page.locator('#campus-service-content');
        await root.getByRole('button', { name: 'Fee decision history', exact: true }).click();
        if (problem === 'changed original quote') {
            await expect(root).toContainText('Remaining fee after the payment · $20.00');
            await root.getByRole('button', { name: 'View payment breakdown 2', exact: true }).press('Enter');
        }
        await expect(root).toContainText('Private workflow details have been cleared');
        await expect(root).not.toContainText('Original fee payment');
        expect(s.errors).toEqual([]);
    });
}

test('owners see money moved to their student account separately from refunds, in summary and history', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page);
    s.cleared = true; s.used = true; s.netMinor = 2500;
    s.payments = [{ payment_id: id(7), minor: 3000, currency: 'USD', channel: 'staff' }];
    s.credits = [{ payment_id: id(7), minor: 500 }];
    s.historyItems = [
        { version: 3, action: 'credit', currency: 'USD', minor: 500, net_minor: 2500, payment_version: 2, reason: null,
            balance_after: { basis: 'quote', quote_minor: 2500, due_minor: 0, excess_minor: 0 }, recorded_at: '2026-08-12T10:00:00Z' },
        { version: 2, action: 'payment', currency: 'USD', minor: 3000, net_minor: 3000, payment_version: null, reason: null,
            balance_after: { basis: 'quote', quote_minor: 2500, due_minor: 0, excess_minor: 500 }, recorded_at: '2026-08-11T10:00:00Z' },
        { version: 1, action: 'assess', policy: { revision: 1, minor: 2500, currency: 'USD', waivers: true }, minor: null,
            net_minor: 0, payment_version: null, reason: null, recorded_at: '2026-08-10T10:00:00Z' },
    ];
    await page.goto('/portal/apply/');
    const scope = page.locator('section.service-fee-summary');
    const total = scope.locator('dt').filter({ hasText: 'Total moved to the student account' }).locator('xpath=following-sibling::dd[1]');
    await expect(total).toHaveText('$5.00');
    await expect(scope).toContainText('separate from completed refunds');
    await expect(scope.locator('dt').filter({ hasText: 'Total completed refunds' })).toHaveCount(0);
    await page.getByRole('button', { name: 'Fee decision history', exact: true }).first().click();
    const history = page.locator('#campus-service-content');
    await expect(history).toContainText('Moved to student account · 2026-08-12 · $5.00 · Payment number 2');
    await expect(history).toContainText('Remaining payment on this fee after the credit');
    await accessible(page); expect(s.errors).toEqual([]);
});
test('owners see a payment corrected as recorded in error in summary and history without staff details', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const s = await fixture(page);
    s.netMinor = 0;
    s.corrected = [{ action: 'payment', payment_id: id(7), minor: 2500 }];
    s.historyItems = [
        { version: 3, action: 'void_payment', currency: 'USD', minor: 2500, net_minor: 0, payment_version: 2, corrects_version: 2,
            reason: null, balance_after: { basis: 'quote', quote_minor: 2500, due_minor: 2500, excess_minor: 0 }, recorded_at: '2026-08-12T10:00:00Z' },
        { version: 2, action: 'payment', currency: 'USD', minor: 2500, net_minor: 2500, payment_version: null, reason: null,
            balance_after: { basis: 'quote', quote_minor: 2500, due_minor: 0, excess_minor: 0 }, recorded_at: '2026-08-11T10:00:00Z' },
        { version: 1, action: 'assess', policy: { revision: 1, minor: 2500, currency: 'USD', waivers: true }, minor: null,
            net_minor: 0, payment_version: null, reason: null, recorded_at: '2026-08-10T10:00:00Z' },
    ];
    await page.goto('/portal/apply/');
    const scope = page.locator('section.service-fee-summary').first();
    await expect(scope.getByRole('list', { name: 'Corrected as recorded in error' })).toContainText('Payment · $25.00');
    await expect(scope).toContainText('They remain in fee history but no longer count toward the fee.');
    await page.getByRole('button', { name: 'Fee decision history', exact: true }).first().click();
    const history = page.locator('#campus-service-content');
    await expect(history).toContainText('Payment corrected as recorded in error · 2026-08-12 · $25.00 · Payment number 2');
    await expect(history).toContainText('Remaining payment on this fee after the payment correction · $25.00');
    await accessible(page); expect(s.errors).toEqual([]);
});
