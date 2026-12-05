const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const { fixture, id } = require('./support/institutional-aid-fixture.cjs');
async function openPackage(page) {
    await page.getByRole('button', { name: 'View aid package', exact: true }).click();
}
async function staffDisbursement(page) {
    await openPackage(page); await page.getByRole('button', { name: 'Disburse accepted aid', exact: true }).click();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional verified eligibility and funding.');
    await page.getByLabel('Funding verification reference', { exact: true }).fill('FICTIONAL.FUNDING.001');
    await page.getByLabel('I verified institutional eligibility, award conditions and available funding', { exact: true }).check();
}
test('staff reviews exact disbursement effects and returns from the package to the account', async ({ page }) => {
    const state = await fixture(page, false, 'accepted'); await staffDisbursement(page);
    await page.getByRole('button', { name: 'Review aid decision', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Reviewed accounting effects', exact: true })).toBeVisible();
    await expect(page.locator('#drawer-body')).toContainText('Account balance after: $93.45');
    await page.getByRole('button', { name: 'Confirm reviewed aid decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Applied to the term account');
    await page.getByRole('button', { name: 'Back to aid packages', exact: true }).click();
    await page.getByRole('button', { name: 'Back to account', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Account statement');
    await expect(page.locator('#drawer-body').getByRole('button', { name: 'Reverse entry', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'View aid package', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Applied to the term account');
    await page.getByRole('button', { name: 'Back to account', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Account statement');
    const call = state.calls.find(c => c.path.endsWith('/aid/confirm/'));
    expect(call.data).toEqual({ review_token: 'fictional-aid-review' }); expect(call.csrf).toBe('fictional-test-token');
    expect(state.errors).toEqual([]);
});
test('stale confirmation clears authority while preserving the ordinary staff draft', async ({ page }) => {
    const state = await fixture(page, false, 'accepted'); await staffDisbursement(page);
    await page.getByRole('button', { name: 'Review aid decision', exact: true }).click(); state.stale = true;
    await page.getByRole('button', { name: 'Confirm reviewed aid decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm reviewed aid decision', exact: true })).toBeDisabled();
    await expect(page.getByLabel('Funding verification reference', { exact: true })).toHaveValue('FICTIONAL.FUNDING.001');
    expect(state.status).toBe('accepted'); expect(state.errors).toEqual([]);
});
test('owner accepts the displayed package with no staff disbursement controls and narrow accessible reflow', async ({ page }) => {
    const state = await fixture(page, true); await openPackage(page);
    await expect(page.getByRole('button', { name: 'Disburse accepted aid', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Accept aid package', exact: true }).click();
    await page.getByLabel('I reviewed the amounts and terms and confirm this decision', { exact: true }).check();
    await page.getByRole('button', { name: 'Review aid decision', exact: true }).click();
    await page.setViewportSize({ width: 320, height: 900 });
    const audit = await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    expect(await page.locator('#campus-dialog-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    if (process.env.ETSIS_AID_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_AID_SCREENSHOT });
    await page.getByRole('button', { name: 'Confirm reviewed aid decision', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('Accepted by the student; awaiting disbursement');
    expect(state.status).toBe('accepted'); expect(state.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
test('the package composer loads current award choices and sends exact decimal minor units', async ({ page }) => {
    const state = await fixture(page);
    await page.getByRole('button', { name: 'Offer an aid package', exact: true }).click();
    await page.getByLabel('Aid package title', { exact: true }).fill('Fictional new aid');
    await page.getByLabel('Terms shown to the student', { exact: true }).fill('Fictional institutional grant conditions.');
    await page.getByLabel('Acceptance deadline (UTC)', { exact: true }).fill('2026-09-01');
    await page.getByLabel('Earliest disbursement date', { exact: true }).fill('2026-08-10');
    await page.getByLabel('Award type', { exact: true }).selectOption(id(5));
    await page.getByLabel('Award amount (USD)', { exact: true }).fill('30.15');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional assessed eligibility.');
    await page.getByRole('button', { name: 'Review aid decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm reviewed aid decision', exact: true })).toBeVisible();
    expect(state.calls.find(c => c.path.endsWith('/offer/')).data.lines).toEqual([{ fund_id: id(5), minor: 3015 }]);
    await page.getByLabel('Terms shown to the student', { exact: true }).fill('Fictional changed conditions.');
    await expect(page.getByRole('button', { name: 'Confirm reviewed aid decision', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});
test('award setup reviews a classified liability and enrollment requirement', async ({ page }) => {
    const state = await fixture(page);
    await page.locator('#drawer-body').getByRole('button', { name: 'Institutional award types', exact: true }).click();
    await page.getByRole('button', { name: 'Publish an award type', exact: true }).click();
    await page.getByLabel('Award type name', { exact: true }).fill('Fictional published grant');
    await page.getByRole('button', { name: 'Load liability accounts', exact: true }).click();
    await page.getByLabel('Award liability account', { exact: true }).selectOption(id(4));
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional fund authorization.');
    await page.getByRole('button', { name: 'Review aid decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm reviewed aid decision', exact: true })).toBeVisible();
    expect(state.calls.find(c => c.path.endsWith('/funds/review/')).data.verify_enrollment).toBe(true);
    expect(state.errors).toEqual([]);
});
test('owner access loss clears the package and an in-flight staff review cannot authorize changed terms', async ({ page }) => {
    const state = await fixture(page, true); await openPackage(page);
    await page.getByRole('button', { name: 'Accept aid package', exact: true }).click();
    await page.getByLabel('I reviewed the amounts and terms and confirm this decision', { exact: true }).check();
    state.denied = true;
    await page.getByRole('button', { name: 'Review aid decision', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('Private workflow details have been cleared');
    await expect(page.locator('#campus-dialog-body')).not.toContainText('Fictional terms');
    expect(state.errors).toEqual([]);
});
test('a late review response cannot authorize a changed staff reason', async ({ page }) => {
    const state = await fixture(page, false, 'accepted'); await staffDisbursement(page); state.late = true;
    const response = page.waitForResponse(r => r.url().endsWith('/review/'));
    await page.getByRole('button', { name: 'Review aid decision', exact: true }).click();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional revised reason while review loads.');
    await response;
    await expect(page.getByRole('button', { name: 'Confirm reviewed aid decision', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});
