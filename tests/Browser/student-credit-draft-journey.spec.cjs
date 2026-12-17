const {test,expect}=require('@playwright/test');
const {start,facts,post}=require('./student-workflows-helpers.cjs');
const {recordAction}=require('./support/workspace-actions.cjs');
const staff={'X-Fictional-Staff':'1'};
const payload=request=>JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const button=(page,name)=>page.getByRole('button',{name,exact:true});
async function json(page,path,data,headers=staff,status=200) {
    const response=data===undefined?await page.request.get(path,{headers:{Accept:'application/json',...headers}}):await post(page,path,data,headers);
    expect(response.status(),path).toBe(status);expect(response.headers()['cache-control']).toContain('no-store');expect(response.headers()['phpdebugbar-id']).toBeUndefined();return response.json();
}
async function register(page,value) {
    await page.goto('/portal/student/registration/');await button(page,'Review & register').click();
    await page.getByRole('group',{name:'Academic credits for this registration',exact:true}).getByRole('spinbutton').fill(value);await button(page,'Refresh review').click();
    const requested=page.waitForRequest(r=>new URL(r.url()).pathname==='/portal/api/register/'),response=page.waitForResponse(r=>new URL(r.url()).pathname==='/portal/api/register/');
    await page.getByRole('dialog').getByRole('button',{name:'Confirm registration',exact:true}).click();
    const original=payload(await requested),accepted=await response;expect(accepted.status()).toBe(200);await expect(page.getByRole('dialog')).toBeHidden();return {original,receipt:await accepted.json()};
}
async function setup(page) {
    const ids=await start(page,'?credit_drafts=1'),registration=await register(page,'1.5');
    const office=await page.context().newPage();await office.setExtraHTTPHeaders(staff);await office.goto('/admin/');
    return {ids,office,registration,before:await facts(page),course:`/sis/ui/catalog/courses/${ids.credit_course}/credits/`,section:`/sis/ui/catalog/sections/${ids.section}/credits/`};
}
async function open(state,kind='sections') {
    const {office,ids}=state;await office.goto(`/admin/workspace/${kind}/`);
    await button(office,kind==='courses'?'Computing':`${ids.course_code}-01`).click();await recordAction(office,kind==='courses'?'Course credit policy':'Offering credits');
}
async function owner(page,state,value) {
    const data=await json(page,`/portal/api/students/${state.ids.student}/transcript/`,undefined,{});
    expect(data.items).toHaveLength(1);expect(data.items[0].attempted_milli).toBe(value);
}
async function save(state,kind,value,selectable=false) {
    const source=await json(state.office,state[kind]);return json(state.office,state[kind],kind==='course'
        ?{revision:source.revision,credits_milli:value,minimum_milli:value,maximum_milli:value,increment_milli:0}
        :{revision:source.revision,use_default:false,offering_credits_milli:value,student_selectable:selectable});
}

test('retrying an interrupted registration review preserves the selected credits and requires fresh confirmation', async ({ page }) => {
    const ids = await start(page, '?credit_drafts=1');
    await page.goto('/portal/student/registration/');
    await button(page, 'Review & register').click();
    const dialog = page.getByRole('dialog');
    const credits = dialog.getByRole('group', { name: 'Academic credits for this registration' }).getByRole('spinbutton');
    const checks = dialog.locator('details[data-checks-attention]');
    const confirm = dialog.getByRole('button', { name: 'Confirm registration', exact: true });
    const refresh = dialog.getByRole('button', { name: 'Refresh review', exact: true });
    await checks.getByText('Registration checks', { exact: true }).press('Enter');
    await credits.fill('1.5');
    const before = await facts(page);
    const attempts = [];
    await page.route('**/portal/api/registration/review/', async route => {
        attempts.push(payload(route.request()));
        if (attempts.length === 1) return route.abort('failed');
        await route.continue();
    });
    await refresh.press('Enter');
    await expect(dialog.getByRole('alert')).toHaveText('The eligibility review could not be loaded. Choose Refresh review to try again.');
    await expect(credits).toHaveValue('1.5');
    await expect(confirm).toBeDisabled();
    expect(await facts(page)).toEqual(before);

    await refresh.press('Enter');
    await expect(confirm).toBeEnabled();
    await expect(credits).toHaveValue('1.5');
    await expect(checks).toHaveAttribute('open', '');
    expect(attempts).toHaveLength(2);
    expect(attempts[0]).toMatchObject({ student_id: ids.student, section_id: ids.section, credits_milli: 1500 });
    expect(attempts[1]).toEqual(attempts[0]);
    const accepted = page.waitForResponse(response => new URL(response.url()).pathname === '/portal/api/register/');
    await confirm.press('Enter');
    expect((await accepted).status()).toBe(200);
    await expect(dialog).toBeHidden();
    await expect(page.getByText('Credits at registration: 1.5', { exact: true })).toBeVisible();
    await owner(page, { ids }, 1500);
});

