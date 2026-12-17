const { test, expect } = require('@playwright/test');
function noticePage(route, json) {
    const query = new URL(route.request().url()).searchParams;
    const at = query.get('after_at');
    return { include_read: query.get('include_read') === '1',
        after: at ? { at, id: query.get('after') } : null, ...json };
}
const AxeBuilder = require('@axe-core/playwright').default;
const id = number => String(number).padStart(26, '0');

test('an empty admissions update page for a different cursor clears the preceding notices', async ({ page }) => {
    const at = '2026-11-26T10:00:00.000000Z';
    const items = Array.from({ length: 20 }, (_, index) => ({
        id: id(30 - index), application_id: id(1), program_id: id(2), entry_term_id: id(3),
        program_code: 'ARTS-UG', program_title: 'Fictional Arts', term_code: '26/FA',
        updated_at: at, revision: 1, unread: true,
    }));
    await page.route('**/portal/api/**', route => {
        const url = new URL(route.request().url());
        if (url.pathname !== '/portal/api/admissions-updates/') {
            return route.fulfill({ json: { items: [], unread_count: 0, next: null } });
        }
        return route.fulfill({ json: noticePage(route, url.searchParams.has('after')
            ? { items: [], unread_count: 20, after: null, next: null }
            : { items, unread_count: 20, next: { at, id: items.at(-1).id } }) });
    });
    await page.goto('/portal/admissions-updates/');
    await expect(page.getByRole('heading', { name: 'ARTS-UG · Fictional Arts' })).toHaveCount(20);
    await page.getByRole('button', { name: 'Next updates', exact: true }).click();
    await expect(page.getByText('Admissions updates are unavailable for this account.')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'ARTS-UG · Fictional Arts' })).toHaveCount(0);
});

