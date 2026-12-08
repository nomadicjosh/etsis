const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/admission-withdrawal-fixture.cjs');
const region = page => page.getByRole('region', { name: 'Application withdrawal', exact: true });
const button = (page, name) => region(page).getByRole('button', { name, exact: true });
const toggle = page => page.getByRole('button', { name: 'Withdrawal', exact: true });
const reason = (page, staff) => region(page).getByLabel(staff ? 'Response to applicant' : 'Reason for withdrawal', { exact: true });
const actions = [[false, 'request', 'Request withdrawal'], [false, 'direct', 'Withdraw application'], [false, 'cancel', 'Cancel request'],
    [true, 'approve', 'Approve withdrawal'], [true, 'decline', 'Close request']];
const calls = (page, stage) => page.evaluate(stage => window.withdrawalState.calls.filter(item => item.stage === stage), stage);
async function open(page) { await toggle(page).click(); await expect(region(page).getByRole('heading', { name: 'Application withdrawal', exact: true })).toBeVisible(); }
async function draft(page, action, label, staff) { await open(page); await button(page, label).click(); if (action !== 'cancel') await reason(page, staff).fill('Fictional retained private withdrawal wording.'); }
async function review(page) { await button(page, 'Review').click(); await expect(button(page, 'Confirm')).toBeEnabled(); }
for (const [staff, action, label] of actions) for (const failure of ['lost reply', 'current conflict']) test(`${action} preserves its exact proof through ${failure}`, async ({ page }) => {
    const s = await fixture(page, action, staff); await draft(page, action, label, staff); await review(page);
    await page.evaluate(failure => { if (failure === 'lost reply') window.withdrawalState.lost = true; else window.withdrawalState.faults.current = 409; }, failure);
    await button(page, 'Confirm').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(button(page, 'Revise')).toBeDisabled(); await expect(toggle(page)).toBeDisabled(); await expect(button(page, 'Refresh withdrawal requests')).toBeDisabled();
    await expect(button(page, 'Earlier requests')).toBeDisabled(); await expect(region(page)).not.toContainText('Review ready. Confirm to save.');
    const url = page.url(); await page.getByRole('link', { name: 'Another workflow', exact: true }).dispatchEvent('click'); expect(page.url()).toBe(url);
    expect(await page.evaluate(() => { const e = new Event('beforeunload', { cancelable: true }); dispatchEvent(e); return e.defaultPrevented; })).toBe(true);
    if (staff) { await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible(); }
    await page.evaluate(() => { window.withdrawalState.faults = {}; }); await retry.press('Enter'); await expect(retry).toHaveCount(0);
    const writes = await calls(page, 'commit'); expect(writes).toHaveLength(2); expect(writes[1].data).toEqual(writes[0].data); expect(await calls(page, 'review')).toHaveLength(1);
    expect(await page.evaluate(() => Object.keys(window.withdrawalState.receipts).length)).toBe(1); expect(s.errors).toEqual([]);
});
for (const [staff, action, label] of actions) test(`${action} refusal retains its target and wording through failed refresh before a new proof`, async ({ page }) => {
    const s = await fixture(page, action, staff); await draft(page, action, label, staff); await review(page);
    await page.evaluate(() => { window.withdrawalState.faults.commit = 409; }); await button(page, 'Confirm').click(); await expect(button(page, 'Confirm')).toBeDisabled();
    await page.evaluate(() => { window.withdrawalState.faults.current = 503; }); await button(page, 'Revise').click();
    await expect(region(page)).toContainText('Your draft is retained'); await expect(button(page, 'Confirm')).toBeDisabled();
    if (action !== 'cancel') await expect(reason(page, staff)).toHaveValue('Fictional retained private withdrawal wording.');
    await page.evaluate(() => { window.withdrawalState.faults = {}; }); await button(page, 'Revise').click();
    if (action !== 'cancel') await expect(reason(page, staff)).toHaveValue('Fictional retained private withdrawal wording.');
    await review(page); await button(page, 'Confirm').click(); await expect(button(page, 'Confirm')).toHaveCount(0);
    const writes = await calls(page, 'commit'), reviews = await calls(page, 'review'); expect(writes).toHaveLength(2);
    expect(writes[1].data.review_token).not.toBe(writes[0].data.review_token); expect(reviews).toHaveLength(2); expect(reviews[1].data).toEqual(reviews[0].data); expect(s.errors).toEqual([]);
});
for (const [staff, action, label] of actions.filter(([, action]) => !['request', 'direct'].includes(action))) test(`${action} refresh never redirects an obsolete decision to a newer pending request`, async ({ page }) => {
    const s = await fixture(page, action, staff); await draft(page, action, label, staff); await review(page);
    await page.evaluate(() => { const s = window.withdrawalState; s.faults.commit = 409; s.data.items[0].status = 'cancelled'; s.data.pending_id = 'newer-request';
        s.data.items.unshift({ ...s.data.items[0], id: 'newer-request', reason: 'Fictional newer applicant request.', status: 'pending' }); });
    await button(page, 'Confirm').click(); await button(page, 'Revise').click();
    await expect(region(page)).toContainText('The selected request or action is no longer available'); await expect(button(page, 'Confirm')).toHaveCount(0);
    await button(page, label).click(); if (action !== 'cancel') await reason(page, staff).fill('Fictional deliberate new target.'); await review(page);
    expect((await calls(page, 'review')).at(-1).data.request_id).toBe('newer-request'); expect(await calls(page, 'commit')).toHaveLength(1); expect(s.errors).toEqual([]);
});
for (const [action, nextMode, label] of [['request', 'direct', 'Request withdrawal'], ['direct', 'request', 'Withdraw application']]) test(`${action} refresh cannot silently adopt the changed ${nextMode} policy`, async ({ page }) => {
    const s = await fixture(page, action); await draft(page, action, label, false); await review(page);
    await page.evaluate(mode => { window.withdrawalState.faults.commit = 409; window.withdrawalState.data.policy.mode = mode; }, nextMode);
    await button(page, 'Confirm').click(); await button(page, 'Revise').click(); await expect(region(page)).toContainText('The selected request or action is no longer available');
    await expect(button(page, 'Confirm')).toHaveCount(0); expect(await calls(page, 'commit')).toHaveLength(1); expect(s.errors).toEqual([]);
});
for (const stage of ['initial', 'review', 'commit', 'current']) for (const code of [401, 403, 404]) test(`${stage} denial ${code} clears private request and response wording`, async ({ page }) => {
    const s = await fixture(page, 'approve', true);
    if (stage === 'initial') { await page.evaluate(code => { window.withdrawalState.faults.current = code; }, code); await toggle(page).click(); }
    else {
        await draft(page, 'approve', 'Approve withdrawal', true);
        if (stage === 'review') { await page.evaluate(code => { window.withdrawalState.faults.review = code; }, code); await button(page, 'Review').click(); }
        else { await review(page); await page.evaluate(({ stage, code }) => { window.withdrawalState.faults[stage] = code; }, { stage, code }); await button(page, 'Confirm').click(); }
    }
    await expect(region(page)).toContainText('Private workflow details have been cleared'); await expect(region(page).getByRole('textbox')).toHaveCount(0);
    await expect(region(page)).not.toContainText('Fictional original applicant reason'); await expect(region(page)).not.toContainText('Fictional retained');
    await expect(region(page)).not.toContainText('upstream'); expect(s.errors).toEqual([]);
});
test('a review for a different request clears the private editor instead of accepting its proof', async ({ page }) => {
    const s = await fixture(page, 'approve', true); await draft(page, 'approve', 'Approve withdrawal', true);
    await page.evaluate(() => { window.withdrawalState.mismatch = true; }); await button(page, 'Review').click();
    await expect(region(page)).toContainText('Private workflow details have been cleared'); await expect(button(page, 'Confirm')).toHaveCount(0); expect(s.errors).toEqual([]);
});
for (const staff of [false, true]) for (const stage of ['review', 'commit', 'current']) test(`${staff ? 'staff' : 'owner'} late ${stage} cannot restore a replaced panel or read its private result`, async ({ page }) => {
    const s = await fixture(page, staff ? 'approve' : 'request', staff); await draft(page, staff ? 'approve' : 'request', staff ? 'Approve withdrawal' : 'Request withdrawal', staff);
    if (stage !== 'review') await review(page); await page.evaluate(stage => window.withdrawalState.pause(stage), stage);
    await button(page, stage === 'review' ? 'Review' : 'Confirm').click(); await expect.poll(() => calls(page, stage).then(items => items.length)).toBeGreaterThan(stage === 'current' ? 1 : 0);
    const before = (await calls(page, 'current')).length; await page.locator('#requests').evaluate(e => e.replaceChildren());
    await page.evaluate(stage => window.withdrawalState.release[stage](), stage); await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(page.locator('#requests')).toBeEmpty(); expect(await calls(page, 'current')).toHaveLength(before); expect(s.errors).toEqual([]);
});
test('refresh keeps the accepted older-page cursor and selected pending request while locking the draft', async ({ page }) => {
    const s = await fixture(page, 'approve', true); await open(page); await button(page, 'Earlier requests').click();
    await expect(region(page)).toContainText('Fictional older request reason.'); await button(page, 'Approve withdrawal').click(); await reason(page, true).fill('Fictional older-page response.');
    await page.evaluate(() => window.withdrawalState.pause('current')); await button(page, 'Refresh withdrawal requests').click(); await expect(reason(page, true)).toBeDisabled();
    await page.evaluate(() => window.withdrawalState.release.current()); await expect(reason(page, true)).toHaveValue('Fictional older-page response.');
    expect((await calls(page, 'current')).at(-1).url).toContain('?after=older-page'); await review(page); expect((await calls(page, 'review')).at(-1).data.request_id).toBe('original-request'); expect(s.errors).toEqual([]);
});
test('an unavailable history page retries its requested cursor without restoring private rows from the earlier page', async ({ page }) => {
    const s = await fixture(page, 'cancel'); await open(page); await page.evaluate(() => { window.withdrawalState.faults.current = 503; });
    await button(page, 'Earlier requests').click(); await expect(region(page)).toContainText('Could not load withdrawal requests');
    await expect(region(page)).not.toContainText('Fictional original applicant reason'); await page.evaluate(() => { window.withdrawalState.faults = {}; });
    await button(page, 'Refresh withdrawal requests').click(); await expect(region(page)).toContainText('Fictional older request reason.');
    expect((await calls(page, 'current')).slice(-2).map(c => c.url)).toEqual([(await calls(page, 'current')).at(-1).url, (await calls(page, 'current')).at(-1).url]); expect(s.errors).toEqual([]);
});
test('a replaced comparison cannot submit its detached original confirmation', async ({ page }) => {
    const s = await fixture(page); await draft(page, 'request', 'Request withdrawal', false); await review(page); const old = await button(page, 'Confirm').elementHandle();
    await button(page, 'Revise').click(); await expect(button(page, 'Review')).toBeEnabled(); await old.evaluate(e => e.click());
    expect(await calls(page, 'commit')).toEqual([]); expect(s.errors).toEqual([]);
});
test('a failed optional outcome refresh leaves the accepted confirmation complete and sends no second command', async ({ page }) => {
    const s = await fixture(page); await draft(page, 'request', 'Request withdrawal', false); await review(page);
    await page.evaluate(() => { window.withdrawalState.callbackFailure = true; }); await button(page, 'Confirm').click();
    await expect(button(page, 'Confirm')).toHaveCount(0); await expect(button(page, 'Retry original request')).toHaveCount(0);
    expect(await calls(page, 'commit')).toHaveLength(1); expect(await page.evaluate(() => window.withdrawalState.notices)).toContain('The confirmation was saved. Reopen the application to refresh its status.'); expect(s.errors).toEqual([]);
});
for (const staff of [false, true]) test(`${staff ? 'staff resolution' : 'owner request'} recovery supports keyboard use and 320-pixel reflow at twice the text size`, async ({ page }) => {
    const s = await fixture(page, staff ? 'approve' : 'request', staff); await draft(page, staff ? 'approve' : 'request', staff ? 'Approve withdrawal' : 'Request withdrawal', staff); await review(page);
    await page.evaluate(() => { window.withdrawalState.faults.current = 409; }); await button(page, 'Confirm').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize)); await page.setViewportSize({ width: 320, height: 1100 });
    await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
    expect(await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({ page }).include(staff ? '#record-drawer' : 'main').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await region(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true); await retry.scrollIntoViewIfNeeded();
    await page.screenshot({ path: `/tmp/etsis-withdrawal-${staff ? 'staff' : 'owner'}-recovery.png` }); await page.evaluate(() => { window.withdrawalState.faults = {}; }); await retry.press('Enter');
    await expect(retry).toHaveCount(0); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});