test('offering credit uncertainty preserves a later draft and original student choice through genuine future publication and re-registration',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,section,ids,before}=state;await open(state);
    await office.getByLabel('Use the retained course default',{exact:true}).uncheck();await office.getByLabel('Default credits for this offering',{exact:true}).fill('4.500');
    await office.getByLabel('Allow each student to choose credits within the published range',{exact:true}).uncheck();let writes=0;
    await office.route('**/credits/',async route=>{if(route.request().method()!=='POST')return route.continue();writes++;const response=await route.fetch();expect(response.status()).toBe(200);await route.abort('failed');});
    await button(office,'Save credit draft').click();await expect(office.locator('#drawer-body')).toContainText('The save result is unknown');await office.unroute('**/credits/');
    expect(await facts(page)).toEqual(before);await save(state,'section',5500,true);await owner(page,state,1500);
    let reads=0;await office.route('**/credits/',async route=>{if(route.request().method()==='GET'&&++reads===1)return route.fulfill({status:503,json:{error:'Fictional private interrupted credit read'}});await route.continue();});
    await button(office,'Compare current credit settings').click();await button(office,'Retry credit settings read').click();
    await expect(office.getByRole('region',{name:'Current saved credit settings'})).toContainText('5.5');await expect(office.getByRole('region',{name:'Your unfinished credit draft'})).toContainText('4.500');
    await button(office,'Replace credit draft with current settings').click();await button(office,'Review publication').click();await expect(office.locator('#drawer-title')).toHaveText('Published section details');
    await button(office,'Back to section').click();await recordAction(office,'Offering credits');await expect(office.getByLabel('Default credits for this offering',{exact:true})).toHaveValue('5.5');expect(writes).toBe(1);expect(await facts(page)).toEqual(before);
    const base=`/sis/sections/${ids.section}/publication/`,source=await json(office,base+'setup/',{});
    const plan=await json(office,base+'review/',{instruction_starts_on:source.term.starts_on,instruction_ends_on:source.term.ends_on,reason:'Fictional future credit choice publication.',create_in_moodle:false});
    const published=await json(office,base+'commit/',{review_token:plan.review_token});
    const amendment=await json(office,base+'amendment-review/',{version_id:published.operation_id,reason:'Fictional future registrations retain individual choices.'});await json(office,base+'amend/',{review_token:amendment.review_token});
    await owner(page,state,1500);const amended=await facts(page);expect(amended.enrollment_id).toBe(before.enrollment_id);expect(amended.financial_digest).toBe(before.financial_digest);
    await page.goto('/portal/student/registration/');await button(page,'Drop / withdraw').click();await page.getByRole('dialog').getByRole('button',{name:'Confirm drop / withdrawal',exact:true}).click();await expect(page.getByRole('dialog')).toBeHidden();
    expect(await facts(page)).toMatchObject({enrollment_id:null,balance_minor:0});await register(page,'4.5');await owner(page,state,4500);const later=await facts(page);
    expect(later.enrollment_id).not.toBe(before.enrollment_id);expect(later.balance_minor).toBe(10000);
    const original = state.registration.receipt;
    expect(original.registrations[0].registered_milli).toBe(1500);
    const { status, ...saved } = original;
    expect(status).toBe('registered');
    expect(await json(page, `/portal/api/students/${ids.student}/registration-receipts/${original.batch_id}/`, undefined, {})).toEqual(saved);
    expect(await json(page,'/portal/api/register/',state.registration.original,{})).toEqual(state.registration.receipt);expect(await facts(page)).toEqual(later);
    expect((await page.request.get(section)).status()).toBe(403);expect((await page.request.post(section,{headers:staff,form:{_workspace_json:JSON.stringify({})}})).status()).toBe(403);
});

