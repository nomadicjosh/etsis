const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const { action: accountAction, recover: checkAccount, reference } = require('./support/finance-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' }, base = '/sis/tuition/refunds/';
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional confidential invoice refund evidence.';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const identity = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id, credit: f.credit_id, credits: f.credits });
test.use({ timezoneId: 'UTC' });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function finance(page) {
    await page.goto('/admin/workspace/accounts/'); await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click();
}
async function recover(page, current, failedRead = false) {
    let command, receipt, attempts = 0, interrupt = false;
    if (failedRead) await page.route('**' + current, async route => {
        if (interrupt) { interrupt = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current refund read.' } }); }
        await route.continue();
    });
    await page.route('**' + base + 'confirm/', async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            command = data; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            if (!failedRead) return route.abort('failed');
            interrupt = true; return route.fulfill({ response });
        }
        expect(data).toEqual(command); await route.continue();
    });
    await button(page, 'Confirm refund decision').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(body(page).getByLabel('Reason for this refund decision', { exact: false })).toBeDisabled();
    await expect(button(page, 'Refresh refund details')).toBeDisabled(); await page.keyboard.press('Escape');
    await expect(page.locator('#record-drawer')).toBeVisible(); await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    expect(attempts).toBe(2); await page.unroute('**' + base + 'confirm/'); if (failedRead) await page.unroute('**' + current);
    return { command, receipt };
}
async function policyForm(page) {
    await finance(page); await button(page, 'Refund policies').click(); await button(page, 'Create refund policy').click();
    await body(page).getByLabel('Policy name', { exact: false }).fill('Fictional invoice withdrawal policy');
    await body(page).getByLabel('Invoiced section fees', { exact: true }).check();
    await body(page).getByLabel('Credit percentage', { exact: false }).fill('50');
    await body(page).getByLabel('Reason for this refund decision', { exact: false }).fill(reason);
    await button(page, 'Review refund decision').click(); await expect(button(page, 'Confirm refund decision')).toBeVisible();
}
test('finance verifies a published refund policy after a lost reply and a later revision', async ({ page }) => {
    await start(page, '?invoice_refund=1');
    const before = await facts(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    const review = office.waitForResponse(response => response.url().endsWith(base + 'policy/review/'));
    await policyForm(office);
    const { operation_id: operation } = await (await review).json();
    await expect(body(office)).toContainText(operation);
    let accepted, writes = 0;
    await office.route('**' + base + 'confirm/', async route => {
        ++writes;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        accepted = await response.json();
        await route.abort('failed');
    });
    await button(office, 'Confirm refund decision').press('Enter');
    await button(office, 'Check saved refund policy publication').press('Enter');
    await expect(body(office).getByRole('heading', { name: 'Original refund policy publication', exact: true })).toBeFocused();
    await expect(body(office)).toContainText('Fictional invoice withdrawal policy');
    expect(writes).toBe(1);
    await office.unroute('**' + base + 'confirm/');
    const original = await json(office, base + 'policies/' + accepted.id + '/');
    const revised = await json(office, base + 'policy/review/', {
        id: accepted.id, version: original.version, name: 'Fictional revised withdrawal policy',
        term_tuition: true, section_fee: true, credit_fee: false, term_fee: false,
        periods: [{ through_day: 25, basis_points: 2500 }], reason: 'Fictional revised publication.',
    });
    await json(office, base + 'confirm/', { review_token: revised.review_token });
    await finance(office);
    await button(office, 'Refund policies').click();
    await body(office).locator('summary').filter({ hasText: /^Find a refund policy publication$/ }).press('Enter');
    await body(office).getByLabel('Refund decision reference', { exact: true }).fill(operation);
    await button(office, 'Check saved refund policy publication').press('Enter');
    await expect(body(office)).toContainText('Fictional invoice withdrawal policy');
    await expect(body(office).getByRole('heading', { name: 'Current refund policy settings', exact: true })).toBeVisible();
    await expect(body(office)).toContainText('Fictional revised withdrawal policy');
    await expect(body(office)).not.toContainText(reason);
    const after = await facts(page);
    expect(after.financial_digest).toBe(before.financial_digest);
    expect(identity(after)).toEqual(identity(before));
});
async function setup(page, deniedSetup = false, payBeforeWithdrawal = false) {
    const ids = await start(page, '?invoice_refund=1'); await page.clock.setFixedTime(new Date('2026-08-10T17:00:00Z'));
    await register(page); const before = await facts(page); expect(before).toMatchObject({ persons: 2, credits: 1, balance_minor: null });
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await policyForm(office);
    if (deniedSetup) {
        const unchanged = await facts(page); await page.request.post('/fixture/account-authority/?ledger=1');
        await button(office, 'Confirm refund decision').click(); await expect(body(office)).toContainText('Private workflow details have been cleared');
        expect(await facts(page)).toEqual(unchanged); await page.request.post('/fixture/account-authority/?ledger=1&restore=1'); await policyForm(office);
    }
    const policy = await recover(office);
    await finance(office); await button(office, 'Tuition schedules').click(); await button(office, 'Set schedule refund default').click();
    await body(office).getByLabel('How to handle refunds', { exact: false }).selectOption('policy');
    await body(office).getByLabel('Refund policy', { exact: true }).selectOption(policy.receipt.id);
    await body(office).getByLabel('Reason for this refund decision', { exact: false }).fill(reason);
    await button(office, 'Review refund decision').click(); await expect(button(office, 'Confirm refund decision')).toBeVisible();
    const assignment = await recover(office, base + `assignment/?scope=schedule&scope_id=${ids.tuition_schedule}`, true);
    await finance(office); const result = office.waitForResponse(r => /\/sis\/tuition\/bills\/[^/]+\/$/.test(new URL(r.url()).pathname));
    await button(office, 'Review term bill').click(); const bill = await (await result).json();
    await button(office, 'Review and issue invoice').click();
    await body(office).getByLabel('Invoice due date', { exact: false }).fill('2026-08-31');
    await body(office).getByLabel('Reason for this billing decision', { exact: false }).fill(reason);
    await button(office, 'Review billing decision').click(); await button(office, 'Confirm billing decision').click(); await expect(body(office)).toContainText('INV-');
    const print = await body(office).getByRole('link', { name: /print/i }).getAttribute('href');
    const original = await (await office.request.get(print)).text(), invoiced = await facts(page);
    expect(invoiced.balance_minor).toBe(40001); expect(identity(invoiced)).toEqual(identity(before));
    let payment = null;
    const account = `/sis/accounts/${invoiced.account_id}/`;
    if (payBeforeWithdrawal) {
        await accountAction({ office, account }, 'payment', null, '400.01');
        payment = await checkAccount({ office, account }, account + 'entries/commit/', 'Confirm transaction');
        expect((await facts(page)).balance_minor).toBe(0);
    }
    const atWithdrawal = await facts(page);
    await page.request.post('/fixture/advance/?phase=withdrawal');
    const dropped = await drop(page), id = dropped.receipt.tuition_refund.id;
    const pending = await facts(page); expect(pending).toMatchObject({ enrollment_status: 'W', balance_minor: atWithdrawal.balance_minor, financial_digest: atWithdrawal.financial_digest });
    return { ids, office, policy, assignment, account, payment, bill: bill.id, print, original, before: invoiced, dropped, id };
}
async function drop(page) {
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const dialog = page.getByRole('dialog'); await expect(dialog).toContainText('pending');
    const reply = page.waitForResponse(r => r.url().endsWith('/portal/api/drop/') && r.request().method() === 'POST');
    await dialog.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    const response = await reply; expect(response.status()).toBe(200); await expect(dialog).toBeHidden();
    return { command: payload(response.request()), receipt: await response.json() };
}
async function decision(s, decline = false) {
    const p = s.office; await finance(p); await button(p, 'Tuition refund credits').click(); await button(p, 'View refund credit').click();
    await button(p, decline ? 'Review decline' : 'Review credit approval').click();
    if (!decline) {
        const amounts = body(p).getByLabel('Amount to credit', { exact: false }); await expect(amounts).toHaveCount(2);
        // Retained source names identify the two original invoice lines independently of their order.
        for (const card of await body(p).locator('form > section').all()) {
            await card.getByLabel('Amount to credit', { exact: false }).fill((await card.innerText()).includes('tuition') ? '120' : '40');
        }
    }
    await body(p).getByLabel('Reason for this refund decision', { exact: false }).fill(reason);
    await button(p, 'Review refund decision').click(); await expect(button(p, 'Confirm refund decision')).toBeVisible();
}
async function owner(s, page, expected) {
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    const dialog = page.locator('#campus-dialog'); await dialog.getByRole('button', { name: 'Withdrawal credits', exact: true }).click();
    await dialog.getByRole('button', { name: 'View refund credit', exact: true }).first().click(); await expect(dialog).toContainText(expected);
    await expect(dialog.getByRole('button', { name: 'Review credit approval', exact: true })).toHaveCount(0);
    const data = await json(page, `/portal/api/tuition/refunds/${s.id}/`, undefined, {});
    expect(JSON.stringify(data)).not.toContain('confidential'); expect(data.lines.every(l => !Object.hasOwn(l, 'source_id'))).toBe(true);
    return data;
}
function reinstatement(s) { return `/sis/students/${s.ids.student}/sections/${s.ids.section}/enrollments/${s.before.enrollment_id}/reinstatement/`; }
async function restore(s) {
    const p = s.office; await p.goto('/admin/workspace/students/'); await p.locator('#directory-search').fill('Fictional'); await p.locator('#directory-search').press('Enter');
    await p.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click(); await recordAction(p, 'Registration history');
    await button(p, 'Reinstate this withdrawal').click(); await body(p).getByLabel('Reason for reinstating this withdrawal', { exact: false }).fill(reason);
    const reply = p.waitForResponse(r => r.url().endsWith('/reinstatement/review/')); await button(p, 'Review reinstatement').click(); const reviewed = await (await reply).json();
    await button(p, 'Confirm reinstatement').click(); await expect(body(p)).toContainText('Enrollment reinstated.'); return reviewed;
}
test('invoiced withdrawal credit stays pending through policy changes, needs Finance approval and preserves original invoices through financial resolution and reinstatement', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page), p = s.office;
    const notice = page.locator('[data-enrollment-receipt]');
    await expect(notice).toContainText('Tuition credit proposed at withdrawal: $200.01');
    const statusPath = '/portal/api/tuition/withdrawals/' + s.dropped.receipt.operation_id + '/';
    const checkDecision = notice.getByRole('button', { name: 'Check tuition credit decision', exact: true });
    await page.route('**' + statusPath, route => route.fulfill({ status: 503, json: { error: 'Private upstream text' } }), { times: 1 });
    await checkDecision.press('Enter');
    await expect(notice.getByRole('alert')).toBeFocused();
    await expect(notice).not.toContainText('Private upstream text');
    const read = page.waitForResponse(response => new URL(response.url()).pathname === statusPath);
    await notice.getByRole('button', { name: 'Retry tuition credit check' }).press('Enter');
    const response = await read;
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const summary = await response.json();
    expect(Object.keys(summary).sort()).toEqual(['currency', 'decision_minor', 'early', 'effective_on', 'enrollment_id',
        'id', 'minor', 'operation_id', 'status']);
    expect(summary).toMatchObject({ status: 'pending', id: s.id, minor: 20001, decision_minor: null });
    await expect(notice).toContainText('Finance has not yet decided this tuition credit.');
    expect((await page.request.get(statusPath, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    const proposed = await owner(s, page, 'Awaiting finance review'); expect(proposed).toMatchObject({ basis_points: 5000, decision_minor: null });
    expect(proposed.lines.reduce((sum, l) => sum + l.minor, 0)).toBe(20001);
    await json(p, reinstatement(s) + 'review/', { reason }, staff, 422);
    const policy = await json(p, base + `policies/${s.policy.receipt.id}/`);
    const changed = await json(p, base + 'policy/review/', { id: policy.id, version: policy.version, name: 'Fictional later zero policy',
        term_tuition: true, section_fee: true, credit_fee: false, term_fee: false, periods: [{ through_day: 30, basis_points: 0 }], reason });
    await json(p, base + 'confirm/', { review_token: changed.review_token });
    await decision(s); const approved = await recover(p, base + s.id + '/', true);
    await expect(body(p)).toContainText('Credit approved'); await expect(body(p)).toContainText('$160.00');
    const list = '/portal/api/tuition/refunds/';
    const detail = list + s.id + '/';
    const calls = [];
    const record = request => {
        const target = new URL(request.url());
        if (target.pathname === list || target.pathname === detail) calls.push(target.pathname + target.search);
    };
    page.on('request', record);
    const temporary = route => route.fulfill({ status: 409, json: { error: 'Fictional private refund trace' } });
    await page.route('**' + list + '?*', temporary, { times: 1 });
    await page.route('**' + detail, temporary, { times: 1 });
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    const dialog = page.locator('#campus-dialog');
    await dialog.getByRole('button', { name: 'Withdrawal credits', exact: true }).click();
    const retry = dialog.getByRole('button', { name: 'Retry billing read', exact: true });
    await expect(dialog.getByRole('alert')).toContainText('could not be read');
    await retry.press('Enter');
    const selected = dialog.getByRole('button', { name: 'View refund credit', exact: true }).first();
    await selected.click();
    await expect(dialog.getByRole('alert')).toBeFocused();
    await retry.press('Enter');
    await expect(dialog).toContainText('Credit approved');
    const approvedLines = dialog.locator('dt').filter({ hasText: 'Approved for this charge' }).locator('xpath=following-sibling::dd[1]');
    const amounts = label => dialog.getByText(label, { exact: true }).locator('xpath=following-sibling::dd[1]').allTextContents();
    expect((await amounts('Original invoice charge')).sort()).toEqual(['$100.01', '$300.00']);
    expect((await amounts('Eligible amount for this withdrawal')).sort()).toEqual(['$100.01', '$300.00']);
    expect((await amounts('Amount at the policy rate')).sort()).toEqual(['$150.00', '$50.01']);
    await expect(approvedLines).toHaveCount(2);
    await expect(approvedLines.filter({ hasText: '$120.00' })).toHaveCount(1);
    await expect(approvedLines.filter({ hasText: '$40.00' })).toHaveCount(1);
    await expect(dialog).not.toContainText(reason);
    await dialog.getByRole('button', { name: 'Back to withdrawal credits', exact: true }).press('Enter');
    await expect(selected).toBeFocused();
    expect(calls).toHaveLength(5);
    expect(calls[0]).toBe(calls[1]);
    expect(calls[1]).toBe(calls[4]);
    expect(calls.slice(2, 4)).toEqual([detail, detail]);
    page.off('request', record);
    const billRead = page.waitForResponse(response => new URL(response.url()).pathname === `/portal/api/tuition/bills/${s.bill}/`);
    await dialog.getByRole('button', { name: 'Back to term bill', exact: true }).press('Enter');
    expect((await (await billRead).json()).id).toBe(s.bill);
    await expect(dialog.getByRole('button', { name: 'Withdrawal credits', exact: true })).toBeFocused();
    const retained = await json(page, detail, undefined, {});
    expect(retained).toMatchObject({ basis_points: 5000, decision_minor: 16000 });
    expect(retained.lines.map(line => line.approved_minor).sort((a, b) => a - b)).toEqual([4000, 12000]);
    expect((await facts(page)).balance_minor).toBe(24001); await json(p, reinstatement(s) + 'review/', { reason }, staff, 422);
    const account = `/sis/accounts/${s.before.account_id}/`; let current = await json(p, account);
    const credits = current.entries.filter(e => e.type === 'charge_credit' && !e.reversed); expect(credits).toHaveLength(2);
    for (const credit of credits) {
        current = await json(p, account);
        const reviewed = await json(p, account + `entries/${credit.operation_id}/reverse/review/`, { position: current.position, currency: 'USD', reason });
        await json(p, account + `entries/${credit.operation_id}/reverse/commit/`, { review_token: reviewed.review_token });
    }
    const resolved = await facts(page); expect(resolved.balance_minor).toBe(40001); const restored = await restore(s);
    expect((await facts(page)).financial_digest).toBe(resolved.financial_digest); expect(identity(await facts(page))).toEqual(identity(s.before));
    const later = await drop(page); expect(later.receipt.tuition_refund.status).toBe('not_due'); const final = await facts(page);
    await expect(notice).toContainText('No tuition credit was due under the original invoice policy.');
    await expect(checkDecision).toHaveCount(0);
    await page.getByText('Find your saved course drop or withdrawal', { exact: true }).press('Enter');
    await page.getByLabel('Drop or withdrawal reference', { exact: true }).fill(s.dropped.receipt.operation_id);
    await page.getByRole('button', { name: 'Check saved drop or withdrawal', exact: true }).click();
    const earlierNotice = notice.filter({ hasText: 'Tuition credit proposed at withdrawal: $200.01' });
    await earlierNotice.getByRole('button', { name: 'Check tuition credit decision' }).press('Enter');
    await expect(earlierNotice).toContainText('Finance approved $160.00 in account credit.');
    await expect(earlierNotice).not.toContainText(reason);
    expect(await facts(page)).toEqual(final);
    await json(p, reinstatement(s) + 'confirm/', restored);
    for (const accepted of [s.policy, s.assignment, approved]) expect(await json(p, base + 'confirm/', accepted.command)).toEqual(accepted.receipt);
    expect(await json(page, '/portal/api/drop/', s.dropped.command, {})).toEqual(s.dropped.receipt); expect(await facts(page)).toEqual(final);
    const registrationHistory = `/sis/students/${s.ids.student}/registration-history/`;
    const enrollment = s.before.enrollment_id;
    const retainedHistory = await json(p, registrationHistory, { enrollment_id: enrollment });
    const [earlier, latest] = retainedHistory.items[0].items.filter(item => item.action === 'late_drop');
    const charge = item => json(p, registrationHistory + `${enrollment}/withdrawals/${item.section_sequence}/course-charge/`);
    const proposal = await charge(earlier);
    expect(proposal).toMatchObject({ cash_refund_issued: false, withdrawal_credit: null,
        proposed_tuition_credit: { minor: s.dropped.receipt.tuition_refund.minor, currency: 'USD' } });
    expect(proposal.proposed_tuition_credit.minor).not.toBe(retained.decision_minor);
    expect(await charge(latest)).toMatchObject({ cash_refund_issued: false, withdrawal_credit: null, proposed_tuition_credit: null });
    expect(proposal.proposed_tuition_credit).not.toHaveProperty('id');
    await p.goto('/admin/workspace/students/');
    await p.locator('#directory-search').fill('Fictional'); await p.locator('#directory-search').press('Enter');
    await p.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(p, 'Registration history');
    await button(p, `View charge decision for withdrawal ${earlier.section_sequence}`).click();
    const evidence = body(p).getByRole('region', { name: `Charge decision for withdrawal ${earlier.section_sequence}`, exact: true });
    await expect(evidence).toContainText('proposed a tuition credit of $200.01');
    await expect(evidence).toContainText('This is not an issued refund.');
    expect(await (await p.request.get(s.print)).text()).toBe(s.original);
    expect((await post(page, base + 'confirm/', approved.command)).status()).toBe(403);
    expect((await post(p, base + 'confirm/', approved.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/tuition/refunds/${s.id}/`, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(final);
});
test('a pending invoice credit requires fresh review after competing payment and independent authority loss, while deliberate decline permits unchanged-finance reinstatement', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page, true), p = s.office;
    await decision(s, true); const account = `/sis/accounts/${s.before.account_id}/`, current = await json(p, account);
    const review = await json(p, account + 'entries/review/', { type: 'payment', amount_minor: 1000, currency: 'USD', position: current.position, reason });
    const payment = { review_token: review.review_token }; await json(p, account + 'entries/commit/', payment);
    const competing = await facts(page); await button(p, 'Confirm refund decision').click(); await expect(button(p, 'Confirm refund decision')).toBeDisabled(); expect(await facts(page)).toEqual(competing);
    await button(p, 'Refresh refund details').click(); await expect(button(p, 'Review refund decision')).toBeEnabled();
    await expect(body(p).getByLabel('Reason for this refund decision', { exact: false })).toHaveValue(reason);
    await button(p, 'Review refund decision').click(); await expect(button(p, 'Confirm refund decision')).toBeVisible(); await page.request.post('/fixture/account-authority/');
    await button(p, 'Confirm refund decision').click(); await expect(body(p)).toContainText('Private workflow details have been cleared'); expect(await facts(page)).toEqual(competing);
    await page.request.post('/fixture/account-authority/?restore=1'); await decision(s, true); const declined = await recover(p);
    expect(await owner(s, page, 'Credit declined')).toMatchObject({ decision_minor: 0 }); expect((await facts(page)).financial_digest).toBe(competing.financial_digest);
    const restored = await restore(s); expect((await facts(page)).financial_digest).toBe(competing.financial_digest);
    expect(identity(await facts(page))).toEqual(identity(s.before)); const again = await drop(page);
    expect(again.receipt.tuition_refund.id).not.toBe(s.id);
    expect(await json(page, `/portal/api/tuition/refunds/${again.receipt.tuition_refund.id}/`, undefined, {})).toMatchObject({ status: 'pending', basis_points: 5000, decision_minor: null });
    const status = await json(page, '/portal/api/tuition/withdrawals/' + s.dropped.receipt.operation_id + '/', undefined, {});
    expect(status).toMatchObject({ id: s.id, status: 'declined', decision_minor: 0 });
    await page.route('**/portal/api/tuition/withdrawals/*/', route => route.fulfill({ json: status }));
    await page.getByRole('button', { name: 'Check tuition credit decision', exact: true }).press('Enter');
    await expect(page.locator('[data-enrollment-receipt]')).toHaveCount(0);
    await expect(page.getByRole('alert').filter({ hasText: 'Private registration details' })).toBeFocused();
    const final = await facts(page);
    expect(final).toMatchObject({ enrollment_status: 'W', balance_minor: 39001, financial_digest: competing.financial_digest });
    expect(await json(p, base + 'confirm/', declined.command)).toEqual(declined.receipt); await json(p, reinstatement(s) + 'confirm/', restored);
    await json(p, account + 'entries/commit/', payment); expect(await facts(page)).toEqual(final);
    expect(await (await p.request.get(s.print)).text()).toBe(s.original);
    for (const view of [page, p]) expect(await view.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('a paid registration invoice leads to a separate withdrawal credit and a traced payment refund', async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page, false, true);
    const operation = s.payment.receipt.operation_id;
    const statement = () => json(page, `/portal/api/accounts/${s.before.account_id}/`, undefined, {});
    expect(s.dropped.receipt.cash_refund_issued).toBe(false);
    expect((await statement()).balance_minor).toBe(0);
    await decision(s);
    const approval = await recover(s.office, base + s.id + '/', true);
    const ownerCredit = await owner(s, page, 'Credit approved');
    expect(ownerCredit).toMatchObject({ decision_minor: 16000 });
    const invoiceIds = [...new Set(ownerCredit.lines.map(line => line.invoice_id))];
    expect(invoiceIds).toHaveLength(1);
    const invoicePath = `/portal/api/tuition/invoices/${invoiceIds[0]}/`;
    await page.route('**' + invoicePath, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    const billing = page.locator('#campus-dialog');
    const originalInvoice = billing.getByRole('button', { name: 'Open original invoice', exact: true }).first();
    await originalInvoice.press('Enter');
    await expect(billing.getByRole('alert')).toContainText('could not be read');
    await billing.getByRole('button', { name: 'Retry billing read', exact: true }).press('Enter');
    await expect(billing.getByRole('link', { name: 'Print invoice', exact: true })).toHaveAttribute('href', invoicePath + 'print/');
    const openStatement = billing.getByRole('button', { name: 'Open student account', exact: true });
    const statementRead = page.waitForResponse(response => response.url().endsWith(`/portal/api/accounts/${s.before.account_id}/`));
    await openStatement.press('Enter');
    expect((await (await statementRead).json()).balance_minor).toBe(-16000);
    await expect(billing.getByRole('table')).toContainText('charge credit');
    await billing.getByRole('button', { name: 'Back to invoice', exact: true }).press('Enter');
    await expect(openStatement).toBeFocused();
    await billing.getByRole('button', { name: 'Back to withdrawal credit details', exact: true }).press('Enter');
    await expect(originalInvoice).toBeFocused();
    const credited = await facts(page);
    expect(credited).toMatchObject({ balance_minor: -16000, enrollment_status: 'W' });
    expect(identity(credited)).toEqual(identity(s.before));
    expect((await statement()).entries.find(entry => entry.operation_id === operation)).toMatchObject({
        type: 'payment', minor: 40001, linked_refund_minor: 0,
    });
    const refund = s.account + `entries/${operation}/refund/`;
    const current = await json(s.office, s.account);
    await json(s.office, refund + 'review/', {
        amount_minor: 16001, position: current.position, currency: 'USD', reason,
    }, staff, 422);
    expect(await facts(page)).toEqual(credited);
    await accountAction(s, 'refund', operation, '160.00');
    const completed = await checkAccount(s, refund + 'commit/', 'Confirm payment refund');
    const settled = await facts(page);
    expect(settled).toMatchObject({ balance_minor: 0, enrollment_status: 'W' });
    expect(identity(settled)).toEqual(identity(s.before));
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'View statement', exact: true }).press('Enter');
    const dialog = page.locator('#campus-dialog');
    const link = dialog.getByRole('button', { name: `For payment ${operation.slice(-8)} · $160.00`, exact: true });
    await expect(dialog.getByRole('row').filter({ hasText: 'Current refunds linked to this receipt' }))
        .toContainText('Current refunds linked to this receipt · $160.00');
    await link.press('Enter');
    await expect(dialog.getByRole('heading', { name: 'Payment linked to this refund' })).toBeFocused();
    const payment = dialog.getByRole('region', { name: 'Payment linked to this refund' });
    await expect(payment).toContainText('$400.01');
    await expect(payment.getByText('Current refunds linked to this receipt', { exact: true })
        .locator('xpath=following-sibling::dd[1]')).toHaveText('$160.00');
    await expect(dialog).not.toContainText(reference);
    await dialog.getByRole('button', { name: 'Back to account statement', exact: true }).press('Enter');
    await expect(link).toBeFocused();
    const ownerView = await statement();
    expect(ownerView.balance_minor).toBe(0);
    const original = ownerView.entries.find(entry => entry.operation_id === operation);
    expect(original).toMatchObject({ type: 'payment', minor: 40001, linked_refund_minor: 16000 });
    expect(original).not.toHaveProperty('remaining_refundable_minor');
    expect(JSON.stringify(ownerView)).not.toContain(reference);
    expect(JSON.stringify(ownerView)).not.toContain('confidential');
    for (const accepted of [s.payment, completed]) {
        expect(await json(s.office, accepted.path, accepted.command)).toEqual(accepted.receipt);
        await json(page, accepted.path, accepted.command, {}, 403);
    }
    expect(await json(s.office, base + 'confirm/', approval.command)).toEqual(approval.receipt);
    expect(await (await s.office.request.get(s.print)).text()).toBe(s.original);
    expect(await facts(page)).toEqual(settled);
    await page.route(`**/portal/api/accounts/${s.before.account_id}/`, async route => {
        const response = await route.fetch();
        const historicalStatement = await response.json();
        historicalStatement.entries = historicalStatement.entries.map(entry => {
            if (entry.type !== 'refund') return entry;
            const { refund_allocations, ...historicalRefund } = entry;
            return historicalRefund;
        });
        await route.fulfill({ response, json: historicalStatement });
    });
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'View statement', exact: true }).press('Enter');
    const historicalRefund = dialog.getByRole('row').filter({ hasText: 'Original payment is unknown' });
    await expect(historicalRefund).toContainText('$160.00');
    await expect(historicalRefund.getByRole('button')).toHaveCount(0);
});

test('current directory restriction follows an invoice credit through its source and review', async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page);
    const p = s.office;
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice' });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const before = await facts(page);
    await finance(p);
    const readQueue = p.waitForResponse(response => new URL(response.url()).pathname === base);
    await button(p, 'Tuition refund credits').click();
    const queue = await readQueue;
    expect(queue.headers()['cache-control']).toContain('no-store');
    const summary = (await queue.json()).items.find(item => item.id === s.id);
    expect(Object.keys(summary).sort()).toEqual(['bill_id', 'currency', 'effective_on', 'id',
        'section_label', 'status', 'student_id', 'student_label', 'term_id']);
    const notice = body(p).getByRole('region', { name: 'Student directory privacy' });
    const restricted = () => expect(notice).toContainText('FERPA directory restriction recorded');
    await body(p).getByRole('button', { name: /^Check directory privacy for / }).press('Enter');
    await restricted();
    await button(p, 'View refund credit').click();
    await expect(button(p, 'Review credit approval')).toBeVisible();
    await restricted();
    await button(p, 'Open original invoice').first().click();
    await expect(body(p).getByRole('link', { name: 'Print invoice' })).toBeVisible();
    await restricted();
    await button(p, 'Back to refund credit').click();
    await expect(button(p, 'Review credit approval')).toBeVisible();
    await restricted();
    await button(p, 'Review credit approval').click();
    await body(p).getByLabel('Reason for this refund decision', { exact: false }).fill(reason);
    await restricted();
    await p.route('**/sis/tuition/refunds/' + s.id + '/', async route => {
        const response = await route.fetch();
        await route.fulfill({ json: { ...await response.json(), term_id: s.ids.section } });
    }, { times: 1 });
    await button(p, 'Refresh refund details').click();
    await expect(body(p)).toContainText('Private workflow details have been cleared');
    await expect(body(p)).not.toContainText('FERPA directory restriction recorded');
    await expect(body(p).locator('textarea')).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
});

for (const decline of [false, true]) test(`recover a saved credit ${decline ? 'decline' : 'approval'} by reference without another posting`, async ({ page }) => {
    test.setTimeout(180000);
    const s = await setup(page), p = s.office, path = base + s.id + '/receipt/';
    await decision(s, decline);
    const operation = await body(p).locator('code').last().textContent(), data = { operation_id: operation };
    expect(await json(p, path, data)).toEqual({ receipt: null });
    let writes = 0;
    p.on('request', request => { if (new URL(request.url()).pathname === base + 'confirm/') writes++; });
    await p.route('**' + base + 'confirm/', async route => {
        expect((await route.fetch()).status()).toBe(200);
        await route.abort('failed');
    }, { times: 1 });
    await button(p, 'Confirm refund decision').press('Enter');
    const check = button(p, 'Check saved refund decision');
    await p.route('**' + path, route => route.abort('failed'), { times: 1 });
    await check.press('Enter');
    await expect(body(p).getByText(/refund decision could not be confirmed/)).toBeFocused();
    await check.press('Enter');
    const heading = body(p).getByRole('heading', { name: decline ? 'Credit declined' : 'Credit approved' });
    await expect(heading).toBeFocused();
    const saved = await facts(page);
    expect(saved.balance_minor).toBe(decline ? 40001 : 24001);
    const { receipt } = await json(p, path, data);
    expect(receipt).toMatchObject({ case_id: s.id, bill_id: s.bill, operation_id: operation,
        student_id: s.ids.student, term_id: s.ids.term, status: decline ? 'declined' : 'approved' });
    expect(receipt.lines.reduce((sum, l) => sum + l.minor, 0)).toBe(decline ? 0 : 16000);
    for (const key of ['actor', 'reason', 'definition', 'review_token']) expect(receipt).not.toHaveProperty(key);
    await json(page, path, data, {}, 403);
    await json(p, path, data, { ...staff, 'X-CSRF-Token': '' }, 403);
    await button(p, 'Back to refund credit').click();
    await finance(p);
    await button(p, 'All term bills and invoices').click();
    await button(p, 'Review term bill').click();
    await button(p, 'Withdrawal credits').click();
    await button(p, 'View refund credit').click();
    await body(p).locator('summary').filter({ hasText: 'Find refund decision receipt' }).click();
    const input = body(p).getByLabel('Refund decision reference');
    await input.fill(s.id);
    await input.press('Enter');
    await expect(body(p).getByText(/refund decision could not be confirmed/)).toBeFocused();
    await input.fill(operation.toLowerCase());
    await input.press('Enter');
    await expect(heading).toBeFocused();
    await expect(body(p)).toContainText(operation);
    await expect(body(p)).not.toContainText(reason);
    await page.request.post('/fixture/account-authority/');
    await json(p, path, data, staff, 403);
    await page.request.post('/fixture/account-authority/?restore=1');
    expect(await facts(page)).toEqual(saved);
    expect(writes).toBe(1);
    expect(await p.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
