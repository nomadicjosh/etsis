const { expect } = require('@playwright/test');
const { chooseAction } = require('./workspace-actions.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional confidential verified external financial evidence.';
const reference = 'Fictional completed receipt or refund reference.';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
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
    await button(office, label).click(); const retry = button(office, failedRead ? 'Reload current statement' : 'Check saved account decision'); await expect(retry).toBeEnabled();
    await expect(button(office, 'Refresh account balance')).toBeDisabled();
    await expect(body(office).getByRole('textbox').first()).toBeDisabled();
    await office.keyboard.press('Escape'); await expect(office.locator('#record-drawer')).toBeVisible();
    const checked = failedRead ? null : office.waitForResponse(r => r.url().endsWith('/entries/decision-receipt/'));
    await retry.focus(); await office.keyboard.press('Enter');
    if (checked) {
        const response = await checked;
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        expect(await response.json()).toEqual(receipt);
    }
    await expect(retry).toHaveCount(0);
    await expect(body(office)).toContainText('Account statement'); expect(attempts).toBe(1);
    await office.unroute('**' + path); if (failedRead) await office.unroute('**' + account);
    return { path, command, receipt };
}

module.exports = { action, recover, reason, reference };
