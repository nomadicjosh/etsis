'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const fixture = require('./helpers/academic-timetable.cjs');
const id = n => String(n).padStart(26, '0');
const gate = () => { let release; const pending = new Promise(resolve => { release = resolve; }); return { pending, release }; };
const academic = page => page.locator('.academic-timetable');
const unavailable = page => academic(page).getByRole('alert').filter({ hasText: 'Your timetable is unavailable for this account.' });
async function start(page, options = {}) {
    const calls = [];
    page.on('request', req => {
        const path = new URL(req.url()).pathname;
        if (!path.startsWith('/portal/api/timetable/')) return;
        const raw = req.postData(); calls.push({ path, data: raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null,
            csrf: req.headers()['x-csrf-token'] });
    });
    const state = await fixture(page, { online: true, ...options, beforeNavigate: async state => {
        state.skipReady = true; await options.beforeNavigate?.(state);
    } });
    return Object.assign(state, { requests: calls, root: academic(page) });
}
async function termSearch(page, value) {
    await page.getByText('Find another term', { exact: true }).click();
    await page.getByLabel('Find a term', { exact: true }).fill(value); await page.getByRole('button', { name: 'Find terms', exact: true }).click();
}

for (const source of ['context', 'view']) test(`timetable recovers its initial ${source} read independently of advising`, async ({ page }) => {
    const state = await start(page, { beforeNavigate: () => page.route(`**/portal/api/timetable/${source}/`, route => route.fulfill({ status: 503,
        json: { error: 'Fictional private upstream trace.' } }), { times: 1 }) });
    const retry = page.getByRole('button', { name: source === 'context' ? 'Retry timetable context' : 'Retry timetable view', exact: true });
    await expect(retry).toBeVisible(); await expect(state.root).not.toContainText('upstream trace');
    await expect(page.getByRole('heading', { name: 'Appointment calendar', exact: true })).toBeVisible();
    await retry.click(); await expect(state.root).toContainText('MATH.101.26FA.A');
    expect(state.requests.filter(call => call.path.endsWith('/context/'))).toHaveLength(source === 'context' ? 2 : 1);
    expect(state.errors).toEqual([]);
});

test('retrying the same timetable period retains the selected day, daily page and overlap review', async ({ page }) => {
    const state = await start(page, { overlaps: true });
    await page.getByRole('button', { name: 'Next meetings', exact: true }).click();
    await page.getByRole('button', { name: 'Review 1 overlap', exact: true }).last().click();
    await page.route('**/portal/api/timetable/view/', route => route.fulfill({ status: 409, json: { error: 'Fictional source comparison.' } }), { times: 1 });
    await page.getByRole('button', { name: 'View timetable', exact: true }).click();
    await page.getByRole('button', { name: 'Retry timetable view', exact: true }).click();
    await expect(state.root).toContainText('Meetings 21–22 of 22');
    await expect(page.getByRole('region', { name: 'Selected meeting overlap details', exact: true })).toBeVisible();
    const reads = state.requests.filter(call => call.path.endsWith('/view/')); expect(reads.at(-1).data).toEqual(reads.at(-2).data); expect(state.errors).toEqual([]);
});

test('term retry keeps the exact submitted query and unsubmitted search edits without clearing class times', async ({ page }) => {
    const state = await start(page);
    await page.route('**/portal/api/timetable/terms/', route => route.fulfill({ status: 503, json: { error: 'Fictional private term evidence.' } }), { times: 1 });
    await termSearch(page, '27'); await page.getByLabel('Find a term', { exact: true }).fill('unsubmitted');
    await page.getByRole('button', { name: 'Retry term search', exact: true }).click();
    await expect(page.getByLabel('Find a term', { exact: true })).toHaveValue('unsubmitted'); await expect(state.root).toContainText('MATH.101.26FA.A');
    const reads = state.requests.filter(call => call.path.endsWith('/terms/')); expect(reads[1].data).toEqual(reads[0].data); expect(state.errors).toEqual([]);
});

