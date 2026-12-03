const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => `01K${String(n).padStart(23, '0')}`;
const secret = 'Fictional-browser-client-secret';
async function setup(page, options = {}) {
    const calls = [], errors = [];
    let confirmations = 0;
    const rows = ['google', 'microsoft'].map((provider, i) => ({
        id: id(i + 1), provider, version: options.existing ? 1 : 0, enabled: !!options.existing,
        students_enabled: false, secret_configured: !!options.existing,
        client_id: options.existing ? 'fictional-client.apps.googleusercontent.com' : '',
        authority: options.existing ? 'fictional.example' : '', email_domains: options.existing ? ['fictional.example'] : [],
        callback_url: `https://campus.example.invalid/auth/sso/${provider}/callback/`,
    }));
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        if (path === '/sis/ui/sso/settings/') {
            if (options.delayLoad) await options.delayLoad;
            return route.fulfill({ json: { items: rows } });
        }
        if (path.includes('/sso/') && data) {
            const provider = path.split('/')[4], row = rows.find(item => item.provider === provider);
            const summary = { ...row, enabled: data.settings.enabled, students_enabled: data.settings.students_enabled,
                client_id: data.settings.client_id, authority: data.settings.authority, email_domains: data.settings.email_domains,
                secret_configured: !data.settings.remove_credentials };
            if (path.endsWith('/review/')) return route.fulfill({ json: { operation_id: id(10), review_token: 'fictional-review-proof',
                settings: summary, removing: data.settings.remove_credentials, replacing_secret: !!data.settings.client_secret } });
            confirmations++;
            if (options.denied) return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE UPSTREAM DETAIL' } });
            if (options.stale) return route.fulfill({ status: 409, json: {} });
            if (options.uncertain && confirmations === 1) return route.fulfill({ status: 503, json: {} });
            return route.fulfill({ json: { operation_id: id(10), settings: { ...summary, version: row.version + 1,
                provider: options.wrongReceipt && confirmations === 1 ? 'microsoft' : provider } } });
        }
        await route.fulfill({ json: path === '/sis/ui/metrics/' ? { cards: [], intake: [], pipeline: [], queue: [] } : {} });
    });
    await page.goto('/admin/workspace/sso/');
    return { calls, errors };
}
function google(page) { return page.locator('article[aria-labelledby="institutional-sso-google-heading"]'); }
async function draft(page, existing = false) {
    const card = google(page);
    if (!existing) {
        await card.getByLabel('Client ID', { exact: true }).fill('fictional-client.apps.googleusercontent.com');
        await card.getByLabel('Client secret', { exact: true }).fill(secret);
        await card.getByLabel('Google Workspace domain', { exact: true }).fill('fictional.example');
        await card.getByLabel('Allowed email domains', { exact: true }).fill('fictional.example');
    }
    await card.getByLabel('Reason for this change', { exact: true }).fill('Fictional institutional approval.');
    await card.getByLabel('Enable this sign-in provider').check();
    await card.getByLabel('Also allow eligible students to use this provider').check();
}
async function review(page, existing = false) {
    await draft(page, existing);
    await google(page).getByRole('button', { name: 'Review settings', exact: true }).click();
    await expect(google(page).getByRole('heading', { name: 'Review institutional sign-in settings' })).toBeFocused();
}
async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    const layout = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth,
        outside: [...document.querySelectorAll('body *')].filter(el => el.getBoundingClientRect().right > innerWidth + 1).slice(0, 12).map(el => ({ tag: el.tagName, id: el.id, class: el.className, right: el.getBoundingClientRect().right })) }));
    expect(layout.scroll, JSON.stringify(layout)).toBeLessThanOrEqual(layout.width);
}

