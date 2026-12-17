const {test,expect}=require('@playwright/test');
const {start,facts,post}=require('./student-workflows-helpers.cjs');
const staff={'X-Fictional-Staff':'1'};
const b=(page,name)=>page.getByRole('button',{name,exact:true});
const payload=request=>JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
function studentFacts(value){const {events,history_digest,...rest}=value;return rest;}
async function json(page,path,data,headers=staff,status=200){const response=data===undefined?await page.request.get(path,{headers:{Accept:'application/json',...headers}}):await post(page,path,data,headers);expect(response.status(),path).toBe(status);expect(response.headers()['cache-control']).toContain('no-store');expect(response.headers()['phpdebugbar-id']).toBeUndefined();return response.json();}
async function student(state){const {office}=state;await office.goto('/admin/workspace/students/');await office.getByRole('searchbox',{name:'Search this workspace',exact:true}).fill('Fictional');await b(office,'Search').click();await b(office,'Fictional Browser Student').click();}
async function register(page,section){await page.goto(`/portal/student/registration/?section=${section}`);await b(page,'Review & register').click();const requested=page.waitForRequest(r=>new URL(r.url()).pathname==='/portal/api/register/'),responded=page.waitForResponse(r=>new URL(r.url()).pathname==='/portal/api/register/');await page.getByRole('dialog').getByRole('button',{name:'Confirm registration',exact:true}).click();const command=payload(await requested),response=await responded;expect(response.status()).toBe(200);await expect(page.getByRole('dialog')).toBeHidden();return{command,receipt:await response.json()};}
async function setup(page){const errors=[];page.on('pageerror',error=>errors.push(error.message));const ids=await start(page,'?hiatus=1&hold_follow_up=1&hold_handoff=1'),registration=await register(page,ids.section),office=await page.context().newPage();office.on('pageerror',error=>errors.push(error.message));await office.setExtraHTTPHeaders(staff);return{page,office,ids,errors,registration,before:await facts(page)};}
async function work(state,assignee,on){const current=await json(state.office,state.base+'follow-up/');return json(state.office,state.base+'follow-up/save/',{office_id:current.office_id,work_revision:Number(current.work_revision),assigned_user_id:assignee,follow_up_on:on});}
async function move(state,to,reason){const plan=await json(state.office,state.base+'handoff/review/',{to_office_id:to,reason});const command={review_token:plan.review_token,acknowledge_access:true};return{command,receipt:await json(state.office,state.base+'handoff/confirm/',command)};}
async function blocked(state){const {page,ids}=state;await page.goto(`/portal/student/registration/?section=${ids.next_section}`);const plan=await json(page,'/portal/api/registration/review/',{student_id:ids.student,section_id:ids.next_section,basis:'standard'},{});expect(plan.students[0].issues.length).toBeGreaterThan(0);await json(page,'/portal/api/register/',{student_id:ids.student,section_id:ids.next_section,basis:'standard',operation_id:plan.operation_id,revision:plan.revision,review_token:plan.review_token},{},422);await expect(page.locator('main')).not.toContainText('Fictional private placement evidence.');}

async function endApi(state,date,reason){const current=await json(state.office,state.base),operation=await json(state.office,'/sis/ui/operation-id/');const command={operation_id:operation.id,revision:current.revision,ends_on:date,reason};return{command,receipt:await json(state.office,state.base+'end/',command)};}
async function noteApi(state,note){const operation=await json(state.office,'/sis/ui/operation-id/'),command={operation_id:operation.id,note};return{command,receipt:await json(state.office,state.base+'notes/append/',command)};}
const input=(page,name)=>page.getByLabel(name,{exact:true});
const raw='  Fictional private placement evidence. <img src=x>\n';
async function draft(state,officeId=state.ids.hold_office){const {office}=state;await input(office,'Owning office').selectOption(officeId);await input(office,'Restriction code').fill('  FICTIONAL.PLACE  ');await input(office,'Severity (99+ blocks student registration)').fill('100');await input(office,'Starts on').fill('2026-08-01');await input(office,'Ends on (optional)').fill('2026-08-20');await input(office,'Also block staff registration').check();await input(office,'Initial staff note').fill(raw);}
async function directory(state){await state.office.goto('/admin/workspace/holds/');await b(state.office,'Place a hold').click();}
async function choose(state){await state.office.getByRole('searchbox',{name:'Find a person for a hold',exact:true}).fill('Fictional Browser');await b(state.office,'Search people').click();await state.office.getByRole('button',{name:/^Fictional Browser Student · /}).click();await expect(input(state.office,'Restriction code')).toBeVisible();}

