const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/admission-history-fixture.cjs');
const body = page => page.locator('#drawer-body');
const b = (page,name) => page.getByRole('button', { name, exact: true });
const next = page => b(page, 'Next application history page');
const refresh = page => b(page, 'Refresh accepted history page');
const retry = page => b(page, 'Retry application history page');
test('initial history read recovers locally without exposing its upstream diagnostic', async ({ page }) => {
    const f = await fixture(page, { fault: 503 });
    await expect(retry(page)).toBeVisible(); await expect(body(page).getByRole('alert')).toBeFocused();
    await expect(body(page)).not.toContainText('private history diagnostic'); await expect(page.locator('#workspace-alert')).toBeHidden();
    await retry(page).press('Enter'); await expect(body(page)).toContainText('History page 1');
    expect(f.reads[1]).toEqual(f.reads[0]); expect(f.errors).toEqual([]);
});
test('failed frozen continuation retains its accepted page and retries only the exact cursor', async ({ page }) => {
    const f = await fixture(page); await expect(next(page)).toBeVisible(); f.state.fault = 503;
    await next(page).click(); await expect(retry(page)).toBeVisible(); await expect(body(page)).toContainText('History page 1');
    await retry(page).click(); await expect(body(page)).toContainText('History page 2');
    expect(f.reads.at(-1)).toEqual(f.reads.at(-2));
    await refresh(page).click(); expect(f.reads.at(-1).data).toEqual({ cursor: '10:12' });
    const count = f.reads.length;
    await b(page, 'Previous application history page').click(); await expect(body(page)).toContainText('History page 1');
    expect(f.reads).toHaveLength(count); expect(f.calls.filter(call => call.data).every(call => call.csrf)).toBe(true);
    expect(f.errors).toEqual([]);
});
test('current application metadata stays distinct from frozen entries until deliberate fresh discovery', async ({ page }) => {
    const f = await fixture(page); await next(page).click(); await expect(body(page)).toContainText('History page 2'); f.state.total = 13;
    await refresh(page).click(); await expect(body(page)).toContainText('Entries through 12'); await expect(body(page)).toContainText('Version 13');
    await b(page, 'Read fresh application history').click(); await expect(body(page)).toContainText('History page 1 · Entries through 13');
    expect(f.errors).toEqual([]);
});
for (const code of [403,404]) test(`history denial ${code} clears private rows and retires earlier controls`, async ({ page }) => {
    const f = await fixture(page); await expect(next(page)).toBeVisible(); const old = await next(page).elementHandle(); f.state.fault = code;
    await refresh(page).click(); await expect(body(page)).toContainText('Private application history has been cleared');
    await expect(body(page)).not.toContainText('Fictional original program'); await expect(b(page,'Back to application')).toHaveCount(0);
    const reads = f.reads.length; await old.evaluate(el => { document.body.append(el); el.click(); });
    expect(f.reads).toHaveLength(reads); expect(f.errors).toEqual([]);
});
test('an expired sign-in clears history through the workspace login redirect', async ({ page }) => {
    const f = await fixture(page); await expect(next(page)).toBeVisible(); f.state.fault = 401;
    await refresh(page).click(); await expect(page).toHaveURL(/\/login\//); await expect(page.locator('[data-admission-history]')).toHaveCount(0);
});
for (const [name,alter] of [
    ['foreign application', data => { data.application_id = 'foreign'; }],
    ['oversized page', data => { data.items.push(data.items[0]); }],
    ['duplicate position', data => { data.items[1].position = 1; }],
    ['unknown kind', data => { data.items[0].kind = 'raw_event'; }],
    ['nonscalar kind', data => { data.items[0].kind = 42; }],
    ['missing source labels', data => { data.items[0].source = {}; }],
    ['malformed date', data => { data.items[0].recorded_at = 'yesterday'; }],
    ['impossible checklist', data => { data.items[0].checklist = { required: true, ready: true, needed: 1, complete: 2, not_needed: 0 }; }],
    ['invalid evidence', data => { data.items[0].evidence = [{ name: null }]; }],
]) test(`invalid ${name} clears history before any partial rendering`, async ({ page }) => {
    const f = await fixture(page, { alter }); await expect(body(page)).toContainText('Private application history has been cleared');
    await expect(body(page)).not.toContainText('Fictional original program'); expect(f.errors).toEqual([]);
});
test('continuation refuses a changed recording cutoff', async ({ page }) => {
    const f = await fixture(page); await expect(next(page)).toBeVisible(); f.state.alter = data => { data.through_version++; };
    await next(page).click(); await expect(body(page)).toContainText('Private application history has been cleared'); expect(f.errors).toEqual([]);
});
test('history without recorded events stays explicitly unknown', async ({ page }) => {
    const f = await fixture(page, { alter: data => Object.assign(data, { items: [], next_cursor: null, through_version: 0, history_recorded: false }) });
    await expect(body(page)).toContainText('The original submission time is unknown');
    await expect(body(page).getByRole('heading', { name: 'Application accepted', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});
test('a genuine submission can be displayed before any admissions decision', async ({ page }) => {
    const f = await fixture(page, { alter: data => Object.assign(data, { items: [{ ...data.items[1], position: 1, kind: 'submission', status: 'submitted' }],
        next_cursor: null, through_version: 1, current_version: 0, current_status: 'submitted', history_recorded: false, earlier_history_unknown: false,
        submission: { source: data.items[1].source, authorization: 'owner', effective_at: '2026-11-01T10:00:00Z', recorded_at: '2026-11-01T10:00:00Z' } }) });
    await expect(body(page).getByRole('heading', { name: 'Application submitted', exact: true })).toBeVisible();
    await expect(body(page)).toContainText('No acceptance or rejection has been recorded yet');
    await expect(body(page)).not.toContainText('original submission time is unknown'); expect(f.errors).toEqual([]);
});
test('a repeated continuation cursor cannot loop through private history', async ({ page }) => {
    const f = await fixture(page, { total: 23 }); await expect(next(page)).toBeVisible(); f.state.alter = data => { data.next_cursor = '10:23'; };
    await next(page).click(); await expect(body(page)).toContainText('Private application history has been cleared'); expect(f.errors).toEqual([]);
});
test('retained offer wording remains escaped text in the office timeline', async ({ page }) => {
    const f = await fixture(page, { alter: data => Object.assign(data.items[1], { kind: 'offer_issue', status: 'pending',
        offer: { title: '<script>Fictional offer</script>', message: '<img src=x onerror=alert(1)>Fictional private letter.' } }) });
    await expect(body(page)).toContainText('<script>Fictional offer</script>');
    await expect(body(page)).toContainText('<img src=x onerror=alert(1)>');
    await expect(body(page).locator('script, img')).toHaveCount(0); expect(f.errors).toEqual([]);
});
test('retained Unicode offers use the same character bound as the protected schema', async ({ page }) => {
    const message = '🎓'.repeat(10000);
    const f = await fixture(page, { alter: data => Object.assign(data.items[1], { kind: 'offer_issue', status: 'pending',
        offer: { title: 'Fictional Unicode offer', message } }) });
    await expect(body(page).getByRole('heading', { name: 'Fictional Unicode offer', exact: true })).toBeVisible();
    expect(await body(page).locator('.private-text').textContent()).toBe(message); expect(f.errors).toEqual([]);
});
for (const exit of ['Back to application','Close record']) test(`${exit} during a pending history read retires its late response`, async ({ page }) => {
    const f = await fixture(page); await expect(next(page)).toBeVisible(); let release;
    const old = await next(page).elementHandle(); f.state.gate = new Promise(resolve => { release = resolve; });
    const pending = page.waitForRequest(r => r.url().endsWith('/decision/history/page/'));
    await next(page).click(); await pending; await b(page,exit).click();
    const complete = page.waitForResponse(r => r.url().endsWith('/decision/history/page/')); release(); await complete;
    if (exit === 'Close record') await expect(page.locator('#record-drawer')).toBeHidden();
    else await expect(b(page,'Matriculate student')).toBeVisible();
    const reads = f.reads.length; await old.evaluate(el => { document.body.append(el); el.click(); }); expect(f.reads).toHaveLength(reads); expect(f.errors).toEqual([]);
});
test('history retry supports keyboard use and 320px reflow at measured doubled text', async ({ page }) => {
    const f = await fixture(page, { fault: 503 }); await expect(retry(page)).toBeVisible(); const size = await retry(page).evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.setViewportSize({ width: 320, height: 1000 }); await page.locator('html').evaluate(el => el.style.setProperty('font-size','200%','important'));
    await expect.poll(() => retry(page).evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
    await retry(page).press('Enter'); await expect(next(page)).toBeVisible();
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('#record-drawer').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await next(page).press('Enter'); await expect(body(page)).toContainText('History page 2');
    await page.screenshot({ path: '/tmp/etsis-admission-history-phone.png' });
    await body(page).getByRole('heading', { name: /^Decision corrected:/ }).first().scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-admission-history-records-phone.png' });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});
test('history browsing is bounded to fifty pages', async ({ page }) => {
    test.setTimeout(120000); const f = await fixture(page, { total: 500 });
    for (let n = 1; n < 50; n++) { await next(page).click(); await expect(body(page)).toContainText(`History page ${n + 1}`); }
    await expect(next(page)).toHaveCount(0); await b(page,'Read fresh application history').click();
    await expect(body(page)).toContainText('History page 1'); expect(f.reads).toHaveLength(51); expect(f.errors).toEqual([]);
});
