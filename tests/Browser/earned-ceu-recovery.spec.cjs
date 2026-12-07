const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/earned-ceu-fixture.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => page.getByRole('button', { name, exact: true });
const reason = 'Fictional private retained CEU completion evidence.';
async function enter(page) {
    await page.getByLabel('Earned continuing education units (CEUs)', { exact: true }).fill('1.234');
    await page.getByLabel('Verified CEU completion date', { exact: true }).fill('2026-08-02');
    await page.getByLabel('Effective date of this CEU decision', { exact: true }).fill('2026-08-03');
    await page.getByLabel('Reason and institutional completion evidence', { exact: true }).fill(reason);
    await page.getByRole('checkbox', { name: /I verified the institutional evidence/ }).check();
}
async function review(page) {
    await button(page, 'Review earned CEUs').click();
    await expect(button(page, 'Confirm CEU decision')).toBeVisible();
}
async function retained(page) {
    for (const [label, value] of [
        ['Earned continuing education units (CEUs)', '1.234'],
        ['Verified CEU completion date', '2026-08-02'],
        ['Effective date of this CEU decision', '2026-08-03'],
        ['Reason and institutional completion evidence', reason],
    ]) await expect(page.getByLabel(label, { exact: true })).toHaveValue(value);
    await expect(page.getByRole('checkbox', { name: /I verified the institutional evidence/ })).toBeChecked();
}
for (const failure of [null, 409, 503]) test(`CEU recovery keeps the original proof after ${failure ? `accepted-command/current-read ${failure}` : 'command 503'}`, async ({ page }) => {
    const f = await fixture(page); await enter(page); await review(page);
    f.state.failure[failure ? 'view' : 'confirm'] = failure || 503;
    await button(page, 'Confirm CEU decision').click();
    const retry = button(page, 'Retry original request');
    await expect(retry).toBeEnabled();
    await expect(button(page, 'Change CEU decision')).toBeDisabled();
    await expect(button(page, 'Back to record')).toBeDisabled();
    await page.keyboard.press('Escape');
    await button(page, 'Close record').click();
    await expect(page.locator('#record-drawer')).toBeVisible();
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true })).toContainText('Alex Example');
    // Exercise the actual navigation handlers while the drawer traps ordinary pointer access.
    await page.locator('.workspace-nav-link[data-workspace="teaching"]').evaluate(el => el.click());
    await expect(page.locator('.workspace-nav-link[data-workspace="students"]')).toHaveAttribute('aria-current', 'page');
    await expect(page.getByRole('navigation', { name: 'Task navigation', exact: true })
        .getByRole('button', { name: 'Back to record', exact: true })).toBeDisabled();
    await expect(retry).toBeEnabled();
    await expect(body(page)).toContainText(reason);
    await page.setViewportSize({ width: 320, height: 950 });
    const fontSize = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize)))
        .toBeGreaterThanOrEqual(fontSize * 2);
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(await page.locator('#drawer-body .record-task-content')
        .evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    const closeBounds = await button(page, 'Close record').boundingBox();
    expect(closeBounds.x).toBeGreaterThanOrEqual(0);
    expect(closeBounds.x + closeBounds.width).toBeLessThanOrEqual(320);
    if (failure === 409) {
        await retry.scrollIntoViewIfNeeded();
        await page.screenshot({ path: '/tmp/etsis-ceu-recovery-phone.png' });
    }
    f.state.failure = {};
    await retry.focus(); await page.keyboard.press('Enter');
    await expect(body(page)).toContainText('Earned CEU decision recorded.');
    const commits = f.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(commits).toHaveLength(2); expect(commits[1].data).toEqual(commits[0].data);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('a refused CEU confirmation retains the whole draft through failed refresh and explicitly reviews the new source', async ({ page }) => {
    const f = await fixture(page); await enter(page); await review(page);
    f.state.failure.confirm = 409;
    await button(page, 'Confirm CEU decision').click();
    await expect(button(page, 'Confirm CEU decision')).toBeDisabled();
    f.state.failure.view = 503;
    await button(page, 'Change CEU decision').click();
    await expect(body(page)).toContainText('CEU evidence could not be read.');
    await expect(button(page, 'Confirm CEU decision')).toHaveCount(0);
    f.state.failure = {}; f.state.revision++;
    const reads = f.calls.filter(c => c.path.endsWith('/view/')).length;
    await button(page, 'Retry CEU evidence read').click(); await retained(page);
    expect(f.calls.filter(c => c.path.endsWith('/view/'))).toHaveLength(reads + 1);
    await review(page);
    const reviews = f.calls.filter(c => c.path.endsWith('/review/'));
    expect(reviews).toHaveLength(2);
    expect(reviews[1].data).toEqual({ ...reviews[0].data, expected_version: 3, expected_position: 4 });
    await button(page, 'Confirm CEU decision').click();
    await expect(body(page)).toContainText('Earned CEU decision recorded.');
    const commits = f.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(commits[1].data.review_token).not.toBe(commits[0].data.review_token);
    expect(f.errors).toEqual([]);
});

for (const stage of ['view', 'review', 'confirm', 'history', 'current']) test(`CEU ${stage} denial clears private evidence and named directory status`, async ({ page }) => {
    const f = await fixture(page, stage === 'view' ? { failure: { view: 403 } } : {});
    if (stage !== 'view') {
        await enter(page);
        if (['confirm', 'current'].includes(stage)) await review(page);
        f.state.failure[stage === 'current' ? 'view' : stage] = 403;
        await button(page, stage === 'review' ? 'Review earned CEUs' : stage === 'history'
            ? 'Earned CEU history' : 'Confirm CEU decision').click();
    }
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText(reason);
    await expect(page.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveCount(0);
    await expect(button(page, 'Confirm CEU decision')).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true })).not.toContainText('Alex Example');
    await expect(button(page, 'Back to record')).toBeEnabled();
    await page.keyboard.press('Escape');
    await expect(page.locator('#record-drawer')).toBeHidden();
    expect(f.errors).toEqual([]);
});

