const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id } = require('./support/student-degree-fixture.cjs');
const { workspaceTool } = require('./support/workspace-actions.cjs');
const studio = page => page.locator('dialog.degree-audit-studio');
const notice = page => studio(page).getByRole('region', { name: 'Student directory privacy', exact: true });
const button = (page, name) => studio(page).getByRole('button', { name, exact: true });
async function setup(page) {
    const f = await fixture(page, { assigned: true });
    await expect(notice(page)).toContainText('Alex Example');
    const state = { failure: null, gate: null, requests: 0 };
    await page.route('**/directory-privacy/', async route => {
        state.requests++;
        if (state.gate) await state.gate;
        await route.fulfill({ status: state.failure || 200, json: state.failure ? { error: 'Fictional private upstream failure.' }
            : { student_id: id(1), name: 'Fictional Restricted Student', institutional_id: 'FICT-PRIVATE',
                status: 'restricted', directory_sharing_restricted: false, as_of: '2026-08-10', timezone: 'UTC' },
        headers: { 'Cache-Control': 'private, no-store' } });
    });
    await notice(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect(notice(page)).toContainText('Fictional Restricted Student');
    return { f, state };
}
async function edit(page) {
    await button(page, 'Student exceptions').click(); await button(page, 'Approve an exception').click();
    await button(page, 'MATH.101 · Algebra').click();
    await studio(page).getByLabel('Reason for student exception', { exact: true }).fill('Fictional private degree draft.');
}
async function reopen(page) {
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    await page.getByRole('button', { name: 'Degree requirements', exact: true }).click();
}
async function library(page) {
    await page.route('**/sis/course-groups/page/', route => route.fulfill({ json: { items: [], next_after: null } }));
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    await workspaceTool(page, 'Course group library');
    await expect(studio(page).getByRole('heading', { name: 'Course group library', exact: true })).toBeVisible();
}

test('degree privacy context follows current requirements, exception reviews and uncertain original recovery at narrow enlarged text', async ({ page }) => {
    const { f } = await setup(page); await edit(page);
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    await button(page, 'Review exception').click(); await expect(button(page, 'Approve reviewed exception')).toBeVisible();
    let reject = true;
    await page.route('**/degree-adjustments/commit/', route => reject
        ? route.fulfill({ status: 503, json: { error: 'Fictional uncertain save.' } }) : route.fallback());
    await button(page, 'Approve reviewed exception').click(); await expect(button(page, 'Retry original request')).toBeEnabled();
    await page.keyboard.press('Escape'); await button(page, 'Close builder').click(); await expect(studio(page)).toBeVisible();
    await expect(notice(page)).toContainText('Fictional Restricted Student');
    await page.setViewportSize({ width: 320, height: 950 });
    const retry = button(page, 'Retry original request'), size = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({ page }).include('dialog.degree-audit-studio')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await studio(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await notice(page).scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-degree-privacy-phone.png' });
    reject = false; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    await expect(notice(page)).toContainText('Fictional Restricted Student');
    await button(page, 'Exception history').click(); await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

for (const status of [403, 404, 503]) test(`degree privacy status ${status} grants no disclosure permission and preserves separately authorized academic work`, async ({ page }) => {
    const { f, state } = await setup(page); await edit(page); state.failure = status;
    await notice(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect(notice(page)).not.toContainText('Fictional Restricted Student');
    await expect(notice(page)).not.toContainText('FERPA directory restriction recorded');
    await expect(studio(page).getByLabel('Reason for student exception', { exact: true })).toHaveValue('Fictional private degree draft.');
    await expect(button(page, 'Review exception')).toBeEnabled(); expect(f.errors).toEqual([]);
});

test('expired degree privacy authentication follows the existing sign-in redirect and removes private fields', async ({ page }) => {
    const { state } = await setup(page); await edit(page); state.failure = 401;
    await notice(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect(page).toHaveURL(/\/login\//);
    await expect(studio(page)).toHaveCount(0);
    await expect(page.getByLabel('Reason for student exception', { exact: true })).toHaveCount(0);
});

for (const stage of ['requirements', 'exceptions', 'review', 'commit', 'history']) test(`denied degree ${stage} clears academic details and named privacy context`, async ({ page }) => {
    const { f } = await setup(page);
    let path, action;
    if (stage === 'requirements') {
        await button(page, 'Close builder').click(); path = f.base; action = () => reopen(page);
    } else if (stage === 'exceptions') { path = f.adjustmentBase; action = () => button(page, 'Student exceptions').click(); }
    else if (stage === 'history') {
        await button(page, 'Student exceptions').click(); path = f.adjustmentBase + 'history/'; action = () => button(page, 'Exception history').click();
    } else {
        await edit(page);
        if (stage === 'commit') { await button(page, 'Review exception').click(); await expect(button(page, 'Approve reviewed exception')).toBeVisible(); }
        path = f.adjustmentBase + (stage === 'review' ? 'review/' : 'commit/');
        action = () => button(page, stage === 'review' ? 'Review exception' : 'Approve reviewed exception').click();
    }
    await page.route('**' + path, route => route.fulfill({ status: 403, json: { error: 'Fictional private upstream details.' } }));
    await action(); await expect(studio(page)).toContainText('Private workflow details have been cleared');
    await expect(studio(page)).not.toContainText('Fictional private degree draft.');
    await expect(notice(page)).not.toContainText('Fictional Restricted Student');
    await expect(studio(page).locator('textarea')).toHaveCount(0);
    await expect(studio(page)).not.toContainText('upstream details');
    await page.keyboard.press('Escape'); await expect(studio(page)).toHaveCount(0); expect(f.errors).toEqual([]);
});

for (const failure of [null, 403]) test(`a late degree privacy ${failure || 'success'} cannot restore identity in a catalog workspace`, async ({ page }) => {
    const { f, state } = await setup(page); let release;
    state.gate = new Promise(resolve => { release = resolve; }); state.failure = failure;
    const count = state.requests;
    await notice(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect.poll(() => state.requests).toBe(count + 1);
    await button(page, 'Close builder').click(); await library(page);
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/directory-privacy/'));
    release(); await response; await page.waitForLoadState('networkidle');
    await expect(notice(page)).toHaveCount(0); await expect(studio(page)).not.toContainText('Fictional Restricted Student');
    expect(state.requests).toBe(count + 1); expect(f.errors).toEqual([]);
});

test('a delayed private requirements read cannot reopen a closed student workspace over the catalog', async ({ page }) => {
    const { f } = await setup(page); await button(page, 'Close builder').click();
    let release; const gate = new Promise(resolve => { release = resolve; });
    await page.route('**' + f.base, async route => { await gate; await route.fallback(); });
    await reopen(page); await expect(studio(page)).toContainText('Loading academic requirements');
    await button(page, 'Close builder').click(); await library(page);
    const response = page.waitForResponse(r => new URL(r.url()).pathname === f.base);
    release(); await response; await page.waitForLoadState('networkidle');
    await expect(studio(page).getByRole('heading', { name: 'Course group library', exact: true })).toBeVisible();
    await expect(notice(page)).toHaveCount(0); expect(f.errors).toEqual([]);
});

test('mismatched student requirements cannot acquire a named degree privacy notice', async ({ page }) => {
    const { f } = await setup(page); await button(page, 'Close builder').click();
    await page.route('**' + f.base, route => route.fulfill({ json: { student_id: id(99), selection: null } }));
    await reopen(page); await expect(studio(page)).toContainText('Private workflow details have been cleared');
    await expect(notice(page)).not.toContainText('Fictional Restricted Student'); expect(f.errors).toEqual([]);
});

test('an earlier privacy reply cannot overwrite a newly verified student entry', async ({ page }) => {
    const { f, state } = await setup(page); let release;
    state.gate = new Promise(resolve => { release = resolve; });
    const before = state.requests;
    await notice(page).getByRole('button', { name: 'Refresh privacy status', exact: true }).click();
    await expect.poll(() => state.requests).toBe(before + 1);
    await button(page, 'Close builder').click();
    await page.route('**/directory-privacy/', route => route.fulfill({ json: {
        student_id: id(1), name: 'Current Returned Student', institutional_id: 'CURRENT-1', status: 'none_recorded',
        directory_sharing_restricted: false, as_of: '2026-08-11', timezone: 'UTC',
    } }));
    await reopen(page); await expect(notice(page)).toContainText('Current Returned Student');
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/directory-privacy/'));
    release(); await response; await page.waitForLoadState('networkidle');
    await expect(notice(page)).toContainText('Current Returned Student');
    await expect(notice(page)).toContainText('No current FERPA directory restriction is recorded');
    await expect(notice(page)).not.toContainText('Fictional Restricted Student'); expect(f.errors).toEqual([]);
});
