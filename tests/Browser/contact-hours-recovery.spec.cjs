const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture,snapshot,fallback,id}=require('./support/contact-hours-fixture.cjs');
const button=(page,name)=>page.getByRole('button',{name,exact:true});
const input=page=>page.getByLabel('Weekly instructional minutes (optional)',{exact:true});
const body=page=>page.locator('#drawer-body');
const writes=f=>f.calls.filter(c=>c.path.endsWith('/contact-hours/')&&c.data);
async function compare(page){await button(page,'Compare current contact time').click();await expect(button(page,'Use current source and keep my contact-time draft')).toBeVisible();}

test('unknown accepted contact save compares later minutes without repeating the write or inventing an acceptance receipt',async({page})=>{
    const f=await fixture(page);await input(page).fill('000');f.fault('save',503);await button(page,'Save working contact time').click();await expect(body(page)).toContainText('The save result is unknown');
    f.change(200);f.fault('read',503);await button(page,'Compare current contact time').click();await expect(body(page)).not.toContainText('private contact-time upstream');await button(page,'Retry contact-time read').click();
    await expect(body(page)).toContainText('does not prove that the earlier interrupted save was accepted');await expect(page.getByRole('region',{name:'Current saved contact time'})).toContainText('4.000 weekly contact hours');
    await expect(page.getByRole('region',{name:'Your unfinished contact-time draft'})).toContainText('000');await button(page,'Return to contact-time draft').click();await expect(input(page)).toHaveValue('000');
    await expect(button(page,'Save working contact time')).toBeDisabled();await compare(page);await button(page,'Replace contact-time draft with current settings').click();await expect(input(page)).toHaveValue('200');
    expect(writes(f)).toHaveLength(1);expect(writes(f)[0].data).toEqual({weekly_minutes:0,version:1});expect(writes(f)[0].csrf).toBe('fictional-test-token');expect(f.errors).toEqual([]);expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
});

test('acknowledged contact save retries only an unavailable follow-up read and keeps blank distinct from retained zero',async({page})=>{
    const f=await fixture(page);await input(page).fill('');f.fault('read',503);await button(page,'Save working contact time').click();
    await expect(body(page)).toContainText('The save was acknowledged');await expect(body(page)).toContainText('could not be read');await expect(button(page,'Save working contact time')).toHaveCount(0);
    await button(page,'Return to contact-time draft').click();await expect(input(page)).toHaveValue('');await expect(button(page,'Save working contact time')).toBeDisabled();
    await compare(page);await button(page,'Use current source and keep my contact-time draft').click();await expect(input(page)).toHaveValue('');expect(writes(f)).toHaveLength(1);
    await input(page).fill('0');await button(page,'Save working contact time').click();await expect(body(page)).toContainText('0.000 weekly contact hours');await expect(body(page)).toContainText('3.000 weekly contact hours');expect(writes(f)).toHaveLength(2);
});

test('a later contact edit during an acknowledged follow-up read is compared without overwriting the acknowledged instruction',async({page})=>{
    const f=await fixture(page);await input(page).fill('0');const held=f.gate('save');await button(page,'Save working contact time').click();await held.requested;
    f.change(200);held.release();await expect(body(page)).toContainText('The save was acknowledged');
    await expect(page.getByRole('region',{name:'Current saved contact time'})).toContainText('4.000 weekly contact hours');
    await expect(page.getByRole('region',{name:'Your unfinished contact-time draft'})).toContainText('0');expect(writes(f)).toHaveLength(1);
});

test('refused contact save retains blank and raw zero until explicit source adoption',async({page})=>{
    const f=await fixture(page);await input(page).fill('000');f.fault('save',409);await button(page,'Save working contact time').click();await expect(body(page)).toContainText('Compare current settings before saving again');
    await input(page).fill('');await expect(body(page)).toContainText('Compare current settings before saving again');await compare(page);await button(page,'Use current source and keep my contact-time draft').click();
    await expect(input(page)).toHaveValue('');await button(page,'Save working contact time').click();await expect(body(page)).toContainText('Working contact time saved');expect(writes(f)[1].data.weekly_minutes).toBeNull();
});

