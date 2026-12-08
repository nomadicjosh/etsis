const { test, expect } = require('@playwright/test');
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' }, base = '/sis/tuition/';
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional confidential reviewed billing evidence.';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const identity = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id, credit: f.credit_id });
test.use({ timezoneId: 'UTC' });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function register(s, page, next = false) {
    await page.goto('/portal/student/registration/');
    await page.locator('.campus-course-card').filter({ hasText: next ? s.ids.next_course_code : s.ids.course_code })
        .getByRole('button', { name: 'Review & register', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true }).click(); await expect(page.getByRole('dialog')).toBeHidden();
}
async function setup(page) {
    const ids = await start(page, '?invoice_journey=1'); await page.clock.setFixedTime(new Date('2026-08-10T17:00:00Z'));
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff);
    const s = { ids, office }; await register(s, page); s.before = await facts(page);
    expect(s.before).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: null });
    return s;
}
async function finance(page) {
    await page.goto('/admin/workspace/accounts/'); await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click();
}
async function bill(s) {
    const p = s.office; await finance(p); await button(p, 'All term bills and invoices').click();
    const reply = p.waitForResponse(r => /\/sis\/tuition\/bills\/[^/]+\/$/.test(new URL(r.url()).pathname));
    await button(p, 'Review term bill').click(); const current = await (await reply).json(); s.bill = current.id; return current;
}
async function invoice(s, amount) {
    const p = s.office, current = await bill(s); await button(p, 'Review and issue invoice').click();
    const fields = body(p).getByLabel('Amount to invoice', { exact: false }); await expect(fields).toHaveCount(current.lines.length);
    for (const [i, line] of current.lines.entries()) await fields.nth(i).fill((amount(line) / 100).toFixed(2));
    await body(p).getByLabel('Invoice due date', { exact: false }).fill('2026-08-31');
    await body(p).getByLabel('Reason for this billing decision', { exact: false }).fill(reason);
    await button(p, 'Review billing decision').click(); await expect(button(p, 'Confirm billing decision')).toBeVisible(); return current;
}
async function recover(s, path, failedRead = false) {
    const p = s.office; let command, receipt, attempts = 0, interrupt = false;
    if (failedRead) await p.route('**' + path, async route => {
        if (interrupt) { interrupt = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current billing read.' } }); }
        await route.continue();
    });
    await p.route('**' + base + 'confirm/', async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            command = data; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            if (!failedRead) return route.abort('failed'); interrupt = true; return route.fulfill({ response });
        }
        expect(data).toEqual(command); await route.continue();
    });
    await button(p, 'Confirm billing decision').click(); const retry = button(p, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(body(p).getByLabel('Reason for this billing decision', { exact: false })).toBeDisabled();
    await expect(button(p, 'Refresh billing details')).toBeDisabled(); await p.keyboard.press('Escape'); await expect(p.locator('#record-drawer')).toBeVisible();
    await retry.focus(); await p.keyboard.press('Enter'); await expect(retry).toHaveCount(0); expect(attempts).toBe(2);
    await p.unroute('**' + base + 'confirm/'); if (failedRead) await p.unroute('**' + path); return { command, receipt };
}
async function artifact(s, accepted) {
    const id = accepted.receipt.id, path = base + `invoices/${id}/print/`;
    const original = await (await s.office.request.get(path)).text();
    const recorded = await json(s.office, base + `invoices/${id}/`); return { id, path, original, recorded };
}
async function owner(s, page, total = null) {
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    const dialog = page.locator('#campus-dialog'); await expect(dialog).toContainText('pending estimates');
    const current = await json(page, `/portal/api/tuition/bills/${s.bill}/`, undefined, {});
    expect(JSON.stringify(current)).not.toMatch(/confidential|snapshot|review_token/);
    if (total !== null) {
        await dialog.getByRole('button', { name: 'Student invoice', exact: true }).first().click();
        await expect(dialog.getByRole('link', { name: 'Print invoice', exact: true })).toBeVisible();
        expect(current.invoices.some(i => i.total_minor === total)).toBe(true);
    }
    return current;
}
async function schedule(s, flat) {
    const p = s.office; await finance(p); await button(p, 'Tuition schedules').click(); await button(p, 'Edit published schedule').click();
    await body(p).getByLabel('Flat amount', { exact: false }).fill(String(flat));
    await body(p).getByLabel('Reason for this billing decision', { exact: false }).fill(reason);
    await button(p, 'Review billing decision').click(); await expect(button(p, 'Confirm billing decision')).toBeVisible();
}
async function reprice(s) {
    const p = s.office; await bill(s); await button(p, 'Review current schedule repricing').click();
    await body(p).getByLabel('Reason for this billing decision', { exact: false }).fill(reason);
    await button(p, 'Review billing decision').click(); await expect(button(p, 'Confirm billing decision')).toBeVisible();
}
test('discounts and excluded invoice charges stay settled through later registration, payment, a discounted incremental invoice and early drop', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page), p = s.office; await bill(s); await owner(s, page);
    await invoice(s, l => l.key === 'tuition' ? 25000 : 0);
    const first = await recover(s, base + 'invoices/*/', true), original = await artifact(s, first);
    expect(original.recorded.lines.map(l => l.minor).sort((a, b) => a - b)).toEqual([0, 25000]);
    const issued = await facts(page); expect(issued.balance_minor).toBe(25000); expect(identity(issued)).toEqual(identity(s.before));
    expect((await owner(s, page, 25000)).pending_minor).toBe(0); await register(s, page, true);
    const added = await facts(page); expect(added).toMatchObject({ credits: 2, balance_minor: 25000, financial_digest: issued.financial_digest });
    const pending = await invoice(s, () => 6000); expect(pending.lines).toHaveLength(1); expect(pending.pending_minor).toBe(10001);
    const account = `/sis/accounts/${issued.account_id}/`, current = await json(p, account);
    const paymentReview = await json(p, account + 'entries/review/', { type: 'payment', amount_minor: 1000, currency: 'USD', position: current.position, reason });
    const payment = { review_token: paymentReview.review_token }; await json(p, account + 'entries/commit/', payment);
    const paid = await facts(page); await button(p, 'Confirm billing decision').click(); await expect(button(p, 'Confirm billing decision')).toBeDisabled(); expect(await facts(page)).toEqual(paid);
    await button(p, 'Refresh billing details').click(); await expect(button(p, 'Review billing decision')).toBeEnabled();
    await expect(body(p).getByLabel('Amount to invoice', { exact: false })).toHaveValue('60.00');
    await expect(body(p).getByLabel('Reason for this billing decision', { exact: false })).toHaveValue(reason);
    await button(p, 'Review billing decision').click(); await expect(button(p, 'Confirm billing decision')).toBeVisible(); await page.request.post('/fixture/account-authority/');
    await button(p, 'Confirm billing decision').click(); await expect(body(p)).toContainText('Private workflow details have been cleared'); expect(await facts(page)).toEqual(paid);
    await page.request.post('/fixture/account-authority/?restore=1'); await invoice(s, () => 6000);
    const second = await recover(s), laterInvoice = await artifact(s, second); expect((await facts(page)).balance_minor).toBe(30000);
    expect((await owner(s, page, 6000)).pending_minor).toBe(0);
    await page.goto('/portal/student/registration/'); await page.getByRole('row').filter({ hasText: s.ids.next_course_code }).getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click(); await expect(page.getByRole('dialog')).toBeHidden();
    const final = await facts(page); expect(final).toMatchObject({ credits: 1, balance_minor: 24000 }); expect(identity(final)).toEqual(identity(s.before));
    for (const accepted of [first, second]) expect(await json(p, base + 'confirm/', accepted.command)).toEqual(accepted.receipt);
    await json(p, account + 'entries/commit/', payment); expect(await facts(page)).toEqual(final);
    for (const copy of [original, laterInvoice]) {
        expect(await (await p.request.get(copy.path)).text()).toBe(copy.original);
        expect(await json(page, `/portal/api/tuition/invoices/${copy.id}/`, undefined, {})).toEqual(copy.recorded);
    }
    // The original invoice remains readable on its exact billing route after the later issued charge and drop.
    const ownerBillPath = `/portal/api/tuition/bills/${s.bill}/`;
    const ownerInvoicePath = `/portal/api/tuition/invoices/${original.id}/`;
    const reads = [];
    const listen = request => {
        const url = new URL(request.url());
        if ([ownerBillPath, ownerInvoicePath].includes(url.pathname)) reads.push(url.pathname + url.search);
    };
    page.on('request', listen);
    for (const path of [ownerBillPath, ownerInvoicePath]) await page.route('**' + path,
        route => route.fulfill({ status: 409, json: { error: 'Fictional downstream billing error' } }), { times: 1 });
    await page.goto('/portal/student/accounts/');
    const listButton = page.getByRole('button', { name: 'Review term bill', exact: true });
    await listButton.click();
    const dialog = page.locator('#campus-dialog');
    const retry = dialog.getByRole('button', { name: 'Retry billing read', exact: true });
    await expect(dialog.getByRole('alert')).toContainText('could not be read');
    await retry.press('Enter');
    const selected = dialog.locator('.card').filter({ hasText: original.recorded.reference })
        .getByRole('button', { name: 'Student invoice', exact: true });
    await selected.click();
    await expect(dialog.getByRole('link', { name: 'Print invoice' })).toHaveCount(0);
    await retry.press('Enter');
    await expect(dialog.getByRole('link', { name: 'Print invoice' })).toHaveAttribute('href', ownerInvoicePath + 'print/');
    await expect(dialog).toContainText('$250.00');
    await expect(dialog).not.toContainText(reason);
    await dialog.getByRole('button', { name: 'Back to term bill', exact: true }).press('Enter');
    await expect(selected).toBeFocused();
    await dialog.getByRole('button', { name: 'Back', exact: true }).press('Enter');
    await expect(listButton).toBeFocused();
    page.off('request', listen);
    expect(reads).toEqual([ownerBillPath, ownerBillPath, ownerInvoicePath, ownerInvoicePath, ownerBillPath]);
    expect(await facts(page)).toEqual(final);
    expect((await post(page, base + 'confirm/', first.command)).status()).toBe(403);
    expect((await post(p, base + 'confirm/', second.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/tuition/invoices/${original.id}/`, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(final);
});
test('explicit unissued repricing requires current publication and independent ledger authority, while a zero invoice stays settled before a later positive invoice', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page), p = s.office;
    await schedule(s, 350); const publication = await recover(s); expect((await bill(s)).pending_minor).toBe(40001); await reprice(s);
    const current = await json(p, base + `schedules/${s.ids.tuition_schedule}/`);
    const changed = await json(p, base + 'schedule/review/', { id: current.id, version: current.version, name: 'Fictional later tuition publication', currency: 'USD', income: current.definition.income.id,
        brackets: [{ from_milli: 0, through_milli: 999999, flat_minor: 38000, rate_minor: 0, rate_from_milli: 0 }], reason });
    await json(p, base + 'confirm/', { review_token: changed.review_token }); const unchanged = await facts(page);
    await button(p, 'Confirm billing decision').click(); await expect(button(p, 'Confirm billing decision')).toBeDisabled(); expect(await facts(page)).toEqual(unchanged);
    await button(p, 'Refresh billing details').click(); await expect(button(p, 'Review billing decision')).toBeEnabled();
    await expect(body(p).getByLabel('Reason for this billing decision', { exact: false })).toHaveValue(reason);
    await button(p, 'Review billing decision').click(); await expect(button(p, 'Confirm billing decision')).toBeVisible(); await page.request.post('/fixture/account-authority/?ledger=1');
    await button(p, 'Confirm billing decision').click(); await expect(body(p)).toContainText('Private workflow details have been cleared'); expect(await facts(page)).toEqual(unchanged);
    await page.request.post('/fixture/account-authority/?ledger=1&restore=1'); await reprice(s);
    const repriced = await recover(s, base + `bills/${s.bill}/`, true); await expect(body(p)).toContainText('Fictional later tuition publication');
    expect((await facts(page)).balance_minor).toBeNull(); expect((await bill(s)).pending_minor).toBe(48001);
    await invoice(s, () => 0); const zero = await recover(s), zeroCopy = await artifact(s, zero);
    expect(zeroCopy.recorded.total_minor).toBe(0); expect((await facts(page)).balance_minor).toBeNull(); expect((await owner(s, page, 0)).pending_minor).toBe(0);
    await register(s, page, true); const next = await invoice(s, () => 8000); expect(next.lines).toHaveLength(1); expect(next.pending_minor).toBe(10001);
    const positive = await recover(s, base + 'invoices/*/', true); expect((await facts(page)).balance_minor).toBe(8000);
    const final = await facts(page); expect(identity(final)).toEqual(identity(s.before)); expect(final.credits).toBe(2);
    for (const accepted of [publication, repriced, zero, positive]) expect(await json(p, base + 'confirm/', accepted.command)).toEqual(accepted.receipt);
    expect(await facts(page)).toEqual(final); expect(await (await p.request.get(zeroCopy.path)).text()).toBe(zeroCopy.original);
    const frozen = await bill(s); await expect(button(p, 'Review current schedule repricing')).toHaveCount(0);
    await json(p, base + `bills/${s.bill}/reprice/`, { version: frozen.version, reason }, staff, 409);
    expect(await facts(page)).toEqual(final); for (const view of [page, p]) expect(await view.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
