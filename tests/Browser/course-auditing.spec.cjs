const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, open, section } = require('./support/course-auditing-fixture.cjs');

test('audit policy uses an explicit zero, saves before publication and returns to its section', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/workspace/sections/');
    await page.getByRole('button', { name: section.code, exact: true }).click();
    await page.getByRole('button', { name: 'Course auditing', exact: true }).click();
    await page.getByLabel('Allow auditing for this section', { exact: true }).check();
    await page.getByLabel('Allow students to request an audit seat', { exact: true }).check();
    await page.getByLabel('Audit section fee (USD)', { exact: true }).fill('0.00');
    await expect(page.getByRole('button', { name: 'Review offering publication', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Save audit rules', exact: true }).click();
    await expect(page.getByText('Audit rules saved.', { exact: false })).toBeVisible();
    expect(state.policy).toEqual({ fee_minor: 0, self_service: true });
    await expect(page.getByRole('button', { name: 'Review offering publication', exact: true })).toBeEnabled();
    await page.setViewportSize({ width: 320, height: 900 });
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    await page.screenshot({ path: '/tmp/etsis-auditing-policy-phone.png' });
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Published section details', exact: true })).toBeVisible();
    expect(state.calls.find(call => call.path.endsWith('/auditing/save/')).csrf).toBe('fictional-test-token');
    expect(state.errors).toEqual([]);
});

test('stale policy save keeps choices and does not enable publication of unsaved changes', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/workspace/sections/');
    await page.getByRole('button', { name: section.code, exact: true }).click();
    await page.getByRole('button', { name: 'Course auditing', exact: true }).click();
    await page.getByLabel('Allow auditing for this section', { exact: true }).check();
    await page.getByLabel('Audit section fee (USD)', { exact: true }).fill('12.34');
    state.failed = true;
    await page.getByRole('button', { name: 'Save audit rules', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('The audit rules could not be saved.');
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional stale policy.');
    await expect(page.getByLabel('Allow auditing for this section', { exact: true })).toBeChecked();
    await expect(page.getByLabel('Audit section fee (USD)', { exact: true })).toHaveValue('12.34');
    await expect(page.getByRole('button', { name: 'Review offering publication', exact: true })).toBeDisabled();
    expect(state.policy).toBeNull();
    expect(state.errors).toEqual([]);
});

test('staff reviews audit basis and charges before confirming the same request', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/admin/registration-plan-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Student', exact: true }).click();
    await page.getByRole('button', { name: 'Register for a section', exact: true }).click();
    await page.getByRole('combobox', { name: 'Course section', exact: true }).selectOption(section.id);
    await page.getByLabel('Enrollment basis', { exact: true }).selectOption('audit');
    await page.getByRole('button', { name: 'Review registration', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('AU is an audit designation');
    await expect(page.locator('#drawer-body')).toContainText('0 credits');
    await page.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect.poll(() => state.calls.filter(call => call.path === '/sis/registrations/').length).toBe(1);
    expect(state.calls.find(call => call.path === '/sis/registrations/').data).toMatchObject({
        basis: 'audit', review_token: 'fictional-audit-proof', credit_choices: {},
    });
    expect(state.errors).toEqual([]);
});

test('student chooses auditing only when offered and confirms zero credits with the audit fee', async ({ page }) => {
    const state = await fixture(page);
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    await page.getByLabel('Enrollment basis', { exact: true }).selectOption('audit');
    await expect(page.locator('#campus-dialog-body')).toContainText('AU is an audit designation');
    await expect(page.locator('#campus-dialog-body')).toContainText('0 credits');
    await page.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect.poll(() => state.calls.filter(call => call.path === '/portal/api/register/').length).toBe(1);
    expect(state.calls.find(call => call.path === '/portal/api/register/').data).toMatchObject({
        basis: 'audit', credits_milli: null, review_token: 'fictional-audit-proof',
    });
    expect(state.errors).toEqual([]);
});
