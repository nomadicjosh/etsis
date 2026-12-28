'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id } = require('./support/transcript-worklist-fixture.cjs');
const b = (p, name) => p.getByRole('button', { name, exact: true });
const rows = p => p.locator('#directory-results tbody tr');
const calls = f => f.state.calls.filter(c => c.path === '/sis/transcript-worklist/');
const submit = p => p.locator('#directory-search-form').evaluate(form => form.requestSubmit());
const queue = (count = 22, start = 100) => Array.from({ length: count }, (_, n) => ({ id: id(start - n),
    student_id: id(200), status: 'pending', delivery: 'pickup', requested_at: '2026-11-25T12:00:00Z', version: 0 }));

test('continuation failure preserves accepted rows and exact filters despite an unsubmitted search draft', async ({ page }) => {
    const f = await fixture(page, { queueRows: queue() });
    await expect(rows(page)).toHaveCount(20);
    f.state.faults.page = 503;
    await b(page, 'Next transcript page').click();
    await expect(b(page, 'Retry transcript page')).toBeVisible();
    await expect(rows(page)).toHaveCount(20);
    await page.locator('#directory-search').fill('unsubmitted search');
    delete f.state.faults.page;
    await b(page, 'Retry transcript page').click();
    await expect(rows(page)).toHaveCount(2);
    expect(calls(f).slice(-2).map(c => c.query)).toEqual([
        { scope: 'all', status: 'active', held: 'all', search: '', after: id(81) },
        { scope: 'all', status: 'active', held: 'all', search: '', after: id(81) },
    ]);
    await b(page, 'Previous transcript page').click(); await expect(rows(page)).toHaveCount(20);
    await expect(page.locator('#directory-search')).toHaveValue('unsubmitted search');
    expect(calls(f).at(-1).query.after).toBe(''); expect(f.posts).toEqual([]);
});

test('closing a request rereads the accepted page, restores row focus and explains moved work', async ({ page }) => {
    const f = await fixture(page); await f.open();
    await b(page, 'Close record').click();
    await expect(page.locator('[data-transcript-request="' + id(100) + '"]')).toBeFocused();
    await f.open(); f.state.status = 'cancelled';
    await b(page, 'Close record').click();
    await expect(page.locator('#directory-results')).toContainText('The selected request is no longer on this page');
    await expect(rows(page)).toHaveCount(1);
    expect(calls(f).at(-1).query).toEqual({ scope: 'all', status: 'active', held: 'all', search: '', after: '' });
    expect(f.posts).toEqual([]);
});

for (const status of [403, 404]) test(`transcript ${status} clears private rows, filters and retired actions`, async ({ page }) => {
    const f = await fixture(page);
    await page.evaluate(() => { window.retiredTranscript = document.querySelector('[data-transcript-request]'); });
    await page.locator('#directory-search').fill('private draft'); f.state.faults.page = status;
    await b(page, 'Refresh transcript page').click();
    await expect(page.locator('#directory-results')).toContainText('Private transcript results and filters have been cleared');
    await expect(rows(page)).toHaveCount(0); await expect(page.locator('#directory-tools')).toBeEmpty();
    await expect(page.locator('#directory-search')).toHaveValue('');
    await page.evaluate(() => { document.body.append(window.retiredTranscript); window.retiredTranscript.click(); });
    await expect(page.locator('#record-drawer')).toBeHidden(); expect(f.posts).toEqual([]);
});

for (const [name, alter] of [
    ['empty row', r => ({ ...r, items: [null] })],
    ['duplicate rows', r => ({ ...r, items: [r.items[0], r.items[0]] })],
    ['ascending rows', r => ({ ...r, items: [...r.items].reverse() })],
    ['invalid student', r => ({ ...r, items: [{ ...r.items[0], student_id: 'wrong' }] })],
    ['invalid version', r => ({ ...r, items: [{ ...r.items[0], version: null }] })],
    ['changed status scope', r => ({ ...r, items: [{ ...r.items[0], status: 'cancelled' }] })],
    ['an empty page for another assignment scope', r => ({ ...r, scope: 'mine', items: [], next_after: null })],
    ['an empty page for another search', r => ({ ...r, search: 'older search', items: [], next_after: null })],
    ['an empty page for another position', r => ({ ...r, after: id(80), items: [], next_after: null })],
    ['unbound cursor', r => ({ ...r, next_after: id(1) })],
    ['oversized page', r => ({ ...r, items: queue(21).map(row => ({ ...row, assignee_name: 'Private colleague' })) })],
]) test(`transcript worklist rejects ${name} before rendering partial results`, async ({ page }) => {
    const f = await fixture(page); f.state.alter.page = alter;
    await b(page, 'Refresh transcript page').click();
    await expect(page.locator('#directory-results')).toContainText('Private transcript results and filters have been cleared');
    await expect(rows(page)).toHaveCount(0); expect(f.errors).toEqual([]);
});

