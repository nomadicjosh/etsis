const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const keys = ['tuition', 'fees', 'books', 'housing', 'food', 'transportation', 'personal', 'dependent_care', 'disability', 'loan_fees', 'licensing'];
async function fixture(page, portal = false, standard = false, need = false) {
    const account = { id: id(1), student_id: id(2), term_id: id(3), currency: 'USD', balance_minor: 12345, institutional_id: 'FICT.001' };
    const term = { id: id(3), code: 'FICT.FALL', starts_on: '2026-08-01', ends_on: '2026-12-20' };
    const preset = { id: id(5), version: 1, definition: { kind: 'preset', name: 'Fictional fall budget', year: 2026, term,
        currency: 'USD', costs: Object.fromEntries(keys.map(k => [k, k === 'tuition' ? 50000 : 0])), active: true } };
    const state = { account, preset, budget: null, calls: [], errors: [], denied: false, stale: false, late: false };
    const program = { id: id(11), code: 'FICT.UG', title: 'Fictional undergraduate program' };
    function needDefinition(data, costs) {
        const assistance = data.assistance || [{ label: 'FICTIONAL.PRIVATE.SCHOLARSHIP', minor: 20000 }];
        const coa = Object.values(costs).reduce((sum, minor) => sum + minor, 0), ofa = assistance.reduce((sum, a) => sum + a.minor, 0);
        return { pursuit_id: id(10), program, funding_program: data.funding_program || 'direct_subsidized',
            source: { id: id(12), year: 2026, number: 1, sai: -1500 }, assistance, qualified: true,
            coa_reference: data.coa_reference || 'FICTIONAL.PRIVATE.COA', assistance_reference: data.assistance_reference || 'FICTIONAL.PRIVATE.OFA',
            reviewed_on: '2026-08-10', result: { coa_minor: coa, sai_minor: -150000, effective_sai_minor: 0,
                assistance_minor: ofa, remaining_need_minor: Math.max(0, coa - ofa), remaining_coa_minor: Math.max(0, coa - ofa), assistance_above_cost_minor: Math.max(0, ofa - coa) } };
    }
    function record(d) {
        const version = (state.budget?.version || 0) + 1;
        return { id: id(6), version, definition: d,
            history: [...(state.budget?.history || []), { version, event_id: id(20 + version), operation_id: id(9), definition: d, recorded_at: '2026-08-10', reason: 'FICTIONAL.PRIVATE.REASON' }] };
    }
    if (portal || need) state.budget = record({ ...preset.definition, kind: 'student', account_id: account.id, ...(portal ? {} : { student_id: account.student_id }),
        ...(need ? { need_review: needDefinition({}, preset.definition.costs) } : {}),
        preset: { id: preset.id, version: 1, definition: preset.definition }, adjustment_reference: 'FICTIONAL.PRIVATE.REFERENCE' });
    function visible(r) {
        if (!portal) {
            if (!state.restricted) return { ...r, need_source_current: !state.needStale };
            const strip = d => ({ ...d, need_review: undefined });
            return { ...r, definition: strip(r.definition), history: r.history.map(h => ({ ...h, definition: strip(h.definition) })), need_restricted: true };
        }
        const safe = h => { const n = h.definition.need_review; const result = n ? { ...n.result } : null;
            if (result) { delete result.sai_minor; delete result.effective_sai_minor; }
            return { ...h.definition, preset: undefined, adjustment_reference: undefined,
                ...(n ? { need_review: { program: n.program, funding_program: n.funding_program, reviewed_on: n.reviewed_on, result } } : {}),
                total_minor: Object.values(h.definition.costs).reduce((sum, value) => sum + value, 0),
                version: h.version, recorded_at: h.recorded_at }; };
        const history = r.history.map(safe); return { id: r.id, account_id: state.wrongAccount ? id(999) : account.id, current: history.at(-1), history, need_source_current: !state.needStale };
    }
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route(/\/(sis|portal\/api)\//, async route => {
        const req = route.request(), u = new URL(req.url()), path = u.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, url: u.pathname + u.search, data, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/ui/data/accounts/') result.items = [account];
        if (path === `/sis/accounts/${account.id}/`) result = { ...account, entries: [], position: 2 };
        if (path === '/portal/api/me/') result = { person: { id: id(8), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], applications: [], restrictions: [], accounts: [account], transcript_requests: [], news: [] };
        if (path === '/portal/api/accounts/context/') result = {
            students: [{ id: account.student_id, institutional_id: account.institutional_id }], accounts: [account], payment_id: id(9),
        };
        if (path.includes('/attendance-budgets/')) {
            if (state.failOnce) {
                state.failOnce = false;
                return route.fulfill({ status: 409, json: { error: 'Fictional temporary budget read conflict.' } });
            }
            if (state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access lost.' } });
            if (path.endsWith('/receipt/')) {
                result.receipt = { id: id(6), account_id: account.id, version: 1, operation_id: id(9), event_id: id(21) };
            } else if (path.endsWith('/terms/')) result.items = [term];
            else if (path.endsWith('/need-sources/')) result.items = u.searchParams.get('kind') === 'pursuits' ?
                [{ id: id(10), program, status: 'active' }] : [{ id: id(12), year: 2026, number: 1, sai: -1500, disposition: 'reviewed' }];
            else if (path.endsWith('/review/')) {
                if (state.late) await new Promise(resolve => setTimeout(resolve, 180));
                const costs = Object.fromEntries(data.costs.map(c => [c.component, c.minor]));
                state.proposal = data.account_id ? { ...preset.definition, kind: 'student', account_id: account.id, ...(portal ? {} : { student_id: account.student_id }),
                    ...(data.need_enabled ? { need_review: needDefinition(data, costs) } :
                        data.active === false && state.budget?.definition.need_review ? { need_review: state.budget.definition.need_review } : {}),
                    costs, active: data.active, adjustment_reference: data.adjustment_reference,
                    preset: { id: preset.id, version: preset.version, definition: preset.definition } } :
                    { ...preset.definition, name: data.name, year: data.year, currency: data.currency, costs, active: data.active };
                result = { proposal: { version: data.version, id: data.account_id ? id(6) : preset.id, definition: state.proposal, reason: data.reason },
                    operation_id: id(9), review_token: 'fictional-cost-review' };
            } else if (path.endsWith('/confirm/')) {
                if (state.stale) { state.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional source changed.' } }); }
                if (data.account_id) state.budget = record(state.proposal);
                else { preset.definition = state.proposal; preset.version = data.version + 1; }
                result = { event_id: id(21 + data.version), id: data.account_id ? id(6) : preset.id, version: data.account_id ? state.budget.version : preset.version };
            } else if (portal && state.paged && path !== '/portal/api/attendance-budgets/') {
                result = { ...visible(state.budget), id: path.split('/').at(-2) };
            } else if (path.endsWith(`/${id(6)}/`)) result = visible(state.budget);
            else if (path.endsWith(`/${preset.id}/`)) result = { ...preset, history: [{ version: preset.version, operation_id: id(9), event_id: id(20 + preset.version), definition: preset.definition, recorded_at: '2026-08-10', reason: 'FICTIONAL.PRESET.REASON' }] };
            else if (u.searchParams.get('choices') || !u.searchParams.has('account_id')) result.items = [preset];
            else {
                result.items = state.budget ? [visible(state.budget)] : [];
                if (portal) result.account_id = account.id;
                if (portal && state.paged) {
                    const after = u.searchParams.get('after');
                    const items = after ? [41] : Array.from({ length: 20 }, (_, i) => 21 + i);
                    result.items = items.map(i => ({ ...visible(state.budget), id: id(i) }));
                    result.next_after = after ? null : id(40);
                }
            }
        }
        if (!portal && path.includes('/attendance-budgets/') && u.searchParams.has('account_id')) {
            Object.assign(result, { account_id: account.id, student_id: account.student_id, term_id: account.term_id, currency: account.currency });
        }
        if (path.endsWith('/attendance-budgets/')) {
            result.after = u.searchParams.get('after') || null;
            result.choices = u.searchParams.get('choices') === '1';
        }
        if (state.alter && path.startsWith('/sis/attendance-budgets/')) state.alter(result);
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
    await page.getByRole('button', { name: 'Review attendance budget', exact: true }).click();
    // Change the source only after the review has returned its proof, so the review itself is unaffected.
    await expect(page.getByRole('button', { name: 'Confirm attendance budget', exact: true })).toBeVisible(); s.stale = true;
    await page.getByRole('button', { name: 'Confirm attendance budget', exact: true }).click();
    await expect(page.getByLabel('Tuition', { exact: true })).toHaveValue('501');
    await expect(page.getByRole('button', { name: 'Confirm attendance budget', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review attendance budget', exact: true }).click();
    // Change the source only after the review has returned its proof, so the review itself is unaffected.
    await expect(page.getByRole('button', { name: 'Confirm attendance budget', exact: true })).toBeVisible(); s.denied = true;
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

async function needFields(page) {
    await page.getByLabel('Include a term financial-need review', { exact: true }).check();
    await page.getByLabel('Funding program being reviewed', { exact: true }).selectOption('direct_subsidized');
    await page.getByRole('button', { name: 'Load program pursuits', exact: true }).click();
    await page.getByLabel('Program pursuit', { exact: true }).selectOption(id(10));
    await page.getByRole('button', { name: 'Load matched ISIR records', exact: true }).click();
    await page.getByLabel('Reviewed ISIR for this award year', { exact: true }).selectOption(id(12));
    await page.getByLabel('Private program and period cost-qualification reference', { exact: true }).fill('FICTIONAL.COA.REVIEW');
    await page.getByLabel('Private complete assistance-review reference', { exact: true }).fill('FICTIONAL.ASSISTANCE.REVIEW');
}

test('term need reviews bind actual source choices, exact assistance and fresh qualification on a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 950 });
    const s = await fixture(page); await assign(page); await needFields(page);
    await page.getByRole('button', { name: 'Add assistance entry', exact: true }).click();
    await page.getByLabel('Non-sensitive assistance label', { exact: true }).fill('Fictional <script>scholarship</script>');
    await page.getByLabel('Applicable assistance amount (USD)', { exact: true }).fill('200.01');
    const qualified = page.getByLabel('I qualified these costs for the funding program and period and reviewed all applicable assistance and exclusions.', { exact: true });
    await qualified.check(); await reason(page);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    if (process.env.ETSIS_NEED_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_NEED_SCREENSHOT });
    await page.getByRole('button', { name: 'Review attendance budget', exact: true }).click();
    await expect(page.getByText('$299.99', { exact: true }).first()).toBeVisible();
    await page.getByLabel('Applicable assistance amount (USD)', { exact: true }).fill('201');
    await expect(qualified).not.toBeChecked();
    await expect(page.getByRole('button', { name: 'Confirm attendance budget', exact: true })).toHaveCount(0);
    await qualified.check(); await accept(page);
    const posted = s.calls.filter(c => c.path.endsWith('/confirm/')).at(-1).data;
    expect(posted.assistance[0].minor).toBe(20100); expect(posted.source_id).toBe(id(12)); expect(posted.need_qualified).toBe(true);
    expect(s.account.balance_minor).toBe(12345); expect(s.errors).toEqual([]);
});

test('need review corrections retain earlier figures and can explicitly withdraw only the current review', async ({ page }) => {
    const s = await fixture(page, false, false, true);
    await page.getByRole('button', { name: 'View budget', exact: true }).click();
    await page.getByRole('button', { name: 'Revise cost estimate', exact: true }).click();
    await page.getByRole('button', { name: 'Choose a publication', exact: true }).click();
    await expect(page.getByLabel('Include a term financial-need review', { exact: true })).toBeChecked();
    const qualified = page.getByLabel('I qualified these costs for the funding program and period and reviewed all applicable assistance and exclusions.', { exact: true });
    await expect(qualified).not.toBeChecked();
    await page.getByLabel('Include a term financial-need review', { exact: true }).uncheck();
    await reason(page); await accept(page);
    expect(s.calls.filter(c => c.path.endsWith('/confirm/')).at(-1).data.need_removed).toBe(true);
    expect(s.budget.definition.need_review).toBeUndefined(); expect(s.budget.history[0].definition.need_review.result.remaining_need_minor).toBe(30000);
    expect(s.errors).toEqual([]);
});

test('owner need results omit ISIR and external reference details and remain accessible', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 950 });
    const s = await fixture(page, true, false, true);
    await page.getByRole('button', { name: 'View budget', exact: true }).click();
    await expect(page.getByText('Calculated remaining need (planning)', { exact: true }).first()).toBeVisible();
    const content = await page.locator('#campus-dialog').textContent();
    expect(content).not.toContain('PRIVATE'); expect(content).not.toContain('Original annual Student Aid Index');
    expect((await new AxeBuilder({ page }).include('#campus-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(s.errors).toEqual([]);
});

test('need source access loss clears private fields', async ({ page }) => {
    const s = await fixture(page); await assign(page); await needFields(page);
    s.denied = true; await page.getByRole('button', { name: 'Load matched ISIR records', exact: true }).click();
    await expect(page.getByLabel('Private complete assistance-review reference', { exact: true })).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

test('restricted budget readers retain ordinary costs while stale sources require review', async ({ page }) => {
    const s = await fixture(page, false, false, true); s.restricted = true;
    await page.getByRole('button', { name: 'View budget', exact: true }).click();
    await expect(page.getByText('Estimated educational costs: $500.00', { exact: true }).first()).toBeVisible();
    await expect(page.getByRole('button', { name: 'Revise cost estimate', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Withdraw estimate', exact: true })).toHaveCount(0);
    await expect(page.getByText('ISIR read authority is required to view or revise this budget’s need review. The cost estimate remains available.', { exact: true })).toBeVisible();
    expect(await page.locator('#record-drawer').textContent()).not.toContain('PRIVATE.OFA');
    s.restricted = false; s.needStale = true;
    await page.getByRole('button', { name: 'Back to attendance budgets', exact: true }).click();
    await page.getByRole('button', { name: 'View budget', exact: true }).click();
    await expect(page.getByText('The ISIR or related casework changed. Reassess this need review before using it for further planning.', { exact: true })).toBeVisible();
    expect(s.budget.definition.need_review.result.remaining_need_minor).toBe(30000);
    expect(s.errors).toEqual([]);
});


test('owner budget paging keeps the accepted page on conflict, retries the cursor and clears mismatched details', async ({ page }) => {
    const s = await fixture(page, true);
    const modal = page.getByRole('dialog');
    const control = name => modal.getByRole('button', { name, exact: true });
    const read = '/portal/api/attendance-budgets/';
    s.paged = true;
    await control('Refresh this budget view').click();
    await expect(control('View budget')).toHaveCount(20);
    s.failOnce = true;
    await control('More budgets').click();
    await expect(modal.getByRole('alert')).toBeFocused();
    await expect(control('View budget')).toHaveCount(20);
    await expect(control('View budget').first()).toBeDisabled();
    await control('Keep the last loaded budget view').click();
    await expect(control('View budget').first()).toBeEnabled();
    s.failOnce = true;
    await control('More budgets').click();
    await control('Retry budget read').click();
    await expect(control('View budget')).toHaveCount(1);
    expect(s.calls.filter(c => c.url.includes('after=')).map(c => c.url)).toEqual(
        Array(3).fill(`${read}?account_id=${s.account.id}&after=${id(40)}`),
    );
    await control('View budget').click();
    await expect(modal.getByText('Budget revisions', { exact: true })).toBeVisible();
    await control('Back to attendance budgets').click();
    await expect(control('View budget')).toBeFocused();
    await control('Previous page').click();
    await expect(control('View budget')).toHaveCount(20);
    s.wrongAccount = true;
    await control('View budget').first().click();
    await expect(modal.getByRole('alert')).toContainText('no longer available to your account');
    await expect(modal.getByText('Fictional fall budget', { exact: true })).toHaveCount(0);
    await expect(control('Back to attendance budgets')).toHaveCount(0);
    expect(s.errors).toEqual([]);
});

for (const stage of ['publication', 'sources', 'review', 'history']) test('private budget rejects changed ' + stage + ' context', async ({ page }) => {
    const s = await fixture(page, false, false, stage === 'history');
    const press = name => page.getByRole('button', { name, exact: true }).press('Enter');
    if (stage === 'publication') {
        s.alter = result => { result.term_id = id(95); };
        await press('Assign a term budget');
    } else if (stage === 'history') {
        s.alter = result => { result.history[0].definition = { ...result.definition, account_id: id(96) }; };
        await press('View budget');
    } else {
        await assign(page);
        if (stage === 'sources') {
            await page.getByLabel('Include a term financial-need review', { exact: true }).check();
            s.alter = result => { result.student_id = id(97); };
            await press('Load program pursuits');
        } else {
            await reason(page);
            s.alter = result => { result.proposal.definition.student_id = id(98); };
            await press('Review attendance budget');
        }
    }
    await expect(page.getByText('This attendance budget is no longer available to your account.')).toBeVisible();
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional fall budget');
    await expect(page.getByLabel('Private staff reason', { exact: true })).toHaveCount(0);
    expect(s.calls.some(call => call.path.endsWith('/confirm/'))).toBe(false);
    expect(s.errors).toEqual([]);
});

for (const mismatch of ['id', 'account_id', 'operation_id', 'event_id', 'version', 'denied']) {
    test('budget lookup withholds the earlier decision after ' + mismatch, async ({ page }) => {
        const state = await fixture(page);
        await assign(page);
        await reason(page);
        await accept(page);
        const finder = page.locator('#drawer-body details').filter({ hasText: 'Find recorded budget decision' });
        await finder.locator('summary').press('Enter');
        const input = finder.getByLabel('Budget decision reference');
        await input.fill(id(9));
        await input.press('Enter');
        await expect(finder.locator('section[tabindex="-1"]')).toBeFocused();
        const lookup = state.calls.find(c => c.path.endsWith('/receipt/'));
        expect(lookup.csrf).toBeTruthy();
        expect(lookup.data).toEqual({ account_id: state.account.id, operation_id: id(9) });
        state.denied = mismatch === 'denied';
        state.alter = result => { if (result.receipt) result.receipt[mismatch] = mismatch === 'version' ? 2 : id(99); };
        await input.press('Enter');
        const drawer = page.locator('#drawer-body');
        if (['version', 'event_id'].includes(mismatch)) {
            await expect(finder.getByRole('status')).toContainText('could not be verified');
        } else {
            await expect(drawer.getByRole('status').filter({ hasText: 'This attendance budget is no longer' })).toBeVisible();
            await expect(drawer).not.toContainText('FICTIONAL.PRIVATE.REASON');
        }
        await expect(drawer).not.toContainText('Original budget decision');
        expect(state.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(1);
        expect(state.errors).toEqual([]);
    });
}