test('course credit draft unknown and stale saves preserve raw zero and original retained offering while actual catalog-duty loss retires a delayed read',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,course,before}=state;await open(state,'courses');
    await office.getByLabel('Course credit rule',{exact:true}).selectOption('fixed');await office.getByLabel('Default academic credits',{exact:true}).fill('0');
    await office.route('**/credits/',async route=>{if(route.request().method()!=='POST')return route.continue();const response=await route.fetch();expect(response.status()).toBe(200);await route.abort('failed');});
    await button(office,'Save credit draft').click();await expect(office.locator('#drawer-body')).toContainText('The save result is unknown');await office.unroute('**/credits/');
    await save(state,'course',5000);await button(office,'Compare current credit settings').click();await expect(office.getByRole('region',{name:'Your unfinished credit draft'})).toContainText('Default academic credits: 0');
    await button(office,'Use current source and keep my credit draft').click();await expect(office.getByLabel('Minimum academic credits',{exact:true})).toHaveValue('1');
    await button(office,'Save credit draft').click();await expect(button(office,'Review publication')).toBeVisible();expect(await facts(page)).toEqual(before);
    await office.getByLabel('Default academic credits',{exact:true}).fill('1.000');await save(state,'course',2000);await button(office,'Save credit draft').click();
    await expect(office.locator('#drawer-body')).toContainText('Compare current settings before saving again');await button(office,'Compare current credit settings').click();await button(office,'Use current source and keep my credit draft').click();
    await expect(office.getByLabel('Default academic credits',{exact:true})).toHaveValue('1.000');await button(office,'Save credit draft').click();await expect(button(office,'Review publication')).toBeVisible();
    let release,arrive;const gate=new Promise(resolve=>{release=resolve;}),requested=new Promise(resolve=>{arrive=resolve;});let count=0;
    await office.route('**/credits/',async route=>{if(route.request().method()==='GET'&&++count===1){const response=await route.fetch();expect(response.status()).toBe(200);arrive();await gate;return route.fulfill({response});}await route.continue();});
    await office.getByLabel('Default academic credits',{exact:true}).fill('3.500');await button(office,'Compare current credit settings').click();await requested;await button(office,'Return to credit draft').click();
    await page.request.post('/fixture/credit-draft-authority/');await button(office,'Compare current credit settings').click();await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');release();
    await expect(office.locator('#drawer-body input')).toHaveCount(0);expect(await facts(page)).toEqual(before);await page.request.post('/fixture/credit-draft-authority/?restore=1');
    await open(state,'courses');await expect(office.getByLabel('Default academic credits',{exact:true})).toHaveValue('1');expect((await json(office,course)).credits_milli).toBe(1000);
    const retained=await json(office,state.section);expect(retained.credits_milli).toBe(3000);expect(retained.credit_policy).toEqual({minimum_milli:1000,maximum_milli:6000,increment_milli:500});await owner(page,state,1500);expect(await facts(page)).toEqual(before);
});

test('a substituted quantity in the returned review clears the private draft before registration', async ({ page }) => {
    await start(page, '?credit_drafts=1');
    await page.goto('/portal/student/registration/');
    await button(page, 'Review & register').click();
    const dialog = page.getByRole('dialog');
    const credits = dialog.getByRole('group', { name: 'Academic credits for this registration' }).getByRole('spinbutton');
    await credits.fill('1.5');
    const before = await facts(page);
    await page.route('**/portal/api/registration/review/', async route => {
        const response = await route.fetch();
        const review = await response.json();
        expect(review.students[0].credits_milli).toBe(1500);
        review.students[0].credits_milli = 3000;
        await route.fulfill({ response, json: review });
    });
    await button(dialog, 'Refresh review').press('Enter');
    await expect(dialog.getByRole('alert')).toContainText('Private registration details');
    await expect(button(dialog, 'Confirm registration')).toHaveCount(0);
    await expect(credits).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
});