for (const source of ['context', 'view', 'terms', 'join', 'export']) for (const status of [403, 404]) test(`timetable ${source} ${status} clears its private view`, async ({ page }) => {
    const routePattern = `**/portal/api/timetable/${source}/`;
    const state = await start(page, source === 'context' ? { beforeNavigate: () => page.route(routePattern, route => route.fulfill({ status, json: {} })) } : {});
    if (source !== 'context') {
        await expect(state.root).toContainText('MATH.101.26FA.A');
        await page.route(routePattern, route => route.fulfill({ status, json: { error: 'Fictional private refusal.' } }));
        if (source === 'view') await page.getByRole('button', { name: 'View timetable', exact: true }).click();
        if (source === 'terms') await termSearch(page, '27');
        if (source === 'join') await page.getByRole('button', { name: 'Online meeting', exact: true }).click();
        if (source === 'export') await page.getByRole('button', { name: 'Download class calendar (.ics)', exact: true }).click();
    }
    await expect(unavailable(page)).toBeFocused(); await expect(state.root).not.toContainText('MATH.101');
    await expect(page.getByLabel('Academic term', { exact: true })).toHaveCount(0); expect(state.errors).toEqual([]);
});

for (const bad of ['term', 'duplicate', 'totals', 'day', 'timezone']) test(`timetable rejects a malformed ${bad} source before displaying partial class facts`, async ({ page }) => {
    const state = await start(page);
    await expect(state.root).toContainText('MATH.101.26FA.A');
    await page.route('**/portal/api/timetable/view/', async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')), result = state.makeView(data);
        if (bad === 'term') result.term = { ...result.term, id: id(90) };
        if (bad === 'duplicate') result.items.push(result.items[0]);
        if (bad === 'totals') result.totals.published++;
        if (bad === 'day') result.days[0].items[0].id = id(90);
        if (bad === 'timezone') result.timezone = 'Fictional/Invalid';
        return route.fulfill({ json: result });
    });
    await page.getByRole('button', { name: 'View timetable', exact: true }).click(); await expect(unavailable(page)).toBeVisible();
    await expect(state.root).not.toContainText('MATH.101');
});

test('a superseded period refusal cannot clear a newer successful period', async ({ page }) => {
    const state = await start(page), wait = gate();
    await page.route('**/portal/api/timetable/view/', async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (data.date !== '2026-08-17') return route.fallback();
        await wait.pending; return route.fulfill({ status: 403, json: {} });
    });
    await page.getByRole('button', { name: 'Next', exact: true }).click();
    await page.getByLabel('Calendar date', { exact: true }).fill('2026-08-24'); await page.getByRole('button', { name: 'View timetable', exact: true }).click();
    await expect(state.root.getByRole('heading', { level: 2 })).toContainText('Aug 24'); wait.release(); await page.waitForTimeout(60);
    await expect(state.root.getByRole('heading', { level: 2 })).toContainText('Aug 24'); await expect(unavailable(page)).toHaveCount(0); expect(state.errors).toEqual([]);
});

test('a superseded term refusal cannot replace the current search or its selected class view', async ({ page }) => {
    const state = await start(page), wait = gate();
    await page.route('**/portal/api/timetable/terms/', async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (data.search !== 'old') return route.fallback(); await wait.pending; return route.fulfill({ status: 403, json: {} });
    });
    await termSearch(page, 'old'); await page.getByLabel('Find a term', { exact: true }).fill('27'); await page.getByRole('button', { name: 'Find terms', exact: true }).click();
    await expect(page.getByLabel('Academic term', { exact: true }).locator('option')).toHaveCount(2); wait.release(); await page.waitForTimeout(60);
    await expect(state.root).toContainText('MATH.101.26FA.A'); await expect(unavailable(page)).toHaveCount(0); expect(state.errors).toEqual([]);
});

test('joining options recover locally and an old same-term joining reply cannot create a link in a redrawn view', async ({ page }) => {
    const state = await start(page);
    await page.route('**/portal/api/timetable/join/', route => route.fulfill({ status: 409, json: { error: 'Fictional private provider trace.' } }), { times: 1 });
    await page.getByRole('button', { name: 'Online meeting', exact: true }).click(); await expect(state.root).toContainText('Joining options could not be read.');
    const wait = gate();
    await page.route('**/portal/api/timetable/join/', async route => { await wait.pending; return route.fulfill({ json: { state: 'available', join_url: 'https://meet.google.com/abc-defg-hij' } }); });
    await page.getByRole('button', { name: 'Online meeting', exact: true }).click();
    await page.getByRole('button', { name: 'Next meetings', exact: true }).click(); wait.release(); await page.waitForTimeout(60);
    await expect(state.root.locator('a[href^="https://meet.google.com"]')).toHaveCount(0); expect(state.errors).toEqual([]);
});

