const { test, expect } = require('@playwright/test');
const { fixture, id } = require('./support/admission-office-queue-fixture.cjs');
const AxeBuilder = require('@axe-core/playwright').default;
const b = (page, name) => page.getByRole('button', { name, exact: true });
const body = page => page.locator('#drawer-body');
const rows = page => page.locator('[data-admission-queue-row]');
test('failed withdrawal continuation retains its accepted page and retries the exact failed cursor locally', async ({ page }) => {
    const f = await fixture(page, true);
    await expect(page.locator('#drawer-body')).toContainText('Queue Applicant 1');
    f.state.fault = 503;
    await page.getByRole('button', { name: 'Next requests', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Queue Applicant 1');
    await expect(page.getByRole('button', { name: 'Retry queue page', exact: true })).toBeVisible();
});

for (const withdrawal of [false, true]) {
    const kind = withdrawal ? 'withdrawal' : 'follow-up';
    const next = withdrawal ? 'Next requests' : 'Next', previous = withdrawal ? 'Previous requests' : 'Previous';
    const refresh = withdrawal ? 'Refresh requests' : 'Refresh accepted page';
    const back = withdrawal ? 'Back to withdrawal queue' : 'Back to follow-up queue';
    const open = withdrawal ? 'Review application' : 'Open application';
    test(`${kind} initial read failure has a local exact retry without upstream details`, async ({ page }) => {
        const f = await fixture(page, withdrawal, { fault: 503 });
        await expect(b(page, 'Retry queue page')).toBeVisible(); await expect(rows(page)).toHaveCount(0);
        await expect(body(page)).not.toContainText('private queue diagnostic'); await expect(page.locator('#workspace-alert')).toBeHidden();
        await b(page, 'Retry queue page').click(); await expect(rows(page)).toHaveCount(20);
        await expect(body(page)).not.toContainText('null');
        expect(f.reads[0]).toEqual(f.reads[1]); expect(f.errors).toEqual([]);
    });
    test(`${kind} continuation retries the failed cursor and keeps accepted results`, async ({ page }) => {
        const f = await fixture(page, withdrawal); await expect(rows(page)).toHaveCount(20); f.state.fault = 503;
        await b(page, next).click(); await expect(b(page, 'Retry queue page')).toBeVisible(); await expect(rows(page)).toHaveCount(20);
        await b(page, 'Retry queue page').click(); await expect(rows(page)).toHaveCount(1);
        expect(f.reads.at(-1)).toEqual(f.reads.at(-2)); expect(f.reads.at(-1).after).toBeTruthy();
        await b(page, previous).click(); await expect(rows(page)).toHaveCount(20); expect(f.reads.at(-1).after).toBeUndefined();
    });
    test(`${kind} selected-case read recovery returns to its accepted cursor and row focus`, async ({ page }) => {
        const f = await fixture(page, withdrawal); await b(page, next).click(); await expect(rows(page)).toHaveCount(1);
        const query = f.reads.at(-1); f.state.applicationFault = 503;
        await b(page, open).click(); await expect(b(page, 'Retry selected application read')).toBeVisible();
        await expect(body(page)).not.toContainText('private selected-review diagnostic');
        await b(page, 'Retry selected application read').click(); await expect(b(page, back)).toBeVisible();
        await b(page, back).click(); await expect(rows(page)).toHaveCount(1); await expect(rows(page)).toBeFocused();
        expect(f.reads.at(-1)).toEqual(query);
        await b(page, open).click(); await expect(b(page, back)).toBeVisible(); f.state.rows = 20;
        await b(page, back).click(); await expect(body(page)).toContainText('The selected work is no longer on this page');
        await expect(rows(page)).toHaveCount(0); expect(f.reads.at(-1)).toEqual(query); expect(f.errors).toEqual([]);
    });
    test(`${kind} selected-case denial clears private context without a retry or older return`, async ({ page }) => {
        const f = await fixture(page, withdrawal); await expect(rows(page)).toHaveCount(20); f.state.applicationFault = 403;
        await rows(page).first().click(); await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(b(page, 'Retry selected application read')).toHaveCount(0);
        await expect(body(page)).not.toContainText('Fictional Queue Applicant'); expect(f.errors).toEqual([]);
    });
    for (const status of [403,404]) test(`${kind} ${status} clears filters and retires captured open controls`, async ({ page }) => {
        const f = await fixture(page, withdrawal); await expect(rows(page)).toHaveCount(20);
        await rows(page).first().evaluate(el => { window.retiredQueueOpen = el; }); f.state.fault = status;
        await b(page, refresh).click(); await expect(body(page)).toContainText('Private admissions queue details and filters have been cleared');
        await expect(rows(page)).toHaveCount(0); await expect(body(page).getByRole('combobox')).toHaveCount(0);
        const before = f.calls.filter(path => path.endsWith('/review/')).length;
        await page.evaluate(() => { document.body.append(window.retiredQueueOpen); window.retiredQueueOpen.click(); });
        expect(f.calls.filter(path => path.endsWith('/review/'))).toHaveLength(before); expect(f.errors).toEqual([]);
    });
    for (const [name, alter] of [
        ['duplicate rows', data => { data.items[1] = data.items[0]; }],
        ['reversed ordering', data => { data.items.reverse(); }],
        ['unbound continuation', data => { data[withdrawal ? 'next' : 'next_after'] = '00000000000000000000000999'; }],
        ['an empty page for another position', data => { data.after = id(900); data.items = []; data[withdrawal ? 'next' : 'next_after'] = null; }],
        ...(!withdrawal ? [
            ['an empty page for another scope', data => { data.scope = 'mine'; data.items = []; data.next_after = null; }],
            ['an empty page for another due filter', data => { data.due = true; data.items = []; data.next_after = null; }],
        ] : []),
        ['foreign application identity', data => { data.items[0].application_id = 'wrong'; }],
        ['oversized page', data => { data.items.push(data.items[0]); }],
    ]) test(`${kind} refuses ${name} before showing a partial page`, async ({ page }) => {
        const f = await fixture(page, withdrawal); await expect(rows(page)).toHaveCount(20); f.state.alter = alter;
        await b(page, refresh).click(); await expect(body(page)).toContainText('Private admissions queue details and filters have been cleared');
        await expect(rows(page)).toHaveCount(0); expect(f.errors).toEqual([]);
    });
    test(`${kind} closed queues cannot restore a late page or run detached actions`, async ({ page }) => {
        const f = await fixture(page, withdrawal); await expect(rows(page)).toHaveCount(20); let release;
        await rows(page).first().evaluate(el => { window.closedQueueOpen = el; });
        f.state.gate = new Promise(resolve => { release = resolve; }); await b(page, refresh).click();
        await b(page, 'Back to Admissions').click();
        const replied = page.waitForResponse(r => new URL(r.url()).pathname === f.path); release(); await replied;
        await expect(page.locator('#record-drawer')).toBeHidden();
        const before = f.calls.filter(path => path.endsWith('/review/')).length;
        await page.evaluate(() => { document.body.append(window.closedQueueOpen); window.closedQueueOpen.click(); });
        expect(f.calls.filter(path => path.endsWith('/review/'))).toHaveLength(before); expect(f.errors).toEqual([]);
    });
    test(`${kind} keyboard read recovery reflows at 320px and measured doubled text`, async ({ page }) => {
        const f = await fixture(page, withdrawal, { fault: 503 }); const retry = b(page, 'Retry queue page');
        await expect(retry).toBeVisible(); const size = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
        await page.setViewportSize({ width: 320, height: 900 });
        await page.locator('html').evaluate(el => el.style.setProperty('font-size', '200%', 'important'));
        await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
        await retry.focus(); await page.keyboard.press('Enter'); await expect(rows(page)).toHaveCount(20);
        const drawer = page.locator('#record-drawer');
        expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
        expect(await drawer.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
        await b(page, next).press('Enter'); await expect(rows(page)).toHaveCount(1);
        await rows(page).scrollIntoViewIfNeeded(); await page.screenshot({ path: `/tmp/etsis-admissions-${kind}-queue-phone.png` });
        expect(f.errors).toEqual([]);
    });
    test(`${kind} browsing stops at fifty pages with deliberate first discovery`, async ({ page }) => {
        test.setTimeout(120000); const f = await fixture(page, withdrawal, { rows: 1001 });
        for (let n = 1; n < 50; n++) {
            await b(page, next).click(); await expect(body(page)).toContainText(`Page ${n + 1}`);
        }
        await expect(b(page, next)).toBeDisabled(); await expect(body(page)).toContainText('Fifty queue pages reached');
        await b(page, withdrawal ? 'First requests' : 'Find current follow-up work').click();
        await expect(body(page)).toContainText('Page 1'); expect(f.reads).toHaveLength(51); expect(f.errors).toEqual([]);
    });
}

test('follow-up draft filters stay distinct through exact retry and selected-page return', async ({ page }) => {
    const f = await fixture(page); await expect(rows(page)).toHaveCount(20); f.state.fault = 503;
    await b(page, 'Next').click(); await expect(b(page, 'Retry queue page')).toBeVisible();
    await page.getByLabel('Assignment', { exact: true }).selectOption('unassigned');
    await b(page, 'Retry queue page').click(); await expect(rows(page)).toHaveCount(1);
    expect(f.reads.at(-1).scope).toBe('all'); await b(page, 'Open application').click();
    await b(page, 'Back to follow-up queue').click(); await expect(rows(page)).toHaveCount(1);
    await expect(page.getByLabel('Assignment', { exact: true })).toHaveValue('unassigned');
    expect(f.reads.at(-1).scope).toBe('all'); await expect(body(page)).toContainText('Filters changed. Refresh queue');
});

for (const withdrawal of [false, true]) {
    test((withdrawal ? 'withdrawal' : 'follow-up') + ' privacy follows one selected application and clears on paging', async ({ page }) => {
        const f = await fixture(page, withdrawal);
        await expect(rows(page)).toHaveCount(20);
        const check = n => b(page, 'Check directory privacy for Fictional Queue Applicant ' + n);
        const notice = body(page).getByRole('region', { name: 'Student directory privacy' });
        const id = n => String(n).padStart(26, '0');
        const first = id(withdrawal ? 2000 : 1000), second = id(withdrawal ? 2001 : 999);
        let resume, mismatch = false;
        const held = new Promise(resolve => { resume = resolve; });
        const calls = [];
        await page.route('**/sis/applications/*/directory-privacy/', async route => {
            const application = new URL(route.request().url()).pathname.split('/')[3];
            calls.push(application);
            if (application === first) await held;
            await route.fulfill({ json: {
                application_id: mismatch ? first : application, student_id: id(777), person_id: id(778),
                name: application === first || mismatch ? 'Earlier fictional student' : 'Second fictional student',
                institutional_id: 'S-FICTIONAL', directory_sharing_restricted: false, status: 'restricted',
                as_of: '2026-11-20', timezone: 'UTC',
            } });
        });
        const path = '**/sis/applications/' + first + '/directory-privacy/';
        const start = page.waitForRequest(path);
        await check(1).press('Enter');
        await start;
        await check(2).click();
        await expect(notice).toContainText('Second fictional student');
        await expect(notice).toContainText('FERPA directory restriction recorded');
        const done = page.waitForResponse(path);
        resume();
        await (await done).finished();
        await expect(notice).toContainText('Second fictional student');
        mismatch = true;
        await notice.locator('[data-directory-privacy-refresh]').click();
        await expect(notice.locator('[data-directory-privacy-refresh]')).toBeEnabled();
        await expect(notice).not.toContainText('fictional student');
        await b(page, 'Close privacy notice').press('Enter');
        await expect(check(2)).toBeFocused();
        mismatch = false;
        await check(2).press('Enter');
        await expect(notice).toContainText('Second fictional student');
        await b(page, withdrawal ? 'Next requests' : 'Next').click();
        await expect(rows(page)).toHaveCount(1);
        await expect(notice).toHaveCount(0);
        expect(calls).toEqual([first, second, second, second]);
        expect(f.errors).toEqual([]);
    });
}
