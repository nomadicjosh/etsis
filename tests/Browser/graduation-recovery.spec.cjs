const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, open, term } = require('./support/graduation-fixture.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = 'Fictional private graduation evidence.';
async function setup(page, action) {
    const s = await fixture(page, { eligible: action !== 'eligibility', awarded: ['correct', 'revoke'].includes(action) }); await open(page);
    const names = { eligibility: 'Review eligibility', confer: 'Review conferral', correct: 'Correct title or honors', revoke: 'Revoke credential', group: 'Group conferral queue' };
    await button(page, names[action]).click();
    if (action === 'group') {
        await body(page).getByLabel('Fictional Graduate 1 · S-FIX-1', { exact: true }).check();
        await body(page).getByLabel('Fictional Graduate 2 · S-FIX-2', { exact: true }).check();
    }
    if (['eligibility', 'correct'].includes(action)) {
        await body(page).getByLabel('Credential title', { exact: false }).fill('Fictional retained credential title');
        await body(page).getByLabel('Honors (optional)', { exact: true }).fill('Fictional distinction');
    }
    if (action === 'eligibility') {
        await body(page).getByLabel('Graduation date', { exact: false }).fill('2026-08-10');
        await body(page).getByLabel('Graduation term', { exact: false }).selectOption(term);
        await body(page).getByLabel('I verified the institution’s other graduation requirements and release clearances.', { exact: true }).check();
        await body(page).getByLabel('I reviewed any earlier-history gaps and verified the supporting records.', { exact: true }).check();
    }
    await body(page).getByLabel('Reason and supporting evidence', { exact: false }).fill(reason);
    return Object.assign(s, { action, review: action === 'group' ? 'Review selected conferrals' : 'Review decision',
        confirm: action === 'group' ? 'Confer selected group' : 'Confirm decision', read: action === 'group' ? 'queue' : 'current' });
}
for (const stage of ['current', 'history']) test(`a late denied owner graduation ${stage} cannot alter or notify a replacement task`, async ({ page }) => {
    const s = await fixture(page, { awarded: true }); await page.goto('/portal/student/progress/');
    if (stage === 'history') {
        await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Credential decision history', exact: true })).toBeVisible();
    }
    let release; s.gates[stage] = new Promise(resolve => { release = resolve; }); s.faults[stage] = 403;
    await page.getByRole('button', { name: stage === 'history' ? 'Credential decision history' : 'Graduation & credentials', exact: true }).click();
    const suffix = stage === 'history' ? '/graduation/history/' : '/graduation/';
    await expect.poll(() => s.calls.some(c => c.path.startsWith('/portal/api/') && c.path.endsWith(suffix))).toBe(true);
    await page.locator('.campus-student-main').evaluate(root => { root.replaceChildren(document.createElement('p')); root.firstChild.textContent = 'Fictional replacement task.'; });
    const returned = page.waitForResponse(r => r.url().endsWith(suffix)); release(); await returned;
    await page.waitForLoadState('networkidle'); await expect(page.locator('.campus-student-main')).toHaveText('Fictional replacement task.');
    await expect(page.locator('body')).not.toContainText('Fictional unavailable private graduation source.'); expect(s.errors).toEqual([]);
});
for (const stage of ['current', 'queue']) test(`a delayed initial graduation ${stage} cannot reopen a natively closed drawer`, async ({ page }) => {
    const s = await fixture(page); let release;
    if (stage === 'queue') await open(page);
    s.gates[stage] = new Promise(resolve => { release = resolve; });
    if (stage === 'current') await open(page); else await button(page, 'Group conferral queue').click();
    const suffix = stage === 'current' ? '/graduation/' : '/graduation-conferral/page/';
    await expect.poll(() => s.calls.some(c => c.path.endsWith(suffix))).toBe(true);
    await page.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(page.locator('#record-drawer')).not.toBeVisible();
    const returned = page.waitForResponse(r => r.url().endsWith(suffix)); release(); await returned;
    await page.waitForLoadState('networkidle'); await expect(page.locator('#record-drawer')).not.toBeVisible(); expect(s.errors).toEqual([]);
});
test('denied current and history reads clear the private graduation context', async ({ page }) => {
    const s = await fixture(page, { awarded: true }); s.faults.current = 403; await open(page);
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    s.faults.current = null; await open(page); s.faults.history = 403; await button(page, 'Credential decision history').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Bachelor of Arts'); expect(s.errors).toEqual([]);
});
test('owner history access loss clears retained credentials and local controls', async ({ page }) => {
    const s = await fixture(page, { awarded: true }); await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    s.faults.history = 403; await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await expect(page.locator('main')).toContainText('Your pursuit choices and selected private details have been cleared.');
    await expect(page.locator('main')).not.toContainText('Bachelor of Arts'); expect(s.errors).toEqual([]);
});
test('changing selected candidates invalidates a pending group review', async ({ page }) => {
    const s = await setup(page, 'group'); let release; s.gates.review = new Promise(resolve => { release = resolve; });
    await button(page, s.review).click(); await expect.poll(() => s.calls.some(c => c.path.endsWith('/graduation-conferral/review/'))).toBe(true);
    await body(page).getByLabel('Fictional Graduate 2 · S-FIX-2', { exact: true }).uncheck();
    const returned = page.waitForResponse(r => r.url().endsWith('/graduation-conferral/review/')); release(); await returned;
    await page.waitForLoadState('networkidle'); await expect(button(page, s.confirm)).toHaveCount(0);
    await expect(body(page).getByLabel('Fictional Graduate 1 · S-FIX-1', { exact: true })).toBeChecked();
    await expect(body(page).getByLabel('Fictional Graduate 2 · S-FIX-2', { exact: true })).not.toBeChecked(); expect(s.errors).toEqual([]);
});
async function review(page, s) { await button(page, s.review).click(); await expect(button(page, s.confirm)).toBeVisible(); }
for (const action of ['eligibility', 'confer', 'correct', 'revoke', 'group']) {
    for (const accepted of [false, true]) test(`${action} retains the original ${accepted ? 'accepted decision through a failed current read' : 'uncertain decision'} with protected keyboard recovery`, async ({ page }) => {
        const s = await setup(page, action); await review(page, s);
        if (accepted) s.faults[s.read] = 409; else s.confirmStatus = 503;
        await button(page, s.confirm).click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
        await expect(button(page, 'Revise review')).toBeDisabled(); await expect(button(page, 'Check current graduation record')).toBeDisabled();
        await page.keyboard.press('Escape'); await page.getByRole('button', { name: 'Close record', exact: true }).click();
        await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('[data-workspace="people"]').first().dispatchEvent('click'); await expect(retry).toBeVisible();
        await page.setViewportSize({ width: 320, height: 1000 }); const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
        await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
        expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        if (action === 'group' && accepted) { await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-graduation-group-recovery.png' }); }
        s.faults[s.read] = null; s.confirmStatus = null;
        await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
        const commits = s.calls.filter(c => c.path.endsWith('/confirm/')); expect(commits).toHaveLength(2); expect(commits[1].data).toEqual(commits[0].data);
        expect(s.errors).toEqual([]);
    });
    test(`${action} retains draft and selected candidates when definite refusal is followed by a failed refresh`, async ({ page }) => {
        const s = await setup(page, action); await review(page, s); s.confirmStatus = 409;
        await button(page, s.confirm).click(); await expect(button(page, s.confirm)).toBeDisabled();
        s.faults[s.read] = 503; await button(page, 'Revise review').click(); await expect(button(page, 'Revise review')).toBeEnabled();
        await expect(body(page)).toContainText(reason); s.faults[s.read] = null; await button(page, 'Revise review').click();
        await expect(body(page).getByLabel('Reason and supporting evidence', { exact: false })).toHaveValue(reason);
        if (action === 'group') for (const n of [1, 2]) await expect(body(page).getByLabel(`Fictional Graduate ${n} · S-FIX-${n}`, { exact: true })).toBeChecked();
        if (['eligibility', 'correct'].includes(action)) {
            await expect(body(page).getByLabel('Credential title', { exact: false })).toHaveValue('Fictional retained credential title');
            await expect(body(page).getByLabel('Honors (optional)', { exact: true })).toHaveValue('Fictional distinction');
        }
        if (action === 'eligibility') {
            await expect(body(page).getByLabel('Graduation date', { exact: false })).toHaveValue('2026-08-10');
            await expect(body(page).getByLabel('Graduation term', { exact: false })).toHaveValue(term);
            await expect(body(page).getByLabel('I reviewed any earlier-history gaps and verified the supporting records.', { exact: true })).toBeChecked();
        }
        await review(page, s); s.confirmStatus = null; await button(page, s.confirm).click(); await expect(button(page, s.confirm)).toHaveCount(0);
        const commits = s.calls.filter(c => c.path.endsWith('/confirm/')); expect(commits[1].data).not.toEqual(commits[0].data); expect(s.errors).toEqual([]);
    });
    test(`${action} clears private values after a denied current source read`, async ({ page }) => {
        const s = await setup(page, action); await review(page, s); s.faults[s.read] = 403;
        await button(page, s.confirm).click(); await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText(reason); await expect(button(page, 'Revise review')).toHaveCount(0); expect(s.errors).toEqual([]);
    });
    test(`${action} invalidates a pending review when draft evidence changes`, async ({ page }) => {
        const s = await setup(page, action); let release; s.gates.review = new Promise(resolve => { release = resolve; });
        await button(page, s.review).click(); await expect.poll(() => s.calls.some(c => c.path.endsWith('/review/'))).toBe(true);
        await body(page).getByLabel('Reason and supporting evidence', { exact: false }).fill('Fictional later unreviewed draft.');
        const returned = page.waitForResponse(r => r.url().endsWith('/review/')); release(); await returned;
        await page.waitForLoadState('networkidle'); await expect(button(page, s.confirm)).toHaveCount(0);
        await expect(body(page).getByLabel('Reason and supporting evidence', { exact: false })).toHaveValue('Fictional later unreviewed draft.'); expect(s.errors).toEqual([]);
    });
    test(`${action} ignores a late accepted confirmation after task teardown`, async ({ page }) => {
        const s = await setup(page, action); await review(page, s); let release;
        s.confirmGate = new Promise(resolve => { release = resolve; });
        const reads = s.calls.filter(c => c.path.endsWith('/graduation/') || c.path.endsWith('/graduation-conferral/page/')).length;
        await button(page, s.confirm).click(); await expect.poll(() => s.calls.some(c => c.path.endsWith('/confirm/'))).toBe(true);
        await body(page).evaluate(e => e.replaceChildren()); const returned = page.waitForResponse(r => r.url().endsWith('/confirm/')); release(); await returned;
        await page.waitForLoadState('networkidle'); await expect(button(page, s.confirm)).toHaveCount(0);
        expect(s.calls.filter(c => c.path.endsWith('/graduation/') || c.path.endsWith('/graduation-conferral/page/'))).toHaveLength(reads); expect(s.errors).toEqual([]);
    });
}
