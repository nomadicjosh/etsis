const {test,expect}=require('@playwright/test');
const {start,facts,post}=require('./student-workflows-helpers.cjs');
const {recordAction}=require('./support/workspace-actions.cjs');
const staff={'X-Fictional-Staff':'1'},advisorHeaders={'X-Fictional-Advisor':'1'};
const b=(page,name)=>page.getByRole('button',{name,exact:true}),reason=page=>page.getByLabel('Reason for this decision',{exact:true});
const payload=request=>JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
async function json(page,path,data,headers=staff,status=200){const response=data===undefined?await page.request.get(path,{headers:{Accept:'application/json',...headers}}):await post(page,path,data,headers);expect(response.status(),path).toBe(status);expect(response.headers()['cache-control']).toContain('no-store');expect(response.headers()['phpdebugbar-id']).toBeUndefined();return response.json();}
const path=(ids,portal=false)=>`${portal?'/portal/api':'/sis'}/students/${ids.student}/graduate-courses/${ids.section}/`;
async function register(page,ids,section=ids.section){const intent={student_id:ids.student,assignment_id:ids.pursuit,section_id:section,basis:'standard'},review=await json(page,'/portal/api/registration/review/',intent,{});const command={...intent,operation_id:review.operation_id,revision:review.revision,review_token:review.review_token};return{command,receipt:await json(page,'/portal/api/register/',command,{})};}
async function blocked(page,ids,code){const before=await facts(page),intent={student_id:ids.student,assignment_id:ids.pursuit,section_id:ids.section,basis:'standard'},review=await json(page,'/portal/api/registration/review/',intent,{});expect(review.students[0].readiness.find(row=>row.code==='graduate_academic').status).toBe('met');expect(review.students[0].readiness.find(row=>row.code===code).status).toBe('blocked');await json(page,'/portal/api/register/',{...intent,operation_id:review.operation_id,revision:review.revision,review_token:review.review_token},{},422);expect(await facts(page)).toEqual(before);}
async function decide(page,ids,key,advisor=false){const base=path(ids,advisor),headers=advisor?advisorHeaders:staff,current=await json(page,base+'current/',{pursuit_id:ids.pursuit},headers),review=await json(page,base+'review/',{pursuit_id:ids.pursuit,action:key,version:current.version,reason:'Fictional separate approval decision.'},headers);return json(page,base+'confirm/',{...review,pursuit_id:ids.pursuit},headers);}
async function officeOpen(state){const {office,ids}=state;await office.goto('/admin/workspace/students/');await office.getByRole('searchbox',{name:'Search this workspace',exact:true}).fill('Fictional');await b(office,'Search').click();await b(office,'Fictional Browser Student').click();await recordAction(office,'Review graduate-course approvals');await office.getByRole('button',{name:new RegExp(`^${ids.course_code} ·`)}).click();await expect(reason(office)).toBeVisible();}
async function advisorOpen(state){const {advisor,ids}=state;await advisor.goto('/portal/student/advising/');await b(advisor,'Program and degree progress').click();await b(advisor,'Review graduate-course approvals').click();await advisor.getByRole('button',{name:new RegExp(`^${ids.course_code} ·`)}).click();await expect(reason(advisor)).toBeVisible();}
async function review(page,key){await page.getByLabel('Review decision',{exact:true}).selectOption(key);await reason(page).fill('Fictional private approval browser reason.');await b(page,'Review decision').click();await expect(b(page,'Confirm decision')).toBeVisible();}
async function setup(page, selectable = false){
    const errors=[];page.on('pageerror',error=>errors.push(error.message));const ids=await start(page,'?graduate_approvals=1'+(selectable?'&selectable=1':''));await page.goto('/portal/student/registration/');const office=await page.context().newPage();office.on('pageerror',error=>errors.push(error.message));await office.setExtraHTTPHeaders(staff);await office.goto('/admin/');
    const source=await register(page,ids,ids.graduate_source_section),gradeBase=`/sis/sections/${ids.graduate_source_section}`,choices=await json(office,`${gradeBase}/students/${ids.student}/grade-choices/`,{ enrollment_id: source.receipt.registrations[0].enrollment_id }),graded=await json(office,gradeBase+'/final-grades/review/',{student_id:ids.student,enrollment_id:source.receipt.registrations[0].enrollment_id,grade_id:choices.items.find(row=>row.code==='A').id,version:0,reason:'Fictional actual undergraduate foundation grade.'});await json(office,gradeBase+'/final-grades/commit/',{student_id:ids.student,review_token:graded.review_token});
    const assignmentBase=`/sis/students/${ids.student}/programs/${ids.pursuit}/advisors/`,current=await json(office,assignmentBase),assignment=await json(office,assignmentBase+'review/',{rows:[{id:ids.advisor_person,advisor_person_id:ids.advisor_person,role:'primary',starts_on:'2026-01-01',ends_on:null}],revision:current.revision,reason:'Fictional actual advisor assignment.'});await json(office,assignmentBase+'commit/',assignment);
    const degreeBase=`/sis/students/${ids.student}/programs/${ids.pursuit}/degree-requirements/`,degree=await json(office,degreeBase+'review/',{template_id:ids.degree,requirements_version_id:ids.requirements_version,pursuit_started_on:'2026-01-31',reason:'Fictional actual retained calculation baseline.'});await json(office,degreeBase+'assign/',{review_token:degree.review_token});
    const policyBase='/sis/graduate-registration-policy/',policy=await json(office,policyBase),plan=await json(office,policyBase+'review/',{rules:{...policy.rules,enabled:true,undergraduate_level_id:ids.undergraduate_level,graduate_level_id:ids.graduate_level,minimum_gpa_milli:2000,minimum_graduate_grade_milli:3000},version:policy.version,reason:'Fictional graduate approval policy.'});await json(office,policyBase+'publish/',plan);
    const advisor=await page.context().newPage();advisor.on('pageerror',error=>errors.push(error.message));await advisor.setExtraHTTPHeaders(advisorHeaders);await advisor.goto('/portal/student/advising/');return{page,office,advisor,ids,errors,before:await facts(page)};
}
async function lost(page){const calls=[];await page.route('**/graduate-courses/*/confirm/',async route=>{calls.push(payload(route.request()));const response=await route.fetch();expect(response.status()).toBe(200);if(calls.length===1)return route.abort('failed');await route.fulfill({response});});await b(page,'Confirm decision').click();await expect(b(page,'Retry original request')).toBeVisible();return calls;}
async function confirm(page,key){await b(page,'Refresh eligibility').click();await review(page,key);await b(page,'Confirm decision').click();await expect(page.getByRole('region',{name:'Current graduate-course eligibility',exact:true})).toBeVisible();await expect(page.getByText('Graduate-course decision recorded.',{exact:false})).toBeVisible();}

