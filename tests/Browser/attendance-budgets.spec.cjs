const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const keys = ['tuition', 'fees', 'books', 'housing', 'food', 'transportation', 'personal', 'dependent_care', 'disability', 'loan_fees', 'licensing'];
async function fixture(page, portal = false, standard = false) {
    const account = { id: id(1), student_id: id(2), term_id: id(3), currency: 'USD', balance_minor: 12345, institutional_id: 'FICT.001' };
    const term = { id: id(3), code: 'FICT.FALL', starts_on: '2026-08-01', ends_on: '2026-12-20' };
    const preset = { id: id(5), version: 1, definition: { kind: 'preset', name: 'Fictional fall budget', year: 2026, term,
        currency: 'USD', costs: Object.fromEntries(keys.map(k => [k, k === 'tuition' ? 50000 : 0])), active: true } };
    const state = { account, preset, budget: null, calls: [], errors: [], denied: false, stale: false, late: false };
    function record(d) {
        const version = (state.budget?.version || 0) + 1;
        return { id: id(6), version, definition: d,
            history: [...(state.budget?.history || []), { version, definition: d, recorded_at: '2026-08-10', reason: 'FICTIONAL.PRIVATE.REASON' }] };
    }
    if (portal) state.budget = record({ ...preset.definition, kind: 'student', account_id: account.id,
        preset: { id: preset.id, version: 1, definition: preset.definition }, adjustment_reference: 'FICTIONAL.PRIVATE.REFERENCE' });
    function visible(r) {
        if (!portal) return r;
        const safe = h => ({ ...h.definition, preset: undefined, adjustment_reference: undefined, version: h.version, recorded_at: h.recorded_at });
        const history = r.history.map(safe); return { id: r.id, current: history.at(-1), history };
    }
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const req = route.request(), u = new URL(req.url()), path = u.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/ui/data/accounts/') result.items = [account];
        if (path === `/sis/accounts/${account.id}/`) result = { ...account, entries: [], position: 2 };
        if (path === '/portal/api/me/') result = { person: { id: id(8), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], applications: [], restrictions: [], accounts: [account], transcript_requests: [], news: [] };
        if (path.includes('/attendance-budgets/')) {
            if (state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access lost.' } });
            if (path.endsWith('/terms/')) result.items = [term];
            else if (path.endsWith('/review/')) {
                if (state.late) await new Promise(resolve => setTimeout(resolve, 180));
                const costs = Object.fromEntries(data.costs.map(c => [c.component, c.minor]));
                state.proposal = data.account_id ? { ...preset.definition, kind: 'student', account_id: account.id,
                    costs, active: data.active, adjustment_reference: data.adjustment_reference,
                    preset: { id: preset.id, version: preset.version, definition: preset.definition } } :
                    { ...preset.definition, name: data.name, year: data.year, currency: data.currency, costs, active: data.active };
                result = { proposal: { id: data.account_id ? id(6) : preset.id, definition: state.proposal, reason: data.reason },
                    operation_id: id(9), review_token: 'fictional-cost-review' };
            } else if (path.endsWith('/confirm/')) {
                if (state.stale) { state.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional source changed.' } }); }
                if (data.account_id) state.budget = record(state.proposal);
                else { preset.definition = state.proposal; ++preset.version; }
                result = { id: data.account_id ? id(6) : preset.id, version: data.account_id ? state.budget.version : preset.version };
            } else if (path.endsWith(`/${id(6)}/`)) result = visible(state.budget);
            else if (path.endsWith(`/${preset.id}/`)) result = { ...preset, history: [{ version: preset.version, definition: preset.definition, recorded_at: '2026-08-10', reason: 'FICTIONAL.PRESET.REASON' }] };
            else if (u.searchParams.get('choices') || !u.searchParams.has('account_id')) result.items = [preset];
            else result.items = state.budget ? [visible(state.budget)] : [];
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    if (portal) {
        await page.goto('/portal/student/accounts/');
        await page.getByRole('button', { name: 'Cost of attendance', exact: true }).click();
    } else {
        await page.goto('/admin/workspace/accounts/');
        if (standard) await page.getByRole('button', { name: 'Standard term budgets', exact: true }).click();
        else { await page.locator('.record-link').first().click(); await recordAction(page, 'Cost of attendance'); }
    }
    return state;
}
async function assign(page) {
    await page.getByRole('button', { name: 'Assign a term budget', exact: true }).click();
    await page.getByRole('button', { name: 'Choose a publication', exact: true }).click();
}
async function reason(page) { await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional reviewed estimate.'); }
async function accept(page) {
    await page.getByRole('button', { name: 'Review attendance budget', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm attendance budget', exact: true }).click();
}
test('staff assigns an adjusted estimate, retains its standard source and withdraws it without changing the bill', async ({ page }) => {
    const s = await fixture(page); await assign(page);
    await page.getByLabel('Books, materials, supplies and equipment', { exact: true }).fill('25.50');
    await page.getByLabel('Individual adjustment evidence reference', { exact: true }).fill('FICTIONAL.ADJUSTMENT');
    await reason(page); await accept(page);
    await expect(page.getByText('Estimated educational costs: $525.50', { exact: true }).first()).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Retained standard publication', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Withdraw estimate', exact: true }).click();
    await expect(page.getByLabel('Tuition', { exact: true })).toHaveAttribute('readonly', '');
    await reason(page); await accept(page);
    await expect(page.getByText('Retired or withdrawn', { exact: true }).first()).toBeVisible();
    const posts = s.calls.filter(c => c.path.endsWith('/attendance-budgets/confirm/'));
    expect(posts).toHaveLength(2); expect(posts.every(c => c.csrf)).toBe(true);
    expect(posts[0].data.costs.find(c => c.component === 'books').minor).toBe(2550);
    expect(s.account.balance_minor).toBe(12345); expect(s.errors).toEqual([]);
});
test('edits invalidate proof and stale confirmation keeps the draft until access loss clears it', async ({ page }) => {
    const s = await fixture(page); await assign(page); await reason(page);
    await page.getByRole('button', { name: 'Review attendance budget', exact: true }).click();
    await page.getByLabel('Tuition', { exact: true }).fill('501');
    await expect(page.getByRole('button', { name: 'Confirm attendance budget', exact: true })).toHaveCount(0);
    await page.getByLabel('Individual adjustment evidence reference', { exact: true }).fill('FICTIONAL.REVIEW');
    await page.getByRole('button', { name: 'Review attendance budget', exact: true }).click(); s.stale = true;
    await page.getByRole('button', { name: 'Confirm attendance budget', exact: true }).click();
    await expect(page.getByLabel('Tuition', { exact: true })).toHaveValue('501');
    await expect(page.getByRole('button', { name: 'Confirm attendance budget', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review attendance budget', exact: true }).click(); s.denied = true;
    await page.getByRole('button', { name: 'Confirm attendance budget', exact: true }).click();
    await expect(page.getByText('This attendance budget is no longer available to your account.')).toBeVisible();
    await expect(page.getByLabel('Tuition', { exact: true })).toHaveCount(0); expect(s.errors).toEqual([]);
});
for (const [currency, value, minor] of [['JPY', '123', 123], ['KWD', '12.345', 12345]]) {
    test(`standard publication uses exact ${currency} precision and returns to its record`, async ({ page }) => {
        const s = await fixture(page, false, true);
        await page.getByRole('button', { name: 'Publish standard budget', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Back to standard budgets', exact: true })).toBeVisible();
        await page.getByLabel('Standard budget name', { exact: true }).fill('Fictional <script>plain text</script>');
        await page.getByLabel('Award-year start', { exact: true }).fill('2026');
        await page.getByLabel('Term', { exact: true }).selectOption(id(3));
        await page.getByLabel('Currency', { exact: true }).fill(currency);
        await page.getByLabel('Tuition', { exact: true }).fill(value); await reason(page); await accept(page);
        const post = s.calls.find(c => c.path.endsWith('/attendance-budgets/confirm/'));
        expect(post.data.costs.find(c => c.component === 'tuition').minor).toBe(minor);
        expect(await page.locator('script').filter({ hasText: 'plain text' }).count()).toBe(0);
        await expect(page.getByRole('button', { name: 'Publish a new revision', exact: true })).toBeVisible();
        expect(s.errors).toEqual([]);
    });
}
test('owner estimates are read only and accessible at 320px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 });
    const s = await fixture(page, true);
    await page.getByRole('button', { name: 'View budget', exact: true }).click();
    await expect(page.getByText('Estimated educational costs: $500.00', { exact: true }).first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Revise cost estimate', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Withdraw estimate', exact: true })).toHaveCount(0);
    expect(await page.locator('#campus-dialog').textContent()).not.toContain('FICTIONAL.PRIVATE');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    if (process.env.ETSIS_COST_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_COST_SCREENSHOT });
    expect(s.calls.every(c => !c.path.endsWith('/attendance-budgets/confirm/'))).toBe(true);
    expect(s.errors).toEqual([]);
});
