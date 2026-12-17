const { recordAction } = require('./support/workspace-actions.cjs');
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const person = '00000000000000000000000001';
const student = '00000000000000000000000005';
async function fixture(page, options = {}) {
    const calls = [], errors = [];
    let link = null;
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data, method: route.request().method(), csrf: route.request().headers()['x-csrf-token'] });
        let result = {};
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/people/')) result = { items: [{ id: person, given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL' }], next_after: null };
        else if (path === `/sis/ui/people/${person}/`) result = { person: { id: { value: person }, givenName: 'Alex', familyName: 'Example', institutionalId: { value: 'S-FICTIONAL' }, ownerUserId: null }, students: options.student ? [{ id: student, person_id: person, program_code: 'FICT', status: 'active' }] : [], applications: [], accounts: [], employees: [] };
        else if (path === `/sis/students/${student}/directory-privacy/`) result = {
            student_id: student, person_id: person, name: 'Alex Example', institutional_id: 'S-FICTIONAL',
            status: 'restricted', directory_sharing_restricted: false, as_of: '2026-11-12', timezone: 'UTC',
        };
        else if (path === `/sis/people/${person}/moodle/`) result = { enabled: !options.disabled, installation_approved: !options.unapproved, person: { id: person, name: 'Alex Example', institutional_id: 'S-FICTIONAL' }, link };
        else if (path.endsWith('/moodle/review/')) result = { person_id: person, review_token: 'fictional-private-person-review', moodle_user_id: '123', status: { suspended: false, deleted: null }, expires_at: 1794410000 };
        else if (path.endsWith('/moodle/confirm/')) {
            link = { id: '00000000000000000000000002', binding_id: '00000000000000000000000003', moodle_user_id: '123', approved_at: '2026-11-11T12:00:00Z' };
            if (options.interrupted) {
                await route.fulfill({ status: 503, json: { error: 'Fictional interrupted response.' } }); return;
            }
            result = { person_id: person, link };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(options.denied ? '/admin/moodle-person-denied-fixture/' : '/admin/');
    await page.locator('.workspace-nav-link[data-workspace="people"]').click();
    await page.locator('#directory-search').fill('Alex');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    return { calls, errors };
}
test('explicit person link is reviewed with unknown flags and keyboard approval without browser storage', async ({ page }) => {
    const f = await fixture(page);
    expect(f.calls.some(c => c.path.includes('/moodle/'))).toBe(false);
    await recordAction(page, 'Moodle account link');
    await page.getByLabel('Moodle user ID', { exact: true }).fill('0');
    await page.getByLabel('Reason for linking', { exact: true }).fill('Institutional account verified independently.');
    await page.getByRole('button', { name: 'Review Moodle account link', exact: true }).click();
    expect(f.calls.some(c => c.path.endsWith('/review/'))).toBe(false);
    await page.getByLabel('Moodle user ID', { exact: true }).fill('123');
    await page.getByRole('button', { name: 'Review Moodle account link', exact: true }).click();
    const body = page.locator('#drawer-body');
    await expect(body.getByRole('heading', { name: 'Review the person and Moodle reference' })).toBeFocused();
    await expect(body).toContainText('Not supplied by Moodle');
    const confirm = body.getByRole('button', { name: 'Approve reviewed person link', exact: true });
    await expect(confirm).toBeDisabled();
    expect(f.calls.some(c => c.path.endsWith('/confirm/'))).toBe(false);
    await page.setViewportSize({ width: 375, height: 812 });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await body.getByRole('checkbox').focus();
    await page.keyboard.press('Space'); await page.keyboard.press('Tab');
    await expect(confirm).toBeFocused(); await page.keyboard.press('Enter');
    await expect(body.locator('[data-moodle-link-status]')).toContainText('link saved');
    await expect(body.locator('[data-moodle-link-status]')).toBeFocused();
    await expect(body.getByRole('button', { name: 'Review Moodle account link' })).toHaveCount(0);
    await expect(body).not.toContainText('fictional-private-person-review');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    const confirmation = f.calls.find(c => c.path.endsWith('/confirm/'));
    expect(confirmation).toMatchObject({ data: { review_token: 'fictional-private-person-review' }, method: 'POST', csrf: 'fictional-test-token' });
    const reads = f.calls.filter(c => c.path.endsWith('/review/')).length;
    await body.getByRole('button', { name: 'Refresh saved link' }).click();
    await expect(page.locator('#drawer-body')).toContainText('123');
    expect(f.calls.filter(c => c.path.endsWith('/review/'))).toHaveLength(reads);
    expect(f.errors).toEqual([]);
});
test('cancellation preserves the person workflow without creating a link', async ({ page }) => {
    const f = await fixture(page);
    await recordAction(page, 'Moodle account link');
    await page.getByLabel('Moodle user ID', { exact: true }).fill('123');
    await page.getByLabel('Reason for linking', { exact: true }).fill('Fictional initial setup.');
    await page.getByRole('button', { name: 'Review Moodle account link', exact: true }).click();
    await page.getByRole('button', { name: 'Cancel link review', exact: true }).click();
    await expect(page.getByLabel('Moodle user ID', { exact: true })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Approve reviewed person link' })).toHaveCount(0);
    await page.getByRole('button', { name: 'Back to person', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('S-FICTIONAL');
    expect(f.calls.some(c => c.path.endsWith('/confirm/'))).toBe(false);
    expect(f.errors).toEqual([]);
});
test('refresh recovers saved link after an interrupted response without repeating confirmation', async ({ page }) => {
    const f = await fixture(page, { interrupted: true, student: true });
    await recordAction(page, 'Moodle account link');
    await page.getByLabel('Moodle user ID', { exact: true }).fill('123');
    await page.getByLabel('Reason for linking', { exact: true }).fill('Fictional initial setup.');
    await page.getByRole('button', { name: 'Review Moodle account link', exact: true }).click();
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Approve reviewed person link', exact: true }).click();
    await expect(page.locator('[data-moodle-link-status]')).toContainText('Reload saved details');
    await page.getByRole('button', { name: 'Refresh saved link', exact: true }).click();
    await expect(page.locator('[data-moodle-link-status]')).toContainText('link saved');
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true }))
        .toContainText('FERPA directory restriction recorded');
    expect(f.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});
test('unapproved installation makes no account lookup', async ({ page }) => {
    const f = await fixture(page, { unapproved: true });
    await recordAction(page, 'Moodle account link');
    await expect(page.locator('[data-moodle-link-status]')).toContainText('approve the institutional installation');
    await expect(page.getByLabel('Moodle user ID', { exact: true })).toHaveCount(0);
    expect(f.calls.some(c => /\/(review|confirm)\//.test(c.path))).toBe(false);
    expect(f.errors).toEqual([]);
});
test('Moodle administration permission alone does not show the person-link action', async ({ page }) => {
    const f = await fixture(page, { denied: true });
    await expect(page.getByRole('button', { name: 'Moodle account link', exact: true, includeHidden: true })).toHaveCount(0);
    expect(f.calls.some(c => c.path.includes('/moodle/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

for (const failure of ['refresh', 'review', 'confirmation']) {
    test('Moodle person link clears student details after a failed ' + failure, async ({ page }) => {
        const f = await fixture(page, { student: true });
        const notice = page.getByRole('region', { name: 'Student directory privacy', exact: true });
        await recordAction(page, 'Moodle account link');
        await expect(notice).toContainText('FERPA directory restriction recorded');
        if (failure === 'refresh') {
            let reads = 0;
            await page.route('**/moodle/', route => ++reads === 1
                ? route.fulfill({ status: 503, json: { error: 'Unavailable' } })
                : route.fulfill({ json: { person: { id: student, name: 'Wrong person' } } }));
            const refresh = page.getByRole('button', { name: 'Refresh saved link', exact: true });
            await refresh.click();
            await expect(refresh).toBeFocused();
            await expect(notice).toHaveCount(0);
            await refresh.press('Enter');
        } else {
            if (failure === 'review') await page.route('**/moodle/review/', route =>
                route.fulfill({ json: { person_id: student, moodle_user_id: '123' } }));
            await page.getByLabel('Moodle user ID', { exact: true }).fill('123');
            await page.getByLabel('Reason for linking', { exact: true }).fill('Fictional review.');
            await page.getByRole('button', { name: 'Review Moodle account link', exact: true }).click();
            if (failure === 'confirmation') {
                await page.route('**/moodle/confirm/', route => route.fulfill({ status: 403, json: { error: 'Denied' } }));
                await page.getByRole('checkbox').check();
                await page.getByRole('button', { name: 'Approve reviewed person link', exact: true }).click();
            }
        }
        await expect(page.getByRole('alert').filter({ hasText: 'Student record unavailable' })).toBeFocused();
        await expect(notice).toContainText('Privacy status is unavailable');
        await expect(notice).not.toContainText('FERPA directory restriction recorded');
        await expect(notice).not.toContainText('Alex Example');
        await expect(page.locator('#drawer-body')).not.toContainText('Alex Example');
        await expect(page.getByLabel('Moodle user ID', { exact: true })).toHaveCount(0);
        expect(f.errors).toEqual([]);
    });
}
