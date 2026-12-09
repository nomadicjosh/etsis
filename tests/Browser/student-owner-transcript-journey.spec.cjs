const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register, recoverNoticeAcknowledgment } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const recipient = 'fictional.records@example.invalid';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
test.use({ timezoneId: 'UTC' });
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store'); expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page, paid = false) {
    const ids = await start(page, paid ? '?fees=1' : '?transcript_routing=1'); await register(page);
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    if (!paid) {
        const f = await facts(page), base = `/sis/sections/${ids.section}/`;
        const grades = await json(office, base + `students/${ids.student}/grade-choices/`, {}, staff);
        const r = await json(office, base + 'final-grades/review/', { student_id: ids.student, enrollment_id: f.enrollment_id,
            grade_id: grades.items.find(item => item.code === 'P').id, version: 0, reason: 'Fictional verified original academic work.' }, staff);
        await json(office, base + 'final-grades/commit/', { student_id: ids.student, review_token: r.review_token }, staff);
    }
    await page.goto('/portal/student/transcripts/'); await page.getByLabel('Delivery preference', { exact: true }).selectOption('electronic');
    await page.getByLabel('Recipient email address', { exact: true }).fill(recipient);
    return { ids, office, before: await facts(page) };
}
async function prepare(s, id) {
    const p = s.office; await p.goto('/admin/workspace/transcripts/'); await p.getByRole('button', { name: `Open Record ${id.slice(-6)}`, exact: true }).click();
    await p.getByRole('button', { name: 'Review preparation', exact: true }).click();
    await p.getByLabel('I reviewed the academic record and institutional release requirements', { exact: true }).check(); await p.getByRole('button', { name: 'Prepare transcript', exact: true }).click();
    await expect(p.locator('#drawer-title')).toHaveText('Prepared transcript');
    const base = `/sis/transcript-requests/${id}/`, current = await json(p, base + 'fulfillment/', undefined, staff), path = base + `documents/${current.document.id}/`;
    const pdf = await post(p, path + 'pdf/', {}, staff); expect(pdf.status()).toBe(200); const html = await p.request.get(path + 'view/', { headers: staff }); expect(html.status()).toBe(200);
    return { path, pdf: await pdf.body(), html: await html.body() };
}
async function requestRecovery(page, startRequest = true) {
    let instruction, count = 0, failRead = false, prepares = 0;
    await page.route('**/portal/api/service-fees/prepare/', route => { prepares++; return route.continue(); });
    await page.route('**/portal/api/me/', async route => { if (failRead) { failRead = false; return route.abort('failed'); } return route.continue(); });
    await page.route('**/portal/api/transcripts/', async route => {
        const data = payload(route.request()); count++;
        if (!instruction) { instruction = data; const response = await route.fetch(); expect(response.status()).toBe(201); return route.abort('failed'); }
        expect(data).toEqual(instruction); if (count === 2) failRead = true; await route.continue();
    });
    if (startRequest) await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    else await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await expect(page.getByLabel('Recipient email address', { exact: true })).toBeDisabled(); await expect(page.getByRole('button', { name: 'Refresh transcript requests', exact: true })).toBeDisabled();
    const path = page.url(); await page.locator('a[href="/portal/student/"]').first().dispatchEvent('click'); expect(page.url()).toBe(path);
    expect(await page.evaluate(() => { const e = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(e); return e.defaultPrevented; })).toBe(true);
    await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toBeEnabled(); await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    expect(count).toBe(3); expect(prepares).toBe(startRequest ? 1 : 0); await page.unroute('**/portal/api/service-fees/prepare/'); await page.unroute('**/portal/api/transcripts/'); await page.unroute('**/portal/api/me/'); return instruction;
}
async function retained(s, artifact) {
    expect(await (await s.office.request.get(artifact.path + 'view/', { headers: staff })).body()).toEqual(artifact.html);
    expect(await (await post(s.office, artifact.path + 'pdf/', {}, staff)).body()).toEqual(artifact.pdf);
}
test('the owner recovers one original electronic request and reads an accepted cancellation before a fresh request preserves its prepared original', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page); const original = await requestRecovery(page);
    expect(original).toMatchObject({ student_id: s.ids.student, delivery: 'electronic', recipient });
    expect((await json(page, '/portal/api/me/')).transcript_requests).toHaveLength(1); expect(await facts(page)).toEqual(s.before);
    let cancelWrites = 0, failRead = false;
    await page.route('**/portal/api/me/', route => { if (failRead) { failRead = false; return route.abort('failed'); } return route.continue(); });
    await page.route('**/portal/api/transcripts/*/status/', async route => { cancelWrites++; const response = await route.fetch(); expect(response.status()).toBe(200); failRead = true; return route.abort('failed'); });
    await page.getByRole('button', { name: 'Cancel request', exact: true }).click(); const check = page.getByRole('button', { name: 'Check cancellation status', exact: true }); await expect(check).toBeEnabled();
    await check.click(); await expect(check).toBeEnabled(); await check.focus(); await page.keyboard.press('Enter'); await expect(check).toHaveCount(0);
    expect(cancelWrites).toBe(1); await page.unroute('**/portal/api/me/'); await page.unroute('**/portal/api/transcripts/*/status/');
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('cancelled');
    await json(page, '/portal/api/transcripts/', original, {}, 201); expect((await json(page, '/portal/api/me/')).transcript_requests[0].status).toBe('cancelled');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click(); await expect(page.getByRole('button', { name: 'Cancel request', exact: true })).toHaveCount(1);
    const requests = (await json(page, '/portal/api/me/')).transcript_requests; expect(requests).toHaveLength(2); const fresh = requests.find(row => row.id !== original.request_id); expect(fresh.delivery).toBe('pickup');
    const artifact = await prepare(s, fresh.id); expect(artifact.pdf.subarray(0, 5).toString()).toBe('%PDF-'); await json(page, '/portal/api/transcripts/', original, {}, 201); await retained(s, artifact);
    expect((await json(page, '/portal/api/me/')).transcript_requests.find(row => row.id === fresh.id).status).toBe('ready'); expect(await facts(page)).toEqual(s.before);
    const target = `/portal/student/transcripts/requests/${fresh.id}/`;
    const statusPath = `/portal/api/transcripts/${fresh.id}/owner-status/`;
    await page.locator('#campus-notifications-open').click();
    const bell = page.locator('.workspace-notification-dialog');
    await recoverNoticeAcknowledgment(page, 'transcript', 'View transcript request', 'Open this transcript request');
    const shortcut = bell.getByRole('link', { name: 'Open this transcript request', exact: true });
    await expect(shortcut).toHaveAttribute('href', target);
    const reads = [];
    page.on('request', request => reads.push(new URL(request.url()).pathname));
    let failure = true;
    await page.route(`**${statusPath}`, route => {
        if (!failure) return route.continue();
        failure = false;
        return route.fulfill({ status: 409, json: { error: 'Fictional private input' } });
    });
    await shortcut.click();
    const current = page.getByRole('region', { name: 'Current status', exact: true });
    await expect(current.getByRole('alert')).toContainText('could not be loaded');
    await current.getByRole('button', { name: 'Check transcript request status', exact: true }).press('Enter');
    await expect(current).toContainText('Registrar pickup');
    await expect(current).not.toContainText(recipient);
    expect(reads.filter(path => path === statusPath)).toHaveLength(2);
    expect(reads).not.toContain('/portal/api/me/');
    await page.unroute(`**${statusPath}`);
    await page.locator('#campus-notifications-open').click();
    await bell.getByRole('button', { name: 'View transcript request', exact: true }).click();
    await bell.getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(bell.getByRole('link', { name: 'Open this transcript request', exact: true })).toHaveCount(0);
    const shell = await page.goto(target);
    expect(shell.headers()['referrer-policy']).toBe('no-referrer');
    await expect(current).toContainText('Registrar pickup');
    const status = await json(page, statusPath);
    expect(Object.keys(status).sort()).toEqual(['delivery', 'request_id', 'requested_at', 'status']);
    expect(status).toMatchObject({ request_id: fresh.id, delivery: 'pickup', status: 'ready' });
    await json(s.office, statusPath, undefined, staff, 403);
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await page.route(`**${statusPath}`, route => route.fulfill({ json: { ...status, request_id: original.request_id } }));
    await current.getByRole('button', { name: 'Check transcript request status', exact: true }).press('Enter');
    await expect(current.getByRole('alert')).toHaveText('This transcript request is unavailable to you.');
    await expect(current).not.toContainText('Registrar pickup');
    await page.unroute(`**${statusPath}`);
    await retained(s, artifact);
    expect((await post(s.office, '/portal/api/transcripts/', original, staff)).status()).toBe(403);
    expect((await post(page, '/portal/api/transcripts/', original, { 'X-CSRF-Token': '' })).status()).toBe(403); expect(await facts(page)).toEqual(s.before);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
