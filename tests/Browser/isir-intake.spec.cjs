const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
async function fixture(page, awardYear = 2026) {
    const source = { year: awardYear, number: 1, given_name: 'Fictional', family_name: 'Applicant', birth_date: '2005-03-19',
        processed_on: '2026-08-09', sai: -1500, c_flag: true, verification: 'V5', rejects: ['13'],
        status: 'Processed with Action Required', source_reference: 'FICTIONAL <script>plain text</script>' };
    if (awardYear === 2027) source.processed_at = '2026-08-09T14:34:56-05:00';
    const state = { calls: [], errors: [], denied: false, matched: false, version: 1, disposition: 'pending' };
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route(/\/sis\//, async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path.startsWith('/sis/isir/') && state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access changed.' } });
        const person = { person_id: id(2), identity_version: 0, identity_verified: true,
            institutional_id: 'FICT.001', given_name: 'Fictional', family_name: 'Applicant' };
        if (path === '/sis/isir/') result.items = [{ id: id(1), year: awardYear, latest: 1, given_name: 'Fictional',
            family_name: 'Applicant', disposition: state.disposition, matched: state.matched }];
        if (path === `/sis/isir/${id(1)}/`) result = { id: id(1), version: state.version,
            state: { latest: 1, person: state.matched ? person : null, transactions: { 1: source }, disposition: state.disposition },
            history: [{ version: 1, action: 'received', actor_id: id(3), data: source, recorded_at: '2026-08-10T10:00:00Z', reason: 'Fictional received source.' }] };
        if (path.endsWith('/review/')) result = { operation_id: id(4), review_token: 'fictional-isir-proof',
            proposal: { action: data.action, reason: data.reason, data: data.action === 'matched' ? person : { disposition: data.choice } } };
        if (path.endsWith('/confirm/')) { state.matched = data.action !== 'unmatched'; ++state.version; if (data.action === 'reviewed') state.disposition = data.choice; result = { id: id(1), version: state.version }; }
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'ISIR intake and review', exact: true }).click();
    await page.getByRole('button', { name: 'View ISIR application', exact: true }).click();
    return state;
}
async function match(page) {
    await page.getByRole('button', { name: 'Match an existing person', exact: true }).click();
    await page.getByLabel('Existing institutional ID', { exact: true }).fill('FICT.001');
    await page.getByLabel('I verified at least two independent identifiers for this existing person').check();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional independent identifiers checked.');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
}
test('staff reviews exact existing-person match and records follow-up without losing the return path', async ({ page }) => {
    const state = await fixture(page); await match(page);
    await expect(page.getByText('FICT.001 · Fictional Applicant', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Record intake review', exact: true }).click();
    await page.getByLabel('Intake disposition', { exact: true }).selectOption('needs_followup');
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional verification follow-up assigned.');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByRole('paragraph').filter({ hasText: /^Follow-up required$/ })).toBeVisible();
    await page.getByRole('button', { name: 'Back to ISIR queue', exact: true }).click();
    await expect(page.getByRole('button', { name: 'View ISIR application', exact: true })).toBeVisible();
    const posts = state.calls.filter(call => call.path.endsWith('/confirm/'));
    expect(posts).toHaveLength(2); expect(posts.every(call => call.csrf)).toBe(true);
    expect(posts[0].data.verified).toBe(true); expect(posts[1].data.choice).toBe('needs_followup');
    expect(state.errors).toEqual([]);
});
test('editing the institutional person or reason invalidates the reviewed proof', async ({ page }) => {
    const state = await fixture(page); await match(page);
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toBeVisible();
    await page.getByLabel('Existing institutional ID', { exact: true }).fill('FICT.002');
    await expect(page.getByRole('button', { name: 'Confirm ISIR decision', exact: true })).toHaveCount(0);
    expect(state.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Matched institutional person', exact: true })).toBeVisible();
});
test('access loss clears sensitive record content during confirmation', async ({ page }) => {
    const state = await fixture(page); await match(page); state.denied = true;
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByText('This restricted ISIR record is no longer available to your account.')).toBeVisible();
    await expect(page.getByText('FICT.001 · Fictional Applicant', { exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Existing institutional ID', { exact: true })).toHaveCount(0);
});
test('source text stays inert and narrow-screen matching remains accessible', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const state = await fixture(page);
    await expect(page.getByText('Institutional batch reference: FICTIONAL <script>plain text</script>', { exact: true }).first()).toBeVisible();
    expect(await page.locator('script').filter({ hasText: 'plain text' }).count()).toBe(0);
    await match(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(state.errors).toEqual([]);
});
test('staff can remove an incorrect person match without inventing a replacement', async ({ page }) => {
    const state = await fixture(page); await match(page);
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Remove person matching', exact: true }).click();
    await page.getByLabel('Private staff reason', { exact: true }).fill('Fictional incorrect association removed pending investigation.');
    await page.getByRole('button', { name: 'Review ISIR decision', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Match an existing person', exact: true })).toBeVisible();
    expect(state.calls.filter(call => call.path.endsWith('/confirm/')).at(-1).data.action).toBe('unmatched');
});
test('a future award year and its supplied timestamp remain visible through reviewed matching', async ({ page }) => {
    await fixture(page, 2027);
    await expect(page.getByText('Award year: 2027–28', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('Source processed timestamp: 2026-08-09T14:34:56-05:00', { exact: true }).first()).toBeVisible();
    await match(page);
    const preview = page.getByRole('heading', { name: 'Review ISIR decision', exact: true }).locator('..');
    await expect(preview.getByText('Award year: 2027–28', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Confirm ISIR decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Correct person matching', exact: true })).toBeVisible();
    await expect(page.getByText('Award year: 2027–28', { exact: true }).first()).toBeVisible();
});