test('institutional setup reviews separate provider/student choices and confirms without showing a saved secret', async ({ page }) => {
    const f = await setup(page); await review(page);
    await expect(google(page)).not.toContainText(secret);
    await expect(google(page).getByLabel('Client secret', { exact: true })).toHaveValue('');
    await google(page).getByRole('button', { name: 'Confirm these settings' }).click();
    await expect(page.locator('#institutional-sso-status')).toContainText('Settings were accepted.');
    const writes = f.calls.filter(call => call.path.endsWith('/confirm/'));
    expect(writes).toHaveLength(1); expect(writes[0].csrf).toBe('fictional-test-token');
    expect(writes[0].data.settings.students_enabled).toBe(true);
    expect(writes[0].data.settings.client_secret).toBe(secret);
    expect(f.calls.some(call => call.path.includes('/microsoft/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('an uncertain confirmation retains exactly the same immutable command for an explicit retry', async ({ page }) => {
    const f = await setup(page, { uncertain: true }); await review(page);
    await google(page).getByRole('button', { name: 'Confirm these settings' }).click();
    await expect(page.locator('#institutional-sso-status')).toContainText('result could not be confirmed');
    await google(page).getByRole('button', { name: 'Retry the same confirmation' }).click();
    await expect(page.locator('#institutional-sso-status')).toContainText('Settings were accepted.');
    const writes = f.calls.filter(call => call.path.endsWith('/confirm/'));
    expect(writes).toHaveLength(2); expect(writes[1].data).toEqual(writes[0].data);
    expect(await page.evaluate(() => [Object.keys(localStorage), Object.keys(sessionStorage)].flat().some(key => /sso|secret/i.test(key)))).toBe(false);
});

test('a mismatched accepted receipt cannot falsely confirm a different provider', async ({ page }) => {
    await setup(page, { wrongReceipt: true }); await review(page);
    await google(page).getByRole('button', { name: 'Confirm these settings' }).click();
    await expect(page.locator('#institutional-sso-status')).not.toContainText('Settings were accepted.');
    await expect(google(page).getByRole('button', { name: 'Retry the same confirmation' })).toBeVisible();
});

test('revising discards the proof and requires a newly entered secret', async ({ page }) => {
    const f = await setup(page); await review(page);
    await google(page).getByRole('button', { name: 'Revise', exact: true }).click();
    await expect(google(page).getByLabel('Client secret', { exact: true })).toHaveValue('');
    await expect(google(page).getByRole('button', { name: 'Review settings', exact: true })).toBeFocused();
    expect(f.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0);
});

test('removing a saved connection requires a reason and separate review before erasing credentials', async ({ page }) => {
    const f = await setup(page, { existing: true });
    await draft(page, true);
    await google(page).getByRole('button', { name: 'Remove saved connection', exact: true }).click();
    await expect(google(page)).toContainText('Remove this connection and its saved secret');
    expect(f.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0);
    await google(page).getByRole('button', { name: 'Confirm these settings' }).click();
    await expect(page.locator('#institutional-sso-status')).toContainText('Settings were accepted.');
    const command = f.calls.find(call => call.path.endsWith('/confirm/')).data.settings;
    expect(command).toEqual({ enabled: false, students_enabled: false, remove_credentials: true,
        client_id: '', client_secret: '', authority: '', email_domains: [] });
});

for (const mode of ['denied', 'stale']) test(`${mode} confirmation clears pending private setup and focuses recovery`, async ({ page }) => {
    await setup(page, { [mode]: true }); await review(page);
    await google(page).getByRole('button', { name: 'Confirm these settings' }).click();
    await expect(page.locator('#institutional-sso-status')).toBeFocused();
    await expect(page.locator('#institutional-sso-status')).toContainText(mode === 'denied' ? 'no longer available' : 'no longer be used');
    await expect(page.getByRole('button', { name: 'Confirm these settings' })).toHaveCount(0);
    await expect(page.locator('body')).not.toContainText('FICTIONAL PRIVATE UPSTREAM DETAIL');
    if (mode === 'denied') await expect(page.locator('#institutional-sso-content')).toBeEmpty();
});

test('leaving sign-in setup suppresses a delayed response', async ({ page }) => {
    let release; const waiting = new Promise(resolve => { release = resolve; });
    const f = await setup(page, { delayLoad: waiting });
    await page.getByRole('link', { name: 'Overview', exact: true }).click(); release();
    await expect(page.locator('#institutional-sso-content')).toBeEmpty(); expect(f.errors).toEqual([]);
});

test('institutional setup and confirmation reflow with keyboard focus at 320px and doubled text', async ({ page }) => {
    await setup(page); await page.setViewportSize({ width: 320, height: 1000 });
    await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%'));
    await expect(google(page).getByLabel('Client ID', { exact: true })).toBeVisible(); await accessible(page);
    await review(page); await accessible(page);
    await page.keyboard.press('Tab');
    await expect(google(page).getByRole('button', { name: 'Confirm these settings' })).toBeFocused();
});
