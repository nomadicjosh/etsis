const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id } = require('./support/account-entry-fixture.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional private verified account evidence.';
const flows = {
    posting: ['Post a transaction', 'Amount (USD)', 'Reason for transaction', 'Review transaction', 'Confirm transaction'],
    amount: ['Correct amount', 'Corrected amount (USD)', 'Reason for amount correction', 'Review amount correction', 'Confirm amount correction'],
    receipt: ['Correct receipt details', null, 'Reason for receipt correction', 'Review receipt correction', 'Confirm receipt correction'],
    refund: ['Refund payment', 'Amount to refund (USD)', 'Reason for payment refund', 'Review payment refund', 'Confirm payment refund'],
    allocated: ['Refund payment', 'Amount to refund (USD)', 'Reason for payment refund', 'Review payment refund', 'Confirm payment refund'],
    credit: ['Credit charge', 'Amount to credit (USD)', 'Reason for charge credit', 'Review charge credit', 'Confirm charge credit'],
    reversal: ['Reverse entry', null, 'Reason for reversal', 'Review entry reversal', 'Confirm entry reversal'],
};
async function setup(page, kind) {
    const state = { faults: {}, gates: {} };
    const f = await fixture(page, { charge: kind === 'credit', extraPayments: kind === 'allocated' ? 1 : 0, recoveryState: state });
    const [action, amount, field, review, confirm] = flows[kind]; await recordAction(page, action);
    if (kind === 'posting') await body(page).getByLabel('Transaction type', { exact: false }).selectOption('payment');
    if (amount) await body(page).getByLabel(amount, { exact: false }).fill(kind === 'amount' ? '12.50' : kind === 'allocated' ? '14' : '4');
    if (kind === 'allocated') {
        await body(page).getByRole('button', { name: /Add payment 00000030/ }).click();
        for (const n of ['00000004', '00000030']) await body(page).getByLabel(`Allocation for payment ${n} (USD)`, { exact: true }).fill('7');
    }
    if (kind === 'receipt') await body(page).getByLabel('Receipt or check reference', { exact: false }).fill('Fictional retained receipt.');
    await body(page).getByLabel(field, { exact: false }).fill(reason);
    return { ...f, field, review, confirm, amount };
}
test('an in-flight balance refresh pauses review until its current position is available', async ({ page }) => {
    const s = await setup(page, 'amount'); s.change(); let release;
    s.state.gates.current = new Promise(resolve => { release = resolve; });
    await button(page, 'Refresh account balance').click(); await expect(button(page, s.review)).toBeDisabled();
    await body(page).locator('form').evaluate(form => form.requestSubmit());
    expect(s.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(0);
    const returned = page.waitForResponse(r => r.url().endsWith(`/sis/accounts/${id(1)}/`)); release(); await returned;
    await expect(button(page, s.review)).toBeEnabled(); await review(page, s);
    expect(s.calls.find(c => c.path.endsWith('/review/')).data.position).toBe(3); expect(s.errors).toEqual([]);
});
async function review(page, s) { await button(page, s.review).click(); await expect(button(page, s.confirm)).toBeVisible(); }

test('a split refund requires a review of the exact payment references and amounts', async ({ page }) => {
    const s = await setup(page, 'allocated');
    const alteredReviews = [
        result => {
            const [first, second] = result.refund_allocations;
            return { ...result, refund_allocations: [{ ...first, payment_operation_id: id(99) }, second] };
        },
        result => ({
            ...result,
            refund_allocations: result.refund_allocations.map((item, index) => ({
                ...item, amount_minor: item.amount_minor + (index === 0 ? 1 : -1),
            })),
        }),
        result => ({ ...result, amount_minor: result.amount_minor + 1 }),
    ];
    for (const alter of alteredReviews) {
        s.state.refundReview = alter;
        await button(page, s.review).click();
        await expect(body(page).getByText(/account decision could not be verified/)).toBeVisible();
        await expect(button(page, s.confirm)).toHaveCount(0);
        for (const n of ['00000004', '00000030']) {
            await expect(body(page).getByLabel(`Allocation for payment ${n} (USD)`, { exact: true })).toHaveValue('7');
        }
    }
    s.state.refundReview = null;
    await review(page, s);
    await button(page, s.confirm).click();
    await expect(body(page)).toContainText('Account statement');
    expect(s.calls.filter(call => call.path.endsWith('/commit/'))).toHaveLength(1);
    expect(s.errors).toEqual([]);
});

for (const kind of Object.keys(flows)) {
    for (const accepted of [false, true]) test(`${kind} locks the original ${accepted ? 'accepted command through failed current reads' : 'uncertain command'} and recovers by keyboard`, async ({ page }) => {
        const s = await setup(page, kind); await review(page, s); s.state.faults[accepted ? 'current' : 'commit'] = accepted ? 409 : 503;
        await button(page, s.confirm).click(); const retry = button(page, accepted ? 'Reload current statement' : 'Retry original request'); await expect(retry).toBeEnabled();
        await expect(body(page).getByLabel(s.field, { exact: false })).toBeDisabled();
        await expect(button(page, 'Refresh account balance')).toBeDisabled(); await page.getByRole('button', { name: 'Back to record', exact: true }).click(); await expect(retry).toBeVisible();
        if (kind === 'allocated') for (const n of ['00000004', '00000030']) await expect(body(page).getByLabel(`Allocation for payment ${n} (USD)`, { exact: true })).toBeDisabled();
        await page.keyboard.press('Escape'); await page.getByRole('button', { name: 'Close record', exact: true }).click();
        await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('[data-workspace="people"]').first().dispatchEvent('click'); await expect(retry).toBeVisible();
        await page.setViewportSize({ width: 320, height: 1000 }); const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
        await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
        expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        if (kind === 'allocated' && accepted) { await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-account-allocation-recovery.png' }); }
        s.state.faults = {}; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
        const commits = s.calls.filter(c => c.path.endsWith('/commit/')); expect(commits).toHaveLength(accepted ? 1 : 2);
        if (!accepted) expect(commits[1].data).toEqual(commits[0].data);
        expect(s.errors).toEqual([]);
    });
    test(`${kind} preserves draft and allocations through definite refusal and failed explicit refresh`, async ({ page }) => {
        const s = await setup(page, kind); await review(page, s); s.state.faults.commit = 409;
        await button(page, s.confirm).click(); await expect(button(page, s.confirm)).toBeDisabled();
        s.state.faults.current = 503; await button(page, 'Refresh account balance').click(); await expect(button(page, 'Refresh account balance')).toBeEnabled();
        await expect(body(page)).toContainText(reason); await expect(button(page, s.confirm)).toBeDisabled();
        s.state.faults = {}; await button(page, 'Refresh account balance').click(); await expect(button(page, s.confirm)).toHaveCount(0);
        await expect(body(page).getByLabel(s.field, { exact: false })).toHaveValue(reason);
        if (s.amount) await expect(body(page).getByLabel(s.amount, { exact: false })).toHaveValue(kind === 'amount' ? '12.50' : kind === 'allocated' ? '14' : '4');
        if (kind === 'allocated') for (const n of ['00000004', '00000030']) await expect(body(page).getByLabel(`Allocation for payment ${n} (USD)`, { exact: true })).toHaveValue('7');
        if (kind === 'receipt') await expect(body(page).getByLabel('Receipt or check reference', { exact: false })).toHaveValue('Fictional retained receipt.');
        await review(page, s); await button(page, s.confirm).click(); await expect(button(page, s.confirm)).toHaveCount(0);
        const commits = s.calls.filter(c => c.path.endsWith('/commit/')); expect(commits[1].data).not.toEqual(commits[0].data); expect(s.errors).toEqual([]);
    });
    test(`${kind} clears private drafts and comparisons after current authority is denied`, async ({ page }) => {
        const s = await setup(page, kind); await review(page, s); s.state.faults.current = 403; await button(page, s.confirm).click();
        await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(body(page)).not.toContainText(reason);
        await expect(body(page).getByRole('textbox')).toHaveCount(0); expect(s.errors).toEqual([]);
    });
}
for (const kind of ['refund', 'reversal']) test(`late ${kind} acceptance cannot reopen a replaced account or start a private current read`, async ({ page }) => {
    const s = await setup(page, kind); await review(page, s); let release; s.state.gates.commit = new Promise(resolve => { release = resolve; });
    const reads = s.calls.filter(c => c.path === `/sis/accounts/${id(1)}/`).length; await button(page, s.confirm).click();
    await expect.poll(() => s.calls.some(c => c.path.endsWith('/commit/'))).toBe(true); await body(page).evaluate(e => e.replaceChildren());
    const returned = page.waitForResponse(r => r.url().endsWith('/commit/')); release(); await returned; await page.waitForLoadState('networkidle');
    await expect(body(page)).not.toContainText(reason); expect(s.calls.filter(c => c.path === `/sis/accounts/${id(1)}/`)).toHaveLength(reads); expect(s.errors).toEqual([]);
});
for (const stage of ['receipt', 'history']) test(`denied private ${stage} clears account data`, async ({ page }) => {
    const state = { faults: {}, gates: {} }, s = await fixture(page, { recoveryState: state }); state.faults[stage] = 403;
    await recordAction(page, stage === 'receipt' ? 'Correct receipt details' : 'View 00000004 entry history');
    await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(body(page)).not.toContainText('S-FICTIONAL'); expect(s.errors).toEqual([]);
});
test('a substituted financial history page retires the selected account view', async ({ page }) => {
    const state = { faults: {}, gates: {} };
    const scenario = await fixture(page, { recoveryState: state });
    await recordAction(page, 'View 00000004 entry history');
    await expect(body(page)).toContainText('Fictional Finance Reviewer');
    state.historyPage = original => ({ ...original, after: 0 });
    await button(page, 'More entry activity').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Fictional Finance Reviewer');
    expect(scenario.errors).toEqual([]);
});
test('a delayed initial account read cannot restore a closed drawer', async ({ page }) => {
    let release; const state = { faults: {}, gates: { current: new Promise(resolve => { release = resolve; }) } };
    const s = await fixture(page, { recoveryState: state }); await expect.poll(() => s.calls.some(c => c.path === `/sis/accounts/${id(1)}/`)).toBe(true);
    await page.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(page.locator('#record-drawer')).not.toBeVisible();
    const returned = page.waitForResponse(r => r.url().endsWith(`/sis/accounts/${id(1)}/`)); release(); await returned; await page.waitForLoadState('networkidle');
    await expect(page.locator('#record-drawer')).not.toBeVisible(); expect(s.errors).toEqual([]);
});

test('a saved payment check verifies the proof and only reloads the statement after acceptance', async ({ page }) => {
    const s = await setup(page, 'posting');
    await review(page, s);
    s.interrupt();
    const checks = [];
    await page.route('**/entries/decision-receipt/', route => {
        checks.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (checks.length === 1) return route.fulfill({ status: 404, json: {} });
        return route.fulfill({ json: {
            status: 'posted', operation_id: id(checks.length === 2 ? 99 : 6), balance_minor: -1400, position: 3,
        } });
    });
    await button(page, s.confirm).click();
    const check = button(page, 'Check saved account decision');
    for (let i = 0; i < 2; i++) {
        await check.press('Enter');
        await expect(body(page).getByText(/account decision could not be verified/)).toBeFocused();
        await expect(body(page).getByLabel(s.field, { exact: false })).toBeDisabled();
    }
    s.state.faults.current = 503;
    await check.press('Enter');
    const reload = button(page, 'Reload current statement');
    await expect(reload).toBeVisible();
    await expect(check).toBeHidden();
    await expect(button(page, 'Retry original request')).toHaveCount(0);
    s.state.faults = {};
    s.change();
    await reload.press('Enter');
    await expect(body(page)).toContainText('Account statement');
    await expect(body(page)).toContainText('13.00');
    expect(s.calls.filter(call => call.path.endsWith('/commit/'))).toHaveLength(1);
    expect(checks).toEqual(Array(3).fill({ review_token: 'fictional-posting-1', purpose: 'finance.account-posting' }));
    expect(s.errors).toEqual([]);
});

test('a denied decision check retires the account editor and its return navigation', async ({ page }) => {
    const s = await setup(page, 'receipt');
    await review(page, s);
    s.state.faults.commit = 503;
    await page.route('**/entries/decision-receipt/', route => route.fulfill({ status: 403, json: {} }));
    await button(page, s.confirm).click();
    await button(page, 'Check saved account decision').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText(reason);
    await expect(body(page)).not.toContainText('Fictional retained receipt.');
    await expect(page.getByRole('button', { name: 'Back to record', exact: true })).toHaveCount(0);
    expect(s.calls.filter(call => call.path.endsWith('/commit/'))).toHaveLength(1);
});
