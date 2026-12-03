const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { revealRecordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const person = id(14), target = id(17), operation = id(19);
const panel = page => page.locator('#record-drawer');
async function fixture(page, options = {}) {
    const state = { posts: [], errors: [], confirms: 0 };
    page.on('pageerror', e => state.errors.push(e.message));
    const summary = (intended = false) => ({ person_id: intended ? target : person,
        name: intended ? 'Fictional Intended Person' : 'Fictional Source Person',
        institutional_id: intended ? 'FICTIONAL-17' : 'FICTIONAL-14',
        email: intended ? 'intended@example.invalid' : 'source@example.invalid', sign_in_enabled: !intended });
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        if (data) { expect(req.headers()['x-csrf-token']).toBe('fictional-test-token'); state.posts.push({ path, data }); }
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/people/') {
            result.items = data.search === 'Intended' ? [{ id: target, given_name: 'Fictional', family_name: 'Intended Person', institutional_id: 'FICTIONAL-17' }]
                : [{ id: person, owner_user_id: id(15), given_name: 'Fictional', family_name: 'Source Person', institutional_id: 'FICTIONAL-14' }];
            if (options.paged && data.search === 'Intended' && !data.after) result = { items: [], next_after: id(16) };
        } else if (path === `/sis/ui/people/${person}/`) result = { person: { id: { value: person }, ownerUserId: { value: id(15) },
            givenName: 'Fictional', familyName: 'Source Person', institutionalId: { value: 'FICTIONAL-14' } }, students: [], employees: [], accounts: [], applications: [] };
        else if (path.endsWith('/institutional-identities/')) result = { person_id: person, name: summary().name,
            institutional_id: 'FICTIONAL-14', email: summary().email, sign_in_enabled: true, version: 1, can_recover: options.delegated !== true,
            providers: ['google', 'microsoft'].map(provider => ({ provider, configured: true, provider_enabled: true, eligible: true,
                linked: false, connection_matches: false, email_matches: false, subject: null, provider_email: null })) };
        else if (path.endsWith('/recovery/')) {
            if (options.contextDelay) await options.contextDelay;
            result = { source: options.wrongSource ? { ...summary(), person_id: id(99) } : summary(),
                providers: ['google', 'microsoft'].map(provider => ({ provider, linked: false,
                    issuer: provider === 'google' ? 'https://accounts.google.com' : 'https://login.microsoftonline.com/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee/v2.0',
                    subject: provider === 'google' ? 'fictional-disputed-subject' : '12345678-abcd-1234-abcd-123456789abc' })) };
        } else if (path.endsWith('/recovery/review/')) {
            if (options.reviewDelay) await options.reviewDelay;
            result = { source: summary(), target: summary(true), input: data.identity, reason: data.reason,
                identity: { provider: data.identity.provider, issuer: data.identity.issuer, subject: data.identity.subject },
                operation_id: operation, review_token: 'fictional-ownership-review', version: 2,
                will_unlink: !options.unlinked, target_has_link: !!options.targetLinked };
        } else if (path.endsWith('/recovery/confirm/')) {
            ++state.confirms;
            if (options.confirmDelay) await options.confirmDelay;
            if (options.status) return route.fulfill({ status: options.status, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            if (options.uncertain && state.confirms === 1) return route.fulfill({ status: 503, json: {} });
            result = { source_person_id: person, target_person_id: options.wrongReceipt && state.confirms === 1 ? id(99) : target,
                provider: data.identity.provider, operation_id: operation, action: 'ownership_corrected', version: 2,
                old_link_removed: !options.unlinked };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/people/');
    await page.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await page.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Source Person', exact: true }).click();
    await revealRecordAction(page, 'Institutional identity links');
    await panel(page).getByRole('button', { name: 'Institutional identity links', exact: true }).click();
    if (!options.delegated) await panel(page).getByRole('button', { name: 'Correct a wrong-person reservation', exact: true }).click();
    if (!options.delegated && !options.contextDelay && !options.wrongSource) await expect(panel(page).getByLabel('Exact provider issuer', { exact: true })).toBeVisible();
    return state;
}
async function review(page, provider = 'google', paged = false) {
    await panel(page).getByLabel('Identity provider', { exact: true }).selectOption(provider);
    await panel(page).getByLabel('Find the intended existing person', { exact: true }).fill('Intended');
    await panel(page).getByRole('button', { name: 'Find people', exact: true }).click();
    if (paged) await panel(page).getByRole('button', { name: 'Load more people', exact: true }).click();
    await panel(page).getByLabel('Intended existing person', { exact: true }).selectOption(target);
    await panel(page).getByLabel('Private verification evidence reference', { exact: true }).fill('FICTIONAL-CASE <script>');
    await panel(page).getByLabel('Reason for this correction', { exact: true }).fill('Fictional independently verified correction.');
    await panel(page).getByLabel('I independently verified both people and this provider identity.', { exact: true }).check();
    await panel(page).getByLabel('I reviewed the access impact and the need for a separate identity link.', { exact: true }).check();
    await panel(page).getByRole('button', { name: 'Review ownership correction', exact: true }).click();
}
for (const provider of ['google', 'microsoft']) test(`${provider} correction reviews both existing people and exact identity access impact`, async ({ page }) => {
    const f = await fixture(page, { targetLinked: true }); await review(page, provider);
    await expect(panel(page).getByRole('heading', { name: 'Review both people and the exact identity' })).toBeFocused();
    await expect(panel(page)).toContainText('intended@example.invalid');
    await expect(panel(page)).toContainText('The matching old provider link will be removed.');
    await expect(panel(page)).toContainText('another provider link');
    await expect(panel(page)).toContainText('Sign-in is disabled');
    await expect(panel(page)).toContainText('FICTIONAL-CASE <script>');
    await expect(panel(page).locator('script')).toHaveCount(0);
    await panel(page).getByRole('button', { name: 'Confirm ownership correction', exact: true }).click();
    await expect(panel(page).getByRole('status')).toContainText('The correction was accepted.');
    expect(f.posts.filter(row => row.path.endsWith('/recovery/confirm/'))).toHaveLength(1);
    expect(f.posts.at(-1).data.identity.provider).toBe(provider);
    expect(f.posts.some(row => /(?:create|password|roles|signup)/.test(row.path))).toBe(false);
    expect(await page.evaluate(() => Object.keys(localStorage).length + Object.keys(sessionStorage).length)).toBe(0);
    expect(f.errors).toEqual([]);
});
for (const mode of ['uncertain', 'wrongReceipt']) test(`${mode} result retries exactly the original reviewed command`, async ({ page }) => {
    const f = await fixture(page, { [mode]: true }); await review(page);
    await panel(page).getByRole('button', { name: 'Confirm ownership correction', exact: true }).click();
    await expect(panel(page).getByRole('status')).not.toContainText('The correction was accepted.');
    await panel(page).getByRole('button', { name: 'Retry the same ownership confirmation', exact: true }).click();
    await expect(panel(page).getByRole('status')).toContainText('The correction was accepted.');
    const commands = f.posts.filter(row => row.path.endsWith('/recovery/confirm/')).map(row => row.data);
    expect(commands).toHaveLength(2); expect(commands[0]).toEqual(commands[1]);
});
for (const status of [409, 422]) test(`${status} clears the proof and keeps the correction draft for a fresh review`, async ({ page }) => {
    await fixture(page, { status }); await review(page);
    await panel(page).getByRole('button', { name: 'Confirm ownership correction', exact: true }).click();
    await expect(panel(page).getByRole('status').first()).toBeFocused();
    await expect(panel(page).getByLabel('Reason for this correction', { exact: true })).toHaveValue('Fictional independently verified correction.');
    await expect(panel(page).getByLabel('Intended existing person', { exact: true })).toHaveValue(target);
    await expect(panel(page).getByRole('checkbox').first()).not.toBeChecked();
    await expect(panel(page).getByRole('button', { name: 'Confirm ownership correction', exact: true })).toHaveCount(0);
    await expect(panel(page)).not.toContainText('FICTIONAL PRIVATE DETAIL');
});
for (const status of [401, 403, 404]) test(`${status} clears both people and protected correction fields`, async ({ page }) => {
    await fixture(page, { status }); await review(page);
    await panel(page).getByRole('button', { name: 'Confirm ownership correction', exact: true }).click();
    if (status === 401) {
        await expect(page).toHaveURL(/\/login\//);
        await expect(page.locator('body')).not.toContainText('source@example.invalid');
        await expect(page.locator('body')).not.toContainText('intended@example.invalid');
        return;
    }
    await expect(panel(page).getByRole('status')).toBeFocused();
    await expect(panel(page)).not.toContainText('source@example.invalid');
    await expect(panel(page)).not.toContainText('intended@example.invalid');
    await expect(panel(page).locator('input,textarea,select')).toHaveCount(0);
    await expect(panel(page)).not.toContainText('FICTIONAL PRIVATE DETAIL');
});
test('revision requires new attestations and pages through existing people without creating one', async ({ page }) => {
    const f = await fixture(page, { paged: true, unlinked: true }); await review(page, 'google', true);
    await expect(panel(page)).toContainText('There is no matching active old link to remove.');
    await panel(page).getByRole('button', { name: 'Revise correction', exact: true }).click();
    await expect(panel(page).getByRole('checkbox').first()).not.toBeChecked();
    await expect(panel(page).getByRole('button', { name: 'Review ownership correction', exact: true })).toBeFocused();
    expect(f.posts.some(row => row.path === '/sis/ui/data/people/' && row.data.after === id(16))).toBe(true);
    expect(f.confirms).toBe(0);
});
for (const phase of ['context', 'review', 'confirm']) test(`closing during delayed ${phase} ignores the private response`, async ({ page }) => {
    let release; const delay = new Promise(resolve => { release = resolve; });
    const f = await fixture(page, { [`${phase}Delay`]: delay });
    if (phase !== 'context') {
        if (phase === 'review') { const action = review(page); await expect.poll(() => f.posts.some(row => row.path.endsWith('/recovery/review/'))).toBe(true); await action; }
        else { await review(page); await panel(page).getByRole('button', { name: 'Confirm ownership correction', exact: true }).click();
            await expect.poll(() => f.confirms).toBe(1); }
    }
    await panel(page).getByRole('button', { name: 'Close record', exact: true }).click();
    release(); await expect(panel(page)).not.toBeVisible();
    await expect(panel(page).locator('#drawer-body')).toBeEmpty();
    expect(f.errors).toEqual([]);
});
test('delegated link operators have no ownership-recovery control', async ({ page }) => {
    await fixture(page, { delegated: true });
    await expect(panel(page).getByRole('article', { name: 'Google Workspace', exact: true })).toBeVisible();
    await expect(panel(page).getByRole('button', { name: 'Correct a wrong-person reservation', exact: true })).toHaveCount(0);
});
test('a mismatched source context exposes no person or correction form', async ({ page }) => {
    await fixture(page, { wrongSource: true });
    await expect(panel(page).getByRole('status')).toContainText('could not be completed');
    await expect(panel(page)).not.toContainText('source@example.invalid');
    await expect(panel(page).locator('input')).toHaveCount(0);
});
test('recovery form and exact review reflow with doubled text and accessible keyboard controls', async ({ page }) => {
    await fixture(page); await page.setViewportSize({ width: 320, height: 800 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    for (const reviewed of [false, true]) {
        if (reviewed) await review(page, 'microsoft');
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        const axe = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();
        expect(axe.violations).toEqual([]);
    }
    await page.screenshot({ path: '/tmp/etsis-sso-ownership-phone.png', fullPage: true });
});
