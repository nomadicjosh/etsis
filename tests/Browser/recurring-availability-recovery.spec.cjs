'use strict';
const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture}=require('./support/recurring-availability-fixture.cjs');
const confirm=(page,action)=>page.getByRole('button',{name:action==='create'?'Confirm recurring offer':'Close listed windows',exact:true});
const retry=page=>page.getByRole('button',{name:'Retry original request',exact:true});
test('recurring list retries failed initial and continuation reads at the same position',async({page})=>{
    await fixture(page,'list',false,true);
    const retryPage=page.getByRole('button',{name:'Retry recurring availability page',exact:true});
    await expect(retryPage).toBeEnabled();
    await expect(page.locator('.advising-recurring [role="alert"]')).toBeFocused();
    await page.evaluate(()=>{delete recurringState.faults.list;});await retryPage.press('Enter');
    await expect(page.getByRole('button',{name:'View recurring offer',exact:true})).toBeVisible();
    await page.evaluate(()=>{recurringState.faults.list=503;});
    await page.getByRole('button',{name:'More availability',exact:true}).click();await expect(retryPage).toBeEnabled();
    await page.evaluate(()=>{delete recurringState.faults.list;});await retryPage.press('Enter');
    await expect(page.getByRole('button',{name:'Previous availability',exact:true})).toBeVisible();
    expect(await page.evaluate(()=>recurringState.calls.filter(c=>c.stage==='list').map(c=>c.body.after)))
        .toEqual([null,null,'older','older']);
    await page.evaluate(()=>{recurringState.wrongPage=true;});
    await page.getByRole('button',{name:'Refresh recurring offers',exact:true}).click();
    await expect(page.getByRole('button',{name:'View recurring offer',exact:true})).toHaveCount(0);
    await expect(page.locator('.advising-availability')).toContainText('availability access is unavailable');
});
const keep=page=>page.getByRole('button',{name:'Keep editing',exact:true});
const review=(page,action)=>page.getByRole('button',{name:action==='create'?'Review dated windows':'Review remaining-window closure',exact:true});
for(const portal of [false,true])for(const action of ['create','close']){
    for(const failure of [409,503])test(`${portal?'advisor':'office'} ${action} keeps exact reviewed proof through lost reply and current read ${failure}`,async({page})=>{
        const f=await fixture(page,action,portal);await page.evaluate(()=>{recurringState.lost=true;});await confirm(page,action).click();await expect(retry(page)).toBeEnabled();await expect(keep(page)).toBeDisabled();
        await page.locator('#other').dispatchEvent('click');expect(await page.evaluate(()=>recurringState.switched)).toBe(false);if(!portal){await page.keyboard.press('Escape');await expect(page.locator('#record-drawer')).toBeVisible();}
        await page.evaluate(status=>{recurringState.faults.detail=status;},failure);await retry(page).click();await expect(page.locator('.advising-recurring')).toContainText('action was saved');await expect(retry(page)).toBeEnabled();
        await page.evaluate(()=>{delete recurringState.faults.detail;});await retry(page).press('Enter');await expect(retry(page)).toBeHidden();
        const writes=await page.evaluate(()=>recurringState.calls.filter(c=>c.stage==='write').map(c=>c.body));expect(writes).toHaveLength(3);expect(writes[1]).toEqual(writes[0]);expect(writes[2]).toEqual(writes[0]);expect(await page.evaluate(()=>Object.keys(recurringState.receipts))).toHaveLength(1);expect(f.errors).toEqual([]);
    });
    for(const failure of [409,422])test(`${portal?'advisor':'office'} ${action} refusal ${failure} requires refreshed context and fresh review`,async({page})=>{
        const f=await fixture(page,action,portal);await page.evaluate(status=>{recurringState.faults.write=status;},failure);await confirm(page,action).click();await expect(confirm(page,action)).toBeDisabled();
        await page.evaluate(action=>{recurringState.faults[action==='create'?'list':'detail']=503;},action);await keep(page).click();await expect(confirm(page,action)).toBeDisabled();
        await page.evaluate(()=>{delete recurringState.faults.write;delete recurringState.faults.list;delete recurringState.faults.detail;});await keep(page).click();
        if(action==='create'){await expect(page.getByLabel('First pattern date',{exact:true})).toHaveValue('2026-12-07');await expect(page.getByLabel('Skipped availability dates',{exact:true})).toHaveValue('2026-12-14');await expect(page.getByLabel('Monday',{exact:true})).toBeChecked();await expect(page.getByLabel('Meeting instructions visible to students',{exact:true})).toHaveValue('Fictional retained recurring proposal.');}
        else await expect(page.getByLabel('Reason for closing availability',{exact:true})).toHaveValue('Fictional retained recurring closure reason.');
        await review(page,action).click();await confirm(page,action).click();await expect(retry(page)).toBeHidden();const writes=await page.evaluate(()=>recurringState.calls.filter(c=>c.stage==='write').map(c=>c.body));expect(writes).toHaveLength(2);expect(writes[1].review_token).not.toBe(writes[0].review_token);if(action==='create')expect(writes[1].series_id).not.toBe(writes[0].series_id);expect(f.errors).toEqual([]);
    });
}
for(const portal of [false,true])for(const stage of ['write','current','context'])for(const status of [403,404])test(`${portal?'advisor':'office'} ${stage} ${status} clears private review and parent context`,async({page})=>{
    const f=await fixture(page,'close',portal);await page.evaluate(({stage,status})=>{recurringState.faults[stage==='write'?'write':'detail']=status;},{stage,status});
    if(stage==='context')await keep(page).click();else await confirm(page,'close').click();await expect(page.locator('.advising-availability')).toContainText('availability access is unavailable');await expect(page.locator('.advising-recurring')).toHaveCount(0);
    await expect(page.locator('body')).not.toContainText('Fictional retained recurring closure reason.');await page.getByRole('button',{name:'Back to advisor search',exact:true}).click();expect(await page.evaluate(()=>recurringState.returned)).toBe(true);expect(f.errors).toEqual([]);
});
for(const portal of [false,true])for(const stage of ['write','current','review'])test(`${portal?'advisor':'office'} late ${stage} cannot restore exited work or issue another request`,async({page})=>{
    const f=await fixture(page,'create',portal);if(stage==='review')await keep(page).click();await page.evaluate(stage=>recurringState.pause(stage==='current'?'detail':stage),stage);
    if(stage==='review')await review(page,'create').click();else await confirm(page,'create').click();
    await expect.poll(()=>page.evaluate(stage=>recurringState.calls.filter(c=>c.stage===(stage==='current'?'detail':stage)).length,stage)).toBe(stage==='review'?2:1);
    const before=await page.evaluate(()=>recurringState.calls.length);await page.locator('#availability').evaluate(e=>e.replaceChildren(Object.assign(document.createElement('p'),{textContent:'Fictional replacement advisor.'})));await page.evaluate(stage=>recurringState.release[stage==='current'?'detail':stage](),stage);
    await expect(page.locator('#availability')).toHaveText('Fictional replacement advisor.');expect(await page.evaluate(()=>recurringState.calls.length)).toBe(before);expect(f.errors).toEqual([]);
});
test('a competing completed closure retains its old reason separately without another closure action',async({page})=>{
    await fixture(page,'close');await page.evaluate(()=>{recurringState.faults.write=409;});await confirm(page,'close').click();await page.evaluate(()=>{delete recurringState.faults.write;recurringState.items[0].status='closed';recurringState.items[0].windows.forEach(w=>{w.status='closed';w.close_reason='Fictional competing closure.';});});await keep(page).click();
    await expect(page.getByLabel('Unsent availability closure reason',{exact:true})).toHaveValue('Fictional retained recurring closure reason.');await expect(review(page,'close')).toHaveCount(0);
    page.once('dialog',d=>d.accept());await page.getByRole('button',{name:'Discard availability draft',exact:true}).click();await expect(page.getByLabel('Unsent availability closure reason',{exact:true})).toHaveCount(0);expect(await page.evaluate(()=>recurringState.calls.filter(c=>c.stage==='write').length)).toBe(1);
});
test('lost creation eligibility retains a full pattern without another review',async({page})=>{
    await fixture(page);await page.evaluate(()=>{recurringState.faults.write=409;});await confirm(page,'create').click();await page.evaluate(()=>{delete recurringState.faults.write;recurringState.canCreate=false;});await keep(page).click();
    await expect(page.getByLabel('Meeting instructions visible to students',{exact:true})).toHaveValue('Fictional retained recurring proposal.');await expect(page.getByLabel('First pattern date',{exact:true})).toBeDisabled();await expect(review(page,'create')).toBeDisabled();expect(await page.evaluate(()=>recurringState.calls.filter(c=>c.stage==='review').length)).toBe(1);
});
test('an older series keeps its original list cursor after closure recovery',async({page})=>{
    await fixture(page,'close');await keep(page).click();page.once('dialog',d=>d.accept());await page.getByRole('button',{name:'Back to recurring offers',exact:true}).click();await page.getByRole('button',{name:'More availability',exact:true}).click();
    await page.getByRole('button',{name:'View recurring offer',exact:true}).click();await page.getByLabel('Reason for closing availability',{exact:true}).fill('Fictional older series closure.');await review(page,'close').click();await page.evaluate(()=>{recurringState.lost=true;});await confirm(page,'close').click();await expect(retry(page)).toBeEnabled();await retry(page).click();await expect(retry(page)).toBeHidden();
    await page.getByRole('button',{name:'Back to recurring offers',exact:true}).click();expect(await page.evaluate(()=>recurringState.calls.at(-1).body)).toEqual({after:'older'});await expect(page.getByRole('button',{name:'Previous availability',exact:true})).toBeVisible();
});
test('editing while review loads rejects the late review',async({page})=>{
    await fixture(page);await keep(page).click();await page.evaluate(()=>recurringState.pause('review'));await review(page,'create').click();await page.getByLabel('Meeting instructions visible to students',{exact:true}).fill('Fictional altered in-flight draft.');await page.evaluate(()=>recurringState.release.review());await expect(page.locator('.advising-recurring')).toContainText('Your draft changed while the review loaded.');await expect(confirm(page,'create')).toHaveCount(0);
});
for(const action of ['create','close','current'])test(`mismatched ${action} review or detail clears instead of retargeting private work`,async({page})=>{
    await fixture(page,action==='close'?'close':'create');if(action!=='current')await keep(page).click();await page.evaluate(()=>{recurringState.mismatch=true;});if(action==='current')await confirm(page,'create').click();else await review(page,action).click();
    await expect(page.locator('.advising-availability')).toContainText('availability access is unavailable');await expect(page.locator('.advising-recurring')).toHaveCount(0);
});
test('a discarded confirmation cannot submit after a fresh review',async({page})=>{
    await fixture(page);await page.evaluate(()=>{window.oldConfirm=document.querySelector('[data-recurring-confirm]');});await keep(page).click();await review(page,'create').click();await page.evaluate(()=>oldConfirm.click());expect(await page.evaluate(()=>recurringState.calls.filter(c=>c.stage==='write'))).toEqual([]);
});
test('page exit clears pending proof and old retry cannot issue another command',async({page})=>{
    await fixture(page);await page.evaluate(()=>{recurringState.lost=true;});await confirm(page,'create').click();await expect(retry(page)).toBeEnabled();await page.evaluate(()=>{window.oldRetry=[...document.querySelectorAll('button')].find(e=>e.textContent.includes('Retry original'));window.dispatchEvent(new Event('pagehide'));oldRetry.click();});await expect(page.locator('.advising-recurring')).toHaveCount(0);expect(await page.evaluate(()=>recurringState.calls.filter(c=>c.stage==='write').length)).toBe(1);
});
for(const portal of [false,true])test(`${portal?'advisor':'office'} review recovery supports actual doubled text, narrow reflow and keyboard use`,async({page})=>{
    const f=await fixture(page,'create',portal);await page.evaluate(()=>{recurringState.faults.detail=409;});await confirm(page,'create').click();await expect(retry(page)).toBeEnabled();await page.setViewportSize({width:320,height:1100});const font=await retry(page).evaluate(e=>parseFloat(getComputedStyle(e).fontSize));const root=await page.locator('html').evaluate(e=>parseFloat(getComputedStyle(e).fontSize));
    await page.locator('html').evaluate((e,n)=>e.style.setProperty('font-size',`${n*2}px`,'important'),root);await expect.poll(()=>retry(page).evaluate(e=>parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(font*2);expect((await new AxeBuilder({page}).include('.advising-recurring').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);expect(await page.locator('.advising-recurring').evaluate(e=>e.scrollWidth<=e.clientWidth+1)).toBe(true);
    await retry(page).scrollIntoViewIfNeeded();await retry(page).focus();await page.screenshot({path:`/tmp/etsis-recurring-${portal?'advisor':'office'}-recovery.png`});await page.evaluate(()=>{delete recurringState.faults.detail;});await retry(page).press('Enter');await expect(retry(page)).toBeHidden();expect(f.errors).toEqual([]);
});
test('drawer closure asks once before discarding an unfinished recurring pattern',async({page})=>{
    await fixture(page);let questions=0;page.on('dialog',async dialog=>{questions++;await dialog.dismiss();});await page.getByRole('button',{name:'Close record',exact:true}).click();await expect(page.locator('#record-drawer')).toBeVisible();expect(questions).toBe(1);await expect(confirm(page,'create')).toBeVisible();
});

for(const action of ['create','close'])test(`${action} review captures restored field values and preserves Unicode spacing retained by the server`,async({page})=>{
    await fixture(page,action);await keep(page).click();const wording='\u00a0Fictional résumé – 行\u00a0';
    await page.getByLabel(action==='create'?'Meeting instructions visible to students':'Reason for closing availability',{exact:true}).evaluate((e,value)=>{e.value=value;},wording);await review(page,action).click();await expect(confirm(page,action)).toBeEnabled();
    await confirm(page,action).click();await expect(retry(page)).toBeHidden();expect(await page.evaluate(()=>recurringState.calls.filter(c=>c.stage==='write').at(-1).body.message)).toBe(wording);
});
