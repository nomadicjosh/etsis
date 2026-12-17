'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
async function fixture(page, staff = false) {
    let conflict = false;
    const errors = [], calls = [];
    const checkin = {id: id(10), status: 'open', version: 0, held_on: '2026-08-10', due_on: null,
        next_step: 'Fictional exact follow-up <img> wording.', response: null, resolution: null,
        created_at: '2026-08-10T12:00:00Z', responded_at: null, resolved_at: null};
    const notice = () => ({id: id(checkin.status === 'closed' ? 101 : 100), student_id: id(1), pursuit_id: id(2),
        checkin_id: checkin.id, revision: checkin.status === 'closed' ? 2 : 0, status: checkin.status === 'closed' ? 'closed' : 'open',
        program_code: 'ARTS.UG', program_title: 'Fictional arts program', recorded_at: '2026-08-10T12:00:00.000000Z', unread: true});
    let items = [notice()];
    await page.route('**/portal/api/**', route => route.fulfill({ json: { items: [], next: null } }));
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', route => route.fulfill({json: {cards: [], intake: [], pipeline: [], queue: [], items: []}}));
    await page.route('**/portal/api/**', async route => {
        const req = route.request(), url = new URL(req.url()), raw = req.postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({path: url.pathname, data, csrf: req.headers()['x-csrf-token']});
        let result = {items: [], next: null};
        if (url.pathname.startsWith('/portal/api/advising-updates/')) {
            if (conflict) return route.fulfill({status: 409, json: {error: 'Fictional changed source'}});
            if (req.method() === 'POST') {
                expect(req.headers()['x-csrf-token']).toBe('fictional-test-token');
                const selected = items.find(item => url.pathname.includes(item.id));
                expect(data).toEqual({revision: selected.revision});
                if (url.pathname.endsWith('/delete/')) { items = []; result = {deleted: true}; }
                else {
                    selected.unread = false;
                    const { id: notice_id, revision, status, recorded_at, student_id, pursuit_id, checkin_id } = selected;
                    result = { unread: false, notice_id, revision, status, recorded_at, student_id, pursuit_id, checkin_id };
                }
            } else result = {items: items.filter(item => item.unread || url.searchParams.get('include_read') === '1'), next: null};
        } else if (url.pathname.endsWith('/checkins/list/')) {
            expect(data.checkin_id).toBe(checkin.id);
            result = {student_id: id(1), pursuit_id: id(2), finished: data.finished, after: data.after, selected_id: data.checkin_id, items: [{...checkin}], next_after: null, new_id: id(20), today: '2026-08-10', can_record: false};
        } else if (url.pathname.endsWith('/checkins/act/')) {
            expect(data).toMatchObject({checkin_id: checkin.id, action: 'respond', version: 0});
            checkin.response = data.message; checkin.status = 'responded'; checkin.version = 1;
            checkin.responded_at = '2026-08-10T13:00:00Z';
            result = {id: checkin.id, status: 'responded', version: 1};
        }
        await route.fulfill({json: result, headers: {'Cache-Control': 'private, no-store'}});
    });
    await page.goto(staff ? '/admin/' : '/portal/');
    const trigger = page.getByRole('button', {name: staff ? 'Recent workspace notifications' : 'Recent notifications', exact: true});
    await trigger.click();
    const dialog = page.getByRole('dialog', {name: staff ? 'Recent workspace notifications' : 'Recent notifications', exact: true});
    const section = dialog.locator('.notification-feed');
    return {trigger, dialog, section, calls, errors,
        conflict: () => {conflict = true;}, resolve: () => {
            checkin.status = 'closed'; checkin.version = 2; checkin.resolution = 'Fictional advisor outcome.';
            checkin.resolved_at = '2026-08-10T14:00:00Z'; items = [notice()];
        }};
}

for (const staff of [false, true]) test(`${staff ? 'workspace' : 'portal'} opens exact advising follow-up lazily, responds and returns to notices`, async ({page}) => {
    const f = await fixture(page, staff);
    expect(f.calls.filter(call => call.path.includes('advising-updates') && call.data !== null)).toEqual([]);
    await expect(f.section).toContainText('New advising follow-up');
    expect(f.calls.some(call => call.path.includes('/checkins/'))).toBe(false);
    await f.section.getByRole('button', {name: 'View check-in', exact: true}).click();
    await expect(f.section).toContainText('Fictional exact follow-up <img> wording.');
    await expect(f.section.locator('img')).toHaveCount(0);
    await expect(f.section.getByRole('button', {name: 'Record a check-in', exact: true})).toHaveCount(0);
    await f.section.getByLabel('Your response', {exact: true}).fill('Fictional student follow-up response.');
    await f.section.getByRole('button', {name: 'Send response', exact: true}).click();
    await expect(f.section).toContainText('Fictional student follow-up response.');
    await f.section.getByRole('button', {name: 'Back to notifications', exact: true}).click();
    await expect(f.section).toContainText('New advising follow-up');
    await expect(f.section).toContainText('Read');
    await expect(f.section.locator('[data-update-id] button').first()).toBeFocused();
    f.resolve();
    await page.getByRole('button', { name: 'Refresh notifications', exact: true }).click();
    await expect(f.section).toContainText('Advising follow-up closed');
    await f.section.getByRole('button', {name: 'View check-in', exact: true}).click();
    await expect(f.section).toContainText('Fictional advisor outcome.');
    await expect(f.section.getByRole('button', {name: 'Send response', exact: true})).toHaveCount(0);
    expect(await page.evaluate(() => ({local: {...localStorage}, session: {...sessionStorage}})))
        .toEqual({local: {}, session: {}});
    expect(f.errors).toEqual([]);
});

