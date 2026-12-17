const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture,select,id,section,approval,path}=require('./support/prerequisite-permission-fixture.cjs');
const button=(page,name)=>page.getByRole('button',{name,exact:true}),body=page=>page.locator('#drawer-body');
const field=(page,name)=>page.getByLabel(name,{exact:true});
const commits=f=>f.calls.filter(c=>c.path.endsWith('/commit/'));
async function draft(page,reason='Fictional unfinished reason <b>.',expiry='2026-08-20T17:00'){await field(page,'Expires at').fill(expiry);await field(page,'Reason').fill(reason);}
async function review(page){await button(page,'Review approval').click();await expect(button(page,'Confirm exception')).toBeVisible();}

test('unknown approval retries its exact command after a later revocation and separates original receipt from current state',async({page})=>{
    const f=await fixture(page);await select(page);await draft(page);await review(page);f.fault('commit',503);await button(page,'Confirm exception').click();await expect(button(page,'Retry original request')).toBeVisible();await expect(button(page,'Back to edit')).toBeDisabled();f.change(null);await button(page,'Retry original request').click();await expect(body(page)).toContainText('Original decision acknowledged: approval saved at version 1');await expect(page.getByRole('region',{name:'Current exception'})).toContainText('No prerequisite exception');expect(commits(f)).toHaveLength(2);expect(commits(f)[1].data).toEqual(commits(f)[0].data);expect(f.current().state.position).toBe(2);expect(f.errors).toEqual([]);
});

test('accepted approval followed by an unavailable current read retries only that read',async({page})=>{
    const f=await fixture(page);await select(page);await draft(page);await review(page);f.fault('view',503);await button(page,'Confirm exception').click();await expect(body(page)).toContainText('Original decision acknowledged');await button(page,'Retry exception read').click();await expect(button(page,'Review renewal')).toBeVisible();expect(commits(f)).toHaveLength(1);
});

for(const status of [400,409,410,422])test(`exception commit ${status} preserves the draft and requires a fresh source`,async({page})=>{
    const f=await fixture(page);await select(page);await draft(page);await review(page);f.fault('commit',status);await button(page,'Confirm exception').click();await button(page,'Back to edit').click();await expect(field(page,'Reason')).toHaveValue('Fictional unfinished reason <b>.');await expect(field(page,'Expires at')).toHaveValue('2026-08-20T17:00');await expect(button(page,'Review approval')).toBeDisabled();await button(page,'Refresh exception source').click();await expect(button(page,'Review approval')).toBeEnabled();expect(commits(f)).toHaveLength(1);
});

test('failed current and review reads preserve raw blank expiry and reason through exact retry and history',async({page})=>{
    const f=await fixture(page);await select(page);await draft(page,' Private reason 0 ','');f.fault('view',503);await button(page,'Refresh exception source').click();await button(page,'Back to edit').click();await expect(field(page,'Reason')).toHaveValue(' Private reason 0 ');await expect(field(page,'Expires at')).toHaveValue('');await button(page,'History').click();await expect(body(page)).toContainText('No exception decisions recorded');await button(page,'Back to exception').click();await expect(field(page,'Reason')).toHaveValue(' Private reason 0 ');
    await field(page,'Expires at').fill('2026-08-20T17:00');f.fault('review',503);await button(page,'Review approval').click();await button(page,'Back to edit').click();await expect(field(page,'Reason')).toHaveValue(' Private reason 0 ');await review(page);await expect(body(page)).toContainText('Private reason 0');expect(commits(f)).toHaveLength(0);
});

