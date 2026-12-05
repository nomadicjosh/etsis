const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, feeId } = require('./support/service-fee-fixture.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional private fee decision evidence.';
const actions = { payment: 'Record received payment', waive: 'Review fee waiver', refund: 'Record completed refund' };
async function open(page, state, stage = 'detail') {
    await page.goto('/admin/workspace/people/');
    await page.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await page.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Applicant', exact: true }).click();
    await recordAction(page, 'Application and transcript fees');
    if (stage === 'page') return;
    await button(page, 'View fee').click();
    if (!state.faults.current && !state.gates.current && !state.faults.history) await expect(button(page, 'Review fee waiver').or(button(page, 'Record completed refund'))).toBeVisible();
}
async function setup(page, action) {
    const s = await fixture(page, 'transcript');
    if (action === 'refund') {
        s.cleared = true; s.netMinor = 2500;
        s.payments = [{ payment_id: id(7), minor: 2500, currency: 'USD', method: 'cash', reference: 'Fictional original receipt.' }];
    }
    await open(page, s); await button(page, actions[action]).click();
    if (action !== 'waive') {
        await body(page).getByLabel('Amount', { exact: false }).fill('10');
        if (action === 'payment') await body(page).getByLabel('Payment method', { exact: false }).selectOption('check');
        else await body(page).locator('select[name="payment_id"]').selectOption(id(7));
        await body(page).getByLabel(action === 'payment' ? 'Receipt reference' : 'Completed refund reference', { exact: false }).fill('Fictional retained reference.');
    }
    await body(page).getByLabel('Reason', { exact: false }).fill(reason); return s;
}
async function review(page) {
    await button(page, 'Review decision').click(); await expect(button(page, 'Confirm decision')).toBeVisible();
}
for (const action of Object.keys(actions)) {
    for (const accepted of [false, true]) test(`${action} retains the original confirmation through ${accepted ? 'an accepted command and failed current read' : 'an uncertain command'} and protects keyboard recovery`, async ({ page }) => {
        const s = await setup(page, action); await review(page);
        s.faults[accepted ? 'current' : 'confirm'] = accepted ? 409 : 503;
        await button(page, 'Confirm decision').click();
        await expect(button(page, 'Retry original request')).toBeEnabled();
        await expect(button(page, 'Back to fee')).toBeDisabled();
        await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('#record-drawer .btn-close').click(); await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('[data-workspace="students"]').first().dispatchEvent('click');
        await expect(button(page, 'Retry original request')).toBeVisible();
        expect(new URL(page.url()).pathname).toBe('/admin/workspace/people/');
        await page.setViewportSize({ width: 320, height: 1000 });
        const normal = await page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate((e, size) => e.style.setProperty('font-size', `${size * 2}px`, 'important'), normal);
        await expect.poll(() => page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBe(normal * 2);
        expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        if (action === 'refund' && accepted) {
            await button(page, 'Retry original request').scrollIntoViewIfNeeded();
            await page.screenshot({ path: '/tmp/etsis-service-fee-recovery.png', fullPage: true });
        }
        s.faults = {};
        await button(page, 'Retry original request').focus(); await page.keyboard.press('Enter');
        await expect(button(page, 'Retry original request')).toHaveCount(0);
        const commits = s.calls.filter(c => c.path.endsWith('/confirm/'));
        expect(commits).toHaveLength(2); expect(commits[1].data).toEqual(commits[0].data);
        expect(s.receipts.size).toBe(1); expect(s.version).toBe(2); expect(s.errors).toEqual([]);
    });
    test(`${action} requires a fresh review after definite refusal and preserves the draft through failed refresh`, async ({ page }) => {
        const s = await setup(page, action); await review(page); s.faults.confirm = 409;
        await button(page, 'Confirm decision').click(); await expect(button(page, 'Confirm decision')).toBeDisabled();
        s.faults.current = 503; await button(page, 'Back to fee').click();
        await expect(body(page)).toContainText(reason); await expect(button(page, 'Confirm decision')).toBeDisabled();
        delete s.faults.current; await button(page, 'Back to fee').click();
        await expect(body(page).getByLabel('Reason', { exact: false })).toHaveValue(reason);
        if (action !== 'waive') {
            await expect(body(page).getByLabel('Amount', { exact: false })).toHaveValue('10.00');
            await expect(body(page).getByLabel(action === 'payment' ? 'Receipt reference' : 'Completed refund reference', { exact: false })).toHaveValue('Fictional retained reference.');
            if (action === 'payment') await expect(body(page).getByLabel('Payment method', { exact: false })).toHaveValue('check');
            else await expect(body(page).locator('select[name="payment_id"]')).toHaveValue(id(7));
        }
        await review(page); delete s.faults.confirm; await button(page, 'Confirm decision').click();
        await expect(button(page, 'Confirm decision')).toHaveCount(0);
        const commits = s.calls.filter(c => c.path.endsWith('/confirm/'));
        expect(commits[1].data.operation_id).not.toBe(commits[0].data.operation_id); expect(s.receipts.size).toBe(1);
    });
    for (const stage of ['review', 'current']) test(`${action} clears private comparisons on denied ${stage}`, async ({ page }) => {
        const s = await setup(page, action);
        if (stage === 'current') await review(page);
        s.faults[stage] = 403; await button(page, stage === 'review' ? 'Review decision' : 'Confirm decision').click();
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText(reason); await expect(body(page)).not.toContainText('Fictional original receipt.');
        await expect(body(page).getByRole('textbox')).toHaveCount(0); expect(s.errors).toEqual([]);
    });
    for (const stage of ['review', 'confirm']) test(`${action} ignores a late ${stage} after task teardown`, async ({ page }) => {
        const s = await setup(page, action); if (stage === 'confirm') await review(page);
        let release; s.gates[stage] = new Promise(resolve => { release = resolve; });
        const beforeReads = s.calls.filter(c => c.path === `/sis/service-fees/${feeId}/`).length;
        await button(page, stage === 'review' ? 'Review decision' : 'Confirm decision').click();
        await expect.poll(() => s.calls.some(c => c.path.endsWith(`/${stage}/`))).toBe(true);
        if (stage === 'review') await expect(body(page).getByLabel('Reason', { exact: false })).toBeDisabled();
        await body(page).evaluate(e => e.replaceChildren());
        const returned = page.waitForResponse(r => r.url().endsWith(`/${stage}/`)); release(); await returned;
        await page.waitForLoadState('networkidle');
        await expect(button(page, 'Confirm decision')).toHaveCount(0); await expect(body(page)).not.toContainText(reason);
        expect(s.calls.filter(c => c.path === `/sis/service-fees/${feeId}/`)).toHaveLength(beforeReads); expect(s.errors).toEqual([]);
    });
}
for (const stage of ['page', 'current']) test(`late initial ${stage} cannot reopen the fee drawer`, async ({ page }) => {
    const s = await fixture(page); let release;
    s.gates[stage] = new Promise(resolve => { release = resolve; }); await open(page, s, stage === 'page' ? 'page' : 'detail');
    await expect.poll(() => s.calls.some(c => c.path.endsWith(stage === 'page' ? '/service-fees/page/' : `/${feeId}/`))).toBe(true);
    await page.locator('#record-drawer .btn-close').click(); await expect(page.locator('#record-drawer')).not.toBeVisible();
    const returned = page.waitForResponse(r => r.url().endsWith(stage === 'page' ? '/service-fees/page/' : `/${feeId}/`));
    release(); await returned; await page.waitForLoadState('networkidle');
    await expect(page.locator('#record-drawer')).not.toBeVisible(); expect(s.errors).toEqual([]);
});
test('denied initial fee page and private history clear the remaining financial summary', async ({ page }) => {
    const s = await fixture(page); s.faults.page = 403; await open(page, s, 'page');
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    s.faults = { history: 403 }; await open(page, s, 'detail');
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Fictional <b>program</b>');
    await expect(button(page, 'Review fee waiver')).toHaveCount(0); expect(s.errors).toEqual([]);
});