test('personal advising deletion persists after reload and creates no replacement toast', async ({page}) => {
    const f = await fixture(page);
    await f.section.getByRole('button', {name: 'Delete notification', exact: true}).click();
    await expect(f.section).toContainText('Notification deleted.');
    await page.keyboard.press('Escape');
    await page.reload();
    await f.trigger.click(); await expect(f.section).toContainText('You have no notifications.');
    await expect(page.locator('.workspace-notification-history li')).toHaveCount(0);
    expect(f.calls.filter(call => call.path.endsWith('/delete/'))[0].data).toEqual({revision: 0});
    expect(f.errors).toEqual([]);
});

test('stale notices preserve the list and denied selected follow-up clears its private contents', async ({page}) => {
    const f = await fixture(page);
    await expect(f.section).toContainText('New advising follow-up');
    f.conflict();
    await f.section.getByRole('button', {name: 'View check-in', exact: true}).click();
    await expect(f.section).toContainText('This notification changed or is unavailable. Refresh to try again.');
    await expect(f.section).toContainText('Fictional arts program');
    await page.reload();
    const fresh = await fixture(page);
    await fresh.section.getByRole('button', {name: 'View check-in', exact: true}).click();
    await expect(fresh.section).toContainText('Fictional exact follow-up <img> wording.');
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    const requested = page.waitForRequest('**/checkins/list/');
    await page.route('**/checkins/list/', async route => {
        await gate;
        await route.fulfill({ status: 403, json: { error: 'Fictional denied check-in' } });
    }, { times: 1 });
    await fresh.section.getByRole('button', {name: 'Refresh check-ins', exact: true}).press('Enter');
    await requested;
    release();
    await expect(fresh.dialog).toBeVisible();
    await expect(fresh.dialog.getByText('Notifications are unavailable for this account.', { exact: true })).toBeFocused();
    await expect(page.locator('body')).not.toContainText('Fictional exact follow-up');
    await expect(page.locator('body')).not.toContainText('Fictional arts program');
    expect(fresh.errors).toEqual([]);
});

