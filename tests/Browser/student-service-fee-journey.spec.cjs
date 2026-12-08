const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional private external completion evidence.';
const reference = 'Fictional completed receipt reference.';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const identity = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id,
    credit: f.credit_id, account: f.account_id, balance: f.balance_minor, financial: f.financial_digest });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function feeView(page) {
    await page.goto('/admin/workspace/people/');
    await page.locator('#directory-search').fill('Fictional'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(page, 'Application and transcript fees'); await button(page, 'View fee').click();
    await expect(body(page)).toContainText('Quoted fee');
}
async function setup(page) {
    const ids = await start(page, '?fees=1'); await register(page);
    const before = await facts(page); expect(before).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 });
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('$25.00');
    expect((await json(page, '/portal/api/me/', undefined, {})).transcript_requests).toEqual([]);
    const fees = await json(page, '/portal/api/service-fees/page/', {}, {});
    expect(fees.items).toHaveLength(1); const fee = fees.items[0].fee_id;
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await feeView(office);
    return { ids, before, fee, base: `/sis/service-fees/${fee}/`, office };
}
async function review(page, action, amount = null, payment = null) {
    await button(page, { payment: 'Record received payment', waive: 'Review fee waiver', refund: 'Record completed refund' }[action]).click();
    if (amount !== null) await body(page).getByLabel('Amount', { exact: false }).fill(amount);
    if (action === 'payment') await body(page).getByLabel('Payment method', { exact: false }).selectOption('check');
    if (action === 'refund') await body(page).locator('select[name="payment_id"]').selectOption(payment);
    if (action !== 'waive') await body(page).getByLabel(action === 'payment' ? 'Receipt reference' : 'Completed refund reference', { exact: false }).fill(reference);
    await body(page).getByLabel('Reason', { exact: false }).fill(reason);
    await button(page, 'Review decision').click(); await expect(button(page, 'Confirm decision')).toBeVisible();
}
async function confirm(page, base, recovery = null) {
    let command, receipt, attempts = 0, failRead = false;
    if (recovery === 'current') await page.route('**' + base, async route => {
        if (failRead) { failRead = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current read.' } }); }
        await route.continue();
    });
    await page.route('**' + base + 'confirm/', async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            command = data; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            if (recovery === 'lost') return route.abort('failed');
            failRead = recovery === 'current'; return route.fulfill({ response });
        }
        expect(data).toEqual(command); await route.continue();
    });
    await button(page, 'Confirm decision').click();
    if (recovery) {
        const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
        await expect(button(page, 'Back to fee')).toBeDisabled();
        await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible();
        await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    }
    await expect(button(page, 'Confirm decision')).toHaveCount(0); await expect(body(page)).toContainText('Quoted fee');
    await page.unroute('**' + base + 'confirm/'); if (recovery === 'current') await page.unroute('**' + base);
    expect(attempts).toBe(recovery ? 2 : 1); return { command, receipt };
}
async function accept(page, fee) {
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your transcript requests' })).toContainText('pending');
    const requests = (await json(page, '/portal/api/me/', undefined, {})).transcript_requests;
    expect(requests).toHaveLength(1); expect(requests[0].id).toBe(fee); return requests[0];
}
async function artifacts(page, base, id) {
    const path = `${base}documents/${id}/`;
    const html = await page.request.get(path + 'view/', { headers: staff });
    expect(html.status()).toBe(200); expect(html.headers()['cache-control']).toContain('no-store');
    const pdf = await post(page, path + 'pdf/', {}, staff); expect(pdf.status()).toBe(200);
    const bytes = await pdf.body(); expect(bytes.subarray(0, 5).toString()).toBe('%PDF-');
    return { html: await html.body(), pdf: bytes };
}
async function minimized(page, fee) {
    const owner = await json(page, `/portal/api/service-fees/${fee}/`, undefined, {});
    expect(JSON.stringify(owner)).not.toContain(reason); expect(JSON.stringify(owner)).not.toContain(reference);
    const history = await json(page, `/portal/api/service-fees/${fee}/history/`, {}, {});
    expect(JSON.stringify(history)).not.toContain(reason); expect(JSON.stringify(history)).not.toContain(reference);
    return owner;
}

