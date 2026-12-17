const {test,expect}=require('@playwright/test');
const {start,facts,post}=require('./student-workflows-helpers.cjs');
const {recordAction}=require('./support/workspace-actions.cjs');
const staff={'X-Fictional-Staff':'1'},button=(page,name)=>page.getByRole('button',{name,exact:true});
const payload=request=>JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
async function json(page,path,data,headers=staff,status=200){const response=await post(page,path,data,headers);expect(response.status(),path).toBe(status);expect(response.headers()['cache-control']).toContain('no-store');expect(response.headers()['phpdebugbar-id']).toBeUndefined();return response.json();}
async function setup(page){const ids=await start(page,'?prerequisite_exceptions=1');await page.goto('/portal/student/registration/');const office=await page.context().newPage();await office.setExtraHTTPHeaders(staff);await office.goto('/admin/workspace/students/');return{ids,office,base:`/sis/students/${ids.student}/programs/${ids.exception_pursuit}/prerequisite-exceptions/${ids.section}/`};}
async function open(state){const {office,ids}=state;await office.goto('/admin/workspace/students/');await office.locator('#directory-search').fill('Browser Student');await office.locator('#directory-search').press('Enter');await button(office,'Fictional Browser Student').click();await recordAction(office,'Prerequisite exceptions');await office.getByRole('button',{name:new RegExp(`${ids.course_code}-01`)}).click();await expect(office.getByLabel('Reason',{exact:true})).toBeVisible();}
async function decision(state,expires,reason){const {office,base}=state,source=await json(office,base+'view/',{}),review=await json(office,base+'review/',{expires_at:expires,revision:source.revision,reason});const command={stream_id:review.stream_id,operation_id:review.operation_id,approval:review.approval,revision:review.revision,reason:review.reason,review_token:review.review_token};return{command,receipt:await json(office,base+'commit/',command)};}
async function register(page){await page.goto('/portal/student/registration/');await button(page,'Review & register').click();const request=page.waitForRequest(r=>new URL(r.url()).pathname==='/portal/api/register/'),response=page.waitForResponse(r=>new URL(r.url()).pathname==='/portal/api/register/');await page.getByRole('dialog').getByRole('button',{name:'Confirm registration',exact:true}).click();const original=payload(await request),accepted=await response;expect(accepted.status()).toBe(200);await expect(page.getByRole('dialog')).toBeHidden();return{original,receipt:await accepted.json()};}
async function draft(state,reason,expiry='2026-08-20T17:00'){await state.office.getByLabel('Expires at',{exact:true}).fill(expiry);await state.office.getByLabel('Reason',{exact:true}).fill(reason);}