test('queue refresh retains its failed later-page cursor and opens only the current accepted application', async ({ page }) => {
    const s = await fixture(page, 'request', false, true); await expect(page.getByText('Fictional Current applicant', { exact: true })).toBeVisible();
    await page.evaluate(() => { window.withdrawalState.faults.queue = 503; }); await page.getByRole('button', { name: 'Next requests', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('The accepted page remains displayed');
    await expect(page.getByRole('button', { name: 'Review application', exact: true })).toHaveCount(20);
    await page.evaluate(() => { window.withdrawalState.faults = {}; }); await page.getByRole('button', { name: 'Retry queue page', exact: true }).click();
    await expect(page.getByText('Fictional Older applicant', { exact: true })).toBeVisible(); expect((await calls(page, 'queue')).at(-1).url).toContain('?after=00000000000000000000000020');
    await page.getByRole('button', { name: 'Review application', exact: true }).click(); expect(await page.evaluate(() => window.withdrawalState.opened)).toEqual([{ id: '00000000000000000000000121', openWithdrawal: true, openChangeRequests: false }]); expect(s.errors).toEqual([]);
});
for (const code of [403, 404]) test(`queue denial ${code} removes applicant names and old open controls`, async ({ page }) => {
    const s = await fixture(page, 'request', false, true); await expect(page.getByText('Fictional Current applicant', { exact: true })).toBeVisible();
    await page.evaluate(code => { window.withdrawalState.faults.queue = code; }, code); await page.getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Private admissions queue details and filters have been cleared'); await expect(page.getByRole('alert')).toBeFocused();
    await expect(page.getByText('Fictional Current applicant', { exact: true })).toHaveCount(0); await expect(page.getByRole('button', { name: 'Review application', exact: true })).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('late queue replies and detached row controls cannot restore a replaced queue or open its old application', async ({ page }) => {
    const s = await fixture(page, 'request', false, true); const old = await page.getByRole('button', { name: 'Review application', exact: true }).first().elementHandle();
    await page.evaluate(() => window.withdrawalState.pause('queue')); await page.getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await page.locator('#requests').evaluate(e => e.replaceChildren()); await old.evaluate(e => e.click()); await page.evaluate(() => window.withdrawalState.release.queue());
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)))); await expect(page.locator('#requests')).toBeEmpty();
    expect(await page.evaluate(() => window.withdrawalState.opened)).toEqual([]); expect(s.errors).toEqual([]);
});
