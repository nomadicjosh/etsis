'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const fixture = require('./helpers/notification-person.cjs');
const id = n => `01K000000000000000000${String(n).padStart(5, '0')}`;
const notice = (n, status, at) => ({ id: id(n), revision: status === 'confer' ? 2 : 1, unread: true, status,
    recorded_at: at || '2026-11-26T12:00:00.000000Z', course_code: 'HIST.101', course_title: 'Fictional <b>History</b>',
    section_code: `Section ${n}`, term_code: 'FALL26' });
const awardDetail = ref => ({
    notice_id: ref, student_id: id(91), pursuit_id: id(92), version: 2, status: 'confer', evaluation_version: 1,
    program_code: 'ARTS', program_title: 'Fictional arts', recorded_at: '2026-11-26T12:00:00.000000Z',
    credential: { id: id(68), term: { id: id(70), code: 'FALL26' }, components: [],
        proposal: { title: 'Fictional <b>Graduate</b>', awarded_on: '2026-11-26', honors: 'With distinction', term_id: id(70) },
        program: { id: id(69), code: 'ARTS', title: 'Fictional retained arts' } },
    eligibility: null, ever_awarded: true,
});
async function setup(page, portal = false) {
    const f = await fixture(page, { portal });
    const rows = new Map(), posts = [], denied = new Set();
    let failSource = null, detailsDenied = false, staleEnrollment = false, detailRevision = 1;
    await page.route('**/portal/api/*-updates/**', async route => {
        const req = route.request(), url = new URL(req.url());
        const [, kind, ref, action] = url.pathname.match(/\/([a-z]+)-updates\/(?:([^/]+)\/)?(?:([^/]+)\/)?/) || [];
        if (denied.has(kind)) return route.fulfill({ status: 403, json: { error: 'Denied' } });
        if (failSource === kind) return route.fulfill({ status: 503, json: { error: 'Unavailable' } });
        if (req.method() === 'POST') {
            expect(req.headers()['x-csrf-token']).toBe('fictional-test-token');
            const body = JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
            posts.push({ kind, ref, action, body });
            const item = (rows.get(kind) || []).find(item => item.id === ref);
            expect(body).toEqual({ revision: item.revision });
            if (action === 'delete') rows.set(kind, rows.get(kind).filter(item => item.id !== ref));
            else item.unread = false;
            if (action === 'read' && kind === 'enrollment') {
                return route.fulfill({ json: { unread: false, notice_id: ref, revision: staleEnrollment ? item.revision + 1 : item.revision,
                    status: item.status, student_id: id(91), enrollment_id: id(93) } });
            }
            return route.fulfill({ json: action === 'delete' ? { deleted: true } : { unread: false } });
        }
        if (ref) {
            if (detailsDenied) return route.fulfill({ status: 403, json: { error: 'Denied' } });
            if (kind === 'graduation') return route.fulfill({ json: awardDetail(ref) });
            if (kind === 'standing') return route.fulfill({ json: {
                notice_id: ref, revision: detailRevision, status: 'recorded', student_id: id(91), pursuit_id: id(92),
                pursuit_status: 'active', as_of: '2026-11-26', program_code: 'ARTS', program_title: 'Fictional arts',
                items: [{ code: 'GOOD', title: 'Fictional good standing', starts_on: '2026-11-26', ends_on: null }],
            } });
            if (kind === 'transcript') return route.fulfill({ json: {
                notice_id: ref, revision: detailRevision, status: 'ready', request_id: id(93), delivery: 'pickup',
                requested_at: '2026-11-26T11:00:00Z', recorded_at: '2026-11-26T12:00:00.000000Z',
            } });
            return route.fulfill({ json: { notice_id: ref, notice_revision: detailRevision, notice_status: 'posted', credit_id: id(90),
                course_code: 'HIST.101', course_title: 'Fictional <b>History</b>',
                grade: 'B', term_label_retained: true, term_code: 'FALL26', status: 'A', completed_milli: 3000, private_reason: 'Never display staff evidence' } });
        }
        const inventory = (rows.get(kind) || []).filter(item => !url.searchParams.get('after') || item.id < url.searchParams.get('after'));
        await route.fulfill({ json: { items: inventory.slice(0, 20), next: inventory.length > 20
            ? { at: inventory[19].recorded_at, id: inventory[19].id } : null } });
    });
    const open = async () => {
        if (portal && !page.url().includes('/portal/')) await page.goto('/portal/student/profile/');
        await page.locator(portal ? '#campus-notifications-open' : '#workspace-notifications-open').click();
        await expect(page.getByRole('button', { name: 'Refresh notifications', exact: true })).toBeEnabled();
    };
    return { ...f, rows, posts, denied, open, fail: source => { failSource = source; },
        denyDetails: () => { detailsDenied = true; }, staleEnrollment: () => { staleEnrollment = true; },
        replaceDetail: () => { detailRevision++; } };
}

