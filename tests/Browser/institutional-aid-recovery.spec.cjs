const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id } = require('./support/institutional-aid-fixture.cjs');
const body = page => page.locator('#drawer-body, #campus-dialog-body').filter({ visible: true });
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional private verified grant evidence.';
const reference = 'FICTIONAL.RETAINED.FUNDING';
const decision = 'I reviewed the amounts and terms and confirm this decision';
const eligible = 'I verified institutional eligibility, award conditions and available funding';
const flows = ['new', 'edit', 'offer', 'accept', 'decline', 'cancel', 'disburse', 'return'];
async function setup(page, kind, options = {}) {
    const owner = ['accept', 'decline'].includes(kind), state = await fixture(page, owner, kind === 'return' ? 'disbursed' : kind === 'disburse' ? 'accepted' : 'offered', options);
    if (['new', 'edit'].includes(kind)) {
        await button(page, 'Institutional award types').click(); await button(page, kind === 'new' ? 'Publish an award type' : 'Revise award type').first().click();
        await body(page).getByLabel('Award type name', { exact: true }).fill('Fictional proposed grant publication');
        await button(page, 'Load liability accounts').click(); await body(page).getByLabel('Award liability account', { exact: true }).selectOption(id(4));
    } else if (kind === 'offer') {
        await button(page, 'Offer an aid package').click(); await body(page).getByLabel('Aid package title', { exact: true }).fill('Fictional retained offer draft');
        await body(page).getByLabel('Terms shown to the student', { exact: true }).fill('Fictional retained conditions.');
        await body(page).getByLabel('Acceptance deadline (UTC)', { exact: true }).fill('2026-09-01');
        await body(page).getByLabel('Earliest disbursement date', { exact: true }).fill('2026-08-10');
        await body(page).getByLabel('Award type', { exact: true }).selectOption(id(5));
        await body(page).getByLabel('Award amount (USD)', { exact: true }).fill('30.15');
        if (options.paged) await button(page, 'Load more award types').click();
        await button(page, 'Add an award').click(); await body(page).getByLabel('Award type', { exact: true }).last().selectOption(id(7));
        await body(page).getByLabel('Award amount (USD)', { exact: true }).last().fill('20');
    } else {
        await button(page, 'View aid package').click();
        await button(page, { accept: 'Accept aid package', decline: 'Decline aid package', cancel: 'Withdraw this offer', disburse: 'Disburse accepted aid', return: 'Return disbursed aid' }[kind]).click();
    }
    if (owner) await body(page).getByLabel(decision, { exact: true }).check();
    else await body(page).getByLabel('Private staff reason', { exact: true }).fill(reason);
    if (kind === 'disburse') {
        await body(page).getByLabel('Funding verification reference', { exact: true }).fill(reference);
        await body(page).getByLabel(eligible, { exact: true }).check();
    }
    state.owner = owner; state.stage = ['new', 'edit'].includes(kind) ? 'fund' : 'package'; return state;
}
async function review(page) { await button(page, 'Review aid decision').click(); await expect(button(page, 'Confirm reviewed aid decision')).toBeVisible(); }
for (const kind of flows) {
    for (const accepted of [false, true]) test(`${kind} locks its exact original ${accepted ? 'accepted command through required-current-read conflict' : 'uncertain command'} and recovers by keyboard`, async ({ page }) => {
        const s = await setup(page, kind); await review(page); s.faults[accepted ? s.stage : 'commit'] = accepted ? 409 : 503;
        await button(page, 'Confirm reviewed aid decision').click(); const retry = button(page, accepted ? 'Reload recorded aid decision' : 'Retry original request'); await expect(retry).toBeEnabled();
        await expect(button(page, 'Refresh aid details')).toBeDisabled();
        await expect(body(page).getByLabel(s.owner ? decision : 'Private staff reason', { exact: true })).toBeDisabled();
        if (kind === 'offer') for (const input of await body(page).getByLabel('Award amount (USD)', { exact: true }).all()) await expect(input).toBeDisabled();
        await page.keyboard.press('Escape'); await page.getByRole('button', { name: s.owner ? 'Close details' : 'Close record', exact: true }).click(); await expect(retry).toBeVisible();
        if (s.owner) {
            const path = page.url(); await page.locator('a[href="/portal/student/"]').first().dispatchEvent('click'); expect(page.url()).toBe(path);
            await page.getByRole('button', { name: 'Institutional financial aid', exact: true }).dispatchEvent('click'); await expect(retry).toBeVisible();
            await expect(page.getByText('Completed', { exact: true })).toHaveCount(0);
            expect(await page.evaluate(() => { const e = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(e); return e.defaultPrevented; })).toBe(true);
        } else { await page.locator('[data-workspace="people"]').first().dispatchEvent('click'); await expect(retry).toBeVisible(); }
        await page.setViewportSize({ width: 320, height: 1000 }); const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
        await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
        const root = s.owner ? '#campus-dialog' : '#record-drawer';
        expect((await new AxeBuilder({ page }).include(root).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        if (accepted && ['accept', 'disburse'].includes(kind)) { await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: `/tmp/etsis-grant-${kind}-recovery.png` }); }
        s.faults = {}; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
        const calls = s.calls.filter(c => c.path.endsWith('/aid/confirm/')); expect(calls).toHaveLength(accepted ? 1 : 2);
        if (!accepted) expect(calls[1].data).toEqual(calls[0].data);
        expect(s.errors).toEqual([]);
    });
    test(`${kind} preserves refused drafts and confirmations through failed explicit source refresh`, async ({ page }) => {
        const s = await setup(page, kind); await review(page); s.faults.commit = 409;
        await button(page, 'Confirm reviewed aid decision').click(); await expect(button(page, 'Confirm reviewed aid decision')).toBeDisabled();
        s.faults[kind === 'new' ? 'choices' : kind === 'offer' ? 'scope' : s.stage] = 503;
        await button(page, 'Refresh aid details').click(); await expect(button(page, 'Refresh aid details')).toBeEnabled();
        await expect(button(page, 'Confirm reviewed aid decision')).toBeDisabled(); await expect(button(page, 'Review aid decision')).toBeDisabled();
        s.faults = {}; s.fund.version++;
        await button(page, 'Refresh aid details').click(); await expect(button(page, 'Review aid decision')).toBeEnabled();
        if (s.owner) await expect(body(page).getByLabel(decision, { exact: true })).toBeChecked();
        else await expect(body(page).getByLabel('Private staff reason', { exact: true })).toHaveValue(reason);
        if (kind === 'disburse') { await expect(body(page).getByLabel('Funding verification reference', { exact: true })).toHaveValue(reference); await expect(body(page).getByLabel(eligible, { exact: true })).toBeChecked(); }
        if (kind === 'offer') {
            await expect(body(page).getByLabel('Award amount (USD)', { exact: true }).first()).toHaveValue('30.15');
            await expect(body(page).getByLabel('Award amount (USD)', { exact: true }).last()).toHaveValue('20');
            await expect(body(page).getByLabel('Award type', { exact: true }).last()).toHaveValue(id(7));
        }
        await review(page); await button(page, 'Confirm reviewed aid decision').click(); await expect(button(page, 'Confirm reviewed aid decision')).toHaveCount(0);
        const calls = s.calls.filter(c => c.path.endsWith('/aid/confirm/')); expect(calls[1].data).not.toEqual(calls[0].data); expect(s.errors).toEqual([]);
    });
    test(`${kind} clears its private context after current authority is denied`, async ({ page }) => {
        const s = await setup(page, kind); await review(page); s.faults[s.stage] = 403;
        await button(page, 'Confirm reviewed aid decision').click(); await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText(reason); await expect(body(page).getByRole('textbox')).toHaveCount(0); expect(s.errors).toEqual([]);
    });
}
for (const kind of ['accept', 'return']) test(`late ${kind} acceptance cannot read or reopen a replaced grant task`, async ({ page }) => {
    const s = await setup(page, kind); await review(page); let release; s.gates.commit = new Promise(resolve => { release = resolve; });
    await button(page, 'Confirm reviewed aid decision').click(); await expect.poll(() => s.calls.some(c => c.path.endsWith('/aid/confirm/'))).toBe(true);
    const count = s.calls.length; await body(page).evaluate(e => e.replaceChildren()); const response = page.waitForResponse(r => r.url().endsWith('/aid/confirm/'));
    release(); await response; await page.waitForLoadState('networkidle');
    expect(s.calls.slice(count).every(c => ['/sis/imports/notices/', '/sis/moodle/grade-imports/notices/'].includes(c.path))).toBe(true); expect(s.errors).toEqual([]);
});
for (const [index, [kind, alter]] of [
    ['edit', r => ({ ...r, id: id(90) })], ['disburse', r => ({ ...r, id: id(90) })],
    ['disburse', r => ({ ...r, definition: { ...r.definition, account_id: id(90) } })],
    ['accept', r => ({ ...r, definition: { ...r.definition, currency: 'JPY' } })],
].entries()) test(`a mismatched ${kind} current source clears grant details ${index}`, async ({ page }) => {
    const s = await setup(page, kind); await review(page); s.alter = { [s.stage]: alter }; await button(page, 'Confirm reviewed aid decision').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared'); expect(s.errors).toEqual([]);
});
test('grant refresh pauses new reviews and invalidates an earlier pending comparison', async ({ page }) => {
    const s = await setup(page, 'disburse'); let release; s.gates.review = new Promise(resolve => { release = resolve; });
    await button(page, 'Review aid decision').click(); await expect.poll(() => s.calls.some(c => c.path.endsWith('/review/'))).toBe(true);
    s.gates.package = new Promise(() => {}); await button(page, 'Refresh aid details').click(); await body(page).locator('form').evaluate(f => f.requestSubmit());
    const response = page.waitForResponse(r => r.url().endsWith('/review/')); release(); await response;
    await expect(button(page, 'Confirm reviewed aid decision')).toHaveCount(0); await expect(button(page, 'Review aid decision')).toBeDisabled(); expect(s.errors).toEqual([]);
});
test('a current package already decided by another command replaces an obsolete action after explicit refresh', async ({ page }) => {
    const s = await setup(page, 'accept'); await review(page); s.faults.commit = 409; await button(page, 'Confirm reviewed aid decision').click();
    await expect(button(page, 'Confirm reviewed aid decision')).toBeDisabled(); s.faults = {}; s.status = 'cancelled'; s.version++;
    await button(page, 'Refresh aid details').click(); await expect(body(page)).toContainText('Offer withdrawn by staff');
    await expect(button(page, 'Review aid decision')).toHaveCount(0); await expect(body(page).getByLabel(decision, { exact: true })).toHaveCount(0); expect(s.errors).toEqual([]);
});
for (const stage of ['scope', 'package']) for (const status of [401, 403, 404]) test(`owner ${stage} denial ${status} clears the private grant reader`, async ({ page }) => {
    const s = await fixture(page, true, 'offered', stage === 'scope' ? { faults: { scope: status } } : {});
    if (stage === 'package') { s.faults.package = status; await button(page, 'View aid package').click(); }
    if (status === 401) await expect(page).toHaveURL(/\/login\/$/);
    else await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(page.locator('#campus-dialog-body')).not.toContainText('Fictional terms');
    await expect(page.locator('#campus-dialog-body')).not.toContainText('Fictional interrupted aid response'); expect(s.errors).toEqual([]);
});
for (const owner of [false, true]) for (const stage of ['scope', 'package']) test(`late ${owner ? 'owner' : 'staff'} ${stage} cannot restore a closed grant reader`, async ({ page }) => {
    let release; const gate = new Promise(resolve => { release = resolve; });
    const s = await fixture(page, owner, 'offered', stage === 'scope' ? { gates: { scope: gate } } : {});
    if (stage === 'package') { s.gates.package = gate; await button(page, 'View aid package').click(); }
    const path = `${owner ? '/portal/api' : '/sis'}/aid/${stage === 'scope' ? 'accounts/' + id(1) : 'packages/' + id(6)}/`;
    await expect.poll(() => s.calls.some(c => c.path === path)).toBe(true);
    await page.getByRole('button', { name: owner ? 'Close details' : 'Close record', exact: true }).click();
    const response = page.waitForResponse(r => new URL(r.url()).pathname === path); release(); await response; await page.waitForLoadState('networkidle');
    await expect(page.locator(owner ? '#campus-dialog' : '#record-drawer')).not.toBeVisible();
    await expect(page.locator(owner ? '#campus-dialog-body' : '#drawer-body')).not.toContainText('Fictional terms'); expect(s.errors).toEqual([]);
});
test('denied liability choices clear an unfinished award publication', async ({ page }) => {
    const s = await setup(page, 'new'); s.faults.chart = 403; await button(page, 'Load liability accounts').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(body(page)).not.toContainText(reason); expect(s.errors).toEqual([]);
});
test('denied award choices clear the unfinished package composer', async ({ page }) => {
    const s = await fixture(page, false, 'offered', { faults: { choices: 403 } }); await button(page, 'Offer an aid package').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(body(page).getByRole('textbox')).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('denied selected-award revision clears the retained offer draft', async ({ page }) => {
    const s = await setup(page, 'offer'); await review(page); s.faults.commit = 409;
    await button(page, 'Confirm reviewed aid decision').click(); await expect(button(page, 'Confirm reviewed aid decision')).toBeDisabled();
    s.faults = { fund: 403 }; await button(page, 'Refresh aid details').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared'); await expect(body(page)).not.toContainText('Fictional retained offer draft'); expect(s.errors).toEqual([]);
});
test('offer revision retains a later-page award, distinct amounts and choices without duplicates', async ({ page }) => {
    const s = await setup(page, 'offer', { paged: true }); await review(page); s.faults.commit = 409;
    await button(page, 'Confirm reviewed aid decision').click(); await expect(button(page, 'Confirm reviewed aid decision')).toBeDisabled();
    s.faults = {}; await button(page, 'Refresh aid details').click(); await expect(button(page, 'Review aid decision')).toBeEnabled();
    await expect(body(page).getByLabel('Award type', { exact: true }).last()).toHaveValue(id(7));
    await expect(body(page).getByLabel('Award amount (USD)', { exact: true }).first()).toHaveValue('30.15');
    await expect(body(page).getByLabel('Award amount (USD)', { exact: true }).last()).toHaveValue('20');
    for (const select of await body(page).getByLabel('Award type', { exact: true }).all()) await expect(select.locator(`option[value="${id(7)}"]`)).toHaveCount(1);
    await review(page); expect(s.calls.filter(c => c.path.endsWith('/offer/')).at(-1).data.lines).toEqual([{ fund_id: id(5), minor: 3015 }, { fund_id: id(7), minor: 2000 }]); expect(s.errors).toEqual([]);
});

test('owner aid continuation keeps the accepted page and returns from the selected package to its exact cursor', async ({ page }) => {
    const s = await fixture(page, true);
    const control = name => button(page, name);
    s.packagePages = true;
    await control('Refresh this aid view').click();
    await expect(control('View aid package')).toHaveCount(20);
    s.faults.scope = 503;
    await control('Load more').click();
    await expect(body(page).getByRole('alert')).toBeFocused();
    await expect(control('View aid package')).toHaveCount(20);
    await expect(control('View aid package').first()).toBeDisabled();
    await control('Keep the last loaded aid view').click();
    await expect(control('View aid package').first()).toBeEnabled();
    await control('Load more').click();
    await expect(control('Retry aid read')).toBeVisible();
    s.faults.scope = 0;
    await control('Retry aid read').click();
    await expect(control('View aid package')).toHaveCount(1);
    await control('View aid package').click();
    await expect(body(page)).toContainText('Aid package decisions');
    await control('Back to aid packages').click();
    await expect(control('View aid package')).toBeFocused();
    expect(s.calls.filter(c => c.url.includes('after=')).map(c => c.url)).toEqual(
        Array(4).fill(`/portal/api/aid/accounts/${s.account.id}/?after=${id(40)}`),
    );
    await control('Previous page').click();
    await expect(control('View aid package')).toHaveCount(20);
    s.alter = { package: r => ({ ...r, definition: { ...r.definition, account_id: id(999) } }) };
    await control('View aid package').first().click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Fictional terms');
    expect(s.errors).toEqual([]);
});

for (const mismatch of ['missing posting date', 'invalid transition']) {
    test(`owner grant evidence rejects a ${mismatch}`, async ({ page }) => {
        const state = await fixture(page, true, 'disbursed', { alter: { package: record => mismatch === 'missing posting date'
            ? { ...record, definition: { ...record.definition, disbursed_on: null } }
            : { ...record, history: record.history.map((entry, index) => index === 1
                ? { ...entry, status: 'declined' } : entry) },
        } });
        await button(page, 'View aid package').click();
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText('Applied to the term account');
        expect(state.errors).toEqual([]);
    });
}

for (const stage of ['scope', 'package', 'review']) test('staff aid clears a substituted student at ' + stage, async ({ page }) => {
    const alter = { [stage]: source => stage === 'scope'
        ? { ...source, student_id: id(91) }
        : { ...source, definition: { ...source.definition, student_id: id(91) } } };
    const s = await fixture(page, false, 'accepted', { alter });
    if (stage !== 'scope') await button(page, 'View aid package').click();
    if (stage === 'review') {
        await button(page, 'Disburse accepted aid').click();
        await body(page).getByLabel('Private staff reason', { exact: true }).fill(reason);
        await body(page).getByLabel('Funding verification reference', { exact: true }).fill(reference);
        await body(page).getByLabel(eligible, { exact: true }).check();
        await button(page, 'Review aid decision').click();
    }
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Fictional fall aid');
    await expect(body(page).getByRole('button', { name: /^Check directory privacy for / })).toHaveCount(0);
    expect(s.calls.some(c => c.path.endsWith('/confirm/'))).toBe(false);
    const notices = s.calls.filter(c => c.path.endsWith('/directory-privacy/'));
    expect([...new Set(notices.map(c => c.path))]).toEqual(['/sis/students/' + s.account.student_id + '/directory-privacy/']);
    expect(s.errors).toEqual([]);
});

for (const [kind, field, value] of [
    ['new', 'verify_enrollment', false],
    ['edit', 'liability', { id: id(91), code: 'OTHER', title: 'Fictional substituted account' }],
    ['accept', 'status', 'declined'],
    ['decline', 'account_id', id(88)],
    ['accept', 'terms', 'Fictional substituted terms'],
    ['cancel', 'total_minor', 1],
    ['offer', 'lines', []],
    ['disburse', 'status', 'returned'],
    ['return', 'currency', 'CAD'],
]) test(kind + ' clears a grant review with substituted ' + field, async ({ page }) => {
    const s = await setup(page, kind);
    s.alter = { review: r => ({ ...r, definition: { ...r.definition, [field]: value } }) };
    await button(page, 'Review aid decision').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Fictional substituted terms');
    await expect(button(page, 'Confirm reviewed aid decision')).toHaveCount(0);
    expect(s.calls.filter(c => c.path.endsWith('/aid/confirm/'))).toHaveLength(0);
    expect(s.errors).toEqual([]);
});

for (const kind of ['new', 'offer', 'accept', 'disburse', 'return']) {
    test(kind + ' refuses a receipt for another revision before reading the current decision', async ({ page }) => {
        const s = await setup(page, kind);
        await review(page);
        const previous = s.calls.length;
        s.alter = { commit: r => ({ ...r, version: r.version + 1 }) };
        await button(page, 'Confirm reviewed aid decision').click();
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        expect(s.calls.slice(previous).filter(c => c.path.includes('/aid/')).map(c => c.path.split('/').at(-2)))
            .toEqual(['confirm']);
        expect(s.errors).toEqual([]);
    });
}
