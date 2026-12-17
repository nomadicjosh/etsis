const {test,expect}=require('@playwright/test');
const {start,facts,post}=require('./student-workflows-helpers.cjs');
const staff={'X-Fictional-Staff':'1'},b=(page,name)=>page.getByRole('button',{name,exact:true});
const base='/sis/graduate-registration-policy/';
const studentFacts=({events,history_digest,...current})=>current;
const payload=request=>JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const gpa=page=>page.getByLabel('Minimum current undergraduate pursuit GPA',{exact:true});
const grade=page=>page.getByLabel('Minimum grade points in every completed graduate course',{exact:true});
const reason=page=>page.getByLabel('Reason for this decision',{exact:true});
async function json(page,path,data,headers=staff,status=200){const response=data===undefined?await page.request.get(path,{headers:{Accept:'application/json',...headers}}):await post(page,path,data,headers);expect(response.status(),path).toBe(status);expect(response.headers()['cache-control']).toContain('no-store');expect(response.headers()['phpdebugbar-id']).toBeUndefined();return response.json();}
async function setup(page){const ids=await start(page,'?graduate_policy=1'),before=await facts(page),office=await page.context().newPage();await office.setExtraHTTPHeaders(staff);await office.goto('/admin/workspace/registration/');return{ids,before,office,page};}
async function open({office}){await office.goto('/admin/workspace/registration/');await b(office,'Undergraduate access to graduate courses').click();await expect(gpa(office)).toBeVisible();}
async function draft({office,ids},enabled=true){await office.getByLabel('Require graduate-course eligibility and approvals',{exact:true}).setChecked(enabled);await office.getByLabel('Undergraduate academic level',{exact:true}).selectOption(ids.undergraduate_level);await office.getByLabel('Graduate academic level',{exact:true}).selectOption(ids.graduate_level);await gpa(office).fill('2.000');await grade(office).fill('0.000');await reason(office).fill('Fictional graduate policy browser decision.');}
async function publish(state,patch){const {office}=state,current=await json(office,base),review=await json(office,base+'review/',{rules:{...current.rules,...patch},version:current.version,reason:'Fictional competing institutional decision.'});return json(office,base+'publish/',review);}
async function register(page){await page.goto('/portal/student/registration/');await b(page,'Review & register').click();const requested=page.waitForRequest(r=>new URL(r.url()).pathname==='/portal/api/register/'),responded=page.waitForResponse(r=>new URL(r.url()).pathname==='/portal/api/register/');await page.getByRole('dialog').getByRole('button',{name:'Confirm registration',exact:true}).click();const original=payload(await requested),response=await responded;expect(response.status()).toBe(200);await expect(page.getByRole('dialog')).toBeHidden();return{original,receipt:await response.json()};}

test('unknown policy publication recovers its original result, enforces the real student gate and preserves accepted registration after later policy changes',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,ids,before}=state;expect(before).toMatchObject({persons:2,students:1,enrollment_id:null,balance_minor:null});await open(state);await draft(state);await b(office,'Review policy').click();await expect(b(office,'Publish policy')).toBeVisible();let writes=[];
    await office.route('**/graduate-registration-policy/publish/',async route=>{writes.push(payload(route.request()));const response=await route.fetch();expect(response.status()).toBe(200);if(writes.length===1)return route.abort('failed');await route.fulfill({response});});await b(office,'Publish policy').click();await expect(b(office,'Retry original request')).toBeVisible();const accepted=await json(office,base);expect(accepted.rules.enabled).toBe(true);await publish(state,{minimum_gpa_milli:3500});await b(office,'Retry original request').click();await expect(office.locator('#drawer-body')).toContainText('The current policy has changed since this publication was accepted');expect(writes).toHaveLength(2);expect(writes[1]).toEqual(writes[0]);expect((await facts(page)).events).toBe(before.events+2);await expect(office.getByRole('region',{name:'Current institutional policy',exact:true})).toContainText('3.500');expect(studentFacts(await facts(page))).toEqual(studentFacts(before));
    await page.goto('/portal/student/registration/');const blocked=await json(page,'/portal/api/registration/review/',{student_id:ids.student,assignment_id:ids.pursuit,section_id:ids.section,credits_milli:null,basis:'standard'},{});expect(blocked.students[0].readiness.find(check=>check.code==='graduate_academic').status).toBe('blocked');await json(page,'/portal/api/register/',{student_id:ids.student,assignment_id:ids.pursuit,section_id:ids.section,credits_milli:null,basis:'standard',operation_id:blocked.operation_id,revision:blocked.revision,review_token:blocked.review_token},{},422);expect(studentFacts(await facts(page))).toEqual(studentFacts(before));
    await office.unroute('**/graduate-registration-policy/publish/');await publish(state,{enabled:false});const registration=await register(page),registered=await facts(page);expect(registered).toMatchObject({students:1,balance_minor:10000});expect(registered.enrollment_id).toBeTruthy();const selected=await json(office,`/sis/sections/${ids.section}/course-definition/page/`,{});expect(selected.bound.version_id).toBe(ids.graduate_course_version);await publish(state,{enabled:true,minimum_gpa_milli:4000});const beforeRetry=await facts(page);expect(studentFacts(beforeRetry)).toEqual(studentFacts(registered));expect(await json(page,'/portal/api/register/',registration.original,{})).toEqual(registration.receipt);expect(await facts(page)).toEqual(beforeRetry);
    expect((await page.request.get(base)).status()).toBe(403);expect((await office.request.post(base+'review/',{form:{_workspace_json:'{}'}})).status()).toBe(403);
});

