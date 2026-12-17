'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture,names } = require('./support/appointment-recovery-fixture.cjs');
const message = page => page.getByLabel('Appointment details or reason visible to the student',{exact:true});
const save = (page,action) => page.getByRole('button',{name:action === 'schedule' ? 'Save appointment' : 'Save appointment change',exact:true});
const retry = page => page.getByRole('button',{name:'Retry original request',exact:true});
const refresh = page => page.getByRole('button',{name:'Refresh appointments',exact:true});
for (const action of Object.keys(names)) {
    test(`${action} recovers exact accepted command through lost reply and failed current read`,async ({page}) => {
        const f = await fixture(page,action);
        await page.evaluate(() => { appointmentState.lost = true; }); await save(page,action).click(); await expect(retry(page)).toBeEnabled();
        await expect(message(page)).toBeDisabled(); await expect(refresh(page)).toBeDisabled();
        await page.locator('#other').dispatchEvent('click'); expect(await page.evaluate(() => appointmentState.switched)).toBe(false);
        await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible();
        await page.evaluate(() => { appointmentState.faults.list = 409; }); await retry(page).click();
        await expect(page.locator('.advising-appointments')).toContainText('action was saved'); await expect(retry(page)).toBeEnabled();
        await page.evaluate(() => { delete appointmentState.faults.list; }); await retry(page).press('Enter'); await expect(retry(page)).toBeHidden();
        const commands = await page.evaluate(() => appointmentState.calls.filter(call => call.stage === 'write').map(call => call.body));
        expect(commands).toHaveLength(3); expect(commands[1]).toEqual(commands[0]); expect(commands[2]).toEqual(commands[0]);
        expect(await page.evaluate(() => Object.keys(appointmentState.receipts))).toHaveLength(1); expect(f.errors).toEqual([]);
    });
    test(`${action} requires current revision after refusal and keeps the complete proposal through failed refresh`,async ({page}) => {
        const f = await fixture(page,action);
        await page.evaluate(() => { appointmentState.faults.write = 409; }); await save(page,action).click(); await expect(save(page,action)).toBeDisabled();
        await page.evaluate(() => { appointmentState.faults.list = 503; }); await refresh(page).click(); await expect(save(page,action)).toBeDisabled();
        await expect(message(page)).toHaveValue('Fictional retained appointment proposal.');
        await page.evaluate(() => { delete appointmentState.faults.list; delete appointmentState.faults.write; appointmentState.items.forEach(item => appointmentState.advance(item, 3)); });
        await refresh(page).click(); await expect(save(page,action)).toBeEnabled();
        if (['schedule','reschedule'].includes(action)) { await expect(page.getByLabel('Starts at',{exact:true})).toHaveValue('2026-12-07T11:00'); await expect(page.getByLabel('Ends at',{exact:true})).toHaveValue('2026-12-07T11:30'); }
        await save(page,action).click(); await expect(retry(page)).toBeHidden();
        const writes = await page.evaluate(() => appointmentState.calls.filter(call => call.stage === 'write').map(call => call.body));
        expect(writes).toHaveLength(2); if (action !== 'schedule') { expect(writes[1].version).toBe(3); expect(writes[1].operation_id).not.toBe(writes[0].operation_id); }
        expect(f.errors).toEqual([]);
    });
}
for (const owner of [false,true]) for (const stage of ['list','write','current']) for (const status of [403,404]) test(`${owner ? 'owner' : 'staff'} ${stage} ${status} clears private facts and draft`,async ({page}) => {
    const f = await fixture(page,owner ? 'cancel' : 'reschedule',owner,true);
    if (stage === 'current') await page.evaluate(status => { appointmentState.faults.list = status; },status);
    else await page.evaluate(({stage,status}) => { appointmentState.faults[stage] = status; },{stage,status});
    if (stage === 'list') await refresh(page).click(); else await save(page,'cancel').click();
    await expect(page.locator('.advising-appointments')).toContainText('Appointment access is unavailable');
    await expect(message(page)).toHaveCount(0); await expect(page.locator('body')).not.toContainText('Fictional original appointment instructions'); expect(f.errors).toEqual([]);
});
for (const action of ['reschedule','held','correct_no_show','schedule']) test(`${action} stays an unsent original action after scope or status changes`,async ({page}) => {
    await fixture(page,action); await page.evaluate(() => { appointmentState.faults.write = 409; }); await save(page,action).click();
    await page.evaluate(action => { delete appointmentState.faults.write; if (action === 'schedule') appointmentState.canSchedule = false;
        else if (action === 'reschedule' || action === 'held') appointmentState.cancelOnly = true;
        else appointmentState.advance(appointmentState.items[0], 2); },action);
    await refresh(page).click(); await expect(message(page)).toHaveValue('Fictional retained appointment proposal.'); await expect(save(page,action)).toBeDisabled();
    await expect(page.locator('.advising-appointments')).toContainText('original appointment action is no longer available');
    page.once('dialog',d => d.accept()); await page.getByRole('button',{name:'Keep appointment unchanged',exact:true}).click(); await expect(message(page)).toHaveCount(0);
    expect(await page.evaluate(() => appointmentState.calls.filter(call => call.stage === 'write').length)).toBe(1);
});
for (const stage of ['list','write','current']) test(`late ${stage} reply after replacement cannot restore an appointment or issue another request`,async ({page}) => {
    const f = await fixture(page,'reschedule');
    await page.evaluate(stage => { appointmentState.pause(stage === 'current' ? 'list' : stage); },stage);
    if (stage === 'list') await refresh(page).click(); else await save(page,'reschedule').click();
    await expect.poll(() => page.evaluate(stage => appointmentState.calls.filter(call => call.stage === (stage === 'current' ? 'list' : stage)).length,stage)).toBeGreaterThan(stage === 'write' ? 0 : 1);
    const before = await page.evaluate(() => appointmentState.calls.length);
    await page.locator('#appointments').evaluate(e => e.replaceChildren(Object.assign(document.createElement('p'),{textContent:'Fictional replacement pursuit.'})));
    await page.evaluate(stage => appointmentState.release[stage === 'current' ? 'list' : stage](),stage);
    await expect(page.locator('#appointments')).toHaveText('Fictional replacement pursuit.'); expect(await page.evaluate(() => appointmentState.calls.length)).toBe(before); expect(f.errors).toEqual([]);
});
test('selected appointment identity mismatch clears instead of showing another appointment',async ({page}) => {
    await fixture(page,'cancel',true,true); await page.evaluate(() => { appointmentState.mismatch = true; }); await refresh(page).click();
    await expect(message(page)).toHaveCount(0); await expect(page.locator('.advising-appointments')).toContainText('Appointment access is unavailable');
});
test('page exit clears pending state and detached save cannot target a later draft',async ({page}) => {
    await fixture(page); await page.evaluate(() => { window.oldForm = document.querySelector('.advising-appointments form'); });
    page.once('dialog',d => d.accept()); await page.getByRole('button',{name:'Keep appointment unchanged',exact:true}).click();
    await page.getByRole('button',{name:'Schedule an appointment',exact:true}).click();
    await page.evaluate(() => oldForm.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));
    expect(await page.evaluate(() => appointmentState.calls.filter(call => call.stage === 'write'))).toEqual([]);
    await page.getByLabel('Starts at',{exact:true}).fill('2026-12-07T11:00'); await page.getByLabel('Ends at',{exact:true}).fill('2026-12-07T11:30'); await message(page).fill('Fictional next draft.'); await page.evaluate(() => { appointmentState.lost = true; }); await save(page,'schedule').click(); await expect(retry(page)).toBeEnabled();
    await page.evaluate(() => { window.oldRetry = [...document.querySelectorAll('button')].find(e => e.textContent.includes('Retry original')); window.dispatchEvent(new Event('pagehide')); oldRetry.click(); });
    await expect(page.locator('.advising-appointments')).toBeEmpty(); expect(await page.evaluate(() => appointmentState.calls.filter(call => call.stage === 'write').length)).toBe(1);
});
for (const owner of [false,true]) test(`${owner ? 'owner' : 'staff'} recovery supports actual doubled text, narrow reflow and keyboard access`,async ({page}) => {
    const f = await fixture(page,owner ? 'cancel' : 'schedule',owner,owner);
    await page.evaluate(() => { appointmentState.faults.list = 409; }); await save(page,owner ? 'cancel' : 'schedule').click(); await expect(retry(page)).toBeEnabled();
    await page.setViewportSize({width:320,height:1100}); const font = await retry(page).evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    const root = await page.locator('html').evaluate(e => parseFloat(getComputedStyle(e).fontSize));
    await page.locator('html').evaluate((e,n) => e.style.setProperty('font-size',`${n*2}px`,'important'),root);
    await expect.poll(() => retry(page).evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(font*2);
    expect((await new AxeBuilder({page}).include('.advising-appointments').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('.advising-appointments').evaluate(e => e.scrollWidth <= e.clientWidth+1)).toBe(true);
    await retry(page).scrollIntoViewIfNeeded(); await retry(page).focus(); await page.screenshot({path:`/tmp/etsis-appointment-${owner ? 'owner' : 'staff'}-recovery.png`});
    await page.evaluate(() => { delete appointmentState.faults.list; }); await retry(page).press('Enter'); await expect(retry(page)).toBeHidden(); expect(f.errors).toEqual([]);
});

test('an older appointment action retains its original cursor through required-read recovery and failed paging does not advance',async ({page}) => {
    await fixture(page,'reschedule'); page.once('dialog',d => d.accept()); await page.getByRole('button',{name:'Keep appointment unchanged',exact:true}).click();
    await page.evaluate(() => { appointmentState.faults.list = 503; }); await page.getByRole('button',{name:'More appointments',exact:true}).click();
    await expect(page.getByRole('button',{name:'Previous appointments',exact:true})).toBeHidden();
    await page.evaluate(() => { delete appointmentState.faults.list; }); await page.getByRole('button',{name:'More appointments',exact:true}).click();
    await page.getByRole('button',{name:'Cancel appointment',exact:true}).click(); await message(page).fill('Fictional older page cancellation.');
    await page.evaluate(() => { appointmentState.faults.list = 409; }); await save(page,'cancel').click(); await expect(retry(page)).toBeEnabled();
    await page.evaluate(() => { delete appointmentState.faults.list; }); await retry(page).click(); await expect(retry(page)).toBeHidden();
    const calls = await page.evaluate(() => appointmentState.calls); expect(calls.filter(call => call.stage === 'write').map(call => call.body.appointment_id)).toEqual(['older','older']);
    expect(calls.at(-1).body).toEqual({finished:false,after:'original'}); await expect(page.getByRole('button',{name:'Previous appointments',exact:true})).toBeVisible();
});

test('the full retained seventeen-entry appointment history remains readable',async ({page}) => {
    await fixture(page,'cancel',true,true); await page.evaluate(() => { appointmentState.advance(appointmentState.items[0], 16, true); });
    await refresh(page).click(); await page.getByText('Appointment changes',{exact:true}).click(); await expect(page.locator('.advising-appointments')).toContainText('Fictional retained observation 17.');
});
test('a malformed time packet clears private appointment context',async ({page}) => {
    await fixture(page,'reschedule');
    await page.evaluate(() => { appointmentState.items[0].time = null; }); await refresh(page).click(); await expect(message(page)).toHaveCount(0);
    await expect(page.locator('.advising-appointments')).toContainText('Appointment access is unavailable');
});
test('ordinary refresh preserves proposed wording and time while using the current operation and revision',async ({page}) => {
    await fixture(page,'reschedule'); await page.evaluate(() => { appointmentState.advance(appointmentState.items[0], 4); }); await refresh(page).click();
    await expect(message(page)).toHaveValue('Fictional retained appointment proposal.'); await expect(page.getByLabel('Starts at',{exact:true})).toHaveValue('2026-12-07T11:00');
    await save(page,'reschedule').click();
    expect(await page.evaluate(() => appointmentState.calls.find(call => call.stage === 'write').body.version)).toBe(4);
});

for (const field of ['foreignStudent', 'foreignPursuit', 'wrongFilter', 'wrongPage', 'wrongSelection', 'wrongNext']) {
    test('appointment list refuses a different context before displaying private details ' + field, async ({page}) => {
        const f = await fixture(page, 'cancel', true, true);
        await page.evaluate(key => { window.appointmentState[key] = true; }, field);
        await refresh(page).click();
        await expect(message(page)).toHaveCount(0);
        await expect(page.locator('.advising-appointments')).toContainText('Appointment access is unavailable');
        expect(await page.evaluate(() => appointmentState.calls.filter(call => call.stage === 'write'))).toEqual([]);
        expect(f.errors).toEqual([]);
    });
}

for (const [field, value] of [['id', 'other'], ['version', 9], ['status', 'held']]) {
    test('appointment save with an unexpected ' + field + ' requires recovery of the same action', async ({page}) => {
        const f = await fixture(page, 'reschedule');
        await page.evaluate(([key, replacement]) => {
            appointmentState.replyOverride = { [key]: replacement };
        }, [field, value]);
        await save(page, 'reschedule').press('Enter');
        await expect(retry(page)).toBeEnabled();
        await expect(message(page)).toBeDisabled();
        await page.evaluate(() => { delete appointmentState.replyOverride; });
        await retry(page).press('Enter');
        await expect(retry(page)).toBeHidden();
        const writes = await page.evaluate(() => appointmentState.calls.filter(call => call.stage === 'write'));
        expect(writes).toHaveLength(2);
        expect(writes[1].body).toEqual(writes[0].body);
        expect(await page.evaluate(() => Object.keys(appointmentState.receipts))).toHaveLength(1);
        expect(f.errors).toEqual([]);
    });
}