test('lost placement reply preserves later notes, handoff, follow-up, clearance and billed registration under exact retries',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,ids,before,registration}=state;expect(before).toMatchObject({persons:4,students:1,credits:1,balance_minor:10000});await student(state);await b(office,'Place a restriction').click();await draft(state);const commands=[];await office.route('**/sis/restrictions/',async route=>{commands.push(payload(route.request()));const response=await route.fetch();expect(response.status()).toBe(201);if(commands.length===1)return route.abort('failed');await route.fulfill({response});});await b(office,'Place restriction').click();await expect(b(office,'Retry original request')).toBeVisible();for(const name of ['Owning office','Restriction code','Severity (99+ blocks student registration)','Starts on','Ends on (optional)','Also block staff registration','Initial staff note'])await expect(input(office,name)).toBeDisabled();state.hold=commands[0].operation_id;state.base=`/sis/restrictions/${state.hold}/`;expect(await json(office,state.base)).toMatchObject({person_id:commands[0].person_id,code:'FICTIONAL.PLACE',severity:100,ends_on:'2026-08-20',blocks_staff:true});await blocked(state);await noteApi(state,'Fictional later independent note.');await move(state,ids.handoff_library,'Fictional separately authorized receiving-office handoff.');await work(state,ids.hold_staff,'2026-08-14');await endApi(state,'2026-08-09','Fictional independent earlier clearance.');await register(page,ids.next_section);const final=await facts(page),notes=await json(office,state.base+'notes/',{}),workNow=await json(office,state.base+'follow-up/');expect(final).toMatchObject({persons:4,students:1,credits:2,enrollment_id:before.enrollment_id,credit_id:before.credit_id,balance_minor:17500});
    const lookup = office.waitForResponse(r => new URL(r.url()).pathname === '/sis/restrictions/placement/receipt/');
    await b(office, 'Check recorded placement').press('Enter');
    const receipt = await lookup;
    expect(receipt.status()).toBe(200);
    expect(receipt.headers()['cache-control']).toContain('no-store');
    expect(receipt.headers()['phpdebugbar-id']).toBeUndefined();
    expect(payload(receipt.request())).toEqual(commands[0]);
    expect(await receipt.json()).toEqual({ id: state.hold });
    await expect(office.getByRole('region',{name:'Acknowledged hold placement'})).toContainText('2026-08-20');await expect(office.getByRole('region',{name:'Acknowledged hold placement'})).toContainText(raw.trim());await expect(office.getByRole('region',{name:'Current hold facts'})).toContainText('Fictional Library');await expect(office.getByRole('region',{name:'Current hold facts'})).toContainText('2026-08-09');expect(commands).toHaveLength(1);expect(await facts(page)).toEqual(final);expect(await json(office,state.base+'notes/',{})).toEqual(notes);expect(await json(office,state.base+'follow-up/')).toEqual(workNow);expect(await json(office,'/sis/restrictions/',commands[0],staff,201)).toEqual({id:state.hold});expect(await json(page,'/portal/api/register/',registration.command,{})).toEqual(registration.receipt);expect(await facts(page)).toEqual(final);expect((await post(page,'/sis/restrictions/',commands[0])).status()).toBe(403);expect((await office.request.post('/sis/restrictions/',{form:{_workspace_json:JSON.stringify(commands[0])}})).status()).toBe(403);expect(state.errors).toEqual([]);
});