test('a paid owner request keeps its assessed fee and changed recipient while an uncertain cancellation yields to a genuinely prepared transcript', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page, true);
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click(); await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('$25.00');
    const fees = await json(page, '/portal/api/service-fees/page/', {}), fee = fees.items[0].fee_id;
    const correctedRecipient = 'fictional.corrected.records@example.invalid';
    await page.getByLabel('Recipient email address', { exact: true }).fill(correctedRecipient); await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click(); await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('$25.00');
    expect((await json(page, '/portal/api/service-fees/page/', {})).items).toHaveLength(1);
    const base = `/sis/service-fees/${fee}/`, reviewed = await json(s.office, base + 'review/', { action: 'payment', details: { minor: 2500, method: 'check', reference: 'Fictional separately received fee.' }, reason: 'Fictional verified external receipt.' }, staff);
    await json(s.office, base + 'confirm/', { operation_id: reviewed.operation_id, action: reviewed.action, details: reviewed.details, reason: reviewed.reason, revision: reviewed.revision, review_token: reviewed.review_token }, staff);
    const original = await requestRecovery(page, false); expect(original.request_id).toBe(fee); expect(original.recipient).toBe(correctedRecipient); const paid = await facts(page);
    const ownerFee = await json(page, `/portal/api/service-fees/${fee}/`); expect(ownerFee.applied_to).toBe(fee); expect(ownerFee.payments).toHaveLength(1);
    expect(JSON.stringify(ownerFee)).not.toMatch(/Fictional verified|separately received/);
    let writes = 0; await page.route('**/portal/api/transcripts/*/status/', route => { writes++; return route.abort('failed'); });
    await page.getByRole('button', { name: 'Cancel request', exact: true }).click(); const check = page.getByRole('button', { name: 'Check cancellation status', exact: true }); await expect(check).toBeEnabled();
    const artifact = await prepare(s, fee); await check.focus(); await page.keyboard.press('Enter'); await expect(check).toHaveCount(0); await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('ready');
    expect(writes).toBe(1); await page.unroute('**/portal/api/transcripts/*/status/'); expect((await json(page, '/portal/api/me/')).transcript_requests).toHaveLength(1);
    await json(page, '/portal/api/transcripts/', original, {}, 201); await retained(s, artifact); expect(await facts(page)).toEqual(paid);
    expect((await json(page, `/portal/api/service-fees/${fee}/`)).payments).toEqual(ownerFee.payments); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
