const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { chooseAction, recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' }, reason = 'Fictional reviewed private receipt evidence.';
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const identity = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id, credit: f.credit_id, credits: f.credits });
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
test('an owner can trace each part of an actual split refund to its original statement payment', async ({ page }) => {
    await start(page, '?payment_receipts=1');
    await register(page);
    const registered = await facts(page);
    const account = `/sis/accounts/${registered.account_id}/`;
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await office.goto('/admin/');
    const payments = [];
    for (const minor of [5500, 6500]) {
        const current = await json(office, account, undefined, staff);
        const payment = await json(office, account + 'entries/review/', { position: current.position, currency: 'USD',
            type: 'payment', amount_minor: minor, payment_method: 'cash', reason }, staff);
        payments.push((await json(office, account + 'entries/commit/', { review_token: payment.review_token }, staff)).operation_id);
    }
    const refund = account + `entries/${payments[0]}/refund/`;
    await office.goto('/admin/workspace/accounts/');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    const paymentRow = body(office).locator(`code[title="${payments[0]}"]`).locator('xpath=ancestor::tr[1]');
    await chooseAction(paymentRow, 'Refund payment');
    await body(office).getByLabel('Amount to refund (USD)', { exact: false }).fill('15');
    await button(office, 'Add payment ' + payments[1].slice(-8) + ' · $65.00 available').click();
    for (const [index, amount] of ['5', '10'].entries()) {
        await body(office).getByLabel(`Allocation for payment ${payments[index].slice(-8)} (USD)`, { exact: true }).fill(amount);
    }
    await body(office).getByLabel('Reason for payment refund', { exact: false }).fill(reason);
    const beforeRefund = await facts(page);
    const reviewPath = '**' + refund + 'review/';
    await office.route(reviewPath, async route => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        const review = await response.json();
        review.refund_allocations = review.refund_allocations.map((item, index) => ({
            ...item, amount_minor: item.amount_minor + (index === 0 ? 1 : -1),
        }));
        await route.fulfill({ response, json: review });
    }, { times: 1 });
    await button(office, 'Review payment refund').click();
    await expect(body(office)).toContainText('account decision could not be verified');
    await expect(button(office, 'Confirm payment refund')).toHaveCount(0);
    expect(await facts(page)).toEqual(beforeRefund);
    await button(office, 'Review payment refund').click();
    await button(office, 'Confirm payment refund').click();
    await expect(body(office)).toContainText('Account statement');
    const afterSplit = await json(office, account, undefined, staff);
    const secondRefund = await json(office, refund + 'review/', { position: afterSplit.position, currency: 'USD',
        amount_minor: 300, reason }, staff);
    await json(office, refund + 'commit/', { review_token: secondRefund.review_token }, staff);
    const recorded = await facts(page);
    expect(recorded.balance_minor).toBe(-199);
    expect(identity(recorded)).toEqual(identity(registered));
    const path = `/portal/api/accounts/${registered.account_id}/`;
    let reads = 0;
    page.on('request', request => { if (new URL(request.url()).pathname === path) reads++; });
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'View statement', exact: true }).press('Enter');
    const dialog = page.locator('#campus-dialog');
    const statement = dialog.getByRole('table', { name: 'Your student account entries', exact: true });
    await expect(statement).toBeVisible();
    for (const [i, payment, share, total] of [[0, '$55.00', '$5.00', '$8.00'], [1, '$65.00', '$10.00', '$10.00']]) {
        const allocation = statement.getByRole('button', { name: `For payment ${payments[i].slice(-8)} · ${share}`, exact: true });
        await allocation.press('Enter');
        await expect(dialog.getByRole('heading', { name: 'Payment linked to this refund' })).toBeFocused();
        await expect(statement).toBeHidden();
        const detail = dialog.getByRole('region', { name: 'Payment linked to this refund', exact: true });
        const fact = label => detail.getByText(label, { exact: true }).locator('..').locator('dd');
        await expect(fact('Original payment amount')).toHaveText(payment);
        await expect(fact('Total refund amount')).toHaveText('$15.00');
        await expect(fact('Part of the refund linked to this payment')).toHaveText(share);
        await expect(fact('Current refunds linked to this receipt')).toHaveText(total);
        await expect(dialog).not.toContainText(reason);
        if (i === 1) {
            await page.setViewportSize({ width: 320, height: 900 });
            const scan = await new AxeBuilder({ page }).include('#campus-dialog')
                .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
            expect(scan.violations).toEqual([]);
            expect(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
        }
        await dialog.getByRole('button', { name: 'Back to account statement', exact: true }).press('Enter');
        await expect(allocation).toBeFocused();
    }
    expect(reads).toBe(1);
    const denied = await page.request.get(path, { headers: { 'X-Fictional-Outsider': '1' } });
    expect(denied.status()).toBe(404);
    expect(denied.headers()['cache-control']).toContain('no-store');
    expect(await facts(page)).toEqual(recorded);
});
async function worker(page, kind = 'capture', accepted = false) {
    const response = await page.request.post(`/fixture/payment-workers/?kind=${kind}${accepted ? '&mail=accepted' : ''}`);
    expect(response.status()).toBe(200); return response.json();
}
async function setup(page) {
    const ids = await start(page, '?payment_receipts=1'); await register(page); const before = await facts(page);
    expect(before).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10001 });
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
    await page.getByLabel('Payment amount', { exact: true }).fill('30'); await page.getByLabel('Email a receipt to the student', { exact: true }).check();
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    await page.route('https://checkout.stripe.com/**', route => route.fulfill({ contentType: 'text/html', body: '<h1>Fictional hosted provider</h1>' }));
    await page.getByRole('button', { name: 'Continue to secure checkout', exact: true }).click(); await expect(page).toHaveURL('https://checkout.stripe.com/c/pay/fictional');
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Payment activity', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('Checkout open');
    await page.getByRole('button', { name: 'Request verification', exact: true }).click(); await expect(page.locator('#campus-dialog-body')).toContainText('Verification is queued');
    expect((await worker(page)).done).toBe(1); const paid = await facts(page); expect(paid.balance_minor).toBe(7001); expect(identity(paid)).toEqual(identity(before));
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff);
    const s = { before, paid, office, student: ids.student, path: `/sis/payment-activity/account/${paid.account_id}/`, ownerPath: `/portal/api/payment-activity/account/${paid.account_id}/` };
    const initial = await json(office, s.path, undefined, staff); expect(initial.items).toHaveLength(1); expect(initial.items[0].state).toBe('paid');
    expect(initial.items[0].receipts).toHaveLength(1); expect(initial.items[0].receipts[0]).toMatchObject({ role: 'student', status: 'queued' });
    s.receipt = initial.items[0].receipts[0]; s.payment = initial.items[0].id;
    const uncertain = await worker(page, 'mail'); expect(uncertain.review).toBe(1); expect(uncertain.mail_hashes).toHaveLength(1); s.hash = uncertain.mail_hashes[0];
    expect((await worker(page, 'mail')).examined).toBe(0); await activity(s); return s;
}
async function activity(s) {
    const p = s.office; await p.goto('/admin/workspace/accounts/'); await p.locator('.record-link').first().click(); await recordAction(p, 'Payment activity');
    await expect(button(p, 'Refresh payment activity')).toBeVisible();
}
test('staff payment activity refresh verifies current directory privacy for the account again', async ({ page }) => {
    const s = await setup(page);
    const p = s.office, privacy = body(p).getByRole('region', { name: 'Student directory privacy' });
    const choicePath = '/portal/api/directory-privacy/';
    async function recordChoice(action) {
        const choice = await json(page, choicePath);
        const fields = ['person_id', 'student_id', 'operation_id', 'identity_version', 'version', 'legacy_revision'];
        const command = Object.fromEntries(fields.map(key => [key, choice[key]]));
        await json(page, choicePath, { ...command, action, confirmed: true });
    }
    await recordChoice('requested');
    await button(p, 'Refresh payment activity').click();
    await expect(privacy).toContainText('FERPA directory restriction recorded');

    await recordChoice('rescinded');
    const beforeRefresh = await facts(page);
    expect(beforeRefresh.events).toBe(s.paid.events + 2);
    expect(beforeRefresh.financial_digest).toBe(s.paid.financial_digest);
    expect(identity(beforeRefresh)).toEqual(identity(s.paid));
    let resume;
    const paused = new Promise(resolve => { resume = resolve; });
    await p.route('**' + s.path, async route => {
        await paused;
        await route.abort('failed');
    }, { times: 1 });
    await button(p, 'Refresh payment activity').click();
    try {
        await expect(privacy).toHaveCount(0);
    } finally {
        resume();
    }
    const retry = button(p, 'Retry payment activity read');
    await expect(retry).toBeVisible();
    await expect(privacy).toHaveCount(0);
    await retry.click();
    await expect(privacy).toContainText('No current FERPA directory restriction is recorded');
    await expect(button(p, 'Review receipt resend')).toBeVisible();
    expect(await facts(page)).toEqual(beforeRefresh);
});
async function review(s) {
    await activity(s); await button(s.office, 'Review receipt resend').click();
    await body(s.office).getByLabel('Reason for resending this receipt', { exact: true }).fill(reason);
    await button(s.office, 'Review receipt resend').click(); await expect(button(s.office, 'Confirm receipt resend')).toBeVisible();
}
async function recover(s, failedRead = false) {
    const p = s.office; let command, attempts = 0, interrupt = false;
    if (failedRead) await p.route('**' + s.path, route => { if (interrupt) { interrupt = false; return route.abort('failed'); } return route.continue(); });
    await p.route('**/sis/payment-receipts/confirm/', async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            command = data; const response = await route.fetch(); expect(response.status()).toBe(200);
            if (!failedRead) return route.abort('failed'); interrupt = true; return route.fulfill({ response });
        }
        expect(data).toEqual(command); await route.continue();
    });
    await button(p, 'Confirm receipt resend').click(); const retry = button(p, failedRead ? 'Retry current payment activity' : 'Check receipt resend status'); await expect(retry).toBeEnabled();
    await expect(body(p).getByLabel('Reason for resending this receipt', { exact: true })).toBeDisabled(); await expect(button(p, 'Refresh receipt details')).toBeDisabled();
    await pageEscape(p); await retry.focus(); await p.keyboard.press('Enter'); await expect(retry).toHaveCount(0); expect(attempts).toBe(1);
    await p.unroute('**/sis/payment-receipts/confirm/'); if (failedRead) await p.unroute('**' + s.path); return command;
}
async function pageEscape(p) { await p.keyboard.press('Escape'); await expect(p.locator('#record-drawer')).toBeVisible(); }
async function privateOwner(s, page, status) {
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Payment activity', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText(status);
    await expect(page.getByRole('button', { name: 'Review receipt resend', exact: true })).toHaveCount(0);
    const r = await json(page, s.ownerPath); expect(JSON.stringify(r)).not.toMatch(/sk_test_|whsec_|cs_test_|pi_test_|withdrawal\.|example.invalid|reason/);
    expect((await post(page, '/sis/payment-receipts/confirm/', { review_token: 'fictional-owner-denied' })).status()).toBe(403);
    expect((await page.request.get(s.ownerPath, { headers: { 'X-Fictional-Outsider': '1' } })).status()).toBe(404);
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]);
}
test('genuine owner checkout and recorded payment retain one original receipt through uncertain mail, reviewed resends, later account activity and exact retries', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page); await privateOwner(s, page, 'Delivery outcome needs review');
    await review(s); const first = await recover(s); await expect(body(s.office)).toContainText('Queued for email');
    expect(await facts(page)).toEqual(s.paid); const sent = await worker(page, 'mail', true); expect(sent.sent).toBe(1); expect(sent.mail_hashes).toEqual([s.hash, s.hash]);
    expect(await json(s.office, '/sis/payment-receipts/confirm/', first, staff)).toMatchObject({ status: 'sent' });
    await privateOwner(s, page, 'Accepted by mail transport');
    const account = `/sis/accounts/${s.paid.account_id}/`, current = await json(s.office, account, undefined, staff);
    const r = await json(s.office, account + 'entries/review/', { position: current.position, currency: 'USD', type: 'charge', amount_minor: 500, reason: 'Fictional later legitimate charge.' }, staff);
    await json(s.office, account + 'entries/commit/', { review_token: r.review_token }, staff); const later = await facts(page); expect(later.balance_minor).toBe(7501); expect(identity(later)).toEqual(identity(s.before));
    const ownerDialog = page.locator('#campus-dialog');
    await page.route(`**/portal/api/accounts/${s.paid.account_id}/`, route => route.abort('failed'), { times: 1 });
    const statement = ownerDialog.getByRole('button', { name: 'View account statement', exact: true });
    await statement.press('Enter');
    await expect(ownerDialog.getByRole('alert')).toBeFocused();
    const read = page.waitForResponse(response => new URL(response.url()).pathname === `/portal/api/accounts/${s.paid.account_id}/`);
    await ownerDialog.getByRole('button', { name: 'Retry account statement', exact: true }).press('Enter');
    expect((await (await read).json()).id).toBe(s.paid.account_id);
    await expect(ownerDialog).toContainText('$75.01');
    await ownerDialog.getByRole('button', { name: 'Back to payment activity', exact: true }).press('Enter');
    await expect(statement).toBeFocused();
    await expect(ownerDialog).toContainText('Accepted by mail transport');
    const posting = ownerDialog.getByRole('button', { name: 'View posted payment in statement', exact: true });
    await posting.press('Enter');
    const focusedPayment = ownerDialog.locator('[data-statement-payment]');
    await expect(focusedPayment).toBeFocused();
    await expect(focusedPayment.locator('xpath=ancestor::tr')).toContainText('$30.00');
    await ownerDialog.getByRole('button', { name: 'Back to payment activity', exact: true }).press('Enter');
    await expect(posting).toBeFocused();
    expect(await facts(page)).toEqual(later);
    await review(s); const second = await recover(s, true); const delivered = await worker(page, 'mail', true); expect(delivered.mail_hashes).toEqual([s.hash, s.hash, s.hash]);
    await json(s.office, '/sis/payment-receipts/status/', first, staff, 409);
    await json(s.office, '/sis/payment-receipts/confirm/', first, staff, 409); expect(await facts(page)).toEqual(later);
    await page.request.post('/fixture/advance/');
    const confirmed = await json(s.office, '/sis/payment-receipts/confirm/', second, staff);
    const status = await json(s.office, '/sis/payment-receipts/status/', second, staff);
    expect(confirmed).toEqual(status);
    expect(confirmed.status).toBe('sent');
    expect(status).toMatchObject({ status: 'sent', role: 'student', receipt_id: s.receipt.id, payment_id: s.payment });
    expect(Object.keys(status).sort()).toEqual(['attempt_id', 'payment_id', 'receipt_id', 'role', 'status', 'version']);
    expect((await post(page, '/sis/payment-receipts/status/', second)).status()).toBe(403);
    expect((await post(s.office, '/sis/payment-receipts/status/', second, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await facts(page)).toEqual(later); expect((await worker(page, 'mail', true)).examined).toBe(0);
    expect((await post(s.office, '/sis/payment-receipts/confirm/', second, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
});
test('a competing resend and independently revoked finance duties refuse unfinished work while explicit refresh preserves the private reason', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page), p = s.office; await review(s);
    const row = (await json(p, s.path, undefined, staff)).items[0].receipts[0];
    const competing = await json(p, `/sis/payment-receipts/${row.id}/review/`, { version: row.version, reason: 'Fictional independent resend.' }, staff);
    await json(p, '/sis/payment-receipts/confirm/', { review_token: competing.review_token }, staff);
    await button(p, 'Confirm receipt resend').click(); await expect(button(p, 'Confirm receipt resend')).toBeDisabled();
    let interrupt = true; await p.route('**' + s.path, route => { if (interrupt) { interrupt = false; return route.abort('failed'); } return route.continue(); });
    await button(p, 'Refresh receipt details').click(); await expect(button(p, 'Refresh receipt details')).toBeEnabled();
    await expect(body(p).getByLabel('Reason for resending this receipt', { exact: true })).toHaveValue(reason); await expect(button(p, 'Confirm receipt resend')).toBeDisabled();
    await p.unroute('**' + s.path); await button(p, 'Refresh receipt details').click(); await expect(body(p)).toContainText('Queued for email'); await expect(button(p, 'Confirm receipt resend')).toHaveCount(0);
    expect((await worker(page, 'mail')).review).toBe(1);
    for (const query of ['', '?read=1']) {
        await review(s); await page.request.post('/fixture/account-authority/' + query); await button(p, 'Confirm receipt resend').click();
        await expect(body(p)).toContainText('Private workflow details have been cleared'); await expect(body(p).getByRole('textbox')).toHaveCount(0); expect(await facts(page)).toEqual(s.paid);
        await page.request.post('/fixture/account-authority/' + (query ? '?read=1&restore=1' : '?restore=1'));
    }
    await review(s); const recovered = await recover(s, true); const sent = await worker(page, 'mail', true); expect(sent.sent).toBe(1); expect(sent.mail_hashes).toEqual([s.hash, s.hash, s.hash]);
    expect(await json(p, '/sis/payment-receipts/confirm/', recovered, staff)).toMatchObject({ status: 'sent' }); await privateOwner(s, page, 'Accepted by mail transport'); expect(await facts(page)).toEqual(s.paid);
});

test('owner account reads recover through genuine payment, later reviewed charges and current payment availability while original receipts retain every fact', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page), accountPath = `/portal/api/accounts/${s.paid.account_id}/`;
    let statements = 0, options = 0;
    await page.route('**' + accountPath, route => ++statements === 1
        ? route.fulfill({ status: 503, json: { error: 'Fictional private statement trace.' } }) : route.continue());
    await page.goto('/portal/student/accounts/');
    const overview = await json(page, '/portal/api/accounts/context/');
    expect(Object.keys(overview)).toEqual(['students', 'accounts', 'payment_id']);
    expect(overview.accounts).toMatchObject([{ id: s.paid.account_id, balance_minor: 7001 }]);
    expect(JSON.stringify(overview)).not.toMatch(/given_name|phone|contact|applications|transcript_requests|news/);
    await page.getByRole('button', { name: 'View statement', exact: true }).click();
    const dialog = page.getByRole('dialog'); await expect(dialog.getByRole('alert')).toBeFocused();
    await dialog.getByRole('button', { name: 'Retry account statement', exact: true }).click();
    await expect(dialog.getByRole('table', { name: 'Your student account entries', exact: true })).toContainText('payment');
    await expect(dialog).toContainText('$70.01'); expect(statements).toBe(2); expect(await facts(page)).toEqual(s.paid);
    const statement = await json(page, accountPath);
    expect(JSON.stringify(statement)).not.toMatch(/payment_origin|provider|cs_test_|pi_test_|capture|reason|actor|example.invalid/);
    expect(statement.entries.map(entry => entry.type)).toContain('payment');
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click();
    const base = `/sis/accounts/${s.paid.account_id}/`, current = await json(s.office, base, undefined, staff);
    const reviewed = await json(s.office, base + 'entries/review/', { position: current.position, currency: 'USD', type: 'charge',
        amount_minor: 500, reason: 'Fictional later verified charge with private evidence.' }, staff);
    const command = { review_token: reviewed.review_token }, postingReceipt = await json(s.office, base + 'entries/commit/', command, staff);
    const later = await facts(page); expect(later.balance_minor).toBe(7501); expect(identity(later)).toEqual(identity(s.before));
    await page.getByRole('button', { name: 'Refresh balances and accounts', exact: true }).click();
    await expect(page.locator('.student-accounts-workspace')).toContainText('$75.01');
    await page.route('**/portal/api/payments/status/**', route => ++options === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional private payment options trace.' } }) : route.continue());
    await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
    await expect(dialog.getByRole('button', { name: 'Retry payment options', exact: true })).toBeVisible();
    await dialog.getByRole('button', { name: 'Retry payment options', exact: true }).focus(); await page.keyboard.press('Enter');
    await expect(page.getByLabel('Payment amount', { exact: true })).toHaveValue('75.01'); await expect(dialog).toContainText('$75.01'); expect(options).toBe(2);
    expect(await dialog.innerText()).not.toMatch(/private.*trace|private evidence|sk_test_|whsec_|cs_test_|pi_test_/);
    expect(await json(s.office, base + 'entries/commit/', command, staff)).toEqual(postingReceipt); expect(await facts(page)).toEqual(later);
    const receipt = (await json(page, s.ownerPath)).items[0].receipts[0]; expect(receipt.id).toBe(s.receipt.id);
    const refused = await page.request.get(accountPath, { headers: { 'X-Fictional-Outsider': '1' } });
    expect(refused.status()).toBe(404); expect(refused.headers()['cache-control']).toContain('no-store'); expect(refused.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('a genuine non-owner statement refusal clears balances and a prior accepted reply cannot reopen payment or statement details', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page), accountPath = `/portal/api/accounts/${s.paid.account_id}/`;
    let release, accepted, reads = 0; const held = new Promise(resolve => { release = resolve; });
    await page.route('**' + accountPath, async route => {
        reads++;
        if (reads === 1) {
            const response = await route.fetch(); expect(response.status()).toBe(200); accepted = await response.json();
            await held; return route.fulfill({ response });
        }
        const response = await route.fetch({ headers: { ...route.request().headers(), 'X-Fictional-Outsider': '1' } });
        expect(response.status()).toBe(404); return route.fulfill({ response });
    });
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'View statement', exact: true }).click();
    await expect.poll(() => accepted?.id).toBe(s.paid.account_id); const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click(); await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
    await expect(dialog).toContainText('Private account details have been cleared'); await expect(page.locator('#campus-dialog-title')).toHaveText('Student account');
    release(); await page.waitForTimeout(100);
    await expect(page.getByRole('button', { name: 'View statement', exact: true })).toHaveCount(0);
    await expect(page.locator('.student-accounts-workspace')).not.toContainText('$70.01'); await expect(page.getByLabel('Payment amount')).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click(); await page.unroute('**' + accountPath);
    await page.getByRole('button', { name: 'Refresh balances and accounts', exact: true }).click();
    await page.getByRole('button', { name: 'View statement', exact: true }).click(); await expect(dialog).toContainText('$70.01');
    await expect(dialog.getByRole('table', { name: 'Your student account entries', exact: true })).toContainText('payment');
    expect(await facts(page)).toEqual(s.paid); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('an older receipt stays reachable across a real checkout continuation and a confirmed resend with a lost activity read', async ({page}) => {
    test.setTimeout(180000);
    const s = await setup(page), p = s.office;
    for (let i = 0; i < 20; i++) {
        expect((await page.request.post('/fixture/advance/?phase=receipt_activity')).ok()).toBe(true);
        const {payment_id} = await json(page, '/portal/api/accounts/context/');
        await json(page, '/portal/api/payments/checkout/', {
            payment_id, account_id:s.paid.account_id, amount_minor:100, collection:'card',
        });
    }
    const baseline = await facts(page);
    expect(baseline.financial_digest).toBe(s.paid.financial_digest);
    const first = await json(p,s.path,undefined,staff);
    expect(first.items).toHaveLength(20);
    expect(first.items.every(row => row.id !== s.payment)).toBe(true);
    const cursor = '?after=' + first.next_after;
    const continuation = await json(p,s.path + cursor,undefined,staff);
    expect(continuation.target).toEqual({kind:'account',id:s.paid.account_id,student_id:s.student,channel:'staff',after:first.next_after});
    expect(continuation.items.map(row => row.id)).toEqual([s.payment]);
    const calls = [];
    let continuationUnavailable = true, acceptedReadUnavailable = false;
    await p.route(url => url.pathname === s.path, route => {
        const query = new URL(route.request().url()).search;
        calls.push(query);
        if (query && (continuationUnavailable || acceptedReadUnavailable)) {
            continuationUnavailable = acceptedReadUnavailable = false;
            return route.fulfill({ status:503, json:{error:'Fictional private activity fault.'} });
        }
        return route.continue();
    });
    await activity(s);
    await button(p,'Next page').press('Enter');
    await expect(body(p).getByRole('alert')).toContainText('last successfully loaded page');
    await expect(body(p).getByRole('heading',{name:'Checkout open · No money recorded',exact:true})).toHaveCount(20);
    await button(p,'Retry payment activity read').press('Enter');
    await button(p,'Review receipt resend').press('Enter');
    await body(p).getByLabel('Reason for resending this receipt',{exact:true}).fill(reason);
    await button(p,'Review receipt resend').click();
    let writes = 0;
    await p.route('**/sis/payment-receipts/confirm/',async route => {
        writes++;
        const response = await route.fetch();expect(response.ok()).toBe(true);
        acceptedReadUnavailable = true;
        await route.fulfill({response});
    });
    await button(p,'Confirm receipt resend').click();
    await expect(button(p,'Retry current payment activity')).toBeEnabled();
    const delivered = await worker(page,'mail',true);
    expect(delivered.mail_hashes).toEqual([s.hash,s.hash]);
    await button(p,'Retry current payment activity').press('Enter');
    const state = body(p).getByText('Student receipt · Accepted by mail transport',{exact:true});
    await expect(button(p,'Review receipt resend')).toBeFocused();
    await expect(state).toBeVisible();
    expect(writes).toBe(1);
    await button(p,'Previous page').press('Enter');
    await expect(body(p).getByRole('heading',{name:'Checkout open · No money recorded',exact:true})).toHaveCount(20);
    expect(calls).toEqual(['',cursor,cursor,cursor,cursor,'']);
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Payment activity', exact: true }).click();
    const panel = page.locator('#campus-dialog');
    const next = page.waitForResponse(response => new URL(response.url()).pathname === s.ownerPath
        && new URL(response.url()).search !== '');
    await panel.getByRole('button', { name: 'Next page', exact: true }).press('Enter');
    const continuationUrl = (await next).url();
    await expect(panel).toContainText('Accepted by mail transport');
    const statement = panel.getByRole('button', { name: 'View account statement', exact: true });
    await statement.press('Enter');
    const restored = page.waitForResponse(response => response.url() === continuationUrl);
    await panel.getByRole('button', { name: 'Back to payment activity', exact: true }).press('Enter');
    expect((await restored).status()).toBe(200);
    await expect(statement).toBeFocused();
    await expect(panel).toContainText('Accepted by mail transport');
    const posting = panel.getByRole('button', { name: 'View posted payment in statement', exact: true });
    await posting.press('Enter');
    await expect(panel.locator('[data-statement-payment]')).toBeFocused();
    const paymentPage = page.waitForResponse(response => response.url() === continuationUrl);
    await panel.getByRole('button', { name: 'Back to payment activity', exact: true }).press('Enter');
    expect((await paymentPage).status()).toBe(200);
    await expect(posting).toBeFocused();
    expect(await facts(page)).toEqual(baseline);
});
