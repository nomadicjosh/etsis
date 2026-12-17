const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {fixture,ownerFixture,openRequest,arrangement,id,drawer} = require('./support/payment-plan-fixture.cjs');
test('owner invoice navigation groups sources, restores the exact invoice button and handles a removed source', async ({ page }) => {
    const first = { invoice_id: id(5), name: 'Fictional tuition', minor: 12000 };
    const second = { invoice_id: id(6), name: 'Fictional section fee', minor: 15000 };
    let sources = [first, { ...first, name: 'Fictional credit fee', minor: 3000 }, second];
    const state = await ownerFixture(page, state => {
        state.alter.bill = bill => ({ ...bill, plan: { name: 'Fictional schedule', status: 'active',
            scheduled_minor: 30000, current_minor: 25000, sources,
            installments: [{ due_on: '2026-09-01', minor: 30000, covered_minor: 5000, outstanding_minor: 25000, status: 'upcoming' }] } });
    });
    const invoicePath = `/portal/api/tuition/invoices/${id(6)}/`;
    await page.route(`**${invoicePath}`, route => route.fulfill({ json: {
        id: id(6), bill_id: id(2), reference: 'INV-SECOND', currency: 'USD', recipient: { name: 'Fictional Student' },
        term_label: 'Fictional August', issued_at: '2026-08-10T12:00:00Z', due_on: '2026-08-31',
        total_minor: 18000, lines: [{ name: second.name, minor: 18000 }],
    } }));
    const dialog = page.locator('#campus-dialog');
    const buttons = dialog.getByRole('button', { name: 'Open original invoice', exact: true });
    await expect(buttons).toHaveCount(2);
    await expect(buttons.nth(1)).toHaveAccessibleDescription(/Fictional section fee/);
    await expect(dialog).toContainText('Fictional credit fee');
    await buttons.nth(1).click();
    await expect(dialog).toContainText('INV-SECOND');
    await dialog.getByRole('button', { name: 'Back to payment plan', exact: true }).click();
    await expect(buttons.nth(1)).toBeFocused();
    await buttons.nth(1).click();
    await expect(dialog).toContainText('INV-SECOND');
    sources = [first];
    await dialog.getByRole('button', { name: 'Back to payment plan', exact: true }).click();
    const missing = dialog.getByRole('status').filter({ hasText: 'That invoice is no longer listed' });
    await expect(missing).toBeFocused();
    await expect(buttons).toHaveCount(1);
    await expect(dialog).not.toContainText('INV-SECOND');
    await page.setViewportSize({ width: 320, height: 850 });
    expect(await dialog.evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBeTruthy();
    const axe = await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze();
    expect(axe.violations).toEqual([]);
    expect(state.errors).toEqual([]);
});

test('staff accepts a request with an adjusted schedule and connected original invoice return', async ({ page }) => {
    const state = await fixture(page); await openRequest(page);
    await expect(drawer(page)).toContainText('Fictional note <script>'); await expect(drawer(page).locator('script')).toHaveCount(0);
    await arrangement(page);
    await page.getByRole('spinbutton', { name: 'Installment amount', exact: true }).first().fill('100.00');
    await page.getByRole('spinbutton', { name: 'Installment amount', exact: true }).last().fill('200.00');
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect.poll(() => state.review?.data?.installments?.map(r => r.minor)).toEqual([10000, 20000]); expect(state.review.data.request_id).toBe(id(7));
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page)).toContainText('Accepted');
    await drawer(page).getByRole('button', { name: 'Open original invoice', exact: true }).click();
    await expect(drawer(page)).toContainText('INV-FICTIONAL');
    await drawer(page).getByRole('button', { name: 'Back to payment plan', exact: true }).click();
    await expect(drawer(page)).toContainText('Active');
    expect(state.calls.filter(c => c.path.endsWith('/confirm/')).every(c => c.csrf === 'fictional-test-token')).toBeTruthy(); expect(state.errors).toEqual([]);
});
test('template builder supports precise percentages and accessible narrow-screen reflow', async ({ page }) => {
    const state = await fixture(page); await page.setViewportSize({ width: 320, height: 850 });
    await drawer(page).getByRole('button', { name: 'Payment plan templates', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Create payment plan template', exact: true }).click();
    await page.getByRole('textbox', { name: 'Plan name', exact: true }).fill('Fictional precise plan');
    await page.getByRole('spinbutton', { name: 'Installment percentage', exact: true }).first().fill('33.33');
    await page.getByRole('spinbutton', { name: 'Installment percentage', exact: true }).last().fill('66.67');
    await page.getByLabel('Reason for this payment plan decision').fill('Fictional dated plan.');
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toBeVisible();
    expect(state.review.data.periods.map(p => p.basis_points)).toEqual([3333, 6667]);
    await page.getByRole('textbox', { name: 'Plan name', exact: true }).fill('Fictional edited plan');
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0);
    expect(await page.locator('#record-drawer').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBeTruthy();
    const axe = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze(); expect(axe.violations).toEqual([]);
    if (process.env.ETSIS_PLAN_SCREENSHOT) await page.locator('#record-drawer').screenshot({ path: process.env.ETSIS_PLAN_SCREENSHOT }); expect(state.errors).toEqual([]);
});
test('an empty template page for another position clears the payment plan controls', async ({ page }) => {
    const state = await fixture(page);
    await page.route('**/sis/tuition/plans/templates/', route => route.fulfill({
        json: { after: id(95), items: [], next_after: null },
    }));
    await drawer(page).getByRole('button', { name: 'Payment plan templates', exact: true }).click();
    await expect(drawer(page)).toContainText('Private workflow details have been cleared');
    await expect(drawer(page).getByRole('button', { name: 'Create payment plan template', exact: true })).toHaveCount(0);
    expect(state.calls.filter(call => call.path.endsWith('/confirm/'))).toEqual([]);
});
test('stale confirmation requires a fresh review while preserving custom installment inputs', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click(); state.stale = true;
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toBeDisabled();
    await expect(page.getByRole('spinbutton', { name: 'Installment amount', exact: true }).first()).toHaveValue('150');
    expect(state.errors).toEqual([]);
});
test('staff payment-plan request paging retries the original cursor and restores the selected request', async ({ page }) => {
    const state = await fixture(page);
    const row = number => ({ account_id: id(number), request_id: id(number + 100), student_id: id(71), term_id: id(72), currency: 'USD',
        bill_id: id(2), student_label: 'Fictional Student', term_label: 'Fictional August',
        installment_count: 1, first_due_on: '2026-08-31' });
    const cursors = [];
    state.accountId = id(120);
    state.requestId = id(220);
    await page.route('**/sis/tuition/plans/requests/**', route => {
        const after = new URL(route.request().url()).searchParams.get('after');
        cursors.push(after);
        if (cursors.length === 2) return route.fulfill({ status: 503, json: { error: 'Fictional private upstream details.' } });
        return route.fulfill({ json: { after,
            items: after ? [row(120)] : Array.from({ length: 20 }, (_, index) => row(100 + index)),
            next_after: after ? null : id(119) } });
    });
    await drawer(page).getByRole('button', { name: 'Payment plan requests', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Next page', exact: true }).click();
    await expect(drawer(page).getByRole('alert')).toBeFocused();
    await expect(drawer(page)).not.toContainText('Fictional private upstream details.');
    await drawer(page).getByRole('button', { name: 'Retry payment plan details', exact: true }).press('Enter');
    const selected = drawer(page).getByRole('button', { name: 'View payment plan', exact: true });
    await selected.click();
    await expect(drawer(page).getByRole('button', { name: 'Review an arrangement for this request', exact: true })).toBeVisible();
    await drawer(page).getByRole('button', { name: 'Back', exact: true }).click();
    await expect(selected).toBeFocused();
    await drawer(page).getByRole('button', { name: 'Previous page', exact: true }).press('Enter');
    await expect(selected).toHaveCount(20);
    expect(cursors).toEqual([null, id(119), id(119), id(119), null]);
    expect(state.review).toBeNull();
    expect(state.errors).toEqual([]);
});

test('staff cannot open a different request for the bill selected in the payment-plan queue', async ({ page }) => {
    const state = await fixture(page);
    state.requestId = id(8);
    await openRequest(page);
    await expect(drawer(page)).toContainText('Private workflow details have been cleared');
    await expect(drawer(page)).not.toContainText('Fictional note');
    await expect(drawer(page).getByRole('button', { name: 'Review an arrangement for this request', exact: true })).toHaveCount(0);
    expect(state.review).toBeNull();
});

test('staff declines with a student-facing reason and permission loss clears the queue', async ({ page }) => {
    const state = await fixture(page); await openRequest(page);
    await drawer(page).getByRole('button', { name: 'Decline payment plan request', exact: true }).click();
    await page.getByLabel('Explanation for the student').fill('Fictional explanation.');
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page)).toContainText('Declined');
    await drawer(page).getByRole('button', { name: 'Back', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Back', exact: true }).click(); state.denied = true;
    await drawer(page).getByRole('button', { name: 'Payment plan requests', exact: true }).click();
    await expect(drawer(page)).toContainText('Private workflow details have been cleared'); expect(state.errors).toEqual([]);
});
test('late review responses cannot confirm a changed arrangement', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    let release; state.hold = new Promise(resolve => { release = resolve; });
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect.poll(() => state.review).not.toBeNull();
    await page.getByLabel('Reason for this payment plan decision').fill('Fictional later intent.'); release();
    await expect(drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true })).toBeEnabled();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0); expect(state.errors).toEqual([]);
});
test('students request a plan and see pending status without activation or approval controls', async ({ page }) => {
    const state = await ownerFixture(page);
    await page.getByRole('button', { name: 'Request a payment plan', exact: true }).click();
    await page.getByLabel('Preferred first payment date', { exact: true }).fill('2026-08-31');
    await page.getByRole('button', { name: 'Send payment plan request', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('Awaiting staff review');
    await expect(page.getByRole('button', { name: 'Arrange installments', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0);
    const calls = state.calls.filter(c => c.stage === 'request');
    expect(calls).toHaveLength(1); expect(calls[0].csrf).toBe('fictional-test-token'); expect(state.errors).toEqual([]);
});

test('three-decimal currencies retain precise individual installment amounts', async ({ page }) => {
    const state = await fixture(page); state.currency = 'KWD'; await openRequest(page); await arrangement(page);
    const amounts = page.getByRole('spinbutton', { name: 'Installment amount', exact: true });
    await expect(amounts.first()).toHaveAttribute('step', '0.001');
    await amounts.first().fill('10.001'); await amounts.last().fill('19.999');
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toBeVisible();
    expect(state.review.data.installments.map(r => r.minor)).toEqual([10001, 19999]); expect(state.errors).toEqual([]);
});

test('uncertain staff acceptance freezes the draft and retries its exact original proof', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    state.confirmUncertain = true;
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('alert')).toBeFocused();
    await expect(page.getByLabel('Reason for this payment plan decision')).toBeDisabled();
    await expect(drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true })).toBeDisabled();
    state.confirmUncertain = false;
    await drawer(page).getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(drawer(page)).toContainText('Accepted');
    const confirmations = state.calls.filter(call => call.path.endsWith('/confirm/'));
    expect(confirmations).toHaveLength(2);
    expect(confirmations[0].data).toEqual(confirmations[1].data);
    expect(confirmations.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(state.errors).toEqual([]);
});

test('denied staff confirmation clears private installment inputs and focuses its status', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    state.confirmDenied = true;
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('alert')).toBeFocused();
    await expect(drawer(page).locator('input, select, textarea')).toHaveCount(0);
    await expect(drawer(page)).not.toContainText('Fictional reviewed acceptance.');
    await expect(drawer(page).getByRole('button', { name: /Retry original/ })).toHaveCount(0);
    expect(state.active).toBe(false);
    expect(state.errors).toEqual([]);
});

