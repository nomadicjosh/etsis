const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id } = require('./support/pell-cash-fixture.cjs');
const drawer = page => page.locator('[data-pell-return-bank]');
const names = { settled: 'Record confirmed G5 bank settlement', failed: 'Record actual G5 bank rejection',
    recovered: 'Record available funds from a failed G5 return', retry: 'Record an actual G5 return retry' };

async function bankFixture(page) {
    const s = await fixture(page, { restored: true });
    const item = s.items[0], recoveries = [];
    Object.assign(item, { version: 4, program_reduced_minor: 5000, status: 'program_returned_pending_cod',
        program_returns: [{ id: id(560), amount_minor: 5000, on: '2027-01-07', settled_on: null,
            bank: { current_attempt_minor: 5000, settled_minor: 0, failed_unrecovered_minor: 0, held_minor: 0,
                attempts: [{ id: id(560), on: '2027-01-07', amount_minor: 5000, settled_on: null,
                    failed_on: null, recovered_minor: 0, never_debited: false }] } }] });
    const bank = item.program_returns[0].bank;
    const liability = { id: id(92), code: 'FICT.PELL', title: 'Fictional original Pell liability' };
    let release;
    const pause = new Promise(resolve => { release = resolve; }); s.releaseBank = release;
    await page.route('**/sis/pell-cash/return-bank/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const input = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : Object.fromEntries(url.searchParams);
        s.calls.push({ path, input, csrf: req.headers()['x-csrf-token'] });
        if (s.deny) return route.fulfill({ status: 403, json: { error: 'Fictional bank permission revoked.' } });
        const financial = ['return_bank_recovered', 'return_bank_retry'].includes(input.kind);
        const retry = input.kind === 'return_bank_retry';
        const attempt = bank.attempts.find(a => a.id === input.attempt_id);
        let response;
        if (path.endsWith('/context/')) response = { version: item.version, account_version: financial ? 6 : null,
            award_version: financial ? 3 : null, kind: input.kind, attempt_id: input.attempt_id || null,
            original_timezone: 'America/Los_Angeles', today: '2027-01-09', return_due_on: '2027-02-20',
            grant_reference: 'FICTIONAL.ORIGINAL.PELL.GRANT', summary: structuredClone(bank), attempt: attempt || null,
            available_minor: retry ? bank.held_minor : attempt.amount_minor - attempt.recovered_minor,
            posted_on: financial ? '2027-01-09' : undefined, timezone: financial ? 'America/Los_Angeles' : undefined,
            assets: financial ? { items: [{ id: id(90), code: 'FICT.CASH', title: 'Fictional institutional cash asset' }], next_after: null } : undefined,
            choices: !financial ? [] : retry ? recoveries.filter(r => r.unused > 0).map(r => ({ recovery_id: r.id,
                credit_id: id(71), available_minor: r.unused, on: r.on, counterpart: liability })) :
                [{ credit_id: id(71), available_minor: attempt.amount_minor - attempt.recovered_minor, counterpart: liability }] };
        if (path.endsWith('/review/')) {
            if (s.delayBankReview) await pause;
            response = { operation_id: id(700 + s.accepted.size), review_token: 'FICTIONAL.PRIVATE.BANK.PROOF', proposal: { action: {
                ...input, asset: { id: id(90), code: 'FICT.CASH', title: 'Fictional institutional cash asset' }, posted_on: '2027-01-09',
                grant_reference: 'FICTIONAL.ORIGINAL.PELL.GRANT', return_due_on: '2027-02-20', timeliness: 'within_window',
                allocations: input.allocations?.map(r => ({ ...r, counterpart: liability })) } } };
        }
        if (path.endsWith('/confirm/')) {
            if (!s.accepted.has(input.operation_id)) {
                const movement = id(800 + s.accepted.size); ++item.version;
                if (input.kind === 'return_bank_settled') attempt.settled_on = input.on;
                if (input.kind === 'return_bank_failed') attempt.failed_on = input.on;
                if (input.kind === 'return_bank_recovered') {
                    attempt.recovered_minor += input.amount_minor;
                    attempt.never_debited ||= input.method === 'never_debited';
                    recoveries.push({ id: movement, on: input.on, unused: input.amount_minor });
                }
                if (retry) {
                    for (const row of input.allocations) recoveries.find(r => r.id === row.recovery_id).unused -= row.amount_minor;
                    bank.attempts.push({ id: movement, on: input.on, amount_minor: input.amount_minor, settled_on: null,
                        failed_on: null, recovered_minor: 0, never_debited: false });
                }
                bank.current_attempt_minor = bank.attempts.filter(a => !a.failed_on).reduce((sum, a) => sum + a.amount_minor, 0);
                bank.settled_minor = bank.attempts.filter(a => !a.failed_on && a.settled_on).reduce((sum, a) => sum + a.amount_minor, 0);
                bank.failed_unrecovered_minor = bank.attempts.filter(a => a.failed_on).reduce((sum, a) => sum + a.amount_minor - a.recovered_minor, 0);
                bank.held_minor = recoveries.reduce((sum, r) => sum + r.unused, 0);
                item.status = bank.failed_unrecovered_minor + bank.held_minor > 0 ? 'program_return_bank_reconciliation' : 'program_returned_pending_cod';
                s.accepted.set(input.operation_id, { id: item.id, version: item.version, event_id: id(900 + item.version) });
            }
            if (s.uncertain) { s.uncertain = false; return route.abort('failed'); }
            response = s.accepted.get(input.operation_id);
        }
        return route.fulfill({ json: response, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.getByRole('button', { name: 'Reload current recipient payments', exact: true }).click();
    return s;
}
async function fill(page, kind, value = '50.00') {
    await page.getByRole('button', { name: names[kind], exact: true }).last().click();
    await page.getByLabel('Actual bank action date in the original institution timezone', { exact: true }).fill('2027-01-08');
    await page.getByLabel('Private institution-wide actual bank allocation or outcome reference', { exact: true }).fill(`FICTIONAL.PRIVATE.BANK.${kind.toUpperCase()}`);
    if (['recovered', 'retry'].includes(kind)) {
        await page.getByLabel('Actual amount in USD', { exact: true }).fill(value);
        await page.getByLabel('Actual approved institutional cash asset', { exact: true }).selectOption(id(90));
        await page.getByLabel('Private complete actual bank inventory and requirements evidence', { exact: true }).fill('FICTIONAL.PRIVATE.INVENTORY');
        await page.getByLabel('Actual amount allocated in USD', { exact: true }).fill(value);
        if (kind === 'recovered') await page.getByLabel('Actual recovery method', { exact: true }).selectOption('bank_return');
        else await page.getByLabel('Private actual G5 retry transfer tracking reference', { exact: true }).fill('FICTIONAL.PRIVATE.TRANSFER');
    }
    await page.getByLabel('Private staff reason for recording this bank action', { exact: true }).fill('Fictional verified actual bank facts.');
    await qualify(page);
}
async function qualify(page) {
    for (const c of await drawer(page).locator('input[type=checkbox][required]').all()) await c.check();
}
const review = page => page.getByRole('button', { name: 'Review actual bank action', exact: true }).click();
const confirm = page => page.getByRole('button', { name: 'Confirm actual bank action record', exact: true }).click();
async function back(page) { await page.getByRole('button', { name: 'Back to current recipient payments', exact: true }).last().click(); }

test('G5 failure recovery partial retry and settlement retain one student credit reduction', async ({ page }) => {
    const s = await bankFixture(page);
    await fill(page, 'failed'); await review(page); await confirm(page); await back(page);
    expect(s.items[0].program_returns[0].bank.failed_unrecovered_minor).toBe(5000);
    await expect(page.getByRole('button', { name: names.retry, exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Record an actual recipient payment', exact: true })).toHaveCount(0);
    await fill(page, 'recovered'); await review(page); await confirm(page); await back(page);
    await fill(page, 'retry', '20.00'); await review(page); await confirm(page); await back(page);
    await fill(page, 'settled'); await review(page); await confirm(page); await back(page);
    const bank = s.items[0].program_returns[0].bank;
    expect([bank.current_attempt_minor, bank.settled_minor, bank.failed_unrecovered_minor, bank.held_minor]).toEqual([2000, 2000, 0, 3000]);
    expect(s.items[0].program_reduced_minor).toBe(5000);
    const posts = s.calls.filter(c => c.path.includes('/return-bank/') && /review|confirm/.test(c.path));
    expect(posts.every(c => Boolean(c.csrf))).toBe(true);
    expect(posts[0].input.account_version).toBeNull(); expect(posts[0].input.award_version).toBeNull();
    expect(posts.find(c => c.input.kind === 'return_bank_retry').input.attempt_id).toBeNull();
    expect(s.errors).toEqual([]);
});

for (const kind of ['failed', 'recovered']) test(`Uncertain ${kind} confirmation freezes its exact receipt and promoted return navigation`, async ({ page }) => {
    const s = await bankFixture(page);
    if (kind === 'recovered') { await fill(page, 'failed'); await review(page); await confirm(page); await back(page); }
    await fill(page, kind); await review(page); s.uncertain = true; await confirm(page);
    await expect(page.getByRole('button', { name: 'Retry exact bank-action confirmation', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Back to current recipient payments', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Edit bank action and review again', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Retry exact bank-action confirmation', exact: true }).click();
    const confirms = s.calls.filter(c => c.path.endsWith('/return-bank/confirm/') && c.input.kind === `return_bank_${kind}`);
    expect(confirms).toHaveLength(2); expect(confirms[1].input).toEqual(confirms[0].input);
    expect(s.items[0].version).toBe(kind === 'recovered' ? 6 : 5);
    expect(s.errors).toEqual([]);
});

test('Changed delayed bank drafts drop proofs and denied access clears private evidence', async ({ page }) => {
    const s = await bankFixture(page);
    await fill(page, 'failed'); s.delayBankReview = true; await review(page);
    await page.getByLabel('Private institution-wide actual bank allocation or outcome reference', { exact: true }).fill('FICTIONAL.CHANGED.BANK');
    s.releaseBank();
    await expect(drawer(page).locator('[aria-busy]')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm actual bank action record', exact: true })).toHaveCount(0);
    s.delayBankReview = false; await qualify(page); s.deny = true; await review(page);
    await expect(drawer(page)).toContainText('Private bank-action details have been cleared.');
    await expect(drawer(page)).not.toContainText('FICTIONAL.');
    expect(await page.evaluate(() => JSON.stringify([Object.entries(localStorage), Object.entries(sessionStorage)]))).not.toContain('FICTIONAL.');
    expect(s.errors).toEqual([]);
});

test('Bank action forms support keyboard review at 320px and 200 percent text size', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await bankFixture(page); await fill(page, 'failed'); await review(page); await confirm(page); await back(page);
    await fill(page, 'recovered');
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByRole('button', { name: 'Review actual bank action', exact: true }).focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm actual bank action record', exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect((await new AxeBuilder({ page }).include('[data-pell-return-bank]').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
});
