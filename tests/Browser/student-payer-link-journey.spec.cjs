const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const body = page => page.locator('#campus-dialog-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const consent = 'I agree to share this limited term-account billing access.';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const identity = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id, credit: f.credit_id, credits: f.credits });
const visitors = [];
test.afterEach(async () => { for (const context of visitors.splice(0)) await context.close(); });
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page) {
    const ids = await start(page, '?payer_links=1'); await register(page); const before = await facts(page);
    expect(before).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10001 });
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    return { ids, before, office, path: `/portal/api/accounts/${before.account_id}/payer-link/` };
}
async function share(s, page) {
    await page.goto('/portal/student/accounts/'); const response = page.waitForResponse(r => new URL(r.url()).pathname === s.path && r.request().method() === 'GET');
    await page.getByRole('button', { name: 'Share a payment link', exact: true }).click();
    const read = await response; expect(read.status()).toBe(200); expect(read.headers()['cache-control']).toContain('no-store');
    await expect(button(page, 'Refresh payment link details')).toBeVisible(); return read.json();
}
async function review(s, page, action = 'regenerate') {
    const current = await share(s, page);
    if (action === 'regenerate') await body(page).getByLabel(consent, { exact: true }).check();
    await button(page, action === 'revoke' ? 'Revoke payer link' : current.url ? 'Regenerate payer link' : 'Create payer link').click();
    await expect(button(page, 'Confirm link change')).toBeVisible();
}
async function recover(s, page, failedRead = false) {
    let command, receipt, attempts = 0, interrupt = false;
    if (failedRead) await page.route('**' + s.path, async route => {
        if (interrupt) { interrupt = false; return route.abort('failed'); } await route.continue();
    });
    await page.route('**/portal/api/payer-link/confirm/', async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            command = data; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            if (!failedRead) return route.abort('failed'); interrupt = true; return route.fulfill({ response });
        }
        expect(data).toEqual(command); await route.continue();
    });
    await button(page, 'Confirm link change').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(body(page).getByLabel(consent, { exact: true })).toBeDisabled(); await expect(button(page, 'Refresh payment link details')).toBeDisabled();
    await page.keyboard.press('Escape'); await expect(retry).toBeVisible(); await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    expect(attempts).toBe(2); await page.unroute('**/portal/api/payer-link/confirm/'); if (failedRead) await page.unroute('**' + s.path);
    return { command, receipt };
}
async function visitor(browser, owner) {
    const context = await browser.newContext({ baseURL: 'http://127.0.0.1:8128', extraHTTPHeaders: { 'X-Fictional-Outsider': '1' } }); visitors.push(context);
    const routing = (await owner.context().cookies()).filter(c => c.name === 'etsis_student_fixture'); await context.addCookies(routing);
    return context.newPage();
}
async function visit(page, url, status = 200) {
    const fragment = new URL(url).hash;
    const response = page.waitForResponse(r => r.url().endsWith('/payer/api/session/'));
    const document = await page.goto('/payer/' + fragment);
    if (document) { expect(document.headers()['cache-control']).toContain('no-store'); expect(document.headers()['referrer-policy']).toBe('no-referrer'); expect(document.headers()['x-frame-options']).toBe('DENY'); }
    expect((await response).status()).toBe(status); expect(new URL(page.url()).hash.length).toBe(0);
    if (status === 200) await expect(page.getByRole('button', { name: 'Refresh payment status', exact: true })).toBeVisible();
    else await expect(page.locator('#payer-content')).toBeEmpty();
}
async function limited(page, due) {
    const response = await page.request.get('/payer/api/state/'); expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store'); expect(response.headers()['referrer-policy']).toBe('no-referrer');
    const r = await response.json(); expect(r).toMatchObject({ access_active: true, currency: 'USD', due_minor: due, available_minor: due, enabled: false, can_start: false, payment: null });
    expect(JSON.stringify(r)).not.toMatch(/Browser Student|withdrawal\.|student_id|person_id|account_id|owner_id|entries|email|reason|token/);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); return r;
}
async function accounting(s, kind, amount) {
    const p = s.office, account = `/sis/accounts/${s.before.account_id}/`, current = await json(p, account, undefined, staff);
    const reviewed = await json(p, account + 'entries/review/', { position: current.position, currency: 'USD', type: kind, amount_minor: amount,
        reason: 'Fictional deliberate received payment or later charge.' }, staff);
    return json(p, account + 'entries/commit/', { review_token: reviewed.review_token }, staff);
}
test('owner consent, original-proof link rotation and revocation limit payer access while earlier receipts preserve the current grant and student facts', async ({ page, browser }) => {
    test.setTimeout(150000); const s = await setup(page); await review(s, page); const created = await recover(s, page);
    const first = await json(page, s.path), payer = await visitor(browser, page); await visit(payer, first.url); await limited(payer, 10001);
    const cookie = (await payer.context().cookies()).find(c => c.name === '__Secure-etsis_payer');
    expect(cookie).toMatchObject({ secure: true, httpOnly: true, path: '/payer/', sameSite: 'Lax' });
    expect((await payer.request.get(s.path)).status()).toBe(403);
    await review(s, page); const rotated = await recover(s, page, true), second = await json(page, s.path); expect(first.url === second.url).toBe(false);
    await payer.getByRole('button', { name: 'Refresh payment status', exact: true }).click(); await expect(payer.locator('#payer-content')).toBeEmpty();
    expect((await payer.request.get('/payer/api/state/')).status()).toBe(403); await visit(payer, first.url, 403); await visit(payer, second.url); await limited(payer, 10001);
    await review(s, page, 'revoke'); const revoked = await recover(s, page); expect((await json(page, s.path)).url).toBeNull();
    await payer.getByRole('button', { name: 'Refresh payment status', exact: true }).click(); await expect(payer.locator('#payer-content')).toBeEmpty();
    await visit(payer, second.url, 403); await review(s, page); const recreated = await recover(s, page), latest = await json(page, s.path);
    await visit(payer, latest.url); await limited(payer, 10001); const final = await facts(page);
    expect(identity(final)).toEqual(identity(s.before)); expect(final.financial_digest).toBe(s.before.financial_digest);
    for (const accepted of [created, rotated, revoked, recreated]) expect(await json(page, '/portal/api/payer-link/confirm/', accepted.command)).toEqual(accepted.receipt);
    expect((await json(page, s.path)).url === latest.url).toBe(true); expect(await facts(page)).toEqual(final);
    expect((await post(s.office, '/portal/api/payer-link/confirm/', created.command, staff)).status()).toBe(403);
    expect((await post(page, '/portal/api/payer-link/confirm/', rotated.command, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await s.office.request.get(s.path, { headers: staff })).status()).toBe(403); expect(await facts(page)).toEqual(final);
});
test('competing owner rotation requires a fresh consented review and a reusable past-term link survives legitimate balance changes while its browser session expires', async ({ page, browser }) => {
    test.setTimeout(150000); const s = await setup(page); await review(s, page); const created = await recover(s, page);
    await review(s, page); const current = await json(page, s.path);
    const competing = await json(page, s.path + 'review/', { version: current.version, action: 'regenerate', consent: true });
    const competingCommand = { review_token: competing.review_token }; await json(page, '/portal/api/payer-link/confirm/', competingCommand);
    const unchanged = await facts(page); await button(page, 'Confirm link change').click(); await expect(button(page, 'Confirm link change')).toBeDisabled(); expect(await facts(page)).toEqual(unchanged);
    let interrupt = true; await page.route('**' + s.path, async route => { if (interrupt) { interrupt = false; return route.abort('failed'); } await route.continue(); });
    await button(page, 'Refresh payment link details').click(); await expect(button(page, 'Refresh payment link details')).toBeEnabled();
    await expect(button(page, 'Confirm link change')).toBeDisabled(); await expect(body(page).getByLabel(consent, { exact: true })).toBeChecked();
    await page.unroute('**' + s.path); await button(page, 'Refresh payment link details').click(); await expect(button(page, 'Regenerate payer link')).toBeEnabled();
    await expect(body(page).getByLabel(consent, { exact: true })).toBeChecked(); await button(page, 'Regenerate payer link').click();
    const regenerated = await recover(s, page, true), active = await json(page, s.path), payer = await visitor(browser, page); await visit(payer, active.url);
    const original = await limited(payer, 10001); await accounting(s, 'payment', 10001); await payer.getByRole('button', { name: 'Refresh payment status', exact: true }).click(); await limited(payer, 0);
    await accounting(s, 'charge', 2000); await payer.getByRole('button', { name: 'Refresh payment status', exact: true }).click(); await limited(payer, 2000);
    await page.request.post('/fixture/advance/'); await payer.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(payer.locator('#payer-content')).toBeEmpty(); expect((await payer.request.get('/payer/api/state/')).status()).toBe(403);
    await visit(payer, active.url); expect((await limited(payer, 2000)).term_label).toBe(original.term_label);
    const final = await facts(page); expect(identity(final)).toEqual(identity(s.before)); expect(final.balance_minor).toBe(2000);
    for (const accepted of [created, regenerated]) expect(await json(page, '/portal/api/payer-link/confirm/', accepted.command)).toEqual(accepted.receipt);
    await json(page, '/portal/api/payer-link/confirm/', competingCommand); expect((await json(page, s.path)).url === active.url).toBe(true); expect(await facts(page)).toEqual(final);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
