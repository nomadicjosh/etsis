const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const base = '/sis/operations-console/';
const id = '01K00000000000000000000001';

async function fixture(page, { ready = true, uncertain = false } = {}) {
    let state = 'up'; let reviewed; const items = []; const requests = []; const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const input = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json') || '{}') : null;
        if (input) requests.push({ path, input, csrf: route.request().headers()['x-csrf-token'] });
        let data = { items: [], next_after: null };
        if (path === base) data = { maintenance: state, retry_after: 300, runner_ready: ready, items, next_after: null };
        else if (path === `${base}php-log/`) {
            data = { status: 'submitted', reference: '0123456789abcdef0123456789abcdef',
                delivery_confirmed: false, records_changed: false };
        } else if (path === `${base}review/`) {
            reviewed = input;
            data = { ...input, continuation: Boolean(input.previous), review_token: 'fictional-private-review' };
        } else if (path === `${base}execute/`) {
            if (reviewed.action === 'maintenance_down' && !uncertain) state = 'down';
            data = { id, action: reviewed.action, reason: reviewed.reason, status: uncertain ? 'uncertain' : 'completed',
                created_at: 1795982400, can_continue: reviewed.action === 'history_verify' && !reviewed.previous,
                result: { status: uncertain ? 'not_verified' : reviewed.action === 'history_verify' ? 'limited' : 'down', events_checked: 100, streams_completed: 1 } };
            items.unshift(data);
        } else if (path === `${base}${id}/`) data = items[0];
        await route.fulfill({ json: data, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return { items, requests, errors };
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
}

test('super administrators review bounded operations, invalidate changed reviews and return from saved results', async ({ page }) => {
    const f = await fixture(page);
    await page.goto('/admin/workspace/operations/');
    await expect(page.getByRole('heading', { name: 'Operations console', exact: true })).toBeVisible();
    await page.getByLabel('Reason for this operation', { exact: true }).fill('Fictional maintenance window.');
    await page.getByRole('button', { name: 'Review operation', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Run reviewed operation', exact: true })).toBeDisabled();
    expect(f.requests.some(r => r.path.endsWith('execute/'))).toBe(false);
    await page.getByLabel('Reason for this operation', { exact: true }).fill('Fictional corrected window.');
    await expect(page.getByRole('button', { name: 'Run reviewed operation', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review operation', exact: true }).click();
    await page.getByLabel('I reviewed this operation and its effect.').check();
    await accessible(page);
    await page.getByRole('button', { name: 'Run reviewed operation', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Operation result' })).toContainText('Completed');
    expect(f.requests.find(r => r.path.endsWith('execute/'))).toMatchObject({ input: { review_token: 'fictional-private-review' }, csrf: 'fictional-test-token' });
    await page.getByRole('region', { name: 'Your recent operations' }).getByRole('button', { name: 'Refresh status' }).click();
    await expect(page.getByRole('heading', { name: 'Maintenance: On', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'View result', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional corrected window.');
    await page.getByRole('button', { name: 'Back to operations', exact: true }).click();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show|hiding/);
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await page.screenshot({ path: test.info().outputPath('operations-console.png') });
    await page.setViewportSize({ width: 320, height: 900 });
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(await page.evaluate(() => Object.values(localStorage).join(' ').includes('fictional-private-review'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('history continuation is explicitly reviewed and uncertain outcomes offer inspection without rerun', async ({ page }) => {
    const f = await fixture(page);
    await page.goto('/admin/workspace/operations/');
    await page.getByLabel('Operation', { exact: true }).selectOption('history_verify');
    await expect(page.getByLabel('Retry interval in seconds')).not.toBeVisible();
    await page.getByLabel('Reason for this operation', { exact: true }).fill('Fictional bounded history review.');
    await page.getByRole('button', { name: 'Review operation', exact: true }).click();
    await page.getByLabel('I reviewed this operation and its effect.').check();
    await page.getByRole('button', { name: 'Run reviewed operation', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Operation result' })).toContainText('Batch limit reached');
    await page.getByRole('button', { name: 'Review next history batch', exact: true }).click();
    await expect(page.getByText('This check continues your earlier saved batch.', { exact: true })).toBeVisible();
    await page.getByLabel('Reason for this operation', { exact: true }).fill('Fictional next bounded batch.');
    await page.getByRole('button', { name: 'Review operation', exact: true }).click();
    await expect.poll(() => f.requests.filter(r => r.path.endsWith('review/')).at(-1)?.input).toMatchObject({ action: 'history_verify', previous: id });
    expect(f.requests.filter(r => r.path.endsWith('execute/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('unavailable runner disables execution and uncertain results require inspection', async ({ page }) => {
    await fixture(page, { ready: false });
    await page.goto('/admin/workspace/operations/');
    await expect(page.getByRole('button', { name: 'Review operation', exact: true })).toBeDisabled();
    await expect(page.getByText('The server CLI interpreter is not configured.', { exact: false })).toBeVisible();
    await accessible(page);
    await page.unroute('**/sis/**');
    const f = await fixture(page, { uncertain: true });
    await page.reload();
    await page.getByLabel('Reason for this operation', { exact: true }).fill('Fictional uncertain operation.');
    await page.getByRole('button', { name: 'Review operation', exact: true }).click();
    await page.getByLabel('I reviewed this operation and its effect.').check();
    await page.getByRole('button', { name: 'Run reviewed operation', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Operation result' })).toContainText('Outcome needs operator review');
    await expect(page.getByRole('button', { name: 'Run reviewed operation', exact: true })).toHaveCount(0);
    expect(f.requests.filter(r => r.path.endsWith('execute/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('web log probe works without the CLI runner and requires an explicit CSRF-protected click', async ({ page }) => {
    const f = await fixture(page, { ready: false });
    await page.goto('/admin/workspace/operations/');
    const probe = page.getByRole('button', { name: 'Send web log probe', exact: true });
    await expect(probe).toBeEnabled();
    expect(f.requests).toHaveLength(0);
    await probe.press('Enter');
    await expect(page.getByText(/Delivery is not confirmed.*0123456789abcdef0123456789abcdef/)).toBeVisible();
    expect(f.requests).toEqual([{ path: `${base}php-log/`, input: {}, csrf: 'fictional-test-token' }]);
    await expect(page.getByText('You have no saved operations.')).toBeVisible();
    await accessible(page);
});
