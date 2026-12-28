'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, actor, actorPerson } = require('./support/transcript-worklist-fixture.cjs');
test('failed transcript discovery offers a local read-only retry with the submitted search', async ({ page }) => {
    const f = await fixture(page);
    f.state.faults.page = 503;
    await page.locator('#directory-search').fill('pickup');
    await page.locator('#directory-search-form').evaluate(form => form.requestSubmit());
    await expect(page.getByRole('button', { name: 'Retry transcript page', exact: true })).toBeVisible();
    await expect(page.locator('#workspace-alert')).toBeHidden();
    await page.locator('#directory-search').fill('unsubmitted draft');
    delete f.state.faults.page;
    await page.getByRole('button', { name: 'Retry transcript page', exact: true }).click();
    await expect(page.locator('#directory-results')).toContainText('Pickup');
    expect(f.state.calls.filter(c => c.path === '/sis/transcript-worklist/').at(-1).query.search).toBe('pickup');
    await expect(page.locator('#directory-search')).toHaveValue('unsubmitted draft');
});
test('the existing transcript directory filters assigned work and saves an explicit claim and clear', async ({ page }) => {
    const f = await fixture(page); await f.open();
    await page.getByRole('button', { name: 'Assign to me', exact: true }).click(); expect(f.posts).toHaveLength(0);
    await f.save(); await expect(page.getByText('Transcript assignment saved.', { exact: true })).toBeVisible();
    expect(f.posts[0]).toEqual({ version: 0, request_version: 0, assignee_id: actor, assignee_person_id: actorPerson });
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await page.getByLabel('Assigned work', { exact: true }).selectOption('mine');
    await expect(page.locator('#directory-results')).toContainText('Fictional Operator');
    expect(f.queries.at(-1).scope).toBe('mine');
    await f.open(); await page.getByRole('button', { name: 'Clear assignment', exact: true }).click();
    await f.save(); await expect(page.getByText('Transcript assignment saved.', { exact: true })).toBeVisible();
    expect(f.get()).toEqual({ version: 2, assignee: null, pin: null });
    expect(f.errors).toEqual([]);
});

test('colleague search pages before explicit assignment and keeps a canonical person pin', async ({ page }) => {
    const f = await fixture(page); await f.open();
    await page.getByLabel('Search eligible colleagues', { exact: true }).fill('Registrar');
    await page.getByRole('button', { name: 'Search colleagues', exact: true }).click();
    await page.getByRole('button', { name: 'More colleagues', exact: true }).click();
    await page.getByRole('button', { name: 'Fictional Registrar 25 · STAFF-25', exact: true }).click();
    expect(f.posts).toHaveLength(0); await f.save();
    await expect(page.getByText('Transcript assignment saved.', { exact: true })).toBeVisible();
    expect(f.get().assignee).toBe(id(324)); expect(f.get().pin).toBe(id(424)); expect(f.errors).toEqual([]);
});

test('stale assignment saves retain the selected colleague until a deliberate context reload', async ({ page }) => {
    const f = await fixture(page); await f.open();
    await page.getByRole('button', { name: 'Assign to me', exact: true }).click(); f.conflict(); await f.save();
    await expect(page.getByText('The request or assignment changed. Reload the assignment before saving; your selection is retained.', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Reload assignment', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Current assignment: Fictional Colleague');
    await expect(page.getByText('You', { exact: true })).toBeVisible();
    await f.save(); await expect(page.getByText('Transcript assignment saved.', { exact: true })).toBeVisible();
    expect(f.posts[1].version).toBe(1); expect(f.get().assignee).toBe(actor); expect(f.errors).toEqual([]);
});

test('late colleague searches cannot restore private choices after returning from the request', async ({ page }) => {
    const f = await fixture(page); await f.open(); let arrive, release;
    const requested = new Promise(resolve => { arrive = resolve; }), gate = new Promise(resolve => { release = resolve; });
    await page.route('**/sis/transcript-worklist/assignees/**', async route => {
        arrive(); await gate; await route.fulfill({ json: { items: [{ id: id(300), person_id: id(400),
            given_name: 'Late private', family_name: 'Colleague', institutional_id: 'PRIVATE' }], next_after: null } });
    });
    await page.getByLabel('Search eligible colleagues', { exact: true }).fill('Registrar');
    await page.getByRole('button', { name: 'Search colleagues', exact: true }).click(); await requested;
    await page.getByRole('button', { name: 'Close record', exact: true }).click(); release();
    await page.waitForTimeout(50); await expect(page.locator('body')).not.toContainText('Late private Colleague');
    expect(f.posts).toHaveLength(0); expect(f.errors).toEqual([]);
});

test('an empty colleague page for a different cursor clears the private assignment', async ({ page }) => {
    const f = await fixture(page);
    await f.open();
    await page.route('**/sis/transcript-worklist/assignees/**', route => {
        const query = new URL(route.request().url()).searchParams;
        if (!query.get('after')) return route.fallback();
        return route.fulfill({ json: {
            actor_id: actor, actor_person_id: actorPerson, search: query.get('search'), after: null,
            items: [], next_after: null, search_required: false,
        } });
    });
    await page.getByLabel('Search eligible colleagues', { exact: true }).fill('Registrar');
    await page.getByRole('button', { name: 'Search colleagues', exact: true }).click();
    await page.getByRole('button', { name: 'More colleagues', exact: true }).click();
    await expect(page.getByLabel('Search eligible colleagues', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Save assignment', exact: true })).toHaveCount(0);
    expect(f.posts).toHaveLength(0);
});

test('assignment keyboard controls reflow at 320px with enlarged text and clear on access denial', async ({ page }) => {
    const f = await fixture(page); await f.open();
    await page.getByRole('button', { name: 'Assign to me', exact: true }).press('Enter');
    await page.setViewportSize({ width: 320, height: 812 });
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.locator('#record-drawer').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await page.getByRole('button', { name: 'Save assignment', exact: true }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-transcript-worklist-phone.png' });
    f.deny(); await f.save(); await expect(page.getByLabel('Search eligible colleagues', { exact: true })).toHaveCount(0);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

test('held open requests show their hold category and the on-hold filter keeps only them', async ({ page }) => {
    const f = await fixture(page, { queueRows: [
        { id: id(100), student_id: id(200), status: 'pending', delivery: 'pickup', requested_at: '2026-11-25T12:00:00Z',
            version: 0, on_hold: ['hold', 'balance'] },
        { id: id(99), student_id: id(201), status: 'ready', delivery: 'electronic', requested_at: '2026-11-24T12:00:00Z',
            version: 1, on_hold: [] },
    ] });
    const results = page.locator('#directory-results');
    await expect(results).toContainText('On hold: student hold');
    await expect(results).toContainText('On hold: balance due');
    const filter = page.getByLabel('Transcript holds', { exact: true });
    await filter.focus();
    await filter.selectOption('held_only');
    await expect(results).toContainText('On hold only');
    await expect(results.locator('[data-transcript-request]')).toHaveCount(1);
    expect(f.queries.at(-1).held).toBe('held');
    await page.setViewportSize({ width: 375, height: 812 });
    const scan = await new AxeBuilder({ page }).include('#directory-results')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    await filter.selectOption('held_all');
    await expect(results.locator('[data-transcript-request]')).toHaveCount(2);
    expect(f.queries.at(-1).held).toBe('all');
    expect(f.errors).toEqual([]);
});
