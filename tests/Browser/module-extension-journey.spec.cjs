'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, post, facts } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };

test('an explicitly enabled module adds a protected page, API and hooks without changing student facts', async ({ page }) => {
    await start(page, '?module_example=1');
    const before = await facts(page);
    const api = '/sis/ui/modules/example/status/';
    const preview = '/sis/ui/modules/example/preview/status/';
    const denied = await page.request.get(api, { headers: { Accept: 'application/json' } });
    expect(denied.status(), await denied.text()).toBe(403);
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/');
    const link = page.getByRole('link', { name: 'Example module', exact: true });
    await expect(link).toHaveAttribute('href', '/admin/modules/example/');
    await link.click();
    await expect(page.getByRole('heading', { name: 'Example module', exact: true })).toBeVisible();
    await expect(page.getByText('Module filters are active.', { exact: false })).toBeVisible();
    const asset = await page.request.get('/assets/modules/example/example.css');
    expect(asset.ok()).toBe(true);
    expect(asset.headers()['content-type']).toContain('text/css');
    await page.setViewportSize({ width: 320, height: 812 });
    expect((await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const status = await page.request.get(api, { headers: { ...staff, Accept: 'application/json' } });
    expect(status.status()).toBe(200);
    expect(status.headers()['cache-control']).toContain('no-store');
    expect(status.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await status.json()).toEqual({ enabled: true });

    await page.goto('/admin/');
    expect((await post(page, preview, {}, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    const accepted = await post(page, preview, {}, staff);
    expect(accepted.status()).toBe(200);
    expect(await accepted.json()).toEqual({ enabled: true });
    expect((await post(page, preview.replace('/status/', '/unknown/'), {}, staff)).status()).toBe(404);
    expect(await facts(page)).toEqual(before);
});

test('an installed but disabled module has no private route or workspace link', async ({ page }) => {
    await start(page, '?module_example=0');
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/');
    await expect(page.getByRole('link', { name: 'Example module', exact: true })).toHaveCount(0);
    const response = await page.request.get('/sis/ui/modules/example/status/', {
        headers: { ...staff, Accept: 'application/json' },
    });
    expect(response.status(), await response.text()).toBe(404);
});
