const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture,id,hash,subject}=require('./support/subjects-fixture.cjs');
const button=(page,name)=>page.getByRole('button',{name,exact:true});
const body=page=>page.locator('#drawer-body');
const field=(page,name)=>page.getByRole('textbox',{name,exact:true});
const writes=f=>f.calls.filter(c=>c.path.endsWith('/save/')||c.path.endsWith('/subject/')&&c.data);
async function choose(page,code='HIST'){await button(page,'Choose subject').click();await button(page,`Choose ${code}`).click();}

test('unknown subject create retains raw input and compares exact code without duplicating a save',async({page})=>{
    const f=await fixture(page,{library:true});await button(page,'Add subject').click();await field(page,'Subject code').fill(' bio ');await field(page,'Subject name').fill(' Fictional biology <b> ');await page.getByLabel('Active subject',{exact:true}).uncheck();f.fault('save',503);
    await button(page,'Save subject').click();await expect(body(page)).toContainText('The save result is unknown');await expect(field(page,'Subject code')).toHaveValue(' bio ');await expect(button(page,'Save subject')).toBeDisabled();
    f.fault('current',503);await button(page,'Compare current subject settings').click();await button(page,'Retry subject read').click();await expect(page.getByRole('region',{name:'Your unfinished subject draft'})).toContainText(' bio ');
    await expect(page.getByRole('region',{name:'Current saved subject settings'})).toContainText('BIO — Fictional biology <b>');await button(page,'Use current source and keep my subject draft').click();await expect(field(page,'Subject code')).toHaveValue(' bio ');await expect(page.getByLabel('Active subject',{exact:true})).not.toBeChecked();expect(writes(f)).toHaveLength(1);
    await button(page,'Save subject').click();await expect(body(page)).toContainText('Subject settings saved');expect(writes(f)[1].data.id).toBe(writes(f)[0].data.id===null?f.rows().find(r=>r.code==='BIO').id:'unexpected');expect(f.rows().filter(r=>r.code==='BIO')).toHaveLength(1);expect(f.errors).toEqual([]);
});

test('stale subject rename compares by identity and keeps blank, zero and retired choices',async({page})=>{
    const f=await fixture(page,{library:true});await button(page,'Edit MATH').click();await field(page,'Subject code').fill('0');await field(page,'Subject name').fill('');await page.getByLabel('Active subject',{exact:true}).uncheck();f.change(subject(2,'MTH','Later fictional mathematics',false));
    await button(page,'Compare current subject settings').click();await expect(body(page)).toContainText('MTH — Later fictional mathematics');await button(page,'Return to subject draft').click();await expect(field(page,'Subject name')).toHaveValue('');await expect(button(page,'Save subject')).toBeDisabled();
    await button(page,'Compare current subject settings').click();await button(page,'Use current source and keep my subject draft').click();await expect(field(page,'Subject code')).toHaveValue('0');await expect(page.getByLabel('Active subject',{exact:true})).not.toBeChecked();await button(page,'Save subject').click();expect(writes(f)).toHaveLength(0);
    await field(page,'Subject name').fill('Zero subject');f.fault('save',409);await button(page,'Save subject').click();await expect(body(page)).toContainText('Compare current settings before saving again');await button(page,'Compare current subject settings').click();await button(page,'Replace subject draft with current settings').click();await expect(field(page,'Subject code')).toHaveValue('MTH');expect(writes(f)).toHaveLength(1);
});

test('unknown assignment cannot overwrite a later choice without explicit current comparison',async({page})=>{
    const f=await fixture(page);f.fault('assign',503);await choose(page);await expect(body(page)).toContainText('The save result is unknown');f.assign(subject(2,'MATH','Later mathematics'));
    await expect(button(page,'Review course publication')).toBeDisabled();await button(page,'Compare current subject settings').click();await expect(page.getByRole('region',{name:'Your unfinished subject draft'})).toContainText('HIST');await expect(page.getByRole('region',{name:'Current saved subject settings'})).toContainText('Later mathematics');
    await button(page,'Use current source and keep my subject draft').click();await button(page,'Save draft subject').click();await expect(body(page)).toContainText('Subject settings saved');expect(f.assigned().code).toBe('HIST');expect(writes(f)).toHaveLength(2);expect(writes(f)[1].data.revision).toBe(hash(2));
    await button(page,'Review course publication').click();await expect(page.locator('#drawer-title')).toHaveText('Published course definitions');await button(page,'Back to course subject').click();await expect(body(page)).toContainText('HIST');expect(f.errors).toEqual([]);
});