test('advisor and registrar uncertain decisions preserve later revocations, then fresh approvals admit a billed student whose original receipt survives later revocation',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,advisor,ids,before}=state;expect(before).toMatchObject({persons:3,students:1,student_credits:1,enrollment_id:null});await blocked(page,ids,'graduate_advisor');await advisorOpen(state);await review(advisor,'advisor_approve');const advisorCalls=await lost(advisor);await decide(advisor,ids,'advisor_revoke',true);await b(advisor,'Retry original request').click();await expect(advisor.getByText('Later decisions exist for this pursuit. The acknowledgement remains the original result.',{exact:true})).toBeVisible();expect(advisorCalls[1]).toEqual(advisorCalls[0]);await advisor.unroute('**/graduate-courses/*/confirm/');await confirm(advisor,'advisor_approve');await blocked(page,ids,'graduate_registrar');
    await officeOpen(state);await review(office,'registrar_override');const registrarCalls=await lost(office);await decide(office,ids,'registrar_revoke');await b(office,'Retry original request').click();await expect(office.getByText('Later decisions exist for this pursuit. The acknowledgement remains the original result.',{exact:true})).toBeVisible();expect(registrarCalls[1]).toEqual(registrarCalls[0]);await office.unroute('**/graduate-courses/*/confirm/');await confirm(office,'registrar_override');
    await page.goto('/portal/student/registration/');await page.locator('.campus-course-card').filter({hasText:ids.course_code}).getByRole('button',{name:'Review & register',exact:true}).click();const request=page.waitForRequest(r=>new URL(r.url()).pathname==='/portal/api/register/'),response=page.waitForResponse(r=>new URL(r.url()).pathname==='/portal/api/register/');await page.getByRole('dialog').getByRole('button',{name:'Confirm registration',exact:true}).click();const command=payload(await request),accepted=await response;expect(accepted.status()).toBe(200);const receipt=await accepted.json();await expect(page.getByRole('dialog')).toBeHidden();const registered=await facts(page);expect(registered).toMatchObject({students:1,student_credits:2,balance_minor:10000});
    await confirm(office,'registrar_revoke');await confirm(advisor,'advisor_revoke');const later=await facts(page);expect(later.enrollment_id).toBe(registered.enrollment_id);expect(later.credit_id).toBe(registered.credit_id);expect(later.financial_digest).toBe(registered.financial_digest);expect(await json(page,'/portal/api/register/',command,{})).toEqual(receipt);expect(await facts(page)).toEqual(later);
    const current=await json(page,path(ids,true)+'current/',{pursuit_id:ids.pursuit},{});expect(current).toMatchObject({advisor_recorded:false,registrar_recorded:false,can_advisor:false,can_registrar:false});expect((await post(page,path(ids,true)+'review/',{pursuit_id:ids.pursuit,action:'advisor_approve',version:current.version,reason:'Fictional owner refusal.'})).status()).toBe(403);expect((await office.request.post(path(ids)+'confirm/',{form:{_workspace_json:'{}'}})).status()).toBe(403);expect(state.errors).toEqual([]);
});

