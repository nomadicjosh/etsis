const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { chooseAction, recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional confidential verified external financial evidence.';
const reference = 'Fictional completed receipt or refund reference.';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const identity = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id, credit: f.credit_id, credits: f.credits });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page) {
    const ids = await start(page, '?withdrawal_finance=1'); await register(page);
    const before = await facts(page); expect(before).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10001 });
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    const account = `/sis/accounts/${before.account_id}/`;
    const source = (await json(office, account)).entries.find(e => e.type === 'charge');
    return { ids, office, before, account, charge: source.operation_id };
}
async function accountView(s) {
    const { office } = s; await office.goto('/admin/workspace/accounts/');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await expect(body(office)).toContainText('Account statement');
}
async function action(s, kind, operation = null, amount = null) {
    const { office } = s; await accountView(s);
    if (kind === 'payment') await button(office, 'Post a transaction').click();
    else {
        const row = body(office).locator(`code[title="${operation}"]`).locator('xpath=ancestor::tr[1]');
        await chooseAction(row, { credit: 'Credit charge', refund: 'Refund payment', reversal: 'Reverse entry', receipt: 'Correct receipt details' }[kind]);
    }
    if (kind === 'payment') await body(office).getByLabel('Transaction type', { exact: false }).selectOption('payment');
    const labels = { payment: ['Amount (USD)', 'Reason for transaction', 'Review transaction', 'Confirm transaction'],
        credit: ['Amount to credit (USD)', 'Reason for charge credit', 'Review charge credit', 'Confirm charge credit'],
        refund: ['Amount to refund (USD)', 'Reason for payment refund', 'Review payment refund', 'Confirm payment refund'],
        reversal: [null, 'Reason for reversal', 'Review entry reversal', 'Confirm entry reversal'],
        receipt: [null, 'Reason for receipt correction', 'Review receipt correction', 'Confirm receipt correction'] }[kind];
    if (amount !== null) await body(office).getByLabel(labels[0], { exact: false }).fill(amount);
    if (['payment', 'refund', 'receipt'].includes(kind)) {
        await body(office).getByLabel(kind === 'refund' ? 'Refund method' : 'Payment method', { exact: false }).selectOption(kind === 'payment' ? 'cash' : 'check');
        await body(office).getByLabel(kind === 'refund' ? 'Refund receipt or check reference' : 'Receipt or check reference', { exact: false }).fill(reference);
    }
    await body(office).getByLabel(labels[1], { exact: false }).fill(reason);
    await button(office, labels[2]).click(); await expect(button(office, labels[3])).toBeVisible();
    return labels;
}
async function recover(s, path, label, failedRead = false) {
    const { office, account } = s; let command, receipt, attempts = 0, interrupt = false;
    if (failedRead) await office.route('**' + account, async route => {
        if (interrupt) { interrupt = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current account read.' } }); }
        await route.continue();
    });
    await office.route('**' + path, async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            command = data; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            if (!failedRead) return route.abort('failed');
            interrupt = true; return route.fulfill({ response });
        }
        expect(data).toEqual(command); await route.continue();
    });
    await button(office, label).click(); const retry = button(office, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(button(office, 'Refresh account balance')).toBeDisabled();
    await expect(body(office).getByRole('textbox').first()).toBeDisabled();
    await office.keyboard.press('Escape'); await expect(office.locator('#record-drawer')).toBeVisible();
    await retry.focus(); await office.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    await expect(body(office)).toContainText('Account statement'); expect(attempts).toBe(2);
    await office.unroute('**' + path); if (failedRead) await office.unroute('**' + account);
    return { path, command, receipt };
}
async function drop(page) {
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const reviewed = page.getByRole('dialog'); await expect(reviewed).toContainText('$30.01');
    const result = page.waitForResponse(r => r.url().endsWith('/portal/api/drop/') && r.request().method() === 'POST');
    await reviewed.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    const response = await result; expect(response.status()).toBe(200); await expect(reviewed).toBeHidden();
    return { command: payload(response.request()), receipt: await response.json() };
}
async function ownerStatement(s, page, balance) {
    const statement = await json(page, `/portal/api/accounts/${s.before.account_id}/`, undefined, {});
    expect(statement.balance_minor).toBe(balance); expect(JSON.stringify(statement)).not.toContain('confidential'); expect(JSON.stringify(statement)).not.toContain(reference);
    return statement;
}

