'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/student-progress-workspace-fixture.cjs');
const root = page => page.locator('.student-progress-workspace');
const selected = page => page.getByRole('region', { name: 'Selected program pursuit', exact: true });
const review = (page, n = 11) => page.getByRole('button', { name: `Review progress · ARTS-${n} · 26/FA`, exact: true });
const record = (page, n = 11) => page.getByRole('button', { name: `Recorded reviews · ARTS-${n} · 26/FA`, exact: true });
const cohort = (page, n = 11) => page.locator('article').filter({ has: page.getByRole('heading', { name: `ARTS-${n} · Fictional Arts ${n}`, exact: true }) });
const graduation = (page, n = 11) => cohort(page, n).getByRole('button', { name: 'Graduation', exact: true });
const retryList = page => page.getByRole('button', { name: 'Retry program pursuit read', exact: true });
const refresh = page => page.getByRole('button', { name: 'Refresh program pursuits', exact: true });
async function responseDraft(page) {
    await review(page).click(); await page.getByRole('button', { name: 'Advising check-ins', exact: true }).click();
    await page.getByLabel('Your response', { exact: true }).fill('Fictional retained student response.');
}
test('initial pursuit reading recovers locally without upstream diagnostics', async ({ page }) => {
    const f = await fixture(page, { initialFailure: 503 }); await expect(root(page)).not.toContainText('PRIVATE');
    await page.evaluate(() => { delete studentProgressState.faults.list; }); await retryList(page).press('Enter'); await expect(review(page)).toBeVisible(); expect(f.errors).toEqual([]);
});
for (const options of [{ noStudent: true }, { invalidOwner: true }]) {
    test(`${options.noStudent ? 'no student' : 'invalid owner'} context issues no private pursuit reads`, async ({ page }) => {
        await fixture(page, options); await expect(root(page)).toContainText(options.noStudent ? 'once you have a student record' : 'private details have been cleared');
        expect(await page.evaluate(() => studentProgressState.calls)).toEqual([]);
    });
}
for (const kind of ['progress', 'advisors', 'standing']) {
    test(`${kind}: a slow selected source does not delay independent panels`, async ({ page }) => {
        await fixture(page); await page.evaluate(kind => studentProgressState.pause(kind), kind); await review(page).click();
        await expect(selected(page)).toContainText(kind === 'progress' ? 'Fictional Advisor 11' : 'Fictional degree 11');
        await page.evaluate(kind => studentProgressState.release[kind](), kind); await expect(selected(page)).toContainText('Fictional degree 11');
    });
    test(`${kind}: failure retries only the original owned pursuit and preserves the other panels`, async ({ page }) => {
        const f = await fixture(page); await page.evaluate(kind => { studentProgressState.faults[kind] = 409; }, kind); await review(page).click();
        const name = kind === 'progress' ? 'Retry degree progress' : kind === 'advisors' ? 'Retry advisor information' : 'Retry academic standing';
        const retry = page.getByRole('button', { name, exact: true }); await expect(retry).toBeVisible(); await expect(root(page)).not.toContainText('PRIVATE');
        await expect(selected(page)).toContainText(kind === 'progress' ? 'Fictional standing 11' : 'Fictional degree 11');
        await page.evaluate(kind => { delete studentProgressState.faults[kind]; }, kind); await retry.press('Enter'); await expect(retry).toBeHidden();
        const urls = await page.evaluate(kind => studentProgressState.calls.filter(call => call.stage === kind).map(call => call.url), kind); expect(urls[1]).toBe(urls[0]); expect(f.errors).toEqual([]);
    });
    test(`${kind}: late replies from an earlier pursuit cannot replace the current review`, async ({ page }) => {
        await fixture(page); await page.evaluate(kind => studentProgressState.pause(kind), kind); await review(page).click();
        await page.evaluate(kind => { window.oldRelease = studentProgressState.release[kind]; delete studentProgressState.gates[kind]; }, kind);
        await review(page, 12).click(); await expect(selected(page)).toContainText('Fictional degree 12'); await page.evaluate(() => oldRelease());
        await expect(selected(page)).not.toContainText('Fictional degree 11');
    });
}
for (const kind of ['list', 'progress', 'advisors', 'standing', 'checkinList', 'appointmentList', 'graduation', 'records']) {
    test(`${kind}: denied ownership clears choices and the entire selected private context`, async ({ page }) => {
        const f = await fixture(page); await review(page).click(); await expect(selected(page)).toContainText('Fictional degree 11');
        await page.evaluate(kind => { studentProgressState.faults[kind] = 403; }, kind);
        if (kind === 'list') await refresh(page).click();
        else if (kind === 'graduation') await graduation(page).click(); else if (kind === 'records') await record(page).click();
        else if (['checkinList', 'appointmentList'].includes(kind)) await page.getByRole('button', { name: kind === 'checkinList' ? 'Advising check-ins' : 'Advising appointments', exact: true }).click();
        else await page.getByRole('button', { name: 'Refresh program review', exact: true }).click();
        await expect(root(page)).toContainText('private details have been cleared'); await expect(selected(page)).toBeHidden(); await expect(root(page)).not.toContainText('Fictional Arts'); await expect(root(page)).not.toContainText('PRIVATE'); expect(f.errors).toEqual([]);
    });
}
for (const damage of ['progress.scope', 'standing.student', 'standing.pursuit', 'standing.status', 'advisors.student', 'advisors.pursuit', 'advisors.status']) {
    test(`${damage} mismatch clears the selected program even when another panel finishes later`, async ({ page }) => {
        const f = await fixture(page);
        const late = damage.startsWith('progress') ? 'standing' : 'progress';
        await page.evaluate(({ damage, late }) => {
            studentProgressState.damage = damage;
            studentProgressState.pause(late);
        }, { damage, late });
        await review(page).click();
        await expect(root(page)).toContainText('private details have been cleared');
        await page.evaluate(late => studentProgressState.release[late](), late);
        await expect(selected(page)).toBeHidden();
        await expect(root(page)).not.toContainText('Fictional');
        expect(f.errors).toEqual([]);
    });
}
for (const damage of ['list.student', 'list.page', 'list.last']) {
    test(`${damage} mismatch on More clears prior program choices and selected details`, async ({ page }) => {
        await fixture(page);
        await review(page).click();
        await expect(selected(page)).toContainText('Fictional degree 11');
        await page.evaluate(value => { studentProgressState.damage = value; }, damage);
        await page.getByRole('button', { name: 'More program pursuits', exact: true }).click();
        await expect(root(page)).toContainText('private details have been cleared');
        await expect(selected(page)).toBeHidden();
        await expect(review(page)).toHaveCount(0);
    });
}
for (const damage of ['identity', 'duplicate', 'cursor', 'overflow', 'progress', 'advisors', 'standing']) {
    test(`${damage}: malformed source clears instead of opening a different academic context`, async ({ page }) => {
        await fixture(page); await page.evaluate(value => { studentProgressState.damage = value; }, damage);
        if (['progress', 'advisors', 'standing'].includes(damage)) await review(page).click(); else await refresh(page).click();
        await expect(root(page)).toContainText('private details have been cleared'); await expect(root(page)).not.toContainText('Fictional Arts');
    });
}
test('a failed More request retains loaded pursuits and retries the same uncommitted cursor', async ({ page }) => {
    await fixture(page); await page.evaluate(() => { studentProgressState.faults.list = 503; }); await page.getByRole('button', { name: 'More program pursuits', exact: true }).click();
    await expect(retryList(page)).toBeVisible(); await expect(review(page)).toBeDisabled(); await expect(review(page, 13)).toHaveCount(0);
    await page.evaluate(() => { delete studentProgressState.faults.list; }); await retryList(page).click(); await expect(review(page, 13)).toBeVisible(); await expect(review(page)).toBeVisible();
    const queries = await page.evaluate(() => studentProgressState.calls.filter(call => call.stage === 'list').slice(-2).map(call => call.body)); expect(queries[1]).toEqual(queries[0]);
});
test('a bounded loaded window can return through earlier program pages', async ({ page }) => {
    await fixture(page); await page.evaluate(() => { studentProgressState.many = true; });
    for (let n = 0; n < 6; n++) await page.getByRole('button', { name: 'More program pursuits', exact: true }).click();
    expect(await root(page).locator('article').count()).toBe(10); await expect(review(page)).toHaveCount(0);
    await page.getByRole('button', { name: 'Previous program pursuits', exact: true }).click(); await page.getByRole('button', { name: 'Previous program pursuits', exact: true }).click(); await expect(review(page)).toBeVisible();
});
test('repeated failed returns retain the exact source cursor and selected-pursuit focus', async ({ page }) => {
    await fixture(page); await page.getByRole('button', { name: 'More program pursuits', exact: true }).click(); await review(page, 13).click();
    await page.evaluate(() => { studentProgressState.faults.list = 503; }); await page.getByRole('button', { name: 'Back to program pursuits', exact: true }).click(); await expect(retryList(page)).toBeVisible(); await retryList(page).click();
    await page.evaluate(() => { delete studentProgressState.faults.list; }); await retryList(page).click(); await expect(review(page, 13)).toBeFocused();
});
for (const kind of ['graduation', 'records']) {
    test(`${kind}: failed selected record reads have local exact-scope recovery`, async ({ page }) => {
        await fixture(page); await page.evaluate(kind => { studentProgressState.faults[kind] = 503; }, kind);
        await (kind === 'graduation' ? graduation(page) : record(page)).click(); const retry = page.getByRole('button', { name: 'Retry selected program view', exact: true });
        await expect(retry).toBeVisible(); await expect(root(page)).not.toContainText('PRIVATE'); await page.evaluate(kind => { delete studentProgressState.faults[kind]; }, kind); await retry.press('Enter'); await expect(selected(page)).toContainText(`Fictional ${kind} 11`);
    });
    test(`${kind}: late record responses cannot restore an earlier view after a pursuit switch`, async ({ page }) => {
        await fixture(page); await page.evaluate(kind => studentProgressState.pause(kind), kind); await (kind === 'graduation' ? graduation(page) : record(page)).click();
        await review(page, 12).click(); await expect(selected(page)).toContainText('Fictional degree 12'); await page.evaluate(kind => studentProgressState.release[kind](), kind);
        await expect(selected(page)).not.toContainText(`Fictional ${kind} 11`);
    });
}
for (const action of ['graduation', 'records', 'switch', 'refresh', 'back']) {
    test(`${action}: unfinished real student responses require one deliberate discard before changing context`, async ({ page }) => {
        const f = await fixture(page); await responseDraft(page); let questions = 0; page.on('dialog', async dialog => { questions++; await dialog.dismiss(); });
        if (action === 'graduation') await graduation(page).click(); else if (action === 'records') await record(page).click(); else if (action === 'switch') await review(page, 12).click();
        else await page.getByRole('button', { name: action === 'refresh' ? 'Refresh program review' : 'Back to program pursuits', exact: true }).click();
        await expect(page.getByLabel('Your response', { exact: true })).toHaveValue('Fictional retained student response.'); expect(questions).toBe(1); expect(f.errors).toEqual([]);
    });
}
for (const kind of ['checkin', 'appointment']) {
    test(`${kind}: uncertain owner actions remain recoverable before graduation or recorded-view navigation`, async ({ page }) => {
        const f = await fixture(page);
        if (kind === 'checkin') await responseDraft(page);
        else { await review(page).click(); await page.getByRole('button', { name: 'Advising appointments', exact: true }).click(); await page.getByRole('button', { name: 'Cancel appointment', exact: true }).click(); await page.getByLabel('Appointment details or reason visible to the student', { exact: true }).fill('Fictional retained cancellation.'); }
        await page.evaluate(() => { studentProgressState.lost = true; }); await page.getByRole('button', { name: kind === 'checkin' ? 'Send response' : 'Save appointment change', exact: true }).click();
        const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled(); await graduation(page).click(); await record(page).click(); await expect(retry).toBeVisible();
        await page.evaluate(stage => { studentProgressState.faults[stage] = 409; }, kind === 'checkin' ? 'checkinList' : 'appointmentList'); await retry.click(); await expect(retry).toBeEnabled();
        await page.evaluate(stage => { delete studentProgressState.faults[stage]; }, kind === 'checkin' ? 'checkinList' : 'appointmentList'); await retry.press('Enter'); await expect(retry).toBeHidden(); expect(f.errors).toEqual([]);
    });
}
test('read-only degree refresh preserves its same-pursuit response and rejects superseded load callbacks', async ({ page }) => {
    await fixture(page); await responseDraft(page); await expect(selected(page)).toContainText('Fictional degree 11');
    await page.evaluate(() => { window.oldLoad = studentProgressState.guards['load-11']; }); await page.getByRole('button', { name: 'Refresh degree progress', exact: true }).click();
    await expect(selected(page)).toContainText('Fictional degree 11'); await page.evaluate(() => oldLoad.denied()); await expect(page.getByLabel('Your response', { exact: true })).toHaveValue('Fictional retained student response.');
});
for (const stage of ['list', 'progress', 'graduation', 'records']) {
    test(`${stage}: page exit suppresses pending private replies and retained controls`, async ({ page }) => {
        const f = await fixture(page); await page.evaluate(stage => { window.oldRefresh = [...document.querySelectorAll('button')].find(e => e.textContent === 'Refresh program pursuits'); studentProgressState.pause(stage); }, stage);
        if (stage === 'list') await refresh(page).click(); else if (stage === 'progress') await review(page).click(); else await (stage === 'graduation' ? graduation(page) : record(page)).click();
        await page.evaluate(() => window.dispatchEvent(new Event('pagehide'))); const before = await page.evaluate(() => studentProgressState.calls.length);
        await page.evaluate(stage => { studentProgressState.release[stage](); oldRefresh.click(); }, stage); await expect(root(page)).toBeEmpty(); expect(await page.evaluate(() => studentProgressState.calls.length)).toBe(before); expect(f.errors).toEqual([]);
    });
}
for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) {
    test(`${theme}: owned program recovery supports actual doubled text, 320-pixel reflow and keyboard retry`, async ({ page }) => {
        const f = await fixture(page, { initialFailure: 503, theme }); await page.setViewportSize({ width: 320, height: 1100 });
        const size = await retryList(page).evaluate(e => parseFloat(getComputedStyle(e).fontSize)), rootSize = await page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate((e, value) => e.style.setProperty('font-size', `${value * 2}px`, 'important'), rootSize);
        await expect.poll(() => retryList(page).evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
        expect((await new AxeBuilder({ page }).include('.student-progress-workspace').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await root(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true); await retryList(page).scrollIntoViewIfNeeded(); await retryList(page).focus(); await page.screenshot({ path: `/tmp/etsis-student-progress-${theme}-recovery.png` });
        await page.evaluate(() => { delete studentProgressState.faults.list; }); await retryList(page).press('Enter'); await expect(review(page)).toBeVisible(); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
    });
}

for (const kind of ['graduation', 'records']) {
    test(`${kind}: an older dependent callback cannot deny or unlock the replacement read of the same view`, async ({ page }) => {
        await fixture(page); await (kind === 'graduation' ? graduation(page) : record(page)).click(); await expect(selected(page)).toContainText(`Fictional ${kind} 11`);
        await page.evaluate(kind => { window.oldView = studentProgressState.guards[kind]; oldView.failed(); studentProgressState.pause(kind); }, kind);
        await page.getByRole('button', { name: 'Retry selected program view', exact: true }).click();
        await page.evaluate(() => { oldView.denied(); oldView.failed(); }); await expect(selected(page)).toBeVisible();
        await expect(selected(page)).toContainText('Loading the selected program record'); await expect(page.getByRole('button', { name: 'Retry selected program view', exact: true })).toBeHidden();
        await page.evaluate(kind => studentProgressState.release[kind](), kind); await expect(selected(page)).toContainText(`Fictional ${kind} 11`);
    });
}
test('an old pursuit read cannot alter a freshly opened owner workspace', async ({ page }) => {
    const f = await fixture(page); await page.evaluate(() => { studentProgressState.pause('list'); window.oldRelease = studentProgressState.release.list; }); await refresh(page).click();
    await page.evaluate(() => { delete studentProgressState.gates.list; studentProgressOpen(); }); await expect(review(page)).toBeVisible();
    await page.evaluate(() => oldRelease()); await expect(review(page)).toBeEnabled(); expect(f.errors).toEqual([]);
});
test('a current-list return without the selected pursuit restores focus to refresh', async ({ page }) => {
    await fixture(page); await review(page).click(); await page.evaluate(() => { studentProgressState.empty = true; });
    await page.getByRole('button', { name: 'Back to program pursuits', exact: true }).click(); await expect(refresh(page)).toBeFocused(); await expect(root(page)).toContainText('No program pursuit is available');
});

test('degree progress returns to an open appointment draft and retires the shortcut after a pursuit change', async ({ page }) => {
    const f = await fixture(page);
    await review(page).click();
    const link = selected(page).getByRole('button', { name: 'Review appointments for this program' });
    const back = selected(page).getByRole('button', { name: 'Return to degree progress' });
    await link.press('Enter');
    await expect(back).toBeFocused();
    await page.getByRole('button', { name: 'Cancel appointment', exact: true }).click();
    const reason = page.getByLabel('Appointment details or reason visible to the student', { exact: true });
    await reason.fill('Fictional unfinished cancellation for this program.');
    await back.press('Enter');
    await expect(link).toBeFocused();
    await link.press('Enter');
    await expect(reason).toHaveValue('Fictional unfinished cancellation for this program.');
    await expect(back).toBeFocused();
    const reads = () => page.evaluate(() => studentProgressState.calls.filter(item => item.stage === 'appointmentList').length);
    expect(await reads()).toBe(1);
    await page.evaluate(() => { window.oldAppointmentLink = document.activeElement; });
    page.once('dialog', dialog => dialog.accept());
    await review(page, 12).click();
    await expect(back).toHaveCount(0);
    await expect(reason).toHaveCount(0);
    await page.evaluate(() => oldAppointmentLink.click());
    expect(await reads()).toBe(1);
    expect(f.errors).toEqual([]);
});