test('stale registrar review and history return retain intent while a real duty loss refuses confirmation without changing student facts',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,advisor,ids}=state;await decide(advisor,ids,'advisor_approve',true);await officeOpen(state);await reason(office).fill('Fictional retained registrar draft.');await decide(advisor,ids,'advisor_approve',true);await b(office,'Review decision').click();await expect(office.locator('#drawer-body')).toContainText('fresh review');await b(office,'Back to record').click();await expect(reason(office)).toHaveValue('Fictional retained registrar draft.');await b(office,'Check pursuit approval history').click();await b(office,'Run history check').click();await expect(office.getByRole('heading',{name:'Verified within this check',exact:true,level:3})).toBeVisible();await b(office,'Back to record').click();await expect(reason(office)).toHaveValue('Fictional retained registrar draft.');let release,arrive;const gate=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});let reads=0;await office.route('**/graduate-courses/*/current/',async route=>{if(++reads===1){const response=await route.fetch();expect(response.status()).toBe(200);arrive();await gate;return route.fulfill({response});}await route.continue();});await b(office,'Refresh eligibility').click();await requested;await b(office,'Return to approval draft').click();await b(office,'Review decision').click();const before=await facts(page);expect((await page.request.post('/fixture/graduate-approval-authority/')).status()).toBe(200);await b(office,'Confirm decision').click();await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');release();await expect(office.locator('#drawer-body')).not.toContainText('Fictional retained registrar draft.');await expect(office.locator('#drawer-body textarea')).toHaveCount(0);expect(await facts(page)).toEqual(before);await page.request.post('/fixture/graduate-approval-authority/?restore=1');await officeOpen(state);await expect(reason(office)).toHaveValue('');expect(await facts(page)).toEqual(before);expect(state.errors).toEqual([]);
});