test('unknown approval recovery returns its original receipt after genuine student registration and revocation while later drop and renewal retain billing lineage',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,base}=state;await button(page,'Review & register').click();await expect(page.getByRole('dialog').getByRole('button',{name:'Confirm registration',exact:true})).toBeDisabled();await expect(page.getByRole('dialog')).toContainText('prerequisite');await open(state);await draft(state,'Fictional original prerequisite approval.');const reviewed=office.waitForResponse(r=>r.url().endsWith('/review/'));await button(office,'Review approval').click();expect((await reviewed).status()).toBe(200);let writes=0,original=null;
    await office.route('**/prerequisite-exceptions/**/commit/',async route=>{writes++;original=payload(route.request());const response=await route.fetch();expect(response.status()).toBe(200);await route.abort('failed');});await button(office,'Confirm exception').click();await expect(button(office,'Retry original request')).toBeVisible();
    const registration=await register(page),registered=await facts(page);expect(registered).toMatchObject({balance_minor:10000,student_credits:1});const revocation=await decision(state,null,'Fictional later prerequisite revocation.');const later=await facts(page);expect(later.enrollment_id).toBe(registered.enrollment_id);expect(later.credit_id).toBe(registered.credit_id);expect(later.financial_digest).toBe(registered.financial_digest);
    const proofResponse=office.waitForResponse(r=>r.url().includes('/receipts/'));await button(office,'Check saved prerequisite decision').press('Enter');const originalProof=await proofResponse;expect(originalProof.status()).toBe(200);expect(originalProof.request().method()).toBe('GET');expect(originalProof.headers()['cache-control']).toContain('no-store');expect(originalProof.headers()['phpdebugbar-id']).toBeUndefined();expect(await originalProof.json()).toMatchObject({operation_id:original.operation_id,approval:original.approval,status:'approved',version:1});await expect(office.locator('#drawer-body')).toContainText('Original decision acknowledged: approval saved at version 1');await expect(office.getByRole('region',{name:'Current exception'})).toContainText('No prerequisite exception');expect(await facts(page)).toEqual(later);expect(writes).toBe(1);await office.unroute('**/prerequisite-exceptions/**/commit/');
    await open(state);
    await button(office, 'Find a saved prerequisite decision').click();
    await office.getByLabel('Prerequisite decision reference', { exact: true }).fill(original.operation_id);
    await button(office, 'Check saved prerequisite decision').press('Enter');
    const old = office.getByRole('region', { name: 'Original prerequisite decision', exact: true });
    await expect(old).toContainText('approval saved at version 1');
    await expect(old).not.toContainText('Fictional original prerequisite approval');
    await office.route('**' + base + 'view/', route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    const compare = button(office, 'Compare current prerequisite exception');
    await compare.press('Enter');
    await expect(office.locator('#drawer-body').getByRole('alert')).toBeVisible();
    await expect(old).toContainText('approval saved at version 1');
    await compare.press('Enter');
    const current = office.getByRole('region', { name: 'Current prerequisite exception', exact: true });
    await expect(current.getByRole('heading')).toBeFocused();
    await expect(current).toContainText('No prerequisite exception');
    await button(office, 'Read current prerequisite exception').click();
    await expect(office.getByRole('region', { name: 'Current exception' })).toContainText('No prerequisite exception');
    const address=base+'receipts/'+original.operation_id+'/';expect((await page.request.get(address,{headers:{Accept:'application/json'}})).status()).toBe(403);await page.request.post('/fixture/prerequisite-exception-authority/');expect((await office.request.get(address,{headers:{...staff,Accept:'application/json'}})).status()).toBe(403);await page.request.post('/fixture/prerequisite-exception-authority/?restore=1');
    const history=await json(office,base+'history/',{});expect(history.items.map(row=>row.approval===null)).toEqual([false,true]);expect(history.items[1].reason).toBe('Fictional later prerequisite revocation.');expect(revocation.receipt.status).toBe('revoked');
    await page.goto('/portal/student/registration/');await button(page,'Drop / withdraw').click();await page.getByRole('dialog').getByRole('button',{name:'Confirm drop / withdrawal',exact:true}).click();await expect(page.getByRole('dialog')).toBeHidden();expect(await facts(page)).toMatchObject({enrollment_id:null,balance_minor:0});await button(page,'Review & register').click();await expect(page.getByRole('dialog').getByRole('button',{name:'Confirm registration',exact:true})).toBeDisabled();
    await draft(state,'Fictional renewed prerequisite approval.','2026-08-25T17:00');await button(office,'Review approval').click();await button(office,'Confirm exception').click();await expect(office.locator('#drawer-body')).toContainText('approval saved at version 3');await register(page);const renewed=await facts(page);expect(renewed.enrollment_id).not.toBe(registered.enrollment_id);expect(renewed.balance_minor).toBe(10000);await json(office,base+'commit/',original);expect(await facts(page)).toEqual(renewed);expect(await json(page,'/portal/api/register/',registration.original,{})).toEqual(registration.receipt);expect(await facts(page)).toEqual(renewed);
    expect((await post(page,base+'view/',{})).status()).toBe(403);expect((await office.request.post(base+'commit/',{form:{_workspace_json:JSON.stringify(original)}})).status()).toBe(403);
});

test('genuine stale renewal preserves expiry and reason, retries an acknowledged-save read and clears private history after independent duty loss',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,base}=state;await decision(state,'2026-08-20T17:00:00Z','Fictional initial approval.');await open(state);await draft(state,' Fictional unfinished renewal. ','2026-08-25T17:00');await button(office,'Review renewal').click();await decision(state,'2026-08-22T17:00:00Z','Fictional competing renewal.');await button(office,'Confirm exception').click();await button(office,'Back to edit').click();await expect(office.getByLabel('Reason',{exact:true})).toHaveValue(' Fictional unfinished renewal. ');await expect(button(office,'Review renewal')).toBeDisabled();await button(office,'Refresh exception source').click();await expect(office.getByLabel('Expires at',{exact:true})).toHaveValue('2026-08-25T17:00');await button(office,'Review renewal').click();let writes=0,failed=false;
    await office.route('**/prerequisite-exceptions/**',async route=>{if(route.request().url().endsWith('/commit/')){writes++;const response=await route.fetch();expect(response.status()).toBe(200);failed=true;return route.fulfill({response});}if(failed&&route.request().url().endsWith('/view/')){failed=false;return route.fulfill({status:503,json:{error:'Fictional interrupted current-exception read.'}});}await route.continue();});await button(office,'Confirm exception').click();await expect(office.locator('#drawer-body')).toContainText('approval saved at version 3');await button(office,'Retry exception read').click();await expect(button(office,'Review renewal')).toBeVisible();expect(writes).toBe(1);await office.unroute('**/prerequisite-exceptions/**');await register(page);const before=await facts(page);
    await draft(state,'Private fictional next renewal.','2026-08-26T17:00');let release,arrive;const gate=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});let count=0;await office.route('**/prerequisite-exceptions/**/history/',async route=>{if(++count===1){const response=await route.fetch();expect(response.status()).toBe(200);arrive();await gate;return route.fulfill({response});}await route.continue();});await button(office,'History').click();await requested;await button(office,'Back to exception').click();await page.request.post('/fixture/prerequisite-exception-authority/');await button(office,'History').click();await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');release();await expect(office.locator('#drawer-body textarea')).toHaveCount(0);expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/prerequisite-exception-authority/?restore=1');await open(state);await expect(office.getByLabel('Reason',{exact:true})).toHaveValue('');expect((await json(office,base+'view/',{})).state.position).toBe(3);expect(await facts(page)).toEqual(before);
});

