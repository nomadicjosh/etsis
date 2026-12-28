"use strict";
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');

test('release check setup preserves stale edits, supports keyboard use and keeps retained artifacts outside setup', async ({ page }) => {
    let policy = { revision: 0, checks: [], include_standing: false }, reject = true, sequence = 10;
    const calls = [], errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname, raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = {};
        if (path === '/sis/transcript-policy/') {
            if (data && reject) {
                reject = false;
                return route.fulfill({ status: 409, json: { message: 'Reload release-check setup before saving.' } });
            }
            if (data) policy = { revision: policy.revision + 1, checks: data.checks, include_standing: data.include_standing };
            result = policy;
        } else if (path === '/sis/transcript-policy/check-id/') result = { id: id(++sequence) };
        else if ((path.startsWith('/sis/ui/data/') || path === '/sis/transcript-worklist/')) result = { items: [], next_after: null };
        else if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/transcript-worklist/') {
            // The worklist echoes the accepted filters, as TranscriptWorklistService::page does.
            const filters = new URL(route.request().url()).searchParams;
            Object.assign(result, { scope: filters.get('scope'), status: filters.get('status'),
                search: filters.get('search') ?? '', after: filters.get('after') || null });
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="transcripts"]').click();
    await page.getByRole('button', { name: 'Transcript setup', exact: true }).click();
    await expect(page.getByLabel('Include recorded academic standing', { exact: true })).not.toBeChecked();
    await page.getByLabel('Include recorded academic standing', { exact: true }).check();
    await page.getByRole('button', { name: 'Add check', exact: true }).click();
    const title = page.getByLabel('Check title', { exact: true });
    await expect(title).toBeFocused();
    await title.fill('Review release authorization');
    await page.getByLabel('Instructions', { exact: true }).fill('Verify the fictional authorization reference.');
    await page.getByLabel('Required at', { exact: true }).selectOption('both');
    await page.setViewportSize({ width: 375, height: 812 });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('button', { name: 'Save setup', exact: true }).click();
    await expect(title).toHaveValue('Review release authorization');
    await expect(page.locator('#drawer-body')).toContainText('Setup revision 0');
    await page.getByRole('button', { name: 'Save setup', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Setup revision 1');
    await page.getByText('Review release authorization', { exact: true }).click();
    await expect(page.getByLabel('Check title', { exact: true })).toHaveValue('Review release authorization');
    await page.getByRole('button', { name: 'Remove check', exact: true }).click();
    await expect(page.getByLabel('Check title', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Save setup', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Setup revision 2');
    const saves = calls.filter(call => call.path === '/sis/transcript-policy/' && call.data);
    expect(saves[0].data).toEqual(saves[1].data);
    expect(saves[1].data.checks[0]).toEqual({ id: id(11), label: 'Review release authorization',
        details: 'Verify the fictional authorization reference.', stage: 'both' });
    expect(saves[2].data).toEqual({ revision: 1, checks: [], include_standing: true, standing_definitions: null,
        standing_presentation: { periods: 'through_cutoff', show_dates: true },
        hold_rules: { hold_codes: [], balance_limit: null } });
    await expect(page.getByLabel('Include recorded academic standing', { exact: true })).toBeChecked();
    expect(calls.filter(call => call.data).every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(calls.some(call => call.path.includes('/documents/'))).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

test('official transcript hold rules are set by keyboard with accessible errors and saved with the setup', async ({ page }) => {
    let policy = { revision: 3, checks: [], include_standing: false,
        hold_rules: { hold_codes: ['LIB'], balance_limit: null } };
    const saves = [], errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const url = new URL(route.request().url()), path = url.pathname, raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        let result = {};
        if (path === '/sis/transcript-policy/') {
            if (data) {
                saves.push({ data, csrf: route.request().headers()['x-csrf-token'] });
                policy = { revision: policy.revision + 1, checks: data.checks, include_standing: data.include_standing,
                    hold_rules: data.hold_rules };
            }
            result = policy;
        } else if (path.startsWith('/sis/ui/data/') || path === '/sis/transcript-worklist/') {
            result = { items: [], next_after: null, scope: url.searchParams.get('scope'),
                status: url.searchParams.get('status'), held: url.searchParams.get('held') || 'all',
                search: url.searchParams.get('search') ?? '', after: url.searchParams.get('after') || null };
        } else if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="transcripts"]').click();
    await page.getByRole('button', { name: 'Transcript setup', exact: true }).click();
    await page.setViewportSize({ width: 375, height: 812 });
    const codes = page.getByLabel('Hold codes that block official transcripts', { exact: true });
    await expect(codes).toHaveValue('LIB');
    await codes.focus();
    await page.keyboard.press('End');
    await page.keyboard.type('\n bus \nlib');
    const balance = page.getByLabel('Hold official transcripts for a balance due', { exact: true });
    await expect(page.getByLabel('Hold when the balance due is over', { exact: true })).toBeHidden();
    await balance.focus();
    await page.keyboard.press('Space');
    const amount = page.getByLabel('Hold when the balance due is over', { exact: true });
    await amount.fill('12.345');
    await page.getByRole('button', { name: 'Save setup', exact: true }).click();
    await expect(page.locator('#transcript-hold-balance-error')).toHaveText('Enter a three-letter currency code and an amount of zero or more.');
    await expect(amount).toHaveAttribute('aria-invalid', 'true');
    await expect(amount).toBeFocused();
    expect(saves).toEqual([]);
    const scan = await new AxeBuilder({ page }).include('#drawer-body')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await amount.fill('50');
    await page.getByLabel('Currency code', { exact: true }).fill('cad');
    await page.getByRole('button', { name: 'Save setup', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Setup revision 4');
    expect(saves[0].data.hold_rules).toEqual({ hold_codes: ['BUS', 'LIB'],
        balance_limit: { amount_minor: 5000, currency: 'CAD' } });
    expect(saves[0].csrf).toBe('fictional-test-token');
    await expect(page.getByLabel('Hold when the balance due is over', { exact: true })).toHaveValue('50.00');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});
