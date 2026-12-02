const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id } = require('./support/pell-cash-fixture.cjs');
const drawer = page => page.locator('[data-pell-paid-revision]');
const title = 'Revise a recorded paid Pell award';
const reviewName = 'Review paid-award revision';
const confirmName = 'Confirm paid-award revision';
const refreshName = 'Reload revised calculation and local money';
async function setup(page, target = 15000) {
    const s = await fixture(page, { role: 'reviser', awardOnly: true });
    const amounts = { target_minor: target, gross_minor: 20000, reduced_minor: 0, net_minor: 20000,
        excess_local_net_minor: Math.max(0, 20000 - target), target_above_local_net_minor: Math.max(0, target - 20000) };
    const preview = { previous_approved_minor: 369750, ...amounts, cash_followup_required: true,
        federal_followup_required: true, periods: [{ case_id: id(6), ...amounts,
            program: { id: id(2), code: 'FICT.UG', title: 'Fictional undergraduate program' },
            period: { id: id(3), code: 'FICT.SPRING', starts_on: '2027-01-05', ends_on: '2027-05-20' } }] };
    let release;
    const paused = new Promise(resolve => { release = resolve; }); s.releaseRevision = release;
    s.revisions = [];
    await page.route('**/sis/pell-awards/paid-revision/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const input = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        s.calls.push({ path, input, csrf: req.headers()['x-csrf-token'] });
        if (s.deny) return route.fulfill({ status: 403, json: { error: 'Fictional revision access revoked.' } });
        let response;
        if (path.endsWith('/context/')) response = { id: id(40), version: s.version, reviewed_on: '2027-01-06',
            context_id: id(500), source_token: 'FICTIONAL.PRIVATE.SOURCE.PROOF', preview, current_revision: null,
            revision_needed: !s.revisions.length };
        if (path.endsWith('/review/')) {
            if (s.delayRevision) await paused;
            response = { operation_id: id(501), review_token: 'FICTIONAL.PRIVATE.REVIEW.PROOF',
                proposal: { effective_on: input.effective_on, reason: input.reason, reference: input.reference, preview } };
        }
        if (path.endsWith('/confirm/')) {
            if (!s.accepted.has(input.operation_id)) {
                s.revisions.push(structuredClone(input));
                s.accepted.set(input.operation_id, { id: id(40), version: ++s.version, event_id: id(502) });
            }
            if (s.uncertain) { s.uncertain = false; return route.abort('failed'); }
            response = s.accepted.get(input.operation_id);
        }
        return route.fulfill({ json: response, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.getByRole('button', { name: title, exact: true }).click();
    return s;
}
async function qualify(page) {
    for (const c of await drawer(page).locator('input[type=checkbox][required]').all()) await c.check();
}
async function fill(page) {
    await page.getByLabel('Actual effective date of this revised calculation', { exact: true }).fill('2027-01-06');
    await page.getByLabel('Private revised-calculation evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.CALCULATION');
    await page.getByLabel('Private reason for this paid-award revision', { exact: true }).fill('Fictional actual revised calculation and follow-up.');
    await qualify(page);
}

for (const target of [15000, 0, 25000]) test(`Actual staff revision of ${target} retains pending follow-up and sends no target from the browser`, async ({ page }) => {
    const s = await setup(page, target); await fill(page);
    await page.getByRole('button', { name: reviewName, exact: true }).click();
    await expect(drawer(page)).toContainText('separate clearance required');
    await expect(page.getByRole('button', { name: refreshName, exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: confirmName, exact: true }).click();
    await expect(drawer(page)).toContainText('Complete the remaining cash and federal reconciliation.');
    expect(s.revisions).toHaveLength(1);
    const posts = s.calls.filter(c => c.path.includes('/paid-revision/') && /review|confirm/.test(c.path));
    expect(posts.every(c => Boolean(c.csrf))).toBe(true);
    expect(posts[0].input.target_minor).toBeUndefined();
    expect(posts[0].input.effective_on).toBe('2027-01-06');
    expect(posts[0].input.source_token).toBe('FICTIONAL.PRIVATE.SOURCE.PROOF');
    expect(s.errors).toEqual([]);
});

test('Uncertain revision freezes reload, navigation and editing while retaining an exact retry', async ({ page }) => {
    const s = await setup(page); await fill(page);
    await page.getByRole('button', { name: reviewName, exact: true }).click(); s.uncertain = true;
    await page.getByRole('button', { name: confirmName, exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry exact revision confirmation', exact: true })).toBeVisible();
    for (const name of [refreshName, 'Back to Pell award', 'Edit revision and review again']) {
        await expect(page.getByRole('button', { name, exact: true })).toHaveCount(0);
    }
    await page.getByRole('button', { name: 'Retry exact revision confirmation', exact: true }).click();
    const posts = s.calls.filter(c => c.path.endsWith('/paid-revision/confirm/'));
    expect(posts).toHaveLength(2); expect(posts[1].input).toEqual(posts[0].input);
    expect(s.revisions).toHaveLength(1); expect(s.errors).toEqual([]);
});

test('A changed delayed draft cannot expose confirmation and denied review clears private details', async ({ page }) => {
    const s = await setup(page); await fill(page); s.delayRevision = true;
    await page.getByRole('button', { name: reviewName, exact: true }).click();
    await page.getByLabel('Private revised-calculation evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.CHANGED');
    s.releaseRevision();
    await expect(drawer(page)).not.toHaveAttribute('aria-busy');
    await expect(page.getByRole('button', { name: confirmName, exact: true })).toHaveCount(0);
    expect(await drawer(page).locator('input[type=checkbox]:checked').count()).toBe(0);
    s.delayRevision = false; await qualify(page); s.deny = true;
    await page.getByRole('button', { name: reviewName, exact: true }).click();
    await expect(drawer(page)).toContainText('Private details have been cleared.');
    await expect(drawer(page)).not.toContainText('FICTIONAL.');
    expect(await page.evaluate(() => JSON.stringify([Object.entries(localStorage), Object.entries(sessionStorage)]))).not.toContain('FICTIONAL.');
    expect(s.errors).toEqual([]);
});

test('Revision form requires an actual date and supports keyboard review with 320px and 200 percent text', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); await setup(page, 0);
    await expect(page.getByLabel('Actual effective date of this revised calculation', { exact: true })).toHaveValue('');
    await fill(page); await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByRole('button', { name: reviewName, exact: true }).focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: confirmName, exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect((await new AxeBuilder({ page }).include('[data-pell-paid-revision]').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
});

test('Pending revision hides fresh recipient payments and reissues while retaining actual program returns', async ({ page }) => {
    const s = await fixture(page, { restored: true, paidRevisionPending: true });
    await expect(page.locator('[data-pell-cash]')).toContainText('A revised paid award awaits cash and federal reconciliation.');
    await expect(page.getByRole('button', { name: 'Record an actual recipient payment', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Record an actual recipient reissue', exact: true })).toHaveCount(0);
    const returns = s.calls.filter(c => /review|confirm/.test(c.path)); expect(returns).toHaveLength(0);
    await expect(page.getByRole('button', { name: 'Record an actual Pell program return', exact: true })).toBeVisible();
    expect(s.errors).toEqual([]);
});