test('stale policy and history return preserve the complete draft; actual duty loss retires a held successful source read',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,ids,before}=state;await open(state);await draft(state);await gpa(office).fill('03.125');await grade(office).fill('');await reason(office).fill('Fictional retained policy reason.');await publish(state,{enabled:true,undergraduate_level_id:ids.undergraduate_level,graduate_level_id:ids.graduate_level,minimum_gpa_milli:3750});const afterPublication=await facts(page);expect(afterPublication.events).toBe(before.events+1);await b(office,'Review policy').click();await expect(office.locator('#drawer-body')).toContainText('fresh review');await b(office,'Back to policy').click();await b(office,'Check policy history').click();await b(office,'Run history check').click();await expect(office.getByRole('heading',{name:'Verified within this check',exact:true,level:3})).toBeVisible();await b(office,'Back to record').click();await expect(office.getByRole('region',{name:'Current institutional policy',exact:true})).toContainText('3.750');await b(office,'Use current source and keep my policy draft').click();await expect(gpa(office)).toHaveValue('03.125');await expect(grade(office)).toHaveValue('');await expect(reason(office)).toHaveValue('Fictional retained policy reason.');expect(await facts(page)).toEqual(afterPublication);
    let release,arrive;const gate=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});let reads=0;await office.route('**/graduate-registration-policy/',async route=>{if(route.request().method()==='GET'&&++reads===1){const response=await route.fetch();expect(response.status()).toBe(200);arrive();await gate;return route.fulfill({response});}await route.continue();});await b(office,'Compare current policy').click();await requested;await b(office,'Return to policy draft').click();expect((await page.request.post('/fixture/graduate-policy-authority/')).status()).toBe(200);await b(office,'Compare current policy').click();await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');release();await expect(office.locator('#drawer-body input')).toHaveCount(0);await expect(office.locator('#drawer-body')).not.toContainText('Fictional retained policy reason.');expect(await facts(page)).toEqual(afterPublication);await page.request.post('/fixture/graduate-policy-authority/?restore=1');await open(state);await expect(gpa(office)).toHaveValue('3.750');expect(await facts(page)).toEqual(afterPublication);
});

test('a saved graduate policy receipt retains its own thresholds and preserves a newer unfinished draft', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office } = state;
    await open(state);
    await draft(state);
    await b(office, 'Review policy').click();
    const body = office.locator('#drawer-body');
    const publication = await body.locator('code').last().textContent();
    const data = { publication_id: publication };
    expect(await json(office, base + 'receipt/', data)).toEqual({ receipt: null });
    let writes = 0;
    await office.route('**' + base + 'publish/', async route => {
        writes++;
        expect((await route.fetch()).status()).toBe(200);
        await route.abort('failed');
    });
    await b(office, 'Publish policy').press('Enter');
    const check = b(office, 'Check saved graduate policy');
    await expect(check).toBeVisible();
    await publish(state, { minimum_gpa_milli: 3500 });
    const before = await facts(page);
    await office.route('**' + base + 'receipt/', route => route.abort('failed'), { times: 1 });
    await check.press('Enter');
    await expect(body.getByText(/graduate policy could not be confirmed/)).toBeFocused();
    await check.press('Enter');
    await expect(body).toContainText('The current policy has changed since this publication was accepted');
    const { receipt } = await json(office, base + 'receipt/', data);
    expect(receipt).toMatchObject({ ...data, rules: { minimum_gpa_milli: 2000 }, current: { rules: { minimum_gpa_milli: 3500 } } });
    for (const key of ['actor_id', 'intent', 'reason', 'review_token']) expect(receipt).not.toHaveProperty(key);
    await json(office, base + 'receipt/', data, { ...staff, 'X-CSRF-Token': '' }, 403);
    await open(state);
    await expect(gpa(office)).toHaveValue('3.500');
    await gpa(office).fill('3.750');
    await reason(office).fill('Fictional private unfinished draft.');
    await body.locator('summary').filter({ hasText: 'Find graduate policy receipt' }).click();
    const input = body.getByLabel('Graduate policy publication reference');
    await input.fill(publication.toLowerCase());
    await input.press('Enter');
    await expect(body.getByRole('heading', { name: 'Original graduate policy publication' })).toBeFocused();
    await expect(body).toContainText('2.000');
    await expect(body.getByRole('region', { name: /^Current institutional policy · / })).toContainText('3.500');
    await expect(body).not.toContainText('Fictional private unfinished draft.');
    await b(office, 'Back to policy draft').click();
    await expect(gpa(office)).toHaveValue('3.750');
    await expect(reason(office)).toHaveValue('Fictional private unfinished draft.');
    await page.request.post('/fixture/graduate-policy-authority/');
    await json(office, base + 'receipt/', data, staff, 403);
    await page.request.post('/fixture/graduate-policy-authority/?restore=1');
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(before);
});
