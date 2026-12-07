const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture,receipt,id}=require('./support/history-check-recovery-fixture.cjs');
const button=(page,name)=>page.getByRole('button',{name,exact:true}),body=page=>page.locator('#drawer-body');
const current=page=>page.getByRole('region',{name:'Current check result',exact:true}),history=page=>page.getByRole('region',{name:'Previous history checks',exact:true});
const runs=f=>f.calls.filter(c=>c.path.endsWith('/run/'));

test('an unknown support check needs a current history read before a deliberate new observation',async({page})=>{
    const f=await fixture(page);f.fault('run',503);await button(page,'Run history check').click();await expect(body(page)).toContainText('The check result is unknown');await expect(button(page,'Run a new history check')).toBeDisabled();const first=f.rows()[0],later=f.append();f.fault('history',503);await button(page,'Refresh previous checks').click();await expect(body(page)).not.toContainText('Fictional secret');await button(page,'Retry previous checks read').click();await expect(history(page)).toContainText(first.reference);await expect(history(page)).toContainText(later.reference);await expect(body(page)).toContainText('They do not identify which interrupted request was accepted');expect(runs(f)).toHaveLength(1);await expect(current(page)).toBeEmpty();await button(page,'Run a new history check').click();await expect(current(page)).toContainText('Verified within this check');expect(runs(f)).toHaveLength(2);expect(f.rows()).toHaveLength(3);expect(f.errors).toEqual([]);
});

test('acknowledged result survives a failed history read and only that read is retried',async({page})=>{
    const f=await fixture(page);f.fault('history',503);await button(page,'Run history check').click();await expect(current(page)).toContainText('Support reference:');await expect(body(page)).toContainText('The check was acknowledged');const reference=f.rows()[0].reference;await button(page,'Retry previous checks read').click();await expect(history(page)).toContainText(reference);expect(runs(f)).toHaveLength(1);
});

for(const status of [400,409,410,422])test(`refused support run ${status} requires current history without repeating the request`,async({page})=>{
    const f=await fixture(page);f.fault('run',status);await button(page,'Run history check').click();await expect(body(page)).toContainText('Refresh previous checks before another observation');await expect(button(page,'Run history check')).toBeDisabled();await button(page,'Refresh previous checks').click();await expect(button(page,'Run history check')).toBeEnabled();expect(runs(f)).toHaveLength(1);expect(f.rows()).toHaveLength(0);await expect(body(page)).not.toContainText('protected history payload');
});

for(const status of [401,403,404])test(`denied support read ${status} retires an earlier accepted receipt page`,async({page})=>{
    const f=await fixture(page);await button(page,'Run history check').click();await expect(current(page)).toContainText('Support reference:');const gate=f.gate('history');await button(page,'Refresh previous checks').click();await gate.requested;f.fault('history',status);await button(page,'Refresh previous checks').click();if(status===401){await expect(page).toHaveURL(/\/login\//);gate.release();}else {await expect(body(page)).toContainText('Private workflow details have been cleared');gate.release();await expect(current(page)).toHaveCount(0);await expect(history(page)).toHaveCount(0);await expect(button(page,'Back to record')).toBeVisible();}expect(f.errors).toEqual([]);
});

for(const key of ['scope','reference','status','events','limit','changed','count','time'])test(`mismatched support ${key} response fails closed`,async({page})=>{
    const f=await fixture(page);f.damage('run',data=>{if(key==='scope')data.result.scope='another_scope';if(key==='reference')data.result.student_reference=id(99);if(key==='status')data.receipt.status='limited';if(key==='events')data.receipt.events_checked=201;if(key==='limit')data.event_limit=1000;if(key==='changed')data.result.records_changed=true;if(key==='count')data.result.current_records=-1;if(key==='time')data.receipt.checked_at='2026-02-31T17:00:00Z';return data;});await button(page,'Run history check').click();await expect(body(page)).toContainText('Private workflow details have been cleared');expect(f.errors).toEqual([]);
});

for(const change of ['cursor','duplicate','count','status'])test(`malformed previous-check ${change} page clears the private panel`,async({page})=>{
    const f=await fixture(page);f.seed([receipt(20),receipt(19)]);f.damage('history',data=>{if(change==='cursor')data.next_after=id(1);if(change==='duplicate')data.items[1]=data.items[0];if(change==='count')data.items[0].events_checked=201;if(change==='status')data.items[0].status='private upstream';return data;});await button(page,'Refresh previous checks').click();await expect(body(page)).toContainText('Private workflow details have been cleared');expect(runs(f)).toHaveLength(0);
});

test('failed older and previous pages retry their exact descending receipt cursor',async({page})=>{
    const f=await fixture(page);f.seed(Array.from({length:21},(_,i)=>receipt(50-i)));await button(page,'Refresh previous checks').click();f.fault('history',503);await button(page,'Older checks').click();await button(page,'Retry previous checks read').click();await expect(history(page)).toContainText(id(40));let reads=f.calls.filter(c=>c.path.endsWith('/history/'));expect(reads.at(-2).data).toEqual({after:id(41)});expect(reads.at(-1).data).toEqual(reads.at(-2).data);f.fault('history',503);await button(page,'Previous checks page').click();await button(page,'Retry previous checks read').click();await expect(history(page)).toContainText(id(50));reads=f.calls.filter(c=>c.path.endsWith('/history/'));expect(reads.at(-1).data).toEqual({after:null});expect(runs(f)).toHaveLength(0);
});

test('opening and subsequent failures never show the upstream response or start a check automatically',async({page})=>{
    const f=await fixture(page,{openingStatus:503});await expect(button(page,'Run history check')).toBeDisabled();await expect(body(page)).not.toContainText('Fictional secret');await button(page,'Retry previous checks read').click();await expect(button(page,'Run history check')).toBeEnabled();expect(runs(f)).toHaveLength(0);
});

test('a pending observation allows a safe return and its accepted reply cannot replace the reopened record',async({page})=>{
    const f=await fixture(page),gate=f.gate('run');await button(page,'Run history check').click();await gate.requested;await expect(button(page,'Run history check')).toBeDisabled();await button(page,'Back to record').click();gate.release();await expect(current(page)).toHaveCount(0);await expect(button(page,'More student actions')).toBeVisible();expect(runs(f)).toHaveLength(1);expect(f.errors).toEqual([]);
});

test('a phone keeps the actual acknowledged observation accessible through a failed history read',async({page})=>{
    const f=await fixture(page);f.status('limited');f.fault('history',503);await button(page,'Run history check').click();await expect(current(page)).toContainText('Check limit reached');await expect(current(page)).toContainText('maximum 200');await page.setViewportSize({width:320,height:812});await page.evaluate(()=>{document.documentElement.style.fontSize='150%';});const scan=await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();expect(scan.violations.map(v=>v.id)).toEqual([]);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);expect(f.calls.filter(c=>c.data).every(c=>c.csrf==='fictional-test-token')).toBe(true);await current(page).scrollIntoViewIfNeeded();await page.screenshot({path:'/tmp/etsis-history-recovery-phone.png'});expect(f.errors).toEqual([]);
});

test('a current routing page without the acknowledged reference clears the previously displayed observation',async({page})=>{
    const f=await fixture(page);await button(page,'Run history check').click();await expect(current(page)).toContainText('Support reference:');const original=f.rows()[0].reference;f.seed([receipt(200)]);await button(page,'Refresh previous checks').click();await expect(current(page)).toBeEmpty();await expect(history(page)).not.toContainText(original);await expect(history(page)).toContainText(id(200));expect(runs(f)).toHaveLength(1);expect(f.errors).toEqual([]);
});
