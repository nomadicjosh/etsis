'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/advisee-workspace-fixture.cjs');
const root = page => page.locator('.advising-workspace');
const listRetry = page => page.getByRole('button', { name: 'Retry advisee read', exact: true });
const search = page => page.getByRole('button', { name: 'Search', exact: true });
const input = page => page.getByLabel('Find an advisee by name, ID or program', { exact: true });
const selected = page => page.getByRole('region', { name: 'Selected advisee', exact: true });
const row = (page, n = 1) => page.locator('.portal-progress-card').filter({ has: page.getByRole('heading', { name: `Fictional Learner ${n}`, exact: true }) });
const open = (page, n = 1) => row(page, n).getByRole('button', { name: 'Program and degree progress', exact: true });
const refresh = page => page.getByRole('button', { name: 'Refresh advisees', exact: true });
const progressRetry = page => page.getByRole('button', { name: 'Retry degree progress', exact: true });
const standingRetry = page => page.getByRole('button', { name: 'Retry academic standing', exact: true });
async function draft(page) {
    await open(page).click(); await page.getByRole('button', { name: 'Advising check-ins', exact: true }).click();
    await page.getByRole('button', { name: 'Record a check-in', exact: true }).click();
    await page.getByLabel('Next step visible to the student', { exact: true }).fill('Fictional retained student follow-up.');
    await page.getByLabel('Private advising note (optional)', { exact: true }).fill('Fictional retained private note.');
}
test('initial worklist failure recovers locally without showing upstream evidence', async ({ page }) => {
    const f = await fixture(page, { initialFailure: 503 }); await expect(root(page)).not.toContainText('PRIVATE');
    await page.evaluate(() => { delete adviseeState.faults.list; }); await listRetry(page).press('Enter'); await expect(open(page)).toBeVisible(); expect(f.errors).toEqual([]);
});
test('a slow availability check cannot delay advisees or selected academic reads', async ({ page }) => {
    const f = await fixture(page, { paused: ['capability'] }); await open(page).click();
    await expect(selected(page)).toContainText('Fictional progress 1'); await expect(selected(page)).toContainText('Fictional good standing');
    await expect(root(page)).toContainText('Checking your availability access'); await page.evaluate(() => adviseeState.release.capability());
    await expect(page.getByRole('button', { name: 'Manage my availability', exact: true })).toBeVisible(); expect(f.errors).toEqual([]);
});
test('availability read failure is independently recoverable', async ({ page }) => {
    await fixture(page); await page.evaluate(() => { adviseeState.faults.capability = 503; adviseeOpen(); });
    const retry = page.getByRole('button', { name: 'Retry availability access', exact: true }); await expect(retry).toBeVisible(); await expect(open(page)).toBeVisible();
    await page.evaluate(() => { delete adviseeState.faults.capability; }); await retry.press('Enter'); await expect(page.getByRole('button', { name: 'Manage my availability', exact: true })).toBeVisible();
});
for (const kind of ['progress', 'standing']) {
    test(`${kind}: slow selected reads do not delay the independent academic panel`, async ({ page }) => {
        await fixture(page); await page.evaluate(kind => adviseeState.pause(kind), kind); await open(page).click();
        await expect(selected(page)).toContainText(kind === 'progress' ? 'Fictional good standing' : 'Fictional progress 1');
        await page.evaluate(kind => adviseeState.release[kind](), kind); await expect(selected(page)).toContainText('Fictional progress 1'); await expect(selected(page)).toContainText('Fictional good standing');
    });
    test(`${kind}: failed selected reads retry the exact current student while preserving the other panel`, async ({ page }) => {
        const f = await fixture(page); await page.evaluate(kind => { adviseeState.faults[kind] = 409; }, kind); await open(page).click();
        const retry = kind === 'progress' ? progressRetry(page) : standingRetry(page); await expect(retry).toBeVisible(); await expect(root(page)).not.toContainText('PRIVATE');
        await expect(selected(page)).toContainText(kind === 'progress' ? 'Fictional good standing' : 'Fictional progress 1');
        await page.evaluate(kind => { delete adviseeState.faults[kind]; }, kind); await retry.press('Enter'); await expect(retry).toBeHidden();
        const urls = await page.evaluate(kind => adviseeState.calls.filter(call => call.stage === kind).map(call => call.url), kind); expect(urls[1]).toBe(urls[0]); expect(f.errors).toEqual([]);
    });
    test(`${kind}: a late first-student read cannot replace a newly selected student`, async ({ page }) => {
        const f = await fixture(page); await page.evaluate(kind => adviseeState.pause(kind), kind); await open(page).click();
        await page.evaluate(kind => { window.oldRelease = adviseeState.release[kind]; delete adviseeState.gates[kind]; }, kind); await open(page, 2).click();
        await expect(selected(page)).toContainText('Fictional progress 2'); await page.evaluate(() => oldRelease());
        await expect(selected(page)).not.toContainText('Fictional progress 1'); expect(f.errors).toEqual([]);
    });
}
for (const kind of ['list', 'progress', 'standing', 'checkinList', 'appointmentList']) {
    test(`${kind}: access loss clears the worklist and the entire selected private context`, async ({ page }) => {
        const f = await fixture(page); await open(page).click(); await expect(selected(page)).toContainText('Fictional progress 1');
        await page.evaluate(kind => { adviseeState.faults[kind] = 403; }, kind);
        if (kind === 'list') await refresh(page).click();
        else if (kind === 'progress' || kind === 'standing') await page.getByRole('button', { name: 'Refresh advising review', exact: true }).click();
        else await page.getByRole('button', { name: kind === 'checkinList' ? 'Advising check-ins' : 'Advising appointments', exact: true }).click();
        await expect(root(page)).toContainText('selected private details have been cleared'); await expect(selected(page)).toBeHidden();
        await expect(root(page)).not.toContainText('Fictional Learner'); await expect(root(page)).not.toContainText('PRIVATE'); expect(f.errors).toEqual([]);
    });
}
for (const damage of ['identity', 'duplicate', 'cursor', 'overflow', 'labels', 'progress', 'standing', 'progress_scope', 'standing_scope']) {
    test(`${damage}: malformed private context clears before another student action`, async ({ page }) => {
        await fixture(page); await page.evaluate(value => { adviseeState.damage = value; }, damage);
        if (/^(progress|standing)/.test(damage)) await open(page).click(); else await refresh(page).click();
        await expect(root(page)).toContainText('selected private details have been cleared'); await expect(selected(page)).toBeHidden(); await expect(root(page)).not.toContainText('Fictional Learner');
    });
}
test('failed next-page navigation retains its old cursor and retries the exact request', async ({ page }) => {
    await fixture(page); await page.evaluate(() => { adviseeState.faults.list = 503; }); await page.getByRole('button', { name: 'More advisees', exact: true }).click();
    await expect(listRetry(page)).toBeVisible(); await expect(page.getByRole('button', { name: 'Previous advisees', exact: true })).toBeHidden(); await expect(open(page)).toBeDisabled();
    await page.evaluate(() => { delete adviseeState.faults.list; }); await listRetry(page).click(); await expect(open(page, 3)).toBeVisible();
    const queries = await page.evaluate(() => adviseeState.calls.filter(call => call.stage === 'list').slice(-2).map(call => call.body)); expect(queries[0]).toEqual(queries[1]);
    await page.getByRole('button', { name: 'Previous advisees', exact: true }).click(); await expect(open(page)).toBeVisible();
});
test('changing a pending search rejects old replies and old finalizers cannot unlock a newer read', async ({ page }) => {
    await fixture(page); await page.evaluate(() => { adviseeState.pause('list'); window.oldRelease = adviseeState.release.list; }); await refresh(page).click();
    await input(page).fill('Fictional second search'); await page.evaluate(() => adviseeState.pause('list')); await search(page).click();
    await page.evaluate(() => oldRelease()); await expect(search(page)).toBeDisabled(); await expect(open(page)).toHaveCount(0);
    await page.evaluate(() => adviseeState.release.list()); await expect(search(page)).toBeEnabled(); await expect(input(page)).toHaveValue('Fictional second search');
});
test('failed returns retain selected-row focus through repeated read failures', async ({ page }) => {
    await fixture(page); await open(page, 2).click(); await page.evaluate(() => { adviseeState.faults.list = 503; });
    await page.getByRole('button', { name: 'Back to advisees', exact: true }).click(); await expect(listRetry(page)).toBeVisible(); await listRetry(page).click();
    await page.evaluate(() => { delete adviseeState.faults.list; }); await listRetry(page).click(); await expect(open(page, 2)).toBeFocused();
});
test('an ended worklist row returns keyboard focus to search', async ({ page }) => {
    await fixture(page); await open(page).click(); await page.evaluate(() => { adviseeState.empty = true; }); await page.getByRole('button', { name: 'Back to advisees', exact: true }).click();
    await expect(search(page)).toBeFocused(); await expect(root(page)).toContainText('No current advisees match');
});
for (const action of ['search', 'more', 'switch', 'refresh', 'back']) {
    test(`${action}: an unsaved real check-in requires deliberate discard before replacing its student`, async ({ page }) => {
        const f = await fixture(page); await draft(page); let questions = 0;
        page.on('dialog', async dialog => { questions++; await dialog.dismiss(); });
        if (action === 'search') { await input(page).fill('Another student'); await search(page).click(); }
        else if (action === 'more') await page.getByRole('button', { name: 'More advisees', exact: true }).click();
        else if (action === 'switch') await open(page, 2).click();
        else await page.getByRole('button', { name: action === 'back' ? 'Back to advisees' : 'Refresh advising review', exact: true }).click();
        await expect(page.getByLabel('Private advising note (optional)', { exact: true })).toHaveValue('Fictional retained private note.'); expect(questions).toBe(1); expect(f.errors).toEqual([]);
    });
}
test('uncertain check-in commands guard search and student switching through required current reads', async ({ page }) => {
    const f = await fixture(page); await draft(page); await page.evaluate(() => { adviseeState.lost = true; }); await page.getByRole('button', { name: 'Save check-in', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await input(page).fill('Another student'); await search(page).click(); await expect(retry).toBeVisible();
    await page.evaluate(() => { adviseeState.faults.checkinList = 409; }); await retry.click(); await expect(retry).toBeEnabled(); await expect(selected(page)).toBeVisible();
    await page.evaluate(() => { delete adviseeState.faults.checkinList; }); await retry.press('Enter'); await expect(retry).toBeHidden();
    expect(await page.evaluate(() => adviseeState.version)).toBe(1); expect(f.errors).toEqual([]);
});
for (const stage of ['list', 'capability', 'progress', 'standing']) {
    test(`${stage}: exited or replaced views cannot restore private data or use retained controls`, async ({ page }) => {
        const f = await fixture(page); await page.evaluate(stage => { window.oldRefresh = [...document.querySelectorAll('button')].find(e => e.textContent === 'Refresh advisees'); adviseeState.pause(stage); }, stage);
        if (stage === 'list') await refresh(page).click(); else if (stage === 'capability') { await page.evaluate(() => adviseeOpen()); await expect.poll(() => page.evaluate(() => adviseeState.calls.filter(call => call.stage === 'capability').length)).toBe(2); } else await open(page).click();
        await page.evaluate(() => window.dispatchEvent(new Event('pagehide'))); const before = await page.evaluate(() => adviseeState.calls.length);
        await page.evaluate(stage => { adviseeState.release[stage](); oldRefresh.click(); }, stage); await expect(root(page)).toBeEmpty();
        expect(await page.evaluate(() => adviseeState.calls.length)).toBe(before); expect(f.errors).toEqual([]);
    });
}
for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) {
    test(`${theme}: advisee recovery supports actual doubled text, narrow reflow and keyboard retry`, async ({ page }) => {
        const f = await fixture(page, { initialFailure: 503, theme }); await page.setViewportSize({ width: 320, height: 1100 });
        const controlSize = await listRetry(page).evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        const fontSize = await page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate((e, value) => e.style.setProperty('font-size', `${value * 2}px`, 'important'), fontSize);
        await expect.poll(() => listRetry(page).evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(controlSize * 2);
        expect((await new AxeBuilder({ page }).include('.advising-workspace').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await root(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        await listRetry(page).scrollIntoViewIfNeeded(); await listRetry(page).focus(); await page.screenshot({ path: `/tmp/etsis-advisee-workspace-${theme}-recovery.png` });
        await page.evaluate(() => { delete adviseeState.faults.list; }); await listRetry(page).press('Enter'); await expect(open(page)).toBeVisible();
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
    });
}

test("read-only degree refresh preserves the same student's unfinished follow-up without a discard prompt", async ({ page }) => {
    const f = await fixture(page); await draft(page); let questions = 0; page.on('dialog', async dialog => { questions++; await dialog.dismiss(); });
    await page.getByRole('button', { name: 'Refresh degree progress', exact: true }).click();
    await expect(page.getByLabel('Private advising note (optional)', { exact: true })).toHaveValue('Fictional retained private note.');
    await expect(selected(page)).toContainText('Fictional progress 1'); expect(questions).toBe(0); expect(f.errors).toEqual([]);
});
for (const current of [false, true]) {
    test(`${current ? 'current' : 'superseded'} dependent load denial stays bound to its selected student`, async ({ page }) => {
        await fixture(page); await open(page).click(); await expect(selected(page)).toContainText('Fictional progress 1');
        if (!current) { await open(page, 2).click(); await expect(selected(page)).toContainText('Fictional progress 2'); }
        await page.evaluate(() => adviseeState.guards['00000000000000000000000001'].denied());
        if (current) { await expect(selected(page)).toBeHidden(); await expect(root(page)).not.toContainText('Fictional Learner'); }
        else await expect(selected(page)).toContainText('Fictional progress 2');
    });
}
test('an uncertain actual appointment change guards its selected student until exact current-read recovery', async ({ page }) => {
    const f = await fixture(page); await open(page).click(); await page.getByRole('button', { name: 'Advising appointments', exact: true }).click();
    await page.getByRole('button', { name: 'Reschedule appointment', exact: true }).click();
    await page.getByLabel('Starts at', { exact: true }).fill('2026-08-12T13:00'); await page.getByLabel('Ends at', { exact: true }).fill('2026-08-12T13:30');
    await page.getByLabel('Appointment details or reason visible to the student', { exact: true }).fill('Fictional retained rescheduling proposal.');
    await page.evaluate(() => { adviseeState.lost = true; }); await page.getByRole('button', { name: 'Save appointment change', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await input(page).fill('Another student'); await search(page).click(); await expect(retry).toBeVisible();
    await page.evaluate(() => { adviseeState.faults.appointmentList = 409; }); await retry.click(); await expect(retry).toBeEnabled();
    await page.evaluate(() => { delete adviseeState.faults.appointmentList; }); await retry.press('Enter'); await expect(retry).toBeHidden();
    expect(await page.evaluate(() => adviseeState.appointmentVersion)).toBe(1); expect(f.errors).toEqual([]);
});