test('partial receipts and completed refunds gate official requests while later refunds retain accepted transcripts and original receipts', async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page), { office, base, fee } = s;
    await page.getByRole('button', { name: /^View unofficial record/ }).click();
    await expect(page.getByRole('dialog')).toContainText(s.ids.course_code);
    await page.getByRole('dialog').getByRole('button', { name: 'Close details', exact: true }).click();
    await review(office, 'payment', '10'); const partial = await confirm(office, base, 'lost');
    expect((await minimized(page, fee)).cleared).toBe(false);
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('$15.00');
    expect((await json(page, '/portal/api/me/', undefined, {})).transcript_requests).toEqual([]);
    await review(office, 'refund', '10', partial.command.operation_id); const beforeRefund = await confirm(office, base, 'current');
    expect(await minimized(page, fee)).toMatchObject({ cleared: false, net_minor: 0 });
    await review(office, 'payment', '25'); const paid = await confirm(office, base, 'lost');
    const request = await accept(page, fee); expect(identity(await facts(page))).toEqual(identity(s.before));
    const requestBase = `/sis/transcript-requests/${request.id}/`;
    const preparation = await json(office, requestBase + 'review/', {});
    const prepareCommand = { operation_id: preparation.operation_id, revision: preparation.revision,
        review_token: preparation.review_token, release_reviewed: true, layout_code: preparation.layout.code };
    const document = await json(office, requestBase + 'prepare/', prepareCommand, staff, 201);
    const original = await artifacts(office, requestBase, document.id);
    await review(office, 'refund', '25', paid.command.operation_id);
    await office.setViewportSize({ width: 320, height: 1000 });
    expect((await new AxeBuilder({ page: office }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(office).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    const refunded = await confirm(office, base, 'lost');
    const after = await facts(page); expect(identity(after)).toEqual(identity(s.before));
    expect(await minimized(page, fee)).toMatchObject({ applied_to: request.id, cleared: false, net_minor: 0 });
    await expect(body(office)).toContainText('Applied to the accepted request');
    expect((await json(page, '/portal/api/me/', undefined, {})).transcript_requests).toHaveLength(1);
    expect(await artifacts(office, requestBase, document.id)).toEqual(original);
    await json(office, requestBase + 'prepare/', prepareCommand, staff, 201);
    for (const receipt of [partial, beforeRefund, paid, refunded]) expect(await json(office, base + 'confirm/', receipt.command)).toEqual(receipt.receipt);
    expect(await facts(page)).toEqual(after);
    await json(office, base + 'review/', { action: 'refund', details: { payment_id: paid.command.operation_id, minor: 1, reference }, reason }, staff, 422);
    expect((await post(page, base + 'confirm/', refunded.command)).status()).toBe(403);
    expect((await post(office, base + 'confirm/', refunded.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/service-fees/${fee}/`, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(after);
    const listPath = '/portal/api/service-fees/page/';
    const timelinePath = `/portal/api/service-fees/${fee}/history/`;
    const reads = [];
    page.on('request', request => {
        if ([listPath, timelinePath].includes(new URL(request.url()).pathname)) {
            reads.push({ path: new URL(request.url()).pathname, input: payload(request) });
        }
    });
    for (const path of [listPath, timelinePath]) {
        await page.route('**' + path, route => route.fulfill({ status: 409, json: { error: 'Fictional temporary fee read.' } }), { times: 1 });
    }
    await page.reload();
    const feeLink = page.getByRole('button', { name: 'Fee decision history', exact: true });
    const retry = page.getByRole('button', { name: 'Retry fee read', exact: true });
    await retry.press('Enter');
    await feeLink.click();
    await retry.press('Enter');
    await expect(page.getByText(/^Record completed refund ·/).first()).toBeVisible();
    await expect(page.locator('#campus-service-content')).not.toContainText(reason);
    await expect(page.locator('#campus-service-content')).not.toContainText(reference);
    await page.getByRole('button', { name: 'Back to fee list', exact: true }).press('Enter');
    await expect(feeLink).toBeFocused();
    expect(reads).toEqual([
        { path: listPath, input: { after: null } }, { path: listPath, input: { after: null } },
        { path: timelinePath, input: { before: 201 } }, { path: timelinePath, input: { before: 201 } },
        { path: listPath, input: { after: null } },
    ]);
    const deniedHistory = await post(page, timelinePath, { before: 201 }, { 'X-Fictional-Outsider': '1' });
    expect(deniedHistory.status()).toBe(403);
    expect(deniedHistory.headers()['cache-control']).toContain('no-store');
    expect(await facts(page)).toEqual(after);
    await page.getByRole('button', { name: 'Request official transcript', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Payment required', exact: true })).toContainText('$25.00');
    const fees = await json(page, '/portal/api/service-fees/page/', {}, {});
    expect(fees.items).toHaveLength(2); expect(fees.items.find(row => row.fee_id !== fee).cleared).toBe(false);
    expect(identity(await facts(page))).toEqual(identity(s.before));
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('stale fee reviews and independently revoked duties require fresh work while an accepted waiver survives later refunds', async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page), { office, base, fee } = s;
    await review(office, 'waive');
    const competing = await json(office, base + 'review/', { action: 'payment', details: { minor: 500, method: 'cash', reference }, reason });
    const receipt = await json(office, base + 'confirm/', competing); const before = await facts(page);
    await button(office, 'Confirm decision').click(); await expect(button(office, 'Confirm decision')).toBeDisabled();
    expect(await facts(page)).toEqual(before);
    await button(office, 'Back to fee').click(); await expect(body(office).getByLabel('Reason', { exact: false })).toHaveValue(reason);
    await button(office, 'Review decision').click();
    await page.request.post('/fixture/fee-authority/?person=1');
    await button(office, 'Confirm decision').click(); await expect(body(office)).toContainText('Private workflow details have been cleared');
    await expect(body(office)).not.toContainText(reason); await expect(body(office)).not.toContainText(reference); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/fee-authority/?person=1&restore=1'); await feeView(office); await review(office, 'waive');
    await page.request.post('/fixture/fee-authority/');
    await button(office, 'Confirm decision').click(); await expect(body(office)).toContainText('Private workflow details have been cleared');
    expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/fee-authority/?restore=1'); await feeView(office); await review(office, 'waive');
    const waived = await confirm(office, base, 'current'); const request = await accept(page, fee);
    expect(await minimized(page, fee)).toMatchObject({ waived: true, applied_to: request.id, net_minor: 500 });
    await review(office, 'refund', '5', competing.operation_id); const refunded = await confirm(office, base, 'lost');
    const final = await facts(page); expect(identity(final)).toEqual(identity(s.before));
    expect(await minimized(page, fee)).toMatchObject({ waived: true, cleared: true, applied_to: request.id, net_minor: 0 });
    expect(await json(office, base + 'confirm/', competing)).toEqual(receipt);
    for (const older of [waived, refunded]) expect(await json(office, base + 'confirm/', older.command)).toEqual(older.receipt);
    expect(await facts(page)).toEqual(final);
    expect((await json(page, '/portal/api/me/', undefined, {})).transcript_requests).toHaveLength(1);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
