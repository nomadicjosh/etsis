'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
async function fixture(page, { staff = false, count = 2 } = {}) {
    const requests = [], errors = [];
    let denied = false, mismatch = false;
    let items = Array.from({ length: count }, (_, n) => ({ id: id(100 - n), revision: n + 2,
        status: n % 2 ? 'removed' : 'registered', unread: true, recorded_at: '2026-11-23T12:00:00.000000Z',
        course_code: 'HIST 101', section_code: `Fictional ${100 - n}`, term_code: 'FALL26',
        course_title: 'Fictional <b>world history</b>' }));
    await page.route('**/portal/api/**', route => route.fulfill({ json: { items: [], next: null } }));
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', route => route.fulfill({ json: { cards: [], intake: [], pipeline: [], queue: [], items: [] } }));
    await page.route('**/portal/api/registration-updates/**', async route => {
        const req = route.request(), url = new URL(req.url()), notice = url.pathname.split('/')[4];
        requests.push({ path: url.pathname, method: req.method() });
        if (denied) return route.fulfill({ status: 403, json: { error: 'Fictional denied account' } });
        if (req.method() === 'POST') {
            expect(req.headers()['x-csrf-token']).toBe('fictional-test-token');
            const body = JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
            const item = items.find(row => row.id === notice);
            expect(body).toEqual({ revision: item.revision });
            if (url.pathname.endsWith('/delete/')) {
                items = items.filter(row => row.id !== notice);
                return route.fulfill({ json: { deleted: true } });
            }
            item.unread = false;
            return route.fulfill({ json: { unread: false, notice_id: mismatch ? id(5) : notice,
                revision: item.revision, status: item.status, student_id: id(7), entry_id: id(200 + Number(notice)) } });
        }
        const rows = items.filter(item => (url.searchParams.get('include_read') === '1' || item.unread)
            && (!url.searchParams.get('after') || item.id < url.searchParams.get('after')));
        return route.fulfill({ json: { items: rows.slice(0, 20), next: rows.length > 20
            ? { at: rows[19].recorded_at, id: rows[19].id } : null } });
    });
    await page.goto(staff ? '/admin/' : '/portal/');
    const name = staff ? 'Recent workspace notifications' : 'Recent notifications';
    const trigger = page.getByRole('button', { name, exact: true });
    await trigger.click();
    const dialog = page.getByRole('dialog', { name, exact: true });
    const section = dialog.locator('.notification-feed');
    return { requests, errors, trigger, dialog, section, deny: () => { denied = true; }, mismatch: () => { mismatch = true; } };
}
for (const staff of [false, true]) test(`${staff ? 'staff' : 'portal'} reads and deletes saved updates without recreating feedback`, async ({ page }) => {
    const f = await fixture(page, { staff });
    expect(f.requests.filter(row => row.method === 'POST')).toEqual([]);
    await expect(f.section.locator('li')).toHaveCount(2);
    await expect(f.section).toContainText('Fictional <b>world history</b>');
    await expect(f.section.locator('b')).toHaveCount(0);
    await expect(f.section.getByRole('button', { name: 'Mark as read', exact: true })).toHaveCount(0);
    await f.section.getByRole('button', { name: 'Delete notification', exact: true }).first().click();
    await expect(f.section).toContainText('Notification deleted.');
    await expect(f.section.locator('li')).toHaveCount(1);
    await expect(f.dialog.locator('.workspace-notification-entry')).toHaveCount(0);
    await page.keyboard.press('Escape'); await page.reload();
    await f.trigger.click(); await expect(f.section.locator('li')).toHaveCount(1);
    await expect(f.section).not.toContainText('Fictional 100');
    expect(f.requests.filter(row => row.method === 'POST').map(row => row.path))
        .toEqual([`/portal/api/registration-updates/${id(100)}/delete/`]);
    expect(await page.evaluate(() => ({ local: { ...localStorage }, session: { ...sessionStorage } })))
        .toEqual({ local: {}, session: {} });
    expect(f.errors).toEqual([]);
});
test('updates page in both directions and clear private content after access is denied', async ({ page }) => {
    const f = await fixture(page, { count: 25 });
    await expect(f.section.locator('li')).toHaveCount(20);
    await f.section.getByRole('button', { name: 'Older notifications', exact: true }).click();
    await expect(f.section.locator('li')).toHaveCount(5);
    await f.section.getByRole('button', { name: 'Previous notifications', exact: true }).click();
    await expect(f.section.locator('li')).toHaveCount(20);
    f.deny();
    await page.getByRole('button', { name: 'Refresh notifications', exact: true }).click();
    await expect(f.dialog).toBeVisible();
    await expect(f.section).toContainText('You have no notifications.');
    await expect(page.locator('body')).not.toContainText('Fictional <b>world history</b>');
    expect(f.errors).toEqual([]);
});
test('closing rejects a late update and controls reflow at 320px with enlarged text', async ({ page }) => {
    const f = await fixture(page);
    await expect(f.section.locator('li')).toHaveCount(2);
    let arrived, release;
    const requested = new Promise(resolve => { arrived = resolve; });
    const gate = new Promise(resolve => { release = resolve; });
    await page.route('**/portal/api/registration-updates/?*', async route => {
        arrived(); await gate; await route.fulfill({ json: { items: [], next: null } });
    });
    await page.getByRole('button', { name: 'Refresh notifications', exact: true }).click();
    await requested;
    await page.keyboard.press('Escape'); release();
    await expect(f.dialog).toHaveCount(0);
    await page.unroute('**/portal/api/registration-updates/?*');
    await f.trigger.click();
    await expect(f.section.locator('li')).toHaveCount(2);
    await page.screenshot({ path: '/tmp/etsis-registration-updates-desktop.png' });
    await page.setViewportSize({ width: 320, height: 812 });
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({ id: item.id, target: item.nodes.map(node => node.target) }))).toEqual([]);
    expect(await f.dialog.evaluate(node => node.scrollWidth <= node.clientWidth)).toBe(true);
    await f.section.getByRole('button', { name: 'Delete notification', exact: true }).first().scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-registration-updates-phone.png' });
    await page.keyboard.press('Escape');
    await expect(f.trigger).toBeFocused();
    expect(f.errors).toEqual([]);
});


