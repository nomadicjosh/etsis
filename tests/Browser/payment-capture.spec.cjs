const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/payment-activity-fixture.cjs');
test('staff sees the reserved ceiling, queues verification with CSRF and returns to the record', async ({ page }) => {
    const state = await fixture(page), body = page.locator('#drawer-body');
    await expect(body).toContainText('Capture reserved');
    await expect(body).toContainText('113.45');
    await body.getByRole('button', { name: 'Request verification', exact: true }).click();
    await expect(body).toContainText('Verification is queued on the server');
    const retry = state.calls.find(c => c.path.endsWith('/retry/'));
    expect(retry.csrf).toBe('fictional-test-token'); expect(retry.data).toEqual({});
    await body.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(body).toContainText('Account statement'); expect(state.errors).toEqual([]);
});

test('owner bank activity distinguishes pending money, retained returns and reversal posting', async ({ page }) => {
    const state = await fixture(page, true), body = page.locator('#campus-dialog-body');
    state.collection = 'ach';
    for (const [phase, label] of [['reserved', 'Bank checkout reserved'], ['processing', 'Bank payment processing'],
        ['return_pending', 'Bank return verified'], ['returned', 'Bank payment returned']]) {
        state.phase = phase;
        await body.getByRole('button', { name: 'Refresh payment activity', exact: true }).click();
        await expect(body).toContainText(label);
        await expect(body).toContainText('ACH bank debit');
    }
    await expect(body.getByRole('button', { name: 'Request verification', exact: true })).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 850 });
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body.evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    expect(state.errors).toEqual([]);
});

test('student activity separates authorization, received funds and posting at narrow widths', async ({ page }) => {
    const state = await fixture(page, true), body = page.locator('#campus-dialog-body');
    state.phase = 'received';
    await body.getByRole('button', { name: 'Refresh payment activity', exact: true }).click();
    await expect(body).toContainText('Funds received · Awaiting ledger posting');
    await expect(body).toContainText('Verified received amount');
    await page.setViewportSize({ width: 320, height: 850 });
    const scan = await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await body.evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    await page.screenshot({ path: test.info().outputPath('payment-activity-narrow.png') });
    await body.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.locator('#campus-dialog')).not.toBeVisible(); expect(state.errors).toEqual([]);
});

test('paging and provider review keep the retained amount visible without changing it', async ({ page }) => {
    const state = await fixture(page), body = page.locator('#drawer-body');
    state.next = true; state.phase = 'review';
    await body.getByRole('button', { name: 'Refresh payment activity', exact: true }).click();
    await expect(body).toContainText('Provider reconciliation required');
    await body.getByRole('button', { name: 'Next page', exact: true }).click();
    await expect(body).toContainText('Maximum capture');
    expect(state.calls.some(c => c.path.endsWith('/checkout/'))).toBe(false);
    expect(state.errors).toEqual([]);
});

test('access loss clears the activity and removes retry controls', async ({ page }) => {
    const state = await fixture(page, true), body = page.locator('#campus-dialog-body');
    state.denied = true;
    await body.getByRole('button', { name: 'Refresh payment activity', exact: true }).click();
    await expect(body).toContainText('Private workflow details have been cleared');
    await expect(body.getByRole('button', { name: 'Request verification', exact: true })).toHaveCount(0);
});
