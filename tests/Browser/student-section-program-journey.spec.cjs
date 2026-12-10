const {test,expect}=require('@playwright/test');
const {start,facts,post}=require('./student-workflows-helpers.cjs');
const {recordAction}=require('./support/workspace-actions.cjs');
const staff={'X-Fictional-Staff':'1'};
const payload=request=>JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const button=(page,name)=>page.getByRole('button',{name,exact:true});
const campus=page=>page.getByLabel('Require program cohort to include the section campus',{exact:true});
const search=page=>page.getByRole('searchbox',{name:'Find a program',exact:true});
async function json(page,path,data,headers=staff,status=200) {
    const response=data===undefined?await page.request.get(path,{headers:{Accept:'application/json',...headers}}):await post(page,path,data,headers);
    expect(response.status(),path).toBe(status);expect(response.headers()['cache-control']).toContain('no-store');expect(response.headers()['phpdebugbar-id']).toBeUndefined();return response.json();
}
async function register(page) {
    await page.goto('/portal/student/registration/');await button(page,'Review & register').click();
    const requested=page.waitForRequest(r=>new URL(r.url()).pathname==='/portal/api/register/'),response=page.waitForResponse(r=>new URL(r.url()).pathname==='/portal/api/register/');
    await page.getByRole('dialog').getByRole('button',{name:'Confirm registration',exact:true}).click();const original=payload(await requested),accepted=await response;expect(accepted.status()).toBe(200);
    await expect(page.getByRole('dialog')).toBeHidden();return {original,receipt:await accepted.json()};
}
async function setup(page) {
    const ids=await start(page,'?program_eligibility=1'),registration=await register(page),before=await facts(page);
    const office=await page.context().newPage();await office.setExtraHTTPHeaders(staff);await office.goto('/admin/');
    return {ids,registration,before,office,base:`/sis/sections/${ids.section}/eligible-programs/`};
}
async function open(state) {
    const {office,ids}=state;await office.goto('/admin/workspace/sections/');await button(office,`${ids.course_code}-01`).click();await recordAction(office,'Eligible programs');
    await expect(campus(office)).toBeVisible();
}
async function save(state,programs,required=false) {
    const current=await json(state.office,state.base+'current/',{});return json(state.office,state.base+'save/',{program_ids:programs,require_program_campus:required,revision:current.revision});
}
async function amend(state, reason = 'Fictional eligibility for future registrations only.') {
    const {office,ids}=state,base=`/sis/sections/${ids.section}/publication/`,source=await json(office,base+'setup/',{});
    const review=await json(office,base+'review/',{instruction_starts_on:source.term.starts_on,instruction_ends_on:source.term.ends_on,reason,create_in_moodle:false});
    const published=await json(office,base+'commit/',{review_token:review.review_token});
    const plan=await json(office,base+'amendment-review/',{version_id:published.operation_id,reason});
    return json(office,base+'amend/',{review_token:plan.review_token});
}
async function drop(page) {
    await page.goto('/portal/student/registration/');await button(page,'Drop / withdraw').click();const response=page.waitForResponse(r=>new URL(r.url()).pathname==='/portal/api/drop/');
    await page.getByRole('dialog').getByRole('button',{name:'Confirm drop / withdrawal',exact:true}).click();expect((await response).status()).toBe(200);await expect(page.getByRole('dialog')).toBeHidden();
}
async function owner(page,state) {
    const record=await json(page,`/portal/api/students/${state.ids.student}/transcript/`,undefined,{});expect(record.items).toHaveLength(1);expect(record.items[0]).toMatchObject({attempted_milli:3000,completed_milli:0,grade_code:null});
}