test('assigned advisor and registrar recover their own graduate approvals after revocation and drawer closure', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { ids, advisor, office } = state;
    for (const isAdvisor of [true, false]) {
        const actor = isAdvisor ? advisor : office;
        const action = isAdvisor ? 'advisor_approve' : 'registrar_override';
        const headers = isAdvisor ? advisorHeaders : staff;
        const open = isAdvisor ? advisorOpen : officeOpen;
        const url = path(ids, isAdvisor) + 'receipt/';
        await open(state);
        await review(actor, action);
        const operation = await actor.locator('code:visible').last().textContent();
        const data = { operation_id: operation, pursuit_id: ids.pursuit };
        expect(await json(actor, url, data, headers)).toEqual({ receipt: null });
        const calls = await lost(actor);
        const revoked = await decide(actor, ids, isAdvisor ? 'advisor_revoke' : 'registrar_revoke', isAdvisor);
        const after = await facts(page);
        await actor.route('**' + url, route => route.abort('failed'), { times: 1 });
        const check = b(actor, 'Check saved graduate decision');
        await check.press('Enter');
        await expect(actor.getByText(/graduate decision could not be confirmed/)).toBeFocused();
        await check.press('Enter');
        await expect(actor.getByText(/Later decisions exist for this pursuit/)).toBeVisible();
        expect(calls).toHaveLength(1);
        await actor.unroute('**/graduate-courses/*/confirm/');
        const { receipt } = await json(actor, url, data, headers);
        expect(receipt).toMatchObject({ ...data, student_id: ids.student, section_id: ids.section, action,
            version: revoked.version - 1, effective_at: calls[0].effective_at });
        for (const key of ['reason', 'actor_id', 'scope', 'review_token', 'intent']) expect(receipt).not.toHaveProperty(key);
        await json(page, path(ids, true) + 'receipt/', data, {}, 403);
        await json(actor, url, data, { ...headers, 'X-CSRF-Token': '' }, 403);
        expect(await json(actor, url, data, isAdvisor ? staff : advisorHeaders)).toEqual({ receipt: null });
        await open(state);
        await actor.locator('summary:visible').filter({ hasText: 'Find graduate decision receipt' }).click();
        const input = actor.getByLabel('Graduate decision reference');
        await input.fill(operation.toLowerCase());
        await input.press('Enter');
        await expect(actor.getByRole('heading', { name: 'Original graduate decision' })).toBeFocused();
        await expect(actor.getByText(operation, { exact: false })).toBeVisible();
        await actor.route('**' + path(ids, isAdvisor) + 'current/', route => route.fulfill({ status: 503, json: {} }), { times: 1 });
        const compare = b(actor, 'Compare current graduate approvals');
        await compare.press('Enter');
        await expect(actor.getByText('Current approvals could not be read. Check the same pursuit again.')).toBeVisible();
        await expect(actor.getByRole('heading', { name: 'Original graduate decision' })).toBeVisible();
        await compare.press('Enter');
        await expect(actor.getByRole('heading', { name: 'Current graduate approvals', exact: true })).toBeFocused();
        await expect(actor.getByText(isAdvisor ? 'No advisor approval is on file.' : 'No registrar approval is on file.', { exact: true })).toBeVisible();
        await b(actor, 'Refresh eligibility').click();
        await expect(reason(actor)).toBeVisible();
        expect(await facts(page)).toEqual(after);
        if (isAdvisor) await decide(actor, ids, 'advisor_approve', true);
        else {
            await page.request.post('/fixture/graduate-approval-authority/');
            await json(actor, url, data, headers, 403);
            await page.request.post('/fixture/graduate-approval-authority/?restore=1');
        }
    }
    await blocked(page, ids, 'graduate_registrar');
    expect(state.errors).toEqual([]);
});

test('returning from graduate approvals rechecks the same pursuit and selected credits before billing', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, office, advisor, errors } = await setup(page, true);
    await page.goto('/portal/student/registration/');
    const card = page.locator('.campus-course-card').filter({ hasText: ids.course_code });
    await b(card, 'Review & register').press('Enter');
    const dialog = page.getByRole('dialog');
    const credits = dialog.getByRole('spinbutton');
    const open = b(dialog, 'Review graduate-course approvals');
    await expect(open).toBeVisible();
    await credits.fill('4.5');
    await expect(open).toHaveCount(0);
    await b(dialog, 'Refresh review').press('Enter');
    await open.press('Enter');
    await expect(dialog.getByRole('region', { name: 'Current graduate-course eligibility' })).toBeVisible();
    await expect(dialog.getByLabel('Review decision')).toHaveCount(0);
    await decide(advisor, ids, 'advisor_approve', true);
    await decide(office, ids, 'registrar_override');
    const next = page.waitForRequest(r => new URL(r.url()).pathname === '/portal/api/registration/review/');
    await b(dialog, 'Back to registration review').press('Enter');
    const selection = { student_id: ids.student, assignment_id: ids.pursuit, section_id: ids.section,
        basis: 'standard', credits_milli: 4500 };
    expect(payload(await next)).toMatchObject(selection);
    await expect(credits).toHaveValue('4.5');
    expect(await facts(page)).toMatchObject({ enrollment_id: null });
    const write = page.waitForRequest(r => new URL(r.url()).pathname === '/portal/api/register/');
    await b(dialog, 'Confirm registration').press('Enter');
    expect(payload(await write)).toMatchObject(selection);
    await expect(dialog).toBeHidden();
    expect(await facts(page)).toMatchObject({ enrollment_id: expect.any(String), balance_minor: 10000 });
    expect(errors).toEqual([]);
});

