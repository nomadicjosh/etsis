const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, ownerFixture, id } = require('./support/tuition-refund-fixture.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional private invoice refund evidence.';
async function setup(page, kind) {
    const state = await fixture(page);
    if (['approve', 'decline'].includes(kind)) {
        await button(page, 'Tuition refund credits').click(); await button(page, 'View refund credit').click();
        await button(page, kind === 'approve' ? 'Review credit approval' : 'Review decline').click();
        if (kind === 'approve') await body(page).getByLabel('Amount to credit', { exact: false }).fill('125');
    } else if (kind === 'assignment') {
        await button(page, 'Tuition schedules').click(); await button(page, 'Set schedule refund default').click();
        await body(page).getByLabel('How to handle refunds', { exact: false }).selectOption('policy');
        await body(page).getByLabel('Refund policy', { exact: true }).selectOption(id(3));
    } else {
        await button(page, 'Refund policies').click(); await button(page, kind === 'new' ? 'Create refund policy' : 'Edit refund policy').click();
        await body(page).getByLabel('Policy name', { exact: false }).fill('Fictional retained policy draft');
        await body(page).getByLabel('Invoiced flat term fees (prorated by original credits)', { exact: true }).check();
        await body(page).getByLabel('Credit percentage', { exact: false }).fill('50');
    }
    await body(page).getByLabel('Reason for this refund decision', { exact: false }).fill(reason);
    state.stage = ['approve', 'decline'].includes(kind) ? 'case' : kind === 'assignment' ? 'assignment' : 'policy';
    return state;
}
async function review(page) { await button(page, 'Review refund decision').click(); await expect(button(page, 'Confirm refund decision')).toBeVisible(); }
for (const kind of ['approve', 'decline', 'policy', 'new', 'assignment']) {
    for (const accepted of [false, true]) test(`${kind} retains its exact original confirmation through ${accepted ? 'accepted-command current-read conflict' : 'uncertain command'} and keyboard recovery`, async ({ page }) => {
        const state = await setup(page, kind); await review(page); state.faults[accepted ? state.stage : 'commit'] = accepted ? 409 : 503;
        await button(page, 'Confirm refund decision').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
        await expect(body(page).getByLabel('Reason for this refund decision', { exact: false })).toBeDisabled();
        await expect(button(page, 'Refresh refund details')).toBeDisabled();
        await page.keyboard.press('Escape'); await page.getByRole('button', { name: 'Close record', exact: true }).click();
        await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('[data-workspace="people"]').first().dispatchEvent('click'); await expect(retry).toBeVisible();
        await page.setViewportSize({ width: 320, height: 1000 });
        const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
        await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
        expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        if (kind === 'approve' && accepted) { await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-invoice-refund-recovery.png' }); }
        state.faults = {}; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
        const commits = state.calls.filter(c => c.path.endsWith('/confirm/')); expect(commits).toHaveLength(2); expect(commits[1].data).toEqual(commits[0].data);
        expect(state.errors).toEqual([]);
    });
    test(`${kind} keeps its refused draft through a failed fresh read and obtains a new proof`, async ({ page }) => {
        const state = await setup(page, kind); await review(page); state.faults.commit = 409;
        await button(page, 'Confirm refund decision').click(); await expect(button(page, 'Confirm refund decision')).toBeDisabled();
        state.faults[state.stage === 'policy' && kind === 'new' ? 'choices' : state.stage] = 503;
        await button(page, 'Refresh refund details').click(); await expect(button(page, 'Refresh refund details')).toBeEnabled();
        await expect(body(page)).toContainText(reason); await expect(button(page, 'Confirm refund decision')).toBeDisabled();
        await expect(button(page, 'Review refund decision')).toBeDisabled();
        state.faults = {}; state.version++; state.policy.version++;
        await button(page, 'Refresh refund details').click(); await expect(button(page, 'Review refund decision')).toBeEnabled();
        await expect(body(page).getByLabel('Reason for this refund decision', { exact: false })).toHaveValue(reason);
        if (kind === 'approve') await expect(body(page).getByLabel('Amount to credit', { exact: false })).toHaveValue('125');
        if (kind === 'decline') await expect(body(page).getByLabel('Amount to credit', { exact: false })).toHaveJSProperty('readOnly', true);
        if (kind === 'assignment') await expect(body(page).getByLabel('Refund policy', { exact: true })).toHaveValue(id(3));
        if (['policy', 'new'].includes(kind)) await expect(body(page).getByLabel('Invoiced flat term fees (prorated by original credits)', { exact: true })).toBeChecked();
        await review(page); await button(page, 'Confirm refund decision').click(); await expect(button(page, 'Confirm refund decision')).toHaveCount(0);
        const commits = state.calls.filter(c => c.path.endsWith('/confirm/')); expect(commits[1].data).not.toEqual(commits[0].data); expect(state.errors).toEqual([]);
    });
    test(`${kind} clears private context after required current access is denied`, async ({ page }) => {
        const state = await setup(page, kind); await review(page); state.faults[state.stage] = 403;
        await button(page, 'Confirm refund decision').click(); await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText(reason); await expect(body(page).getByRole('textbox')).toHaveCount(0); expect(state.errors).toEqual([]);
    });
}
for (const kind of ['approve', 'policy']) test(`a late ${kind} command cannot read or reopen a replaced task`, async ({ page }) => {
    const state = await setup(page, kind); await review(page); let release;
    state.gates.commit = new Promise(resolve => { release = resolve; });
    await button(page, 'Confirm refund decision').click(); await expect.poll(() => state.calls.some(c => c.path.endsWith('/confirm/'))).toBe(true);
    const reads = state.calls.length; await body(page).evaluate(e => e.replaceChildren());
    const returned = page.waitForResponse(r => r.url().endsWith('/confirm/')); release(); await returned; await page.waitForLoadState('networkidle');
    expect(state.calls.slice(reads).every(c => ['/sis/imports/notices/', '/sis/moodle/grade-imports/notices/'].includes(c.path))).toBe(true); await expect(body(page)).not.toContainText(reason); expect(state.errors).toEqual([]);
});
test('a fresh case read pauses new reviews and ignores an earlier pending review', async ({ page }) => {
    const state = await setup(page, 'approve'); let release;
    state.gates.review = new Promise(resolve => { release = resolve; });
    await button(page, 'Review refund decision').click(); await expect.poll(() => state.calls.some(c => c.path.endsWith('/review/'))).toBe(true);
    state.gates.case = new Promise(() => {}); await button(page, 'Refresh refund details').click();
    await body(page).locator('form').evaluate(form => form.requestSubmit());
    const returned = page.waitForResponse(r => r.url().endsWith('/review/')); release(); await returned; await page.waitForLoadState('domcontentloaded');
    await expect(button(page, 'Confirm refund decision')).toHaveCount(0);
    await expect(button(page, 'Review refund decision')).toBeDisabled();
    expect(state.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(1); expect(state.errors).toEqual([]);
});
test('assignment revision retains a later-page policy without duplicating its choice', async ({ page }) => {
    const state = await setup(page, 'assignment'); state.paged = true;
    await button(page, 'Refresh refund details').click(); await expect(button(page, 'Review refund decision')).toBeEnabled();
    await button(page, 'Next page').click(); await body(page).getByLabel('Refund policy', { exact: true }).selectOption(id(13));
    await review(page); state.faults.commit = 409; await button(page, 'Confirm refund decision').click();
    await expect(button(page, 'Confirm refund decision')).toBeDisabled(); state.faults = {};
    await button(page, 'Refresh refund details').click(); await expect(button(page, 'Review refund decision')).toBeEnabled();
    await expect(body(page).getByLabel('Refund policy', { exact: true })).toHaveValue(id(13));
    await button(page, 'Next page').click(); await expect(body(page).locator(`option[value="${id(13)}"]`)).toHaveCount(1);
    await review(page); expect(state.review.policy_id).toBe(id(13)); expect(state.errors).toEqual([]);
});
for (const [index, [kind, alter]] of [
    ['approve', r => ({ ...r, id: id(90) })], ['approve', r => ({ ...r, bill_id: id(90) })],
    ['approve', r => ({ ...r, currency: 'JPY' })], ['policy', r => ({ ...r, id: id(90) })],
    ['assignment', r => ({ ...r, scope_id: id(90) })],
].entries()) test(`a mismatched required refund source clears private context ${kind} ${index}`, async ({ page }) => {
    const state = await setup(page, kind); await review(page); state.alter = { [state.stage]: alter };
    await button(page, 'Confirm refund decision').click(); await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText(reason); expect(state.errors).toEqual([]);
});
for (const stage of ['list', 'detail']) for (const status of [401, 403, 404]) test(`owner ${stage} denial ${status} clears its private refund reader`, async ({ page }) => {
    const state = await ownerFixture(page); await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    state.faults = { [stage]: status }; await page.getByRole('button', { name: 'Withdrawal credits', exact: true }).click();
    if (stage === 'detail') await page.getByRole('button', { name: 'View refund credit', exact: true }).click();
    const dialog = page.locator('#campus-dialog-body');
    if (status === 401) await expect(page).toHaveURL(/\/login\/$/);
    else await expect(dialog).toContainText('Private workflow details have been cleared');
    await expect(dialog).not.toContainText('Fictional Student'); await expect(dialog).not.toContainText('Fictional private denial detail'); expect(state.errors).toEqual([]);
});
for (const stage of ['list', 'detail']) test(`a late owner ${stage} cannot reopen a closed refund reader`, async ({ page }) => {
    const state = await ownerFixture(page); await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click(); let release;
    state.gates = { [stage]: new Promise(resolve => { release = resolve; }) };
    await page.getByRole('button', { name: 'Withdrawal credits', exact: true }).click();
    if (stage === 'detail') await page.getByRole('button', { name: 'View refund credit', exact: true }).click();
    const path = `/portal/api/tuition/refunds/${stage === 'detail' ? id(1) + '/' : ''}`;
    await expect.poll(() => state.calls.includes(path)).toBe(true);
    await page.locator('#campus-dialog').getByRole('button', { name: 'Close details', exact: true }).click();
    const returned = page.waitForResponse(r => new URL(r.url()).pathname === path); release(); await returned; await page.waitForLoadState('networkidle');
    await expect(page.locator('#campus-dialog')).not.toBeVisible(); await expect(page.locator('#campus-dialog-body')).not.toContainText('Fictional Student'); expect(state.errors).toEqual([]);
});

test('owner withdrawal credit continuation retries its bill and cursor and restores the selected row', async ({ page }) => {
    const state = await ownerFixture(page);
    const calls = [];
    let interrupt = true;
    const item = n => ({ id: id(n), bill_id: id(2), status: 'approved', currency: 'USD',
        student_label: 'Fictional Owner', section_label: 'Fictional section ' + n, term_label: 'Fictional term',
        policy_name: 'Fictional policy', anchor_on: '2026-08-01', effective_on: '2026-08-20', basis_points: 5000,
        decision_minor: 8000, lines: [{ name: 'Fictional tuition', original_minor: 20000, eligible_minor: 20000,
            offset_minor: 0, available_minor: 20000, minor: 10000, approved_minor: 8000 }] });
    await page.route('**/portal/api/tuition/refunds/?*', route => {
        const query = new URL(route.request().url()).searchParams;
        const cursor = query.get('after');
        calls.push({ bill: query.get('bill_id'), cursor });
        if (cursor && interrupt) {
            interrupt = false;
            return route.fulfill({ status: 409, json: { error: 'Fictional private trace' } });
        }
        return route.fulfill({ json: { bill_id: query.get('bill_id'), after: cursor, items: cursor ? [item(40)] : Array.from({ length: 20 }, (_, n) => item(20 + n)),
            next_after: cursor ? null : id(39) } });
    });
    await page.route(`**/portal/api/tuition/refunds/${id(40)}/`, route => route.fulfill({ json: item(40) }));
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    const dialog = page.locator('#campus-dialog');
    await dialog.getByRole('button', { name: 'Withdrawal credits', exact: true }).click();
    const cases = dialog.getByRole('button', { name: 'View refund credit', exact: true });
    await expect(cases).toHaveCount(20);
    await dialog.getByRole('button', { name: 'Next page', exact: true }).click();
    await expect(dialog.getByRole('alert')).toContainText('could not be read');
    await expect(cases.first()).toBeDisabled();
    await dialog.getByRole('button', { name: 'Retry billing read', exact: true }).press('Enter');
    await expect(cases).toHaveCount(1);
    await cases.click();
    await expect(dialog).toContainText('$80.00');
    await expect(dialog).toContainText('Approved for this charge');
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page }).include('#campus-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await dialog.evaluate(node => node.scrollWidth <= node.clientWidth + 1)).toBe(true);
    await dialog.getByRole('button', { name: 'Back to withdrawal credits', exact: true }).press('Enter');
    await expect(cases).toBeFocused();
    await dialog.getByRole('button', { name: 'Previous page', exact: true }).press('Enter');
    await expect(cases).toHaveCount(20);
    expect(calls).toEqual([null, id(39), id(39), id(39), null].map(cursor => ({ bill: id(2), cursor })));
    expect(state.errors).toEqual([]);
});

for (const mismatch of [{ bill_id: id(50) }, { after: id(50) }]) {
    test(`owner withdrawal credits reject an empty page for a different ${Object.keys(mismatch)[0]}`, async ({ page }) => {
        const state = await ownerFixture(page);
        state.alter = { list: data => ({ ...data, ...mismatch, items: [] }) };
        await page.goto('/portal/student/accounts/');
        await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
        const dialog = page.locator('#campus-dialog');
        await dialog.getByRole('button', { name: 'Withdrawal credits', exact: true }).click();
        await expect(dialog.getByRole('alert')).toContainText('Private workflow details have been cleared');
        await expect(dialog.getByRole('button', { name: 'View refund credit', exact: true })).toHaveCount(0);
        expect(state.errors).toEqual([]);
    });
}

for (const mismatch of ['bill', 'amount', 'policy calculation', 'offset', 'available charge']) test(`owner refund detail rejects a mismatched ${mismatch}`, async ({ page }) => {
    const state = await ownerFixture(page);
    state.alter = { detail: data => {
        if (mismatch === 'bill') return { ...data, bill_id: id(50) };
        if (mismatch === 'amount') return { ...data, decision_minor: 14000 };
        const patch = { 'policy calculation': { eligible_minor: 25000 }, offset: { offset_minor: 1 },
            'available charge': { available_minor: 14999 } }[mismatch];
        return { ...data, lines: [{ ...data.lines[0], ...patch }] };
    } };
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    const dialog = page.locator('#campus-dialog');
    await dialog.getByRole('button', { name: 'Withdrawal credits', exact: true }).click();
    await dialog.getByRole('button', { name: 'View refund credit', exact: true }).click();
    await expect(dialog.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(dialog).not.toContainText('Fictional Student');
    await expect(dialog).not.toContainText('Approved for this charge');
    await expect(dialog.getByRole('button', { name: 'Review credit approval', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});


test('owner distinguishes an explicitly approved zero from a pending decision', async ({ page }) => {
    const state = await ownerFixture(page);
    state.alter = { detail: data => ({ ...data, decision_minor: 0,
        lines: data.lines.map(line => ({ ...line, approved_minor: 0 })) }) };
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    const dialog = page.locator('#campus-dialog');
    await dialog.getByRole('button', { name: 'Withdrawal credits', exact: true }).click();
    await dialog.getByRole('button', { name: 'View refund credit', exact: true }).click();
    await expect(dialog).toContainText('Credit approved');
    const amount = dialog.locator('dt').filter({ hasText: 'Approved for this charge' }).locator('xpath=following-sibling::dd[1]');
    await expect(amount).toHaveText('$0.00');
    expect(state.errors).toEqual([]);
});

test('the owner can distinguish an earlier credit from a lower available limit at review', async ({ page }) => {
    const state = await ownerFixture(page);
    state.alter = { detail: data => ({ ...data, lines: [{ ...data.lines[0], original_minor: 50000,
        eligible_minor: 40000, offset_minor: 2500, available_minor: 15000 }] }) };
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    const dialog = page.locator('#campus-dialog');
    await dialog.getByRole('button', { name: 'Withdrawal credits', exact: true }).press('Enter');
    await dialog.getByRole('button', { name: 'View refund credit', exact: true }).press('Enter');
    const value = label => dialog.getByText(label, { exact: true }).locator('xpath=following-sibling::dd[1]');
    await expect(value('Original invoice charge')).toHaveText('$500.00');
    await expect(value('Eligible amount for this withdrawal')).toHaveText('$400.00');
    await expect(value('Amount at the policy rate')).toHaveText('$200.00');
    await expect(value('Earlier credit counted toward this amount')).toHaveText('$25.00');
    await expect(value('Available when this proposal was calculated')).toHaveText('$150.00');
    await expect(value('Proposed for this charge')).toHaveText('$150.00');
    await expect(value('Approved for this charge')).toHaveText('$125.00');
    expect(await dialog.evaluate(root => root.scrollWidth <= root.clientWidth + 1)).toBeTruthy();
    expect(state.errors).toEqual([]);
});

for (const mismatch of ['case', 'action', 'source', 'amount']) {
    test('finance cannot confirm a credit review with a changed ' + mismatch, async ({ page }) => {
        const state = await setup(page, 'approve');
        await expect(body(page)).toContainText('Eligible amount for this withdrawal');
        await expect(body(page)).toContainText('Amount at the policy rate');
        state.alter = { review: data => {
            const decision = structuredClone(data);
            if (mismatch === 'case') decision.definition.case_id = id(77);
            if (mismatch === 'action') decision.definition.action = 'decline';
            if (mismatch === 'source') decision.definition.lines[0].source_id = id(77);
            if (mismatch === 'amount') decision.definition.lines[0].minor--;
            return decision;
        } };
        await button(page, 'Review refund decision').click();
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(button(page, 'Confirm refund decision')).toHaveCount(0);
        await expect(body(page)).not.toContainText('Fictional tuition');
        expect(state.calls.filter(call => call.path.endsWith('/confirm/'))).toEqual([]);
        expect(state.errors).toEqual([]);
    });
}

test('finance returns to the selected credit after a failed continuation and detects a resolved request', async ({ page }) => {
    const state = await fixture(page);
    const sample = { student_id: id(71), term_id: id(72), bill_id: id(2), status: 'pending',
        student_label: 'Fictional Student', section_label: 'Fictional course', effective_on: '2026-08-20', currency: 'USD' };
    const cursors = [];
    let resolved = false;
    await page.route('**/sis/tuition/refunds/?*', route => {
        const after = new URL(route.request().url()).searchParams.get('after');
        cursors.push(after);
        if (cursors.length === 2) return route.fulfill({ status: 503, json: { error: 'Unavailable' } });
        const items = !after ? Array.from({ length: 20 }, (_, i) => ({ ...sample, id: id(i + 1) }))
            : resolved ? [] : [{ ...sample, id: id(21) }];
        return route.fulfill({ json: { after, items, bill_id: null, next_after: after ? null : id(20) } });
    });
    await page.route('**/sis/tuition/refunds/' + id(21) + '/', route => route.fulfill({ json: {
        ...sample, id: id(21), version: 7, term_label: 'Fictional term', policy_name: 'Fictional policy',
        anchor_on: '2026-08-01', basis_points: 5000, decision_minor: null, lines: [{ source_id: id(4),
            invoice_id: id(5), name: 'Fictional tuition', original_minor: 30000, eligible_minor: 30000,
            offset_minor: 0, available_minor: 30000, minor: 15000, approved_minor: null }],
    } }));
    await button(page, 'Tuition refund credits').click();
    const cases = button(page, 'View refund credit');
    await expect(cases).toHaveCount(20);
    await button(page, 'Next page').press('Enter');
    await expect(body(page).getByRole('alert')).toBeFocused();
    await expect(cases).toHaveCount(0);
    await button(page, 'Retry withdrawal credits').press('Enter');
    await expect(cases).toHaveCount(1);
    for (resolved of [false, true]) {
        await cases.press('Enter');
        await expect(body(page)).toContainText('Eligible amount for this withdrawal');
        await button(page, 'Back').press('Enter');
        if (!resolved) await expect(cases).toBeFocused();
    }
    await expect(body(page)).toContainText('That withdrawal credit is no longer on this page.');
    await expect(cases).toHaveCount(0);
    await button(page, 'Previous page').press('Enter');
    await expect(cases).toHaveCount(20);
    expect(cursors).toEqual([null, id(20), id(20), id(20), id(20), null]);
    expect(state.errors).toEqual([]);
});

test('finance clears a mismatched continuation before offering a privacy check', async ({ page }) => {
    const state = await fixture(page);
    state.alter = { list: data => data.items?.[0]?.bill_id ? { ...data, next_after: id(77) } : data };
    await button(page, 'Tuition refund credits').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Fictional Student');
    await expect(button(page, 'Next page')).toHaveCount(0);
    await expect(body(page).getByRole('button', { name: /^Check directory privacy/ })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});
