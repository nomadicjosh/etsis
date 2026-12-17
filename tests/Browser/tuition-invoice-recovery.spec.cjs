const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, ownerFixture, id } = require('./support/tuition-invoice-fixture.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional private retained billing evidence.';
async function setup(page, kind) {
    const s = await fixture(page);
    if (['invoice', 'reprice'].includes(kind)) {
        await button(page, 'Review term bill').click(); await button(page, kind === 'invoice' ? 'Review and issue invoice' : 'Review current schedule repricing').click();
        if (kind === 'invoice') {
            await body(page).getByLabel('Amount to invoice', { exact: false }).first().fill('250');
            await button(page, 'Remove from this invoice').last().click();
        }
    } else if (kind === 'assignment') {
        await button(page, 'Assign a tuition schedule').click(); await body(page).getByLabel('Assignment target', { exact: false }).selectOption(id(5));
        await expect(body(page)).toContainText('Current assignment loaded.'); await body(page).getByLabel('Tuition schedule', { exact: true }).selectOption(id(4));
    } else {
        await button(page, 'Tuition schedules').click(); await button(page, kind === 'new' ? 'Create tuition schedule' : 'Edit published schedule').click();
        await body(page).getByLabel('Schedule name', { exact: false }).fill('Fictional retained schedule');
        await body(page).getByLabel('Classified tuition income account', { exact: false }).selectOption(id(1));
        await body(page).getByLabel('Flat amount', { exact: false }).fill('300');
    }
    await body(page).getByLabel('Reason for this billing decision', { exact: false }).fill(reason);
    s.stage = kind === 'invoice' ? 'invoice' : kind === 'reprice' ? 'bill' : kind === 'assignment' ? 'assignment' : 'schedule'; return s;
}
async function review(page) { await button(page, 'Review billing decision').click(); await expect(button(page, 'Confirm billing decision')).toBeVisible(); }
for (const kind of ['invoice', 'reprice', 'new', 'edit', 'assignment']) {
    for (const accepted of [false, true]) test(`${kind} retains the exact original proof through ${accepted ? 'accepted-command current-read conflict' : 'uncertain command'} and keyboard recovery`, async ({ page }) => {
        const s = await setup(page, kind); await review(page); s.faults[accepted ? s.stage : 'commit'] = accepted ? 409 : 503;
        await button(page, 'Confirm billing decision').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
        await expect(body(page).getByLabel('Reason for this billing decision', { exact: false })).toBeDisabled(); await expect(button(page, 'Refresh billing details')).toBeDisabled();
        if (kind === 'invoice') for (const field of await body(page).getByLabel('Amount to invoice', { exact: false }).all()) await expect(field).toBeDisabled();
        await page.keyboard.press('Escape'); await page.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('[data-workspace="people"]').first().dispatchEvent('click'); await expect(retry).toBeVisible();
        await page.setViewportSize({ width: 320, height: 1000 }); const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
        await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
        expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        if (kind === 'invoice' && accepted) { await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-billing-invoice-recovery.png' }); }
        s.faults = {}; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
        const commits = s.calls.filter(c => c.path === '/sis/tuition/confirm/'); expect(commits).toHaveLength(2); expect(commits[1].data).toEqual(commits[0].data); expect(s.errors).toEqual([]);
    });
    test(`${kind} retains its refused draft through failed refresh and obtains a fresh proof`, async ({ page }) => {
        const s = await setup(page, kind); await review(page); s.faults.commit = 409;
        await button(page, 'Confirm billing decision').click(); await expect(button(page, 'Confirm billing decision')).toBeDisabled();
        s.faults[kind === 'new' ? 'list' : kind === 'invoice' ? 'bill' : s.stage] = 503;
        await button(page, 'Refresh billing details').click(); await expect(button(page, 'Refresh billing details')).toBeEnabled();
        await expect(body(page)).toContainText(reason); await expect(button(page, 'Confirm billing decision')).toBeDisabled(); await expect(button(page, 'Review billing decision')).toBeDisabled();
        s.faults = {}; s.bill.version++; s.schedule.version++;
        if (kind === 'invoice') { s.bill.pending_minor += 500; s.bill.lines.reverse(); s.bill.lines.push({ key: 'new-fee', name: 'Fictional new pending fee', minor: 500, quoted_minor: 500 }); }
        await button(page, 'Refresh billing details').click(); await expect(button(page, 'Review billing decision')).toBeEnabled();
        await expect(body(page).getByLabel('Reason for this billing decision', { exact: false })).toHaveValue(reason);
        if (kind === 'invoice') {
            for (const [name, amount] of [['Fictional tuition <script>', '250.00'], ['Section fee', '0.00'], ['Fictional new pending fee', '5.00']])
                await expect(body(page).locator('form section').filter({ has: page.getByRole('heading', { name, exact: true }) }).getByLabel('Amount to invoice', { exact: false })).toHaveValue(amount);
        }
        if (kind === 'assignment') await expect(body(page).getByLabel('Tuition schedule', { exact: true })).toHaveValue(id(4));
        await review(page); await button(page, 'Confirm billing decision').click(); await expect(button(page, 'Confirm billing decision')).toHaveCount(0);
        const commits = s.calls.filter(c => c.path === '/sis/tuition/confirm/'); expect(commits[1].data).not.toEqual(commits[0].data); expect(s.errors).toEqual([]);
    });
    test(`${kind} clears private drafts when current access is denied`, async ({ page }) => {
        const s = await setup(page, kind); await review(page); s.faults[s.stage] = 403;
        await button(page, 'Confirm billing decision').click(); await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText(reason); await expect(body(page).getByRole('textbox')).toHaveCount(0); expect(s.errors).toEqual([]);
    });
}
for (const kind of ['invoice', 'reprice']) test(`a late ${kind} command cannot read or reopen a replaced task`, async ({ page }) => {
    const s = await setup(page, kind); await review(page); let release; s.gates.commit = new Promise(resolve => { release = resolve; });
    await button(page, 'Confirm billing decision').click(); await expect.poll(() => s.calls.some(c => c.path.endsWith('/confirm/'))).toBe(true);
    const count = s.calls.length; await body(page).evaluate(e => e.replaceChildren()); const returned = page.waitForResponse(r => r.url().endsWith('/confirm/'));
    release(); await returned; await page.waitForLoadState('networkidle');
    expect(s.calls.slice(count).every(c => ['/sis/imports/notices/', '/sis/moodle/grade-imports/notices/'].includes(c.path))).toBe(true);
    await expect(body(page)).not.toContainText(reason); expect(s.errors).toEqual([]);
});
for (const [index, [kind, alter]] of [
    ['invoice', r => ({ ...r, id: id(90) })], ['invoice', r => ({ ...r, bill_id: id(90) })], ['invoice', r => ({ ...r, currency: 'JPY' })],
    ['reprice', r => ({ ...r, id: id(90) })], ['edit', r => ({ ...r, id: id(90) })], ['assignment', r => ({ ...r, scope_id: id(90) })],
].entries()) test(`a mismatched ${kind} source clears private context ${index}`, async ({ page }) => {
    const s = await setup(page, kind); await review(page); s.alter = { [s.stage]: alter }; await button(page, 'Confirm billing decision').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(body(page)).not.toContainText(reason); expect(s.errors).toEqual([]);
});
test('a pending reprice refresh pauses reviews and invalidates an earlier review response', async ({ page }) => {
    const s = await setup(page, 'reprice'); let release; s.gates.review = new Promise(resolve => { release = resolve; });
    await button(page, 'Review billing decision').click(); await expect.poll(() => s.calls.some(c => c.path.endsWith('/reprice/'))).toBe(true);
    s.gates.bill = new Promise(() => {}); await button(page, 'Refresh billing details').click(); await body(page).locator('form').evaluate(f => f.requestSubmit());
    const returned = page.waitForResponse(r => r.url().endsWith('/reprice/')); release(); await returned;
    await expect(button(page, 'Review billing decision')).toBeDisabled(); await expect(button(page, 'Confirm billing decision')).toHaveCount(0);
    expect(s.calls.filter(c => c.path.endsWith('/reprice/'))).toHaveLength(1); expect(s.errors).toEqual([]);
});
test('a completed refresh waits for an earlier review to settle before enabling a new review', async ({ page }) => {
    const s = await setup(page, 'reprice'); let release; s.gates.review = new Promise(resolve => { release = resolve; });
    await button(page, 'Review billing decision').click(); await expect.poll(() => s.calls.some(c => c.path.endsWith('/reprice/'))).toBe(true);
    s.bill.version++; await button(page, 'Refresh billing details').click(); await expect(button(page, 'Refresh billing details')).toBeEnabled();
    await expect(button(page, 'Review billing decision')).toBeDisabled();
    const returned = page.waitForResponse(r => r.url().endsWith('/reprice/')); release(); await returned;
    await expect(button(page, 'Review billing decision')).toBeEnabled(); await expect(button(page, 'Confirm billing decision')).toHaveCount(0);
    await review(page); expect(s.definition.version).toBe(3); expect(s.errors).toEqual([]);
});
test('a changed assignment target ignores the old current-source read', async ({ page }) => {
    const s = await setup(page, 'assignment'); let release; s.gates.assignment = new Promise(resolve => { release = resolve; });
    const started = page.waitForRequest(r => r.url().includes('/assignment/?') && new URL(r.url()).searchParams.get('scope_id') === id(6));
    await body(page).getByLabel('Assignment target', { exact: false }).selectOption(id(6)); await started;
    await body(page).getByLabel('Assignment target', { exact: false }).selectOption(''); const returned = page.waitForResponse(r => r.url().includes('/assignment/?') && new URL(r.url()).searchParams.get('scope_id') === id(6));
    release(); await returned; await expect(body(page).getByLabel('Tuition schedule', { exact: true })).toBeDisabled();
    await expect(button(page, 'Confirm billing decision')).toHaveCount(0); expect(s.errors).toEqual([]);
});
for (const stage of ['bill', 'invoice']) for (const status of [401, 403, 404]) test(`owner ${stage} denial ${status} clears private billing context`, async ({ page }) => {
    const s = await ownerFixture(page); await page.goto('/portal/student/accounts/'); s.faults = { [stage]: status };
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    if (stage === 'invoice') await page.locator('#campus-dialog').getByRole('button', { name: 'Student invoice', exact: true }).click();
    if (status === 401) await expect(page).toHaveURL(/\/login\/$/);
    else await expect(page.locator('#campus-dialog-body')).toContainText('Private workflow details have been cleared');
    await expect(page.locator('#campus-dialog-body')).not.toContainText('Fictional Alex'); expect(s.errors).toEqual([]);
});
for (const stage of ['bill', 'invoice']) test(`a late owner ${stage} reply cannot restore a closed dialog`, async ({ page }) => {
    const s = await ownerFixture(page); await page.goto('/portal/student/accounts/'); let release;
    s.gates = { [stage]: new Promise(resolve => { release = resolve; }) }; await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    if (stage === 'invoice') await page.locator('#campus-dialog').getByRole('button', { name: 'Student invoice', exact: true }).click();
    const path = `/portal/api/tuition/${stage === 'bill' ? 'bills/' + id(2) : 'invoices/' + id(3)}/`; await expect.poll(() => s.calls.includes(path)).toBe(true);
    await page.locator('#campus-dialog').getByRole('button', { name: 'Close details', exact: true }).click();
    const returned = page.waitForResponse(r => new URL(r.url()).pathname === path); release(); await returned; await page.waitForLoadState('networkidle');
    await expect(page.locator('#campus-dialog')).not.toBeVisible(); await expect(page.locator('#campus-dialog-body')).not.toContainText('Fictional Alex'); expect(s.errors).toEqual([]);
});


test('owner bill and invoice reads retry locally with the exact customer scope and restore selection focus', async ({ page }) => {
    const state = await ownerFixture(page);
    const list = page.getByRole('region', { name: 'Tuition and invoices', exact: true });
    const dialog = page.locator('#campus-dialog');
    await page.route('**/portal/api/tuition/bills/', route =>
        route.fulfill({ status: 409, json: { error: 'Fictional private inventory failure' } }), { times: 1 });
    await page.goto('/portal/student/accounts/');
    await list.getByRole('button', { name: 'Retry billing read', exact: true }).press('Enter');
    const open = list.getByRole('button', { name: 'Review term bill', exact: true });
    await expect(open).toBeVisible();
    state.faults = { bill: 409 };
    await open.click();
    await expect(dialog.getByRole('alert')).toContainText('could not be read');
    await expect(dialog.getByRole('button', { name: 'Back', exact: true })).toBeVisible();
    state.faults.bill = null;
    await dialog.getByRole('button', { name: 'Retry billing read', exact: true }).press('Enter');
    state.faults.invoice = 409;
    const invoice = dialog.getByRole('button', { name: 'Student invoice', exact: true });
    await invoice.click();
    await expect(dialog.getByRole('alert')).toContainText('could not be read');
    await expect(dialog.getByRole('link', { name: 'Print invoice' })).toHaveCount(0);
    state.faults.invoice = null;
    await dialog.getByRole('button', { name: 'Retry billing read', exact: true }).press('Enter');
    await expect(dialog.getByRole('link', { name: 'Print invoice' })).toBeVisible();
    await dialog.getByRole('button', { name: 'Back to term bill', exact: true }).press('Enter');
    await expect(invoice).toBeFocused();
    await dialog.getByRole('button', { name: 'Back', exact: true }).press('Enter');
    await expect(open).toBeFocused();
    expect(state.calls.filter(path => path === `/portal/api/tuition/bills/${id(2)}/`)).toHaveLength(3);
    expect(state.calls.filter(path => path === `/portal/api/tuition/invoices/${id(3)}/`)).toHaveLength(2);
    expect(state.errors).toEqual([]);
});

test('owner invoice paging keeps the accepted page through a failed continuation and returns to the exact page', async ({ page }) => {
    const state = await ownerFixture(page);
    const bill = `/portal/api/tuition/bills/${id(2)}/`;
    const after = id(4);
    let failures = 2;
    const reads = [];
    const billData = invoiceRows => ({ id: id(2), student_label: 'Fictional Alex', term_label: 'Fictional August',
        schedule_name: 'Fictional estimate', credits_milli: 0, adjustment_minor: 0,
        tuition_calculation: { bracket: null, rated_milli: 0, variable_minor: 0, quote_minor: 0, covered_minor: 0, increases_minor: 0, reductions_minor: 0, invoiced_minor: 0 },
        currency: 'USD', pending_minor: 1000, lines: [{ key: 'section', name: 'Fictional course', minor: 1000 }], invoices: invoiceRows,
        next_invoice_after: invoiceRows.length === 20 ? after : null });
    await page.route('**' + bill + '**', route => {
        const next = new URL(route.request().url()).searchParams.get('invoice_after');
        reads.push(next);
        if (next && failures-- > 0) { return route.fulfill({ status: 409, json: { error: 'Fictional private failure' } }); }
        const rows = (next ? [3] : Array.from({ length: 20 }, (_, i) => 23 - i)).map(n => ({
            id: id(n), reference: `INV-${id(n)}`, issued_at: '2026-08-10T12:00:00Z', total_minor: 30000,
        }));
        return route.fulfill({ json: billData(rows) });
    });
    let changes = 0;
    page.on('request', request => { if (request.method() === 'POST' && request.url().includes('/tuition/')) changes++; });
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    const dialog = page.locator('#campus-dialog');
    const invoices = dialog.getByRole('button', { name: 'Student invoice', exact: true });
    await expect(invoices).toHaveCount(20);
    await dialog.getByRole('button', { name: 'Next page', exact: true }).click();
    await expect(dialog.getByRole('alert')).toContainText('could not be read');
    await expect(invoices).toHaveCount(20);
    await expect(invoices.first()).toBeDisabled();
    await dialog.getByRole('button', { name: 'Keep the last loaded billing view', exact: true }).press('Enter');
    await expect(invoices.first()).toBeEnabled();
    expect(reads).toEqual([null, after]);
    await dialog.getByRole('button', { name: 'Next page', exact: true }).click();
    await dialog.getByRole('button', { name: 'Retry billing read', exact: true }).press('Enter');
    await expect(invoices).toHaveCount(1);
    await invoices.click();
    await expect(dialog.getByRole('link', { name: 'Print invoice' })).toBeVisible();
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page }).include('#campus-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await dialog.evaluate(node => node.scrollWidth <= node.clientWidth + 1)).toBe(true);
    await dialog.getByRole('button', { name: 'Back to term bill', exact: true }).press('Enter');
    await expect(invoices).toHaveCount(1);
    await expect(invoices).toBeFocused();
    await dialog.getByRole('button', { name: 'Previous page', exact: true }).click();
    await expect(invoices).toHaveCount(20);
    expect(reads).toEqual([null, after, after, after, after, null]);
    expect(changes).toBe(0);
    expect(state.errors).toEqual([]);
});

test('the owner reader suppresses print and clears the term-bill inventory after a mismatched invoice reply', async ({ page }) => {
    const state = await ownerFixture(page);
    state.alter = { invoice: data => ({ ...data, bill_id: id(9) }) };
    await page.goto('/portal/student/accounts/');
    const bill = page.getByRole('button', { name: 'Review term bill', exact: true });
    await bill.click();
    const dialog = page.locator('#campus-dialog');
    await dialog.getByRole('button', { name: 'Student invoice', exact: true }).click();
    await expect(dialog.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(dialog.getByRole('link', { name: 'Print invoice' })).toHaveCount(0);
    await expect(dialog.getByText('Fictional Alex', { exact: true })).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click();
    await expect(bill).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Refresh balances and accounts', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});

test('an inconsistent pending total clears the owner bill before invoice selection', async ({ page }) => {
    const state = await ownerFixture(page);
    state.alter = { bill: data => ({ ...data, pending_minor: 999 }) };
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    const dialog = page.locator('#campus-dialog');
    await expect(dialog.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(dialog.getByRole('button', { name: 'Student invoice', exact: true })).toHaveCount(0);
    await expect(dialog).not.toContainText('Fictional course');
    expect(state.errors).toEqual([]);
});

test('a bracket that excludes the registered credits blocks staff invoice review', async ({ page }) => {
    const state = await fixture(page);
    state.bill.tuition_calculation.bracket.through_milli = 2999;
    await button(page, 'Review term bill').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(button(page, 'Review and issue invoice')).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('the owner cannot print a credit fee with a mismatched recorded rate', async ({ page }) => {
    const state = await ownerFixture(page);
    state.alter = { invoice: data => ({ ...data, lines: [{
        key: 'credit:' + id(4) + ':' + id(5), name: 'Fictional fee', minor: 30000, quoted_minor: 30000,
        credit_fee: { credits_milli: 3000, rate_minor: 9999, base_minor: 30000 },
    }] }) };
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    const dialog = page.locator('#campus-dialog');
    await dialog.getByRole('button', { name: 'Student invoice', exact: true }).click();
    await expect(dialog.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(dialog.getByRole('link', { name: 'Print invoice' })).toHaveCount(0);
    await expect(dialog).not.toContainText('Fictional fee');
    expect(state.errors).toEqual([]);
});

test('inconsistent invoiced tuition clears the owner bill before invoice selection', async ({ page }) => {
    const state = await ownerFixture(page);
    state.alter = { bill: data => ({ ...data, tuition_calculation: {
        ...data.tuition_calculation, covered_minor: 10000, reductions_minor: 2000, invoiced_minor: 9000,
    }, adjustment_minor: 10000 }) };
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    const dialog = page.locator('#campus-dialog');
    await expect(dialog.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(dialog.getByRole('button', { name: 'Student invoice', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('unsupported adjustments without reviewed tuition clear staff invoice actions', async ({ page }) => {
    const state = await fixture(page);
    Object.assign(state.bill.tuition_calculation, { increases_minor: 500, invoiced_minor: 500 });
    await button(page, 'Review term bill').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(button(page, 'Review and issue invoice')).toHaveCount(0);
    expect(state.errors).toEqual([]);
});
