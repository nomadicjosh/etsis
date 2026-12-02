const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id } = require('./support/pell-cash-fixture.cjs');
const drawer = page => page.locator('[data-pell-paid-allocation]');
const title = 'Approve the revised paid Pell allocation';
const reviewName = 'Review revised Pell allocation';
const confirmName = 'Confirm revised Pell allocation';
const refreshName = 'Reload actual allocation sources';
const amountLabel = 'Actual approved amount for this period in USD';

async function setup(page, twoPeriods = false) {
    const s = await fixture(page, { role: 'reviser', awardOnly: true, paidRevision: true });
    const p = { case_id: id(6), program: { id: id(2), code: 'FICT.UG', title: 'Fictional undergraduate program' },
        period: { id: id(3), code: 'FICT.SPRING', starts_on: '2027-01-05', ends_on: '2027-05-20' },
        target_minor: 15000, gross_minor: 20000, reduced_minor: 0, net_minor: 20000 };
    const periods = [p];
    if (twoPeriods) periods.push({ ...structuredClone(p), case_id: id(7), target_minor: 0, gross_minor: 0, net_minor: 0,
        period: { id: id(4), code: 'FICT.SUMMER', starts_on: '2027-06-01', ends_on: '2027-07-20' } });
    let release; const paused = new Promise(resolve => { release = resolve; }); s.releaseAllocation = release;
    s.allocations = [];
    await page.route('**/sis/pell-awards/paid-allocation/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const input = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        s.calls.push({ path, input, csrf: req.headers()['x-csrf-token'] });
        if (s.deny) return route.fulfill({ status: 403, json: { error: 'Fictional allocation access revoked.' } });
        let response;
        if (path.endsWith('/context/')) response = { id: id(40), version: s.version, reviewed_on: '2027-01-06',
            context_id: id(500), source_token: 'FICTIONAL.PRIVATE.ALLOCATION.SOURCE',
            revision: { id: id(499), effective_on: '2027-01-06' }, current_allocation: null,
            preview: { periods, target_minor: 15000, net_minor: 20000 } };
        if (path.endsWith('/review/')) {
            if (s.delayAllocation) await paused;
            const rows = input.periods.map(choice => {
                const actual = periods.find(p => p.case_id === choice.case_id);
                return { ...actual, calculated_target_minor: actual.target_minor, rounding_target_minor: actual.target_minor,
                    approved_minor: choice.amount_minor,
                    excess_net_minor: Math.max(0, actual.net_minor - choice.amount_minor),
                    approved_above_net_minor: Math.max(0, choice.amount_minor - actual.net_minor) };
            });
            const keys = ['calculated_target_minor', 'rounding_target_minor', 'approved_minor', 'gross_minor', 'reduced_minor', 'net_minor',
                'excess_net_minor', 'approved_above_net_minor'];
            response = { operation_id: id(501), review_token: 'FICTIONAL.PRIVATE.ALLOCATION.REVIEW', proposal: {
                reason: input.reason, choice: { revision_id: input.revision_id, effective_on: input.effective_on,
                    external: input.external, reference: input.reference }, preview: { periods: rows,
                    ...Object.fromEntries(keys.map(key => [key, rows.reduce((sum, p) => sum + p[key], 0)])) } } };
        }
        if (path.endsWith('/confirm/')) {
            if (!s.accepted.has(input.operation_id)) {
                s.allocations.push(structuredClone(input));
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
async function fill(page, amount = '150.00') {
    await page.getByLabel('Actual effective date of this allocation', { exact: true }).fill('2027-01-06');
    const amounts = page.getByLabel(amountLabel, { exact: true });
    for (let i = 0; i < await amounts.count(); ++i) await amounts.nth(i).fill(i ? '0.00' : amount);
    await page.getByLabel('Actual external-use observation date', { exact: true }).fill('2027-01-06');
    await page.getByLabel('Actual annual-use inventory scope', { exact: true }).selectOption('other_schools_current_award_year');
    await page.getByLabel('Actual lifetime-use inventory scope', { exact: true }).selectOption('excluding_this_school_current_award_year');
    await page.getByLabel('Qualified annual use at other schools in percent', { exact: true }).fill('0');
    await page.getByLabel('Qualified lifetime use excluding this school’s current award year in percent', { exact: true }).fill('0');
    await page.getByLabel('Qualified annual eligibility limit', { exact: true }).selectOption('100');
    await page.getByLabel('Actual institutional rounding policy', { exact: true }).selectOption('cents');
    await page.getByLabel('Private complete external-use evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.EXTERNAL.USE');
    await page.getByLabel('Private allocation evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.ALLOCATION');
    await page.getByLabel('Private reason for approving this revised allocation', { exact: true }).fill('Fictional verified allocation and outstanding financial disposition.');
    await qualify(page);
}

test('Every revised period and actual observation requires an explicit choice including zero', async ({ page }) => {
    const s = await setup(page, true);
    await expect(page.getByLabel('Actual effective date of this allocation', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Actual external-use observation date', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Qualified annual use at other schools in percent', { exact: true })).toHaveValue('');
    await expect(page.getByLabel(amountLabel, { exact: true }).nth(1)).toHaveValue('');
    await fill(page); await page.getByRole('button', { name: reviewName, exact: true }).click();
    await expect(drawer(page)).toContainText('Local net requiring financial disposition');
    await page.getByRole('button', { name: confirmName, exact: true }).click();
    await expect(drawer(page)).toContainText('Financial and federal clearance remain pending.');
    await page.getByRole('button', { name: 'Back to Pell award', exact: true }).click();
    await expect(page.getByText(/^Retained period approval:/)).toBeVisible();
    expect(s.allocations[0].periods).toEqual([{ case_id: id(6), amount_minor: 15000 }, { case_id: id(7), amount_minor: 0 }]);
    expect(s.calls.filter(c => c.path.includes('/paid-allocation/') && /review|confirm/.test(c.path)).every(c => Boolean(c.csrf))).toBe(true);
    expect(s.calls.filter(c => /pell-posting|pell-cash/.test(c.path))).toHaveLength(0);
    expect(s.errors).toEqual([]);
});

test('Seven-decimal external use remains exact and year-round qualification must be deliberate', async ({ page }) => {
    const s = await setup(page); await fill(page, '0');
    await page.getByLabel('Qualified annual use at other schools in percent', { exact: true }).fill('0.0000001');
    await page.getByLabel('Qualified lifetime use excluding this school’s current award year in percent', { exact: true }).fill('599.0000000');
    await page.getByLabel('Qualified annual eligibility limit', { exact: true }).selectOption('150');
    const yearRound = page.getByLabel('I independently verified the actual year-round eligibility requirements.', { exact: true });
    await expect(yearRound).not.toBeChecked(); await expect(yearRound).toHaveAttribute('required');
    await qualify(page); await page.getByRole('button', { name: reviewName, exact: true }).click();
    const input = s.calls.find(c => c.path.endsWith('/paid-allocation/review/')).input;
    expect(input.external.annual_used_units).toBe(1); expect(input.external.lifetime_used_units).toBe(5990000000);
    expect(input.external.year_round_qualified).toBe(true);
    await page.getByRole('button', { name: 'Edit allocation and review again', exact: true }).click();
    await page.getByLabel('Qualified annual eligibility limit', { exact: true }).selectOption('100');
    await expect(yearRound).not.toBeChecked(); await expect(yearRound).not.toBeVisible();
    expect(s.errors).toEqual([]);
});

test('Uncertain allocation confirmation freezes all local navigation and retries the identical operation', async ({ page }) => {
    const s = await setup(page); await fill(page);
    await page.getByRole('button', { name: reviewName, exact: true }).click(); s.uncertain = true;
    await page.getByRole('button', { name: confirmName, exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry exact allocation confirmation', exact: true })).toBeVisible();
    for (const name of [refreshName, 'Back to Pell award', 'Edit allocation and review again']) {
        await expect(page.getByRole('button', { name, exact: true })).toHaveCount(0);
    }
    await page.getByRole('button', { name: 'Retry exact allocation confirmation', exact: true }).click();
    const posts = s.calls.filter(c => c.path.endsWith('/paid-allocation/confirm/'));
    expect(posts).toHaveLength(2); expect(posts[1].input).toEqual(posts[0].input);
    expect(s.allocations).toHaveLength(1); expect(s.errors).toEqual([]);
});

test('A changed delayed allocation drops its review and denied access clears private facts and proofs', async ({ page }) => {
    const s = await setup(page); await fill(page); s.delayAllocation = true;
    await page.getByRole('button', { name: reviewName, exact: true }).click();
    await page.getByLabel('Private allocation evidence reference', { exact: true }).fill('FICTIONAL.PRIVATE.CHANGED.ALLOCATION');
    s.releaseAllocation();
    await expect(drawer(page)).not.toHaveAttribute('aria-busy');
    await expect(page.getByRole('button', { name: confirmName, exact: true })).toHaveCount(0);
    expect(await drawer(page).locator('input[type=checkbox]:checked').count()).toBe(0);
    s.delayAllocation = false; await qualify(page); s.deny = true;
    await page.getByRole('button', { name: reviewName, exact: true }).click();
    await expect(drawer(page)).toContainText('Private details have been cleared.');
    await expect(drawer(page)).not.toContainText('FICTIONAL.');
    expect(await page.evaluate(() => JSON.stringify([Object.entries(localStorage), Object.entries(sessionStorage)]))).not.toContain('FICTIONAL.');
    expect(s.errors).toEqual([]);
});

test('Allocation review supports keyboard access at 320px and 200 percent text', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 }); await setup(page, true); await fill(page);
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByRole('button', { name: reviewName, exact: true }).focus(); await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: confirmName, exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect((await new AxeBuilder({ page }).include('[data-pell-paid-allocation]').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
});

for (const role of ['read', 'missing_ledger']) test(`Allocation controls require the independent award duty for ${role}`, async ({ page }) => {
    const s = await fixture(page, { role, awardOnly: true, paidRevision: true });
    await expect(page.getByRole('button', { name: title, exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});
