const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id } = require('./support/pell-cash-fixture.cjs');
const drawer = page => page.locator('[data-pell-return-cod]');

async function setup(page, role = 'cod', web = false) {
    const s = await fixture(page, { restored: true, role });
    const payment = s.items[0];
    Object.assign(payment, { version: 4, program_reduced_minor: 5000, status: 'program_returned_pending_cod',
        program_returns: [{ id: id(560), amount_minor: 5000, on: '2027-01-06', settled_on: null,
            cod_reconciliation_current: null, cod_reconciled_on: null,
            bank: { current_attempt_minor: 5000, settled_minor: 0, failed_unrecovered_minor: 0, held_minor: 0,
                attempts: [{ id: id(560), on: '2027-01-06', amount_minor: 5000, settled_on: null,
                    failed_on: null, recovered_minor: 0, never_debited: false }] } }] });
    const g = { source_kind: web ? 'web' : 'school', file_id: id(610), file_version: 3, number: 1, sequence: web ? 66 : 2, credit_ids: [id(71)],
        disbursed_on: '2027-01-06', gross_minor: 20000, reduced_minor: 5000, amount_minor: 15000, return_minor: 5000 };
    let release;
    const paused = new Promise(resolve => { release = resolve; }); s.releaseCod = release;
    await page.route('**/sis/pell-cash/return-cod/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const input = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'))
            : Object.fromEntries(url.searchParams);
        s.calls.push({ path, input, csrf: req.headers()['x-csrf-token'] });
        if (s.deny) return route.fulfill({ status: 403, json: { error: 'Fictional current COD resolution duty denied.' } });
        let response;
        if (path.endsWith('/context/')) response = { payment_id: payment.id, return_id: id(560), version: payment.version,
            account_version: 6, award_version: 3, on: '2027-01-09', timezone: 'America/Los_Angeles',
            original_on: '2027-01-06', original_amount_minor: 5000,
            return_due_on: '2027-02-20', credits: [{ id: id(71), amount_minor: 5000 }], choices: [g],
            bank: { current_attempt_minor: 5000, settled_minor: 0, failed_unrecovered_minor: 0, held_minor: 0 },
            current: payment.program_returns[0].cod_reconciliation_current };
        if (path.endsWith('/review/')) {
            if (s.delayCod) await paused;
            response = { operation_id: id(700 + s.accepted.size), review_token: 'FICTIONAL.PRIVATE.COD.RETURN.PROOF',
                proposal: { payment_id: payment.id, return_id: id(560), on: '2027-01-09', timezone: 'America/Los_Angeles',
                    reference: input.reference, qualifications: input.qualifications, groups: [g], reason: input.reason } };
        }
        if (path.endsWith('/confirm/')) {
            if (!s.accepted.has(input.operation_id)) {
                ++payment.version; payment.status = 'program_returned_cod_reconciled';
                payment.program_returns[0].cod_reconciliation_current = true;
                payment.program_returns[0].cod_reconciled_on = '2027-01-09';
                s.accepted.set(input.operation_id, { id: payment.id, version: payment.version, event_id: id(800) });
            }
            if (s.uncertain) { s.uncertain = false; return route.abort('failed'); }
            response = s.accepted.get(input.operation_id);
        }
        return route.fulfill({ json: response, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.getByRole('button', { name: 'Reload current recipient payments', exact: true }).click();
    return s;
}

async function qualify(page) {
    for (const input of await drawer(page).locator('input[type=checkbox][required]').all()) await input.check();
}
async function fill(page) {
    await page.getByRole('button', { name: 'Reconcile original return with accepted COD records', exact: true }).click();
    await page.getByLabel(/^Select accepted checkpoint:/).check();
    await page.getByLabel('Private COD reconciliation evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.COD.RETURN.EVIDENCE');
    await page.getByLabel('Private reconciliation reason', { exact: true }).fill('Fictional genuine original-return COD reconciliation.');
    await qualify(page);
}
const review = page => page.getByRole('button', { name: 'Review original-return COD reconciliation', exact: true }).click();
const confirm = page => page.getByRole('button', { name: 'Confirm original-return COD reconciliation', exact: true }).click();

test('COD return reconciliation reviews exact groups and keeps unknown bank settlement separate', async ({ page }) => {
    const s = await setup(page); await fill(page); await review(page);
    await expect(drawer(page)).toContainText('$150.00'); await expect(drawer(page)).toContainText('$50.00');
    await confirm(page); await expect(drawer(page)).toContainText('Original-return COD reconciliation recorded.');
    const call = s.calls.find(c => c.path.endsWith('/return-cod/confirm/'));
    expect(call.input).toMatchObject({ report_ids: [id(610)], return_id: id(560), version: 4,
        account_version: 6, award_version: 3 });
    expect(call.input).not.toHaveProperty('amount_minor');
    expect(Object.values(call.input.qualifications)).toEqual(Array(7).fill(true));
    expect(call.csrf).toBe('fictional-test-token');
    await page.getByRole('button', { name: 'Back to recipient payments', exact: true }).click();
    await expect(page.locator('[data-pell-cash]')).toContainText('Original return has current verified COD reconciliation');
    expect(s.items[0].program_returns[0].settled_on).toBeNull();
    expect(s.items[0].program_returns[0].bank.settled_minor).toBe(0); expect(s.errors).toEqual([]);
});

test('COD return uncertain confirmation hides draft navigation and retries the exact accepted operation', async ({ page }) => {
    const s = await setup(page); await fill(page); await review(page); s.uncertain = true; await confirm(page);
    await expect(page.getByRole('button', { name: 'Back to recipient payments', exact: true })).toBeHidden();
    await expect(page.getByRole('button', { name: 'Edit COD reconciliation', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Retry exact COD reconciliation confirmation', exact: true }).click();
    const calls = s.calls.filter(c => c.path.endsWith('/return-cod/confirm/'));
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input);
    expect(s.items[0].version).toBe(5); expect(s.accepted.size).toBe(1); expect(s.errors).toEqual([]);
});

test('COD return changed drafts reject delayed reviews and clear qualifications', async ({ page }) => {
    const s = await setup(page); await fill(page); s.delayCod = true; await review(page);
    await page.getByLabel('Private COD reconciliation evidence reference', { exact: true }).fill('FICTIONAL.CHANGED');
    await expect(drawer(page).locator('input[type=checkbox][required]:checked')).toHaveCount(0);
    s.releaseCod(); await expect(drawer(page)).toContainText('The draft changed during review.');
    await expect(page.getByRole('button', { name: 'Confirm original-return COD reconciliation', exact: true })).toHaveCount(0);
    expect(s.accepted.size).toBe(0); expect(s.errors).toEqual([]);
});

test('COD return review supports narrow enlarged keyboard access and clears denied private evidence', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); const s = await setup(page); await fill(page);
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    await page.getByRole('button', { name: 'Review original-return COD reconciliation', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm original-return COD reconciliation', exact: true })).toBeVisible();
    const result = await new AxeBuilder({ page }).include('[data-pell-return-cod]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze(); expect(result.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    s.deny = true; await confirm(page);
    await expect(drawer(page)).not.toContainText('FICTIONAL.PRIVATE.COD.RETURN.EVIDENCE');
    expect(await page.evaluate(() => [localStorage.length, sessionStorage.length])).toEqual([0, 0]);
    expect(s.errors).toEqual([]);
});

test('Cash posting authority alone cannot open COD return reconciliation', async ({ page }) => {
    const s = await setup(page, 'poster');
    await expect(page.getByRole('button', { name: 'Reconcile original return with accepted COD records', exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});


test('COD return review identifies a qualified web checkpoint without calling its sequence school-assigned', async ({ page }) => {
    const s = await setup(page, 'cod', true); await fill(page); await review(page);
    await expect(drawer(page)).toContainText('Independently qualified COD web response');
    await expect(drawer(page)).toContainText('Accepted federal disbursement sequence');
    await expect(drawer(page)).not.toContainText('Accepted school sequence');
    await confirm(page); expect(s.errors).toEqual([]);
});
