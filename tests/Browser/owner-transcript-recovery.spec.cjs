const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, student, feeId } = require('./support/owner-transcript-fixture.cjs');
const body = page => page.locator('#campus-service-content');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const email = page => body(page).getByLabel('Recipient email address', { exact: true });
const recipient = 'fictional.private.records@example.invalid';
const count = (s, stage) => s.calls.filter(c => c.stage === stage).length;
const gate = () => { let release; const promise = new Promise(resolve => { release = resolve; }); return { promise, release }; };
async function draft(page) { await body(page).getByLabel('Delivery preference', { exact: true }).selectOption('electronic'); await email(page).fill(recipient); }
async function submitted(page) { const s = await fixture(page); await draft(page); await button(page, 'Request official transcript').click(); await expect(button(page, 'Cancel request')).toBeVisible(); return s; }
for (const paid of [false, true]) for (const lost of [false, true]) test(`${paid ? 'assessed' : 'free'} transcript request preserves its exact recipient and identifier through ${lost ? 'lost accepted reply' : 'required-current-read conflict'}`, async ({ page }) => {
    const s = await fixture(page, { paid, cleared: true }); await draft(page); if (lost) s.lostRequest = true; else s.faults.me = 409;
    await button(page, 'Request official transcript').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(email(page)).toBeDisabled(); await expect(body(page).getByLabel('Delivery preference', { exact: true })).toBeDisabled(); await expect(button(page, 'Refresh transcript requests')).toBeDisabled();
    const path = page.url(); await page.locator('a[href="/portal/student/"]').first().dispatchEvent('click'); expect(page.url()).toBe(path);
    expect(await page.evaluate(() => { const e = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(e); return e.defaultPrevented; })).toBe(true);
    const prepared = count(s, 'prepare'), original = s.calls.find(c => c.stage === 'request').data;
    s.faults = {}; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0); await expect(button(page, 'Cancel request')).toBeVisible();
    const writes = s.calls.filter(c => c.stage === 'request'); expect(writes).toHaveLength(2); expect(writes[1].data).toEqual(original); expect(count(s, 'prepare')).toBe(prepared); expect(s.requests).toHaveLength(1);
    expect(original).toMatchObject({ delivery: 'electronic', recipient, student_id: student, ...(paid ? { request_id: feeId } : {}) }); expect(s.errors).toEqual([]);
});
for (const accepted of [false, true]) test(`uncertain cancellation ${accepted ? 'already accepted' : 'not yet accepted'} checks actual status before another write`, async ({ page }) => {
    const s = await submitted(page); if (accepted) s.lostCancel = true; else s.faults.cancel = 503;
    await button(page, 'Cancel request').click(); const check = button(page, 'Check cancellation status'); await expect(check).toBeEnabled(); await expect(button(page, 'Request official transcript')).toBeDisabled();
    s.faults = {}; await check.focus(); await page.keyboard.press('Enter'); await expect(check).toHaveCount(0); await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('cancelled');
    expect(count(s, 'cancel')).toBe(accepted ? 1 : 2); expect(s.requests[0].version).toBe(1); expect(s.errors).toEqual([]);
});
for (const code of [409, 503]) test(`an accepted cancellation with unavailable current read ${code} keeps status-only recovery`, async ({ page }) => {
    const s = await submitted(page); s.faults.me = code;
    await button(page, 'Cancel request').click(); const check = button(page, 'Check cancellation status'); await expect(check).toBeEnabled(); await check.click(); await expect(check).toBeEnabled(); expect(count(s, 'cancel')).toBe(1);
    s.faults = {}; await check.click(); await expect(check).toHaveCount(0); await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('cancelled'); expect(count(s, 'cancel')).toBe(1); expect(s.errors).toEqual([]);
});
for (const status of ['ready', 'fulfilled', 'cancelled', 'pending']) test(`cancellation recovery shows a newer ${status} request without replaying the obsolete write`, async ({ page }) => {
    const s = await submitted(page); s.faults.cancel = 503; await button(page, 'Cancel request').click(); const check = button(page, 'Check cancellation status'); await expect(check).toBeEnabled();
    s.requests[0].status = status; s.requests[0].version++; s.faults = {}; await check.click(); await expect(check).toHaveCount(0);
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText(status); expect(count(s, 'cancel')).toBe(1);
    if (status === 'pending') { await button(page, 'Cancel request').click(); await expect(button(page, 'Cancel request')).toHaveCount(0); expect(s.calls.filter(c => c.stage === 'cancel').at(-1).data.version).toBe(1); }
    else await expect(button(page, 'Cancel request')).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('definitely refused submission retains delivery details through failed and successful explicit refresh before a new intent', async ({ page }) => {
    const s = await fixture(page); await draft(page); s.faults.request = 409;
    await button(page, 'Request official transcript').click(); await expect(button(page, 'Request official transcript')).toBeDisabled(); await expect(email(page)).toHaveValue(recipient);
    s.faults.me = 503; await button(page, 'Refresh transcript requests').click(); await expect(button(page, 'Refresh transcript requests')).toBeEnabled(); await expect(email(page)).toHaveValue(recipient); await expect(button(page, 'Request official transcript')).toBeDisabled();
    const old = s.calls.find(c => c.stage === 'request').data.request_id; s.faults = {}; await button(page, 'Refresh transcript requests').click(); await expect(email(page)).toHaveValue(recipient); await expect(body(page).getByLabel('Delivery preference', { exact: true })).toHaveValue('electronic');
    await button(page, 'Request official transcript').click(); await expect(button(page, 'Cancel request')).toBeVisible(); expect(s.requests[0].id).not.toBe(old); expect(s.errors).toEqual([]);
});
for (const stage of ['prepare', 'request', 'me']) for (const code of [403, 404]) test(`${stage} denial ${code} removes private delivery fields and diagnostics`, async ({ page }) => {
    const s = await fixture(page); await draft(page); s.faults[stage] = code; await button(page, 'Request official transcript').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(body(page).getByRole('textbox')).toHaveCount(0); await expect(body(page)).not.toContainText('Fictional private request diagnostic'); expect(s.errors).toEqual([]);
});
for (const stage of ['prepare', 'request', 'me']) test(`${stage} sign-in expiry keeps normal login navigation and clears the recipient draft`, async ({ page }) => {
    const s = await fixture(page); await draft(page); s.faults[stage] = 401; await button(page, 'Request official transcript').click();
    await expect(page).toHaveURL(/\/login\/$/); await expect(email(page)).toHaveCount(0); expect(s.errors).toEqual([]);
});
for (const [index, alter] of [r => ({ ...r, person: { ...r.person, id: id(99) } }), r => ({ ...r, transcript_requests: r.transcript_requests.map(row => ({ ...row, student_id: id(99) })) }), r => ({ ...r, transcript_requests: [] }), r => ({ ...r, students: [] })].entries()) test(`required owner context mismatch ${index} clears the original draft`, async ({ page }) => {
    const s = await fixture(page); await draft(page); s.alters.me = alter; await button(page, 'Request official transcript').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(email(page)).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('an inner fee-payment review keeps its checkout preview without preparing another request', async ({ page }) => {
    const s = await fixture(page, { paid: true }); await draft(page); await button(page, 'Request official transcript').click(); await expect(button(page, 'Review payment')).toBeVisible();
    const before = count(s, 'prepare'); await button(page, 'Review payment').click(); await expect(button(page, 'Pay securely')).toBeVisible(); expect(count(s, 'prepare')).toBe(before); expect(count(s, 'request')).toBe(0); expect(s.errors).toEqual([]);
});
test('changing delivery details and back invalidates an older fee-clearance reply before a fresh request', async ({ page }) => {
    const s = await fixture(page, { paid: true }); await draft(page); await button(page, 'Request official transcript').click(); await expect(button(page, 'Refresh payment status')).toBeVisible();
    const g = gate(); s.gates.fee = g.promise; s.cleared = true; await button(page, 'Refresh payment status').click(); await expect.poll(() => count(s, 'fee')).toBe(1);
    await email(page).fill('fictional.changed@example.invalid'); await email(page).fill(recipient); await expect(button(page, 'Refresh payment status')).toHaveCount(0);
    const response = page.waitForResponse(r => r.url().endsWith(`/service-fees/${feeId}/`)); g.release(); await response; await page.waitForLoadState('networkidle'); expect(count(s, 'request')).toBe(0);
    await button(page, 'Request official transcript').click(); await expect(button(page, 'Cancel request')).toBeVisible(); expect(s.requests).toHaveLength(1); expect(s.requests[0].recipient).toBe(recipient); expect(s.errors).toEqual([]);
});
test('unknown fee-backed request removes the cleared fee gate and freezes the delivery draft after its enclosing task settles', async ({ page }) => {
    const s = await fixture(page, { paid: true }); await draft(page); await button(page, 'Request official transcript').click(); await expect(button(page, 'Refresh payment status')).toBeVisible();
    s.cleared = true; s.lostRequest = true; await button(page, 'Refresh payment status').click(); await expect(button(page, 'Retry original request')).toBeEnabled();
    await expect(button(page, 'Refresh payment status')).toHaveCount(0); await expect(email(page)).toBeDisabled(); await button(page, 'Retry original request').click(); await expect(button(page, 'Cancel request')).toBeVisible(); expect(s.errors).toEqual([]);
});
for (const stage of ['prepare', 'request', 'cancel']) test(`late ${stage} result cannot restore a replaced owner workspace or read current data`, async ({ page }) => {
    const s = stage === 'cancel' ? await submitted(page) : await fixture(page); if (stage !== 'cancel') await draft(page); const g = gate(); s.gates[stage] = g.promise;
    await button(page, stage === 'cancel' ? 'Cancel request' : 'Request official transcript').click(); await expect.poll(() => count(s, stage)).toBeGreaterThan(0); const reads = count(s, 'me');
    await body(page).evaluate(e => e.replaceChildren(document.createElement('section'))); const response = page.waitForResponse(r => stage === 'prepare' ? r.url().endsWith('/service-fees/prepare/') : stage === 'cancel' ? r.url().endsWith('/status/') : r.url().endsWith('/transcripts/'));
    g.release(); await response; await page.waitForLoadState('networkidle'); expect(count(s, 'me')).toBe(reads); await expect(body(page).getByRole('textbox')).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('owner request recovery is keyboard accessible at 320 pixels with twice the text size', async ({ page }) => {
    const s = await fixture(page); await draft(page); s.lostRequest = true; await button(page, 'Request official transcript').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await page.setViewportSize({ width: 320, height: 1100 }); const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize)); await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
    await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({ page }).include('#campus-main').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true); await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-owner-transcript-recovery.png' });
    await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});
