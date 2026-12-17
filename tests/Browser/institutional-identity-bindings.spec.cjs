const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { revealRecordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const person = id(14), owner = id(15), operation = id(16);
const panel = page => page.locator('#record-drawer');
async function fixture(page, options = {}) {
    const state = { posts: [], errors: [], linked: !!options.linked, version: options.linked ? 1 : 0, confirms: 0 };
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const body = req.postData(); const data = body ? JSON.parse(new URLSearchParams(body).get('_workspace_json')) : null;
        if (data) { expect(req.headers()['x-csrf-token']).toBe('fictional-test-token'); state.posts.push({ path, data }); }
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/people/')) result.items = [{ id: person, owner_user_id: owner,
            given_name: 'Fictional', family_name: 'Person', institutional_id: 'FICTIONAL-14' }];
        else if (path === `/sis/ui/people/${person}/`) result = { person: { id: { value: person }, ownerUserId: { value: owner },
            givenName: 'Fictional', familyName: 'Person', institutionalId: { value: 'FICTIONAL-14' } }, students: [], employees: [], accounts: [], applications: [] };
        else if (path.endsWith('/institutional-identities/')) {
            if (options.delay) await options.delay;
            result = { person_id: options.mismatch ? id(99) : person, name: 'Fictional Person', institutional_id: 'FICTIONAL-14',
                email: 'fictional@example.invalid', sign_in_enabled: true, version: state.version,
                providers: ['google', 'microsoft'].map(provider => ({ provider, configured: true, provider_enabled: false, eligible: true,
                    linked: provider === 'google' && state.linked, connection_matches: !options.trustMismatch, email_matches: true,
                    subject: provider === 'google' && state.linked ? 'fictional-google-subject' : null,
                    provider_email: provider === 'google' && state.linked ? 'fictional@example.invalid' : null })) };
        } else if (path.endsWith('/institutional-identities/review/')) {
            if (options.reviewDenied) return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            result = { person_id: person, name: 'Fictional Person', operation_id: operation, review_token: 'fictional-link-review-proof',
                provider: data.identity.provider, action: data.identity.action,
                subject: data.identity.subject || 'fictional-google-subject', provider_email: data.identity.provider_email || 'fictional@example.invalid' };
        } else if (path.endsWith('/institutional-identities/confirm/')) {
            state.confirms++;
            if (options.holdConfirm) await options.holdConfirm;
            if (options.denied) return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            if (options.stale) return route.fulfill({ status: 409, json: {} });
            if (options.uncertain && state.confirms === 1) return route.fulfill({ status: 503, json: {} });
            state.linked = data.identity.action === 'linked'; state.version = data.version + 1;
            result = { person_id: options.wrongReceipt && state.confirms === 1 ? id(99) : person,
                operation_id: operation, provider: data.identity.provider, action: data.identity.action, version: state.version };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/people/');
    await page.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await page.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Person', exact: true }).click();
    await revealRecordAction(page, 'Institutional identity links');
    await panel(page).getByRole('button', { name: 'Institutional identity links', exact: true }).click();
    if (!options.delay && !options.mismatch) await expect(panel(page).getByRole('article', { name: 'Google Workspace' })).toBeVisible();
    return state;
}
const google = page => panel(page).getByRole('article', { name: 'Google Workspace', exact: true });
async function review(page, linked = false) {
    const form = google(page);
    if (!linked) {
        await form.getByLabel('Google account subject ID', { exact: true }).fill('fictional-google-subject');
        await form.getByLabel('Verified provider email', { exact: true }).fill('fictional@example.invalid');
    }
    await form.getByLabel('Verification evidence reference', { exact: true }).fill('FICTIONAL-CASE-14 <script>');
    await form.getByLabel('Reason for this decision', { exact: true }).fill('Fictional independently verified mapping.');
    await form.getByRole('checkbox', { name: 'I independently verified this identity and its email against this person.', exact: true }).check();
    await form.getByRole('button', { name: linked ? 'Review removal of this link' : 'Review identity link', exact: true }).click();
    await expect(form.getByRole('heading', { name: 'Review the exact person and provider identity' })).toBeFocused();
}

test('staff deliberately review and link the same existing person without granting sign-in or roles', async ({ page }) => {
    const f = await fixture(page); await review(page);
    await expect(google(page)).toContainText('FICTIONAL-CASE-14 <script>'); await expect(google(page).locator('script')).toHaveCount(0);
    await google(page).getByRole('button', { name: 'Confirm this decision', exact: true }).click();
    await expect(panel(page).getByRole('status')).toContainText('This decision was accepted.');
    expect(f.posts.filter(row => row.path.endsWith('/confirm/'))).toHaveLength(1);
    expect(f.posts.at(-1).data.identity).toEqual({ provider: 'google', action: 'linked', subject: 'fictional-google-subject',
        provider_email: 'fictional@example.invalid', evidence_reference: 'FICTIONAL-CASE-14 <script>', verified_identity: true });
    expect(f.errors).toEqual([]);
});

