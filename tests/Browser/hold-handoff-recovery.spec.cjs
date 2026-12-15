const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture,id,offices}=require('./support/hold-handoff-recovery-fixture.cjs');
const b=(page,name)=>page.getByRole('button',{name,exact:true}),reason=page=>page.getByLabel('Reason for the handoff',{exact:true}),target=page=>page.getByLabel('Receiving office',{exact:true});
const consent=page=>page.getByRole('checkbox',{name:/^I approve the receiving/}),writes=f=>f.calls.filter(call=>call.path.endsWith('/handoff/confirm/'));
const raw='  Fictional <img src=x onerror=alert(1)> handoff reason.\n';
async function draft(page){await target(page).selectOption(id(2));await reason(page).fill(raw);}
async function review(page){await b(page,'Review office handoff').click();await expect(consent(page)).toBeVisible();}
async function confirm(page){await consent(page).check();await b(page,'Confirm office handoff').click();}
async function denied(page){await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');await expect(reason(page)).toHaveCount(0);}

test('opening source failure retries only the protected read',async({page})=>{const f=await fixture(page,{openingStatus:503});await expect(page.locator('#drawer-body')).toContainText('The handoff source could not be read');await b(page,'Retry handoff source read').click();await expect(reason(page)).toHaveValue('');expect(writes(f)).toHaveLength(0);});
for(const status of [401,403,404])test(`opening ${status} clears private handoff`,async({page})=>{const f=await fixture(page,{openingStatus:status});if(status===401)await expect(page).toHaveURL(/\/login\//);else await denied(page);expect(writes(f)).toHaveLength(0);});

test('review and revision preserve exact intent, require fresh consent and never write',async({page})=>{const f=await fixture(page);await draft(page);await review(page);await expect(b(page,'Confirm office handoff')).toBeDisabled();await consent(page).check();await b(page,'Change handoff').click();await expect(reason(page)).toHaveValue(raw);await expect(target(page)).toHaveValue(id(2));await review(page);await expect(consent(page)).not.toBeChecked();await expect(b(page,'Confirm office handoff')).toBeDisabled();expect(writes(f)).toHaveLength(0);expect(f.calls.filter(c=>c.path.endsWith('/handoff/review/')).map(c=>c.data)).toEqual([{to_office_id:id(2),reason:raw},{to_office_id:id(2),reason:raw}]);});
for(const phase of ['source','offices'])test(`failed ${phase} refresh retains draft and can retry`,async({page})=>{const f=await fixture(page);await draft(page);f.fault(phase,503);await b(page,'Refresh handoff source').click();await expect(page.locator('#drawer-body')).toContainText('The handoff source could not be read');await b(page,'Resume handoff draft').click();await expect(reason(page)).toHaveValue(raw);await expect(target(page)).toHaveValue(id(2));await b(page,'Refresh handoff source').click();await expect(reason(page)).toHaveValue(raw);expect(writes(f)).toHaveLength(0);});
for(const changed of ['current','retired'])test(`a ${changed} receiving choice requires explicit replacement`,async({page})=>{const f=await fixture(page);await draft(page);if(changed==='current')f.change({office:id(2)});else f.offices(offices.map(row=>row.id===id(2)?{...row,active:false}:row));await b(page,'Refresh handoff source').click();await expect(target(page).locator('option:checked')).toHaveText('Earlier receiving office is no longer available');await expect(reason(page)).toHaveValue(raw);await b(page,'Review office handoff').click();await expect(page.locator('#drawer-body')).toContainText('Choose a different active office');await target(page).selectOption(id(9));await review(page);expect(writes(f)).toHaveLength(0);});

test('unknown confirmation retries the same proof after a later handoff without clearing later work',async({page})=>{const f=await fixture(page);await draft(page);await review(page);f.fault('confirm',503);await confirm(page);await expect(b(page,'Retry original request')).toBeVisible();await expect(b(page,'Change handoff')).toBeDisabled();await expect(b(page,'Refresh handoff review')).toBeDisabled();await expect(consent(page)).toBeDisabled();f.change({office:id(9),work:{assigned_user_id:id(6),assignee_name:'Fictional later colleague',follow_up_on:'2026-08-15'}});const later=f.current();await page.keyboard.press('Escape');await expect(page.locator('#record-drawer')).toHaveClass(/show/);await b(page,'Retry original request').click();await expect(page.getByRole('region',{name:'Acknowledged office handoff'})).toContainText('Registrar → Library <b>office</b>');await expect(page.locator('#drawer-body')).toContainText('Current owning office: Bursar');await expect(page.locator('#drawer-body')).toContainText('Routing has changed since this handoff was accepted');expect(writes(f).map(c=>c.data)).toEqual([writes(f)[0].data,writes(f)[0].data]);expect(f.current()).toEqual(later);expect(f.errors).toEqual([]);});
for(const status of [400,409,410,422])test(`refused ${status} confirmation keeps intent and requires a new review`,async({page})=>{const f=await fixture(page);await draft(page);await review(page);f.fault('confirm',status);await confirm(page);await expect(b(page,'Confirm office handoff')).toBeDisabled();await expect(b(page,'Retry original request')).toHaveCount(0);await b(page,'Change handoff').click();await expect(reason(page)).toHaveValue(raw);await expect(target(page)).toHaveValue(id(2));await b(page,'Refresh handoff source').click();await review(page);await confirm(page);await expect(page.locator('#drawer-body')).toContainText('Current owning office: Library <b>office</b>');expect(writes(f)).toHaveLength(2);expect(writes(f)[0].data.review_token).not.toBe(writes(f)[1].data.review_token);});

test('pending confirmation freezes consent and ordinary exits until the result arrives',async({page})=>{const f=await fixture(page);await draft(page);await review(page);const gate=f.gate('confirm');await confirm(page);await gate.requested;await expect(b(page,'Confirm office handoff')).toBeDisabled();await expect(b(page,'Change handoff')).toBeDisabled();await expect(b(page,'Refresh handoff review')).toBeDisabled();await expect(consent(page)).toBeDisabled();await page.locator('#record-drawer [data-bs-dismiss="offcanvas"]').click();await expect(page.locator('#record-drawer')).toHaveClass(/show/);gate.release();await expect(page.locator('#drawer-body')).toContainText('Current owning office: Library <b>office</b>');expect(writes(f)).toHaveLength(1);});

test('a successful older source read cannot restore a denied private handoff',async({page})=>{const f=await fixture(page);await draft(page);const gate=f.gate('source');await b(page,'Refresh handoff source').click();await gate.requested;await b(page,'Resume handoff draft').click();await review(page);f.fault('confirm',403);await confirm(page);await denied(page);gate.release();await expect(reason(page)).toHaveCount(0);await expect(consent(page)).toHaveCount(0);expect(f.errors).toEqual([]);});

test('acknowledged handoff survives a failed current read without another confirmation',async({page})=>{const f=await fixture(page);await draft(page);await review(page);f.fault('source',503);await confirm(page);await expect(page.getByRole('region',{name:'Acknowledged office handoff'})).toContainText('Office handoff recorded.');await expect(page.locator('#drawer-body')).toContainText('The handoff source could not be read');await b(page,'Retry handoff source read').click();await expect(page.locator('#drawer-body')).toContainText('Current routing is to the acknowledged receiving office');expect(writes(f)).toHaveLength(1);await b(page,'Start another handoff').click();await expect(reason(page)).toHaveValue('');await expect(target(page)).toHaveValue('');});

test('failed review can return to unchanged intent and refresh reads',async({page})=>{const f=await fixture(page);await draft(page);f.fault('review',503);await b(page,'Review office handoff').click();await expect(page.locator('#drawer-body')).toContainText('The office handoff review could not be read');await b(page,'Change handoff').click();await expect(reason(page)).toHaveValue(raw);await review(page);expect(writes(f)).toHaveLength(0);});
for(const [name,phase,change] of [
 ['hold','source',r=>({...r,id:id(99)})],['person','source',r=>({...r,person_id:id(99)})],['severity','source',r=>({...r,severity:1001})],
 ['duplicate offices','offices',r=>({...r,items:[r.items[0],r.items[0]]})],['unbounded offices','offices',r=>({...r,items:Array(101).fill(r.items[0])})],
 ['office comparison','review',r=>({...r,to_office:'Different office'})],['operation','review',r=>({...r,operation_id:'unsafe'})],['proof','review',r=>({...r,review_token:''})],
 ['notes count','review',r=>({...r,notes_count:-1})],['review expiry','review',r=>({...r,review_minutes:60})],['follow-up','review',r=>({...r,follow_up:{...r.follow_up,follow_up_on:'2026-02-30'}})]
])test(`malformed or changed ${name} clears private handoff`,async({page})=>{const f=await fixture(page);await draft(page);f.damage(phase,change);if(phase==='review')await b(page,'Review office handoff').click();else await b(page,'Refresh handoff source').click();await denied(page);expect(writes(f)).toHaveLength(0);});
for(const key of ['id','operation_id','from_office_id','to_office_id'])test(`mismatched ${key} acknowledgement clears private handoff`,async({page})=>{const f=await fixture(page);await draft(page);await review(page);f.damage('confirm',r=>({...r,[key]:id(99)}));await confirm(page);await denied(page);});

test('denied confirmation clears private intent and guards retired inputs',async({page})=>{const f=await fixture(page);await draft(page);await page.evaluate(()=>{window.fictionalRetiredReason=document.getElementById('hold-handoff-reason');});await review(page);f.fault('confirm',403);await confirm(page);await denied(page);await page.evaluate(()=>{window.fictionalRetiredReason.dispatchEvent(new Event('input'));delete window.fictionalRetiredReason;});await expect(page.locator('#drawer-body')).not.toContainText(raw.trim());await b(page,'Back to restriction').click();await expect(page.locator('#drawer-body')).toContainText('Owning office: Registrar');expect(f.errors).toEqual([]);});
test('closed handoff retires a held source read',async({page})=>{const f=await fixture(page);await draft(page);const gate=f.gate('source');await b(page,'Refresh handoff source').click();await gate.requested;await page.locator('#record-drawer [data-bs-dismiss="offcanvas"]').click();gate.release();await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);expect(writes(f)).toHaveLength(0);expect(f.errors).toEqual([]);});
test('a revised draft retires a held review and its proof',async({page})=>{const f=await fixture(page);await draft(page);const gate=f.gate('review');await b(page,'Review office handoff').click();await gate.requested;await b(page,'Change handoff').click();await reason(page).fill('Fictional replacement reason.');gate.release();await expect(reason(page)).toHaveValue('Fictional replacement reason.');await expect(consent(page)).toHaveCount(0);expect(writes(f)).toHaveLength(0);});

test('handoff comparison reflows with literal private text, keyboard consent and accessible status',async({page})=>{const f=await fixture(page);await draft(page);await review(page);await page.setViewportSize({width:320,height:900});await expect(page.locator('#drawer-body img,#drawer-body b')).toHaveCount(0);await consent(page).focus();await page.keyboard.press('Space');await expect(b(page,'Confirm office handoff')).toBeEnabled();expect(await page.locator('#drawer-body').evaluate(el=>el.scrollWidth<=el.clientWidth+1)).toBe(true);const scan=await new AxeBuilder({page}).include('#record-drawer').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();expect(scan.violations.map(v=>v.id)).toEqual([]);await consent(page).scrollIntoViewIfNeeded();const [box,copy]=await consent(page).evaluate(el=>[el.getBoundingClientRect().right,el.nextElementSibling.getBoundingClientRect().left]);expect(box).toBeLessThanOrEqual(copy);await page.screenshot({path:'/tmp/etsis-hold-handoff-recovery-phone.png'});await page.setViewportSize({width:640,height:900});await page.evaluate(()=>{document.body.style.zoom='2';});expect(await page.locator('#drawer-body').evaluate(el=>el.scrollWidth<=el.clientWidth+1)).toBe(true);expect(f.calls.filter(c=>c.data!==null).every(c=>c.csrf==='fictional-test-token')).toBe(true);expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);expect(f.errors).toEqual([]);});

test('a recorded handoff check preserves later work and retries only the receipt read', async ({ page }) => {
    const f = await fixture(page);
    await draft(page);
    await review(page);
    f.fault('confirm', 503);
    await confirm(page);
    const check = b(page, 'Check recorded handoff');
    await expect(check).toBeEnabled();
    f.change({ office: id(9), work: { assigned_user_id: id(6), assignee_name: 'Fictional colleague', follow_up_on: '2026-08-15' } });
    const later = f.current();
    f.fault('receipt', 404);
    await check.press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('Could not verify this handoff.');
    await expect(consent(page)).toBeDisabled();
    await check.press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('Routing has changed since this handoff was accepted');
    expect(writes(f)).toHaveLength(1);
    const proof = { review_token: writes(f)[0].data.review_token };
    expect(f.calls.filter(call => call.path.endsWith('/handoff/receipt/')).map(call => call.data)).toEqual([proof, proof]);
    expect(f.current()).toEqual(later);
});

for (const issue of ['denied', 'wrong destination']) {
    test(`a handoff receipt with ${issue} clears the private review`, async ({ page }) => {
        const f = await fixture(page);
        await draft(page);
        await review(page);
        f.fault('confirm', 503);
        await confirm(page);
        if (issue === 'denied') f.fault('receipt', 403);
        else f.damage('receipt', r => ({ ...r, to_office_id: id(99) }));
        await b(page, 'Check recorded handoff').click();
        await denied(page);
        expect(writes(f)).toHaveLength(1);
    });
}