test('a stale waitlist notice cannot navigate to another request', async ({ page }) => {
    const f = await fixture(page);
    f.mismatch();
    const current = page.url();
    await f.section.getByRole('button', { name: 'View waitlist outcome', exact: true }).first().click();
    await expect(f.section.getByRole('alert')).toContainText('This notification changed or is unavailable.');
    expect(page.url()).toBe(current);
    expect(f.requests.filter(row => row.method === 'POST').map(row => row.path))
        .toEqual([`/portal/api/registration-updates/${id(100)}/read/`]);
    expect(f.errors).toEqual([]);
});

test('a saved outcome clears earlier details when refresh returns a different request or an active request', async ({ page }) => {
    await fixture(page);
    const exact = `/portal/api/waitlists/${id(7)}/requests/${id(300)}/`;
    let status = 'registered', entry = id(300);
    await page.route('**' + exact, route => route.fulfill({ json: { entry_id: entry, student_id: id(7), section_id: id(3),
        course_code: 'HIST.100', section_code: 'Fictional section', status, rank: status === 'active' ? 1 : null,
        ...(status === 'registered' ? { enrollment_id: id(310) } : {}),
        requested_at: '2026-11-20T11:00:00Z', status_at: '2026-11-23T12:00:00Z' } }));
    const path = `/portal/student/${id(7)}/waitlists/${id(300)}/`;
    const content = page.locator('#campus-service-content');
    const refresh = content.getByRole('button', { name: 'Refresh this request', exact: true });
    await page.goto(path);
    await expect(content).toContainText('Completed by registration');
    await expect(content.getByRole('link', { name: 'Back to your waitlist requests' }))
        .toHaveAttribute('href', `/portal/student/registration/#waitlist-${id(7)}-${id(300)}`);
    entry = id(301);
    await refresh.press('Enter');
    await expect(content.getByRole('alert')).toHaveText('This waitlist outcome is unavailable to you.');
    await expect(content).not.toContainText('Fictional section');
    await expect(content.getByRole('link', { name: 'View resulting enrollment' })).toHaveCount(0);
    await expect(content.getByRole('link', { name: 'Back to your waitlist requests' })).toHaveCount(0);
    await expect(content.getByRole('link', { name: 'Back to registration' }))
        .toHaveAttribute('href', '/portal/student/registration/');
    entry = id(300); status = 'active';
    await page.goto(path);
    await expect(content.getByRole('alert')).toHaveText('This waitlist outcome is unavailable to you.');
    await expect(content.getByRole('button', { name: 'Withdraw waitlist request' })).toHaveCount(0);
});

test('returning from a resulting enrollment refuses a mismatched waitlist request', async ({ page }) => {
    await fixture(page);
    const student = id(7), exact = id(300), enrollment = id(310);
    let entry = exact, requestReads = 0, enrollmentReads = 0;
    await page.route(`**/portal/api/waitlists/${student}/requests/${exact}/`, route => {
        requestReads++;
        return route.fulfill({ json: { entry_id: entry, student_id: student, section_id: id(3),
            course_code: 'HIST.100', section_code: 'Fictional waitlist section', status: 'registered', rank: null,
            enrollment_id: enrollment, requested_at: '2026-11-20T11:00:00Z', status_at: '2026-11-23T12:00:00Z' } });
    });
    await page.route(`**/portal/api/students/${student}/enrollment-outcomes/${enrollment}/`, route => {
        enrollmentReads++;
        return route.fulfill({ json: { enrollment_id: enrollment, student_id: student, course_code: 'HIST.100',
            course_title: 'Fictional enrollment course', section_code: 'Fictional enrollment section',
            term_code: 'FALL26', label_source: 'observed', status: 'dropped', effective_at: '2026-11-25T12:00:00Z' } });
    });
    await page.goto(`/portal/student/${student}/waitlists/${exact}/`);
    const content = page.locator('#campus-service-content');
    await content.getByRole('link', { name: 'View resulting enrollment', exact: true }).press('Enter');
    await expect(content).toContainText('Course dropped');
    await expect(content).toContainText('Section and term codes are from the first recorded update.');
    entry = id(301);
    await content.getByRole('button', { name: 'Back to waitlist request', exact: true }).press('Enter');
    await expect(content.getByRole('alert')).toBeFocused();
    await expect(content.getByRole('alert')).toHaveText('This waitlist outcome is unavailable to you.');
    await expect(content).not.toContainText('Fictional enrollment section');
    await expect(content).not.toContainText('Fictional waitlist section');
    await expect(content.getByRole('link', { name: 'View resulting enrollment', exact: true })).toHaveCount(0);
    expect(requestReads).toBe(2);
    expect(enrollmentReads).toBe(1);
});
