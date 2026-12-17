const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/checkin-recovery-fixture.cjs');
const region = page => page.getByRole('region', { name: 'Advising check-ins', exact: true });
const button = (page, name) => region(page).getByRole('button', { name, exact: true });
const calls = (page, stage) => page.evaluate(stage => window.checkinState.calls.filter(call => call.stage === stage), stage);
const actions = [['record', false, 'Save check-in'], ['respond', true, 'Send response'], ['close', false, 'Save follow-up outcome'], ['cancel', false, 'Save follow-up outcome']];
for (const [action, owner, label] of actions) for (const failure of ['lost reply', 'current conflict']) test(`${action} preserves its original command through ${failure}`, async ({ page }) => {
    const f = await fixture(page, action, owner); await page.evaluate(failure => { if (failure === 'lost reply') window.checkinState.lost = true;
        else window.checkinState.faults.list = 409; }, failure); await button(page, label).click();
    const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled(); await expect(button(page, 'Refresh check-ins')).toBeDisabled();
    await expect(button(page, 'Finished check-ins')).toBeDisabled(); await page.getByRole('button', { name: 'Another pursuit', exact: true }).dispatchEvent('click');
    expect(await page.evaluate(() => window.checkinState.switched)).toBe(false); const url = page.url(); await page.getByRole('link', { name: 'Another workflow' }).dispatchEvent('click'); expect(page.url()).toBe(url);
    expect(await page.evaluate(() => { const e = new Event('beforeunload', { cancelable: true }); dispatchEvent(e); return e.defaultPrevented; })).toBe(true);
    if (!owner) { await page.keyboard.press('Escape'); await expect(retry).toBeVisible(); }
    await page.evaluate(() => { window.checkinState.faults = {}; }); await retry.press('Enter'); await expect(retry).toBeHidden();
    const writes = await calls(page, 'write'); expect(writes).toHaveLength(2); expect(writes[1]).toEqual(writes[0]);
    expect(await page.evaluate(() => Object.keys(window.checkinState.receipts).length)).toBe(1); expect(f.errors).toEqual([]);
});
for (const [action, owner, label] of actions) for (const code of [409, 422]) test(`${action} refusal ${code} retains its full draft through failed fresh reads`, async ({ page }) => {
    const f = await fixture(page, action, owner); await page.evaluate(code => { window.checkinState.faults.write = code; }, code); await button(page, label).click();
    await expect(region(page)).toContainText('Your draft is retained'); await expect(button(page, label)).toBeDisabled();
    await page.evaluate(() => { window.checkinState.faults.list = 503; }); await button(page, 'Refresh check-ins').click();
    await expect(button(page, label)).toBeDisabled();
    await page.evaluate(() => { const s = window.checkinState; s.faults = {}; s.newId = 'fresh-record'; if (s.items[0]) s.items[0].version = 1; });
    await button(page, 'Refresh check-ins').click(); await expect(button(page, label)).toBeEnabled();
    if (action === 'record') { await expect(page.getByLabel('Held on', { exact: true })).toHaveValue('2026-12-04');
        await expect(page.getByLabel('Follow-up due (optional)', { exact: true })).toHaveValue('2026-12-10');
        await expect(page.getByLabel('Private advising note (optional)', { exact: true })).toHaveValue('Fictional retained private check-in note.'); }
    else await expect(page.getByLabel(owner ? 'Your response' : 'Outcome visible to the student', { exact: true })).toHaveValue('Fictional retained response or outcome.');
    await button(page, label).click(); await expect(button(page, 'Retry original request')).toBeHidden();
    const writes = await calls(page, 'write'); expect(writes).toHaveLength(2);
    expect(writes[1].body).toEqual({ ...writes[0].body, ...(action === 'record' ? { checkin_id: 'fresh-record' } : { version: 1 }) }); expect(f.errors).toEqual([]);
});
for (const owner of [false, true]) for (const phase of ['read', 'write', 'current']) for (const code of [403, 404]) test(`${owner ? 'owner' : 'staff'} ${phase} denial ${code} clears private values and commands`, async ({ page }) => {
    const f = await fixture(page, owner ? 'respond' : 'record', owner);
    await page.evaluate(({ phase, code }) => { window.checkinState.faults[phase === 'write' ? 'write' : 'list'] = code; }, { phase, code });
    await button(page, phase === 'read' ? 'Refresh check-ins' : owner ? 'Send response' : 'Save check-in').click();
    await expect(region(page).getByRole('alert')).toContainText('details have been cleared'); await expect(region(page).getByRole('alert')).toBeFocused();
    await expect(region(page).getByRole('textbox')).toHaveCount(0); await expect(region(page)).not.toContainText('Fictional retained'); await expect(region(page)).not.toContainText('upstream');
    expect(await page.evaluate(() => !!document.querySelector('[data-private-confirmation-pending]'))).toBe(false); expect(f.errors).toEqual([]);
});
for (const owner of [false, true]) for (const stage of ['list', 'write', 'current']) test(`${owner ? 'owner' : 'staff'} late ${stage} cannot restore a replaced private task`, async ({ page }) => {
    const f = await fixture(page, owner ? 'respond' : 'record', owner), gate = stage === 'write' ? 'write' : 'list';
    const before = (await calls(page, gate)).length; await page.evaluate(gate => window.checkinState.pause(gate), gate);
    await button(page, stage === 'list' ? 'Refresh check-ins' : owner ? 'Send response' : 'Save check-in').click();
    await expect.poll(() => calls(page, gate).then(rows => rows.length)).toBeGreaterThan(before); const reads = (await calls(page, 'list')).length;
    await page.locator('#checkins').evaluate(e => e.replaceChildren()); await page.evaluate(gate => window.checkinState.release[gate](), gate);
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(page.locator('#checkins')).toBeEmpty(); expect(await calls(page, 'list')).toHaveLength(reads); expect(f.errors).toEqual([]);
});
test('a refused close never adopts cancellation after the student account link changes', async ({ page }) => {
    const f = await fixture(page, 'close'); await page.evaluate(() => { window.checkinState.faults.write = 409; window.checkinState.items[0].owner_changed = true; });
    await button(page, 'Save follow-up outcome').click(); await page.evaluate(() => { window.checkinState.faults = {}; }); await button(page, 'Refresh check-ins').click();
    await expect(page.getByLabel('Unsent check-in wording', { exact: true })).toHaveValue('Fictional retained response or outcome.');
    await expect(button(page, 'Save follow-up outcome')).toHaveCount(0); expect(await calls(page, 'write')).toHaveLength(1);
    page.once('dialog', dialog => dialog.accept()); await button(page, 'Discard this draft').click();
    await expect(page.getByLabel('Outcome type', { exact: true })).toHaveValue('cancel'); await expect(page.getByLabel('Outcome visible to the student', { exact: true })).toHaveValue(''); expect(f.errors).toEqual([]);
});
test('a selected check-in that closes elsewhere retains the refused owner wording without another response control', async ({ page }) => {
    const f = await fixture(page, 'respond', true, true); await page.evaluate(() => { const s = window.checkinState; s.faults.write = 409;
        s.items[0].status = 'closed'; s.items[0].resolution = 'Fictional separately accepted outcome.'; });
    await button(page, 'Send response').click(); await page.evaluate(() => { window.checkinState.faults = {}; }); await button(page, 'Refresh check-ins').click();
    await expect(region(page)).toContainText('Fictional separately accepted outcome.'); await expect(page.getByLabel('Unsent check-in wording')).toHaveValue('Fictional retained response or outcome.');
    await expect(button(page, 'Send response')).toHaveCount(0); expect(await calls(page, 'write')).toHaveLength(1); expect(f.errors).toEqual([]);
});
test('a current pursuit that cannot record keeps the refused private creation draft visible and disabled', async ({ page }) => {
    const f = await fixture(page); await page.evaluate(() => { window.checkinState.faults.write = 409; window.checkinState.canRecord = false; });
    await button(page, 'Save check-in').click(); await page.evaluate(() => { window.checkinState.faults = {}; }); await button(page, 'Refresh check-ins').click();
    await expect(page.getByLabel('Private advising note (optional)')).toHaveValue('Fictional retained private check-in note.');
    await expect(page.getByLabel('Private advising note (optional)')).toBeDisabled(); await expect(button(page, 'Save check-in')).toBeDisabled(); expect(f.errors).toEqual([]);
});
for (const mismatch of ['selected identity', 'private owner field']) test(`${mismatch} clears an unverified private current packet`, async ({ page }) => {
    const f = await fixture(page, 'respond', true, true); await page.evaluate(mismatch => { window.checkinState[mismatch === 'selected identity' ? 'mismatch' : 'leakPrivate'] = true; }, mismatch);
    await button(page, 'Refresh check-ins').click(); await expect(region(page).getByRole('alert')).toContainText('details have been cleared'); await expect(region(page).getByRole('textbox')).toHaveCount(0); expect(f.errors).toEqual([]);
});
for (const owner of [false, true]) test(`${owner ? 'owner response' : 'private record'} page exit clears recovery state and blocks an old retry`, async ({ page }) => {
    const f = await fixture(page, owner ? 'respond' : 'record', owner); await page.evaluate(() => { window.checkinState.lost = true; });
    await button(page, owner ? 'Send response' : 'Save check-in').click(); const old = await button(page, 'Retry original request').elementHandle();
    await page.evaluate(() => dispatchEvent(new Event('pagehide'))); await old.evaluate(e => e.click());
    await expect(region(page)).toBeEmpty(); expect(await calls(page, 'write')).toHaveLength(1); expect(f.errors).toEqual([]);
});
test('a detached response form cannot submit after a current refresh', async ({ page }) => {
    const f = await fixture(page, 'respond', true); const old = await region(page).getByRole('group', { name: 'Check-in details' }).locator('form').elementHandle();
    await button(page, 'Refresh check-ins').click(); await expect(button(page, 'Refresh check-ins')).toBeEnabled();
    await old.evaluate(e => e.dispatchEvent(new Event('submit', { cancelable: true }))); expect(await calls(page, 'write')).toEqual([]); expect(f.errors).toEqual([]);
});
test('an accepted older-page response recovers its exact cursor and selected check-in', async ({ page }) => {
    const f = await fixture(page, 'respond', true); await button(page, 'Older check-ins').click();
    await expect(region(page)).toContainText('Fictional older student next step.'); await page.getByLabel('Your response', { exact: true }).fill('Fictional older-page response.');
    await page.evaluate(() => { window.checkinState.faults.list = 409; }); await button(page, 'Send response').click(); await expect(button(page, 'Retry original request')).toBeEnabled();
    await page.evaluate(() => { window.checkinState.faults = {}; }); await button(page, 'Retry original request').click(); await expect(button(page, 'Retry original request')).toBeHidden();
    expect((await calls(page, 'list')).slice(-2).every(call => call.body.after === 'original')).toBe(true);
    expect((await calls(page, 'write')).every(call => call.body.checkin_id === 'older')).toBe(true); expect(f.errors).toEqual([]);
});
for (const owner of [false, true]) test(`${owner ? 'owner' : 'staff'} recovery supports keyboard and actual doubled text at 320 pixels`, async ({ page }) => {
    const f = await fixture(page, owner ? 'respond' : 'record', owner); await page.evaluate(() => { window.checkinState.faults.list = 409; });
    await button(page, owner ? 'Send response' : 'Save check-in').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await page.setViewportSize({ width: 320, height: 1100 }); const initial = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    const root = await page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    await page.locator('html').evaluate((e, size) => e.style.setProperty('font-size', `${size * 2}px`, 'important'), root);
    await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(initial * 2);
    expect((await new AxeBuilder({ page }).include(owner ? 'main' : '#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await region(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true); await retry.scrollIntoViewIfNeeded();
    await page.screenshot({ path: `/tmp/etsis-checkin-${owner ? 'owner' : 'staff'}-recovery.png` }); await page.evaluate(() => { window.checkinState.faults = {}; }); await retry.press('Enter');
    await expect(retry).toBeHidden(); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

test('a discarded record form cannot submit into a deliberately opened new draft', async ({ page }) => {
    const f = await fixture(page); const old = await region(page).getByRole('group', { name: 'Check-in details' }).locator('form').elementHandle();
    page.once('dialog', dialog => dialog.accept()); await button(page, 'Discard this draft').click(); await button(page, 'Record a check-in').click();
    await old.evaluate(e => e.dispatchEvent(new Event('submit', { cancelable: true }))); expect(await calls(page, 'write')).toEqual([]);
    await expect(page.getByLabel('Next step visible to the student', { exact: true })).toHaveValue(''); expect(f.errors).toEqual([]);
});

for (const [code, message] of [
    [404, 'No saved check-in action was found'],
    [409, 'Your original submission is still held'],
]) test(`check-in receipt status ${code} keeps the original response guarded`, async ({ page }) => {
    const f = await fixture(page, 'respond', true);
    await page.evaluate(code => { window.checkinState.lost = true; window.checkinState.faults.receipt = code; }, code);
    await button(page, 'Send response').click();
    await button(page, 'Check saved check-in action').click();
    await expect(region(page)).toContainText(message);
    await expect(page.getByLabel('Your response', { exact: true })).toBeDisabled();
    await expect(button(page, 'Retry original request')).toBeEnabled();
    const writes = await calls(page, 'write'), reads = await calls(page, 'receipt');
    expect(writes).toHaveLength(1);
    expect(reads).toHaveLength(1);
    expect(reads[0].body).toEqual(writes[0].body);
    expect(f.errors).toEqual([]);
});

test('a mismatched check-in receipt cannot confirm or restore private follow-up', async ({ page }) => {
    const f = await fixture(page, 'respond', true);
    await page.evaluate(() => { window.checkinState.lost = true; window.checkinState.receiptData = {
        id: 'another-checkin', action: 'respond', status: 'responded', version: 1, recorded_at: '2026-12-05T10:00:00Z',
    }; });
    await button(page, 'Send response').click();
    await button(page, 'Check saved check-in action').click();
    await expect(region(page)).toContainText('details have been cleared');
    await expect(page.getByLabel('Your response', { exact: true })).toHaveCount(0);
    expect(await calls(page, 'write')).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

for (const field of ['foreignStudent', 'foreignPursuit', 'wrongFilter', 'wrongPage', 'wrongSelection', 'wrongNext']) {
    test('check-in list refuses a different context before displaying private details ' + field, async ({ page }) => {
        const f = await fixture(page, 'respond', true, true);
        await page.evaluate(key => { window.checkinState[key] = true; }, field);
        await button(page, 'Refresh check-ins').click();
        await expect(region(page).getByRole('alert')).toContainText('details have been cleared');
        await expect(region(page).getByRole('textbox')).toHaveCount(0);
        expect(await calls(page, 'write')).toEqual([]);
        expect(f.errors).toEqual([]);
    });
}

for (const [field, value] of [['id', 'other'], ['version', 2], ['status', 'closed']]) {
    test('student response with an unexpected ' + field + ' keeps the original check-in guarded', async ({ page }) => {
        const f = await fixture(page, 'respond', true);
        await page.evaluate(([key, replacement]) => {
            checkinState.replyOverride = { [key]: replacement };
        }, [field, value]);
        await button(page, 'Send response').press('Enter');
        const retry = button(page, 'Retry original request');
        await expect(retry).toBeEnabled();
        await expect(button(page, 'Refresh check-ins')).toBeDisabled();
        await page.evaluate(() => { delete checkinState.replyOverride; });
        await retry.press('Enter');
        await expect(retry).toBeHidden();
        const writes = await calls(page, 'write');
        expect(writes).toHaveLength(2);
        expect(writes[1].body).toEqual(writes[0].body);
        expect(await page.evaluate(() => Object.keys(checkinState.receipts))).toHaveLength(1);
        expect(f.errors).toEqual([]);
    });
}

for (const mismatch of ['student_id', 'pursuit_id', 'id', 'version', 'updated_at', 'recorded_at']) {
    test(`check-in comparison retries a failed read and clears a mismatched ${mismatch}`, async ({ page }) => {
        const f = await fixture(page, 'respond', true);
        await page.evaluate(() => {
            checkinState.lost = true;
            checkinState.receiptData = {
                id: 'original', action: 'respond', status: 'responded', version: 1, recorded_at: '2026-12-05T10:00:00Z',
            };
        });
        await button(page, 'Send response').press('Enter');
        await button(page, 'Check saved check-in action').press('Enter');
        const compare = button(page, 'Check current follow-up');
        await expect(compare).toBeEnabled();
        await page.evaluate(() => { checkinState.faults.receipt = 503; });
        await compare.press('Enter');
        await expect(region(page).getByRole('alert')).toContainText('Try again from the original action');
        await page.evaluate(key => {
            checkinState.faults = {};
            const receipt = checkinState.receiptData = { ...checkinState.receiptData };
            receipt.current = {
                id: 'original', student_id: 'student', pursuit_id: 'pursuit', status: 'closed',
                version: 2, updated_at: '2026-12-06T10:00:00Z',
            };
            if (key === 'recorded_at') receipt.recorded_at = '2026-12-04T10:00:00Z';
            else receipt.current[key] = key === 'version' ? 1 : key === 'updated_at' ? '2026-12-04T10:00:00Z' : 'other';
        }, mismatch);
        await compare.press('Enter');
        await expect(region(page)).toContainText('details have been cleared');
        await expect(compare).toHaveCount(0);
        expect(await calls(page, 'write')).toHaveLength(1);
        expect(f.errors).toEqual([]);
    });
}
