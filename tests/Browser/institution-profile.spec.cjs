const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

async function setup(page, options = {}) {
    const calls = [], errors = [];
    let profile = { name: options.name ?? '', version: options.version ?? 0, updated_at: options.updated ?? null, maximum: 120 };
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        calls.push({ path, method: req.method(), data, csrf: req.headers()['x-csrf-token'] });
        if (path === '/sis/ui/institution/profile/' && req.method() === 'GET') return route.fulfill({ json: profile });
        if (path === '/sis/ui/institution/profile/') {
            if (options.denied) return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            if (options.stale) return route.fulfill({ status: 409, json: {} });
            if (options.invalid) return route.fulfill({ status: 422, json: { errors: [{ field: 'name', message: 'x' }] } });
            profile = { ...profile, name: data.name, version: profile.version + 1, updated_at: '2026-08-10T17:00:00Z' };
            return route.fulfill({ json: profile });
        }
        await route.fulfill({ json: path === '/sis/ui/metrics/' ? { cards: [], intake: [], pipeline: [], queue: [] } : {} });
    });
    await page.goto('/admin/workspace/institution/');
    await expect(page.getByRole('heading', { name: 'Institution name', level: 1 })).toBeVisible();
    return { calls, errors };
}
async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    const layout = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    expect(layout.scroll).toBeLessThanOrEqual(layout.width);
}
const field = page => page.getByRole('textbox', { name: 'Institution name', exact: true });
const status = page => page.locator('#institution-profile-status');

test('an administrator names the institution once, with CSRF, and the saved name is announced', async ({ page }) => {
    const f = await setup(page);
    await expect(page.locator('#institution-profile-content')).toContainText('No institution name is saved.');
    await expect(field(page)).toHaveAttribute('maxlength', '120');
    await expect(field(page)).toHaveAttribute('aria-describedby', 'institution-profile-help');
    await accessible(page);
    await field(page).fill('  Fictional   Harbor College ');
    await page.getByRole('button', { name: 'Save institution name' }).click();
    await expect(status(page)).toHaveText('The institution name was saved.');
    await expect(status(page)).toBeFocused();
    await expect(page.locator('#institution-profile-summary')).toHaveText('Saved name: Fictional Harbor College');
    await expect(page.locator('#institution-profile-content')).toContainText('Last saved');
    const writes = f.calls.filter(call => call.method === 'POST');
    expect(writes).toHaveLength(1);
    expect(writes[0].csrf).toBe('fictional-test-token');
    expect(writes[0].data).toEqual({ version: 0, name: 'Fictional Harbor College' });
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test('clearing the name returns to general wording', async ({ page }) => {
    const f = await setup(page, { name: 'Fictional Harbor College', version: 3, updated: '2026-08-09T17:00:00Z' });
    await expect(field(page)).toHaveValue('Fictional Harbor College');
    await field(page).fill('   ');
    await page.getByRole('button', { name: 'Save institution name' }).click();
    await expect(status(page)).toHaveText('The institution name was cleared. Messages use general wording.');
    expect(f.calls.find(call => call.method === 'POST').data).toEqual({ version: 3, name: '' });
    await expect(page.locator('#institution-profile-summary')).toHaveText('No institution name is saved. Messages use general wording.');
});

test('a refused name is explained beside the field and keeps the draft', async ({ page }) => {
    await setup(page, { invalid: true });
    await field(page).fill('Fictional Harbor College');
    await page.getByRole('button', { name: 'Save institution name' }).click();
    const error = page.locator('#institution-profile-error');
    await expect(error).toHaveText('Use a single-line institution name of up to 120 characters.');
    await expect(field(page)).toHaveAttribute('aria-invalid', 'true');
    await expect(field(page)).toHaveAttribute('aria-describedby', 'institution-profile-help institution-profile-error');
    await expect(field(page)).toBeFocused();
    await expect(field(page)).toHaveValue('Fictional Harbor College');
    await accessible(page);
});

test('stale and denied saves say so without exposing server detail', async ({ page }) => {
    await setup(page, { stale: true });
    await field(page).fill('Fictional Harbor College');
    await page.getByRole('button', { name: 'Save institution name' }).click();
    await expect(status(page)).toHaveText(/changed in another window/);
    await expect(field(page)).toHaveValue('Fictional Harbor College');

    const denied = await page.context().newPage();
    await setup(denied, { denied: true });
    await field(denied).fill('Fictional Harbor College');
    await denied.getByRole('button', { name: 'Save institution name' }).click();
    await expect(status(denied)).toHaveText('You do not have access to the institution name.');
    await expect(denied.locator('body')).not.toContainText('FICTIONAL PRIVATE DETAIL');
});

test('the form reflows and stays usable by keyboard on a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    const f = await setup(page);
    await field(page).focus();
    await page.keyboard.type('Fictional Harbor College');
    await page.keyboard.press('Enter');
    await expect(status(page)).toHaveText('The institution name was saved.');
    expect(f.calls.filter(call => call.method === 'POST')).toHaveLength(1);
    await accessible(page);
});