test('applicants read their next steps and acknowledge an update without loading the student overview', async ({ page }) => {
    const application = id(1), notice = id(2), requests = [], writes = [], errors = [];
    let read = false;
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/portal/api/**', async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        requests.push(path);
        let json;
        if (path === '/portal/api/admissions-updates/') json = { items: read ? [] : [{ id: notice,
            application_id: application, revision: 3, unread: true, program_id: id(80), entry_term_id: id(81), program_code: 'BA.ART',
            program_title: 'Fictional Arts', term_code: '26/FA', updated_at: '2026-11-17T10:00:00.000000Z' }],
            unread_count: read ? 0 : 1, next: null };
        else if (path === `/portal/api/applications/${application}/next-steps/`) json = { application_id: path.split('/applications/')[1].split('/')[0], office: 'Admissions',
            program_id: id(80), entry_term_id: id(81), application_status: 'submitted', next_step: 'Arrange delivery of your previous transcript.', items: [] };
        else if (path === `/portal/api/admissions-updates/${notice}/read/`) {
            expect(request.method()).toBe('POST');
            expect(request.headers()['x-csrf-token']).toBe('fictional-test-token');
            writes.push(JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')));
            read = true; json = { id: notice, application_id: application, revision: 3, unread: false };
        } else if (path === '/portal/api/notification-preferences/') json = {};
        else if (/^\/portal\/api\/(academic|standing|transcript|registration|advising|enrollment|graduation)-updates\/$/.test(path)) json = { items: [], next: null };
        else if (path === '/portal/api/announcements/') json = { items: [], next_after: null };
        else if (path === '/portal/api/registration-open/') json = { items: [], next_after: null };
        else throw new Error(`Unexpected request: ${path}`);
        if (path === '/portal/api/admissions-updates/') json = noticePage(route, json);
        await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/portal/admissions-updates/');
    await expect(page.getByRole('heading', { name: 'Admissions updates', exact: true })).toBeVisible();
    await expect(page.getByText('1 unread admissions updates', { exact: true })).toBeVisible();
    expect(writes).toEqual([]);
    await page.getByRole('button', { name: 'Read update', exact: true }).click();
    const detail = page.getByRole('region', { name: 'Admissions update details' });
    await expect(detail).toContainText('Arrange delivery of your previous transcript.');
    await expect(detail).toContainText('Update marked read.');
    expect(writes).toEqual([{ application_id: application, revision: 3 }]);
    expect(requests).not.toContain('/portal/api/me/');
    await page.setViewportSize({ width: 390, height: 844 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(item => ({ id: item.id, nodes: item.nodes.map(node => ({ target: node.target, summary: node.failureSummary })) }))).toEqual([]);
    expect(errors).toEqual([]);
});

test('an exact bell link opens current guidance and deletes only its displayed personal notice', async ({ page }) => {
    const notice = id(3), application = id(4), writes = [], requests = [], errors = [];
    let deleted = false, stale = true;
    const item = { id: notice, application_id: application, revision: 2, unread: true,
        program_id: id(80), entry_term_id: id(81), program_code: 'ARTS-UG', program_title: 'Fictional Undergraduate Arts', term_code: '26/FA',
        updated_at: '2026-11-26T10:00:00.000000Z' };
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/portal/api/**', async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        requests.push(path);
        let json = { items: [], next: null };
        if (path === '/portal/api/admissions-updates/') json = { items: deleted ? [] : [item], unread_count: deleted ? 0 : 1, next: null };
        else if (path === `/portal/api/admissions-updates/${notice}/`) json = item;
        else if (path.endsWith('/next-steps/')) json = { application_id: path.split('/applications/')[1].split('/')[0],
            program_id: id(80), entry_term_id: id(81), application_status: 'accepted', office: 'Fictional admissions', next_step: 'Review your fictional offer.', items: [] };
        else if (request.method() === 'POST') {
            expect(request.headers()['x-csrf-token']).toBe('fictional-test-token');
            writes.push({ path, body: JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) });
            if (path.endsWith('/delete/')) {
                if (stale) return route.fulfill({ status: 409, json: { error: 'Fictional changed notice.' } });
                deleted = true; json = { deleted: true, id: notice, application_id: application, revision: 2 };
            } else json = { id: notice, application_id: application, revision: 2, unread: false };
        }
        if (path === '/portal/api/admissions-updates/') json = noticePage(route, json);
        await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(`/portal/admissions-updates/?update=${notice}`);
    const detail = page.getByRole('region', { name: 'Admissions update details' });
    await expect(detail).toContainText('Review your fictional offer.');
    await expect(detail).toContainText('Update marked read.');
    expect(requests.indexOf(`/portal/api/admissions-updates/${notice}/`)).toBeLessThan(requests.indexOf(`/portal/api/applications/${application}/next-steps/`));
    expect(requests).not.toContain('/portal/api/me/');
    await page.getByRole('button', { name: 'Delete update', exact: true }).click();
    await expect(page.getByText('This update changed or is unavailable. Refresh the list.', { exact: true })).toBeVisible();
    await expect(detail).toContainText('Review your fictional offer.');
    stale = false;
    await page.setViewportSize({ width: 320, height: 812 });
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('button', { name: 'Delete update', exact: true }).click();
    await expect(page.getByText('Admission update deleted.', { exact: true })).toBeFocused();
    await expect(detail).toBeHidden();
    await expect(page.getByText('Fictional Undergraduate Arts', { exact: false })).toHaveCount(0);
    expect(writes.map(write => write.body)).toEqual([{ application_id: application, revision: 2 }, { application_id: application, revision: 2 }, { application_id: application, revision: 2 }]);
    expect(writes.every(write => write.path.startsWith('/portal/api/admissions-updates/'))).toBe(true);
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(issue => issue.id)).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

for (const status of [503, 403]) {
    test(`exact admissions link after list status ${status}`, async ({ page }) => {
        const notice = id(7), application = id(8);
        let reads = 0, exactReads = 0, acknowledgements = 0;
        await page.route('**/portal/api/**', async route => {
            const path = new URL(route.request().url()).pathname;
            let json = { items: [], next: null };
            if (path === '/portal/api/admissions-updates/') {
                const query = new URL(route.request().url()).searchParams;
                if (query.toString() === 'include_read=0' && ++reads === 1) {
                    return route.fulfill({ status, json: { error: 'Fictional private diagnostic.' } });
                }
                json.unread_count = 0;
            } else if (path === `/portal/api/admissions-updates/${notice}/`) {
                exactReads++;
                json = { id: notice, application_id: application, revision: 2, unread: true, updated_at: '2026-11-26T10:00:00.000000Z',
                    program_id: id(80), entry_term_id: id(81), program_code: 'ARTS-UG', program_title: 'Fictional Undergraduate Arts', term_code: '26/FA' };
            } else if (path === `/portal/api/applications/${application}/next-steps/`) {
                json = { application_id: application, office: 'Admissions', next_step: 'Review your fictional next step.',
                    program_id: id(80), entry_term_id: id(81), application_status: 'submitted', items: [] };
            } else if (path === `/portal/api/admissions-updates/${notice}/read/`) {
                acknowledgements++;
                json = { id: notice, application_id: application, revision: 2, unread: false };
            }
            if (path === '/portal/api/admissions-updates/') json = noticePage(route, json);
            await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
        });
        await page.goto(`/portal/admissions-updates/?update=${notice}`);
        const detail = page.getByRole('region', { name: 'Admissions update details' });
        if (status === 403) {
            await expect(page.getByText('Admissions updates are unavailable for this account.', { exact: true })).toBeFocused();
            await expect(detail).toBeHidden();
            expect([exactReads, acknowledgements]).toEqual([0, 0]);
        } else {
            await expect(detail).toContainText('Review your fictional next step.');
            await expect(detail).toContainText('Update marked read.');
            expect([exactReads, acknowledgements]).toEqual([1, 1]);
        }
        await expect(page.locator('main')).not.toContainText('Fictional private diagnostic.');
    });
}

async function verifyBell(page, workspace = false) {
    const notice = id(5), writes = [], errors = [];
    let deleted = false;
    page.on('pageerror', error => errors.push(error.message));
    if (workspace) await page.route('**/sis/**', route => route.fulfill({
        json: new URL(route.request().url()).pathname === '/sis/ui/metrics/'
            ? { cards: [], intake: [], pipeline: [], queue: [] } : { items: [], next_after: null },
        headers: { 'Cache-Control': 'private, no-store' },
    }));
    await page.route('**/portal/api/**', async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        let json = { items: [], next: null };
        if (path === '/portal/api/admissions-updates/') json = { items: deleted ? [] : [{ id: notice,
            application_id: id(6), revision: 4, unread: true, program_id: id(80), entry_term_id: id(81), program_code: 'ARTS-UG', program_title: 'Fictional Arts',
            term_code: '26/FA', updated_at: '2026-11-26T10:00:00.000000Z' }], unread_count: deleted ? 0 : 31, next: null };
        else if (path.endsWith('/delete/')) {
            expect(path).toBe(`/portal/api/admissions-updates/${notice}/delete/`);
            expect(request.headers()['x-csrf-token']).toBe('fictional-test-token');
            writes.push(JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')));
            deleted = true; json = { deleted: true, id: notice, application_id: id(6), revision: 4 };
        }
        if (path === '/portal/api/admissions-updates/') json = noticePage(route, json);
        await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(workspace ? '/admin/' : '/portal/admissions-updates/');
    const name = workspace ? 'Recent workspace notifications' : 'Recent notifications';
    const trigger = page.getByRole('button', { name, exact: true });
    await expect(trigger.locator('[data-notification-count]')).toHaveText('31');
    await trigger.click();
    const bell = page.getByRole('dialog', { name, exact: true });
    const section = bell.locator('.notification-feed');

    await expect(section).toContainText('Fictional Arts');
    await expect(section.getByRole('link', { name: 'View admissions update' })).toHaveAttribute('href', `/portal/admissions-updates/?update=${notice}`);
    await expect(section.locator('input:visible,select:visible')).toHaveCount(0);
    expect(writes).toEqual([]);
    await section.getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(section).toContainText('Notification deleted.');
    await expect(section.locator('[data-update-id]')).toHaveCount(0);
    expect(writes).toEqual([{ application_id: id(6), revision: 4 }]);
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    await page.reload();
    await trigger.click();
    await expect(section).toContainText('You have no notifications.');
    expect(errors).toEqual([]);
}
test('the portal bell offers an exact admissions link and persistent deletion without preferences or read writes',
    async ({ page }) => verifyBell(page));
test('the workspace bell offers the same private admissions link and persistent deletion',
    async ({ page }) => verifyBell(page, true));

for (const problem of ['interrupted read', 'interrupted list', 'mismatched confirmation', 'impossible notice date']) {
    test('admissions update recovery handles ' + problem, async ({ page }) => {
        const notice = id(17), application = id(18);
        const item = { id: notice, application_id: application, revision: 2, unread: true,
            program_id: id(80), entry_term_id: id(81), program_code: 'BA.ART', program_title: 'Fictional Arts', term_code: '26/FA',
            updated_at: problem === 'impossible notice date' ? '2026-02-30T10:00:00.000000Z' : '2026-11-17T10:00:00.000000Z' };
        let opened = 0, writes = 0, failed = false;
        await page.route('**/portal/api/**', async route => {
            const req = route.request(), url = new URL(req.url()), path = url.pathname;
            let json = { items: [], next: null, unread_count: 0 };
            if (path === '/portal/api/admissions-updates/') {
                if (problem === 'interrupted list' && writes && !failed && url.search === '?include_read=0') {
                    failed = true;
                    return route.fulfill({ status: 503 });
                }
                json = { items: [item], next: null, unread_count: 1 };
            } else if (path.endsWith('/next-steps/')) {
                opened++;
                json = { application_id: application, program_id: id(80), entry_term_id: id(81), application_status: 'submitted',
                    office: 'Admissions', next_step: 'Fictional private instructions.', items: [] };
            } else if (path.endsWith('/read/')) {
                writes++;
                expect(JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')))
                    .toEqual({ application_id: application, revision: 2 });
                if (problem === 'interrupted read' && writes === 1) return route.fulfill({ status: 503 });
                json = { id: notice, application_id: problem === 'mismatched confirmation' ? id(22) : application,
                    revision: 2, unread: true };
            } else if (path.endsWith('/change-requests/')) {
                json = { application_id: application, channel: 'owner', finished: false, after: null,
                    items: [], next_after: null, new_id: id(19), application_revision: 0, application_status: 'submitted',
                    areas: ['program'], requestable_areas: ['program'] };
            }
            if (path === '/portal/api/admissions-updates/') json = noticePage(route, json);
            await route.fulfill({ json, headers: { 'Cache-Control': 'private, no-store' } });
        });
        await page.goto('/portal/admissions-updates/');
        const blocked = page.getByText('Admissions updates are unavailable for this account.', { exact: true });
        if (problem === 'impossible notice date') {
            await expect(blocked).toBeVisible();
            expect([opened, writes]).toEqual([0, 0]);
            return;
        }
        await page.getByRole('button', { name: 'Read update', exact: true }).click();
        const detail = page.getByRole('region', { name: 'Admissions update details' });
        if (problem === 'mismatched confirmation') {
            await expect(blocked).toBeVisible();
            await expect(detail).toBeHidden();
            await expect(page.locator('main')).not.toContainText('Fictional private instructions.');
            return;
        }
        const retry = detail.getByRole('button', { name: 'Try again', exact: true });
        await expect(retry).toBeVisible();
        await detail.getByRole('button', { name: /^Application correction requests/ }).click();
        const message = detail.getByLabel('Describe the correction you would like');
        await message.fill('Fictional unsent question.');
        await retry.press('Enter');
        await expect(detail.getByText(/A newer update arrived/)).toBeFocused();
        await expect(message).toHaveValue('Fictional unsent question.');
        expect(opened).toBe(1);
        expect(writes).toBe(problem === 'interrupted read' ? 2 : 1);
    });
}

for (const field of ['id', 'application_id', 'revision', 'deleted']) {
    test(`deletion confirmation with mismatched ${field} clears the private list without claiming success`, async ({ page }) => {
        const item = { id: id(41), application_id: id(42), revision: 2, unread: true,
            program_id: id(80), entry_term_id: id(81), program_code: 'ARTS', program_title: 'Fictional Arts', term_code: '26/FA', updated_at: '2026-11-26T10:00:00.000000Z' };
        const writes = [];
        await page.route('**/portal/api/**', route => {
            const request = route.request(), path = new URL(request.url()).pathname;
            if (path === '/portal/api/admissions-updates/') {
                return route.fulfill({ json: { include_read: false, after: null, items: [item], unread_count: 1, next: null } });
            }
            if (path.endsWith('/delete/')) {
                writes.push(path);
                const result = { id: item.id, application_id: item.application_id, revision: item.revision, deleted: true };
                result[field] = field === 'revision' ? 3 : field === 'deleted' ? false : id(99);
                return route.fulfill({ json: result });
            }
            return route.fulfill({ json: { items: [], next: null } });
        });
        await page.goto('/portal/admissions-updates/');
        await page.getByRole('button', { name: 'Delete update', exact: true }).press('Enter');
        await expect(page.getByText('Admissions updates are unavailable for this account.', { exact: true })).toBeFocused();
        await expect(page.getByText('Admission update deleted.', { exact: true })).toHaveCount(0);
        await expect(page.getByRole('heading', { name: /Fictional Arts/ })).toHaveCount(0);
        expect(writes).toEqual([`/portal/api/admissions-updates/${item.id}/delete/`]);
    });
}