for (const portal of [false, true]) test(`${portal ? 'portal' : 'workspace'} has one account feed with detail return and permanent deletion`, async ({ page }) => {
    const f = await setup(page, portal);
    f.rows.set('academic', [notice(10, 'posted', '2026-11-26T12:00:00.000001Z')]);
    f.rows.set('enrollment', [notice(2, 'registered', '2026-11-26T12:00:00.000002Z')]);
    f.denied.add('standing');
    await f.open();
    const dialog = page.locator('.workspace-notification-dialog');
    await expect(dialog.locator('summary')).toHaveCount(0);
    const list = page.getByRole('list', { name: 'Your notifications', exact: true });
    await expect(list.locator(':scope > li')).toHaveCount(2);
    await expect(list.getByRole('heading').first()).toHaveText('Course registration accepted');
    await expect(dialog.getByText('Admissions', { exact: true })).toHaveCount(0);
    await expect(dialog.getByText('Academic standing', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'View academic record', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'HIST.101 · Fictional <b>History</b>', exact: true })).toBeFocused();
    await expect(dialog).not.toContainText('Never display staff evidence');
    await expect(dialog.locator('b')).toHaveCount(0);
    await page.getByRole('button', { name: 'Back to notifications', exact: true }).click();
    await expect(page.getByRole('button', { name: 'View academic record', exact: true })).toBeFocused();
    await list.locator(':scope > li').first().getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(list.locator(':scope > li')).toHaveCount(1);
    await expect(dialog).toContainText('Notification deleted.');
    expect(f.posts.map(post => post.action)).toEqual(['read', 'delete']);
    await page.keyboard.press('Escape'); await page.reload(); await f.open();
    await expect(page.getByRole('list', { name: 'Your notifications', exact: true }).locator(':scope > li')).toHaveCount(1);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    const scan = await new AxeBuilder({ page }).include('.workspace-notification-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => item.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

for (const portal of [false, true]) test(`${portal ? 'portal' : 'workspace'} graduation notice opens its private award and returns after deletion`, async ({ page }) => {
    const f = await setup(page, portal);
    f.rows.set('graduation', [{ ...notice(1, 'confer'), program_code: 'ARTS', program_title: 'Fictional arts' }]);
    await f.open();
    await page.getByRole('button', { name: 'View graduation decision', exact: true }).click();
    const dialog = page.locator('.workspace-notification-dialog');
    await expect(dialog.getByRole('heading', { name: 'Credential conferred', exact: true })).toBeFocused();
    await expect(dialog).toContainText('Fictional <b>Graduate</b>');
    await expect(dialog).toContainText('With distinction');
    await expect(dialog.locator('b')).toHaveCount(0);
    await expect(dialog.getByRole('link', { name: 'Open graduation history', exact: true })).toHaveAttribute('href',
        `/portal/student/${id(91)}/programs/${id(92)}/graduation/`);
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('.workspace-notification-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    await dialog.getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(dialog.getByText('You have no notifications.', { exact: true })).toBeVisible();
    expect(f.posts.map(post => [post.kind, post.action])).toEqual([['graduation', 'read'], ['graduation', 'delete']]);
    expect(f.errors).toEqual([]);
});

test('denied graduation detail clears the private list and reopens only currently authorized sources', async ({ page }) => {
    const f = await setup(page, true);
    f.rows.set('graduation', [{ ...notice(1, 'confer'), program_code: 'PRIVATE', program_title: 'Fictional private program' }]);
    await f.open();
    f.denyDetails();
    await page.getByRole('button', { name: 'View graduation decision', exact: true }).click();
    const dialog = page.locator('.workspace-notification-dialog');
    await expect(dialog.getByRole('alert')).toBeFocused();
    await expect(dialog).not.toContainText('Fictional private program');
    await expect(dialog.getByRole('button', { name: 'View graduation decision', exact: true })).toHaveCount(0);
    expect(f.posts).toEqual([]);
    expect(f.errors).toEqual([]);
});

test('a temporary graduation detail failure retries the same notice and restores the feed row on return', async ({ page }) => {
    const f = await setup(page, true);
    f.rows.set('graduation', [{ ...notice(1, 'confer'), program_code: 'ARTS', program_title: 'Fictional arts' }]);
    await page.route(`**/portal/api/graduation-updates/${id(1)}/`,
        route => route.fulfill({ status: 503, json: { error: 'Fictional private diagnostic' } }), { times: 1 });
    await f.open();
    const detail = page.getByRole('button', { name: 'View graduation decision', exact: true });
    await detail.press('Enter');
    const dialog = page.locator('.workspace-notification-dialog');
    await expect(dialog.getByRole('alert')).toBeFocused();
    await expect(dialog).not.toContainText('Fictional private diagnostic');
    expect(f.posts).toEqual([]);
    await dialog.getByRole('button', { name: 'Retry opening graduation decision', exact: true }).press('Enter');
    await expect(dialog.getByRole('heading', { name: 'Credential conferred', exact: true })).toBeFocused();
    expect(f.posts).toEqual([{ kind: 'graduation', ref: id(1), action: 'read', body: { revision: 2 } }]);
    await dialog.getByRole('button', { name: 'Back to notifications', exact: true }).press('Enter');
    await expect(detail).toBeFocused();
});

test('a malformed graduation acknowledgment cannot show the credential and an outdated retry cannot acknowledge it again', async ({ page }) => {
    const f = await setup(page, true);
    f.rows.set('graduation', [notice(1, 'confer')]);
    await page.route(`**/portal/api/graduation-updates/${id(1)}/read/`,
        route => route.fulfill({ json: { unread: true } }), { times: 1 });
    await f.open();
    await page.getByRole('button', { name: 'View graduation decision', exact: true }).click();
    const dialog = page.locator('.workspace-notification-dialog');
    const retry = dialog.getByRole('button', { name: 'Retry opening graduation decision', exact: true });
    await expect(retry).toBeVisible();
    await expect(dialog.getByRole('link', { name: 'Open graduation history' })).toHaveCount(0);
    await page.route(`**/portal/api/graduation-updates/${id(1)}/`,
        route => route.fulfill({ json: { notice_id: id(1), version: 2, status: 'revoke' } }), { times: 1 });
    await retry.press('Enter');
    await expect(dialog.getByRole('alert')).toContainText('This update changed or is unavailable');
    await expect(retry).toHaveCount(0);
    expect(f.posts).toEqual([]);
});

for (const [kind, status, open, handoff] of [
    ['academic', 'posted', 'View academic record', 'Open this academic record'],
    ['standing', 'recorded', 'View academic standing', 'Open this pursuit’s standing'],
    ['transcript', 'ready', 'View transcript request', 'Open this transcript request'],
]) test(`${kind} does not open a stale notice after its acknowledgment is interrupted`, async ({ page }) => {
    const f = await setup(page, true);
    f.rows.set(kind, [{ ...notice(1, status), program_code: 'ARTS', program_title: 'Fictional arts',
        delivery: 'pickup', requested_at: '2026-11-26T11:00:00Z' }]);
    await page.route(`**/portal/api/${kind}-updates/${id(1)}/read/`,
        route => route.fulfill({ status: 503, json: { error: 'Fictional private diagnostic' } }), { times: 1 });
    await f.open();
    await page.getByRole('button', { name: open, exact: true }).press('Enter');
    const dialog = page.locator('.workspace-notification-dialog');
    const retry = dialog.getByRole('button', { name: 'Retry opening this update', exact: true });
    await expect(dialog.getByRole('alert')).toBeFocused();
    await expect(dialog).not.toContainText('Fictional private diagnostic');
    await expect(dialog.getByRole('link', { name: handoff, exact: true })).toHaveCount(0);
    f.replaceDetail();
    await retry.press('Enter');
    await expect(dialog.getByRole('alert')).toContainText('This update changed or is unavailable');
    await expect(retry).toHaveCount(0);
    await expect(dialog.getByRole('link', { name: handoff, exact: true })).toHaveCount(0);
    expect(f.posts).toEqual([]);
    expect(f.errors).toEqual([]);
});

test('a detached graduation reply cannot acknowledge or restore its private credential', async ({ page }) => {
    const f = await setup(page, true);
    f.rows.set('graduation', [notice(1, 'confer')]);
    let release, arrive;
    const gate = new Promise(resolve => { release = resolve; });
    const requested = new Promise(resolve => { arrive = resolve; });
    await page.route(`**/portal/api/graduation-updates/${id(1)}/`, async route => {
        arrive(); await gate;
        await route.fulfill({ json: { notice_id: id(1), version: 1, status: 'confer',
            program_code: 'PRIVATE', program_title: 'Late private credential', credential: null, eligibility: null } });
    });
    await f.open();
    await page.getByRole('button', { name: 'View graduation decision', exact: true }).click();
    await requested;
    await page.getByRole('button', { name: 'Back to notifications', exact: true }).click();
    const settled = page.waitForResponse(response => new URL(response.url()).pathname === `/portal/api/graduation-updates/${id(1)}/`);
    release(); await settled;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(page.getByRole('list', { name: 'Your notifications', exact: true })).toBeVisible();
    await expect(page.getByText('Late private credential', { exact: false })).toHaveCount(0);
    expect(f.posts).toEqual([]);
    expect(f.errors).toEqual([]);
});

test('the merged feed pages through one busy source without skipping other types or duplicating rows', async ({ page }) => {
    const f = await setup(page);
    f.rows.set('enrollment', Array.from({ length: 25 }, (_, n) => notice(100 - n, 'registered')));
    f.rows.set('academic', [notice(200, 'posted', '2026-11-27T12:00:00.000000Z')]);
    await f.open();
    const list = page.getByRole('list', { name: 'Your notifications', exact: true });
    await expect(list.locator(':scope > li')).toHaveCount(20);
    const first = await list.locator(':scope > li').evaluateAll(items => items.map(item => item.dataset.notificationKey));
    await page.getByRole('button', { name: 'Older notifications', exact: true }).click();
    await expect(list.locator(':scope > li')).toHaveCount(6);
    const second = await list.locator(':scope > li').evaluateAll(items => items.map(item => item.dataset.notificationKey));
    expect(new Set([...first, ...second]).size).toBe(26);
    await page.getByRole('button', { name: 'Previous notifications', exact: true }).click();
    expect(await list.locator(':scope > li').evaluateAll(items => items.map(item => item.dataset.notificationKey))).toEqual(first);
    expect(f.errors).toEqual([]);
});

test('one unavailable source does not hide available notices and refresh recovers it', async ({ page }) => {
    const f = await setup(page);
    f.rows.set('enrollment', [notice(1, 'withdrawn')]); f.rows.set('academic', [notice(2, 'posted')]);
    f.fail('academic'); await f.open();
    await expect(page.getByText('Course withdrawal recorded', { exact: true })).toBeVisible();
    await expect(page.getByText('Some notifications could not load. Refresh to try again.', { exact: true })).toBeVisible();
    f.fail(null); await page.getByRole('button', { name: 'Refresh notifications', exact: true }).click();
    await expect(page.getByText('Final grade available', { exact: true })).toBeVisible();
    f.denyDetails(); await page.getByRole('button', { name: 'View academic record', exact: true }).click();
    await expect(page.getByText('Notifications are unavailable for this account.', { exact: true })).toBeFocused();
    await expect(page.locator('.notification-feed-card')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Back to notifications', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('an account with no notices sees one empty state and no category list', async ({ page }) => {
    const f = await setup(page, true); await f.open();
    await expect(page.getByText('You have no notifications.', { exact: true })).toBeVisible();
    await expect(page.locator('.workspace-notification-dialog summary')).toHaveCount(0);
    await expect(page.locator('.notification-feed-card')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Delete notification', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('Back is available during detail loading and a late result cannot acknowledge or replace the list', async ({ page }) => {
    const f = await setup(page);
    f.rows.set('academic', [notice(1, 'posted')]);
    let release, arrive;
    const gate = new Promise(resolve => { release = resolve; });
    const requested = new Promise(resolve => { arrive = resolve; });
    await page.route(`**/portal/api/academic-updates/${id(1)}/`, async route => {
        arrive(); await gate;
        await route.fulfill({ json: { course_code: 'PRIVATE', course_title: 'Late fictional detail',
            grade: 'B', term_label_retained: true, term_code: 'FALL26', status: 'A', completed_milli: 3000 } });
    });
    await f.open();
    await page.getByRole('button', { name: 'View academic record', exact: true }).click();
    await requested;
    await page.getByRole('button', { name: 'Back to notifications', exact: true }).click();
    release();
    await expect(page.getByRole('list', { name: 'Your notifications', exact: true })).toBeVisible();
    await expect(page.getByText('Late fictional detail', { exact: false })).toHaveCount(0);
    expect(f.posts).toEqual([]);
    expect(f.errors).toEqual([]);
});

test('a repeated source continuation stops with one retry message instead of looping', async ({ page }) => {
    const f = await setup(page);
    let pages = 0;
    await page.route('**/portal/api/enrollment-updates/**', route => {
        const url = new URL(route.request().url());
        if (url.searchParams.get('include_read') === '1') pages++;
        return route.fulfill({ json: { items: Array.from({ length: 20 }, (_, n) => notice(100 - n, 'registered')),
            next: { at: '2026-11-26T12:00:00.000000Z', id: id(81) } } });
    });
    await f.open();
    await expect(page.locator('.notification-feed-card')).toHaveCount(20);
    await page.getByRole('button', { name: 'Older notifications', exact: true }).click();
    await expect(page.getByText('Some notifications could not load. Refresh to try again.', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Older notifications', exact: true })).toHaveCount(0);
    expect(pages).toBe(2);
    expect(f.errors).toEqual([]);
});


test('a changed enrollment notice cannot navigate to a returned attempt', async ({ page }) => {
    const f = await setup(page, true);
    f.rows.set('enrollment', [notice(1, 'withdrawn')]);
    f.staleEnrollment();
    await f.open();
    const before = page.url();
    const dialog = page.locator('.workspace-notification-dialog');
    await dialog.getByRole('button', { name: 'View enrollment status', exact: true }).click();
    await expect(dialog.getByRole('alert')).toContainText('This notification changed or is unavailable.');
    expect(page.url()).toBe(before);
    expect(f.posts).toEqual([{ kind: 'enrollment', ref: id(1), action: 'read', body: { revision: 1 } }]);
});

test('enrollment status clears a retired result when refresh returns another enrollment', async ({ page }) => {
    await setup(page, true);
    const student = id(91), enrollment = id(93);
    let mismatched = false;
    await page.route(`**/portal/api/students/${student}/enrollment-outcomes/${enrollment}/`, route =>
        route.fulfill({ json: { student_id: student, enrollment_id: mismatched ? id(94) : enrollment,
            course_code: 'HIST.101', section_code: '01', term_code: 'FA26', course_title: 'Fictional <b>history</b>',
            label_source: 'current_course', status: 'withdrawn', effective_at: '2026-11-26T12:30:00Z' } }));
    await page.goto(`/portal/student/${student}/enrollments/${enrollment}/`);
    const content = page.locator('#campus-service-content');
    const refresh = content.getByRole('button', { name: 'Refresh enrollment status', exact: true });
    await expect(content).toContainText('Course withdrawal recorded');
    await expect(content).toContainText('Fictional <b>history</b>');
    await expect(content).toContainText('The original course details are unavailable');
    await expect(content.locator('b')).toHaveCount(0);
    mismatched = true;
    await refresh.press('Enter');
    await expect(content.getByRole('alert')).toHaveText('This enrollment status is unavailable to you.');
    await expect(content).not.toContainText('Fictional');
    await expect(refresh).toHaveCount(0);
});

for (const [name, change] of [
    ['missing award', data => { data.credential = null; }],
    ['different award term', data => { data.credential.term.id = id(99); }],
    ['impossible award date', data => { data.credential.proposal.awarded_on = '2026-02-29'; }],
    ['missing evaluation', data => { delete data.evaluation_version; }],
    ['later evaluation', data => { data.evaluation_version = 3; }],
    ['different notice time', data => { data.recorded_at = '2026-11-26T11:59:00.000000Z'; }],
]) test('graduation notices stay unread on ' + name, async ({ page }) => {
    const f = await setup(page, true);
    f.rows.set('graduation', [{ ...notice(1, 'confer'), program_code: 'ARTS', program_title: 'Fictional arts' }]);
    const result = awardDetail(id(1));
    change(result);
    await page.route(`**/portal/api/graduation-updates/${id(1)}/`, route => route.fulfill({ json: result }));
    await f.open();
    await page.getByRole('button', { name: 'View graduation decision', exact: true }).press('Enter');
    const dialog = page.locator('.workspace-notification-dialog');
    await expect(dialog.getByRole('alert')).toContainText('This update changed or is unavailable');
    await expect(dialog).not.toContainText('With distinction');
    await expect(dialog.getByRole('link', { name: 'Open original eligibility evaluation' })).toHaveCount(0);
    expect(f.posts).toEqual([]);
});
