const {test,expect}=require('@playwright/test');
const {start,facts,post,register}=require('./student-workflows-helpers.cjs');
const {recordAction}=require('./support/workspace-actions.cjs');
const staff={'X-Fictional-Staff':'1'},button=(page,name)=>page.getByRole('button',{name,exact:true});
const current=page=>page.getByRole('region',{name:'Current check result',exact:true}),history=page=>page.getByRole('region',{name:'Previous history checks',exact:true});
async function json(page,path,data,headers=staff){const response=await post(page,path,data,headers);expect(response.status(),path).toBe(200);expect(response.headers()['cache-control']).toContain('no-store');expect(response.headers()['phpdebugbar-id']).toBeUndefined();return response.json();}
async function setup(page){const ids=await start(page,'?history_checks=1');await register(page);const before=await facts(page),office=await page.context().newPage();await office.setExtraHTTPHeaders(staff);await office.goto('/admin/workspace/students/');return{ids,office,before};}
async function open(state,kind='student'){const {office}=state;await office.goto(`/admin/workspace/${kind==='account'?'accounts':'students'}/`);await office.locator('#directory-search').fill('Browser Student');await office.locator('#directory-search').press('Enter');await button(office,'Fictional Browser Student').click();if(kind==='account')await button(office,'Check account history').click();else await recordAction(office,'Check academic history');await expect(button(office,'Run history check')).toBeEnabled();}
async function drop(page){await page.goto('/portal/student/registration/');await button(page,'Drop / withdraw').click();await page.getByRole('dialog').getByRole('button',{name:'Confirm drop / withdrawal',exact:true}).click();await expect(page.getByRole('dialog')).toBeHidden();}

test('unknown academic support observation recovers current receipts after genuine early drop without claiming an original result or changing student facts',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,ids,before}=state,base=`/sis/history-checks/student/${ids.student}/`;await open(state);let count=0,accepted=null;
    await office.route('**/history-checks/student/**/run/',async route=>{count++;const response=await route.fetch();expect(response.status()).toBe(200);accepted=await response.json();await route.abort('failed');});await button(office,'Run history check').click();await expect(office.locator('#drawer-body')).toContainText('The check result is unknown');expect(await facts(page)).toEqual(before);const later=await json(office,base+'run/',{});await drop(page);const removed=await facts(page);expect(removed).toMatchObject({enrollment_id:null,balance_minor:0});
    await button(office,'Refresh previous checks').click();await expect(history(office)).toContainText(accepted.receipt.reference);await expect(history(office)).toContainText(later.receipt.reference);await expect(current(office)).toBeEmpty();await expect(office.locator('#drawer-body')).toContainText('They do not identify which interrupted request was accepted');expect(count).toBe(1);expect(await facts(page)).toEqual(removed);await office.unroute('**/history-checks/student/**/run/');await button(office,'Run a new history check').click();await expect(current(office)).toContainText('Current academic records checked: 0');expect(await facts(page)).toEqual(removed);const rows=await json(office,base+'history/',{});expect(rows.items).toHaveLength(3);expect(rows.items.some(row=>row.reference===accepted.receipt.reference)).toBe(true);
    await register(page);const registered=await facts(page);expect(registered.enrollment_id).not.toBe(before.enrollment_id);expect(registered.balance_minor).toBe(10000);await button(office,'Refresh previous checks').click();await expect(current(office)).toContainText('Current academic records checked: 0');expect(await facts(page)).toEqual(registered);await button(office,'Back to record').click();await expect(current(office)).toHaveCount(0);await expect(button(office,'More student actions')).toBeVisible();
    expect((await post(page,base+'history/',{})).status()).toBe(403);expect((await office.request.post(base+'run/',{form:{_workspace_json:'{}'}})).status()).toBe(403);
});