test('closing the notification drawer discards a delayed selected-check-in read', async ({page}) => {
    const f = await fixture(page);
    let release;
    const held = new Promise(resolve => {release = resolve;});
    let arrived;
    const waiting = new Promise(resolve => {arrived = resolve;});
    await page.route('**/portal/api/advising-updates/*/read/', async route => {
        arrived(); await held; await route.fulfill({json: {unread: false}});
    });
    await f.section.getByRole('button', {name: 'View check-in', exact: true}).click();
    await waiting;
    await page.keyboard.press('Escape');
    release();
    await f.trigger.click();
    await expect(f.dialog).not.toContainText('Fictional exact follow-up');
    expect(f.calls.some(call => call.path.includes('/checkins/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('selected advising follow-up supports keyboard use and 320px enlarged-text accessibility', async ({page}) => {
    const f = await fixture(page);
    await expect(f.section).toBeVisible();
    await f.section.getByRole('button', {name: 'View check-in', exact: true}).press('Enter');
    await expect(f.section.getByLabel('Your response', {exact: true})).toBeVisible();
    await page.setViewportSize({width: 320, height: 812});
    await page.evaluate(() => {document.documentElement.style.fontSize = '200%';});
    const scan = await new AxeBuilder({page}).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({id: item.id, targets: item.nodes.map(node => node.target)}))).toEqual([]);
    expect(await f.dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await page.screenshot({path: '/tmp/etsis-advising-updates-phone.png'});
    await page.keyboard.press('Escape');
    await expect(f.trigger).toBeFocused();
    expect(f.errors).toEqual([]);
});

for (const staff of [false, true]) test(`${staff ? 'workspace' : 'portal'} exact notice response guards return and modal closure through uncertain save and conflicting current read`, async ({ page }) => {
    const f = await fixture(page, staff); await f.section.getByRole('button', { name: 'View check-in', exact: true }).click();
    await f.section.getByLabel('Your response', { exact: true }).fill('Fictional selected notice response retained.');
    const commands = []; let failRead = false;
    await page.route('**/checkins/act/', route => {
        commands.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (commands.length === 1) return route.fulfill({ status: 503, json: { error: 'Fictional private unconfirmed response.' } });
        expect(commands.at(-1)).toEqual(commands[0]); return route.fallback();
    });
    await page.route('**/checkins/list/', route => failRead ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable current record.' } }) : route.fallback());
    await f.section.getByRole('button', { name: 'Send response', exact: true }).click();
    const retry = f.section.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await f.section.getByRole('button', { name: 'Back to notifications', exact: true }).click(); await expect(retry).toBeVisible();
    await page.keyboard.press('Escape'); await expect(f.dialog).toBeVisible();
    await page.setViewportSize({ width: 320, height: 1100 }); const font = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    const root = await page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    await page.locator('html').evaluate((e, size) => e.style.setProperty('font-size', `${size * 2}px`, 'important'), root);
    await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(font * 2);
    expect((await new AxeBuilder({ page }).include('.workspace-notification-dialog').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await f.dialog.evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    failRead = true; await retry.click(); await expect(f.section).toContainText('The action was saved'); await expect(retry).toBeEnabled();
    failRead = false; await retry.press('Enter'); await expect(retry).toBeHidden(); expect(commands).toHaveLength(3);
    await f.section.getByRole('button', { name: 'Back to notifications', exact: true }).click(); await expect(f.section).toContainText('New advising follow-up');
    expect(f.errors).toEqual([]);
});
test('an unsent exact-notice response requires deliberate discard before returning to the personal feed', async ({ page }) => {
    const f = await fixture(page); await f.section.getByRole('button', { name: 'View check-in', exact: true }).click();
    await f.section.getByLabel('Your response', { exact: true }).fill('Fictional unsent selected response.');
    page.once('dialog', dialog => dialog.dismiss()); await f.section.getByRole('button', { name: 'Back to notifications', exact: true }).click();
    await expect(f.section.getByLabel('Your response', { exact: true })).toHaveValue('Fictional unsent selected response.');
    page.once('dialog', dialog => dialog.accept()); await f.section.getByRole('button', { name: 'Back to notifications', exact: true }).click();
    await expect(f.section).toContainText('New advising follow-up'); expect(f.calls.filter(call => call.path.endsWith('/checkins/act/'))).toEqual([]);
    expect(f.errors).toEqual([]);
});

for (const [field, value] of Object.entries({ unread: true, notice_id: id(88), student_id: id(77),
    pursuit_id: id(88), checkin_id: id(99), status: 'closed', revision: 1, recorded_at: '2026-08-11T12:00:00.000000Z' })) {
    test('an advising acknowledgment with a different ' + field + ' cannot open a private check-in', async ({ page }) => {
        const f = await fixture(page);
        await page.route('**/portal/api/advising-updates/*/read/', route => route.fulfill({ json: {
            unread: false, notice_id: id(100), student_id: id(1), pursuit_id: id(2), checkin_id: id(10),
            revision: 0, status: 'open', recorded_at: '2026-08-10T12:00:00.000000Z', [field]: value,
        } }));
        await f.section.getByRole('button', { name: 'View check-in' }).press('Enter');
        await expect(f.section.getByRole('alert')).toContainText('This update changed or is unavailable');
        await expect(f.section.getByRole('button', { name: 'Retry opening this update' })).toHaveCount(0);
        expect(f.calls.some(call => call.path.includes('/checkins/'))).toBe(false);
        await f.section.getByRole('button', { name: 'Back to notifications' }).press('Enter');
        await expect(f.section).toContainText('Unread');
        expect(f.errors).toEqual([]);
    });
}

test('a lost advising acknowledgment retries the same notice before opening the selected conversation', async ({ page }) => {
    const f = await fixture(page);
    await page.route('**/portal/api/advising-updates/*/read/', route => route.abort('failed'), { times: 1 });
    await f.section.getByRole('button', { name: 'View check-in' }).press('Enter');
    await expect(f.section.getByRole('alert')).toBeFocused();
    expect(f.calls.some(call => call.path.includes('/checkins/'))).toBe(false);
    await f.section.getByRole('button', { name: 'Retry opening this update' }).press('Enter');
    await expect(f.section.getByLabel('Your response', { exact: true })).toBeVisible();
    expect(f.calls.filter(call => call.path.endsWith('/read/')).map(call => call.path))
        .toEqual([`/portal/api/advising-updates/${id(100)}/read/`]);
    expect(f.errors).toEqual([]);
});
