const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, feeId } = require('./support/service-fee-fixture.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional private fee decision evidence.';
const actions = { payment: 'Record received payment', waive: 'Review fee waiver', void_waiver: 'Correct a mistaken waiver', refund: 'Record completed refund', credit: 'Move to student account' };
const accountId = id(30);
async function open(page, state, stage = 'detail') {
    await page.goto('/admin/workspace/people/');
    await page.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await page.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Applicant', exact: true }).click();
    await recordAction(page, 'Application and transcript fees');
    if (stage === 'page') return;
    await button(page, 'View fee').click();
    if (!state.faults.current && !state.gates.current && !state.faults.history) await expect(button(page, 'Review fee waiver').or(button(page, 'Record completed refund')).or(button(page, 'Correct a mistaken waiver')).first()).toBeVisible();
}
async function setup(page, action) {
    const s = await fixture(page, 'transcript');
    if (action === 'void_waiver') {
        s.cleared = true;
        s.waived = true;
        s.waiverId = id(8);
        s.version = 2;
    }
    if (['refund', 'credit'].includes(action)) {
        s.cleared = true; s.netMinor = 2500;
        s.payments = [{ payment_id: id(7), minor: 2500, currency: 'USD', method: 'cash', reference: 'Fictional original receipt.' }];
        s.creditAccounts = [{ id: accountId, term_id: id(31), term_code: '26/FA' }];
    }
    await open(page, s); await button(page, actions[action]).click();
    if (['payment', 'refund', 'credit'].includes(action)) {
        await body(page).getByLabel('Amount', { exact: false }).fill('10');
        if (action === 'payment') await body(page).getByLabel('Payment method', { exact: false }).selectOption('check');
        else await body(page).locator('select[name="payment_id"]').selectOption(id(7));
        if (action === 'credit') await body(page).locator('select[name="account_id"]').selectOption(accountId);
        else await body(page).getByLabel(action === 'payment' ? 'Receipt reference' : 'Completed refund reference', { exact: false }).fill('Fictional retained reference.');
    }
    await body(page).getByLabel('Reason', { exact: false }).fill(reason); return s;
}
async function review(page) {
    await button(page, 'Review decision').click(); await expect(button(page, 'Confirm decision')).toBeVisible();
}
for (const action of Object.keys(actions)) {
    for (const accepted of [false, true]) test(`${action} retains the original confirmation through ${accepted ? 'an accepted command and failed current read' : 'an uncertain command'} and protects keyboard recovery`, async ({ page }) => {
        const s = await setup(page, action); await review(page);
        s.faults[accepted ? 'current' : 'confirm'] = accepted ? 409 : 503;
        await button(page, 'Confirm decision').click();
        const retry = button(page, accepted ? 'Reload current fee' : 'Retry original request');
        await expect(retry).toBeEnabled();
        await expect(button(page, 'Back to fee')).toBeDisabled();
        await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('#record-drawer .btn-close').click(); await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('[data-workspace="students"]').first().dispatchEvent('click');
        await expect(retry).toBeVisible();
        expect(new URL(page.url()).pathname).toBe('/admin/workspace/people/');
        await page.setViewportSize({ width: 320, height: 1000 });
        const normal = await page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate((e, size) => e.style.setProperty('font-size', `${size * 2}px`, 'important'), normal);
        await expect.poll(() => page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBe(normal * 2);
        expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        if (action === 'refund' && accepted) {
            await retry.scrollIntoViewIfNeeded();
            await page.screenshot({ path: '/tmp/etsis-service-fee-recovery.png', fullPage: true });
        }
        s.faults = {};
        await retry.focus(); await page.keyboard.press('Enter');
        await expect(retry).toHaveCount(0);
        const commits = s.calls.filter(c => c.path.endsWith('/confirm/'));
        expect(commits).toHaveLength(accepted ? 1 : 2);
        if (!accepted) expect(commits[1].data).toEqual(commits[0].data);
        expect(s.receipts.size).toBe(1); expect(s.version).toBe(action === 'void_waiver' ? 3 : 2); expect(s.errors).toEqual([]);
    });
    test(`${action} checks the exact saved decision and reloads without another confirmation`, async ({ page }) => {
        const s = await setup(page, action);
        await review(page);
        s.faults.confirm = 503;
        await button(page, 'Confirm decision').click();
        const check = button(page, 'Check recorded fee decision');
        await check.press('Enter');
        await expect(body(page)).toContainText('Could not verify this decision');
        const [commit] = s.calls.filter(c => c.path.endsWith('/confirm/'));
        expect(commit.data).not.toHaveProperty('summary');
        s.receipts.add(commit.data.operation_id);
        s.wrongReceipt = true;
        await check.press('Enter');
        await expect(body(page)).toContainText('Could not verify this decision');
        await expect(button(page, 'Back to fee')).toBeDisabled();
        s.wrongReceipt = false;
        await check.press('Enter');
        const reload = button(page, 'Reload current fee');
        await expect(reload).toBeEnabled();
        await expect(check).toBeHidden();
        s.version++;
        await reload.press('Enter');
        await expect(reload).toHaveCount(0);
        expect(s.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(1);
        expect(s.calls.filter(c => c.path.endsWith('/receipt/')).map(c => c.data))
            .toEqual([commit.data, commit.data, commit.data]);
    });
    test(`${action} clears the pending review when receipt access ends`, async ({ page }) => {
        const s = await setup(page, action);
        await review(page);
        s.faults = { confirm: 503, receipt: 403 };
        await button(page, 'Confirm decision').click();
        await button(page, 'Check recorded fee decision').click();
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText(reason);
        await expect(button(page, 'Retry original request')).toHaveCount(0);
        await page.keyboard.press('Escape');
        await expect(page.locator('#record-drawer')).toBeHidden();
    });
    test(`${action} requires a fresh review after definite refusal and preserves the draft through failed refresh`, async ({ page }) => {
        const s = await setup(page, action); await review(page); s.faults.confirm = 409;
        await button(page, 'Confirm decision').click(); await expect(button(page, 'Confirm decision')).toBeDisabled();
        s.faults.current = 503; await button(page, 'Back to fee').click();
        await expect(body(page)).toContainText(reason); await expect(button(page, 'Confirm decision')).toBeDisabled();
        delete s.faults.current; await button(page, 'Back to fee').click();
        await expect(body(page).getByLabel('Reason', { exact: false })).toHaveValue(reason);
        if (['payment', 'refund', 'credit'].includes(action)) {
            await expect(body(page).getByLabel('Amount', { exact: false })).toHaveValue('10.00');
            if (action === 'credit') await expect(body(page).locator('select[name="account_id"]')).toHaveValue(accountId);
            else await expect(body(page).getByLabel(action === 'payment' ? 'Receipt reference' : 'Completed refund reference', { exact: false })).toHaveValue('Fictional retained reference.');
            if (action === 'payment') await expect(body(page).getByLabel('Payment method', { exact: false })).toHaveValue('check');
            else await expect(body(page).locator('select[name="payment_id"]')).toHaveValue(id(7));
        }
        await review(page); delete s.faults.confirm; await button(page, 'Confirm decision').click();
        await expect(button(page, 'Confirm decision')).toHaveCount(0);
        const commits = s.calls.filter(c => c.path.endsWith('/confirm/'));
        expect(commits[1].data.operation_id).not.toBe(commits[0].data.operation_id); expect(s.receipts.size).toBe(1);
    });
    for (const stage of ['review', 'current']) test(`${action} clears private comparisons on denied ${stage}`, async ({ page }) => {
        const s = await setup(page, action);
        if (stage === 'current') await review(page);
        s.faults[stage] = 403; await button(page, stage === 'review' ? 'Review decision' : 'Confirm decision').click();
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText(reason); await expect(body(page)).not.toContainText('Fictional original receipt.');
        await expect(body(page).getByRole('textbox')).toHaveCount(0); expect(s.errors).toEqual([]);
    });
    for (const stage of ['review', 'confirm']) test(`${action} ignores a late ${stage} after task teardown`, async ({ page }) => {
        const s = await setup(page, action); if (stage === 'confirm') await review(page);
        let release; s.gates[stage] = new Promise(resolve => { release = resolve; });
        const beforeReads = s.calls.filter(c => c.path === `/sis/service-fees/${feeId}/`).length;
        await button(page, stage === 'review' ? 'Review decision' : 'Confirm decision').click();
        await expect.poll(() => s.calls.some(c => c.path.endsWith(`/${stage}/`))).toBe(true);
        if (stage === 'review') await expect(body(page).getByLabel('Reason', { exact: false })).toBeDisabled();
        await body(page).evaluate(e => e.replaceChildren());
        const returned = page.waitForResponse(r => r.url().endsWith(`/${stage}/`)); release(); await returned;
        await page.waitForLoadState('networkidle');
        await expect(button(page, 'Confirm decision')).toHaveCount(0); await expect(body(page)).not.toContainText(reason);
        expect(s.calls.filter(c => c.path === `/sis/service-fees/${feeId}/`)).toHaveLength(beforeReads); expect(s.errors).toEqual([]);
    });
}
for (const stage of ['page', 'current']) test(`late initial ${stage} cannot reopen the fee drawer`, async ({ page }) => {
    const s = await fixture(page); let release;
    s.gates[stage] = new Promise(resolve => { release = resolve; }); await open(page, s, stage === 'page' ? 'page' : 'detail');
    await expect.poll(() => s.calls.some(c => c.path.endsWith(stage === 'page' ? '/service-fees/page/' : `/${feeId}/`))).toBe(true);
    await page.locator('#record-drawer .btn-close').click(); await expect(page.locator('#record-drawer')).not.toBeVisible();
    const returned = page.waitForResponse(r => r.url().endsWith(stage === 'page' ? '/service-fees/page/' : `/${feeId}/`));
    release(); await returned; await page.waitForLoadState('networkidle');
    await expect(page.locator('#record-drawer')).not.toBeVisible(); expect(s.errors).toEqual([]);
});
test('denied initial fee page and private history clear the remaining financial summary', async ({ page }) => {
    const s = await fixture(page); s.faults.page = 403; await open(page, s, 'page');
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    s.faults = { history: 403 }; await open(page, s, 'detail');
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Fictional <b>program</b>');
    await expect(button(page, 'Review fee waiver')).toHaveCount(0); expect(s.errors).toEqual([]);
});

test('only receipts with remaining money can be selected and a stale refund cannot change sources', async ({ page }) => {
    const s = await fixture(page, 'transcript');
    s.payments = [7, 8, 9, 10].map(n => ({ payment_id: id(n), minor: 1000, currency: 'USD', method: 'cash' }));
    s.refunds = [{ payment_id: id(7), minor: 1000 }, { payment_id: id(9), minor: 200 }, { payment_id: id(9), minor: 300 }];
    s.bankReturns = [{ payment_id: id(8), minor: 1000 }];
    s.netMinor = 1500;
    await open(page, s);
    await button(page, actions.refund).click();
    const select = body(page).locator('select[name="payment_id"]');
    expect(await select.evaluate(e => Array.from(e.options, o => o.value).filter(Boolean))).toEqual([id(9), id(10)]);
    const amount = body(page).locator('[name="minor"]');
    await select.selectOption(id(10));
    await expect(amount).toHaveAttribute('max', '10.00');
    await select.selectOption(id(9));
    await expect(amount).toHaveAttribute('max', '5.00');
    await amount.fill('5');
    await body(page).getByLabel('Completed refund reference', { exact: false }).fill('Fictional external refund');
    await body(page).getByLabel('Reason', { exact: false }).fill(reason);
    await review(page);
    s.refunds.push({ payment_id: id(9), minor: 500 });
    s.netMinor = 1000;
    s.version++;
    s.faults.confirm = 409;
    await button(page, 'Confirm decision').click();
    await button(page, 'Back to fee').click();
    await expect(body(page).getByRole('alert')).toContainText('original receipt is no longer available');
    await expect(select).toHaveCount(0);
    await expect(button(page, 'Review decision')).toHaveCount(0);
    await button(page, 'Back to fee').press('Enter');
    await button(page, actions.refund).click();
    expect(await select.evaluate(e => Array.from(e.options, o => o.value).filter(Boolean))).toEqual([id(10)]);
    await expect(amount).toHaveValue('');
});

test('staff retry the selected fee list and earlier history without repeating a financial operation', async ({ page }) => {
    const s = await fixture(page);
    s.faults.page = 503;
    await open(page, s, 'page');
    const retry = button(page, 'Retry fee read');
    await expect(retry).toBeVisible();
    s.faults = {};
    s.historyPages = true;
    await retry.press('Enter');
    await button(page, 'View fee').click();
    const list = body(page).locator('[data-fee-history]');
    await expect(list.locator('p.border-top')).toHaveCount(20);
    s.faults.history = 503;
    await button(page, 'Earlier decisions').press('Enter');
    await expect(retry).toBeVisible();
    await expect(list.locator('p.border-top')).toHaveCount(20);
    s.faults = {};
    await retry.press('Enter');
    await expect(list.locator('p.border-top')).toHaveCount(21);
    await expect(list).toContainText('Fictional assessment.');
    expect(s.calls.filter(c => c.path.endsWith('/history/')).map(c => c.data.before)).toEqual([201, 2, 2]);
    expect(s.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(0);
    expect(s.errors).toEqual([]);
});

for (const mismatch of ['wrongPerson', 'wrongHistory']) {
    test(`staff clear the fee drawer on ${mismatch}`, async ({ page }) => {
        const s = await fixture(page);
        s[mismatch] = true;
        await open(page, s, 'page');
        if (mismatch === 'wrongHistory') await button(page, 'View fee').click();
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText('Fictional assessment.');
        await expect(body(page)).not.toContainText('Quoted fee');
        await expect(page.locator('#record-drawer')).not.toContainText('Fictional Applicant');
        await expect(button(page, 'Record received payment')).toHaveCount(0);
    });
}

test('staff retry just the selected fee and its history after a recorded waiver', async ({ page }) => {
    const s = await fixture(page);
    s.faults.current = 503;
    await open(page, s);
    const retry = button(page, 'Retry fee read');
    await expect(retry).toBeVisible();
    s.faults = {};
    await retry.press('Enter');
    await expect(body(page)).toContainText('Fictional assessment.');
    await button(page, actions.waive).click();
    await body(page).getByLabel('Reason', { exact: false }).fill(reason);
    await review(page);
    s.faults.history = 503;
    await button(page, 'Confirm decision').click();
    await expect(retry).toBeVisible();
    await expect(body(page)).toContainText('Quoted fee');
    await expect(button(page, 'Retry original request')).toHaveCount(0);
    s.faults = {};
    await retry.press('Enter');
    await expect(body(page)).toContainText('Fictional assessment.');
    expect(s.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(1);
    expect(s.calls.filter(c => c.path.endsWith('/history/'))).toHaveLength(3);
    expect(s.calls.filter(c => c.path.endsWith('/service-fees/page/'))).toHaveLength(1);
});

test('a replacement waiver cannot inherit a rejected correction draft', async ({ page }) => {
    const s = await setup(page, 'void_waiver');
    await review(page);
    s.faults.confirm = 409;
    await button(page, 'Confirm decision').click();
    await expect(button(page, 'Confirm decision')).toBeDisabled();
    s.waiverId = id(51);
    s.version += 2;
    await button(page, 'Back to fee').click();
    await expect(body(page).getByRole('alert')).toContainText('The waiver has changed.');
    await expect(body(page).getByLabel('Reason', { exact: false })).toHaveCount(0);
    await expect(button(page, 'Review decision')).toHaveCount(0);
    expect(s.receipts.size).toBe(0);
    expect(s.errors).toEqual([]);
});

test('staff application fee keeps student privacy separate from its program and term', async ({ page }) => {
    const { student, person } = require('./support/service-fee-fixture.cjs');
    const state = await fixture(page);
    state.linkedStudent = student;
    const reads = [];
    await page.route('**/sis/students/*/directory-privacy/?**', route => {
        const url = new URL(route.request().url());
        reads.push([url.pathname.split('/')[3], url.searchParams.get('person_id')]);
        return route.fulfill({ json: { student_id: student, person_id: person, name: 'Fictional Applicant',
            institutional_id: 'S-FICTIONAL', directory_sharing_restricted: false, status: 'restricted',
            as_of: '2026-11-20', timezone: 'UTC' } });
    });
    await open(page, state, 'page');
    const check = body(page).getByRole('button', { name: /^Check directory privacy for / });
    await check.press('Enter');
    const restricted = () => expect(body(page).getByRole('region', { name: 'Student directory privacy' }))
        .toContainText('FERPA directory restriction recorded');
    await restricted();
    await button(page, 'Close privacy notice').press('Enter');
    await expect(check).toBeFocused();
    await button(page, 'View fee').click();
    await restricted();
    await button(page, 'Payment activity').click();
    await expect(body(page)).toContainText('Capture reserved');
    await restricted();
    await button(page, 'Back to record').click();
    await restricted();
    await button(page, actions.waive).click();
    await restricted();
    await body(page).getByLabel('Reason', { exact: false }).fill(reason);
    await button(page, 'Review decision').click();
    await expect(button(page, 'Confirm decision')).toBeVisible();
    await restricted();
    expect(reads).toEqual(Array(6).fill([student, person]));
    expect(state.errors).toEqual([]);
});

for (const mismatch of ['person', 'term', 'program']) {
    test('staff application fee blocks a different ' + mismatch + ' before opening a decision', async ({ page }) => {
        const { program, term } = require('./support/service-fee-fixture.cjs');
        const state = await fixture(page);
        await open(page, state, 'page');
        state.detailOverride = mismatch === 'person' ? { person_id: id(99) }
            : { target: { program_id: mismatch === 'program' ? id(98) : program, term_id: mismatch === 'term' ? id(97) : term } };
        await button(page, 'View fee').click();
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(button(page, actions.payment)).toHaveCount(0);
        expect(state.errors).toEqual([]);
    });
}

for (const mismatch of ['person_id', 'linked_student_id']) {
    test('application payment activity rejects a changed ' + mismatch, async ({ page }) => {
        const state = await fixture(page);
        state.linkedStudent = id(4);
        state.activityOverride = { [mismatch]: id(84) };
        await open(page, state);
        await button(page, 'Payment activity').click();
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText('Capture reserved');
        await expect(button(page, 'Back to record')).toHaveCount(0);
        expect(state.errors).toEqual([]);
    });
}

test('staff find an older fee assessment by reference and retry just the lookup', async ({ page }) => {
    const s = await fixture(page);
    s.feePages = true;
    await page.setViewportSize({ width: 360, height: 780 });
    await open(page, s, 'page');
    const field = body(page).getByLabel('Fee assessment reference', { exact: true });
    await expect(button(page, 'View fee')).toHaveCount(10);
    await field.fill(id(99));
    await field.press('Enter');
    await expect(body(page)).toContainText('No matching fee was found for this person.');
    await button(page, 'Back to fees').press('Enter');
    await expect(field).toBeFocused();
    s.faults.page = 503;
    await field.fill(feeId);
    await field.press('Enter');
    await expect(button(page, 'Retry fee read')).toBeVisible();
    s.faults = {};
    await button(page, 'Retry fee read').press('Enter');
    await button(page, 'View fee').press('Enter');
    await expect(body(page)).toContainText('Fictional assessment.');
    await button(page, 'Back to fees').press('Enter');
    await expect(button(page, 'View fee')).toHaveCount(1);
    expect(s.calls.filter(c => c.path.endsWith('/page/') && c.data.fee_id).map(c => c.data))
        .toEqual([id(99), feeId, feeId, feeId].map(fee_id => ({ fee_id })));
    expect(s.calls.filter(c => c.path.endsWith('/confirm/'))).toEqual([]);
    expect(s.errors).toEqual([]);
});

test('staff clear a mismatched assessment lookup before exposing its actions', async ({ page }) => {
    const s = await fixture(page);
    await open(page, s, 'page');
    s.lookupOverride = { fee_id: id(66) };
    const field = body(page).getByLabel('Fee assessment reference', { exact: true });
    await field.fill(feeId);
    await field.press('Enter');
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText(feeId);
    await expect(button(page, 'View fee')).toHaveCount(0);
});

for (const mode of ['original', 'different person', 'different decision', 'edited field', 'denied', 'inconsistent balance',
    'different current fee', 'older current fee', 'invalid current balance', 'denied current fee']) {
    test('staff decision reference without the assessment number handles ' + mode, async ({ page }) => {
        const { person } = require('./support/service-fee-fixture.cjs');
        const state = await fixture(page);
        state.feePages = true;
        await page.setViewportSize({ width: 320, height: 760 });
        await open(page, state, 'page');
        const field = body(page).getByLabel('Fee decision reference', { exact: true });
        const heading = body(page).getByRole('heading', { name: 'Recorded fee decision', exact: true });
        const lookup = '/sis/people/' + person + '/service-fees/find-receipt/';
        const operation = id(77);
        let release;
        const waiting = new Promise(resolve => { release = resolve; });
        await page.route('**' + lookup, async route => {
            if (mode === 'edited field') await waiting;
            if (mode === 'denied') return route.fulfill({ status: 403, json: {} });
            return route.fulfill({ json: { fee_id: feeId, operation_id: mode === 'different decision' ? id(66) : operation,
                person_id: mode === 'different person' ? id(65) : person, action: 'refund', version: 4,
                balance_after: { basis: 'quote', quote_minor: 2500, due_minor: mode === 'inconsistent balance' ? 0 : 2500, excess_minor: 0 },
                minor: 500, currency: 'USD', net_minor: 0, payment_id: id(45), recorded_at: '2026-10-02T04:00:00Z' } });
        });
        await field.fill(operation);
        const pending = page.waitForRequest('**' + lookup);
        await field.press('Enter');
        const req = await pending;
        expect(JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'))).toEqual({ operation_id: operation });
        if (mode === 'edited field') {
            await field.fill(id(87));
            release();
            await expect(button(page, 'Find recorded fee decision')).toBeEnabled();
            await expect(heading).toHaveCount(0);
        } else if (mode === 'original' || mode.endsWith('current fee') || mode === 'invalid current balance') {
            await expect(heading).toBeFocused();
            await expect(body(page)).toContainText('Refund recorded · $5.00');
            await expect(body(page)).toContainText('Original payment ' + id(45));
            await expect(body(page)).toContainText('Remaining payment on this fee after the refund · $25.00');
            expect((await new AxeBuilder({ page }).include('#record-drawer')
                .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
            state.version = 5;
            state.payments = [{ payment_id: id(45), minor: 2500, currency: 'USD' }];
            state.refunds = [{ payment_id: id(45), minor: 500 }];
            state.netMinor = 2000;
            state.detailOverride = mode === 'different current fee' ? { fee_id: id(55) }
                : mode === 'older current fee' ? { version: 3 }
                    : mode === 'invalid current balance' ? { net_minor: 2200 } : {};
            if (mode === 'denied current fee') state.faults.current = 403;
            if (mode === 'original') {
                state.faults.current = 500;
                await button(page, 'Compare with the current fee').press('Enter');
                await expect(body(page).getByRole('alert')).toBeVisible();
                await expect(heading).toBeVisible();
                delete state.faults.current;
            }
            await button(page, 'Compare with the current fee').press('Enter');
            if (mode === 'original') {
                await expect(body(page).getByRole('heading', { name: 'Current fee balance' })).toBeFocused();
                await expect(body(page)).toContainText('$20.00');
                await expect(heading).toBeVisible();
                await button(page, 'Open original fee assessment').press('Enter');
                await expect(button(page, 'View fee')).toHaveCount(1);
                await expect(body(page)).toContainText(feeId);
            } else {
                await expect(body(page)).toContainText('Private workflow details have been cleared');
                await expect(heading).toHaveCount(0);
                await expect(body(page)).not.toContainText('$20.00');
            }
        } else {
            await expect(body(page)).toContainText('Private workflow details have been cleared');
            await expect(field).toHaveCount(0);
            await expect(button(page, 'View fee')).toHaveCount(0);
        }
        expect(state.errors).toEqual([]);
    });
}

for (const problem of ['incorrect net', 'duplicate payment', 'unrelated refund', 'returned payment']) {
    test('refund review refuses ' + problem + ' before confirmation', async ({ page }) => {
        const s = await setup(page, 'refund');
        if (problem === 'incorrect net') s.netMinor++;
        if (problem === 'duplicate payment') s.payments.push({ ...s.payments[0] });
        if (problem === 'unrelated refund') s.refunds.push({ payment_id: id(67), minor: 100 });
        if (problem === 'returned payment') {
            s.bankReturns = [{ payment_id: id(7), minor: 2500 }];
            s.netMinor = 0;
        }
        await button(page, 'Review decision').press('Enter');
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(button(page, 'Confirm decision')).toHaveCount(0);
        expect(s.calls.filter(call => call.path.endsWith('/confirm/'))).toEqual([]);
    });
}

test('refund review distinguishes the original receipt from excess across other payments', async ({ page }) => {
    const s = await setup(page, 'refund');
    s.payments.push({ payment_id: id(8), minor: 1500, currency: 'USD', method: 'cash' });
    s.netMinor = 4000;
    await review(page);
    const amount = label => body(page).getByText(label, { exact: true }).locator('xpath=following-sibling::dd[1]');
    await expect(amount('Net payments on this fee after the refund')).toHaveText('$30.00');
    await expect(amount('Remaining payment on this fee after the refund')).toHaveText('$0.00');
    await expect(amount('Excess payment on this fee after the refund')).toHaveText('$5.00');
    await expect(body(page)).toContainText('Remaining on this receipt after the refund: $15.00');
});

test('staff can retry one historical payment and a changed receipt retires the fee drawer', async ({ page }) => {
    const s = await fixture(page);
    s.historyPages = true;
    await open(page, s);
    const source = body(page).locator('[data-fee-history] details')
        .filter({ hasText: 'View payment breakdown 21 · Fee decision 21' });
    const toggle = source.locator('summary');
    await expect(toggle).toBeVisible();
    const requests = [];
    await page.route('**/sis/service-fees/' + feeId + '/history/', async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        requests.push(data);
        if (requests.length === 1) return route.fulfill({ status: 503, json: {} });
        const quote = requests.length === 2 ? 2500 : 2400;
        return route.fulfill({ json: { fee_id: feeId, adjustments: [], refund_minor: 0, bank_return_minor: 0,
            payment: { version: 21, action: 'payment', currency: 'USD', minor: 10, net_minor: 200, payment_version: null,
                recorded_at: '2026-08-11T10:00:00Z', balance_after: { basis: 'quote', quote_minor: quote,
                    due_minor: quote - 200, excess_minor: 0 } } } });
    });
    await page.setViewportSize({ width: 320, height: 900 });
    await toggle.press('Enter');
    await source.getByRole('button', { name: 'Retry fee read' }).press('Enter');
    await expect(source).toContainText('Remaining fee after the payment · $23.00');
    await expect(source.getByRole('status')).toBeFocused();
    await toggle.press('Space');
    await expect(source.locator('dl')).toHaveCount(0);
    await toggle.press('Enter');
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Fictional private amount evidence');
    expect(requests).toEqual(Array(3).fill({ payment_version: 21 }));
    expect(s.calls.filter(call => call.path.endsWith('/confirm/'))).toEqual([]);
    expect(s.errors).toEqual([]);
});

for (const [action, currency] of [['payment', 'JPY'], ['waive', 'USD']]) {
    test('a new fee quote before ' + action + ' review keeps the original draft separate', async ({ page }) => {
        const s = await setup(page, action);
        Object.assign(s.policy, { revision: 2, minor: 1500, currency });
        s.version++;
        await button(page, 'Review decision').click();
        await expect(body(page).getByRole('alert').filter({ hasText: 'The assessed fee changed' })).toBeFocused();
        const draft = body(page).getByRole('region', { name: 'Unsubmitted draft under the previous quote' });
        await expect(draft).toContainText(reason);
        if (action === 'payment') {
            await expect(draft).toContainText('$10.00 · USD');
            await expect(draft).toContainText('Fictional retained reference.');
            await expect(draft).not.toContainText('¥');
        }
        await expect(button(page, 'Confirm decision')).toHaveCount(0);
        await expect(button(page, 'Review decision')).toHaveCount(0);
        await button(page, 'Back to fee').press('Enter');
        await expect(button(page, actions[action])).toBeVisible();
        expect(s.receipts.size).toBe(0);
        expect(s.errors).toEqual([]);
    });
}

test('excess shortcuts prefill exactly the excess and an account credit stays separate from refunds', async ({ page }) => {
    const s = await fixture(page, 'transcript');
    s.cleared = true; s.netMinor = 3000; s.used = true;
    s.payments = [{ payment_id: id(7), minor: 3000, currency: 'USD', method: 'cash', reference: 'Fictional original receipt.' }];
    s.creditAccounts = [{ id: accountId, term_id: id(31), term_code: '26/FA' }];
    await open(page, s);
    const excess = body(page).getByRole('region', { name: 'Resolve the excess payment' });
    await expect(excess).toContainText('Return or move exactly the excess on this fee: $5.00');
    await excess.getByRole('button', { name: 'Record a completed refund of the excess', exact: true }).press('Enter');
    await expect(body(page).locator('select[name="payment_id"]')).toHaveValue(id(7));
    await expect(body(page).getByLabel('Amount', { exact: false })).toHaveValue('5.00');
    await expect(body(page).getByLabel('Completed refund reference', { exact: false })).toHaveValue('');
    await button(page, 'Back to fee').press('Enter');
    await body(page).getByRole('region', { name: 'Resolve the excess payment' })
        .getByRole('button', { name: 'Move the excess to the student account', exact: true }).press('Enter');
    await expect(body(page)).toContainText('No money is returned to the payer.');
    await expect(body(page).getByLabel('Amount', { exact: false })).toHaveValue('5.00');
    await body(page).locator('select[name="account_id"]').selectOption(accountId);
    await body(page).getByLabel('Reason', { exact: false }).fill(reason);
    await page.setViewportSize({ width: 320, height: 1000 });
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await button(page, 'Review decision').press('Enter');
    await expect(body(page)).toContainText('Student account for term 26/FA');
    await expect(body(page)).toContainText('Remaining on this receipt after the credit: $25.00');
    const amount = label => body(page).getByText(label, { exact: true }).locator('xpath=following-sibling::dd[1]');
    await expect(amount('Net payments on this fee after the credit')).toHaveText('$25.00');
    expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    await button(page, 'Confirm decision').press('Enter');
    await expect(body(page).getByRole('heading', { name: 'Moved to the student account', exact: true })).toBeVisible();
    await expect(body(page)).toContainText('$5.00 · Student account for term 26/FA');
    await expect(body(page).getByRole('region', { name: 'Resolve the excess payment' })).toHaveCount(0);
    const total = body(page).locator('dt').filter({ hasText: 'Total moved to the student account' }).locator('xpath=following-sibling::dd[1]');
    await expect(total).toHaveText('$5.00');
    await expect(body(page).getByRole('heading', { name: 'Completed refunds', exact: true })).toHaveCount(0);
    const commit = s.calls.find(c => c.path.endsWith('/confirm/'));
    expect(commit.data.action).toBe('credit');
    expect(commit.data.details).toMatchObject({ payment_id: id(7), minor: 500, account_id: accountId });
    expect(s.errors).toEqual([]);
});

for (const [block, text] of [
    ['no_student', 'Only a person with a student record can receive account credit.'],
    ['no_account', 'The student has no account in this fee\'s currency.'],
    ['accounting', 'This fee has no accounting assignment for the active ledger'],
]) test(`account credit is unavailable and explained when ${block}`, async ({ page }) => {
    const s = await fixture(page, 'transcript');
    s.cleared = true; s.netMinor = 3000;
    s.payments = [{ payment_id: id(7), minor: 3000, currency: 'USD', method: 'cash' }];
    s.creditBlock = block;
    await open(page, s);
    await expect(body(page)).toContainText(text);
    await expect(button(page, 'Move to student account')).toHaveCount(0);
    await expect(button(page, 'Move the excess to the student account')).toHaveCount(0);
    await expect(button(page, 'Record a completed refund of the excess')).toBeVisible();
});

for (const [ended, text] of [['cancelled', 'The transcript request this fee paid for was cancelled.'],
    ['withdrawn', 'The application this fee paid for was withdrawn.']]) test(`staff see that a ${ended} service leaves the refund to the institution`, async ({ page }) => {
    const s = await fixture(page, ended === 'cancelled' ? 'transcript' : 'application');
    s.cleared = true; s.netMinor = 2500; s.used = true; s.serviceEnded = ended;
    s.payments = [{ payment_id: id(7), minor: 2500, currency: 'USD', method: 'cash' }];
    await open(page, s);
    const notice = body(page).locator('.alert-info').filter({ hasText: text });
    await expect(notice).toContainText('Nothing is refunded automatically.');
    await expect(button(page, 'Record completed refund')).toBeVisible();
    expect(s.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(0);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
});

for (const kind of ['refund', 'credit']) test(`staff correct a ${kind} recorded in error by keyboard and the original stays listed as corrected`, async ({ page }) => {
    const s = await fixture(page, 'transcript');
    s.cleared = true; s.netMinor = 2500;
    s.payments = [{ payment_id: id(7), minor: 3000, currency: 'USD', method: 'cash', reference: 'Fictional original receipt.' }];
    s.creditAccounts = [{ id: accountId, term_id: id(31), term_code: '26/FA' }];
    const mistaken = { action: `void_${kind}`, id: id(12), payment_id: id(7), minor: 500,
        ...(kind === 'refund' ? { reference: 'Fictional mistaken refund.' } : { account_id: accountId }) };
    if (kind === 'refund') s.refunds = [{ payment_id: id(7), minor: 500, reference: 'Fictional mistaken refund.' }];
    else s.credits = [{ payment_id: id(7), minor: 500, account_id: accountId }];
    s.correctable = [mistaken];
    await open(page, s);
    const section = body(page).getByRole('region', { name: 'Entries recorded in error' });
    await expect(section).toContainText('Correct any refund or account credit taken from a payment before the payment itself.');
    const label = kind === 'refund' ? 'Correct refund' : 'Correct account credit';
    await section.getByRole('button', { name: new RegExp(`^${label}: .*\\$5\\.00`) }).press('Enter');
    const entry = body(page).getByRole('region', { name: 'Entry recorded in error' });
    await expect(entry).toContainText(kind === 'refund' ? 'Completed refund · $5.00 · Fictional mistaken refund.' : 'Moved to the student account · $5.00');
    await expect(body(page)).toContainText('It moves no money');
    if (kind === 'credit') await expect(body(page)).toContainText('The matching credit on the student account is reversed in the same step.');
    await expect(body(page).getByLabel('Amount', { exact: false })).toHaveCount(0);
    await body(page).getByLabel('Reason', { exact: false }).fill(reason);
    await page.setViewportSize({ width: 320, height: 1000 });
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    await button(page, 'Review decision').press('Enter');
    await expect(body(page).getByRole('region', { name: 'Entry recorded in error' })).toBeVisible();
    await expect(body(page)).toContainText(kind === 'refund' ? 'Correct a refund recorded in error' : 'Correct an account credit recorded in error');
    await button(page, 'Confirm decision').press('Enter');
    const corrected = body(page).getByRole('list', { name: 'Corrected as recorded in error' });
    await expect(corrected).toContainText(`${kind === 'refund' ? 'Completed refund' : 'Moved to the student account'} · $5.00`);
    await expect(body(page)).toContainText('They remain in fee history but no longer count toward the fee.');
    await expect(body(page).getByRole('region', { name: 'Entries recorded in error' })).toHaveCount(0);
    await expect(body(page).getByRole('heading', { name: kind === 'refund' ? 'Completed refunds' : 'Moved to the student account', exact: true })).toHaveCount(0);
    const paid = body(page).locator('dt').filter({ hasText: /^Net payments$/ }).first().locator('xpath=following-sibling::dd[1]');
    await expect(paid).toHaveText('$30.00');
    const commit = s.calls.find(c => c.path.endsWith('/confirm/'));
    expect(commit.data.action).toBe(`void_${kind}`);
    expect(commit.data.details).toMatchObject({ [`${kind}_id`]: id(12), payment_id: id(7), minor: 500 });
    expect(commit.csrf).toBe('fictional-test-token');
    expect(s.errors).toEqual([]);
});

test('a payment correction recovers an uncertain confirmation without a second command', async ({ page }) => {
    const s = await fixture(page, 'transcript');
    s.cleared = true; s.netMinor = 2500;
    s.payments = [{ payment_id: id(7), minor: 2500, currency: 'USD', method: 'cash', reference: 'Fictional mistaken receipt.' }];
    s.correctable = [{ action: 'void_payment', id: id(7), payment_id: id(7), minor: 2500, reference: 'Fictional mistaken receipt.' }];
    await open(page, s);
    await body(page).getByRole('button', { name: /^Correct payment: / }).click();
    await body(page).getByLabel('Reason', { exact: false }).fill(reason);
    await review(page);
    s.faults.confirm = 503;
    await button(page, 'Confirm decision').click();
    await expect(button(page, 'Retry original request')).toBeEnabled();
    // The server accepted the correction but its reply was lost.
    delete s.faults.confirm;
    s.receipts.add(s.calls.filter(c => c.path.endsWith('/confirm/')).at(-1).data.operation_id);
    Object.assign(s, { version: s.version + 1, payments: [], correctable: [], netMinor: 0, cleared: false,
        corrected: [{ action: 'payment', payment_id: id(7), minor: 2500, id: id(7) }] });
    await button(page, 'Check recorded fee decision').click();
    await expect(body(page).getByRole('list', { name: 'Corrected as recorded in error' })).toContainText('Payment · $25.00');
    expect(s.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(1);
    expect(s.errors).toEqual([]);
});