for(const status of [200,403])test(`retired contact read ${status} cannot replace or clear a newer private draft`,async({page})=>{
    const f=await fixture(page);await input(page).fill('0');const held=f.gate('read');if(status===403)f.fault('read',403);await button(page,'Compare current contact time').click();await held.requested;
    await button(page,'Return to contact-time draft').click();await input(page).fill('175');held.release();await expect(input(page)).toHaveValue('175');await expect(body(page)).not.toContainText('details have been cleared');
});
for(const phase of ['read','save'])for(const status of [403,404])test(`contact ${phase} denial ${status} clears private input and calculations`,async({page})=>{
    const f=await fixture(page);await input(page).fill('0');f.fault(phase,status);await button(page,phase==='read'?'Compare current contact time':'Save working contact time').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');await expect(body(page).locator('input')).toHaveCount(0);await expect(body(page)).not.toContainText('CONTACT.101.A');await button(page,'Back to section').click();
});
for(const phase of ['read','save'])test(`contact ${phase} sign-in expiry clears private work through the existing login redirect`,async({page})=>{
    const f=await fixture(page);await input(page).fill('0');f.fault(phase,401);await button(page,phase==='read'?'Compare current contact time':'Save working contact time').click();await expect(page).toHaveURL(/\/login\//);await expect(page.locator('#drawer-body input')).toHaveCount(0);
});
for(const [phase,change,index]of [
    ['read',v=>({...v,version:-1})],['read',v=>({...v,calculation:{...v.calculation,weekly_contact_milli:0}})],
    ['read',v=>({...v,policy:{...v.policy,unit_minutes:60}})],['read',v=>({...v,policy:{...v.policy,publication_id:id(9)}})],
    ['read',v=>({...v,selected_recorded:false})],['read',v=>({...v,selected:{...v.selected,policy_version:1}})],
    ['save',()=>({status:'published'})],
].map((v,i)=>[...v,i]))test(`malformed contact ${phase} binding ${index} clears private details`,async({page})=>{
    const f=await fixture(page);await input(page).fill('0');f.damage(phase,change);await button(page,phase==='read'?'Compare current contact time':'Save working contact time').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');await expect(body(page).locator('input')).toHaveCount(0);
});
for(const recorded of [false,true])test(`selected contact history distinguishes recorded ${recorded} from unknown without inventing zero`,async({page})=>{
    const f=await fixture(page,{unknown:true});f.history(recorded);await button(page,'Compare current contact time').click();await expect(body(page)).toContainText(recorded?'Weekly instructional contact time is unknown.':'Contact hours were not recorded in this publication.');
    await expect(body(page)).not.toContainText('0.000 weekly contact hours');expect(writes(f)).toHaveLength(0);
});

test('changed conversion policy is read explicitly while the original selected calculation and raw draft remain separate',async({page})=>{
    const f=await fixture(page);await input(page).fill('150');f.change(150,{unit_minutes:60,rounding:'down',version:1,publication_id:id(9)});await compare(page);
    await expect(page.getByRole('region',{name:'Current saved contact time'})).toContainText('2.500 weekly contact hours');await expect(body(page)).toContainText('3.000 weekly contact hours');
    await button(page,'Use current source and keep my contact-time draft').click();await expect(input(page)).toHaveValue('150');await expect(button(page,'Save working contact time')).toBeDisabled();
});

test('contact save locks native close, record return and navigation only while the write is in flight',async({page})=>{
    const f=await fixture(page);await input(page).fill('0');const held=f.gate('save');await button(page,'Save working contact time').click();await held.requested;
    await page.keyboard.press('Escape');await page.locator('#record-drawer .btn-close').click();await button(page,'Back to section').click();await page.locator('a.brand').dispatchEvent('click');await expect(page.locator('#record-drawer')).toBeVisible();
    held.release();await expect(body(page)).toContainText('Working contact time saved');expect(writes(f)).toHaveLength(1);
});

test('an unavailable opening contact read retries locally and preserves a safe section return',async({page})=>{
    const f=await fixture(page,{openingStatus:503});await expect(button(page,'Retry contact-time read')).toBeVisible();await button(page,'Retry contact-time read').click();await expect(input(page)).toHaveValue('150');expect(writes(f)).toHaveLength(0);
});

test('contact-time draft supports whole-minute zero, narrow doubled-text reflow and keyboard save',async({page})=>{
    const f=await fixture(page);await input(page).fill('000');await page.setViewportSize({width:320,height:900});expect((await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    await page.screenshot({path:'/tmp/etsis-contact-time-recovery-phone.png'});const root=await page.evaluate(()=>parseFloat(getComputedStyle(document.documentElement).fontSize));const before=await input(page).evaluate(el=>parseFloat(getComputedStyle(el).fontSize));
    await page.addStyleTag({content:`html{font-size:${root*2}px!important}`});await expect.poll(()=>input(page).evaluate(el=>parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(before*2);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);await button(page,'Save working contact time').focus();await page.keyboard.press('Enter');await expect(body(page)).toContainText('0.000 weekly contact hours');expect(f.errors).toEqual([]);
});

test('retired reattached contact controls cannot submit an earlier minute proposal',async({page})=>{
    const f=await fixture(page);await input(page).fill('0');await page.evaluate(()=>{window.oldContactForm=document.querySelector('#drawer-body form');});await compare(page);await button(page,'Use current source and keep my contact-time draft').click();await input(page).fill('175');
    await page.evaluate(()=>{document.querySelector('#drawer-body').append(window.oldContactForm);window.oldContactForm.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));window.oldContactForm.remove();delete window.oldContactForm;});
    await expect(input(page)).toHaveValue('175');expect(writes(f)).toHaveLength(0);
});


for(const v of [1,2])test(`an acknowledged write rejects a contradictory current read at version ${v}`,async({page})=>{
    const f=await fixture(page);await input(page).fill('0');f.damage('read',value=>({...value,version:v,weekly_minutes:150,calculation:snapshot(150)}));await button(page,'Save working contact time').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');expect(writes(f)).toHaveLength(1);
});

test('assigned-instructor contact view retries current reads without rendering write or publication controls',async({page})=>{
    const f=await fixture(page,{readOnly:true});await expect(body(page)).toContainText('This view is read-only');await expect(input(page)).toHaveCount(0);await expect(button(page,'Save working contact time')).toHaveCount(0);
    f.change(200);f.fault('read',503);await button(page,'Refresh contact-time information').click();await button(page,'Retry contact-time read').click();
    await expect(body(page)).toContainText('4.000 weekly contact hours');await expect(body(page)).toContainText('3.000 weekly contact hours');expect(writes(f)).toHaveLength(0);
});

test('denied instructor refresh clears retained and current contact calculations',async({page})=>{
    const f=await fixture(page,{readOnly:true});await expect(body(page)).toContainText('This view is read-only');f.fault('read',403);await button(page,'Refresh contact-time information').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');await expect(body(page)).not.toContainText('CONTACT.101.A');await expect(body(page)).not.toContainText('3.000');expect(writes(f)).toHaveLength(0);
});
