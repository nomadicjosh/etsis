'use strict';
const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture}=require('./support/self-booking-fixture.cjs');
const confirm=page=>page.getByRole('button',{name:'Confirm booking',exact:true});
const retry=page=>page.getByRole('button',{name:'Retry original request',exact:true});
const refresh=page=>page.getByRole('button',{name:'Refresh booking choices',exact:true});
for(const failure of [409,422,503])test(`exact booking survives a lost accepted reply and required current read ${failure}`,async({page})=>{
    const f=await fixture(page,'confirm',true);await page.evaluate(()=>{bookingState.lost=true;});await confirm(page).click();await expect(retry(page)).toBeEnabled();
    await expect(page.getByLabel('Availability date',{exact:true})).toBeDisabled();await expect(page.getByRole('button',{name:'Keep choosing',exact:true})).toBeDisabled();
    await page.locator('#other').dispatchEvent('click');expect(await page.evaluate(()=>bookingState.switched)).toBe(false);await page.keyboard.press('Escape');await expect(page.getByRole('dialog')).toBeVisible();
    await page.evaluate(status=>{bookingState.faults.current=status;},failure);await retry(page).click();await expect(page.locator('.advising-booking')).toContainText('booking was accepted');await expect(retry(page)).toBeEnabled();
    await page.evaluate(()=>{delete bookingState.faults.current;});await retry(page).press('Enter');await expect(retry(page)).toBeHidden();
    const calls=await page.evaluate(()=>bookingState.calls);const writes=calls.filter(c=>c.stage==='write');expect(writes).toHaveLength(3);expect(writes[1].body).toEqual(writes[0].body);expect(writes[2].body).toEqual(writes[0].body);
    expect(calls.filter(c=>c.stage==='current').map(c=>c.body)).toEqual([{appointment_id:writes[0].body.appointment_id},{appointment_id:writes[0].body.appointment_id}]);
    expect(await page.evaluate(()=>Object.keys(bookingState.receipts))).toHaveLength(1);expect(f.errors).toEqual([]);
});
for(const failure of [409,410,422])test(`a definite ${failure} refusal requires freshly loaded and explicitly selected offered time`,async({page})=>{
    const f=await fixture(page);await page.evaluate(status=>{bookingState.faults.write=status;},failure);await confirm(page).click();await expect(confirm(page)).toBeDisabled();
    await page.evaluate(()=>{bookingState.faults.slots=503;});await refresh(page).click();await expect(confirm(page)).toBeDisabled();
    await expect(page.locator('.advising-booking')).toContainText('Fictional private offered instructions.');
    await page.evaluate(()=>{delete bookingState.faults.write;delete bookingState.faults.slots;bookingState.blocked=true;});await page.getByRole('button',{name:'Keep choosing',exact:true}).click();
    await expect(page.getByRole('button',{name:'Choose this time · 13:00 – 13:30',exact:true})).toHaveCount(0);await expect(confirm(page)).toHaveCount(0);
    await page.getByRole('button',{name:'Choose this time · 13:30 – 14:00',exact:true}).click();await confirm(page).click();
    await expect(page.locator('.advising-booking')).toContainText('Your appointment is booked.');const writes=await page.evaluate(()=>bookingState.calls.filter(c=>c.stage==='write').map(c=>c.body));
    expect(writes).toHaveLength(2);expect(writes[1].appointment_id).not.toBe(writes[0].appointment_id);expect(writes[1].start).toBe('2026-12-06T13:30');expect(f.errors).toEqual([]);
});
for(const stage of ['initial','windows','slots','write','current'])for(const status of [403,404])test(`${stage} ${status} clears private source and original command`,async({page})=>{
    const f=await fixture(page,stage==='initial'?'initial':stage==='windows'?'initial':stage==='slots'?'windows':'confirm');
    await page.evaluate(({stage,status})=>{bookingState.faults[stage]=status;},{stage,status});
    if(stage==='write'||stage==='current')await confirm(page).click();else if(stage==='slots')await page.getByRole('button',{name:'View available times',exact:true}).click();
    else if(stage==='windows'){await page.getByLabel('Availability date',{exact:true}).fill('2026-12-06');await page.getByRole('button',{name:'Find availability',exact:true}).click();}else {await page.getByLabel('Availability date',{exact:true}).fill('');await refresh(page).click();}
    await expect(page.locator('.advising-booking')).toContainText('availability access is unavailable');await expect(page.locator('body')).not.toContainText('Fictional private offered instructions');await expect(retry(page)).toHaveCount(0);
    await page.getByRole('button',{name:'Back to appointments',exact:true}).click();expect(await page.evaluate(()=>bookingState.returned)).toBe(true);expect(f.errors).toEqual([]);
});
for(const stage of ['windows','slots','write','current'])test(`late ${stage} response cannot restore an exited booking or issue follow-up reads`,async({page})=>{
    const f=await fixture(page,stage==='windows'?'initial':stage==='slots'?'windows':'confirm');await page.evaluate(stage=>bookingState.pause(stage),stage);
    if(stage==='windows'){await page.getByLabel('Availability date',{exact:true}).fill('2026-12-06');await page.getByRole('button',{name:'Find availability',exact:true}).click();}
    else if(stage==='slots')await page.getByRole('button',{name:'View available times',exact:true}).click();else await confirm(page).click();
    await expect.poll(()=>page.evaluate(stage=>bookingState.calls.filter(c=>c.stage===stage).length,stage)).toBe(1);
    const before=await page.evaluate(()=>bookingState.calls.length);await page.evaluate(()=>window.dispatchEvent(new Event('pagehide')));await page.evaluate(stage=>bookingState.release[stage](),stage);
    await expect(page.locator('.advising-booking')).toBeEmpty();expect(await page.evaluate(()=>bookingState.calls.length)).toBe(before);expect(f.errors).toEqual([]);
});
for(const stage of ['windows','slots'])test(`changed date discards a delayed ${stage} read and keeps no stale opening control`,async({page})=>{
    await fixture(page,stage==='windows'?'initial':'windows');await page.evaluate(stage=>bookingState.pause(stage),stage);
    if(stage==='windows'){await page.getByLabel('Availability date',{exact:true}).fill('2026-12-06');await page.getByRole('button',{name:'Find availability',exact:true}).click();}else await page.getByRole('button',{name:'View available times',exact:true}).click();
    await page.getByLabel('Availability date',{exact:true}).fill('2026-12-07');await page.evaluate(stage=>bookingState.release[stage](),stage);
    await expect(page.locator('.advising-booking')).not.toContainText('Fictional private offered instructions.');await expect(page.getByRole('button',{name:/Choose this time/})).toHaveCount(0);
});
for(const source of ['capacity','noHosts'])test(`${source} refresh removes an obsolete booking choice without another command`,async({page})=>{
    await fixture(page);await page.evaluate(source=>{bookingState.faults.write=409;bookingState[source]=true;},source);await confirm(page).click();await refresh(page).click();
    await expect(confirm(page)).toHaveCount(0);await expect(page.getByRole('button',{name:/Choose this time/})).toHaveCount(0);expect(await page.evaluate(()=>bookingState.calls.filter(c=>c.stage==='write').length)).toBe(1);
});
for(const stage of ['slots','current'])test(`mismatched ${stage} identity clears private details`,async({page})=>{
    await fixture(page,stage==='slots'?'windows':'confirm');await page.evaluate(()=>{bookingState.mismatch=true;});if(stage==='slots')await page.getByRole('button',{name:'View available times',exact:true}).click();else await confirm(page).click();
    await expect(page.locator('.advising-booking')).toContainText('availability access is unavailable');await expect(page.locator('body')).not.toContainText('Fictional private offered instructions.');
});
test('accepted original booking recovery presents a later cancellation as the current state',async({page})=>{
    await fixture(page);await page.evaluate(()=>{bookingState.lost=true;});await confirm(page).click();await expect(retry(page)).toBeEnabled();await page.evaluate(()=>{bookingState.currentStatus='cancelled';});await retry(page).click();
    await expect(page.getByRole('region',{name:'Current booked appointment',exact:true})).toContainText('Cancelled');await expect(confirm(page)).toHaveCount(0);
});
test('unconfirmed choice requires leave confirmation and a detached old confirmation cannot write after fresh selection',async({page})=>{
    await fixture(page);page.once('dialog',d=>d.dismiss());await page.getByRole('button',{name:'Back to appointments',exact:true}).click();await expect(confirm(page)).toBeVisible();
    await page.evaluate(()=>{window.oldConfirm=document.querySelector('[data-booking-confirm]');});await page.getByRole('button',{name:'Keep choosing',exact:true}).click();
    await page.getByRole('button',{name:'Choose this time · 13:30 – 14:00',exact:true}).click();await page.evaluate(()=>oldConfirm.click());expect(await page.evaluate(()=>bookingState.calls.filter(c=>c.stage==='write'))).toEqual([]);
    page.once('dialog',d=>d.accept());await page.getByRole('button',{name:'Back to appointments',exact:true}).click();await expect(page.locator('.advising-booking')).toBeEmpty();
});
test('recovery supports actual doubled text, measured narrow reflow and keyboard focus',async({page})=>{
    const f=await fixture(page);await page.evaluate(()=>{bookingState.faults.current=409;});await confirm(page).click();await expect(retry(page)).toBeEnabled();
    await page.setViewportSize({width:320,height:1100});const font=await retry(page).evaluate(e=>parseFloat(getComputedStyle(e).fontSize));const root=await page.locator('html').evaluate(e=>parseFloat(getComputedStyle(e).fontSize));
    await page.locator('html').evaluate((e,n)=>e.style.setProperty('font-size',`${n*2}px`,'important'),root);await expect.poll(()=>retry(page).evaluate(e=>parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(font*2);
    expect((await new AxeBuilder({page}).include('.advising-booking').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);expect(await page.locator('.advising-booking').evaluate(e=>e.scrollWidth<=e.clientWidth+1)).toBe(true);
    await retry(page).scrollIntoViewIfNeeded();await retry(page).focus();await page.screenshot({path:'/tmp/etsis-self-booking-recovery.png'});await page.evaluate(()=>{delete bookingState.faults.current;});await retry(page).press('Enter');await expect(retry(page)).toBeHidden();expect(f.errors).toEqual([]);
});

test('a date entered during initial advisor loading remains usable when context arrives',async({page})=>{
    const f=await fixture(page,'waiting');await page.getByLabel('Availability date',{exact:true}).fill('2026-12-06');await page.evaluate(()=>bookingState.release.initial());
    await expect(page.getByRole('button',{name:'Find availability',exact:true})).toBeEnabled();await expect(page.getByLabel('Availability date',{exact:true})).toHaveValue('2026-12-06');
    await page.getByRole('button',{name:'Find availability',exact:true}).click();await expect(page.getByRole('button',{name:'View available times',exact:true})).toBeVisible();expect(f.errors).toEqual([]);
});

test('a confirmation detached during its click cannot issue a booking command',async({page})=>{
    await fixture(page);await page.evaluate(()=>{const control=document.querySelector('[data-booking-confirm]');control.click();control.closest('article').remove();});
    expect(await page.evaluate(()=>bookingState.calls.filter(call=>call.stage==='write'))).toEqual([]);
});

test('booking recovery clears a current appointment with a different original time', async ({ page }) => {
    await fixture(page);
    await page.evaluate(() => {
        bookingState.lost = true;
        bookingState.wrongHistory = true;
    });
    await confirm(page).press('Enter');
    await expect(retry(page)).toBeEnabled();
    await retry(page).press('Enter');
    await expect(page.locator('.advising-booking')).not.toContainText('Fictional current appointment details.');
    await expect(retry(page)).toHaveCount(0);
    expect(await page.evaluate(() => Object.keys(bookingState.receipts))).toHaveLength(1);
});