test('eligibility unknown-save recovery preserves a later program policy and original billed attempt through genuine future amendment and re-registration',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,base,ids,before}=state;await open(state);
    await search(office).fill('Fictional other program');await button(office,'Find programs').click();await office.getByLabel('OTHER — Fictional other program',{exact:true}).check();await campus(office).check();let writes=0;
    await office.route('**/eligible-programs/save/',async route=>{writes++;const response=await route.fetch();expect(response.status()).toBe(200);await route.abort('failed');});
    await button(office,'Save eligible programs').click();await expect(office.locator('#drawer-body')).toContainText('The save result is unknown');await office.unroute('**/eligible-programs/save/');
    expect(await facts(page)).toEqual(before);await save(state,[ids.program],false);await owner(page,state);
    let reads=0;await office.route('**/eligible-programs/current/',async route=>{if(++reads===1)return route.fulfill({status:503,json:{error:'Fictional private interrupted eligibility source.'}});await route.continue();});
    await button(office,'Compare current eligibility settings').click();await button(office,'Retry eligibility source read').click();
    await expect(office.getByRole('region',{name:'Current saved eligibility settings'})).toContainText('BSCS');await expect(office.getByRole('region',{name:'Your unfinished eligibility draft'})).toContainText('OTHER');
    await button(office,'Replace eligibility draft with current settings').click();await expect(campus(office)).not.toBeChecked();await button(office,'Review offering publication').click();
    await expect(office.locator('#drawer-title')).toHaveText('Published section details');await button(office,'Back to section').click();await expect(search(office)).toHaveValue('');
    await expect(office.getByRole('region',{name:'Selected programs'})).toContainText('BSCS');expect(writes).toBe(1);expect(await facts(page)).toEqual(before);
    await amend(state);const amended=await facts(page);expect(amended.enrollment_id).toBe(before.enrollment_id);expect(amended.financial_digest).toBe(before.financial_digest);await owner(page,state);
    await drop(page);expect(await facts(page)).toMatchObject({enrollment_id:null,balance_minor:0});await register(page);const later=await facts(page);expect(later.enrollment_id).not.toBe(before.enrollment_id);expect(later.balance_minor).toBe(10000);
    expect(await json(page,'/portal/api/register/',state.registration.original,{})).toEqual(state.registration.receipt);expect(await facts(page)).toEqual(later);await owner(page,state);
    expect((await post(page,base+'current/',{})).status()).toBe(403);expect((await page.request.post(base+'save/',{headers:staff,form:{_workspace_json:'{}'}})).status()).toBe(403);
});

test('stale campus eligibility and actual catalog-duty loss preserve empty unchecked drafts while published campus restrictions gate new registration',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,base,ids,before}=state;await open(state);await campus(office).check();
    await save(state,[ids.eligibility_other],false);await button(office,'Save eligible programs').click();await expect(office.locator('#drawer-body')).toContainText('Compare current settings before saving again');
    await expect(campus(office)).toBeChecked();await button(office,'Compare current eligibility settings').click();await button(office,'Use current source and keep my eligibility draft').click();
    await expect(office.getByRole('region',{name:'Selected programs'})).toContainText('All programs');await button(office,'Save eligible programs').click();await expect(office.locator('#drawer-body')).toContainText('Program eligibility draft saved');
    expect(await facts(page)).toEqual(before);await amend(state);const amended=await facts(page);expect(amended.enrollment_id).toBe(before.enrollment_id);expect(amended.financial_digest).toBe(before.financial_digest);
    await owner(page,state);await drop(page);const dropped=await facts(page);expect(dropped).toMatchObject({enrollment_id:null,balance_minor:0});
    await page.goto('/portal/student/registration/');await button(page,'Review & register').click();await expect(page.getByRole('dialog').getByRole('button',{name:'Confirm registration',exact:true})).toBeDisabled();
    const review=await json(page,'/portal/api/registration/review/',{student_id:ids.student,section_id:ids.section,assignment_id:state.registration.original.assignment_id,credits_milli:null,basis:'standard'},{});
    expect(review.students[0].readiness.find(item=>item.code==='program_campus').status).toBe('blocked');expect(await facts(page)).toEqual(dropped);
    expect(await json(page,'/portal/api/register/',state.registration.original,{})).toEqual(state.registration.receipt);expect(await facts(page)).toEqual(dropped);
    await open(state);await campus(office).uncheck();await search(office).fill('  Fictional private program query  ');
    let release,arrive;const gate=new Promise(resolve=>{release=resolve;}),requested=new Promise(resolve=>{arrive=resolve;});let count=0;
    await office.route('**/eligible-programs/current/',async route=>{if(++count===1){const response=await route.fetch();expect(response.status()).toBe(200);arrive();await gate;return route.fulfill({response});}await route.continue();});
    await button(office,'Compare current eligibility settings').click();await requested;await button(office,'Return to eligibility draft').click();await expect(campus(office)).not.toBeChecked();await expect(search(office)).toHaveValue('  Fictional private program query  ');
    await page.request.post('/fixture/program-eligibility-authority/');await button(office,'Compare current eligibility settings').click();await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');release();
    await expect(office.locator('#drawer-body input')).toHaveCount(0);expect(await facts(page)).toEqual(dropped);await page.request.post('/fixture/program-eligibility-authority/?restore=1');await open(state);
    await expect(search(office)).toHaveValue('');await expect(campus(office)).toBeChecked();await campus(office).uncheck();await button(office,'Save eligible programs').click();await expect(office.locator('#drawer-body')).toContainText('Program eligibility draft saved');
    await amend(state);await register(page);const restored=await facts(page);expect(restored.balance_minor).toBe(10000);expect(restored.enrollment_id).not.toBe(before.enrollment_id);await owner(page,state);
});

