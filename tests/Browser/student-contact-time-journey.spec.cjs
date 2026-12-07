const {test,expect}=require('@playwright/test');
const {start,facts,post}=require('./student-workflows-helpers.cjs');
const {recordAction}=require('./support/workspace-actions.cjs');
const staff={'X-Fictional-Staff':'1'},faculty={'X-Fictional-Contact-Faculty':'1'};
const payload=request=>JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const button=(page,name)=>page.getByRole('button',{name,exact:true});
const input=page=>page.getByLabel('Weekly instructional minutes (optional)',{exact:true});
async function json(page,path,data,headers=staff,status=200) {
    const response=data===undefined?await page.request.get(path,{headers:{Accept:'application/json',...headers}}):await post(page,path,data,headers);
    expect(response.status(),path).toBe(status);expect(response.headers()['cache-control']).toContain('no-store');expect(response.headers()['phpdebugbar-id']).toBeUndefined();return response.json();
}
async function register(page) {
    await page.goto('/portal/student/registration/');await button(page,'Review & register').click();const requested=page.waitForRequest(r=>new URL(r.url()).pathname==='/portal/api/register/'),response=page.waitForResponse(r=>new URL(r.url()).pathname==='/portal/api/register/');
    await page.getByRole('dialog').getByRole('button',{name:'Confirm registration',exact:true}).click();const original=payload(await requested),accepted=await response;expect(accepted.status()).toBe(200);await expect(page.getByRole('dialog')).toBeHidden();return{original,receipt:await accepted.json()};
}
async function setup(page) {
    const ids=await start(page,'?contact_time=1'),registration=await register(page),before=await facts(page),office=await page.context().newPage();await office.setExtraHTTPHeaders(staff);await office.goto('/admin/');
    return{ids,office,registration,before,base:`/sis/sections/${ids.section}/contact-hours/`};
}
async function open(state) {
    const {office,ids}=state;await office.goto('/admin/workspace/sections/');await button(office,`${ids.course_code}-01`).click();await recordAction(office,'Contact hours');await expect(input(office)).toBeVisible();
}
async function save(state,value) {const current=await json(state.office,state.base);return json(state.office,state.base,{weekly_minutes:value,version:current.version});}
async function amend(state) {
    const {office,ids}=state,base=`/sis/sections/${ids.section}/publication/`,source=await json(office,base+'setup/',{});
    const review=await json(office,base+'review/',{instruction_starts_on:source.term.starts_on,instruction_ends_on:source.term.ends_on,reason:'Fictional future contact-time publication.',create_in_moodle:false});
    const published=await json(office,base+'commit/',{review_token:review.review_token}),plan=await json(office,base+'amendment-review/',{version_id:published.operation_id,reason:'Fictional contact time for future registrations.'});
    await json(office,base+'amend/',{review_token:plan.review_token});return published;
}