test('schedule approval return retains both credit choices and rechecks the graduate section', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, office, advisor, errors } = await setup(page, true);
    await page.goto('/portal/student/registration/');
    const graduate = ids.course_code + '-01';
    for (const code of [graduate, ids.replacement_section_code]) {
        await b(page.locator('.campus-course-card').filter({ hasText: code }), 'Add to schedule').click();
    }
    await b(page, 'Review schedule').press('Enter');
    const dialog = page.getByRole('dialog');
    const confirm = b(dialog, 'Confirm schedule');
    await expect(confirm).toBeDisabled();
    const choice = code => dialog.getByRole('spinbutton', { name: code, exact: true });
    await choice(graduate).fill('4.5');
    await choice(ids.replacement_section_code).fill('2.5');
    const approvals = dialog.getByRole('button', { name: /^Review graduate-course approvals for / });
    await expect(approvals).toHaveCount(1);
    await expect(approvals).toHaveAccessibleName('Review graduate-course approvals for ' + graduate);
    await approvals.press('Enter');
    await expect(dialog.getByRole('region', { name: 'Current graduate-course eligibility' })).toBeVisible();
    await decide(advisor, ids, 'advisor_approve', true);
    await decide(office, ids, 'registrar_override');
    const plan = action => page.waitForRequest(r => new URL(r.url()).pathname ===
        `/portal/api/registration-plan/${action}/`);
    const returned = plan('review');
    await b(dialog, 'Back to schedule review').press('Enter');
    const expected = { student_id: ids.student, assignment_id: ids.pursuit,
        credit_choices: { [ids.section]: 4500, [ids.replacement_section]: 2500 } };
    expect(payload(await returned)).toMatchObject(expected);
    await expect(confirm).toBeEnabled();
    await expect(dialog.locator('h3').first()).toBeFocused();
    await expect(choice(graduate)).toHaveValue('4.5');
    await expect(choice(ids.replacement_section_code)).toHaveValue('2.5');
    expect(await facts(page)).toMatchObject({ enrollment_id: null });
    const commit = plan('commit');
    await confirm.press('Enter');
    expect(payload(await commit)).toMatchObject(expected);
    await expect(dialog).toBeHidden();
    expect(await facts(page)).toMatchObject({ enrollment_id: expect.any(String), balance_minor: 10000 });
    expect(errors).toEqual([]);
});

for (const schedule of [false, true]) test(`registrar returns to the same ${schedule ? 'schedule' : 'registration'} after a graduate override`, async ({ page }) => {
    test.setTimeout(90000);
    const { ids, office, advisor, errors } = await setup(page, true);
    await decide(advisor, ids, 'advisor_approve', true);
    await office.goto('/admin/workspace/students/');
    await office.getByRole('searchbox', { name: 'Search this workspace', exact: true }).fill('Fictional');
    await b(office, 'Search').click();
    await b(office, 'Fictional Browser Student').click();
    await recordAction(office, schedule ? 'Plan registration' : 'Register for a section');
    const drawer = office.locator('#drawer-body');
    const select = drawer.getByRole('combobox', { name: schedule ? 'Add a course section' : 'Course section', exact: true });
    await select.selectOption(ids.section);
    if (schedule) {
        await b(drawer, 'Add section').click();
        await select.selectOption(ids.replacement_section);
        await b(drawer, 'Add section').click();
    }
    await b(drawer, schedule ? 'Review schedule' : 'Review registration').click();
    const graduate = ids.course_code + '-01';
    const credits = drawer.getByRole('spinbutton', { name: graduate, exact: true });
    await credits.fill('4.5');
    await b(drawer, 'Review graduate-course approvals' + (schedule ? ' for ' + graduate : '')).click();
    await review(office, 'registrar_override');
    await b(drawer, 'Confirm decision').click();
    await expect(drawer).toContainText('Graduate-course decision recorded.');
    const base = schedule ? '/sis/registration-plans/' : '/sis/registrations/';
    const read = office.waitForRequest(r => new URL(r.url()).pathname === base + 'review/');
    await b(drawer, schedule ? 'Back to schedule review' : 'Back to registration review').press('Enter');
    const choices = schedule ? { [ids.section]: 4500, [ids.replacement_section]: 3000 } : { [ids.student]: 4500 };
    expect(payload(await read).credit_choices).toEqual(choices);
    await expect(credits).toHaveValue('4.5');
    expect(await facts(page)).toMatchObject({ enrollment_id: null });
    const write = office.waitForRequest(r => new URL(r.url()).pathname === base + (schedule ? 'commit/' : ''));
    await b(drawer, schedule ? 'Confirm schedule' : 'Confirm registration').press('Enter');
    expect(payload(await write).credit_choices).toEqual(choices);
    await expect.poll(async () => (await facts(page)).balance_minor).toBe(10000);
    expect(errors).toEqual([]);
});