test('a future instructional-date amendment preserves the earlier billed attempt and its published dates', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, before, registration } = state;
    const base = `/sis/sections/${ids.section}/publication/`;
    const source = await json(office, base + 'setup/', {});
    const prior = source.selected_offering;
    expect(before.accepted_offering_id).toBe(prior.version_id);
    const start = new Date(prior.definition.instruction_starts_on + 'T00:00:00Z');
    start.setUTCDate(start.getUTCDate() + 1);
    const nextDate = start.toISOString().slice(0, 10);
    const review = await json(office, base + 'review/', {
        instruction_starts_on: nextDate, instruction_ends_on: prior.definition.instruction_ends_on,
        reason: 'Fictional future instructional date.', create_in_moodle: false,
    });
    const published = await json(office, base + 'commit/', { review_token: review.review_token });
    expect((await json(office, base + 'setup/', {})).selected_offering.version_id).toBe(prior.version_id);

    await open(state);
    await button(office, 'Review offering publication').click();
    const version = office.locator('details').filter({ has: office.getByText(
        `Version ${published.last_version} · ${prior.definition.code} · ${nextDate}`, { exact: true },
    ) });
    await version.locator('summary').click();
    await version.getByRole('button', { name: 'Use this version for future registrations', exact: true }).click();
    await office.getByLabel('Reason for future offering amendment').fill('Fictional future cohorts only.');
    await button(office, 'Review future offering amendment').click();
    await expect(office.getByRole('region', { name: 'Previously selected offering' }))
        .toContainText(prior.definition.instruction_starts_on);
    await expect(office.getByRole('region', { name: 'Offering for future registrations' })).toContainText(nextDate);
    await expect(office.locator('#drawer-body')).toContainText('1 currently enrolled');
    await button(office, 'Confirm future offering amendment').press('Enter');
    await expect(office.locator('#drawer-title')).toHaveText('Published section details');

    const amended = await facts(page);
    expect(amended.enrollment_id).toBe(before.enrollment_id);
    expect(amended.credit_id).toBe(before.credit_id);
    expect(amended.accepted_offering_id).toBe(prior.version_id);
    expect(amended.financial_digest).toBe(before.financial_digest);
    await owner(page, state);
    const history = await json(office, base + 'selection-page/', {});
    expect(history.items.map(item => [item.selected.version_id, item.selected.definition.instruction_starts_on]))
        .toEqual([[prior.version_id, prior.definition.instruction_starts_on], [published.operation_id, nextDate]]);

    await drop(page);
    expect(await facts(page)).toMatchObject({ enrollment_id: null, balance_minor: 0 });
    await register(page);
    const later = await facts(page);
    expect(later.enrollment_id).not.toBe(before.enrollment_id);
    expect(later.balance_minor).toBe(10000);
    expect(later.accepted_offering_id).toBe(published.operation_id);
    expect(await json(page, '/portal/api/register/', registration.original, {})).toEqual(registration.receipt);
    expect(await facts(page)).toEqual(later);
});