async function withdrawalHistory(s) {
    const { office, ids, before } = s;
    await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional'); await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(office, 'Registration history');
    const path = `/sis/students/${ids.student}/registration-history/`;
    const records = await json(office, path, { enrollment_id: before.enrollment_id });
    return {
        path: sequence => path + `${before.enrollment_id}/withdrawals/${sequence}/course-charge/`,
        orders: records.items[0].items.filter(item => item.action === 'late_drop').map(item => item.section_sequence),
    };
}

test('a policy-credited withdrawal keeps its original charge and requires separate financial resolution before same-attempt reinstatement', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page), { office, account, ids } = s;
    await action(s, 'payment', null, '100.01'); const payment = await recover(s, account + 'entries/commit/', 'Confirm transaction');
    expect((await facts(page)).balance_minor).toBe(0);
    await action(s, 'credit', s.charge, '20'); const manual = await recover(s, account + `entries/${s.charge}/credit/commit/`, 'Confirm charge credit', true);
    await page.request.post('/fixture/advance/?phase=withdrawal'); const withdrawal = await drop(page);
    expect(withdrawal.receipt).toMatchObject({ cash_refund_issued: false, academic_records_removed: false, grade_code: 'W' });
    const withdrawn = await facts(page); expect(identity(withdrawn)).toEqual(identity(s.before)); expect(withdrawn).toMatchObject({ enrollment_status: 'W', balance_minor: -5001 });
    await ownerStatement(s, page, -5001);
    const reinstatement = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${s.before.enrollment_id}/reinstatement/`;
    await json(office, reinstatement + 'review/', { reason }, staff, 422);
    const current = await json(office, account);
    const policyCredit = current.entries.find(e => e.type === 'charge_credit' && !e.reversed && Math.abs(e.minor) === 3001);
    expect(policyCredit.source_operation_id).toBe(s.charge);
    await action(s, 'refund', payment.receipt.operation_id, '50.01');
    const refund = await recover(s, account + `entries/${payment.receipt.operation_id}/refund/commit/`, 'Confirm payment refund');
    await ownerStatement(s, page, 0); await json(office, reinstatement + 'review/', { reason }, staff, 422);
    await action(s, 'reversal', policyCredit.operation_id);
    const reversal = await recover(s, account + `entries/${policyCredit.operation_id}/reverse/commit/`, 'Confirm entry reversal', true);
    const resolved = await facts(page); expect(resolved.balance_minor).toBe(3001);
    await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional'); await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(office, 'Registration history'); await button(office, 'Reinstate this withdrawal').click();
    await body(office).getByLabel('Reason for reinstating this withdrawal', { exact: false }).fill(reason);
    const reviewed = office.waitForResponse(r => r.url().endsWith('/reinstatement/review/'));
    await button(office, 'Review reinstatement').click(); const reinstate = await (await reviewed).json();
    await button(office, 'Confirm reinstatement').click(); await expect(body(office)).toContainText('Enrollment reinstated.');
    const restored = await facts(page); expect(identity(restored)).toEqual(identity(s.before));
    expect(restored).toMatchObject({ enrollment_status: s.before.enrollment_status, balance_minor: 3001, financial_digest: resolved.financial_digest });
    expect((await json(page, `/portal/api/students/${ids.student}/transcript/`, undefined, {})).items[0].grade_code).toBeNull();
    await drop(page); const later = await facts(page); expect(later).toMatchObject({ enrollment_status: 'W', balance_minor: 0 });
    await json(office, reinstatement + 'confirm/', reinstate);
    for (const accepted of [payment, manual, refund, reversal]) expect(await json(office, accepted.path, accepted.command)).toEqual(accepted.receipt);
    expect(await json(page, '/portal/api/drop/', withdrawal.command, {})).toEqual(withdrawal.receipt);
    expect(await facts(page)).toEqual(later); await ownerStatement(s, page, 0);
    const finalAccount = await json(office, account); expect(finalAccount.entries.find(e => e.operation_id === s.charge)).toMatchObject({ minor: 10001, reversed: false });
    expect(finalAccount.entries.filter(e => e.type === 'charge')).toHaveLength(1);
    expect((await post(page, reversal.path, reversal.command)).status()).toBe(403);
    expect((await post(office, refund.path, refund.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/accounts/${s.before.account_id}/`, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(404);
    const history = await withdrawalHistory(s);
    expect(history.orders).toHaveLength(2);
    const [first, second] = history.orders;
    const originalPath = history.path(first);
    const earlier = await json(office, originalPath);
    expect(earlier).toMatchObject({ section_sequence: first, course_charge: 'kept', cash_refund_issued: false,
        academic_records_removed: false, withdrawal_credit: { minor: 3001, currency: 'USD' }, proposed_tuition_credit: null });
    expect(earlier).not.toHaveProperty('operation_id');
    expect(await json(office, history.path(second))).toMatchObject({ section_sequence: second, course_charge: 'kept' });
    await json(office, history.path(2147483646), undefined, staff, 404);
    await json(page, originalPath, undefined, {}, 403);
    await office.route('**' + originalPath, route => route.fulfill({ status: 409, json: {} }), { times: 1 });
    const panel = body(office).getByRole('region', { name: `Charge decision for withdrawal ${first}`, exact: true });
    await button(office, `View charge decision for withdrawal ${first}`).press('Enter');
    await expect(panel).toContainText('Retry this attempt');
    await panel.getByRole('button', { name: 'Retry original course charge read', exact: true }).press('Enter');
    await expect(panel).toContainText('did not reverse a course charge');
    await expect(panel).toContainText('$30.01');
    await expect(panel).toContainText('did not issue a cash refund');
    await page.request.post('/fixture/account-authority/?read=1');
    await panel.getByRole('button', { name: 'Refresh original course charge decision', exact: true }).press('Enter');
    await expect(body(office)).toContainText('Private workflow details have been cleared');
    await expect(body(office)).not.toContainText('$30.01');
    expect(await facts(page)).toEqual(later); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('competing account activity and independently revoked finance duties require fresh work while original receipts preserve a later withdrawal', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page), { office, account } = s;
    await action(s, 'credit', s.charge, '20');
    const before = await json(office, account);
    const paymentReview = await json(office, account + 'entries/review/', { type: 'payment', amount_minor: 1000, currency: 'USD', position: before.position, payment_method: 'cash', payment_reference: reference, reason });
    const paymentCommand = { review_token: paymentReview.review_token }, payment = await json(office, account + 'entries/commit/', paymentCommand);
    const competing = await facts(page); await button(office, 'Confirm charge credit').click(); await expect(button(office, 'Confirm charge credit')).toBeDisabled(); expect(await facts(page)).toEqual(competing);
    await button(office, 'Refresh account balance').click(); await expect(button(office, 'Refresh account balance')).toBeEnabled();
    await expect(body(office).getByLabel('Amount to credit (USD)', { exact: false })).toHaveValue('20');
    await expect(body(office).getByLabel('Reason for charge credit', { exact: false })).toHaveValue(reason);
    await button(office, 'Review charge credit').click(); await expect(button(office, 'Confirm charge credit')).toBeVisible();
    await page.request.post('/fixture/account-authority/');
    await button(office, 'Confirm charge credit').click(); await expect(body(office)).toContainText('Private workflow details have been cleared');
    await expect(body(office)).not.toContainText(reason); expect(await facts(page)).toEqual(competing);
    await page.request.post('/fixture/account-authority/?restore=1'); await action(s, 'credit', s.charge, '20');
    const credit = await recover(s, account + `entries/${s.charge}/credit/commit/`, 'Confirm charge credit', true);
    const credited = await facts(page); await action(s, 'receipt', payment.operation_id);
    await page.request.post('/fixture/account-authority/?read=1'); await button(office, 'Confirm receipt correction').click();
    await expect(body(office)).toContainText('Private workflow details have been cleared'); expect(await facts(page)).toEqual(credited);
    await page.request.post('/fixture/account-authority/?read=1&restore=1'); await action(s, 'receipt', payment.operation_id);
    const receipt = await recover(s, account + `entries/${payment.operation_id}/receipt/commit/`, 'Confirm receipt correction');
    await page.request.post('/fixture/advance/?phase=withdrawal'); await drop(page);
    const final = await facts(page); expect(identity(final)).toEqual(identity(s.before)); expect(final).toMatchObject({ enrollment_status: 'W', balance_minor: 4000 });
    expect(await json(office, credit.path, credit.command)).toEqual(credit.receipt);
    expect(await json(office, receipt.path, receipt.command)).toEqual(receipt.receipt);
    expect(await json(office, account + 'entries/commit/', paymentCommand)).toEqual(payment);
    expect(await facts(page)).toEqual(final); await ownerStatement(s, page, 4000);
});
