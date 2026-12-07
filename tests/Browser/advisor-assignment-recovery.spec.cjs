'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/advisor-assignment-fixture.cjs');
const root = page => page.locator('.advising-assignments');
const confirm = page => page.getByRole('button', { name: 'Confirm changes', exact: true });
const retry = page => page.getByRole('button', { name: 'Retry original academic decision', exact: true });
const refresh = page => page.getByRole('button', { name: 'Refresh advisor assignments', exact: true });
const readRetry = page => page.getByRole('button', { name: 'Retry assignment read', exact: true });
const review = page => page.getByRole('button', { name: 'Review changes', exact: true });
const keep = page => page.getByRole('button', { name: 'Keep editing', exact: true });
const reason = page => page.getByLabel('Reason for change', { exact: true });
async function retained(page) {
    await expect(reason(page)).toHaveValue('Fictional retained assignment proposal.');
    await expect(page.getByLabel('Starts on', { exact: true })).toHaveValue('2026-08-02');
}
for (const existing of [false, true]) {
    for (const failure of [409, 503]) {
        test(`${existing ? 'amend' : 'assign'}: accepted confirmation survives a ${failure} required read with the exact original proof`, async ({ page }) => {
            const f = await fixture(page, { existing });
            await page.evaluate(status => { assignmentState.faults.view = status; assignmentState.lost = true; }, failure);
            await confirm(page).click(); await expect(retry(page)).toBeEnabled(); await expect(keep(page)).toBeDisabled();
            await retry(page).click(); await expect(root(page)).toContainText('decision was saved, but current assignments could not be read');
            await expect(retry(page)).toBeEnabled(); await expect(keep(page)).toBeDisabled();
            await page.evaluate(() => { delete assignmentState.faults.view; }); await retry(page).press('Enter'); await expect(retry(page)).toBeHidden();
            await expect(root(page)).toContainText('Advisor assignments saved.');
            const commands = await page.evaluate(() => assignmentState.calls.filter(c => c.stage === 'commit').map(c => c.body));
            expect(commands).toHaveLength(3); expect(commands[1]).toEqual(commands[0]); expect(commands[2]).toEqual(commands[0]);
            expect(await page.evaluate(() => assignmentState.version)).toBe(1); expect(f.errors).toEqual([]);
        });
    }
}
test('original accepted recovery displays a later relationship without replacing it', async ({ page }) => {
    await fixture(page); await page.evaluate(() => { assignmentState.lost = true; }); await confirm(page).click(); await expect(retry(page)).toBeEnabled();
    await page.evaluate(() => { assignmentState.rows[0].ends_on = '2026-08-09'; assignmentState.version = 2; });
    await retry(page).click(); await expect(retry(page)).toBeHidden(); await expect(root(page)).toContainText('through 2026-08-09');
    expect(await page.evaluate(() => assignmentState.version)).toBe(2);
});
test('uncertain decisions guard program return, other work and native drawer closure', async ({ page }) => {
    await fixture(page); await page.evaluate(() => { assignmentState.lost = true; }); await confirm(page).click(); await expect(retry(page)).toBeEnabled();
    await page.getByRole('button', { name: 'Back to programs', exact: true }).click();
    await page.locator('#other').dispatchEvent('click'); await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(root(page)).toContainText('Recover the original advisor decision'); await expect(page.locator('#record-drawer')).toHaveClass(/\bshow\b/);
    expect(await page.evaluate(() => [assignmentState.back, assignmentState.switched])).toEqual([false, false]);
    await retry(page).click(); await expect(retry(page)).toBeHidden();
});
for (const failure of [409, 410, 422]) {
    test(`${failure}: refusal requires fresh context and preserves the full dated proposal through a failed refresh`, async ({ page }) => {
        const f = await fixture(page);
        await page.evaluate(status => { assignmentState.faults.commit = status; }, failure); await confirm(page).click(); await expect(confirm(page)).toBeDisabled();
        await page.evaluate(() => { assignmentState.faults.view = 503; }); await keep(page).click(); await expect(readRetry(page)).toBeEnabled(); await expect(confirm(page)).toBeDisabled();
        await page.evaluate(() => { delete assignmentState.faults.view; delete assignmentState.faults.commit; assignmentState.version = 2; });
        await readRetry(page).click(); await retained(page); await expect(root(page)).toContainText('Current recorded assignments'); await expect(review(page)).toBeEnabled();
        await review(page).click(); await confirm(page).click(); await expect(root(page)).toContainText('Advisor assignments saved.');
        const commands = await page.evaluate(() => assignmentState.calls.filter(c => c.stage === 'commit').map(c => c.body));
        expect(commands[1].operation_id).not.toBe(commands[0].operation_id); expect(commands[1].revision).toBe('revision-2'); expect(f.errors).toEqual([]);
    });
}
test('a historical or closed pursuit retains an unsent proposal without allowing review', async ({ page }) => {
    await fixture(page); await page.evaluate(() => { assignmentState.faults.commit = 409; assignmentState.editable = false; }); await confirm(page).click(); await keep(page).click();
    await retained(page); await expect(reason(page)).toBeDisabled(); await expect(review(page)).toBeDisabled();
    page.once('dialog', dialog => dialog.accept()); await page.getByRole('button', { name: 'Discard assignment draft', exact: true }).click(); await expect(reason(page)).toHaveValue('');
});
test('review refusal retains role and inclusive start/end dates after explicit current refresh', async ({ page }) => {
    await fixture(page, { stage: 'draft' }); await page.getByLabel('Advisor type', { exact: true }).selectOption('additional'); await page.getByLabel('Ends on', { exact: true }).fill('2026-08-12');
    await page.evaluate(() => { assignmentState.faults.review = 409; }); await review(page).click(); await expect(review(page)).toBeDisabled();
    await page.evaluate(() => { delete assignmentState.faults.review; }); await refresh(page).click(); await retained(page);
    await expect(page.getByLabel('Advisor type', { exact: true })).toHaveValue('additional'); await expect(page.getByLabel('Ends on', { exact: true })).toHaveValue('2026-08-12');
    await expect(review(page)).toBeEnabled();
});
for (const stage of ['view', 'review', 'commit', 'candidates', 'history']) {
    test(`${stage}: lost authority clears private draft and proof instead of rendering upstream diagnostics`, async ({ page }) => {
        const f = await fixture(page, { stage: stage === 'commit' ? 'review' : 'draft' });
        await page.evaluate(stage => { assignmentState.faults[stage] = 403; }, stage);
        if (stage === 'view') await refresh(page).click();
        else if (stage === 'review') await review(page).click();
        else if (stage === 'commit') await confirm(page).click();
        else await page.getByRole('button', { name: stage === 'history' ? 'Assignment history' : 'Add advisor', exact: true }).click();
        await expect(root(page)).toContainText('Private academic decision details have been cleared');
        await expect(root(page)).not.toContainText('Fictional retained assignment proposal.'); await expect(root(page)).not.toContainText('PRIVATE');
        await expect(reason(page)).toHaveCount(0); await expect(confirm(page)).toHaveCount(0); expect(f.errors).toEqual([]);
    });
}
for (const damage of ['current', 'reason', 'before', 'after', 'operation']) {
    test(`${damage}: mismatched current or reviewed context clears private confirmation`, async ({ page }) => {
        await fixture(page, { stage: 'draft' }); await page.evaluate(value => { assignmentState.damage = value; }, damage);
        if (damage === 'current') await refresh(page).click(); else await review(page).click();
        await expect(root(page)).toContainText('Private academic decision details have been cleared'); await expect(confirm(page)).toHaveCount(0);
    });
}
test('editing a draft during review rejects a late proof', async ({ page }) => {
    await fixture(page, { stage: 'draft' }); await page.evaluate(() => assignmentState.pause('review')); await review(page).click();
    await reason(page).fill('Fictional changed while reviewing.'); await page.evaluate(() => assignmentState.release.review());
    await expect(root(page)).toContainText('Your draft changed while the review loaded.'); await expect(confirm(page)).toHaveCount(0); await expect(reason(page)).toHaveValue('Fictional changed while reviewing.');
});
test('restored form values and PHP-retained Unicode spacing survive exact review and confirmation', async ({ page }) => {
    await fixture(page, { stage: 'draft' }); const wording = '\u00a0Fictional résumé – 行\u00a0';
    await reason(page).evaluate((element, value) => { element.value = value; }, wording);
    await page.getByLabel('Ends on', { exact: true }).evaluate(element => { element.value = '2026-08-12'; }); await review(page).click(); await confirm(page).click();
    await expect(root(page)).toContainText('Advisor assignments saved.');
    expect(await page.evaluate(() => assignmentState.calls.find(c => c.stage === 'commit').body.reason)).toBe(wording);
    expect(await page.evaluate(() => assignmentState.rows[0].ends_on)).toBe('2026-08-12');
});
test('failed candidate paging retries its exact query and returns the full unsaved proposal', async ({ page }) => {
    await fixture(page, { stage: 'draft' }); await page.getByRole('button', { name: 'Add advisor', exact: true }).click();
    await page.getByLabel('Find a faculty or staff member', { exact: true }).fill('Fictional'); await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.evaluate(() => { assignmentState.faults.candidates = 503; }); await page.getByRole('button', { name: 'More advisors', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Previous advisors', exact: true })).toHaveCount(0);
    await page.evaluate(() => { delete assignmentState.faults.candidates; }); await readRetry(page).click(); await expect(root(page)).toContainText('Fictional Second Advisor');
    const queries = await page.evaluate(() => assignmentState.calls.filter(c => c.stage === 'candidates').slice(-2).map(c => c.body)); expect(queries[0]).toEqual(queries[1]);
    await page.getByRole('button', { name: 'Back to assignments', exact: true }).click(); await retained(page);
});
test('failed history paging and a failed current return retain cursors and the unsaved proposal', async ({ page }) => {
    await fixture(page, { stage: 'draft' }); await page.getByRole('button', { name: 'Assignment history', exact: true }).click();
    await page.evaluate(() => { assignmentState.faults.history = 503; }); await page.getByRole('button', { name: 'More history', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Previous history', exact: true })).toHaveCount(0);
    await page.evaluate(() => { delete assignmentState.faults.history; }); await readRetry(page).click(); await expect(root(page)).toContainText('Fictional older decision.');
    await page.evaluate(() => { assignmentState.faults.view = 503; }); await page.getByRole('button', { name: 'Back to assignments', exact: true }).click();
    await expect(root(page)).toContainText('Fictional older decision.'); await page.evaluate(() => { delete assignmentState.faults.view; }); await readRetry(page).click(); await retained(page);
});
for (const stage of ['view', 'review', 'commit', 'candidates', 'history']) {
    test(`${stage}: replaced or exited private work cannot restore data or use retained controls`, async ({ page }) => {
        const f = await fixture(page, { stage: stage === 'commit' ? 'review' : 'draft' });
        await page.evaluate(stage => { window.oldAction = [...document.querySelectorAll('button')].find(element => element.textContent === (stage === 'commit' ? 'Confirm changes' : 'Review changes')); assignmentState.pause(stage); }, stage);
        if (stage === 'view') await refresh(page).click(); else if (stage === 'review') await review(page).click(); else if (stage === 'commit') await confirm(page).click();
        else await page.getByRole('button', { name: stage === 'history' ? 'Assignment history' : 'Add advisor', exact: true }).click();
        await page.evaluate(() => document.getElementById('assignments').replaceChildren(document.createTextNode('Fictional different task.')));
        const before = await page.evaluate(() => assignmentState.calls.length); await page.evaluate(stage => { assignmentState.release[stage](); oldAction.click(); }, stage);
        await expect(page.locator('#assignments')).toHaveText('Fictional different task.'); expect(await page.evaluate(() => assignmentState.calls.length)).toBe(before); expect(f.errors).toEqual([]);
    });
}
test('page exit destroys an uncertain proof and retained retry cannot send it', async ({ page }) => {
    await fixture(page); await page.evaluate(() => { assignmentState.lost = true; }); await confirm(page).click(); await expect(retry(page)).toBeEnabled();
    await page.evaluate(() => { const retry = [...document.querySelectorAll('button')].find(element => element.textContent === 'Retry original academic decision'); window.dispatchEvent(new Event('pagehide')); retry.click(); });
    await expect(root(page)).toBeEmpty(); expect(await page.evaluate(() => assignmentState.calls.filter(c => c.stage === 'commit').length)).toBe(1);
});
test('native drawer closure asks once before discarding and reopening reads a fresh private context', async ({ page }) => {
    await fixture(page, { stage: 'draft' }); let questions = 0;
    const dismiss = async dialog => { questions++; await dialog.dismiss(); }; page.on('dialog', dismiss);
    await page.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(page.locator('#record-drawer')).toHaveClass(/\bshow\b/); expect(questions).toBe(1); page.off('dialog', dismiss);
    page.once('dialog', dialog => dialog.accept()); await page.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(root(page)).toBeEmpty();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show|hiding/);
    await page.evaluate(() => bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('record-drawer')).show()); await expect(page.locator('#record-drawer')).toHaveClass(/\bshow\b/);
    await page.evaluate(() => assignmentOpen()); await expect(reason(page)).toHaveValue('');
});
test('assignment recovery supports actual doubled text, 320-pixel reflow and keyboard retry', async ({ page }) => {
    const f = await fixture(page); await page.evaluate(() => { assignmentState.faults.view = 409; }); await confirm(page).click(); await expect(retry(page)).toBeEnabled();
    await page.setViewportSize({ width: 320, height: 1100 });
    const size = await retry(page).evaluate(element => parseFloat(getComputedStyle(element).fontSize));
    const rootSize = await page.locator('html').evaluate(element => parseFloat(getComputedStyle(element).fontSize));
    await page.locator('html').evaluate((element, value) => element.style.setProperty('font-size', `${value * 2}px`, 'important'), rootSize);
    await expect.poll(() => retry(page).evaluate(element => parseFloat(getComputedStyle(element).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({ page }).include('.advising-assignments').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await root(page).evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    await retry(page).scrollIntoViewIfNeeded(); await retry(page).focus(); await page.screenshot({ path: '/tmp/etsis-advisor-assignment-recovery.png' });
    await page.evaluate(() => { delete assignmentState.faults.view; }); await retry(page).press('Enter'); await expect(retry(page)).toBeHidden();
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

for (const status of [403, 503]) {
    test(`${status}: initial assignment reads expose curated recovery or clear unavailable context`, async ({ page }) => {
        const f = await fixture(page, { initialFailure: status }); await expect(root(page)).not.toContainText('PRIVATE');
        if (status === 503) {
            await expect(readRetry(page)).toBeEnabled(); await page.evaluate(() => { delete assignmentState.faults.view; });
            await readRetry(page).press('Enter'); await expect(page.getByRole('button', { name: 'Add advisor', exact: true })).toBeEnabled();
        } else { await expect(readRetry(page)).toHaveCount(0); await expect(reason(page)).toHaveCount(0); }
        expect(f.errors).toEqual([]);
    });
}
for (const stage of ['candidates', 'history', 'identity']) {
    test(`${stage}: malformed private lookup responses cannot attach an unverified assignment`, async ({ page }) => {
        const f = await fixture(page, { stage: 'draft' });
        if (stage === 'identity') await page.getByRole('button', { name: 'Add advisor', exact: true }).click();
        await page.evaluate(stage => { assignmentState.damage = stage; }, stage);
        await page.getByRole('button', { name: stage === 'history' ? 'Assignment history' : stage === 'identity' ? 'Choose advisor' : 'Add advisor', exact: true }).click();
        await expect(root(page)).toContainText('Private academic decision details have been cleared'); await expect(reason(page)).toHaveCount(0); expect(f.errors).toEqual([]);
    });
}
test('reasoned removal confirms the empty list and recovers its accepted current read', async ({ page }) => {
    await fixture(page, { existing: true, stage: 'draft' }); await page.getByRole('button', { name: 'Remove assignment', exact: true }).click();
    await review(page).click(); await expect(root(page)).toContainText('Clear the current assignment list.');
    await page.evaluate(() => { assignmentState.faults.view = 503; }); await confirm(page).click(); await expect(retry(page)).toBeEnabled();
    await page.evaluate(() => { delete assignmentState.faults.view; }); await retry(page).click(); await expect(retry(page)).toBeHidden();
    expect(await page.evaluate(() => assignmentState.rows)).toEqual([]);
    const commands = await page.evaluate(() => assignmentState.calls.filter(call => call.stage === 'commit').map(call => call.body));
    expect(commands[1]).toEqual(commands[0]); expect(commands[0].rows).toEqual([]); expect(commands[0].reason).toBe('Fictional retained assignment proposal.');
});
test('a late old context read cannot change a freshly opened assignment editor', async ({ page }) => {
    const f = await fixture(page, { stage: 'initial' }); await page.evaluate(() => assignmentState.pause('view')); await refresh(page).click();
    await page.evaluate(() => { delete assignmentState.gates.view; assignmentOpen(); }); await expect(page.getByRole('button', { name: 'Add advisor', exact: true })).toBeEnabled();
    await page.evaluate(() => assignmentState.release.view()); await expect(reason(page)).toHaveValue(''); await expect(refresh(page)).toBeEnabled(); expect(f.errors).toEqual([]);
});

for (const denied of [false, true]) {
    test(`${denied ? 'denied' : 'authorized'} support history return revalidates current scope before restoring a proposal`, async ({ page }) => {
        const f = await fixture(page, { stage: 'draft' }); await page.evaluate(() => { assignmentState.verify = true; }); await refresh(page).click();
        await page.getByRole('button', { name: 'Check advisor assignment history', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Back to record', exact: true })).toBeVisible();
        await expect(page.getByRole('button', { name: 'Run history check', exact: true })).toBeEnabled();
        if (denied) {
            await page.evaluate(() => { assignmentState.faults.checkHistory = 403; }); await page.getByRole('button', { name: 'Refresh previous checks', exact: true }).click();
            await expect(page.getByRole('region', { name: 'Previous history checks', exact: true })).toHaveCount(0);
        }
        await page.getByRole('button', { name: 'Back to record', exact: true }).click();
        if (denied) await expect(reason(page)).toHaveValue(''); else await retained(page);
        expect(f.errors).toEqual([]);
    });
}
test('support history cannot restore a retained proposal after page exit', async ({ page }) => {
    await fixture(page, { stage: 'draft' }); await page.evaluate(() => { assignmentState.verify = true; }); await refresh(page).click();
    await page.getByRole('button', { name: 'Check advisor assignment history', exact: true }).click();
    const before = await page.evaluate(() => assignmentState.calls.length);
    await page.evaluate(() => window.dispatchEvent(new Event('pagehide')));
    await expect(page.getByRole('button', { name: 'Back to record', exact: true })).toHaveCount(0); await expect(reason(page)).toHaveCount(0);
    expect(await page.evaluate(() => assignmentState.calls.length)).toBe(before);
});
