const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/matriculation-fixture.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = page => page.getByRole('textbox', { name: 'Reason for matriculation', exact: true });
const commits = f => f.posted.filter(call => call.path.endsWith('/matriculate/commit/'));
const contextReads = f => f.reads.filter(path => path.endsWith('/review/'));
async function review(page) {
    await reason(page).fill('Fictional retained initial student creation reason.');
    await button(page, 'Review matriculation').click(); await expect(button(page, 'Confirm matriculation')).toBeEnabled();
}
for (const failure of ['lost reply', 409, 410, 422, 503]) test(`initial creation retains its exact proof through ${failure} and protects competing actions`, async ({ page }) => {
    const f = await fixture(page); await review(page);
    if (failure === 'lost reply') f.control.lostAccepted = true; else f.control.currentError = failure;
    await button(page, 'Confirm matriculation').click(); await expect(button(page, 'Retry original request')).toBeEnabled();
    await expect(button(page, 'Revise matriculation')).toBeDisabled(); await expect(button(page, 'Back to application')).toBeDisabled();
    expect(await page.evaluate(() => !!document.querySelector('[data-private-confirmation-pending]'))).toBe(true);
    const url = page.url(); await page.locator('a[href]').first().dispatchEvent('click'); expect(page.url()).toBe(url);
    expect(await page.evaluate(() => { const event = new Event('beforeunload', { cancelable: true }); dispatchEvent(event); return event.defaultPrevented; })).toBe(true);
    await page.keyboard.press('Escape'); await expect(button(page, 'Retry original request')).toBeVisible();
    f.control.currentError = null; await button(page, 'Retry original request').press('Enter'); await expect(button(page, 'Retry original request')).toHaveCount(0);
    expect(commits(f)).toHaveLength(2); expect(commits(f)[1]).toEqual(commits(f)[0]); expect(f.control.reviews).toBe(1); expect(f.receipts.size).toBe(1); expect(f.errors).toEqual([]);
});
for (const code of [400, 409, 410, 422]) test(`definite creation refusal ${code} preserves the reason through failed current reads and a deliberate fresh review`, async ({ page }) => {
    const f = await fixture(page); await review(page); f.control.commitError = code;
    await button(page, 'Confirm matriculation').click(); await expect(button(page, 'Confirm matriculation')).toBeDisabled();
    f.control.currentError = 503; await button(page, 'Revise matriculation').click();
    await expect(reason(page)).toHaveValue('Fictional retained initial student creation reason.'); await expect(reason(page)).toBeDisabled();
    await expect(body(page)).toContainText('Your reason is retained'); await expect(button(page, 'Review matriculation')).toBeDisabled();
    f.control.currentError = null; await button(page, 'Refresh matriculation context').click(); await expect(reason(page)).toBeEnabled();
    await button(page, 'Review matriculation').click(); await button(page, 'Confirm matriculation').click();
    await expect(button(page, 'Confirm matriculation')).toHaveCount(0);
    expect(commits(f).map(call => call.data.review_token)).toEqual(['fictional-protected-review-token-1', 'fictional-protected-review-token-2']); expect(f.errors).toEqual([]);
});
for (const phase of ['context', 'review', 'commit', 'current']) for (const code of [401, 403, 404]) test(`${phase} denial ${code} clears the private reason and source`, async ({ page }) => {
    const f = await fixture(page);
    if (phase === 'context') { await reason(page).fill('Fictional retained initial student creation reason.'); f.control.currentError = code; await button(page, 'Refresh matriculation context').click(); }
    else if (phase === 'review') { f.control.reviewError = code; await reason(page).fill('Fictional retained initial student creation reason.'); await button(page, 'Review matriculation').click(); }
    else { await review(page); if (phase === 'commit') f.control.commitError = code; else f.control.currentError = code; await button(page, 'Confirm matriculation').click(); }
    if (code === 401) { await expect(page).toHaveURL(/\/login\/$/); await expect(page.locator('body')).not.toContainText('Fictional retained'); expect(f.errors).toEqual([]); return; }
    const status = body(page).getByRole('alert'); await expect(status).toHaveText('Matriculation information is unavailable with your current access.'); await expect(status).toBeFocused();
    await expect(reason(page)).toHaveCount(0); await expect(body(page)).not.toContainText('Fictional retained'); await expect(body(page)).not.toContainText('S-FICTIONAL');
    await expect(body(page)).not.toContainText('private context failure'); expect(await page.evaluate(() => !!document.querySelector('[data-private-confirmation-pending]'))).toBe(false); expect(f.errors).toEqual([]);
});
for (const phase of ['context', 'review', 'commit', 'current']) test(`late ${phase} cannot restore a replaced task or start its private refresh`, async ({ page }) => {
    const f = await fixture(page); let release;
    if (['commit', 'current'].includes(phase)) await review(page);
    const wait = new Promise(resolve => { release = resolve; });
    f.control[phase === 'context' || phase === 'current' ? 'currentHold' : `${phase}Hold`] = wait;
    const path = phase === 'context' || phase === 'current' ? `/sis/applications/${f.app}/review/` : `/matriculate/${phase}/`;
    const beforeRequest = contextReads(f).length;
    const pending = page.waitForRequest(req => req.url().endsWith(path));
    if (phase === 'context') await button(page, 'Refresh matriculation context').click();
    else if (phase === 'review') { await reason(page).fill('Fictional delayed reason.'); await button(page, 'Review matriculation').click(); }
    else await button(page, 'Confirm matriculation').click();
    await pending;
    if (['context', 'current'].includes(phase)) await expect.poll(() => contextReads(f).length).toBe(beforeRequest + 1);
    const before = contextReads(f).length; await body(page).evaluate(e => e.replaceChildren());
    const completed = page.waitForResponse(response => response.url().endsWith(path)); release(); await completed;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(body(page)).toBeEmpty(); expect(contextReads(f)).toHaveLength(before); expect(f.errors).toEqual([]);
});
test('fresh context resolves an obsolete review after another operation matriculates the applicant', async ({ page }) => {
    const f = await fixture(page); await review(page); f.control.commitError = 409;
    await button(page, 'Confirm matriculation').click(); await expect(button(page, 'Confirm matriculation')).toBeDisabled();
    f.control.currentStatus = 'matriculated'; await button(page, 'Revise matriculation').click();
    await expect(reason(page)).toHaveValue('Fictional retained initial student creation reason.'); await expect(reason(page)).toBeDisabled();
    await expect(body(page)).toContainText('no longer accepts an initial matriculation'); await expect(button(page, 'Review matriculation')).toBeDisabled();
    expect(commits(f)).toHaveLength(1); expect(f.control.reviews).toBe(1); expect(f.errors).toEqual([]);
});
test('a mismatched current application clears the confirmation rather than accepting another record', async ({ page }) => {
    const f = await fixture(page); await review(page); f.control.mismatchCurrent = true;
    await button(page, 'Confirm matriculation').click(); await expect(body(page).getByRole('alert')).toContainText('unavailable');
    await expect(button(page, 'Retry original request')).toHaveCount(0); await expect(body(page)).not.toContainText('S-FICTIONAL'); expect(f.errors).toEqual([]);
});
test('a review for a different entry term never offers matriculation confirmation', async ({ page }) => {
    const f = await fixture(page, { control: { mismatchReview: true } });
    await reason(page).fill('Fictional retained reason.');
    await button(page, 'Review matriculation').press('Enter');
    await expect(body(page).getByRole('alert')).toContainText('unavailable');
    await expect(button(page, 'Confirm matriculation')).toHaveCount(0);
    await expect(body(page)).not.toContainText('Fictional retained reason');
    expect(commits(f)).toEqual([]);
    expect(f.errors).toEqual([]);
});
test('a receipt with a substituted pursuit clears the review before loading the current application', async ({ page }) => {
    const f = await fixture(page, { control: { mismatchReceipt: true } });
    await review(page);
    const before = contextReads(f).length;
    await button(page, 'Confirm matriculation').press('Enter');
    await expect(body(page).getByRole('alert')).toContainText('unavailable');
    await expect(body(page)).not.toContainText('Fictional retained initial student creation reason');
    expect(commits(f)).toHaveLength(1);
    expect(contextReads(f)).toHaveLength(before);
    expect(f.errors).toEqual([]);
});
test('history for a different person withholds the initial program and cohort', async ({ page }) => {
    const f = await fixture(page, { status: 'matriculated', control: { mismatchHistoryPerson: true } });
    await expect(body(page).getByRole('alert')).toContainText('unavailable');
    await expect(body(page)).not.toContainText('Original cohort');
    expect(commits(f)).toEqual([]);
    expect(f.errors).toEqual([]);
});
test('a detached reviewed confirmation cannot submit after revision', async ({ page }) => {
    const f = await fixture(page); await review(page); const old = await button(page, 'Confirm matriculation').elementHandle();
    await button(page, 'Revise matriculation').click(); await expect(reason(page)).toBeEnabled(); await old.evaluate(e => e.click());
    expect(commits(f)).toEqual([]); expect(f.errors).toEqual([]);
});
test('page exit clears the pending private source and prevents retained confirmation controls from retrying', async ({ page }) => {
    const f = await fixture(page); await review(page); f.control.lostAccepted = true; await button(page, 'Confirm matriculation').click();
    const old = await button(page, 'Retry original request').elementHandle(); await page.evaluate(() => dispatchEvent(new Event('pagehide'))); await old.evaluate(e => e.click());
    expect(commits(f)).toHaveLength(1); await expect(body(page)).not.toContainText('S-FICTIONAL'); expect(f.errors).toEqual([]);
});
for (const code of [403, 404, 503]) test(`history ${code} keeps failure local, clears unavailable records and allows an explicit temporary retry`, async ({ page }) => {
    const f = await fixture(page, { status: 'matriculated', control: { historyError: code } });
    const status = body(page).getByRole('alert'); await expect(status).toBeFocused();
    if (code === 503) { await expect(status).toContainText('Reload this private record'); f.control.historyError = null;
        await button(page, 'Reload matriculation history').click(); await expect(body(page)).toContainText('Original cohort: 2026-2027'); }
    else { await expect(status).toContainText('unavailable'); await expect(button(page, 'Reload matriculation history')).toHaveCount(0); }
    await expect(body(page)).not.toContainText('private history failure'); expect(commits(f)).toEqual([]); expect(f.errors).toEqual([]);
});
test('a history reply arriving after drawer closure cannot restore its private record', async ({ page }) => {
    const f = await fixture(page); await review(page); await button(page, 'Confirm matriculation').click();
    let release; f.control.historyHold = new Promise(resolve => { release = resolve; });
    const pending = page.waitForRequest(req => req.url().endsWith('/matriculate/history/')); await recordAction(page, 'Matriculation history'); await pending;
    await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeHidden();
    const completed = page.waitForResponse(response => response.url().endsWith('/matriculate/history/')); release(); await completed;
    await expect(body(page)).not.toContainText('Original cohort'); expect(f.errors).toEqual([]);
});
for (const view of ['recovery', 'history']) test(`${view} supports keyboard recovery and 320-pixel reflow with actual doubled text`, async ({ page }) => {
    const f = await fixture(page, view === 'history' ? { status: 'matriculated', control: { historyError: 503 } } : {});
    if (view === 'recovery') { await review(page); f.control.currentError = 409; await button(page, 'Confirm matriculation').click(); }
    const retry = button(page, view === 'history' ? 'Reload matriculation history' : 'Retry original request'); await expect(retry).toBeEnabled();
    const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize)); await page.setViewportSize({ width: 320, height: 1100 });
    const rootSize = await page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    await page.locator('html').evaluate((e, size) => e.style.setProperty('font-size', `${size * 2}px`, 'important'), rootSize);
    await expect.poll(() => page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBe(rootSize * 2);
    await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true); await retry.scrollIntoViewIfNeeded();
    await page.screenshot({ path: `/tmp/etsis-matriculation-${view}-phone.png` }); f.control.currentError = null; f.control.historyError = null; await retry.press('Enter');
    await expect(retry).toHaveCount(0); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

test('history for another application clears instead of showing a mismatched initial student record', async ({ page }) => {
    const f = await fixture(page, { status: 'matriculated', control: { mismatchHistory: true } });
    await expect(body(page).getByRole('alert')).toContainText('unavailable'); await expect(body(page)).not.toContainText('Original cohort');
    expect(commits(f)).toEqual([]); expect(f.errors).toEqual([]);
});