test('new search supersedes an older denial and navigation retires pending private replies', async ({ page }) => {
    const f = await fixture(page); let arrive, release;
    let received = new Promise(resolve => { arrive = resolve; });
    let gate = new Promise(resolve => { release = resolve; });
    await page.route('**/sis/transcript-worklist/?**', async route => {
        if (new URL(route.request().url()).searchParams.get('search') !== 'old') return route.fallback();
        arrive(); await gate; await route.fulfill({ status: 403, json: { error: 'Private diagnostic' } });
    });
    await page.locator('#directory-search').fill('old'); await submit(page); await received;
    await page.locator('#directory-search').fill('new'); await submit(page);
    await expect(rows(page)).toHaveCount(2); release();
    await expect(page.locator('#directory-results')).not.toContainText('Private transcript results and filters have been cleared');
    await page.unroute('**/sis/transcript-worklist/?**');
    received = new Promise(resolve => { arrive = resolve; }); gate = new Promise(resolve => { release = resolve; });
    await page.route('**/sis/transcript-worklist/?**', async route => { arrive(); await gate;
        await route.fulfill({ json: { scope: 'all', status: 'active', search: 'new', after: null,
            items: [{ ...queue(1)[0], assignee_name: 'Late private colleague' }], next_after: null } }); });
    await b(page, 'Refresh transcript page').click(); await received;
    await page.locator('[data-workspace="overview"].workspace-nav-link').click(); release();
    await expect(page.locator('#directory-results')).toBeEmpty(); expect(f.errors).toEqual([]);
});

test('pending transcript reads freeze row actions and retire controls from an older page', async ({ page }) => {
    const f = await fixture(page);
    await page.evaluate(() => { window.oldTranscriptRow = document.querySelector('[data-transcript-request]'); });
    let arrive, release;
    const received = new Promise(resolve => { arrive = resolve; });
    const gate = new Promise(resolve => { release = resolve; });
    await page.route('**/sis/transcript-worklist/?**', async route => { arrive(); await gate; return route.fallback(); });
    await b(page, 'Refresh transcript page').click(); await received;
    await expect(page.locator('[data-transcript-request]').first()).toBeDisabled();
    await page.locator('[data-transcript-request]').first().dispatchEvent('click');
    await page.evaluate(() => { document.body.append(window.oldTranscriptRow); window.oldTranscriptRow.click(); });
    await expect(page.locator('#record-drawer')).toBeHidden();
    release(); await expect(page.locator('#directory-results [data-transcript-request]').first()).toBeEnabled();
    await page.evaluate(() => window.oldTranscriptRow.click());
    await expect(page.locator('#record-drawer')).toBeHidden(); expect(f.posts).toEqual([]);
});

test('assignee labels render literally and control-character searches retain the accepted page', async ({ page }) => {
    const f = await fixture(page);
    f.state.alter.page = r => ({ ...r, items: r.items.map(row => ({ ...row, assignee_name: '<img src=x onerror=alert(1)>' })) });
    await b(page, 'Refresh transcript page').click();
    await expect(page.locator('#directory-results')).toContainText('<img src=x onerror=alert(1)>');
    await expect(page.locator('#directory-results img')).toHaveCount(0);
    const before = calls(f).length;
    await page.locator('#directory-search').evaluate(el => { el.value = 'private\u0001query'; }); await submit(page);
    await expect(page.locator('#directory-search')).toHaveAttribute('aria-invalid', 'true');
    await expect(rows(page)).toHaveCount(2); expect(calls(f)).toHaveLength(before); expect(f.errors).toEqual([]);
});

test('keyboard recovery and search errors reflow at 320px with doubled text', async ({ page }) => {
    const f = await fixture(page);
    await page.locator('#directory-search').evaluate(el => { el.value = 'a'.repeat(81); }); await submit(page);
    await expect(page.locator('#directory-search')).toHaveAttribute('aria-invalid', 'true');
    expect(calls(f)).toHaveLength(1);
    await page.locator('#directory-search').fill('pickup'); f.state.faults.page = 503; await submit(page);
    await expect(b(page, 'Retry transcript page')).toBeVisible();
    delete f.state.faults.page; await b(page, 'Retry transcript page').focus(); await page.keyboard.press('Enter');
    await expect(rows(page)).toHaveCount(2);
    await page.setViewportSize({ width: 320, height: 812 });
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.locator('#workspace-main').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await page.locator('#directory-results').scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-transcript-directory-phone.png' }); expect(f.errors).toEqual([]);
});

test('fifty-page browsing stays bounded and current discovery is explicit', async ({ page }) => {
    test.setTimeout(120000);
    const f = await fixture(page, { queueRows: queue(1001, 2000), name: 'Fictional Colleague' });
    for (let n = 1; n < 50; n++) {
        await b(page, 'Next transcript page').click();
        await expect(page.locator('#record-count')).toHaveText(`20 requests · Page ${n + 1}`);
    }
    await expect(b(page, 'Next transcript page')).toHaveCount(0);
    await expect(page.locator('#directory-results')).toContainText('Fifty pages reached');
    await b(page, 'Find current transcript requests').click();
    await expect(page.locator('#record-count')).toHaveText('20 requests · Page 1');
    expect(calls(f)).toHaveLength(51); expect(f.posts).toEqual([]);
});