test('acknowledged assignment retries only its failed current read and supports explicit clearing',async({page})=>{
    const f=await fixture(page);f.fault('read',503);await choose(page);await expect(body(page)).toContainText('could not be read');await button(page,'Return to subject draft').click();await expect(body(page)).toContainText('The save was acknowledged');await button(page,'Compare current subject settings').click();await button(page,'Replace subject draft with current settings').click();expect(writes(f)).toHaveLength(1);
    await button(page,'Clear draft subject').click();await expect(body(page)).toContainText('No subject assigned');expect(writes(f)).toHaveLength(2);expect(writes(f)[1].data.subject_id).toBeNull();
});

for(const status of [400,409,410,422])test(`assignment ${status} retains the choice for fresh current comparison`,async({page})=>{
    const f=await fixture(page);f.fault('assign',status);await choose(page);await expect(body(page)).toContainText('Compare current settings before saving again');await expect(body(page)).toContainText('HIST');await expect(button(page,'Save draft subject')).toBeDisabled();expect(writes(f)).toHaveLength(1);
});
for(const status of [401,403,404])test(`subject authority ${status} clears draft and suppresses an earlier accepted read`,async({page})=>{
    const f=await fixture(page,{library:true});await button(page,'Edit MATH').click();await field(page,'Subject name').fill('Private unfinished subject');const gate=f.gate('current');await button(page,'Compare current subject settings').click();await gate.requested;await button(page,'Return to subject draft').click();f.fault('current',status);await button(page,'Compare current subject settings').click();if(status===401){await expect(page).toHaveURL(/\/login\//);gate.release();await expect(page.locator('body')).not.toContainText('Private unfinished subject');}else{await expect(body(page)).toContainText('Private workflow details have been cleared');gate.release();await expect(body(page)).not.toContainText('Private unfinished subject');await expect(body(page).locator('input')).toHaveCount(0);}expect(f.errors).toEqual([]);
});
for(const phase of ['read','current','save','assign','page'])test(`malformed ${phase} response fails closed`,async({page})=>{
    const f=await fixture(page,{library:['current','save','page'].includes(phase)});
    if(phase==='current'){f.damage(phase,()=>({subject:{id:id(9),code:'OTHER',title:'Other',active:true,revision:hash(9)}}));await button(page,'Edit MATH').click();}
    else if(phase==='save'){await button(page,'Add subject').click();await field(page,'Subject code').fill('BIO');await field(page,'Subject name').fill('Biology');f.damage(phase,r=>({...r,id:'bad'}));await button(page,'Save subject').click();}
    else if(phase==='assign'){f.damage(phase,()=>({status:'other'}));await choose(page);}
    else if(phase==='read'){f.damage(phase,r=>({...r,course:{...r.course,id:id(9)}}));await button(page,'Compare current subject settings').click();}
    else {f.damage(phase,r=>({...r,next_after:id(99)}));await button(page,'Search subjects').click();}
    await expect(body(page)).toContainText('Private workflow details have been cleared');expect(f.errors).toEqual([]);
});

test('failed and superseded subject searches retain query and ignore retired results',async({page})=>{
    const f=await fixture(page,{library:true});const search=page.getByRole('searchbox',{name:'Find subjects',exact:true});await search.fill('MATH');f.fault('page',503);await button(page,'Search subjects').click();await expect(search).toHaveValue('MATH');await button(page,'Retry subject read').click();await expect(button(page,'Edit MATH')).toBeVisible();
    const gate=f.gate('page');await button(page,'Search subjects').click();await gate.requested;await search.fill('HIST');await button(page,'Search subjects').click();await expect(button(page,'Edit HIST')).toBeVisible();gate.release();await expect(button(page,'Edit MATH')).toHaveCount(0);expect(f.errors).toEqual([]);
});

test('pending subject writes block close and keyboard navigation; phone recovery stays accessible and private',async({page})=>{
    const f=await fixture(page,{library:true});await button(page,'Add subject').click();await field(page,'Subject code').fill('BIO');await field(page,'Subject name').fill('Fictional biology');const gate=f.gate('save');await button(page,'Save subject').click();await gate.requested;await button(page,'Close record').click();await expect(body(page)).toBeVisible();gate.release();await expect(body(page)).toContainText('Subject settings saved');await page.setViewportSize({width:375,height:812});await field(page,'Subject name').fill('Private unfinished biology');f.fault('save',503);await button(page,'Save subject').click();
    const scan=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();expect(scan.violations.map(v=>v.id)).toEqual([]);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);expect(writes(f).every(c=>c.csrf==='fictional-test-token')).toBe(true);await page.screenshot({path:'/tmp/etsis-subject-recovery-phone.png'});expect(f.errors).toEqual([]);
});

test('failed source reads retry locally without recreating an assignment or editor',async({page})=>{
    const f=await fixture(page,{openingStatus:503});await button(page,'Retry subject read').click();await expect(button(page,'Choose subject')).toBeVisible();await button(page,'Choose subject').click();f.fault('current',503);await button(page,'Edit MATH').click();await button(page,'Return to subject draft').click();await field(page,'Subject name').fill('Unfinished after unavailable read');await expect(button(page,'Save subject')).toBeDisabled();await button(page,'Compare current subject settings').click();await button(page,'Use current source and keep my subject draft').click();await expect(field(page,'Subject name')).toHaveValue('Unfinished after unavailable read');expect(writes(f)).toHaveLength(0);
});

test('an unknown unaccepted create needs exact-code comparison before a fresh save',async({page})=>{
    const f=await fixture(page,{library:true});await button(page,'Add subject').click();await field(page,'Subject code').fill('BIO');await field(page,'Subject name').fill('Biology');f.fault('save',500);await button(page,'Save subject').click();await button(page,'Compare current subject settings').click();await expect(page.getByRole('region',{name:'Current saved subject settings'})).toContainText('No subject currently uses that exact code');await button(page,'Use current source and keep my subject draft').click();expect(writes(f)).toHaveLength(1);await button(page,'Save subject').click();await expect(body(page)).toContainText('Subject settings saved');expect(f.rows().filter(r=>r.code==='BIO')).toHaveLength(1);
});

test('known assignment save retries only the exact failed current read',async({page})=>{
    const f=await fixture(page);f.fault('read',503);await choose(page);await button(page,'Retry subject read').click();await expect(body(page)).toContainText('Subject settings saved');expect(writes(f)).toHaveLength(1);await expect(button(page,'Review course publication')).toBeEnabled();
});

test('subject pagination retries its exact query and cursor without skipping retired definitions',async({page})=>{
    const f=await fixture(page,{library:true});f.library(Array.from({length:51},(_,n)=>subject(n+2,`SUB${n}`,`Fictional subject ${n}`,n!==50)));await page.getByRole('searchbox',{name:'Find subjects',exact:true}).fill('SUB');await button(page,'Search subjects').click();await expect(button(page,'More subjects')).toBeVisible();f.fault('page',503);await button(page,'More subjects').click();await button(page,'Retry subject read').click();await expect(button(page,'Edit SUB50')).toBeVisible();const reads=f.calls.filter(c=>c.path==='/sis/catalog/subjects/').slice(-2);expect(reads[0].data).toEqual({search:'SUB',after:id(51)});expect(reads[1].data).toEqual(reads[0].data);await button(page,'Previous subjects').click();await expect(button(page,'Edit SUB0')).toBeVisible();
});

test('retired subjects remain editable and cannot be newly chosen',async({page})=>{
    const f=await fixture(page);f.change(subject(3,'HIST','Retired fictional history',false));await button(page,'Choose subject').click();await expect(button(page,'Edit HIST')).toBeVisible();await expect(button(page,'Choose HIST')).toHaveCount(0);expect(writes(f)).toHaveLength(0);
});

test('leaving a pending subject read suppresses it and reopening reads current data',async({page})=>{
    const f=await fixture(page,{library:true});await button(page,'Edit MATH').click();await field(page,'Subject name').fill('Private abandoned subject');const gate=f.gate('current');await button(page,'Compare current subject settings').click();await gate.requested;await button(page,'Close record').click();gate.release();await expect(page.locator('#record-drawer')).toBeHidden();const {workspaceTool}=require('./support/workspace-actions.cjs');await workspaceTool(page,'Subjects');await button(page,'Edit MATH').click();await expect(field(page,'Subject name')).toHaveValue('Fictional mathematics');expect(writes(f)).toHaveLength(0);expect(f.errors).toEqual([]);
});

test('numeric subject codes in a current response cannot be coerced into valid reference data',async({page})=>{
    const f=await fixture(page,{library:true});f.damage('current',r=>({subject:{...r.subject,code:0}}));await button(page,'Edit MATH').click();await expect(body(page)).toContainText('Private workflow details have been cleared');expect(writes(f)).toHaveLength(0);expect(f.errors).toEqual([]);
});
