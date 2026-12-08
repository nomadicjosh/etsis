'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, id, actor, actorPerson } = require('./support/transcript-worklist-fixture.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const selected = page => body(page).getByRole('group', { name: 'Assignment to save', exact: true }).locator(':scope > p[role="status"]');
const gate = () => { let release; const promise = new Promise(resolve => { release = resolve; }); return { promise, release }; };
const count = (s, stage) => s.calls.filter(c => c.stage === stage).length;
async function setup(page, kind) {
    const f = await fixture(page, kind === 'clear' ? { version: 1, assignee: actor, pin: actorPerson, name: 'Fictional Operator' } : {}); await f.open();
    if (kind === 'delegate') {
        await body(page).getByLabel('Search eligible colleagues', { exact: true }).fill('Registrar'); await button(page, 'Search colleagues').click(); await button(page, 'More colleagues').click(); await button(page, 'Fictional Registrar 25 · STAFF-25').click();
    } else await button(page, kind === 'claim' ? 'Assign to me' : 'Clear assignment').click();
    return f;
}
for (const kind of ['claim', 'delegate', 'clear']) {
    for (const accepted of [false, true]) test(`${kind} requires a current read after an ${accepted ? 'accepted save with lost reply' : 'unknown save'} and preserves its proposed colleague through failed reload`, async ({ page }) => {
        const f = await setup(page, kind), s = f.state, proposed = await selected(page).innerText();
        if (accepted) s.loseSave = true; else s.faults.save = 503;
        await f.save(); await expect(body(page)).toContainText('The save result is uncertain'); await expect(button(page, 'Save assignment')).toBeDisabled();
        await expect(body(page).getByLabel('Search eligible colleagues', { exact: true })).toBeDisabled(); await expect(button(page, 'Assign to me')).toBeDisabled(); await expect(button(page, 'Clear assignment')).toBeDisabled();
        const writes = count(s, 'save'); await button(page, 'Save assignment').dispatchEvent('click'); expect(count(s, 'save')).toBe(writes);
        s.faults.current = 503; await button(page, 'Reload assignment').click(); await expect(button(page, 'Reload assignment')).toBeEnabled(); await expect(selected(page)).toHaveText(proposed); await expect(button(page, 'Save assignment')).toBeDisabled();
        const before = s.version; s.faults = {}; await button(page, 'Reload assignment').focus(); await page.keyboard.press('Enter'); await expect(button(page, 'Save assignment')).toBeEnabled(); await expect(selected(page)).toHaveText(proposed);
        expect(count(s, 'save')).toBe(writes); await f.save(); await expect(body(page)).toContainText('Transcript assignment saved.');
        expect(s.version).toBe(before + (accepted ? 0 : 1)); expect(f.errors).toEqual([]);
    });
    test(`${kind} cannot reuse a definitely refused revision before a fresh read`, async ({ page }) => {
        const f = await setup(page, kind), s = f.state, proposed = await selected(page).innerText(); f.conflict(); await f.save();
        await expect(body(page)).toContainText('The request or assignment changed'); await expect(button(page, 'Save assignment')).toBeDisabled();
        s.faults.current = 503; await button(page, 'Reload assignment').click(); await expect(button(page, 'Reload assignment')).toBeEnabled(); await expect(selected(page)).toHaveText(proposed); await expect(button(page, 'Save assignment')).toBeDisabled();
        s.faults = {}; await button(page, 'Reload assignment').click(); await expect(body(page)).toContainText('Current assignment: Fictional Colleague'); await expect(selected(page)).toHaveText(proposed);
        await f.save(); await expect(body(page)).toContainText('Transcript assignment saved.'); expect(f.posts[1].version).toBe(f.posts[0].version + 1); expect(f.errors).toEqual([]);
    });
}
for (const status of [401, 403, 404]) test(`initial assignment denial ${status} clears the whole private request`, async ({ page }) => {
    const f = await fixture(page, { faults: { current: status } }); await f.open(false);
    if (status === 401) await expect(page).toHaveURL(/\/login\/$/); else {
        await expect(body(page)).toContainText('Transcript assignment access changed'); await expect(body(page).getByRole('alert')).toBeFocused();
    }
    await expect(page.locator('body')).not.toContainText('Fictional private office diagnostic'); await expect(body(page).getByRole('textbox')).toHaveCount(0); expect(f.errors).toEqual([]);
});
for (const [stage, status] of [['save', 403], ['save', 404], ['search', 403]]) test(`assignment ${stage} denial ${status} clears named student context and choices`, async ({ page }) => {
    const f = await setup(page, 'claim'); f.state.faults[stage] = status;
    if (stage === 'save') await f.save(); else { await body(page).getByLabel('Search eligible colleagues', { exact: true }).fill('Registrar'); await button(page, 'Search colleagues').click(); }
    await expect(body(page)).toContainText('Transcript assignment access changed'); await expect(body(page).getByRole('textbox')).toHaveCount(0); await expect(body(page).getByRole('alert')).toBeFocused();
    await expect(body(page)).not.toContainText('Fictional private office diagnostic'); expect(f.errors).toEqual([]);
});
for (const [index, alter] of [r => ({ ...r, request_id: id(999) }), r => ({ ...r, actor_person_id: id(999) }), r => ({ ...r, assignee_id: id(999), assignee_person_id: null })].entries()) test(`mismatched assignment context ${index} clears the selected draft`, async ({ page }) => {
    const f = await setup(page, 'delegate'); f.state.alter.current = alter; await button(page, 'Reload assignment').click();
    await expect(body(page)).toContainText('Transcript assignment access changed'); await expect(selected(page)).toHaveCount(0); expect(f.errors).toEqual([]);
});
for (const stage of ['current', 'search', 'save']) test(`late assignment ${stage} cannot restore a closed request or refresh its queue`, async ({ page }) => {
    const g = gate(), f = stage === 'current' ? await fixture(page, { gates: { current: g.promise } }) : await setup(page, 'claim');
    if (stage === 'current') await f.open(false);
    else { f.state.gates[stage] = g.promise; if (stage === 'save') await f.save(); else { await body(page).getByLabel('Search eligible colleagues', { exact: true }).fill('Registrar'); await button(page, 'Search colleagues').click(); } }
    await expect.poll(() => count(f.state, stage)).toBeGreaterThan(0); const queue = f.queries.length;
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect.poll(() => f.queries.length).toBe(queue + 1);
    const response = page.waitForResponse(r => stage === 'search' ? r.url().includes('/assignees/') : r.url().endsWith('/assignment/'));
    g.release(); await response; await page.waitForLoadState('networkidle'); await expect(page.locator('#record-drawer')).not.toBeVisible(); await expect(body(page).getByRole('textbox')).toHaveCount(0);
    expect(f.queries.length).toBe(queue + 1); expect(f.errors).toEqual([]);
});
for (const deny of [false, true]) test(`an older colleague ${deny ? 'denial' : 'result'} cannot replace a newer successful search`, async ({ page }) => {
    const f = await setup(page, 'claim'), g = gate(); let first = true;
    await page.route('**/sis/transcript-worklist/assignees/**', async route => {
        if (!first) return route.fallback(); first = false; await g.promise;
        return route.fulfill(deny ? { status: 403, json: { error: 'Fictional stale private denial.' } } : { json: { items: [{ id: id(999), person_id: id(998), given_name: 'Late private', family_name: 'Colleague', institutional_id: 'PRIVATE' }], next_after: null } });
    });
    const search = body(page).getByLabel('Search eligible colleagues', { exact: true }); await search.fill('Earlier'); await button(page, 'Search colleagues').click();
    await search.fill('Registrar'); await button(page, 'Search colleagues').click(); await expect(button(page, 'Fictional Registrar 1 · STAFF-1')).toBeVisible();
    const response = page.waitForResponse(r => r.url().includes('/assignees/') && new URL(r.url()).searchParams.get('search') === 'Earlier'); g.release(); await response; await page.waitForLoadState('networkidle');
    await expect(button(page, 'Fictional Registrar 1 · STAFF-1')).toBeVisible(); await expect(body(page)).not.toContainText('Late private Colleague'); await expect(button(page, 'Save assignment')).toBeEnabled(); expect(f.errors).toEqual([]);
});
test('pending assignment reload pauses save and search and suppresses earlier colleague replies', async ({ page }) => {
    const f = await setup(page, 'claim'), searchGate = gate(), currentGate = gate(); f.state.gates.search = searchGate.promise;
    await body(page).getByLabel('Search eligible colleagues', { exact: true }).fill('Registrar'); await button(page, 'Search colleagues').click(); await expect.poll(() => count(f.state, 'search')).toBe(1);
    f.state.gates.current = currentGate.promise; await button(page, 'Reload assignment').click(); await expect(button(page, 'Save assignment')).toBeDisabled(); await button(page, 'Save assignment').dispatchEvent('click');
    const response = page.waitForResponse(r => r.url().includes('/assignees/')); searchGate.release(); await response; await expect(button(page, 'Fictional Registrar 1 · STAFF-1')).toHaveCount(0); expect(count(f.state, 'save')).toBe(0);
    currentGate.release(); await expect(button(page, 'Save assignment')).toBeEnabled(); await expect(selected(page)).toHaveText('You'); expect(f.errors).toEqual([]);
});
test('pending assignment save freezes its exact selection and prevents parallel context reads or writes', async ({ page }) => {
    const f = await setup(page, 'delegate'), g = gate(); f.state.gates.save = g.promise;
    await f.save(); await expect.poll(() => count(f.state, 'save')).toBe(1); const reads = count(f.state, 'current');
    await button(page, 'Clear assignment').dispatchEvent('click'); await button(page, 'Reload assignment').dispatchEvent('click'); await button(page, 'Save assignment').dispatchEvent('click');
    await expect(selected(page)).toHaveText('Fictional Registrar 25'); expect(count(f.state, 'current')).toBe(reads); expect(count(f.state, 'save')).toBe(1);
    g.release(); await expect(body(page)).toContainText('Transcript assignment saved.'); expect(f.get().assignee).toBe(id(324)); expect(f.errors).toEqual([]);
});
test('a newly finished request removes obsolete assignment controls after an explicit read', async ({ page }) => {
    const f = await setup(page, 'claim'); f.state.status = 'fulfilled'; f.state.requestVersion++;
    await f.save(); await expect(button(page, 'Save assignment')).toBeDisabled(); await button(page, 'Reload assignment').click();
    await expect(body(page)).toContainText('Finished requests retain their assignment'); await expect(button(page, 'Save assignment')).toHaveCount(0); await expect(selected(page)).toHaveCount(0); expect(f.errors).toEqual([]);
});
test('uncertain assignment recovery reflows accessibly at 320 pixels and twice the text size with keyboard reload and save', async ({ page }) => {
    const f = await setup(page, 'delegate'); f.state.loseSave = true; await f.save(); await expect(button(page, 'Reload assignment')).toBeEnabled();
    await page.setViewportSize({ width: 320, height: 1000 }); const reload = button(page, 'Reload assignment'), size = await reload.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
    await expect.poll(() => reload.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true); await reload.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-transcript-routing-recovery.png' });
    await reload.focus(); await page.keyboard.press('Enter'); await expect(button(page, 'Save assignment')).toBeEnabled(); await button(page, 'Save assignment').focus(); await page.keyboard.press('Enter'); await expect(body(page)).toContainText('Transcript assignment saved.'); expect(f.errors).toEqual([]);
});
