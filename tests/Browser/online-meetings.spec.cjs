const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const base = '/sis/online-meetings/';
async function fixture(page, { section = false, linked = true, bbb = false } = {}) {
    const f = { calls: [], errors: [], items: [], links: linked ? [{ connection_id: id(2), version: 1, enabled: true, host: 'fictional-host', host_label: 'Fictional instructor' }] : [], policy: null, delay: false, release: null };
    if (bbb) f.links = [{ connection_id: id(2), mode: 'sis', host_label: 'Fictional instructor', enabled: true }];
    const record = { id: id(1), code: 'MATH.101.26FA.A', name: 'Fictional section', version: 0 };
    page.on('pageerror', error => f.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname, raw = route.request().postData();
        const input = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        f.calls.push({ path, input, csrf: route.request().headers()['x-csrf-token'] });
        let data = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') data = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path === '/sis/ui/data/sections/') data.items = [record];
        if (path === `${base}connections/`) {
            if (!input) data = { items: f.items, operation_id: id(10) };
            else {
                const old = f.items.find(c => c.id === input.id);
                data = { id: old?.id || id(2), provider: input.provider, version: (old?.version || 0) + 1,
                    label: input.label, enabled: input.enabled, join_before_minutes: Number(input.join_before_minutes),
                    has_credentials: true, workspace_domain: input.workspace_domain || '', server_url: input.server_url || '',
                    server_address: input.server_address || '', prepare_before_minutes: Number(input.prepare_before_minutes || 60) };
                f.items = [data];
            }
        } else if (path === `${base}sections/${id(1)}/`) data = { section: { section_code: record.code },
            faculty_hosts: { person_id: id(30), items: f.links.filter(l => l.enabled) }, faculty_name: 'Fictional instructor', version: f.policy ? 1 : 0, policy: f.policy,
            items: [{ id: id(3), connection_id: id(2), host_label: 'Fictional instructor', version: 3, state: 'uncertain', starts_at: '2026-08-10T17:00:00Z', topic: `Class session ${id(3)}`,
                desired: 'active', can_retry: false, can_resolve: true, reference: null, expected_reference: null }], next_after: null };
        else if (path === `/sis/people/${id(30)}/online-meeting-hosts/`) data = { name: 'Fictional instructor', linked_account: true, items: f.links };
        else if (path.endsWith('/review/')) {
            if (f.delay) await new Promise(resolve => { f.release = resolve; });
            f.reviewed = input;
            data = { ...input, connection: 'Fictional Zoom', host: 'Fictional instructor', review_token: 'fictional-private-proof' };
        } else if (path.endsWith('/confirm/')) {
            if (path.includes('/online-meeting-hosts/')) f.links = [{ ...f.reviewed, host_label: 'Fictional instructor', version: 1 }];
            else f.policy = { enabled: true, connection_id: id(2), host: { id: 'fictional-host' } }; data = { saved: true };
        }
        await route.fulfill({ json: data, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(section ? '/admin/workspace/sections/' : '/admin/workspace/bookings/');
    if (section) {
        f.items = [{ id: id(2), provider: bbb ? 'bbb' : 'zoom', version: 1, label: bbb ? 'Fictional BBB' : 'Fictional Zoom', enabled: true, join_before_minutes: 15 }];
        await page.getByRole('button', { name: record.code, exact: true }).click();
        await page.getByRole('button', { name: 'Online class meetings', exact: true }).click();
    } else await page.getByRole('button', { name: 'Online meeting connections', exact: true }).click();
    return f;
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
}
test('provider settings are editable in the workspace, keep saved secrets blank and reflow accessibly', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Add a connection', exact: true }).click();
    await page.getByLabel('Connection name', { exact: true }).fill('Fictional Zoom');
    await page.getByLabel('Zoom account ID', { exact: true }).fill('fictional-account');
    await page.getByLabel('Zoom client ID', { exact: true }).fill('fictional-client');
    await page.getByLabel('Zoom client secret', { exact: true }).fill('fictional-secret');
    await page.getByLabel('Enable new meeting creation', { exact: true }).check();
    await page.getByLabel('Reason for this change', { exact: true }).fill('Fictional provider setup.');
    await page.getByRole('button', { name: 'Save connection', exact: true }).click();
    await page.getByRole('button', { name: 'Edit connection', exact: true }).click();
    await expect(page.getByLabel('Zoom client secret', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Zoom account ID', { exact: true })).toHaveValue('');
    await page.getByLabel('Connection name', { exact: true }).fill('Fictional renamed connection');
    await page.getByLabel('Reason for this change', { exact: true }).fill('Fictional rename.');
    await accessible(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await page.getByRole('button', { name: 'Save connection', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional renamed connection');
    expect(f.calls.filter(c => c.input?.provider).at(-1).input.client_secret).toBe('');
    expect(f.calls.filter(c => c.input?.provider).every(c => c.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => Object.values(localStorage).join(' ').includes('fictional-secret'))).toBe(false);
    expect(f.errors).toEqual([]);
});
test('Google Meet settings accept a bounded JSON key without exposing it after saving', async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Add a connection', exact: true }).click();
    await page.getByLabel('Provider', { exact: true }).selectOption('google');
    await page.getByLabel('Connection name', { exact: true }).fill('Fictional Workspace');
    await page.getByLabel('Google Workspace domain', { exact: true }).fill('college.example');
    await page.getByLabel('Service-account JSON key', { exact: true }).setInputFiles({ name: 'fictional-key.json', mimeType: 'application/json', buffer: Buffer.from('{"private_key":"fictional-not-real"}') });
    await page.getByLabel('Reason for this change', { exact: true }).fill('Fictional Google setup');
    await page.getByRole('button', { name: 'Save connection', exact: true }).click();
    await expect.poll(() => f.calls.filter(c => c.input?.provider).length).toBe(1);
    expect(f.calls.filter(c => c.input?.provider).at(-1).input.service_account_json).toContain('fictional-not-real');
    await page.getByRole('button', { name: 'Edit connection', exact: true }).click();
    await expect(page.getByLabel('Google Workspace domain', { exact: true })).toHaveValue('college.example');
    await expect(page.getByLabel('Service-account JSON key', { exact: true })).toHaveValue('');
    await expect(page.locator('#drawer-body')).not.toContainText('fictional-not-real');
    await accessible(page);
    expect(f.errors).toEqual([]);
});
test('section policy review ignores stale responses and uncertain recovery requires an explicit decision', async ({ page }) => {
    const f = await fixture(page, { section: true });
    await page.getByLabel('Connection', { exact: true }).selectOption(id(2));
    await expect(page.getByLabel('Instructor provider account', { exact: true })).toHaveCount(0);
    await expect(page.locator('#drawer-body')).toContainText('fictional-host');
    await page.getByLabel('Reason for this change', { exact: true }).fill('Fictional faculty qualification');
    f.delay = true;
    await page.getByRole('button', { name: 'Review settings', exact: true }).click();
    await expect.poll(() => !!f.release).toBe(true);
    await page.getByLabel('Reason for this change', { exact: true }).fill('Corrected section reason');
    f.release(); f.delay = false;
    await expect(page.getByRole('button', { name: 'Review settings', exact: true })).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Confirm reviewed change', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review settings', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm reviewed change', exact: true }).click();
    await page.getByRole('button', { name: 'Reconcile meeting', exact: true }).click();
    await expect(page.getByLabel('Recovery action')).toHaveValue('adopt');
    await page.getByLabel('Recovery action').selectOption('absent');
    await page.getByLabel('I checked the provider account and confirmed that no meeting was created.').check();
    await page.getByLabel('Reason for this change', { exact: true }).fill('Fictional provider verification');
    await page.getByRole('button', { name: 'Review settings', exact: true }).click();
    await page.getByLabel('Reason for this change', { exact: true }).fill('Changed verification reason');
    await expect(page.getByRole('button', { name: 'Confirm reviewed change', exact: true })).toHaveCount(0);
    await accessible(page);
    await page.getByRole('button', { name: 'Back to meetings', exact: true }).click();
    await page.getByRole('button', { name: 'Back to record', exact: true }).last().click();
    await expect(page.getByRole('button', { name: 'Online class meetings', exact: true })).toBeVisible();
    expect(f.errors).toEqual([]);
});
test('timetable requests a private link only on demand and handles the opening window', async ({ page }) => {
    const f = await require('./helpers/academic-timetable.cjs')(page, { online: true });
    expect(f.calls.some(c => c.path.endsWith('/join/'))).toBe(false);
    f.joinState = 'early';
    await page.getByRole('button', { name: 'Online meeting', exact: true }).click();
    await expect(page.locator('#campus-service-content')).toContainText('The meeting link opens at');
    await expect(page.getByRole('link', { name: 'Open meeting', exact: true })).toHaveCount(0);
    f.joinState = 'available';
    await page.getByRole('button', { name: 'Online meeting', exact: true }).click();
    await expect(page.getByRole('link', { name: 'Open meeting', exact: true })).toHaveAttribute('href', 'https://meet.google.com/abc-defg-hij');
    await expect(page.getByRole('link', { name: 'Open meeting', exact: true })).toHaveAttribute('rel', 'noopener noreferrer');
    expect(f.calls.filter(c => c.path.endsWith('/join/')).every(c => c.csrf === 'fictional-test-token')).toBe(true);
    await page.getByRole('button', { name: 'Next', exact: true }).click();
    await expect(page.getByRole('link', { name: 'Open meeting', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('instructor host is linked on the person record and sections reuse it without shared credentials', async ({ page }) => {
    const f = await fixture(page, { section: true, linked: false });
    await page.getByLabel('Connection', { exact: true }).selectOption(id(2));
    await expect(page.locator('#drawer-body')).toContainText('no active host link');
    await page.getByRole('button', { name: 'Manage instructor host links', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Online meeting host links');
    await page.getByLabel('Connection', { exact: true }).selectOption(id(2));
    await page.getByLabel('Instructor provider account', { exact: true }).fill('instructor@college.example');
    await page.getByLabel('Use this host for new class meetings', { exact: true }).check();
    await page.getByLabel('Reason for this change', { exact: true }).fill('Verified this instructor account');
    await page.getByRole('button', { name: 'Review settings', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm reviewed change', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm reviewed change', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Instructor provider account', { exact: true })).toHaveValue('instructor@college.example');
    await expect(page.getByLabel('Zoom client secret')).toHaveCount(0);
    await accessible(page);
    await page.setViewportSize({ width: 320, height: 900 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Online class meetings');
    await page.getByLabel('Connection', { exact: true }).selectOption(id(2));
    await expect(page.locator('#drawer-body')).toContainText('instructor@college.example');
    await expect(page.getByLabel('Instructor provider account', { exact: true })).toHaveCount(0);
    expect(f.calls.filter(c => c.path.includes('/online-meeting-hosts/') && c.input).every(c => c.csrf === 'fictional-test-token')).toBe(true);
    expect(f.errors).toEqual([]);
});


test('BigBlueButton settings validate the preparation window, keep secrets blank and explain SIS identity', async ({ page }, testInfo) => {
    const f = await fixture(page);
    await page.getByRole('button', { name: 'Add a connection', exact: true }).click();
    await page.getByLabel('Provider', { exact: true }).selectOption('bbb');
    await page.getByLabel('Connection name', { exact: true }).fill('Fictional BBB');
    await page.getByLabel('BigBlueButton server URL', { exact: true }).fill('https://classes.college.example/bigbluebutton/');
    await page.getByLabel('Verified public server address', { exact: true }).fill('8.8.8.8');
    await page.getByLabel('BigBlueButton shared secret', { exact: true }).fill('fictional-private-bbb-secret');
    const lead = page.getByLabel('Prepare rooms before class (minutes)', { exact: true });
    await expect(lead).toHaveValue('60');
    await page.getByLabel('Open private join links this many minutes before class', { exact: true }).fill('120');
    expect(await lead.evaluate(el => el.validity.rangeUnderflow)).toBe(true);
    await lead.fill('120');
    await page.getByLabel('Reason for this change', { exact: true }).fill('Fictional qualification');
    await page.getByRole('button', { name: 'Save connection', exact: true }).click();
    await page.getByRole('button', { name: 'Edit connection', exact: true }).click();
    await expect(page.getByLabel('BigBlueButton shared secret', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('BigBlueButton server URL', { exact: true })).toHaveValue('https://classes.college.example/bigbluebutton/');
    await page.screenshot({ path: testInfo.outputPath('bbb-connection.png') });
    await accessible(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(await page.evaluate(() => Object.values(localStorage).join(' ').includes('fictional-private-bbb-secret'))).toBe(false);
    expect(f.errors).toEqual([]);
});
test('BigBlueButton sections inherit SIS instructor without requesting a provider user', async ({ page }) => {
    const f = await fixture(page, { section: true, bbb: true });
    await page.getByLabel('Connection', { exact: true }).selectOption(id(2));
    await expect(page.locator('#drawer-body')).toContainText('Uses the assigned SIS instructor');
    await page.getByRole('button', { name: 'Manage instructor host links', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('No separate BigBlueButton user');
    await expect(page.getByLabel('Instructor provider account', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Online class meetings');
    expect(f.errors).toEqual([]);
});
for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) test(`BigBlueButton launch uses an explicit private native form in ${theme}`, async ({ page }) => {
    const f = await require('./helpers/academic-timetable.cjs')(page, { online: true, theme });
    f.joinMode = 'bbb';
    await page.getByRole('button', { name: 'Online meeting', exact: true }).click();
    await expect(page.locator('#campus-service-content')).toContainText('shares your display name');
    const form = page.locator('form[action="/portal/timetable/launch/"]');
    await expect(form).toHaveAttribute('method', 'post');
    await expect(form).toHaveAttribute('target', '_blank');
    await expect(form).toHaveAttribute('rel', 'noopener noreferrer');
    await expect(form.locator('input[name="csrf_token"]')).toHaveValue('fictional-test-token');
    await expect(form.locator('input[name="term_id"]')).toHaveValue(id(1));
    await expect(form.locator('input[name="role"]')).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Open meeting', exact: true })).toHaveCount(0);
    const scan = await new AxeBuilder({ page }).include('#campus-service-content').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => v.id)).toEqual([]);
    await page.setViewportSize({ width: 320, height: 900 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await page.getByRole('button', { name: 'Next', exact: true }).click();
    await expect(form).toHaveCount(0);
    expect(f.errors).toEqual([]);
});