test('offering amendments switch registration authority without rewriting earlier attempts or charges', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page);
    const { office, ids, before, registration } = state;
    const publicationPath = `/sis/sections/${ids.section}/publication/`;
    const editorPath = `/sis/ui/catalog/sections/${ids.section}/`;
    const original = (await json(office, publicationPath + 'setup/', {})).selected_offering;
    expect(original.definition.web_registration).toBe(true);
    expect(before.accepted_offering_id).toBe(original.version_id);

    const draft = await json(office, editorPath);
    await json(office, editorPath, { ...draft, web_registration: false });
    const saved = (await json(office, publicationPath + 'setup/', {})).selected_offering;
    expect(saved.version_id).toBe(original.version_id);
    expect(saved.definition.web_registration).toBe(true);
    expect(await facts(page)).toEqual(before);

    await amend(state, 'Fictional future staff-only registration.');
    const selected = (await json(office, publicationPath + 'setup/', {})).selected_offering;
    expect(selected.version_id).not.toBe(original.version_id);
    expect(selected.definition.web_registration).toBe(false);
    const amended = await facts(page);
    expect(amended.enrollment_id).toBe(before.enrollment_id);
    expect(amended.credit_id).toBe(before.credit_id);
    expect(amended.accepted_offering_id).toBe(original.version_id);
    expect(amended.financial_digest).toBe(before.financial_digest);
    await owner(page, state);

    await drop(page);
    const removed = await facts(page);
    expect(removed).toMatchObject({ enrollment_id: null, credit_id: null, balance_minor: 0 });
    await expect(page.getByText('Contact the registrar to register for this section.', { exact: true })).toBeVisible();
    await expect(button(page, 'Review & register')).toHaveCount(0);
    const blocked = await json(page, '/portal/api/registration/review/', {
        student_id: ids.student, section_id: ids.section,
        assignment_id: registration.original.assignment_id, credits_milli: null, basis: 'standard',
    }, {});
    expect(blocked.students[0].readiness).toEqual(expect.arrayContaining([expect.objectContaining({ status: 'blocked' })]));
    expect(await facts(page)).toEqual(removed);

    await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Browser Student');
    await office.locator('#directory-search').press('Enter');
    await button(office, 'Fictional Browser Student').click();
    await recordAction(office, 'Registration history');
    await office.getByLabel('Enrollment reference', { exact: true }).fill(before.enrollment_id);
    await button(office, 'Find enrollment in history').click();
    await button(office, 'Start a new registration for this section').press('Enter');
    await button(office, 'Review registration').click();
    await expect(button(office, 'Confirm registration')).toBeEnabled();
    expect(await facts(page)).toEqual(removed);

    const confirmed = office.waitForResponse(response => new URL(response.url()).pathname === '/sis/registrations/');
    await button(office, 'Confirm registration').press('Enter');
    expect((await confirmed).status()).toBe(201);
    const later = await facts(page);
    expect(later.enrollment_id).not.toBe(before.enrollment_id);
    expect(later.credit_id).not.toBe(before.credit_id);
    expect(later.accepted_offering_id).toBe(selected.version_id);
    expect(later.balance_minor).toBe(10000);
    expect(await json(page, '/portal/api/register/', registration.original, {})).toEqual(registration.receipt);
    expect(await facts(page)).toEqual(later);
    await owner(page, state);

    const staffOnlyDraft = await json(office, editorPath);
    await json(office, editorPath, { ...staffOnlyDraft, web_registration: true });
    await amend(state, 'Fictional restoration of student self-registration.');
    const reopened = (await json(office, publicationPath + 'setup/', {})).selected_offering;
    expect(reopened.version_id).not.toBe(selected.version_id);
    expect(reopened.definition.web_registration).toBe(true);
    expect(await facts(page)).toMatchObject({
        enrollment_id: later.enrollment_id, credit_id: later.credit_id,
        accepted_offering_id: selected.version_id, financial_digest: later.financial_digest,
    });
    const history = await json(office, publicationPath + 'selection-page/', {});
    expect(history.items.map(({ selected: item }) => [item.version_id, item.definition.web_registration])).toEqual([
        [original.version_id, true], [selected.version_id, false], [reopened.version_id, true],
    ]);

    await drop(page);
    expect(await facts(page)).toMatchObject({ enrollment_id: null, credit_id: null, balance_minor: 0 });
    await register(page);
    const latest = await facts(page);
    expect([before.enrollment_id, later.enrollment_id]).not.toContain(latest.enrollment_id);
    expect(latest).toMatchObject({ accepted_offering_id: reopened.version_id, balance_minor: 10000 });
    expect(await json(page, '/portal/api/register/', registration.original, {})).toEqual(registration.receipt);
    expect(await facts(page)).toEqual(latest);
    await owner(page, state);
});
