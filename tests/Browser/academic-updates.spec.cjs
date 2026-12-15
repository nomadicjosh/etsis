'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const fixture = require('./helpers/notification-person.cjs');
const id = '01K00000000000000000000999', credit = '01K00000000000000000000998';
for (const portal of [false, true]) test(`${portal ? 'student' : 'workspace'} opens current grade and permanently deletes its minimized notification`, async ({ page }) => {
    const f = await fixture(page, { portal });
    let removed = false, read = false;
    const calls = [];
    await page.route('**/portal/api/academic-updates/**', async route => {
        const req = route.request(), url = new URL(req.url()); calls.push(url.pathname);
        let result;
        if (url.pathname.endsWith('/delete/')) { removed = true; result = { deleted: true }; }
        else if (url.pathname.endsWith('/read/')) { read = true; result = { unread: false }; }
        else if (url.pathname === `/portal/api/academic-updates/${id}/`) result = {
            notice_id: id, notice_revision: 1, notice_status: 'posted', credit_id: credit,
            course_code: 'HIST.101', course_title: 'Fictional <b>History</b>', grade: 'B', term_label_retained: true, term_code: 'FALL26', status: 'A', completed_milli: 3000,
            coursework_summary: { score_display: '84.25%', grading_display: '84.2%', mode: 'weighted',
                assignment_count: 6, rounding: 'half_even', decimal_places: 1, cap_at_hundred: false },
        };
        else result = { items: removed || (read && url.searchParams.get('include_read') !== '1') ? [] : [{
            id, revision: 1, status: 'posted', unread: !read, recorded_at: '2026-11-25T12:00:00.000000Z',
            course_code: 'HIST.101', course_title: 'Fictional <b>History</b>', section_code: '01', term_code: 'FALL26',
        }], next: null };
        if (req.method() === 'POST') expect(req.headers()['x-csrf-token']).toBe('fictional-test-token');
        await route.fulfill({ json: result });
    });
    if (portal) await page.goto('/portal/student/profile/');
    await page.locator(portal ? '#campus-notifications-open' : '#workspace-notifications-open').click();

    await expect(page.getByText('Final grade available', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Mark as read', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Show read updates', { exact: true })).toBeHidden();
    await page.getByRole('button', { name: 'View academic record', exact: true }).click();
    await expect(page.getByText('Current final grade', { exact: true })).toBeVisible();
    const detail = page.locator('.workspace-notification-dialog');
    await expect(detail.getByRole('button', { name: 'Back to notifications', exact: true })).toHaveCount(1);
    await expect(detail).not.toContainText('registration_back');
    await expect(page.getByText('B', { exact: true })).toBeVisible();
    await expect(detail).toContainText('Academic term at posting');
    await expect(detail).toContainText('84.25%');
    await expect(detail).toContainText('84.2%');
    await expect(detail).toContainText('Nearest value, with ties rounded to the even digit');
    await expect(page.getByRole('link', { name: 'Open this academic record' }))
        .toHaveAttribute('href', `/portal/student/grades/records/${credit}/`);
    await expect(page.locator('.workspace-notification-dialog b')).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 812 });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => v.id)).toEqual([]);
    await page.getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(page.getByText('You have no notifications.', { exact: true })).toBeVisible();
    expect(calls.some(path => path.endsWith('/read/'))).toBe(true);
    expect(calls.some(path => path.endsWith('/delete/'))).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('closing academic notifications rejects late detail and sends no later read mutation', async ({ page }) => {
    const f = await fixture(page);
    let release, arrived; let reads = 0;
    const gate = new Promise(resolve => { release = resolve; });
    const requested = new Promise(resolve => { arrived = resolve; });
    await page.route('**/portal/api/academic-updates/**', async route => {
        const url = new URL(route.request().url());
        if (url.pathname.endsWith('/read/')) { reads++; return route.fulfill({ json: { unread: false } }); }
        if (url.pathname === `/portal/api/academic-updates/${id}/`) {
            arrived(); await gate;
            return route.fulfill({ json: { course_code: 'HIST.101', course_title: 'Late private academic record', grade: 'B', completed_milli: 3000, term_code: 'FALL26' } });
        }
        return route.fulfill({ json: { items: [{ id, revision: 1, status: 'posted', unread: true,
            course_code: 'HIST.101', course_title: 'Fictional History', section_code: '01', term_code: 'FALL26',
            recorded_at: '2026-11-25T12:00:00.000000Z' }], next: null } });
    });
    await page.locator('#workspace-notifications-open').click();

    await page.getByRole('button', { name: 'View academic record', exact: true }).click();
    await requested; await page.keyboard.press('Escape'); release();
    await page.waitForTimeout(50);
    await expect(page.locator('body')).not.toContainText('Late private academic record');
    expect(reads).toBe(0); expect(f.errors).toEqual([]);
});


