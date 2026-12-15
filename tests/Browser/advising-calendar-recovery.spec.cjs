'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/advising-calendar-fixture.cjs');
const refresh = page => page.getByRole('button', { name: 'Refresh appointment calendar', exact: true });
const retry = page => page.getByRole('button', { name: 'Retry calendar read', exact: true });
const date = page => page.getByLabel('Advising date', { exact: true });
const open = page => page.getByRole('button', { name: 'View appointment · Fictional advisor', exact: true });
const download = page => page.getByRole('button', { name: 'Download advising calendar (.ics)', exact: true });
const root = page => page.locator('.advising-appointment-calendar');
for (const channel of ['owner', 'office', 'advisor']) {
    test(`${channel}: a failed next period clears private rows and retries the exact uncommitted query`, async ({ page }) => {
        const f = await fixture(page, channel);
        await page.evaluate(() => { calendarState.faults.calendar = 409; });
        await page.getByRole('button', { name: 'Next period', exact: true }).click();
        await expect(retry(page)).toBeEnabled(); await expect(open(page)).toHaveCount(0);
        await expect(date(page)).toHaveValue('2026-08-10'); await expect(download(page)).toBeHidden();
        await expect(root(page)).not.toContainText('PRIVATE');
        await page.evaluate(() => { delete calendarState.faults.calendar; });
        await retry(page).press('Enter'); await expect(date(page)).toHaveValue('2026-08-17');
        expect(await page.evaluate(() => calendarState.calls.filter(c => c.stage === 'calendar').slice(-2).map(c => c.body))).toEqual([
            { date: '2026-08-17', view: 'week', include_cancelled: false }, { date: '2026-08-17', view: 'week', include_cancelled: false },
        ]);
        await expect(root(page)).toContainText('No advising appointments in this period.'); expect(f.errors).toEqual([]);
    });
    test(`${channel}: exact appointment return retains month and cancellation filter through a failed read`, async ({ page }) => {
        const f = await fixture(page, channel);
        await page.getByLabel('Appointment calendar view', { exact: true }).selectOption('month');
        await page.getByLabel('Show cancelled appointments', { exact: true }).check(); await refresh(page).click();
        await open(page).click(); await expect(root(page)).toContainText('Fictional private appointment instructions.');
        expect(await page.evaluate(() => calendarState.calls.find(c => c.stage === 'list').body.appointment_id)).toBe('00000000000000000000000010');
        await page.evaluate(() => { calendarState.faults.calendar = 503; });
        await page.getByRole('button', { name: 'Back to appointment calendar', exact: true }).click();
        await expect(retry(page)).toBeEnabled(); await expect(root(page)).not.toContainText('Fictional private appointment instructions.');
        await expect(download(page)).toBeHidden();
        await page.evaluate(() => { delete calendarState.faults.calendar; }); await retry(page).click();
        await expect(open(page)).toBeFocused(); await expect(date(page)).toHaveValue('2026-08-01');
        await expect(page.getByLabel('Appointment calendar view', { exact: true })).toHaveValue('month');
        await expect(page.getByLabel('Show cancelled appointments', { exact: true })).toBeChecked(); expect(f.errors).toEqual([]);
    });
}
for (const damage of ['period', 'bounds', 'navigation', 'view', 'filter', 'timezone', 'cancelled', 'reference', 'wrong_day', 'missing_day', 'missing_continuation', 'continuation_flag', 'identity', 'duplicate', 'overflow']) {
    test(`${damage}: malformed or mismatched calendar context clears summaries and export eligibility`, async ({ page }) => {
        const overnight = ['missing_continuation', 'continuation_flag'].includes(damage);
        const f = await fixture(page, damage === 'identity' ? 'office' : 'owner', { overnight });
        if (overnight) await expect(open(page)).toHaveCount(2);
        await page.evaluate(value => { calendarState.damage = value; }, damage); await refresh(page).click();
        await expect(root(page)).toContainText('Appointment access is unavailable'); await expect(open(page)).toHaveCount(0);
        await expect(download(page)).toBeHidden(); expect(await page.evaluate(() => calendarState.denied)).toBe(1); expect(f.errors).toEqual([]);
    });
}
test('initial failures show curated recovery and retry without inventing a selected date', async ({ page }) => {
    const f = await fixture(page, 'owner', { initialError: 503 });
    await expect(root(page)).not.toContainText('PRIVATE'); await retry(page).click(); await expect(open(page)).toBeVisible();
    expect(await page.evaluate(() => calendarState.calls[0].body)).toEqual({ view: 'week', include_cancelled: false }); expect(f.errors).toEqual([]);
});
test('changing fields rejects a late period and a stale finalizer cannot unlock a newer read', async ({ page }) => {
    const f = await fixture(page);
    await page.evaluate(() => { calendarState.pause('calendar'); window.oldRelease = calendarState.release.calendar; }); await refresh(page).click();
    await date(page).fill('2026-08-17');
    await page.evaluate(() => calendarState.pause('calendar')); await refresh(page).click();
    await page.evaluate(() => oldRelease()); await expect(refresh(page)).toBeDisabled(); await expect(download(page)).toBeHidden();
    await page.evaluate(() => calendarState.release.calendar()); await expect(refresh(page)).toBeEnabled(); await expect(date(page)).toHaveValue('2026-08-17');
    await expect(open(page)).toHaveCount(0); expect(f.errors).toEqual([]);
});
test('failed reads never leave the old period exportable and changing fields discards the old retry', async ({ page }) => {
    const f = await fixture(page);
    await page.evaluate(() => { calendarState.faults.calendar = 503; }); await refresh(page).click(); await expect(retry(page)).toBeEnabled(); await expect(download(page)).toBeHidden();
    await date(page).fill('2026-08-24'); await expect(retry(page)).toBeHidden();
    await page.evaluate(() => { delete calendarState.faults.calendar; }); await refresh(page).click();
    await expect(date(page)).toHaveValue('2026-08-24'); await download(page).click();
    expect(await page.evaluate(() => calendarState.calls.find(c => c.stage === 'export').body)).toEqual({
        date: '2026-08-24', view: 'week', include_cancelled: false, revision: 'a'.repeat(64),
    }); expect(f.errors).toEqual([]);
});
test('return after a selected appointment disappears focuses refresh', async ({ page }) => {
    await fixture(page); await open(page).click(); await expect(root(page)).toContainText('Fictional private appointment instructions.');
    await page.evaluate(() => { calendarState.gone = true; }); await page.getByRole('button', { name: 'Back to appointment calendar', exact: true }).click();
    await expect(refresh(page)).toBeFocused(); await expect(root(page)).toContainText('No advising appointments in this period.');
});
for (const transition of ['detach', 'hide', 'exit']) {
    test(`${transition}: a delayed private read cannot restore data or use retained controls`, async ({ page }) => {
        const f = await fixture(page, transition === 'hide' ? 'office' : 'owner');
        await page.evaluate(() => { window.oldRefresh = [...document.querySelectorAll('button')].find(e => e.textContent.includes('Refresh appointment calendar')); calendarState.pause('calendar'); });
        await refresh(page).click();
        await page.evaluate(value => {
            if (value === 'detach') document.getElementById('calendar').replaceChildren(document.createTextNode('Fictional different task.'));
            else if (value === 'hide') bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).hide();
            else window.dispatchEvent(new Event('pagehide'));
        }, transition);
        await expect(page.locator('#calendar')).not.toContainText('Fictional advisor');
        const before = await page.evaluate(() => calendarState.calls.length);
        await page.evaluate(() => { calendarState.release.calendar(); oldRefresh.click(); });
        await expect(page.locator('#calendar')).not.toContainText('Fictional advisor'); expect(await page.evaluate(() => calendarState.calls.length)).toBe(before); expect(f.errors).toEqual([]);
    });
}
for (const transition of ['hide', 'exit', 'refresh']) {
    test(`${transition}: late export replies cannot download an obsolete period`, async ({ page }) => {
        const f = await fixture(page);
        await page.evaluate(() => { calendarState.ignoreAbort = true; calendarState.pause('export'); }); await download(page).click();
        if (transition === 'hide') await page.locator('#calendar').evaluate(e => { e.hidden = true; });
        else if (transition === 'exit') await page.evaluate(() => window.dispatchEvent(new Event('pagehide')));
        else await refresh(page).click();
        await page.evaluate(() => calendarState.release.export());
        await expect.poll(() => page.evaluate(() => calendarState.blobs)).toBe(0); expect(f.errors).toEqual([]);
    });
}
test('an old export finalizer cannot unlock or replace the current export status', async ({ page }) => {
    const f = await fixture(page);
    await page.evaluate(() => { calendarState.ignoreAbort = true; calendarState.pause('export'); window.oldExport = calendarState.release.export; }); await download(page).click();
    await refresh(page).click(); await expect(download(page)).toBeEnabled();
    await page.evaluate(() => calendarState.pause('export')); await download(page).click(); await page.evaluate(() => oldExport());
    await expect(download(page)).toBeDisabled(); await expect(root(page)).toContainText('Preparing your advising calendar');
    await page.evaluate(() => calendarState.release.export()); await expect(download(page)).toBeEnabled();
    expect(await page.evaluate(() => calendarState.blobs)).toBe(1); expect(f.errors).toEqual([]);
});
test('page exit revokes a completed private download and prevents retained controls from exporting', async ({ page }) => {
    await fixture(page); const arrival = page.waitForEvent('download'); await download(page).click(); await arrival;
    await page.evaluate(() => { window.oldDownload = [...document.querySelectorAll('button')].find(e => e.textContent.includes('Download advising')); window.dispatchEvent(new Event('pagehide')); oldDownload.click(); });
    await expect(root(page)).toBeEmpty(); expect(await page.evaluate(() => [calendarState.blobs, calendarState.revoked])).toEqual([1, 1]);
    expect(await page.evaluate(() => calendarState.calls.filter(c => c.stage === 'export').length)).toBe(1);
});
test('closed office drawer cannot revive private context when reopened', async ({ page }) => {
    await fixture(page, 'office'); await page.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(root(page)).toBeEmpty();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show|hiding/);
    await page.evaluate(() => bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show()); await expect(page.locator('#record-drawer')).toHaveClass(/\bshow\b/); await expect(root(page)).toBeEmpty();
    await page.evaluate(() => calendarOpen()); await expect(open(page)).toBeVisible();
});
for (const channel of ['owner', 'office', 'advisor']) {
    test(`${channel}: calendar read recovery supports actual doubled text, narrow reflow and keyboard focus`, async ({ page }) => {
        const f = await fixture(page, channel); await page.evaluate(() => { calendarState.faults.calendar = 409; }); await refresh(page).click();
        await page.setViewportSize({ width: 320, height: 1100 });
        const controlSize = await retry(page).evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        const fontSize = await page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate((e, size) => e.style.setProperty('font-size', `${size * 2}px`, 'important'), fontSize);
        await expect.poll(() => retry(page).evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(controlSize * 2);
        expect((await new AxeBuilder({ page }).include('.advising-appointment-calendar').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await root(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        await retry(page).scrollIntoViewIfNeeded(); await retry(page).focus(); await page.screenshot({ path: `/tmp/etsis-advising-calendar-${channel}-recovery.png` });
        await page.evaluate(() => { delete calendarState.faults.calendar; }); await retry(page).press('Enter'); await expect(open(page)).toBeVisible();
        expect(await root(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
        expect((await new AxeBuilder({ page }).include('.advising-appointment-calendar').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
    });
}