for(const status of [401,403,404])test(`denied exception current read ${status} retires an earlier accepted private read`,async({page})=>{
    const f=await fixture(page);await select(page);await draft(page);const gate=f.gate('view');await button(page,'Refresh exception source').click();await gate.requested;await button(page,'Back to edit').click();f.fault('view',status);await button(page,'Refresh exception source').click();
    if(status===401){await expect(page).toHaveURL(/\/login\//);gate.release();}else{await expect(body(page)).toContainText('Private workflow details have been cleared');gate.release();await expect(body(page).locator('input,textarea')).toHaveCount(0);}expect(commits(f)).toHaveLength(0);expect(f.errors).toEqual([]);
});

for(const phase of ['view','review','commit','history','sections'])test(`malformed exception ${phase} result fails closed`,async({page})=>{
    const f=await fixture(page);
    if(phase==='sections'){f.damage(phase,r=>({...r,next_after:id(99)}));await button(page,'Search sections').click();}
    else if(phase==='view'){f.damage(phase,r=>({...r,section:{...r.section,id:id(99)}}));await button(page,`${section.code} · ${section.course_title} · ${section.term_code}`).click();}
    else {await select(page);await draft(page);if(phase==='history'){f.damage(phase,()=>({items:[{version:1,approval:null,effective_at:'invalid',reason:'Private malformed reason'}],next_cursor:null}));await button(page,'History').click();}
        else if(phase==='review'){f.damage(phase,r=>({...r,approval:{...r.approval,course_version_id:id(99)}}));await button(page,'Review approval').click();}
        else {await review(page);f.damage(phase,r=>({...r,operation_id:id(99)}));await button(page,'Confirm exception').click();}}
    await expect(body(page)).toContainText('Private workflow details have been cleared');expect(f.errors).toEqual([]);
});

test('section searches preserve failed raw query and supersede an earlier reply',async({page})=>{
    const f=await fixture(page);const search=page.getByRole('searchbox',{name:'Find a section, course or term',exact:true});await search.fill('  MATH ');f.fault('sections',503);await button(page,'Search sections').click();await expect(search).toHaveValue('  MATH ');await button(page,'Retry exception read').click();const gate=f.gate('sections');await button(page,'Search sections').click();await gate.requested;await search.fill('nothing');await button(page,'Search sections').click();await expect(body(page)).toContainText('No sections match');gate.release();await expect(button(page,`${section.code} · ${section.course_title} · ${section.term_code}`)).toHaveCount(0);expect(f.errors).toEqual([]);
});

test('section and curated-history pagination retry exact cursors without losing the exception draft',async({page})=>{
    const f=await fixture(page);f.rows(Array.from({length:21},(_,i)=>({...section,id:id(i+6),code:`SEC${i}`})));await button(page,'Search sections').click();f.fault('sections',503);await button(page,'More sections').click();await button(page,'Retry exception read').click();await expect(button(page,`SEC20 · ${section.course_title} · ${section.term_code}`)).toBeVisible();const reads=f.calls.filter(c=>c.path.endsWith('/sections/')).slice(-2);expect(reads[0].data).toEqual(reads[1].data);await button(page,'Previous sections').click();await button(page,`SEC0 · ${section.course_title} · ${section.term_code}`).click();await draft(page);
    f.history(Array.from({length:21},(_,i)=>({version:i+1,approval:i%2?null:approval('2026-08-20T17:00:00Z'),effective_at:'2026-08-10T17:00:00Z',reason:`Fictional decision ${i}`})));await button(page,'History').click();f.fault('history',503);await button(page,'More decisions').click();await button(page,'Retry exception read').click();await expect(body(page)).toContainText('Fictional decision 20');await button(page,'Previous decisions').click();await button(page,'Back to exception').click();await expect(field(page,'Reason')).toHaveValue('Fictional unfinished reason <b>.');const h=f.calls.filter(c=>c.path.endsWith('/history/'));expect(h[1].data).toEqual(h[2].data);expect(commits(f)).toHaveLength(0);
});

test('fresh source preserves an expired approval and editable draft while a non-primary pursuit becomes read-only',async({page})=>{
    const f=await fixture(page);f.change(approval('2026-08-20T17:00:00Z'));f.inactive();await select(page);await expect(body(page)).toContainText('The recorded approval no longer applies to registration');await draft(page);f.readonly();await button(page,'Refresh exception source').click();await expect(body(page)).toContainText('current primary active program pursuit');await expect(button(page,'Review renewal')).toHaveCount(0);await button(page,'History').click();await expect(body(page)).toContainText('Fictional later exception decision');expect(commits(f)).toHaveLength(0);
});

test('pending exception confirmation locks exits and phone review stays accessible and private',async({page})=>{
    const f=await fixture(page);await select(page);await draft(page);await review(page);const gate=f.gate('commit');await button(page,'Confirm exception').click();await gate.requested;await button(page,'Close record').click();await expect(body(page)).toBeVisible();gate.release();await expect(button(page,'Review renewal')).toBeVisible();await draft(page,'Private fictional renewal','2026-08-25T17:00');await button(page,'Review renewal').click();await expect(button(page,'Confirm exception')).toBeVisible();await expect(body(page)).toContainText('Private fictional renewal');await page.setViewportSize({width:375,height:812});const scan=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();expect(scan.violations.map(v=>v.id)).toEqual([]);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);expect(f.calls.filter(c=>c.data).every(c=>c.csrf==='fictional-test-token')).toBe(true);await button(page,'Confirm exception').scrollIntoViewIfNeeded();await page.screenshot({path:'/tmp/etsis-prerequisite-exception-phone.png'});expect(f.errors).toEqual([]);
});

test('an unknown revocation retries its original proof after a later approval without revoking it again',async({page})=>{
    const f=await fixture(page);f.change(approval('2026-08-20T17:00:00Z'));await select(page);await draft(page,'Fictional revocation.','');await button(page,'Review revocation').click();f.fault('commit',503);await button(page,'Confirm exception').click();await expect(button(page,'Retry original request')).toBeVisible();await button(page,'Close record').click();await expect(body(page)).toBeVisible();f.change(approval('2026-08-25T17:00:00Z'));await button(page,'Retry original request').click();await expect(body(page)).toContainText('Original decision acknowledged: revocation saved at version 2');await expect(button(page,'Review renewal')).toBeVisible();expect(f.current().state.position).toBe(3);expect(commits(f)[1].data).toEqual(commits(f)[0].data);
});

test('approval expiry uses whole seconds and preserves Unicode reason boundaries through review and return',async({page})=>{
    const f=await fixture(page);await select(page);const reason='\u00a0Fictional 日本語 reason\u00a0';await draft(page,reason);await review(page);const command=f.calls.find(c=>c.path.endsWith('/review/')).data;expect(command.expires_at).toMatch(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:00Z$/);await expect(body(page)).toContainText('日本語');await button(page,'Back to edit').click();await expect(field(page,'Reason')).toHaveValue(reason);expect(commits(f)).toHaveLength(0);
});

test('blank expiry never becomes an accidental revocation and empty reason cannot reach review',async({page})=>{
    const f=await fixture(page);await select(page);await draft(page,'0','');await button(page,'Review approval').click();expect(f.calls.some(c=>c.path.endsWith('/review/'))).toBe(false);await draft(page,'','2026-08-20T17:00');await button(page,'Review approval').click();expect(f.calls.some(c=>c.path.endsWith('/review/'))).toBe(false);
});

for(const change of ['version','status'])test(`an exception receipt with another ${change} fails closed`,async({page})=>{
    const f=await fixture(page);await select(page);await draft(page);await review(page);f.damage('commit',r=>({...r,[change]:change==='version'?99:'revoked'}));await button(page,'Confirm exception').click();await expect(body(page)).toContainText('Private workflow details have been cleared');expect(commits(f)).toHaveLength(1);
});

for(const change of ['revision','reason','before'])test(`an exception review with changed ${change} cannot be confirmed`,async({page})=>{
    const f=await fixture(page);await select(page);await draft(page);f.damage('review',r=>({...r,[change]:change==='before'?approval('2026-08-15T17:00:00Z'):'other'}));await button(page,'Review approval').click();await expect(body(page)).toContainText('Private workflow details have been cleared');expect(commits(f)).toHaveLength(0);
});

test('closing a pending history read retires its private reasons and reopening starts with a fresh draft',async({page})=>{
    const f=await fixture(page);await select(page);await draft(page);const gate=f.gate('history');await button(page,'History').click();await gate.requested;await button(page,'Close record').click();gate.release();await expect(page.locator('#record-drawer')).toBeHidden();const {recordAction}=require('./support/workspace-actions.cjs');await button(page,'Alex Example').click();await recordAction(page,'Prerequisite exceptions');await select(page);await expect(field(page,'Reason')).toHaveValue('');expect(commits(f)).toHaveLength(0);expect(f.errors).toEqual([]);
});

test('a missing prerequisite decision stays guarded and a saved revocation can be verified without replaying it', async ({ page }) => {
    const f = await fixture(page);
    f.change(approval('2026-08-20T17:00:00Z'));
    await select(page); await draft(page, 'Fictional revocation.', '');
    await button(page, 'Review revocation').click();
    f.fault('commit', 503);
    await button(page, 'Confirm exception').click();
    await expect(button(page, 'Check saved prerequisite decision')).toBeEnabled();
    f.change(approval('2026-08-25T17:00:00Z'));
    f.fault('receipt', 404);
    await button(page, 'Check saved prerequisite decision').press('Enter');
    await expect(body(page)).toContainText('The saved prerequisite decision could not be checked.');
    await expect(button(page, 'Back to edit')).toBeDisabled();
    await expect(button(page, 'Retry original request')).toBeEnabled();
    await button(page, 'Check saved prerequisite decision').press('Enter');
    await expect(body(page)).toContainText('revocation saved at version 2');
    await expect(button(page, 'Review renewal')).toBeVisible();
    expect(commits(f)).toHaveLength(1);
    expect(f.current().state.position).toBe(3);
    expect(f.errors).toEqual([]);
});

test('a detached or mismatched saved prerequisite decision cannot populate a private drawer', async ({ page }) => {
    const f = await fixture(page);
    await select(page); await draft(page); await review(page);
    await button(page, 'Confirm exception').click();
    await expect(button(page, 'Review renewal')).toBeVisible();
    const operation = commits(f)[0].data.operation_id;
    const launch = async () => {
        await button(page, 'Find a saved prerequisite decision').press('Enter');
        await field(page, 'Prerequisite decision reference').fill(operation);
    };
    await launch();
    const gate = f.gate('receipt');
    await button(page, 'Check saved prerequisite decision').press('Enter');
    await gate.requested;
    await button(page, 'Back to exception').click();
    gate.release();
    await expect(button(page, 'Review renewal')).toBeVisible();
    await expect(page.getByRole('region', { name: 'Original prerequisite decision' })).toHaveCount(0);

    await launch();
    f.damage('receipt', value => ({ ...value, section_id: id(99) }));
    await button(page, 'Check saved prerequisite decision').press('Enter');
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(field(page, 'Prerequisite decision reference')).toHaveCount(0);
    expect(commits(f)).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('a current prerequisite comparison rejects an approval from another stream', async ({ page }) => {
    const f = await fixture(page);
    await select(page);
    await draft(page);
    await review(page);
    await button(page, 'Confirm exception').click();
    await expect(button(page, 'Review renewal')).toBeVisible();
    await button(page, 'Find a saved prerequisite decision').press('Enter');
    await field(page, 'Prerequisite decision reference').fill(commits(f)[0].data.operation_id);
    await button(page, 'Check saved prerequisite decision').press('Enter');
    await expect(page.getByRole('region', { name: 'Original prerequisite decision' })).toBeVisible();
    f.damage('view', value => ({ ...value, stream_id: id(99), state: { ...value.state, id: id(99) } }));
    await button(page, 'Compare current prerequisite exception').press('Enter');
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(page.getByRole('region', { name: 'Original prerequisite decision' })).toHaveCount(0);
    expect(commits(f)).toHaveLength(1);
    expect(f.errors).toEqual([]);
});
