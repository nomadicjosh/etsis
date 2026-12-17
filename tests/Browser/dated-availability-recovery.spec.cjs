'use strict';
const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture}=require('./support/dated-availability-fixture.cjs');
const save=(page,action)=>page.getByRole('button',{name:action==='create'?'Save availability':'Confirm closure',exact:true});
const retry=page=>page.getByRole('button',{name:'Retry original request',exact:true});
const refresh=page=>page.getByRole('button',{name:'Refresh availability',exact:true});
const wording=(page,action)=>page.getByLabel(action==='create'?'Meeting instructions visible to students':'Reason for closing availability',{exact:true});
for(const portal of [false,true])for(const action of ['create','close']){
    for(const failure of [409,503])test(`${portal?'advisor':'office'} ${action} recovers one original accepted action through lost reply and current read ${failure}`,async({page})=>{
        const f=await fixture(page,action,portal);await page.evaluate(()=>{availabilityState.lost=true;});await save(page,action).click();await expect(retry(page)).toBeEnabled();
        await expect(wording(page,action)).toBeDisabled();await expect(refresh(page)).toBeDisabled();await page.locator('#other').dispatchEvent('click');expect(await page.evaluate(()=>availabilityState.switched)).toBe(false);
        await expect(page.getByRole('button',{name:'Back to advisor search',exact:true})).toBeDisabled();
        if(!portal){await page.keyboard.press('Escape');await expect(page.locator('#record-drawer')).toBeVisible();}
        await page.evaluate(status=>{availabilityState.faults.list=status;},failure);await retry(page).click();await expect(page.locator('.advising-availability')).toContainText('action was saved');await expect(retry(page)).toBeEnabled();
        await page.evaluate(()=>{delete availabilityState.faults.list;});await retry(page).press('Enter');await expect(retry(page)).toBeHidden();
        const writes=await page.evaluate(()=>availabilityState.calls.filter(c=>c.stage==='write').map(c=>c.body));expect(writes).toHaveLength(3);expect(writes[1]).toEqual(writes[0]);expect(writes[2]).toEqual(writes[0]);expect(await page.evaluate(()=>Object.keys(availabilityState.receipts))).toHaveLength(1);expect(f.errors).toEqual([]);
    });
    for(const failure of [409,422])test(`${portal?'advisor':'office'} ${action} refusal ${failure} retains full draft through failed current refresh`,async({page})=>{
        const f=await fixture(page,action,portal);await page.evaluate(status=>{availabilityState.faults.write=status;},failure);await save(page,action).click();await expect(save(page,action)).toBeDisabled();
        await page.evaluate(()=>{availabilityState.faults.list=503;});await refresh(page).click();await expect(save(page,action)).toBeDisabled();await expect(wording(page,action)).toHaveValue(action==='create'?'Fictional retained new offer instructions.':'Fictional retained closure reason.');
        await page.evaluate(()=>{delete availabilityState.faults.write;delete availabilityState.faults.list;availabilityState.newId='fresh-window';availabilityState.items.forEach(item=>item.version=3);});await refresh(page).click();await expect(save(page,action)).toBeEnabled();
        if(action==='create'){await expect(page.getByLabel('Availability starts at',{exact:true})).toHaveValue('2026-12-07T11:00');await expect(page.getByLabel('Availability ends at',{exact:true})).toHaveValue('2026-12-07T12:00');await expect(page.getByLabel('Minutes per appointment',{exact:true})).toHaveValue('20');}
        await save(page,action).click();await expect(retry(page)).toBeHidden();const writes=await page.evaluate(()=>availabilityState.calls.filter(c=>c.stage==='write').map(c=>c.body));expect(writes).toHaveLength(2);if(action==='create')expect(writes[1].window_id).toBe('fresh-window');else expect(writes[1].version).toBe(3);expect(f.errors).toEqual([]);
    });
}
for(const portal of [false,true])for(const stage of ['list','write','current'])for(const status of [403,404])test(`${portal?'advisor':'office'} ${stage} ${status} clears private windows and drafts`,async({page})=>{
    const f=await fixture(page,'close',portal);await page.evaluate(({stage,status})=>{availabilityState.faults[stage==='current'?'list':stage]=status;},{stage,status});
    if(stage==='list')await refresh(page).click();else await save(page,'close').click();await expect(page.locator('.advising-availability')).toContainText('availability access is unavailable');await expect(wording(page,'close')).toHaveCount(0);await expect(page.locator('body')).not.toContainText('Fictional original offered instructions.');
    await page.getByRole('button',{name:'Back to advisor search',exact:true}).click();expect(await page.evaluate(()=>availabilityState.returned)).toBe(true);expect(f.errors).toEqual([]);
});
for(const portal of [false,true])for(const stage of ['list','write','current'])test(`${portal?'advisor':'office'} late ${stage} reply cannot restore replaced availability or begin another request`,async({page})=>{
    const f=await fixture(page,'create',portal);await page.evaluate(stage=>availabilityState.pause(stage==='current'?'list':stage),stage);
    if(stage==='list')await refresh(page).click();else await save(page,'create').click();await expect.poll(()=>page.evaluate(stage=>availabilityState.calls.filter(c=>c.stage===(stage==='current'?'list':stage)).length,stage)).toBeGreaterThan(stage==='write'?0:1);
    const before=await page.evaluate(()=>availabilityState.calls.length);await page.locator('#availability').evaluate(e=>e.replaceChildren(Object.assign(document.createElement('p'),{textContent:'Fictional different advisor.'})));await page.evaluate(stage=>availabilityState.release[stage==='current'?'list':stage](),stage);
    await expect(page.locator('#availability')).toHaveText('Fictional different advisor.');expect(await page.evaluate(()=>availabilityState.calls.length)).toBe(before);expect(f.errors).toEqual([]);
});
test('lost host creation eligibility retains the full offer with saving disabled',async({page})=>{
    await fixture(page);await page.evaluate(()=>{availabilityState.faults.write=409;});await save(page,'create').click();await page.evaluate(()=>{delete availabilityState.faults.write;availabilityState.canCreate=false;});await refresh(page).click();
    await expect(wording(page,'create')).toHaveValue('Fictional retained new offer instructions.');await expect(page.getByLabel('Availability starts at',{exact:true})).toHaveValue('2026-12-07T11:00');await expect(save(page,'create')).toBeDisabled();await expect(page.locator('.advising-availability')).toContainText('original availability action is no longer available');
});
test('a closure accepted elsewhere retains its old reason separately and cannot target a replacement window',async({page})=>{
    await fixture(page,'close');await page.evaluate(()=>{availabilityState.faults.write=409;});await save(page,'close').click();await page.evaluate(()=>{delete availabilityState.faults.write;availabilityState.items[0].status='closed';availabilityState.items[0].close_reason='Fictional competing accepted reason.';availabilityState.items.push({...availabilityState.older[0],id:'replacement'});});await refresh(page).click();
    await expect(page.getByLabel('Unsent availability closure reason',{exact:true})).toHaveValue('Fictional retained closure reason.');await expect(wording(page,'close')).toHaveValue('');expect(await page.evaluate(()=>availabilityState.calls.filter(c=>c.stage==='write').length)).toBe(1);
});
test('closure recovery preserves an independent new-offer draft',async({page})=>{
    await fixture(page,'close');await page.getByRole('button',{name:'Add availability',exact:true}).click();await page.getByLabel('Meeting instructions visible to students',{exact:true}).fill('Fictional independent unsent offer.');await save(page,'close').click();
    await expect(page.locator('.advising-availability')).toContainText('Availability closed.');await expect(page.getByLabel('Meeting instructions visible to students',{exact:true})).toHaveValue('Fictional independent unsent offer.');
});
test('failed paging commits no cursor and older-window recovery returns to the exact page',async({page})=>{
    await fixture(page,'close');page.once('dialog',d=>d.accept());await page.getByRole('button',{name:'More availability',exact:true}).click();await page.getByText('Close availability',{exact:true}).click();await wording(page,'close').fill('Fictional older window closure.');
    await page.evaluate(()=>{availabilityState.faults.list=409;});await save(page,'close').click();await expect(retry(page)).toBeEnabled();await page.evaluate(()=>{delete availabilityState.faults.list;});await retry(page).click();await expect(retry(page)).toBeHidden();
    expect(await page.evaluate(()=>availabilityState.calls.at(-1).body)).toEqual({finished:false,after:'older'});await expect(page.getByRole('button',{name:'Previous availability',exact:true})).toBeVisible();
    await page.evaluate(()=>{availabilityState.faults.list=503;});await page.getByRole('button',{name:'Previous availability',exact:true}).click();await expect(page.getByRole('button',{name:'Previous availability',exact:true})).toBeVisible();
    await expect(page.locator('.advising-availability [role="alert"]')).toBeFocused();
    await page.evaluate(()=>{delete availabilityState.faults.list;});await refresh(page).press('Enter');
    await expect(page.getByRole('button',{name:'Previous availability',exact:true})).toBeHidden();
    expect(await page.evaluate(()=>availabilityState.calls.slice(-2).map(call=>call.body))).toEqual([
        {finished:false,after:null},{finished:false,after:null},
    ]);
});
test('a substituted availability position clears private windows',async({page})=>{
    await fixture(page,'close');await page.evaluate(()=>{availabilityState.mismatchedPage=true;});
    await refresh(page).click();await expect(page.locator('.advising-availability')).toContainText('availability access is unavailable');
    await expect(page.locator('.advising-availability [data-availability-form]')).toHaveCount(0);
});
test('malformed current window time clears private details',async({page})=>{await fixture(page,'close');await page.evaluate(()=>{availabilityState.malformed=true;});await refresh(page).click();await expect(wording(page,'close')).toHaveCount(0);await expect(page.locator('.advising-availability')).toContainText('availability access is unavailable');});
test('discarded creation form cannot write into a later draft, and page exit clears recovery',async({page})=>{
    await fixture(page);await page.evaluate(()=>{window.oldForm=document.querySelector('.advising-availability form');});page.once('dialog',d=>d.accept());await page.getByRole('button',{name:'Discard availability draft',exact:true}).click();await page.getByRole('button',{name:'Add availability',exact:true}).click();
    await page.evaluate(()=>oldForm.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));expect(await page.evaluate(()=>availabilityState.calls.filter(c=>c.stage==='write'))).toEqual([]);
    await page.getByLabel('Availability starts at',{exact:true}).fill('2026-12-07T11:00');await page.getByLabel('Availability ends at',{exact:true}).fill('2026-12-07T12:00');await wording(page,'create').fill('Fictional later offer.');await page.evaluate(()=>{availabilityState.lost=true;});await save(page,'create').click();await expect(retry(page)).toBeEnabled();
    await page.evaluate(()=>{window.oldRetry=[...document.querySelectorAll('button')].find(e=>e.textContent.includes('Retry original'));window.dispatchEvent(new Event('pagehide'));oldRetry.click();});await expect(page.locator('.advising-availability')).toBeEmpty();expect(await page.evaluate(()=>availabilityState.calls.filter(c=>c.stage==='write').length)).toBe(1);
});
for(const portal of [false,true])test(`${portal?'advisor':'office'} recovery supports actual doubled text, narrow reflow and keyboard use`,async({page})=>{
    const f=await fixture(page,'create',portal);await page.evaluate(()=>{availabilityState.faults.list=409;});await save(page,'create').click();await expect(retry(page)).toBeEnabled();
    await page.setViewportSize({width:320,height:1100});const font=await retry(page).evaluate(e=>parseFloat(getComputedStyle(e).fontSize));const root=await page.locator('html').evaluate(e=>parseFloat(getComputedStyle(e).fontSize));await page.locator('html').evaluate((e,n)=>e.style.setProperty('font-size',`${n*2}px`,'important'),root);
    await expect.poll(()=>retry(page).evaluate(e=>parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(font*2);expect((await new AxeBuilder({page}).include('.advising-availability').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);expect(await page.locator('.advising-availability').evaluate(e=>e.scrollWidth<=e.clientWidth+1)).toBe(true);
    await retry(page).scrollIntoViewIfNeeded();await retry(page).focus();await page.screenshot({path:`/tmp/etsis-dated-${portal?'advisor':'office'}-recovery.png`});await page.evaluate(()=>{delete availabilityState.faults.list;});await retry(page).press('Enter');await expect(retry(page)).toBeHidden();expect(f.errors).toEqual([]);
});
test('unsent availability requires deliberate leave confirmation',async({page})=>{await fixture(page);page.once('dialog',d=>d.dismiss());await page.getByRole('button',{name:'Back to advisor search',exact:true}).click();await expect(wording(page,'create')).toHaveValue('Fictional retained new offer instructions.');page.once('dialog',d=>d.accept());await page.getByRole('button',{name:'Back to advisor search',exact:true}).click();await expect(page.locator('.advising-availability')).toBeEmpty();expect(await page.evaluate(()=>availabilityState.returned)).toBe(true);});
