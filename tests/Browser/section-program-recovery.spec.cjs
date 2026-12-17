const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture,sectionPolicy,id}=require('./support/registration-eligibility-fixture.cjs');
const button=(page,name)=>page.getByRole('button',{name,exact:true});
const body=page=>page.locator('#drawer-body');
const campus=page=>page.getByLabel('Require program cohort to include the section campus',{exact:true});
const search=page=>page.getByRole('searchbox',{name:'Find a program',exact:true});
const arts=page=>page.getByLabel('ARTS.UG — Fictional <Arts>',{exact:true});
const science=page=>page.getByLabel('SCI.UG — Fictional sciences',{exact:true});
const writes=f=>f.requests.filter(r=>r.path.endsWith('/eligible-programs/save/'));
async function prepare(page){const f=await fixture(page);await sectionPolicy(page);await arts(page).check();await campus(page).check();return f;}
async function compare(page){await button(page,'Compare current eligibility settings').click();await expect(button(page,'Use current source and keep my eligibility draft')).toBeVisible();}

test('unknown accepted eligibility save compares a genuine later draft without replaying the write or claiming its acceptance',async({page})=>{
    const f=await prepare(page);f.fault('save',503);await button(page,'Save eligible programs').click();await expect(body(page)).toContainText('The save result is unknown');
    await campus(page).uncheck();await expect(body(page)).toContainText('The save result is unknown');await campus(page).check();
    f.change([id(12)],false);f.fault('current',503);await button(page,'Compare current eligibility settings').click();await expect(body(page)).not.toContainText('private eligibility upstream');
    await button(page,'Retry eligibility source read').click();await expect(body(page)).toContainText('does not prove that the earlier interrupted save was accepted');
    await expect(page.getByRole('region',{name:'Current saved eligibility settings'})).toContainText('SCI.UG');await expect(page.getByRole('region',{name:'Your unfinished eligibility draft'})).toContainText('ARTS.UG');
    await button(page,'Return to eligibility draft').click();await expect(body(page)).toContainText('The save result is unknown');await expect(campus(page)).toBeChecked();await expect(button(page,'Save eligible programs')).toBeDisabled();
    await compare(page);await button(page,'Replace eligibility draft with current settings').click();await expect(campus(page)).not.toBeChecked();await expect(science(page)).toBeChecked();
    await expect(button(page,'Review offering publication')).toBeEnabled();expect(writes(f)).toHaveLength(1);expect(writes(f)[0].csrf).toBe('fictional-test-token');expect(f.saved).toEqual([id(12)]);expect(f.errors).toEqual([]);
    expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
});

test('refused eligibility save preserves unchecked campus, program identities and raw search until explicit adoption',async({page})=>{
    const f=await prepare(page);await campus(page).uncheck();await search(page).fill('  Fictional  ');await button(page,'Find programs').click();f.fault('save',409);
    await button(page,'Save eligible programs').click();await expect(body(page)).toContainText('Compare current settings before saving again');await expect(search(page)).toHaveValue('  Fictional  ');
    await compare(page);await button(page,'Use current source and keep my eligibility draft').click();await expect(search(page)).toHaveValue('  Fictional  ');await expect(campus(page)).not.toBeChecked();
    await expect(arts(page)).toBeChecked();await button(page,'Save eligible programs').click();await expect(body(page)).toContainText('Program eligibility draft saved');expect(writes(f)[1].data.require_program_campus).toBe(false);
});

test('failed older program page retries its exact query and cursor after source comparison without losing selected programs',async({page})=>{
    const f=await fixture(page);const third={id:id(13),code:'THIRD',title:'Fictional third program'};f.programs.push(third);
    f.pages.set('Fictional|',{items:f.programs.slice(0,2),next_after:id(12)});f.pages.set(`Fictional|${id(12)}`,{items:[third],next_after:null});
    await sectionPolicy(page);await arts(page).check();await search(page).fill('  Fictional  ');await button(page,'Find programs').click();await expect(button(page,'More programs')).toBeVisible();
    f.fault('choices',503);await button(page,'More programs').click();await expect(button(page,'Retry program search')).toBeVisible();await compare(page);await button(page,'Return to eligibility draft').click();
    await expect(search(page)).toHaveValue('  Fictional  ');await button(page,'Retry program search').click();await expect(page.getByLabel('THIRD — Fictional third program',{exact:true})).toBeVisible();
    const failed=f.requests.filter(r=>r.path.endsWith('/choices/')&&r.data.after===id(12));expect(failed).toHaveLength(2);expect(failed[0]).toEqual(failed[1]);
    await button(page,'Previous programs').click();await expect(arts(page)).toBeChecked();await expect(search(page)).toHaveValue('  Fictional  ');expect(writes(f)).toHaveLength(0);
});