test('acknowledged account check retries only its receipt read and genuine audit-duty loss retires an accepted private history page',async({page})=>{
    test.setTimeout(180000);const state=await setup(page),{office,before}=state,base=`/sis/history-checks/account/${before.account_id}/`;await open(state,'account');let count=0,fail=false;
    await office.route('**/history-checks/account/**',async route=>{if(route.request().url().endsWith('/run/')){count++;const response=await route.fetch();expect(response.status()).toBe(200);fail=true;return route.fulfill({response});}if(fail){fail=false;return route.fulfill({status:503,json:{error:'Fictional private account verification upstream response.'}});}await route.continue();});await button(office,'Run history check').click();await expect(current(office)).toContainText('Support reference:');await expect(office.locator('#drawer-body')).toContainText('The check was acknowledged');await button(office,'Retry previous checks read').click();await expect(history(office)).toContainText('Support reference:');expect(count).toBe(1);expect(await facts(page)).toEqual(before);await office.unroute('**/history-checks/account/**');
    await drop(page);const removed=await facts(page);expect(removed.balance_minor).toBe(0);await button(office,'Run history check').click();await expect(current(office)).toContainText('Verified within this check');expect(await facts(page)).toEqual(removed);
    let release,arrive;const gate=new Promise(r=>{release=r;}),requested=new Promise(r=>{arrive=r;});let reads=0;await office.route('**/history-checks/account/**/history/',async route=>{if(++reads===1){const response=await route.fetch();expect(response.status()).toBe(200);arrive();await gate;return route.fulfill({response});}await route.continue();});await button(office,'Refresh previous checks').click();await requested;await page.request.post('/fixture/history-check-authority/?duty=audit');await button(office,'Refresh previous checks').click();await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');release();await expect(current(office)).toHaveCount(0);await expect(history(office)).toHaveCount(0);expect(await facts(page)).toEqual(removed);await button(office,'Back to record').click();await expect(current(office)).toHaveCount(0);
    await page.request.post('/fixture/history-check-authority/?duty=audit&restore=1');await open(state,'account');await expect(current(office)).toBeEmpty();expect((await json(office,base+'history/',{})).items).toHaveLength(2);expect(await facts(page)).toEqual(removed);
});

test('a directory restriction follows account and student history checks until access changes', async ({ page }) => {
    test.setTimeout(150000);
    const { office, ids } = await setup(page);
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const before = await facts(page);
    const reads = [];
    office.on('request', request => {
        const path = new URL(request.url()).pathname;
        if (path.endsWith('/directory-privacy/')) reads.push(path);
    });
    await office.goto('/admin/workspace/accounts/');
    const results = office.locator('#directory-results');
    const check = results.getByRole('button', { name: /^Check directory privacy for Fictional Browser Student/ });
    await expect(check).toBeVisible();
    expect(reads).toEqual([]);
    const restricted = root => expect(root.getByRole('region', { name: 'Student directory privacy' }))
        .toContainText('FERPA directory restriction recorded');
    await check.press('Enter');
    await restricted(results);
    await button(office, 'Fictional Browser Student').press('Enter');
    const drawer = office.locator('#drawer-body');
    await restricted(drawer);
    await expect(results.getByRole('region', { name: 'Student directory privacy' })).toHaveCount(0);
    await button(office, 'Check account history').press('Enter');
    await restricted(drawer);
    await expect(button(office, 'Run history check')).toBeEnabled();
    await button(office, 'Run history check').press('Enter');
    await expect(current(office)).toContainText('Verified within this check');
    await restricted(drawer);
    expect(reads).toEqual(Array(3).fill('/sis/students/' + ids.student + '/directory-privacy/'));
    await open({ office });
    await restricted(drawer);
    await button(office, 'Run history check').press('Enter');
    await expect(current(office)).toContainText('Verified within this check');
    await restricted(drawer);
    expect(reads.slice(3)).toEqual(Array(2).fill('/sis/students/' + ids.student + '/directory-privacy/'));
    expect((await page.request.post('/fixture/history-check-authority/?duty=audit')).ok()).toBe(true);
    await button(office, 'Refresh previous checks').press('Enter');
    await expect(drawer).toContainText('Private workflow details have been cleared');
    await expect(drawer).not.toContainText('FERPA directory restriction recorded');
    await expect(drawer).not.toContainText('Fictional Browser Student');
    await expect(current(office)).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
});