test('an obsolete calendar preparation cannot prevent a new export from the redrawn view', async ({ page }) => {
    const state = await start(page); state.exportMode = 'delay';
    await page.getByRole('button', { name: 'Download class calendar (.ics)', exact: true }).click(); await expect.poll(() => state.exportArrive).toBe(true);
    await page.getByRole('button', { name: 'Next meetings', exact: true }).click();
    state.exportMode = 'success'; await expect(page.getByRole('button', { name: 'Download class calendar (.ics)', exact: true })).toBeEnabled();
    const download = page.waitForEvent('download'); await page.getByRole('button', { name: 'Download class calendar (.ics)', exact: true }).click(); await download;
    state.exportRelease(); await expect(state.root).toContainText('Calendar download started.'); expect(state.errors).toEqual([]);
});

for (const mode of ['pagehide', 'hidden', 'detached']) test(`timetable ${mode} suppresses pending private replies and retained joining controls`, async ({ page }) => {
    const state = await start(page), wait = gate();
    await page.route('**/portal/api/timetable/join/', async route => { await wait.pending; return route.fulfill({ json: { state: 'available', join_url: 'https://meet.google.com/abc-defg-hij' } }); });
    const control = page.getByRole('button', { name: 'Online meeting', exact: true }); await control.click();
    await control.evaluate((button, mode) => {
        window.retiredTimetable = button.parentElement; const root = button.closest('.academic-timetable');
        if (mode === 'pagehide') dispatchEvent(new Event('pagehide')); else if (mode === 'hidden') root.hidden = true; else root.remove();
    }, mode);
    wait.release(); await page.waitForTimeout(60); await page.evaluate(() => { document.body.append(window.retiredTimetable); window.retiredTimetable.querySelector('button').click(); });
    await page.waitForTimeout(60); await page.evaluate(() => window.retiredTimetable.remove());
    expect(state.requests.filter(call => call.path.endsWith('/join/'))).toHaveLength(1); await expect(page.locator('a[href^="https://meet.google.com"]')).toHaveCount(0); expect(state.errors).toEqual([]);
});