test('contact-time unknown save recovery preserves a later working calculation, retained student offering and later registration through genuine future amendment',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,base,ids,before}=state;await open(state);await input(office).fill('000');let writes=0;
    await office.route('**/contact-hours/',async route=>{if(route.request().method()!=='POST')return route.continue();writes++;const response=await route.fetch();expect(response.status()).toBe(200);await route.abort('failed');});
    await button(office,'Save working contact time').click();await expect(office.locator('#drawer-body')).toContainText('The save result is unknown');await office.unroute('**/contact-hours/');
    expect(await facts(page)).toEqual(before);await save(state,200);let reads=0;await office.route('**/contact-hours/',async route=>{if(route.request().method()==='GET'&&++reads===1)return route.fulfill({status:503,json:{error:'Fictional interrupted contact-time source.'}});await route.continue();});
    await button(office,'Compare current contact time').click();await button(office,'Retry contact-time read').click();await expect(office.getByRole('region',{name:'Current saved contact time'})).toContainText('4.000 weekly contact hours');
    await expect(office.getByRole('region',{name:'Your unfinished contact-time draft'})).toContainText('000');await expect(office.locator('#drawer-body')).toContainText('3.000 weekly contact hours');
    await button(office,'Replace contact-time draft with current settings').click();await button(office,'Review offering publication').click();await expect(office.locator('#drawer-title')).toHaveText('Published section details');await button(office,'Back to section').click();await expect(input(office)).toHaveValue('200');expect(writes).toBe(1);expect(await facts(page)).toEqual(before);
    await amend(state);const amended=await facts(page);const academic=await json(page,`/portal/api/students/${ids.student}/transcript/`,undefined,{});expect(academic.items[0]).toMatchObject({attempted_milli:3000,completed_milli:0,grade_code:null});expect(amended.enrollment_id).toBe(before.enrollment_id);expect(amended.contact_offering_id).toBe(before.contact_offering_id);expect(amended.financial_digest).toBe(before.financial_digest);
    const history=await json(office,`/sis/sections/${ids.section}/publication/page/`,{cursor:null});
    expect(history.items.find(item=>item.version_id===before.contact_offering_id).definition.contact_hours.weekly_instruction_minutes).toBe(150);expect(history.items.map(item=>item.definition.contact_hours.weekly_instruction_minutes)).toEqual(expect.arrayContaining([150,200]));
    const facultyPage=await page.context().newPage();await facultyPage.setExtraHTTPHeaders(faculty);await facultyPage.goto('/admin/workspace/teaching/');await expect(facultyPage).toHaveURL(/\/admin\/workspace\/teaching\//);await button(facultyPage,`${ids.course_code}-01`).click();await recordAction(facultyPage,'Section contact hours');
    await expect(facultyPage.locator('#drawer-body')).toContainText('This view is read-only');await expect(input(facultyPage)).toHaveCount(0);await expect(facultyPage.locator('#drawer-body')).toContainText('4.000 weekly contact hours');
    expect((await post(facultyPage,base,{weekly_minutes:0,version:(await json(facultyPage,base,undefined,faculty)).version},faculty)).status()).toBe(403);
    await page.goto('/portal/student/registration/');await button(page,'Drop / withdraw').click();await page.getByRole('dialog').getByRole('button',{name:'Confirm drop / withdrawal',exact:true}).click();await expect(page.getByRole('dialog')).toBeHidden();expect(await facts(page)).toMatchObject({enrollment_id:null,balance_minor:0});
    await register(page);const later=await facts(page);expect(later.enrollment_id).not.toBe(before.enrollment_id);expect(later.contact_offering_id).not.toBe(before.contact_offering_id);expect(history.items.find(item=>item.version_id===later.contact_offering_id).definition.contact_hours.weekly_instruction_minutes).toBe(200);expect(later.balance_minor).toBe(10000);expect(await json(page,'/portal/api/register/',state.registration.original,{})).toEqual(state.registration.receipt);expect(await facts(page)).toEqual(later);
    expect((await page.request.get(base)).status()).toBe(403);expect((await page.request.post(base,{headers:staff,form:{_workspace_json:'{}'}})).status()).toBe(403);
});

test('contact-time stale and acknowledged saves retain raw zero and blank while actual catalog-duty loss retires an accepted current read',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,base,before}=state;await open(state);await input(office).fill('000');await save(state,200);
    await button(office,'Save working contact time').click();await expect(office.locator('#drawer-body')).toContainText('Compare current settings before saving again');await expect(input(office)).toHaveValue('000');await button(office,'Compare current contact time').click();await button(office,'Use current source and keep my contact-time draft').click();
    let writes=0,fail=false;await office.route('**/contact-hours/',async route=>{if(route.request().method()==='POST'){writes++;const response=await route.fetch();expect(response.status()).toBe(200);fail=true;return route.fulfill({response});}if(fail){fail=false;return route.fulfill({status:503,json:{error:'Fictional interrupted acknowledged calculation read.'}});}await route.continue();});
    await button(office,'Save working contact time').click();await expect(office.locator('#drawer-body')).toContainText('The save was acknowledged');await button(office,'Retry contact-time read').click();await expect(input(office)).toHaveValue('000');await expect(office.locator('#drawer-body')).toContainText('0.000 weekly contact hours');expect(writes).toBe(1);await office.unroute('**/contact-hours/');
    await input(office).fill('');await button(office,'Save working contact time').click();await expect(office.locator('#drawer-body')).toContainText('Working contact time saved');await expect(input(office)).toHaveValue('');await expect(office.locator('#drawer-body')).toContainText('Weekly instructional contact time is unknown.');expect(await facts(page)).toEqual(before);
    await input(office).fill('175');let release,arrive;const gate=new Promise(resolve=>{release=resolve;}),requested=new Promise(resolve=>{arrive=resolve;});let count=0;
    await office.route('**/contact-hours/',async route=>{if(route.request().method()==='GET'&&++count===1){const response=await route.fetch();expect(response.status()).toBe(200);arrive();await gate;return route.fulfill({response});}await route.continue();});
    await button(office,'Compare current contact time').click();await requested;await button(office,'Return to contact-time draft').click();await page.request.post('/fixture/contact-time-authority/');await button(office,'Compare current contact time').click();await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');release();
    await expect(office.locator('#drawer-body input')).toHaveCount(0);expect(await facts(page)).toEqual(before);await page.request.post('/fixture/contact-time-authority/?restore=1');await open(state);await expect(input(office)).toHaveValue('');expect((await json(office,base)).weekly_minutes).toBeNull();
});
