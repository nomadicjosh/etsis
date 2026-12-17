const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, ownerFixture, id } = require('./support/tuition-invoice-fixture.cjs');
const drawer = page => page.locator('#drawer-body');
test('pending lines can be adjusted or excluded with stale-safe confirmation and private print access', async ({ page }) => {
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Review term bill', exact: true }).click();
    await expect(drawer(page)).toContainText('Not yet payable');
    await drawer(page).getByRole('button', { name: 'Review and issue invoice', exact: true }).click();
    await page.getByLabel('Amount to invoice').first().fill('250.00');
    await drawer(page).getByRole('button', { name: 'Remove from this invoice', exact: true }).last().click();
    await page.getByLabel('Reason for this billing decision').fill('Fictional reviewed adjustment.');
    await drawer(page).getByRole('button', { name: 'Review billing decision', exact: true }).click();
    expect(state.definition.lines.map(l => l.minor)).toEqual([25000, 0]);
    await expect(drawer(page).locator('script')).toHaveCount(0);
    state.stale = true;
    await drawer(page).getByRole('button', { name: 'Confirm billing decision', exact: true }).click();
    await expect(page.getByLabel('Amount to invoice').first()).toHaveValue('250.00');
    await expect(drawer(page).getByRole('button', { name: 'Confirm billing decision', exact: true })).toBeDisabled();
    await drawer(page).getByRole('button', { name: 'Refresh billing details', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Review billing decision', exact: true })).toBeEnabled();
    await drawer(page).getByRole('button', { name: 'Review billing decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Confirm billing decision', exact: true }).click();
    await expect(drawer(page).getByRole('link', { name: 'Print invoice' })).toHaveAttribute('href', `/sis/tuition/invoices/${id(3)}/print/`);
    for (const call of state.calls.filter(c => c.path.endsWith('/confirm/') || c.path.endsWith('/review/')))
        expect(call.csrf).toBe('fictional-test-token');
    expect(state.errors).toEqual([]);
});

test('schedule builder preserves precise bracket quantities, keyboard controls and narrow reflow', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 780 });
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Tuition schedules', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Create tuition schedule', exact: true }).click();
    await page.getByRole('textbox', { name: 'Schedule name', exact: true }).fill('Fictional precise tuition');
    await page.getByLabel('Classified tuition income account').selectOption(id(1));
    await page.getByLabel('Reason for this billing decision').fill('Fictional bracket publication.');
    await page.getByLabel('Through credits (inclusive)').fill('11.999');
    await page.getByLabel('Amount per additional credit').fill('100.00');
    await page.getByLabel('Tuition cap', { exact: true }).fill('950.00');
    await drawer(page).getByRole('button', { name: 'Add bracket', exact: true }).click();
    await expect(drawer(page).locator('fieldset')).toHaveCount(2);
    await page.getByLabel('From credits (inclusive)').last().fill('12.000');
    await page.getByRole('spinbutton', { name: 'Flat amount', exact: true }).last().fill('1000.00');
    await drawer(page).getByRole('button', { name: 'Review billing decision', exact: true }).click();
    await expect.poll(() => state.definition?.brackets?.[0]).toMatchObject({ through_milli: 11999, rate_minor: 10000, cap_minor: 95000 });
    expect(state.definition.brackets[1]).toMatchObject({ from_milli: 12000, flat_minor: 100000 });
    expect(state.definition.brackets[1]).not.toHaveProperty('cap_minor');
    await page.getByRole('textbox', { name: 'Schedule name', exact: true }).fill('Fictional revised tuition');
    await expect(drawer(page).getByRole('button', { name: 'Confirm billing decision', exact: true })).toHaveCount(0);
    expect(await page.locator('#record-drawer').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBeTruthy();
    const result = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations).toEqual([]);
    if (process.env.ETSIS_TUITION_SCREENSHOT) await page.locator('#record-drawer').screenshot({ path: process.env.ETSIS_TUITION_SCREENSHOT });
    expect(state.errors).toEqual([]);
});

test('owners can see pending tuition without an account and open their original printable invoice', async ({ page }) => {
    const { errors } = await ownerFixture(page);
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('pending estimates');
    await page.locator('#campus-dialog-body').getByRole('button', { name: 'Student invoice', exact: true }).click();
    await expect(page.locator('#campus-dialog-body').getByRole('link', { name: 'Print invoice' })).toHaveAttribute('href',
        `/portal/api/tuition/invoices/${id(3)}/print/`);
    expect(errors).toEqual([]);
});


test('term assignments load the current version and invalidate reviews after selection changes', async ({ page }) => {
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Assign a tuition schedule', exact: true }).click();
    await page.getByLabel('Assignment target').selectOption(id(5));
    await expect(drawer(page)).toContainText('Current assignment loaded.');
    await page.getByLabel('Tuition schedule', { exact: true }).selectOption(id(4));
    await page.getByLabel('Reason for this billing decision').fill('Fictional term assignment.');
    await drawer(page).getByRole('button', { name: 'Review billing decision', exact: true }).click();
    expect(state.definition).toMatchObject({ scope: 'term', scope_id: id(5), schedule_id: id(4), version: 0 });
    await page.getByLabel('Tuition schedule', { exact: true }).selectOption('');
    await expect(drawer(page).getByRole('button', { name: 'Confirm billing decision', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});