for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) test(`timetable recovery ${theme} supports keyboard retries, doubled text and 320px reflow`, async ({ page }) => {
    const state = await start(page, { theme, beforeNavigate: () => page.route('**/portal/api/timetable/view/', route => route.fulfill({ status: 503, json: {} }), { times: 1 }) });
    await page.setViewportSize({ width: 320, height: 950 });
    const original = await page.locator('html').evaluate(element => parseFloat(getComputedStyle(element).fontSize));
    await page.locator('html').evaluate((element, value) => element.style.setProperty('font-size', value + 'px', 'important'), original * 2);
    await expect.poll(() => page.locator('html').evaluate(element => parseFloat(getComputedStyle(element).fontSize))).toBe(original * 2);
    const retry = page.getByRole('button', { name: 'Retry timetable view', exact: true }); await retry.focus(); await page.keyboard.press('Enter');
    await expect(state.root).toContainText('MATH.101.26FA.A');
    expect((await new AxeBuilder({ page }).include('.academic-timetable').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(state.errors).toEqual([]);
    if (theme === 'campus-quad') { await state.root.getByRole('heading', { level: 2 }).scrollIntoViewIfNeeded(); await page.screenshot({ path: 'test-results/timetable-recovery-quad-320-double.png' }); }
});

test('term paging retries its exact cursor while retaining the selected period and unsubmitted search', async ({ page }) => {
    const state = await start(page), reads = []; let failed = false;
    await page.route('**/portal/api/timetable/terms/', async route => {
        const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')); reads.push(data);
        if (data.after && !failed) { failed = true; return route.fulfill({ status: 409, json: {} }); }
        return route.fulfill({ json: { items: [{ ...state.other, id: data.after ? id(3) : id(2) }], next_after: data.after ? null : id(2) } });
    });
    await termSearch(page, '27'); await page.getByRole('button', { name: 'More terms', exact: true }).click();
    await page.getByLabel('Find a term', { exact: true }).fill('unsubmitted'); await page.getByRole('button', { name: 'Retry term search', exact: true }).click();
    await expect(page.getByLabel('Academic term', { exact: true })).toHaveValue(state.term.id);
    await expect(page.getByLabel('Find a term', { exact: true })).toHaveValue('unsubmitted'); await expect(state.root).toContainText('MATH.101.26FA.A');
    expect(reads[1]).toEqual(reads[2]); await page.getByRole('button', { name: 'Previous terms', exact: true }).click(); expect(state.errors).toEqual([]);
});

test('term paging refuses a repeated cursor before showing partial choices', async ({ page }) => {
    const state = await start(page);
    await page.route('**/portal/api/timetable/terms/', route => route.fulfill({ json: { items: [state.other], next_after: id(2) } }));
    await termSearch(page, '27'); await page.getByRole('button', { name: 'More terms', exact: true }).click();
    await expect(unavailable(page)).toBeVisible(); await expect(page.getByLabel('Academic term', { exact: true })).toHaveCount(0);
});

test('term search bounds manual pages and permits a new search without losing the loaded timetable', async ({ page }) => {
    const state = await start(page); let reads = 0;
    await page.route('**/portal/api/timetable/terms/', route => { reads++;
        return route.fulfill({ json: { items: [{ ...state.other, id: id(100 + reads), code: 'Fictional term ' + reads }], next_after: id(100 + reads) } });
    });
    await termSearch(page, 'all');
    for (let n = 0; n < 49; n++) { await page.getByRole('button', { name: 'More terms', exact: true }).click(); await expect.poll(() => reads).toBe(n + 2); }
    await page.getByRole('button', { name: 'More terms', exact: true }).click(); await expect(state.root).toContainText('term page limit was reached'); expect(reads).toBe(50);
    await page.getByLabel('Find a term', { exact: true }).fill('narrow'); await page.getByRole('button', { name: 'Find terms', exact: true }).click();
    await expect.poll(() => reads).toBe(51); await expect(page.getByLabel('Academic term', { exact: true })).toHaveValue(state.term.id);
    await expect(state.root).toContainText('MATH.101.26FA.A');
});

for (const fault of ['missing continuation', 'incorrect flag', 'shifted boundary', 'missing time zone']) {
    test(`timetable clears an overnight class and its download on ${fault}`, async ({ page }) => {
        const state = await start(page);
        await expect(state.root).toContainText('MATH.101');
        const view = state.makeView({ term_id: state.term.id });
        const [first, second] = view.days;
        view.items[0].ends_at = '2026-08-11T00:30:00-07:00';
        first.items[0].continues_after = true;
        second.items.push({ id: view.items[0].id, overlap_count: 0, continues_before: true, continues_after: false });
        second.counts.published = 1;
        await page.route('**/portal/api/timetable/view/', route => route.fulfill({ json: view }));
        const refresh = page.getByRole('button', { name: 'View timetable', exact: true });
        await refresh.click();
        await expect(state.root).toContainText('Continues into the next day');
        await state.root.locator('.academic-timetable-day').nth(1).click();
        await expect(state.root).toContainText('Continues from an earlier day');
        if (fault === 'missing continuation') {
            second.items = [];
            second.counts.published = 0;
        } else if (fault === 'incorrect flag') second.items[0].continues_before = false;
        else if (fault === 'shifted boundary') first.ends_at = second.starts_at = '2026-08-11T00:10:00-07:00';
        else view.items[0].starts_at = '2026-08-10T10:00:00';
        await refresh.click();
        await expect(unavailable(page)).toBeFocused();
        await expect(state.root).not.toContainText('MATH.101');
        await expect(state.root.getByRole('button', { name: 'Download class calendar (.ics)' })).toHaveCount(0);
        expect(state.errors).toEqual([]);
    });
}
