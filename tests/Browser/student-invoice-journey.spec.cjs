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
async function setup(page, extra = '') {
    const ids = await start(page, '?invoice_journey=1' + extra); await page.clock.setFixedTime(new Date('2026-08-10T17:00:00Z'));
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
async function printed(page, path, headers = staff) {
    const response = await page.request.get(path, { headers: { Accept: 'text/html', ...headers } });
    expect(response.status(), path).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    return response.text();
}
async function artifact(s, accepted) {
    const id = accepted.receipt.id, path = base + `invoices/${id}/print/`;
    const original = await printed(s.office, path);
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
        expect(await printed(p, copy.path)).toBe(copy.original);
        const { student_id, term_id, ...issued } = copy.recorded;
        expect(student_id).toBe(s.ids.student);
        expect(term_id).toBe(s.ids.term);
        expect(await json(page, `/portal/api/tuition/invoices/${copy.id}/`, undefined, {})).toEqual(issued);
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
    const excluded = dialog.locator('.card').filter({ hasText: 'Excluded from this invoice' });
    await expect(excluded).toContainText('Quoted amount');
    await expect(excluded.getByText('Invoiced amount', { exact: true }).locator('xpath=following-sibling::dd[1]'))
        .toHaveText('$0.00');
    const billed = dialog.locator('.card').filter({ hasText: '$250.00' });
    await expect(billed).toContainText('Quoted amount');
    await expect(billed.getByText('Invoiced amount', { exact: true }).locator('xpath=following-sibling::dd[1]'))
        .toHaveText('$250.00');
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
    await page.route('**' + ownerInvoicePath, async route => {
        const response = await route.fetch();
        const data = await response.json();
        expect(data.account_id).toBe(final.account_id);
        await route.fulfill({ response, json: { ...data, account_id: s.ids.student } });
    });
    await listButton.press('Enter');
    await selected.press('Enter');
    await expect(dialog.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(dialog.getByRole('button', { name: 'Open student account', exact: true })).toHaveCount(0);
    await expect(dialog.getByRole('link', { name: 'Print invoice', exact: true })).toHaveCount(0);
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
    expect(await facts(page)).toEqual(final); expect(await printed(p, zeroCopy.path)).toBe(zeroCopy.original);
    const frozen = await bill(s); await expect(button(p, 'Review current schedule repricing')).toHaveCount(0);
    await json(p, base + `bills/${s.bill}/reprice/`, { version: frozen.version, reason }, staff, 409);
    expect(await facts(page)).toEqual(final); for (const view of [page, p]) expect(await view.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('a lower current tuition estimate describes the reviewed quote even when no tuition was charged', async ({ page }) => {
    const s = await setup(page);
    const initial = await invoice(s, () => 0);
    const tuitionQuote = initial.lines.find(line => line.key === 'tuition').quoted_minor;
    const accepted = await recover(s);
    const issued = await artifact(s, accepted);
    expect(issued.recorded.total_minor).toBe(0);

    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(dialog).toBeHidden();
    const final = await facts(page);
    expect(final).toMatchObject({ credits: 0, balance_minor: null });
    const current = await bill(s);
    expect(current).toMatchObject({ adjustment_minor: tuitionQuote, pending_minor: 0 });
    const dropped = await owner(s, page);
    expect(dropped.tuition_calculation).toEqual({
        bracket: null, rated_milli: 0, variable_minor: 0, quote_minor: 0, covered_minor: tuitionQuote,
        increases_minor: 0, reductions_minor: tuitionQuote, invoiced_minor: 0,
    });
    const details = page.getByRole('dialog').locator('details').filter({ hasText: 'How tuition was calculated' });
    await details.locator('summary').press('Enter');
    await expect(page.getByRole('dialog')).toContainText('Previously reviewed tuition quotes exceed the current estimate by $300.00.');
    await expect(details).toContainText('No academic credits are registered. Tuition is zero.');
    await expect(details.getByText('Tuition discounts and exclusions', { exact: true }).locator('xpath=following-sibling::dd[1]')).toHaveText('$300.00');
    await expect(details.getByText('Tuition originally invoiced', { exact: true }).locator('xpath=following-sibling::dd[1]')).toHaveText('$0.00');
    await expect(body(s.office).getByRole('status').filter({ hasText: 'This difference compares quotes.' }))
        .toContainText('Previously reviewed tuition quotes exceed the current estimate by $300.00.');
    expect(await printed(s.office, issued.path)).toBe(issued.original);
    expect(await facts(page)).toEqual(final);
});

test('a selected tuition bill carries the current directory restriction through issue, invoice and account', async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page);
    const p = s.office, scope = body(p);
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice' });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const reads = [];
    p.on('request', request => {
        const path = new URL(request.url()).pathname;
        if (path.endsWith('/directory-privacy/')) reads.push(path);
    });
    await finance(p);
    const check = scope.getByRole('button', { name: /^Check directory privacy for / });
    const notice = scope.getByRole('region', { name: 'Student directory privacy' });
    const restricted = () => expect(notice).toContainText('FERPA directory restriction recorded');
    await expect(check).toBeVisible();
    expect(reads).toHaveLength(0);
    await check.press('Enter');
    await restricted();
    await button(p, 'Close privacy notice').press('Enter');
    await expect(check).toBeFocused();
    await button(p, 'Review term bill').click();
    await expect(button(p, 'Review and issue invoice')).toBeVisible();
    await restricted();
    await invoice(s, line => line.key === 'tuition' ? 25000 : 0);
    await restricted();
    await button(p, 'Confirm billing decision').click();
    await expect(scope.getByRole('link', { name: 'Print invoice' })).toBeVisible();
    await expect(scope.locator('.card').filter({ hasText: 'Excluded from this invoice' })).toContainText('Quoted amount');
    await restricted();
    await button(p, 'Open student account').click();
    await expect(button(p, 'Back to invoice')).toBeVisible();
    await restricted();
    await button(p, 'Back to invoice').click();
    await expect(scope.getByRole('link', { name: 'Print invoice' })).toBeVisible();
    await restricted();
    const before = await facts(page);
    await bill(s);
    await p.route('**/sis/tuition/invoices/*/', async route => {
        const response = await route.fetch();
        const data = await response.json();
        await route.fulfill({ json: { ...data, student_id: s.ids.section,
            recipient: { name: 'Unrelated fictional invoice name' } } });
    }, { times: 1 });
    await button(p, 'Student invoice').click();
    await expect(scope).toContainText('Private workflow details have been cleared');
    await expect(scope).not.toContainText('Unrelated fictional invoice name');
    await expect(scope.getByRole('link', { name: 'Print invoice' })).toHaveCount(0);
    await expect(scope).not.toContainText('FERPA directory restriction recorded');
    expect(new Set(reads)).toEqual(new Set([`/sis/students/${s.ids.student}/directory-privacy/`]));
    expect(await facts(page)).toEqual(before);
});

test('invoice issue and repricing recover by original reference after interruption and later invoice issue', async ({ page }) => {
    test.setTimeout(200000);
    const s = await setup(page);
    const p = s.office;
    const lookup = '**/tuition/bills/*/receipt/';
    const writes = [];
    await schedule(s, 350);
    await button(p, 'Confirm billing decision').click();
    await expect(button(p, 'Confirm billing decision')).toHaveCount(0);
    p.on('request', request => {
        if (request.url().endsWith('/tuition/confirm/')) writes.push(request.method());
    });
    async function recoverDecision(action, title) {
        const operation = await body(p).locator('code').last().textContent();
        const path = base + 'bills/' + s.bill + '/receipt/';
        const data = { operation_id: operation };
        expect(await json(p, path, data)).toEqual({ receipt: null });
        await p.route('**/tuition/confirm/', async route => {
            const response = await route.fetch();
            expect(response.status()).toBe(200);
            await route.abort('failed');
        }, { times: 1 });
        await button(p, 'Confirm billing decision').press('Enter');
        const check = button(p, 'Check saved billing decision');
        await p.route(lookup, route => route.abort('failed'), { times: 1 });
        await check.press('Enter');
        await expect(body(p).getByText(/billing decision could not be confirmed/)).toBeFocused();
        const read = p.waitForResponse(lookup);
        await check.press('Enter');
        const response = await read;
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        expect(payload(response.request())).toEqual(data);
        const { receipt } = await response.json();
        expect(receipt).toMatchObject({ operation_id: operation, bill_id: s.bill, action,
            student_id: s.ids.student, term_id: s.ids.term });
        for (const key of ['reason', 'recipient', 'lines', 'actor', 'definition']) expect(receipt).not.toHaveProperty(key);
        await expect(body(p).getByRole('heading', { name: title })).toBeFocused();
        await expect(body(p)).not.toContainText(reason);
        return receipt;
    }
    await reprice(s);
    const pricing = await recoverDecision('reprice', 'Term repricing confirmed');
    await invoice(s, line => line.key === 'tuition' ? 25000 : 0);
    const issued = await recoverDecision('invoice', 'Invoice issue confirmed');
    expect(issued.total_minor).toBe(25000);
    await button(p, 'Student invoice').click();
    await expect(body(p).getByRole('link', { name: 'Print invoice' })).toHaveAttribute('href',
        base + 'invoices/' + issued.invoice_id + '/print/');
    await button(p, 'Back to billing receipt').click();
    await expect(body(p)).toContainText(issued.reference);
    const before = await facts(page);
    expect(before.balance_minor).toBe(25000);
    async function reopen(receipt) {
        await bill(s);
        await body(p).locator('summary').filter({ hasText: 'Find billing decision receipt' }).press('Enter');
        const input = body(p).getByRole('textbox', { name: 'Billing decision reference' });
        await input.fill(receipt.operation_id.toLowerCase());
        const read = p.waitForResponse(lookup);
        await input.press('Enter');
        return read;
    }
    expect(await (await reopen(pricing)).json()).toEqual({ receipt: pricing });
    await expect(body(p)).toContainText(pricing.schedule_event_id);
    const compare = button(p, 'Compare tuition then and now');
    await p.route(lookup, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await compare.press('Enter');
    await expect(body(p).getByRole('alert')).toBeFocused();
    await expect(body(p).getByRole('heading', { name: 'Term repricing confirmed' })).toBeVisible();
    const comparisonRead = p.waitForResponse(lookup);
    await compare.press('Enter');
    const comparison = await comparisonRead;
    expect(payload(comparison.request())).toEqual({ operation_id: pricing.operation_id, compare: true });
    expect(comparison.headers()['cache-control']).toContain('no-store');
    const { receipt: compared } = await comparison.json();
    expect(compared).toMatchObject(pricing);
    expect(compared.comparison).toMatchObject({
        currency: 'USD',
        recorded: { credits_milli: 3000, quote_minor: 35000, covered_minor: 0, invoiced_minor: 0 },
        current: { credits_milli: 3000, quote_minor: 35000, covered_minor: 35000, invoiced_minor: 25000 },
    });
    await expect(body(p).getByRole('heading', { name: 'Tuition when this decision was recorded' })).toBeVisible();
    await expect(body(p).getByRole('heading', { name: 'Current tuition on this bill' })).toBeVisible();
    const path = base + 'bills/' + s.bill + '/receipt/';
    await json(page, path, { operation_id: issued.operation_id }, {}, 403);
    await json(p, path, { operation_id: issued.operation_id }, { ...staff, 'X-CSRF-Token': '' }, 403);
    await page.request.post('/fixture/account-authority/?ledger=1');
    expect(await (await reopen(issued)).json()).toEqual({ receipt: issued });
    expect((await reopen(pricing)).status()).toBe(403);
    await expect(body(p)).toContainText('Private workflow details have been cleared');
    await expect(body(p)).not.toContainText(pricing.schedule_event_id);
    expect(writes).toHaveLength(2);
    expect(await facts(page)).toEqual(before);
});

test('the retained credit bracket explains half-up tuition and separates reviewed quotes from discounted charges', async ({ page }) => {
    test.setTimeout(150000);
    const s = await setup(page);
    const initial = await bill(s);
    const credits = initial.credits_milli;
    expect(credits).toBeGreaterThan(500);
    const current = await json(s.office, base + `schedules/${s.ids.tuition_schedule}/`);
    const reviewed = await json(s.office, base + 'schedule/review/', {
        id: current.id, version: current.version, name: 'Fictional credit brackets', currency: 'USD',
        income: current.definition.income.id, reason,
        brackets: [
            { from_milli: 0, through_milli: credits, flat_minor: 10000, rate_minor: 10001, rate_from_milli: credits - 500 },
            { from_milli: credits + 1, through_milli: 999999, flat_minor: 18000, rate_minor: 0, rate_from_milli: credits, cap_minor: 17000 },
        ],
    });
    await json(s.office, base + 'confirm/', { review_token: reviewed.review_token });
    expect((await owner(s, page)).tuition_calculation.quote_minor).toBe(30000);
    await reprice(s);
    await recover(s, base + `bills/${s.bill}/`, true);
    const details = root => root.locator('details').filter({ hasText: 'How tuition was calculated' });
    const amount = (root, label) => details(root).getByText(label, { exact: true }).locator('xpath=following-sibling::dd[1]');
    const term = page.getByRole('dialog');
    const estimate = await owner(s, page);
    expect(estimate.tuition_calculation).toEqual({
        bracket: reviewed.definition.brackets[0], rated_milli: 500, variable_minor: 5001, quote_minor: 15001, covered_minor: 0, increases_minor: 0, reductions_minor: 0, invoiced_minor: 0,
    });
    for (const root of [term, body(s.office)]) {
        await details(root).locator('summary').press('Enter');
        await expect(amount(root, 'Credits charged at the additional rate')).toHaveText('0.5');
        await expect(amount(root, 'Additional tuition')).toHaveText('$50.01');
        await expect(amount(root, 'Tuition still pending')).toHaveText('$150.01');
    }
    await invoice(s, line => line.key === 'tuition' ? 12000 : 0);
    await recover(s);
    await register(s, page, true);
    const before = await facts(page);
    expect(before.balance_minor).toBe(12000);
    await page.setViewportSize({ width: 320, height: 850 });
    const updated = await owner(s, page);
    expect(updated.credits_milli).toBeGreaterThan(credits);
    expect(updated.tuition_calculation).toMatchObject({ quote_minor: 17000, covered_minor: 15001, rated_milli: 0 });
    await details(term).locator('summary').press('Enter');
    await expect(amount(term, 'Tuition before the cap')).toHaveText('$180.00');
    await expect(amount(term, 'Tuition cap')).toHaveText('$170.00');
    await expect(amount(term, 'Current tuition estimate')).toHaveText('$170.00');
    await expect(amount(term, 'Tuition quotes already reviewed on invoices')).toHaveText('$150.01');
    await expect(amount(term, 'Tuition still pending')).toHaveText('$19.99');
    await expect(amount(term, 'Tuition discounts and exclusions')).toHaveText('$30.01');
    await expect(amount(term, 'Tuition originally invoiced')).toHaveText('$120.00');
    await bill(s);
    await details(body(s.office)).locator('summary').press('Enter');
    await expect(amount(body(s.office), 'Tuition originally invoiced')).toHaveText('$120.00');
    await expect(details(term)).toContainText('Reviewed quotes include discounted and excluded lines.');
    expect(await details(term).evaluate(element => element.scrollWidth <= element.clientWidth)).toBeTruthy();
    expect(await facts(page)).toEqual(before);
    await invoice(s, line => line.key === 'tuition' ? line.quoted_minor : 0);
    const cappedInvoice = await recover(s);
    const record = await artifact(s, cappedInvoice);
    const proof = { uncapped_minor: 18000, cap_minor: 17000, quote_minor: 17000, covered_minor: 15001 };
    expect(record.recorded.lines.find(line => line.key === 'tuition')).toMatchObject({
        quoted_minor: 1999, minor: 1999, tuition_cap: proof,
    });
    const privateInvoice = await json(page, '/portal/api/tuition/invoices/' + record.id + '/', undefined, {});
    expect(privateInvoice.lines.find(line => line.key === 'tuition').tuition_cap).toEqual(proof);
    expect(await printed(page, '/portal/api/tuition/invoices/' + record.id + '/print/', {})).toBe(record.original);
    expect(record.original).toContain('Total tuition quote at issue');
    await owner(s, page);
    await page.getByRole('dialog').locator(`[data-owner-billing-row="${record.id}"]`).click();
    await expect(page.getByRole('dialog')).toContainText('Total tuition quote at issue');
    await expect(page.getByRole('dialog')).toContainText('$170.00');
});

test('a registration fee keeps the recorded credits and rate after discount, retry and drop', async ({ page }) => {
    const s = await setup(page, '&credit_fee=1');
    const basis = { credits_milli: 3000, rate_minor: 500, base_minor: 1500 };
    const fee = data => data.lines.find(line => line.key.startsWith('credit:'));
    const check = async root => {
        const details = root.locator('dl').filter({ hasText: 'Credits for this registration' });
        await expect(details.locator('dd')).toHaveText(['3', '$5.00', '$15.00']);
    };
    expect(fee(await bill(s)).credit_fee).toEqual(basis);
    await check(body(s.office));
    const pending = fee(await owner(s, page));
    expect(pending).toMatchObject({ credit_fee: basis, minor: 1500, quoted_minor: 1500 });
    expect(pending).not.toHaveProperty('price');
    const dialog = page.getByRole('dialog');
    await check(dialog);
    await invoice(s, line => line.key === pending.key ? 1000 : 0);
    const issued = await artifact(s, await recover(s));
    await check(body(s.office));
    expect(fee(issued.recorded)).toMatchObject({ credit_fee: basis, minor: 1000, quoted_minor: 1500 });
    await owner(s, page, 1000);
    await check(dialog);
    await expect(dialog).toContainText('$10.00');
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await dialog.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    await expect(dialog).toBeHidden();
    expect(await facts(page)).toMatchObject({ credits: 0, balance_minor: 0 });
    await register(s, page, true);
    const next = fee(await owner(s, page, 1000));
    expect(next.key).not.toBe(pending.key);
    expect(next.credit_fee).toEqual(basis);
    await check(dialog);
    expect(await printed(s.office, issued.path)).toBe(issued.original);
    expect(await json(s.office, base + 'invoices/' + issued.id + '/')).toEqual(issued.recorded);
});