test('unlink keeps an explicit review while a changed connection is clearly identified', async ({ page }) => {
    const f = await fixture(page, { linked: true, trustMismatch: true });
    await expect(google(page)).toContainText('The connection changed.'); await review(page, true);
    expect(f.posts.filter(row => row.path.endsWith('/confirm/'))).toHaveLength(0);
    await google(page).getByRole('button', { name: 'Confirm this decision', exact: true }).click();
    await expect(panel(page).getByRole('status')).toContainText('This decision was accepted.');
    expect(f.posts.at(-1).data.identity.subject).toBeNull(); expect(f.posts.at(-1).data.identity.provider_email).toBeNull();
});

test('uncertain identity confirmation retries exactly the original command and disables competing provider forms', async ({ page }) => {
    const f = await fixture(page, { uncertain: true }); await review(page);
    await expect(panel(page).getByRole('article', { name: 'Microsoft 365' }).getByRole('button', { name: 'Review identity link' })).toBeDisabled();
    await google(page).getByRole('button', { name: 'Confirm this decision' }).click();
    const retry = google(page).getByRole('button', { name: 'Retry the same confirmation' });
    await expect(retry).toBeFocused();
    for (const name of ['Back to person record', 'Refresh identity links', 'Revise']) {
        await expect(panel(page).getByRole('button', { name, exact: true })).toBeDisabled();
    }
    await page.keyboard.press('Escape');
    await expect(panel(page)).toBeVisible();
    await retry.press('Enter');
    await expect(panel(page).getByRole('button', { name: 'Refresh identity links' })).toBeEnabled();
    await expect(panel(page).getByRole('status')).toContainText('This decision was accepted.');
    const commands = f.posts.filter(row => row.path.endsWith('/confirm/')).map(row => row.data);
    expect(commands).toHaveLength(2); expect(commands[0]).toEqual(commands[1]);
});

for (const mode of ['denied', 'stale']) test(`${mode} confirmation clears personal identity context and focuses recovery`, async ({ page }) => {
    await fixture(page, { [mode]: true }); await review(page);
    await google(page).getByRole('button', { name: 'Confirm this decision' }).click();
    await expect(panel(page).getByRole('status')).toBeFocused();
    await expect(panel(page).getByRole('status')).toContainText(mode === 'denied' ? 'Access is no longer available' : 'review can no longer be used');
    await expect(panel(page)).not.toContainText('fictional@example.invalid');
    await expect(panel(page)).not.toContainText('FICTIONAL PRIVATE DETAIL');
});

test('a wrong person receipt cannot falsely confirm an identity decision', async ({ page }) => {
    await fixture(page, { wrongReceipt: true }); await review(page);
    await google(page).getByRole('button', { name: 'Confirm this decision' }).click();
    await expect(panel(page).getByRole('status')).not.toContainText('This decision was accepted.');
    await expect(google(page).getByRole('button', { name: 'Retry the same confirmation' })).toBeVisible();
});

test('revising an identity review discards its proof and requires fresh attestation', async ({ page }) => {
    const f = await fixture(page); await review(page);
    await google(page).getByRole('button', { name: 'Revise', exact: true }).click();
    await expect(google(page).getByRole('checkbox')).not.toBeChecked();
    await expect(google(page).getByRole('button', { name: 'Review identity link' })).toBeFocused();
    expect(f.posts.filter(row => row.path.endsWith('/confirm/'))).toHaveLength(0);
});

test('a detached identity read cannot restore the private person context', async ({ page }) => {
    let release; const waiting = new Promise(resolve => { release = resolve; });
    const f = await fixture(page, { delay: waiting });
    await panel(page).getByRole('button', { name: 'Back to person record' }).click(); release();
    await expect(panel(page).getByRole('heading', { name: 'Fictional Person', exact: true })).toBeVisible();
    await expect(panel(page)).not.toContainText('fictional@example.invalid'); expect(f.errors).toEqual([]);
});

test('identity review supports 320px, doubled text and keyboard confirmation without storing private drafts', async ({ page }) => {
    await fixture(page); await page.setViewportSize({ width: 320, height: 1000 });
    await page.addStyleTag({ content: 'html {font-size:200%}' }); await review(page);
    await page.keyboard.press('Tab'); await expect(google(page).getByRole('button', { name: 'Confirm this decision' })).toBeFocused();
    const scan = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.evaluate(() => Object.keys(localStorage).concat(Object.keys(sessionStorage)).some(key => /identity|sso|binding/i.test(key)))).toBe(false);
});
