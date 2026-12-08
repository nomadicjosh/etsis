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
    await expect(page.getByText('Fee assessed · 2026-08-10', { exact: true })).toBeVisible();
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