for (const problem of ['changed revision', 'invalid calculation']) {
    test('academic notice with ' + problem + ' is neither displayed nor acknowledged', async ({ page }) => {
        await fixture(page);
        let posts = 0;
        await page.route('**/portal/api/academic-updates/**', route => {
            const url = new URL(route.request().url());
            if (route.request().method() === 'POST') posts++;
            return route.fulfill({ json: url.pathname === `/portal/api/academic-updates/${id}/`
                ? { notice_id: id, notice_revision: problem === 'changed revision' ? 2 : 1, notice_status: 'posted', credit_id: credit, status: 'A',
                    course_code: 'HIST.101', course_title: 'Fictional wrong history', grade: 'B', completed_milli: 3000,
                    term_code: 'FALL26', term_label_retained: true,
                    ...(problem === 'invalid calculation' ? { coursework_summary: { score_display: '84.25%' } } : {}) }
                : { items: [{ id, revision: 1, status: 'posted', unread: true, recorded_at: '2026-11-25T12:00:00.000000Z',
                    course_code: 'HIST.101', course_title: 'Fictional History', section_code: '01', term_code: 'FALL26' }],
                    next: null } });
        });
        await page.locator('#workspace-notifications-open').click();
        await page.getByRole('button', { name: 'View academic record', exact: true }).click();
        const dialog = page.locator('.workspace-notification-dialog');
        const alert = dialog.getByRole('alert').filter({ hasText: 'This update changed or is unavailable.' });
        await expect(alert).toBeFocused();
        await expect(dialog).not.toContainText('Fictional wrong history');
        await expect(dialog.getByRole('link', { name: 'Open this academic record' })).toHaveCount(0);
        expect(posts).toBe(0);
    });
}


test('the saved grade view clears the previous attempt when a refresh returns a different credit', async ({ page }) => {
    await fixture(page, { portal: true });
    let mismatch = false;
    await page.route(`**/portal/api/academic-records/${credit}/`, route => route.fulfill({ json: {
        credit_id: mismatch ? id : credit, course_code: 'HIST.101', course_title: 'Fictional <b>History</b>',
        grade: 'W', term_label_retained: false, term_code: 'FALL26', status: 'W', completed_milli: 0,
    } }));
    await page.goto(`/portal/student/grades/records/${credit}/`);
    const content = page.locator('#campus-service-content');
    await expect(content).toContainText('This is a withdrawn attempt.');
    await expect(content).toContainText('Academic term (current label)');
    await expect(content.getByRole('heading', { name: 'HIST.101 · Fictional <b>History</b>', exact: true })).toBeVisible();
    await expect(content.locator('b')).toHaveCount(0);
    mismatch = true;
    const refresh = content.getByRole('button', { name: 'Refresh academic record', exact: true });
    await refresh.press('Enter');
    await expect(content.getByRole('alert')).toHaveText('This academic record is unavailable to you.');
    await expect(content).not.toContainText('Fictional');
    await expect(refresh).toHaveCount(0);
});
