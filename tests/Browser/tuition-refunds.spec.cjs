const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, ownerFixture, id } = require('./support/tuition-refund-fixture.cjs');
const drawer = page => page.locator('#drawer-body');
test('finance reviews a reduced pending credit and must review again after stale confirmation', async ({ page }) => {
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Tuition refund credits', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'View refund credit', exact: true }).click();
    await expect(drawer(page)).toContainText('Fictional course <script>');
    await expect(drawer(page).locator('script')).toHaveCount(0);
    await drawer(page).getByRole('button', { name: 'Review credit approval', exact: true }).click();
    await page.getByLabel('Amount to credit').fill('125.00');
    await page.getByLabel('Reason for this refund decision').fill('Fictional approved adjustment.');
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click();
    expect(state.review.lines[0].minor).toBe(12500);
    state.stale = true;
    await drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true }).click();
    await expect(page.getByLabel('Amount to credit')).toHaveValue('125.00');
    await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toBeDisabled();
    await drawer(page).getByRole('button', { name: 'Refresh refund details', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Review refund decision', exact: true })).toBeEnabled();
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true }).click();
    await expect(drawer(page)).toContainText('Credit approved');
    for (const call of state.calls.filter(c => c.path.endsWith('/review/') || c.path.endsWith('/confirm/')))
        expect(call.csrf).toBe('fictional-test-token');
    expect(state.errors).toEqual([]);
});

test('flat term fee selection survives a conflict and is retained only after a fresh confirmed policy review', async ({ page }) => {
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Refund policies', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Edit refund policy', exact: true }).click();
    const fee = page.getByRole('checkbox', { name: 'Invoiced flat term fees (prorated by original credits)', exact: true });
    await expect(fee).not.toBeChecked();
    await fee.check();
    await page.getByLabel('Reason for this refund decision').fill('Fictional reviewed term fee scope.');
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click();
    expect(state.review.term_fee).toBe(true);
    expect(state.review.version).toBe(1);
    state.stale = true;
    await drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true }).click();
    await expect(fee).toBeChecked();
    await expect(page.getByLabel('Reason for this refund decision')).toHaveValue('Fictional reviewed term fee scope.');
    await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toBeDisabled();
    await drawer(page).getByRole('button', { name: 'Refresh refund details', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Review refund decision', exact: true })).toBeEnabled();
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Edit refund policy', exact: true }).click();
    await expect(fee).toBeChecked();
    expect(state.errors).toEqual([]);
});
test('policy periods use precise percentages and reflow accessibly at 320px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Refund policies', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Create refund policy', exact: true }).click();
    const flatFee = page.getByRole('checkbox', { name: 'Invoiced flat term fees (prorated by original credits)', exact: true });
    await expect(flatFee).not.toBeChecked();
    await flatFee.focus();
    await page.keyboard.press('Space');
    await expect(flatFee).toBeChecked();
    await page.getByRole('textbox', { name: 'Policy name', exact: true }).fill('Fictional policy');
    await page.getByLabel('Through day from term start (inclusive)').fill('14');
    await page.getByLabel('Credit percentage').fill('75.25');
    await page.getByLabel('Reason for this refund decision').fill('Fictional dated periods.');
    await drawer(page).getByRole('button', { name: 'Add period', exact: true }).click();
    await page.getByLabel('Through day from term start (inclusive)').last().fill('21');
    await page.getByLabel('Credit percentage').last().fill('50');
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toBeVisible();
    expect(state.review.periods).toEqual([{ through_day: 14, basis_points: 7525 }, { through_day: 21, basis_points: 5000 }]);
    expect(state.review.term_fee).toBe(true);
    await expect(drawer(page)).toContainText('Invoiced flat term fees (prorated by original credits)');
    await flatFee.uncheck();
    await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toHaveCount(0);
    await page.getByRole('textbox', { name: 'Policy name', exact: true }).fill('Fictional revised policy');
    await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toHaveCount(0);
    expect(await page.locator('#record-drawer').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBeTruthy();
    const results = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(results.violations).toEqual([]);
    if (process.env.ETSIS_REFUND_SCREENSHOT) await page.locator('#record-drawer').screenshot({ path: process.env.ETSIS_REFUND_SCREENSHOT });
    expect(state.errors).toEqual([]);
});
test('late policy reviews cannot approve an edited draft and denied queues clear private cards', async ({ page }) => {
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Refund policies', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Edit refund policy', exact: true }).click();
    await expect(page.getByRole('checkbox', { name: 'Invoiced flat term fees (prorated by original credits)', exact: true })).not.toBeChecked();
    await page.getByLabel('Reason for this refund decision').fill('Fictional held review.');
    let release; state.hold = new Promise(resolve => { release = resolve; });
    const started = page.waitForRequest(r => r.url().endsWith('/policy/review/'));
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click(); await started;
    await page.getByRole('textbox', { name: 'Policy name', exact: true }).fill('Fictional changed draft');
    release(); await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});


test('loss of access clears the refund queue', async ({ page }) => {
    const state = await fixture(page); state.denied = true;
    await drawer(page).getByRole('button', { name: 'Tuition refund credits', exact: true }).click();
    await expect(drawer(page)).toContainText('Private workflow details have been cleared');
    await expect(drawer(page).getByRole('button', { name: 'View refund credit', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('student owners see approved credit status without finance controls', async ({ page }) => {
    const { errors } = await ownerFixture(page);
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    await page.getByRole('button', { name: 'Withdrawal credits', exact: true }).click();
    await page.getByRole('button', { name: 'View refund credit', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('Credit approved');
    await expect(page.locator('#campus-dialog-body')).toContainText('$125.00');
    await expect(page.getByRole('button', { name: 'Review credit approval', exact: true })).toHaveCount(0);
    expect(errors).toEqual([]);
});


test('finance can inspect the original invoice and return to the refund credit', async ({ page }) => {
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Tuition refund credits', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'View refund credit', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Open original invoice', exact: true }).click();
    await expect(drawer(page)).toContainText('INV-FICTIONAL');
    await drawer(page).getByRole('button', { name: 'Back to refund credit', exact: true }).click();
    await expect(drawer(page)).toContainText('Awaiting finance review');
    expect(state.errors).toEqual([]);
});
