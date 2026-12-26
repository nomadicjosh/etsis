const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

const booking = '01K00000000000000000000031';
const instant = '2026-08-10T17:00:00.000000Z';
const item = version => ({ id: booking, title: 'Fictional <img src=x onerror=alert(1)> seminar',
    version, kind: 'rescheduled', label: 'Meeting rescheduled', status: 'cancelled',
    updated_at: instant, updated_local: 'Aug 10, 2026 at 10:00 am Pacific Daylight Time', unread: true });
const meeting = (hour, cancelled) => ({ local_start: `Aug 12, 2026 at ${hour}:00 am Pacific Daylight Time`,
    local_end: `Aug 12, 2026 at ${hour + 1}:00 am Pacific Daylight Time`, cancelled });
const detail = version => ({ ...item(version), unread_count: 1, booking: { status: 'cancelled', location: 'Fictional library',
    room_code: 'LIB.101', timezone: 'America/Los_Angeles', meetings: [meeting(9, true)] },
    replacement: { status: 'approved', location: 'Online', room_code: null,
        timezone: 'America/Los_Angeles', meetings: [meeting(10, false)] } });

test('requesters read private booking changes without loading student or financial overviews', async ({ page }) => {
    const calls = [], errors = [];
    let read = false;
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/portal/api/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data, csrf: route.request().headers()['x-csrf-token'] });
        let result = {};
        if (path.endsWith('/page/')) result = { items: read && data.unread_only ? [] : [{ ...item(2), unread: !read }],
            next: null, query: data, unread_count: read ? 0 : 1, timezone: 'America/Los_Angeles' };
        else if (path.endsWith('/read/')) { read = true; result = { status: 'read', id: booking, version: data.version }; }
        else result = { ...detail(2), unread_count: read ? 0 : 1, unread: !read };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/portal/bookings/');
    await expect(page.getByRole('heading', { name: 'Booking updates', exact: true })).toBeVisible();
    await expect(page.locator('#campus-service-content')).toContainText('Unread booking updates (1)');
    await page.getByRole('button', { name: /^Read update Fictional/ }).click();
    await expect(page.getByRole('heading', { name: 'Replacement meeting', exact: true })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Booking update details', exact: true })).toContainText('Online');
    expect(read).toBe(false);
    expect(await page.locator('#campus-service-content img').count()).toBe(0);
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => item.id)).toEqual([]);
    await page.getByRole('button', { name: 'Mark update as read', exact: true }).click();
    await expect(page.locator('#campus-service-content')).toContainText('Marked as read.');
    await expect(page.locator('#campus-service-content')).toContainText('Unread booking updates (0)');
    expect(calls.find(call => call.path.endsWith('/read/'))).toMatchObject({ data: { version: 2 }, csrf: 'fictional-test-token' });
    await page.getByRole('button', { name: 'Back to booking updates', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Your booking updates', exact: true })).toContainText('There are no unread booking updates.');
    await page.getByRole('checkbox', { name: 'Include read updates', exact: true }).check();
    await expect(page.getByRole('button', { name: /^Read update Fictional/ })).toBeVisible();
    expect(calls.filter(call => /\/portal\/api\/(?:me|accounts|students)\//.test(call.path))).toEqual([]);
    expect(calls.filter(call => call.data && !call.path.startsWith('/portal/api/booking-updates/'))).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

test('a newer booking update requires a fresh read before acknowledgement', async ({ page }) => {
    let version = 2, read = false;
    const acknowledgements = [];
    await page.route('**/portal/api/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (path.endsWith('/page/')) return route.fulfill({ json: { items: [item(version)], query: data, unread_count: 1,
            next: null, timezone: 'America/Los_Angeles' } });
        if (path.endsWith('/read/')) {
            acknowledgements.push(data.version);
            if (version === 2) {
                version = 3;
                return route.fulfill({ status: 409, json: { error: 'This booking has a newer update. Refresh it before marking it as read.' } });
            }
            read = true;
            return route.fulfill({ json: { status: 'read', id: booking, version: data.version } });
        }
        return route.fulfill({ json: { ...detail(version), unread: !read, unread_count: read ? 0 : 1 } });
    });
    await page.goto('/portal/bookings/');
    await page.getByRole('button', { name: /^Read update Fictional/ }).click();
    await page.getByRole('button', { name: 'Mark update as read', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('newer update');
    await expect(page.getByRole('button', { name: 'Mark update as read', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Refresh this booking update', exact: true }).click();
    await page.getByRole('button', { name: 'Mark update as read', exact: true }).click();
    await expect(page.locator('#campus-service-content')).toContainText('Marked as read.');
    expect(acknowledgements).toEqual([2, 3]);
});

test('expired sign-in returns the booking requester to login', async ({ page }) => {
    await page.route('**/portal/api/**', route => route.fulfill({ status: 401, json: { error: 'Sign in again to continue.' } }));
    await page.goto('/portal/bookings/');
    await expect(page).toHaveURL(/\/login\//);
});

const main = page => page.locator('#campus-service-content');
const control = (page, name) => main(page).getByRole('button', { name, exact: typeof name === 'string' });
const parse = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const pageResult = (query, items, next = null) => ({ query, items, next, unread_count: items.length,
    timezone: 'America/Los_Angeles' });

test('an unavailable continuation retains the accepted filter and retries the exact cursor', async ({ page }) => {
    const captured = [];
    let fault = true;
    const key = n => String(n).padStart(26, '0');
    const rows = Array.from({ length: 20 }, (_, i) => ({ ...item(2), id: key(30 - i), title: `Fictional booking ${30 - i}` }));
    const last = { ...item(1), id: key(10), title: 'Fictional older booking' };
    await page.route('**/portal/api/booking-updates/**', async route => {
        const path = new URL(route.request().url()).pathname;
        if (!path.endsWith('/page/')) return route.fulfill({ json: { ...detail(1), ...last } });
        const q = parse(route.request()); captured.push(q);
        if (q.after_id && fault) {
            fault = false;
            return route.fulfill({ status: 503, json: { error: 'Fictional hidden upstream trace.' } });
        }
        return route.fulfill({ json: q.after_id ? pageResult(q, [last])
            : pageResult(q, rows, { at: instant, id: rows.at(-1).id }) });
    });
    await page.goto('/portal/bookings/');
    await control(page, 'Next updates').press('Enter');
    await expect(main(page).getByRole('alert')).toContainText('last successfully loaded page');
    await expect(main(page)).toContainText('Fictional booking 30');
    await expect(main(page)).not.toContainText('Fictional hidden upstream trace');
    await control(page, 'Retry booking updates page').press('Enter');
    const selected = control(page, 'Read update Fictional older booking');
    await selected.press('Enter');
    await expect(main(page).getByRole('heading', { name: 'Replacement meeting', exact: true })).toBeVisible();
    await control(page, 'Back to booking updates').press('Enter');
    await expect(selected).toBeFocused();
    await control(page, 'Previous updates').press('Enter');
    await expect(main(page)).toContainText('Fictional booking 30');
    expect(captured).toEqual([
        { unread_only: true, after_at: null, after_id: null },
        ...Array.from({ length: 3 }, () => ({ unread_only: true, after_at: instant, after_id: rows.at(-1).id })),
        { unread_only: true, after_at: null, after_id: null },
    ]);
});

test('a lost acknowledgement and failed check recover with reads only', async ({ page }) => {
    let written = false, failCheck = true, writes = 0;
    await page.route('**/portal/api/booking-updates/**', async route => {
        const path = new URL(route.request().url()).pathname;
        if (path.endsWith('/page/')) return route.fulfill({ json: pageResult(parse(route.request()), [item(2)]) });
        if (path.endsWith('/read/')) {
            written = true; writes++;
            return route.fulfill({ status: 503, json: {} });
        }
        if (written && failCheck) {
            failCheck = false;
            return route.fulfill({ status: 503, json: {} });
        }
        return route.fulfill({ json: { ...detail(2), unread: !written, unread_count: written ? 0 : 1 } });
    });
    await page.goto('/portal/bookings/');
    await control(page, /^Read update Fictional/).click();
    await control(page, 'Mark update as read').click();
    await expect(main(page).getByRole('alert')).toContainText('could not be confirmed');
    await expect(control(page, 'Mark update as read')).toHaveCount(0);
    await control(page, 'Refresh this booking update').press('Enter');
    await expect(main(page).getByRole('alert')).toContainText('current read status is unavailable');
    await control(page, 'Retry booking update read').press('Enter');
    await expect(main(page)).toContainText('Marked as read.');
    await expect(main(page)).toContainText('Unread booking updates (0)');
    expect(writes).toBe(1);
});

test('a retired denial cannot clear newer filtered results', async ({ page }) => {
    let release, start;
    const gate = new Promise(resolve => { release = resolve; });
    const started = new Promise(resolve => { start = resolve; });
    await page.route('**/portal/api/booking-updates/page/', async route => {
        const q = parse(route.request());
        if (q.unread_only) {
            start();
            await gate;
            return route.fulfill({ status: 403, json: {} });
        }
        return route.fulfill({ json: pageResult(q, [item(2)]) });
    });
    await page.goto('/portal/bookings/');
    await started;
    await main(page).getByRole('checkbox', { name: 'Include read updates' }).check();
    await expect(control(page, /^Read update Fictional/)).toBeVisible();
    const denial = page.waitForResponse(r => r.status() === 403 && r.url().endsWith('/page/'));
    release();
    await denial;
    await expect(control(page, /^Read update Fictional/)).toBeVisible();
});

test('mismatched detail clears private content and cannot be acknowledged', async ({ page }) => {
    await page.route('**/portal/api/booking-updates/**', route => {
        if (route.request().url().endsWith('/page/')) {
            return route.fulfill({ json: pageResult(parse(route.request()), [item(2)]) });
        }
        return route.fulfill({ json: { ...detail(2), id: String(2).padStart(26, '0') } });
    });
    await page.goto('/portal/bookings/');
    await control(page, /^Read update Fictional/).click();
    await expect(main(page).getByRole('alert')).toBeFocused();
    await expect(main(page)).not.toContainText('Fictional library');
    await expect(control(page, 'Mark update as read')).toHaveCount(0);
    await expect(control(page, 'Back to booking updates')).toHaveCount(0);
});

test('an accepted acknowledgement with an unavailable follow-up read never posts again', async ({ page }) => {
    const calls = [];
    let accepted = false, interrupt = true;
    await page.route('**/portal/api/booking-updates/**', async route => {
        const request = route.request();
        const path = new URL(request.url()).pathname;
        calls.push([request.method(), path]);
        if (path.endsWith('/page/')) return route.fulfill({ json: pageResult(parse(request), [item(2)]) });
        if (path.endsWith('/read/')) {
            accepted = true;
            return route.fulfill({ json: { status: 'read', id: booking, version: 2 } });
        }
        if (accepted && interrupt) {
            interrupt = false;
            return route.fulfill({ status: 409, json: {} });
        }
        return route.fulfill({ json: { ...detail(2), unread: !accepted, unread_count: accepted ? 0 : 1 } });
    });
    await page.goto('/portal/bookings/');
    await control(page, /^Read update Fictional/).press('Enter');
    await control(page, 'Mark update as read').press('Enter');
    const retry = control(page, 'Retry booking update read');
    await expect(retry).toBeEnabled();
    await page.setViewportSize({ width: 320, height: 900 });
    await page.locator('html').evaluate(el => el.style.setProperty('font-size', '200%', 'important'));
    const scan = await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await main(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await retry.press('Enter');
    await expect(main(page)).toContainText('Marked as read.');
    expect(calls.filter(([,path]) => path.endsWith('/read/'))).toHaveLength(1);
});

test('initial discovery recovers locally and rejects a response for the wrong filter', async ({ page }) => {
    let reads = 0;
    await page.route('**/portal/api/booking-updates/page/', route => {
        if (++reads === 1) return route.fulfill({ status: 503, json: {} });
        const q = parse(route.request());
        return route.fulfill({ json: pageResult({ ...q, unread_only: !q.unread_only }, [item(2)]) });
    });
    await page.goto('/portal/bookings/');
    const retry = control(page, 'Retry booking updates page');
    await expect(retry).toBeEnabled();
    await retry.press('Enter');
    await expect(main(page).getByRole('alert')).toContainText('unavailable with your current access');
    await expect(control(page, /^Read update Fictional/)).toHaveCount(0);
    expect(reads).toBe(2);
});