test('minimal person lookup and placement refuse real authority loss, retire older results and recover accepted current-read failure',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,ids,before}=state;await directory(state);await choose(state);await draft(state,ids.handoff_library);await page.request.post('/fixture/hold-handoff-authority/?receiving=1');const refused=office.waitForResponse(r=>new URL(r.url()).pathname==='/sis/restrictions/'&&r.request().method()==='POST');await b(office,'Place restriction').click();expect((await refused).status()).toBe(403);await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');await expect(input(office,'Initial staff note')).toHaveCount(0);expect(await facts(page)).toEqual(before);await page.request.post('/fixture/hold-handoff-authority/?receiving=1&restore=1');
    await directory(state);const search=office.getByRole('searchbox',{name:'Find a person for a hold',exact:true});await search.fill('Fictional');let release,arrive;const held=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});let lookups=0;await office.route('**/sis/offices/people/',async route=>{if(++lookups===1){const response=await route.fetch();expect(response.status()).toBe(200);arrive();await held;return route.fulfill({response});}await route.continue();});await b(office,'Search people').click();await requested;await search.fill('Fictional Browser');await page.request.post('/fixture/hold-follow-up-authority/');await b(office,'Search people').click();await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');release();await expect(office.getByRole('region',{name:'Hold subject matches'})).toHaveCount(0);await expect(search).toHaveCount(0);expect(await facts(page)).toEqual(before);await page.request.post('/fixture/hold-follow-up-authority/?restore=1');
    await directory(state);await choose(state);await draft(state);let failRead=true;await office.route(/\/sis\/restrictions\/[0-9A-HJKMNP-TV-Z]{26}\/$/,async route=>{if(failRead){failRead=false;return route.fulfill({status:503,json:{error:'Fictional unavailable current placement facts.'}});}await route.continue();});const accepted=office.waitForResponse(r=>new URL(r.url()).pathname==='/sis/restrictions/'&&r.request().method()==='POST');await b(office,'Place restriction').click();const response=await accepted;expect(response.status()).toBe(201);state.hold=(await response.json()).id;state.base=`/sis/restrictions/${state.hold}/`;await expect(office.getByRole('region',{name:'Acknowledged hold placement'})).toContainText(raw.trim());await expect(office.locator('#drawer-body')).toContainText('The placement was accepted, but current facts could not be read');const recorded=await facts(page);expect(studentFacts(recorded)).toEqual(studentFacts(before));await b(office,'Retry current hold read').click();await expect(office.getByRole('region',{name:'Current hold facts'})).toBeVisible();expect(await facts(page)).toEqual(recorded);await blocked(state);expect(await facts(page)).toEqual(recorded);await b(office,'Review current hold').click();await expect(b(office,'Back to holds')).toBeVisible();await expect(b(office,'Back to student')).toHaveCount(0);await b(office,'Set or shorten end date').click();await input(office,'Ends on').fill('2026-08-09');await input(office,'Reason for ending the hold').fill('Fictional separately authorized clearance after placement recovery.');await b(office,'Save restriction end date').click();await expect(office.getByRole('region',{name:'Current hold facts'})).toContainText('ended');await register(page,ids.next_section);const final=await facts(page);expect(final).toMatchObject({persons:4,students:1,credits:2,enrollment_id:before.enrollment_id,credit_id:before.credit_id,balance_minor:17500});expect(state.errors).toEqual([]);
});

test('the selected hold subject receives a private directory notice only after selection and clears on denial', async ({ page }) => {
    const state = await setup(page);
    const { office, ids } = state;
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await b(choice, 'Request directory restriction').click();
    await choice.getByRole('checkbox').check();
    await b(choice, 'Confirm directory restriction').click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const calls = [];
    const path = `/sis/offices/people/${ids.person}/directory-privacy/`;
    office.on('request', request => {
        if (request.url().includes('/directory-privacy/')) calls.push(new URL(request.url()).pathname);
    });
    await directory(state);
    await input(office, 'Find a person for a hold').fill('Fictional Browser');
    const search = office.waitForResponse(r => new URL(r.url()).pathname === '/sis/offices/people/');
    await b(office, 'Search people').press('Enter');
    const matches = await (await search).json();
    expect(Object.keys(matches.items[0]).sort()).toEqual(['family_name', 'given_name', 'id', 'institutional_id']);
    expect(calls).toEqual([]);
    const read = office.waitForResponse(r => new URL(r.url()).pathname === path);
    await office.getByRole('button', { name: /^Fictional Browser Student · / }).press('Enter');
    const response = await read;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await response.json()).toMatchObject({ person_id: ids.person, student_id: ids.student, status: 'restricted' });
    expect((await page.request.get(path, { headers: { Accept: 'application/json' } })).status()).toBe(403);
    const notice = office.getByRole('region', { name: 'Student directory privacy' });
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await expect(notice).toContainText('Fictional Browser Student');
    await draft(state, ids.handoff_library);
    const before = await facts(page);
    await page.request.post('/fixture/hold-handoff-authority/?receiving=1');
    await b(office, 'Place restriction').click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional Browser Student');
    await expect(notice).not.toContainText('FERPA directory restriction recorded');
    expect(await facts(page)).toEqual(before);
    expect(state.errors).toEqual([]);
});

test('revoking student read clears the hold notice while preserving separately authorized office work', async ({ page }) => {
    const state = await setup(page);
    const { office, ids } = state;
    await directory(state);
    await choose(state);
    const notice = office.getByRole('region', { name: 'Student directory privacy' });
    await expect(notice).toContainText('Fictional Browser Student');
    await draft(state);
    await page.request.post('/fixture/hold-follow-up-authority/?read=1');
    const denied = office.waitForResponse(r => new URL(r.url()).pathname === `/sis/offices/people/${ids.person}/directory-privacy/`);
    await b(notice, 'Refresh privacy status').press('Enter');
    expect((await denied).status()).toBe(403);
    await expect(notice).not.toContainText('Fictional Browser Student');
    await expect(input(office, 'Initial staff note')).toHaveValue(raw);
    const calls = [];
    office.on('request', request => { if (request.url().includes('/directory-privacy/')) calls.push(request.url()); });
    await directory(state);
    await choose(state);
    await expect(notice).toHaveCount(0);
    expect(calls).toEqual([]);
    expect(await facts(page)).toEqual(state.before);
    expect(state.errors).toEqual([]);
});
