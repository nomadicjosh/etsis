const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { workspaceTool } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');

async function fixture(page, options = {}) {
    const s = { calls: [], errors: [], version: 0, enabled: false, history: [], reject: options.reject, uncertain: options.uncertain, accepted: new Map(), reloadFail: options.reloadFail };
    s.settings = { year: 2027, source_kind: 'School', source_routing_id: '', reporting_routing_id: '', attended_routing_id: '', enrollment_school_code: '', participation_reference: '', transport: 'saig' };
    const records = new Map([2027, 2026].map(year => [year, { settings: { ...s.settings, year }, version: 0, enabled: false, history: [] }]));
    let release;
    const delayed = new Promise(resolve => { release = resolve; });
    page.on('pageerror', error => s.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const url = new URL(route.request().url()), path = url.pathname;
        const raw = route.request().postData(), input = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path.startsWith('/sis/pell-settings/')) {
            s.calls.push({ path, year: url.searchParams.get('year'), input, csrf: route.request().headers()['x-csrf-token'] });
            if (s.reject) { const status = s.reject; s.reject = null; await route.fulfill({ status, json: { error: 'Fictional institution settings changed.' } }); return; }
            if (path.endsWith('/review/')) {
                if (options.delayed) await delayed;
                const { enabled, qualified, reason, version, ...settings } = input;
                result = { proposal: { definition: { enabled, settings, qualified }, reason }, operation_id: id(8), review_token: 'FICTIONAL.PRIVATE.REVIEW' };
            } else if (path.endsWith('/confirm/')) {
                const key = JSON.stringify(input);
                if (!s.accepted.has(key)) {
                    const { enabled, qualified, reason, version, operation_id, review_token, ...settings } = input;
                    const record = records.get(settings.year);
                    s.settings = settings; s.enabled = enabled; s.version = record.version + 1; s.history = record.history;
                    s.history.unshift({ version: s.version, recorded_at: '2026-12-21T12:00:00Z', reason, definition: { settings, enabled } });
                    records.set(settings.year, { settings, enabled, version: s.version, history: s.history });
                    s.accepted.set(key, { id: id(settings.year), version: s.version, event_id: id(9) });
                }
                result = s.accepted.get(key);
                if (s.uncertain) { s.uncertain = false; await route.abort('failed'); return; }
            } else {
                if (s.reloadFail && s.version > 0) { s.reloadFail = false; await route.fulfill({ status: 500, json: { error: 'Fictional status retrieval failed.' } }); return; }
                const year = Number(url.searchParams.get('year') || 2027), record = records.get(year);
                Object.assign(s, record);
                result = { id: id(year), year, years: [2027, 2026], readiness: { authorizations_available: year === 2026 }, version: s.version, selected_version: s.version, enabled: s.enabled,
                settings: s.settings, providers: options.provider ? ['saig', 'fictional-gateway'] : ['saig'], history: s.history, next_before: null };
            }
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/students/', { waitUntil: 'domcontentloaded' });
    await workspaceTool(page, 'Pell settings');
    await expect(page.locator('#drawer-body').getByRole('heading', { name: 'Pell settings', exact: true })).toBeVisible();
    return { s, release };
}

async function fill(page, { year = 2026, enabled = true } = {}) {
    const select = page.getByLabel('Award year', { exact: true });
    if (await select.inputValue() !== String(year)) await select.selectOption(String(year));
    const enable = page.getByLabel('Enable approved Pell award authorizations for this year', { exact: true });
    if (enabled) { await expect(enable).toBeEnabled(); await enable.check(); }
    else await expect(enable).toBeDisabled();
    await page.getByLabel('Source COD routing ID', { exact: true }).fill('11111111');
    await page.getByLabel('Reporting school COD routing ID', { exact: true }).fill('11111111');
    await page.getByLabel('Attended school COD routing ID', { exact: true }).fill('22222222');
    await page.getByLabel('Enrollment school code (eight-digit OPE ID)', { exact: true }).fill('00111111');
    await page.getByLabel('Private institutional participation approval reference', { exact: true }).fill('FICTIONAL.PRIVATE.APPROVAL');
    await page.getByLabel('Reason for this settings decision', { exact: true }).fill('Fictional institution review.');
    await page.getByLabel('I verified actual participation approval, identifiers, award-year scope and the selected exchange route.', { exact: true }).check();
}

async function accessible(page) {
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(results.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
}

test('Pell settings review and confirm approved GUI values with CSRF and private history', async ({ page }) => {
    const { s } = await fixture(page);
    await expect(page.getByLabel('Enable approved Pell award authorizations for this year', { exact: true })).not.toBeChecked();
    await fill(page);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    await page.getByRole('button', { name: 'Review Pell settings', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm Pell settings', exact: true })).toBeVisible();
    await accessible(page);
    await page.getByRole('button', { name: 'Confirm Pell settings', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('Pell settings saved.');
    expect(s.calls.filter(c => c.input).map(c => c.csrf)).toEqual(['fictional-test-token', 'fictional-test-token']);
    expect(s.settings).toMatchObject({ source_routing_id: '11111111', attended_routing_id: '22222222', enrollment_school_code: '00111111', transport: 'saig' });
    await page.getByRole('button', { name: 'Settings history', exact: true }).click();
    await expect(page.locator('#drawer-body article')).toContainText('FICTIONAL.PRIVATE.APPROVAL');
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await accessible(page);
    expect(s.errors).toEqual([]);
    const storage = await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }));
    expect(storage).not.toContain('FICTIONAL.PRIVATE');
});

test('Pell settings edit invalidates review and only installed optional providers are selectable', async ({ page }) => {
    const { s } = await fixture(page, { provider: true });
    await fill(page);
    await page.getByLabel('Federal exchange route', { exact: true }).selectOption('fictional-gateway');
    await page.getByRole('button', { name: 'Review Pell settings', exact: true }).click();
    await page.getByRole('button', { name: 'Edit settings', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm Pell settings', exact: true })).toBeHidden();
    await page.getByLabel('Attended school COD routing ID', { exact: true }).fill('33333333');
    await page.getByRole('button', { name: 'Review Pell settings', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm Pell settings', exact: true }).click();
    expect(s.settings).toMatchObject({ attended_routing_id: '33333333', transport: 'fictional-gateway' });
    expect(s.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(2);
    expect(s.errors).toEqual([]);
});

test('Pell settings uncertain confirmation retries exact original operation without another publication', async ({ page }) => {
    const { s } = await fixture(page, { uncertain: true });
    await fill(page);
    await page.getByRole('button', { name: 'Review Pell settings', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm Pell settings', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Retry this same confirmation');
    await expect(page.getByRole('button', { name: 'Edit settings', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Confirm Pell settings', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Pell settings saved.');
    const calls = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input); expect(s.version).toBe(1);
});

test('2027–28 setup is the default and saves without enabling unqualified annual rules', async ({ page }) => {
    const { s } = await fixture(page);
    await expect(page.getByLabel('Award year', { exact: true })).toHaveValue('2027');
    await expect(page.getByLabel('Enable approved Pell award authorizations for this year', { exact: true })).toBeDisabled();
    await expect(page.locator('#drawer-body')).toContainText('Award calculations and federal exchange for this year are not yet qualified.');
    await fill(page, { year: 2027, enabled: false });
    await page.getByRole('button', { name: 'Review Pell settings', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('2027–28');
    await page.getByRole('button', { name: 'Confirm Pell settings', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Pell settings saved.');
    expect(s.settings.year).toBe(2027); expect(s.enabled).toBe(false); expect(s.version).toBe(1);
    await page.getByRole('button', { name: 'Settings history', exact: true }).click();
    await expect(page.locator('#drawer-body article')).toContainText('2027–28');
    expect(s.calls.filter(c => !c.input && c.year).at(-1).year).toBe('2027');
    await page.getByRole('button', { name: 'Back to current settings', exact: true }).click();
    await page.getByLabel('Award year', { exact: true }).selectOption('2026');
    await expect(page.getByLabel('Enable approved Pell award authorizations for this year', { exact: true })).toBeEnabled();
    await expect(page.getByLabel('Attended school COD routing ID', { exact: true })).toHaveValue('');
    expect(s.version).toBe(0);
    await page.getByLabel('Award year', { exact: true }).selectOption('2027');
    await expect(page.getByLabel('Attended school COD routing ID', { exact: true })).toHaveValue('22222222');
    expect(s.version).toBe(1);
    expect(s.errors).toEqual([]);
});

test('switching award years clears unsaved identifiers and loads that year’s actual version', async ({ page }) => {
    const { s } = await fixture(page);
    await fill(page);
    await page.getByLabel('Award year', { exact: true }).selectOption('2027');
    await expect(page.getByLabel('Enable approved Pell award authorizations for this year', { exact: true })).toBeDisabled();
    await expect(page.getByLabel('Private institutional participation approval reference', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Reason for this settings decision', { exact: true })).toHaveValue('');
    expect(s.calls.filter(c => c.input)).toHaveLength(0);
    expect(s.errors).toEqual([]);
});

test('2027–28 setup remains readable and keyboard accessible at 320 pixels and enlarged text', async ({ page }) => {
    await fixture(page);
    await fill(page, { year: 2027, enabled: false });
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await page.getByLabel('Award year', { exact: true }).focus();
    await expect(page.getByLabel('Award year', { exact: true })).toBeFocused();
    await accessible(page);
    await page.getByRole('button', { name: 'Review Pell settings', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm Pell settings', exact: true })).toBeVisible();
    await accessible(page);
});

test('Pell settings permission loss clears private references and controls', async ({ page }) => {
    const { s } = await fixture(page);
    await fill(page);
    await page.getByRole('button', { name: 'Review Pell settings', exact: true }).click();
    s.reject = 403;
    await page.getByRole('button', { name: 'Confirm Pell settings', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Access to Pell settings is no longer available.');
    await expect(page.locator('#drawer-body')).not.toContainText('FICTIONAL.PRIVATE.APPROVAL');
    await expect(page.locator('#drawer-body input')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm Pell settings', exact: true })).toBeHidden();
});

test('Pell settings input changed during review cannot confirm stale values', async ({ page }) => {
    const { s, release } = await fixture(page, { delayed: true });
    await fill(page);
    await page.getByRole('button', { name: 'Review Pell settings', exact: true }).click();
    await expect.poll(() => s.calls.filter(c => c.path.endsWith('/review/')).length).toBe(1);
    await page.getByLabel('Attended school COD routing ID', { exact: true }).fill('33333333');
    release();
    await expect(page.locator('#drawer-body')).toContainText('The settings changed.');
    await expect(page.getByRole('button', { name: 'Confirm Pell settings', exact: true })).toBeHidden();
});

test('Pell settings accepted confirmation retains its receipt retry when current-status retrieval fails', async ({ page }) => {
    const { s } = await fixture(page, { reloadFail: true });
    await fill(page);
    await page.getByRole('button', { name: 'Review Pell settings', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm Pell settings', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional status retrieval failed.');
    await page.getByRole('button', { name: 'Confirm Pell settings', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Pell settings saved.');
    const calls = s.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(calls).toHaveLength(2); expect(calls[0].input).toEqual(calls[1].input); expect(s.version).toBe(1);
});