test('an expired prerequisite approval remains in history and requires a fresh registration review', async ({ page }) => {
    const state = await setup(page);
    const { office, base } = state;
    const approval = await decision(state, '2026-08-20T17:00:00Z', 'Fictional short prerequisite approval.');
    await button(page, 'Review & register').click();
    const confirm = button(page, 'Confirm registration');
    await expect(confirm).toBeEnabled();
    const before = await facts(page);
    expect((await page.request.post('/fixture/advance/?phase=withdrawal')).status()).toBe(200);
    const refused = page.waitForResponse('**/portal/api/register/');
    await confirm.click();
    expect((await refused).status()).toBe(409);
    expect(await facts(page)).toEqual(before);

    await open(state);
    const current = office.getByRole('region', { name: 'Current exception' });
    await expect(current).toContainText('The recorded approval no longer applies to registration');
    const receiptPath = base + 'receipts/' + approval.command.operation_id + '/';
    const receipt = await office.request.get(receiptPath, { headers: { ...staff, Accept: 'application/json' } });
    expect(receipt.status()).toBe(200);
    expect(await receipt.json()).toMatchObject({ status: 'approved', approval: approval.command.approval });

    await page.reload();
    await button(page, 'Review & register').click();
    await expect(confirm).toBeDisabled();
    await decision(state, '2026-08-25T17:00:00Z', 'Fictional approval after expiry.');
    await register(page);
    expect(await facts(page)).toMatchObject({ balance_minor: 10000, student_credits: 1 });
});

test('prerequisite review clears the selected restriction, private draft and navigation after authority ends', async ({ page }) => {
    test.setTimeout(90000);
    const state = await setup(page);
    const { office } = state;
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice' });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const before = await facts(page);
    await open(state);
    const drawer = office.locator('#drawer-body');
    const privacy = drawer.getByRole('region', { name: 'Student directory privacy' });
    await expect(privacy).toContainText('FERPA directory restriction recorded');
    await draft(state, 'Fictional private exception for this pursuit.');
    await page.request.post('/fixture/prerequisite-exception-authority/');
    await button(office, 'History').click();
    await expect(drawer).toContainText('Private workflow details have been cleared');
    await expect(drawer).not.toContainText('FERPA directory restriction recorded');
    await expect(drawer).not.toContainText('Fictional Browser Student');
    await expect(drawer.locator('textarea, input')).toHaveCount(0);
    await expect(drawer.getByRole('button', { name: /Back to/ })).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
});

test('verified coursework fills the published prerequisite without a registrar exception', async ({ page }) => {
    test.setTimeout(90000);
    const ids = await start(page, '?prerequisite_exceptions=1&equivalent_credit=1');
    await page.goto('/portal/student/registration/');
    const review = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/registration/review/');
    await button(page.locator('.campus-course-card').filter({ hasText: ids.course_code }), 'Review & register').click();
    const response = await review;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    const result = await response.json();
    const prerequisite = result.students[0].prerequisites;
    expect(prerequisite).toMatchObject({ status: 'met', permission: null,
        groups: [{ matches: [{ required_position: 0, course_position: 1 }] }] });
    expect(JSON.stringify(prerequisite)).not.toMatch(/credit_id|source_id|registration_version/);
    const dialog = page.getByRole('dialog');
    await dialog.getByText('Required courses', { exact: true }).press('Enter');
    const actual = result.section.prerequisite_courses[1];
    await expect(dialog).toContainText(`MATH.BASE · Satisfied by ${actual.code} · ${actual.title}`);
    const confirmation = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/register/');
    await dialog.getByRole('button', { name: 'Confirm registration', exact: true }).press('Enter');
    await expect(dialog).toBeHidden();
    const saved = await (await confirmation).json();
    const history = await json(page, `/sis/students/${ids.student}/registration-history/`, { enrollment_id: saved.registrations[0].enrollment_id });
    expect(history.items[0].prerequisites.coursework_requirements).toEqual([{
        requirement: 1, required_count: 1, completed_count: 1, credit_origin: 'institutional', minimum_grade_points_milli: 0,
    }]);
    expect(JSON.stringify(history.items[0].prerequisites)).not.toMatch(/credit_id|source_id|registration_version/);
    expect(await facts(page)).toMatchObject({ balance_minor: 10000 });
});