for (const stage of ['view', 'review', 'confirm', 'history']) test(`a delayed CEU ${stage} cannot restore a replaced task or start a private follow-up read`, async ({ page }) => {
    const f = await fixture(page); await enter(page);
    if (stage === 'confirm') await review(page);
    let release;
    f.state.gates[stage] = new Promise(resolve => { release = resolve; });
    const count = f.calls.length;
    await button(page, stage === 'view' ? 'Reload current academic evidence' : stage === 'review'
        ? 'Review earned CEUs' : stage === 'confirm' ? 'Confirm CEU decision' : 'Earned CEU history').click();
    await expect.poll(() => f.calls.length).toBe(count + 1);
    if (stage === 'review') await expect(page.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveCount(0);
    // Simulate external task teardown; ordinary navigation is deliberately locked while confirming.
    await page.locator('#drawer-body .record-task-content').evaluate(el => el.replaceWith(document.createTextNode('Replacement task')));
    const response = page.waitForResponse(r => new URL(r.url()).pathname === f.base + stage + '/');
    release(); await response; await page.waitForLoadState('networkidle');
    await expect(body(page)).toContainText('Replacement task');
    await expect(body(page)).not.toContainText(reason);
    await expect(button(page, 'Confirm CEU decision')).toHaveCount(0);
    expect(f.calls).toHaveLength(count + 1); expect(f.errors).toEqual([]);
});

test('denied CEU attempt discovery clears its named privacy status and permits a safe record return', async ({ page }) => {
    const f = await fixture(page, { list: true, failure: { records: 404 } });
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true })).not.toContainText('Alex Example');
    await button(page, 'Back to record').click();
    await expect(page.locator('#drawer-title')).toHaveText('Alex Example');
    expect(f.errors).toEqual([]);
});

test('failed CEU history during a pending review preserves an editable draft and suppresses the superseded review', async ({ page }) => {
    const f = await fixture(page); await enter(page);
    let release;
    f.state.gates.review = new Promise(resolve => { release = resolve; });
    await button(page, 'Review earned CEUs').click();
    await expect(page.getByLabel('Reason and institutional completion evidence', { exact: true })).toHaveCount(0);
    f.state.failure.history = 503;
    const failed = page.waitForResponse(r => new URL(r.url()).pathname === f.base + 'history/');
    await button(page, 'Earned CEU history').click(); await failed;
    const response = page.waitForResponse(r => new URL(r.url()).pathname === f.base + 'review/');
    release(); await response;
    await expect(body(page)).toContainText('CEU evidence could not be read.');
    f.state.failure = {};
    await button(page, 'Return to CEU decision').click();
    await retained(page); await expect(button(page, 'Confirm CEU decision')).toHaveCount(0);
    f.state.failure = {}; f.state.gates = {};
    await review(page); expect(f.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(2);
    expect(f.errors).toEqual([]);
});