test('a delayed payment plan review cannot restore confirmation after closing begins', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    let release; state.hold = new Promise(resolve => { release = resolve; });
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/review/'));
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect.poll(() => state.review).not.toBeNull();
    await page.addStyleTag({ content: '#record-drawer { transition-duration: 1s !important; }' });
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    release(); await (await response).finished();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0);
    expect(state.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0);
    expect(state.errors).toEqual([]);
});

test('an in-flight payment plan keeps native closure paused until its current read succeeds', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    let release; state.confirmHold = new Promise(resolve => { release = resolve; });
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/confirm/'));
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await page.addStyleTag({ content: '#record-drawer { transition-duration: 1s !important; }' });
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    release(); await (await response).finished();
    await expect(page.locator('#record-drawer')).toBeVisible();
    await expect(drawer(page)).toContainText('Accepted');
    expect(state.calls.filter(call => call.path.endsWith(`/bills/${id(2)}/`))).toHaveLength(2);
    expect(state.errors).toEqual([]);
});

test('starting a fresh review removes the earlier proof even when that new review fails', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toBeVisible();
    let release; state.hold = new Promise(resolve => { release = resolve; }); state.reviewUnavailable = true;
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/review/'));
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0);
    release(); await (await response).finished();
    await expect(drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true })).toBeEnabled();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Reason for this payment plan decision')).toHaveValue('Fictional reviewed acceptance.');
    expect(state.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0);
    expect(state.errors).toEqual([]);
});
