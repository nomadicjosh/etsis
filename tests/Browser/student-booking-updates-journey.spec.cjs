const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');

const staff = { 'X-Fictional-Staff': '1' };
const outsider = { 'X-Fictional-Outsider': '1' };
const endpoint = '/portal/api/booking-updates/';
const main = page => page.locator('#campus-service-content');
const button = (page, name) => main(page).getByRole('button', { name, exact: typeof name === 'string' });
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const initialPage = { unread_only: true, after_at: null, after_id: null };
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    return response.json();
}
async function approval(page, room, i) {
    const day = new Date(Date.UTC(2026, 7, 11 + i)).toISOString().slice(0, 10);
    const result = await json(page, '/sis/bookings/', {
        room_id: room, title: `Fictional student booking ${i}`,
        slots: [{ starts_at: day + 'T16:00:00Z', ends_at: day + 'T17:00:00Z' }],
    }, {}, 201);
    await json(page, `/sis/bookings/${result.id}/approve/`, { version: 0 }, staff);
    return result.id;
}
test('recover exact requester pages and a lost accepted acknowledgement across a real later cancellation', async ({ page }) => {
    test.setTimeout(180000);
    const ids = await start(page, '?booking_updates=1');
    await page.goto('/portal/bookings/');
    await expect(main(page)).toContainText('There are no unread booking updates.');
    const before = await facts(page);
    for (let i = 0; i < 21; ++i) await approval(page, ids.booking_room, i);

    const pages = [];
    let failContinuation = true;
    await page.route('**' + endpoint + 'page/', route => {
        const query = payload(route.request());
        pages.push(query);
        if (query.after_id && failContinuation) {
            failContinuation = false;
            return route.fulfill({ status: 503, json: {} });
        }
        return route.continue();
    });
    await button(page, 'Refresh booking updates').click();
    await expect(main(page)).toContainText('Unread booking updates (21)');
    await button(page, 'Next updates').press('Enter');
    await expect(main(page).getByRole('alert')).toContainText('last successfully loaded page');
    await button(page, 'Retry booking updates page').press('Enter');
    const older = await json(page, endpoint + 'page/', pages[1]);
    expect(older.items).toHaveLength(1);
    expect(pages).toEqual([initialPage, pages[1], pages[1]]);
    const target = older.items[0];
    const detailPath = endpoint + target.id + '/';
    await button(page, 'Read update ' + target.title).press('Enter');

    let writes = 0, failedCheck = false;
    await page.route('**' + detailPath + 'read/', async route => {
        const original = payload(route.request());
        writes++;
        if (writes === 1) {
            const saved = await route.fetch();
            expect(saved.status()).toBe(200);
            expect(await saved.json()).toEqual({ status: 'read', id: target.id, version: original.version });
            return route.fulfill({ status: 503, json: {} });
        }
        expect(original.version).toBeGreaterThan(target.version);
        return route.continue();
    });
    await button(page, 'Mark update as read').click();
    await expect(main(page).getByRole('alert')).toContainText('could not be confirmed');
    expect((await json(page, detailPath)).unread).toBe(false);
    await json(page, `/sis/bookings/${target.id}/cancel/`, { version: 1 }, staff);
    await page.route('**' + detailPath, route => {
        if (!failedCheck) {
            failedCheck = true;
            return route.fulfill({ status: 409, json: {} });
        }
        return route.continue();
    });
    await button(page, 'Refresh this booking update').press('Enter');
    await button(page, 'Retry booking update read').press('Enter');
    await expect(main(page).getByRole('heading', { name: 'Booking cancelled', exact: true })).toBeVisible();
    await expect(main(page)).toContainText('A newer update is shown.');
    expect(writes).toBe(1);
    const later = await json(page, detailPath);
    expect(later).toMatchObject({ version: target.version + 1, unread: true, status: 'cancelled', unread_count: 21 });
    await json(page, detailPath + 'read/', { version: target.version }, {}, 409);
    await json(page, detailPath, undefined, outsider, 404);
    await button(page, 'Mark update as read').press('Enter');
    await expect(main(page)).toContainText('Marked as read.');
    await expect(main(page)).toContainText('Unread booking updates (20)');
    const business = await json(page, `/sis/bookings/${target.id}/`, undefined, staff);
    expect(business).toMatchObject({ status: 'cancelled', version: 2 });
    expect(writes).toBe(2);
    expect(await facts(page)).toEqual(before);
    await register(page);
    expect(await facts(page)).toMatchObject({ persons: before.persons, students: before.students, credits: 1, balance_minor: 10000 });
});