for(const status of [200,403])test(`retired current read ${status} cannot restore or clear a newer eligibility draft`,async({page})=>{
    const f=await prepare(page),held=f.gate('current');if(status===403)f.fault('current',403);
    await button(page,'Compare current eligibility settings').click();await held.requested;await button(page,'Return to eligibility draft').click();await campus(page).uncheck();await search(page).fill('Fictional newer query');held.release();
    await expect(search(page)).toHaveValue('Fictional newer query');await expect(campus(page)).not.toBeChecked();await expect(body(page)).not.toContainText('details have been cleared');
});
for(const status of [200,403])test(`retired program search ${status} cannot replace a newer query or its selected draft`,async({page})=>{
    const f=await prepare(page),held=f.gate('choices');if(status===403)f.fault('choices',403);
    await search(page).fill('old');await button(page,'Find programs').click();await held.requested;await search(page).fill('Fictional');await button(page,'Find programs').click();
    await expect(arts(page)).toBeChecked();held.release();await expect(search(page)).toHaveValue('Fictional');await expect(campus(page)).toBeChecked();await expect(body(page)).not.toContainText('details have been cleared');
});
for(const phase of ['current','choices','save'])for(const status of [403,404])test(`${phase} denial ${status} clears private selection and search details`,async({page})=>{
    const f=await prepare(page);await search(page).fill('Fictional private search');f.fault(phase,status);
    await button(page,phase==='current'?'Compare current eligibility settings':phase==='choices'?'Find programs':'Save eligible programs').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');await expect(body(page).locator('input')).toHaveCount(0);await expect(body(page)).not.toContainText('Fictional <Arts>');
    await button(page,'Back to record').click();await button(page,'Eligible programs').click();await expect(search(page)).toHaveValue('');await expect(campus(page)).not.toBeChecked();
});
for(const phase of ['current','choices','save'])test(`sign-in expiry during ${phase} clears private eligibility through the existing login redirect`,async({page})=>{
    const f=await prepare(page);f.fault(phase,401);await button(page,phase==='current'?'Compare current eligibility settings':phase==='choices'?'Find programs':'Save eligible programs').click();
    await expect(page).toHaveURL(/\/login\//);await expect(page.locator('#drawer-body input')).toHaveCount(0);
});
for(const [phase,change,index]of [
    ['current',v=>({...v,program_ids:[id(11)]})],['current',v=>({...v,require_program_campus:'false'})],
    ['current',v=>({...v,section_id:id(99)})],
    ['choices',v=>({...v,items:[v.items[0],v.items[0]]})],['choices',v=>({...v,next_after:id(99)})],
    ['choices',()=>({items:[],next_after:id(11)})],['choices',v=>({...v,items:[...v.items].reverse()})],
    ['choices',v=>({...v,after:id(99),items:[],next_after:null})],
    ['save',v=>({...v,program_ids:[id(12)]})],['save',v=>({...v,require_program_campus:false})],
    ['save',v=>({...v,section_id:id(99)})],
].map((v,i)=>[...v,i]))test(`malformed ${phase} binding ${index} clears private eligibility controls`,async({page})=>{
    const f=await prepare(page);f.damage(phase,change);await button(page,phase==='current'?'Compare current eligibility settings':phase==='choices'?'Find programs':'Save eligible programs').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');await expect(body(page).locator('input')).toHaveCount(0);
});

test('eligibility save locks native close, navigation and all draft controls until it resolves',async({page})=>{
    const f=await prepare(page),held=f.gate('save');await button(page,'Save eligible programs').click();await held.requested;
    await page.keyboard.press('Escape');await page.locator('#record-drawer .btn-close').click();await page.locator('a.brand').dispatchEvent('click');
    await expect(page.locator('#record-drawer')).toBeVisible();await expect(campus(page)).toBeDisabled();await expect(search(page)).toBeDisabled();held.release();
    await expect(body(page)).toContainText('Program eligibility draft saved');expect(writes(f)).toHaveLength(1);
});

test('eligibility selection is bounded to twenty programs across exact program pages',async({page})=>{
    const f=await fixture(page);f.programs=Array.from({length:21},(_,n)=>({id:id(n+100),code:`P${n+1}`,title:`Fictional program ${n+1}`}));
    f.pages.set('|',{items:f.programs.slice(0,20),next_after:id(119)});f.pages.set(`|${id(119)}`,{items:f.programs.slice(20),next_after:null});await sectionPolicy(page);
    for(let n=1;n<=20;n++)await page.getByLabel(`P${n} — Fictional program ${n}`,{exact:true}).check();await button(page,'More programs').click();
    await page.getByLabel('P21 — Fictional program 21',{exact:true}).click();await expect(body(page)).toContainText('Choose at most twenty programs');await expect(page.getByLabel('P21 — Fictional program 21',{exact:true})).not.toBeChecked();
    await button(page,'Remove program: P1').click();await page.getByLabel('P21 — Fictional program 21',{exact:true}).check();await button(page,'Save eligible programs').click();
    await expect(body(page)).toContainText('Program eligibility draft saved');expect(f.saved).toHaveLength(20);expect(f.saved).not.toContain(id(100));expect(f.saved).toContain(id(120));
});

test('program paging stops after fifty pages while retaining selected programs',async({page})=>{
    const f=await fixture(page);f.programs=Array.from({length:51},(_,n)=>({id:id(n+100),code:`P${n+1}`,title:`Fictional program ${n+1}`}));
    for(let n=0;n<51;n++)f.pages.set(`|${n?id(n+99):''}`,{items:[f.programs[n]],next_after:n<50?id(n+100):null});await sectionPolicy(page);
    await page.getByLabel('P1 — Fictional program 1',{exact:true}).check();for(let n=0;n<49;n++)await button(page,'More programs').click();
    await button(page,'More programs').click();await expect(body(page)).toContainText('fifty-page program search limit');expect(f.requests.filter(r=>r.path.endsWith('/choices/'))).toHaveLength(50);
    await expect(button(page,'Remove program: P1')).toBeVisible();
});

test('narrow enlarged eligibility controls support keyboard save without rendering catalog markup',async({page})=>{
    const f=await prepare(page);await page.setViewportSize({width:320,height:900});expect((await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    await expect(body(page).locator('img,script')).toHaveCount(0);await page.screenshot({path:'/tmp/etsis-program-eligibility-recovery-phone.png'});
    const before=await search(page).evaluate(el=>parseFloat(getComputedStyle(el).fontSize));const root=await page.evaluate(()=>parseFloat(getComputedStyle(document.documentElement).fontSize));
    await page.addStyleTag({content:`html{font-size:${root*2}px!important}`});await expect.poll(()=>search(page).evaluate(el=>parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(before*2);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);await button(page,'Save eligible programs').focus();await page.keyboard.press('Enter');
    await expect(body(page)).toContainText('Program eligibility draft saved');expect(f.errors).toEqual([]);
});

test('retired reattached eligibility save and campus controls cannot submit or change a newer draft',async({page})=>{
    const f=await prepare(page);await page.evaluate(()=>{window.oldEligibilitySave=[...document.querySelectorAll('#drawer-body button')].find(el=>el.textContent.includes('Save eligible programs'));window.oldEligibilityCampus=document.getElementById('section-program-campus');});
    await compare(page);await button(page,'Use current source and keep my eligibility draft').click();await campus(page).uncheck();
    await page.evaluate(()=>{const root=document.querySelector('#drawer-body');root.append(window.oldEligibilitySave,window.oldEligibilityCampus);window.oldEligibilityCampus.checked=true;window.oldEligibilityCampus.dispatchEvent(new Event('change',{bubbles:true}));window.oldEligibilitySave.click();window.oldEligibilitySave.remove();window.oldEligibilityCampus.remove();delete window.oldEligibilitySave;delete window.oldEligibilityCampus;});
    await expect(campus(page)).not.toBeChecked();expect(writes(f)).toHaveLength(0);
});


test('an unavailable opening eligibility source retries locally without manufacturing a draft',async({page})=>{
    const f=await fixture(page);f.fault('current',503);await page.goto('/admin/workspace/sections/');await button(page,'SCI.501.A').click();await button(page,'Eligible programs').click();
    await expect(button(page,'Retry eligibility source read')).toBeVisible();await expect(body(page).locator('input')).toHaveCount(0);await button(page,'Retry eligibility source read').click();
    await expect(campus(page)).not.toBeChecked();expect(f.requests.filter(r=>r.path.endsWith('/current/'))).toHaveLength(2);expect(writes(f)).toHaveLength(0);
});


test('a local selection-limit error cannot hide the unresolved save requirement or enable another save',async({page})=>{
    const f=await fixture(page);f.programs=Array.from({length:21},(_,n)=>({id:id(n+100),code:`P${n+1}`,title:`Fictional program ${n+1}`}));
    f.pages.set('|',{items:f.programs.slice(0,20),next_after:id(119)});f.pages.set(`|${id(119)}`,{items:f.programs.slice(20),next_after:null});await sectionPolicy(page);
    for(let n=1;n<=20;n++)await page.getByLabel(`P${n} — Fictional program ${n}`,{exact:true}).check();f.fault('save',503);
    await button(page,'Save eligible programs').click();await expect(body(page)).toContainText('The save result is unknown');await button(page,'More programs').click();
    await page.getByLabel('P21 — Fictional program 21',{exact:true}).click();await expect(body(page)).toContainText('Choose at most twenty programs');await expect(body(page)).toContainText('The save result is unknown');
    await button(page,'Remove program: P1').click();await page.getByLabel('P21 — Fictional program 21',{exact:true}).check();await expect(body(page)).toContainText('The save result is unknown');
    await expect(button(page,'Save eligible programs')).toBeDisabled();await expect(button(page,'Review offering publication')).toBeDisabled();expect(writes(f)).toHaveLength(1);
});
