const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture,id,offices}=require('./support/hold-initial-routing-fixture.cjs');
const b=(page,name)=>page.getByRole('button',{name,exact:true}),reason=page=>page.getByLabel('Routing reason',{exact:true}),office=page=>page.getByLabel('Owning office',{exact:true}),writes=f=>f.calls.filter(c=>c.path.endsWith('/office/'));
const raw='  Fictional <img src=x onerror=alert(1)> current-office reason.\n';
async function draft(page){await office(page).selectOption(id(1));await reason(page).fill(raw);}
async function denied(page){await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');await expect(reason(page)).toHaveCount(0);}
for(const phase of ['source','offices','operation'])test(`opening ${phase} read failure retries without assigning an office`,async({page})=>{const f=await fixture(page,{openingStatus:503,phase});await expect(page.locator('#drawer-body')).toContainText('Routing could not be read');await b(page,'Retry routing read').click();await expect(reason(page)).toHaveValue('');expect(writes(f)).toHaveLength(0);});
for(const status of [401,403,404])test(`opening ${status} clears private routing`,async({page})=>{const f=await fixture(page,{openingStatus:status});if(status===401)await expect(page).toHaveURL(/\/login\//);else await denied(page);expect(writes(f)).toHaveLength(0);});
for(const phase of ['source','offices','operation'])test(`failed ${phase} comparison keeps the office and exact reason`,async({page})=>{const f=await fixture(page);await draft(page);f.fault(phase,503);await b(page,'Compare current routing').click();await expect(page.locator('#drawer-body')).toContainText('Routing could not be read');await b(page,'Resume routing draft').click();await expect(reason(page)).toHaveValue(raw);await expect(office(page)).toHaveValue(id(1));await b(page,'Compare current routing').click();await b(page,'Use current unassigned source and keep my draft').click();await expect(reason(page)).toHaveValue(raw);expect(writes(f)).toHaveLength(0);});
test('unknown committed routing compares later routing without fabricating a receipt or resending',async({page})=>{const f=await fixture(page);await draft(page);f.fault('save',503);await b(page,'Assign owning office').click();await expect(page.locator('#drawer-body')).toContainText('The routing result is unknown');await expect(b(page,'Assign owning office')).toBeDisabled();await expect(b(page,'Retry original request')).toHaveCount(0);f.change(id(2));const later=f.state();await b(page,'Compare current routing').click();await expect(page.getByRole('region',{name:'Current hold routing'})).toContainText('Library');await expect(page.getByRole('region',{name:'Your unfinished routing'})).toContainText(raw.trim());await expect(page.locator('#drawer-body')).toContainText('No original-request receipt is inferred');await expect(page.getByRole('region',{name:'Acknowledged initial routing'})).toHaveCount(0);await expect(b(page,'Use current unassigned source and keep my draft')).toHaveCount(0);await b(page,'Resume routing draft').click();await expect(b(page,'Assign owning office')).toBeDisabled();expect(writes(f)).toHaveLength(1);expect(f.state()).toEqual(later);expect(f.errors).toEqual([]);});
test('unknown uncommitted routing requires explicit unassigned-source adoption before a fresh save',async({page})=>{const f=await fixture(page);await draft(page);f.uncommittedUnknown();f.fault('save',503);await b(page,'Assign owning office').click();await b(page,'Compare current routing').click();await b(page,'Use current unassigned source and keep my draft').click();await expect(reason(page)).toHaveValue(raw);await b(page,'Assign owning office').click();await expect(page.getByRole('region',{name:'Acknowledged initial routing'})).toBeVisible();expect(writes(f)).toHaveLength(2);expect(writes(f)[0].data.operation_id).not.toBe(writes(f)[1].data.operation_id);expect(f.state().notes).toEqual([raw.trim()]);});
for(const status of [400,409,410,422])test(`refused ${status} routing preserves the draft until fresh source adoption`,async({page})=>{const f=await fixture(page);await draft(page);f.fault('save',status);await b(page,'Assign owning office').click();await expect(b(page,'Assign owning office')).toBeDisabled();await expect(reason(page)).toHaveValue(raw);await b(page,'Compare current routing').click();await b(page,'Use current unassigned source and keep my draft').click();await b(page,'Assign owning office').click();await expect(page.getByRole('region',{name:'Acknowledged initial routing'})).toBeVisible();expect(writes(f)).toHaveLength(2);});
test('a known assignment acknowledgement survives a failed current read and retries only the read',async({page})=>{const f=await fixture(page);await draft(page);f.fault('source',503);await b(page,'Assign owning office').click();await expect(page.getByRole('region',{name:'Acknowledged initial routing'})).toContainText(raw.trim());await expect(page.locator('#drawer-body')).toContainText('Routing could not be read');await b(page,'Retry routing read').click();await expect(page.getByRole('region',{name:'Current hold routing'})).toContainText('Registrar <b>office</b>');expect(writes(f)).toHaveLength(1);});
test('concurrent matching assignment never acknowledges an unrecorded reason',async({page})=>{const f=await fixture(page);await draft(page);f.change(id(1));await b(page,'Assign owning office').click();await expect(page.locator('#drawer-body')).toContainText('The routing save was refused');await b(page,'Compare current routing').click();await expect(page.getByRole('region',{name:'Current hold routing'})).toContainText('Registrar <b>office</b>');await expect(page.getByRole('region',{name:'Acknowledged initial routing'})).toHaveCount(0);expect(f.state().notes).not.toContain(raw.trim());expect(writes(f)).toHaveLength(1);});
test('an unavailable proposed office remains identified until deliberate replacement',async({page})=>{const f=await fixture(page);await draft(page);f.offices(offices.slice(1));await b(page,'Compare current routing').click();await b(page,'Use current unassigned source and keep my draft').click();await expect(office(page).locator('option:checked')).toHaveText('Earlier office is no longer available');await b(page,'Assign owning office').click();await expect(office(page)).toHaveAttribute('aria-invalid','true');await expect(reason(page)).toHaveValue(raw);await office(page).selectOption(id(2));await b(page,'Assign owning office').click();await expect(page.getByRole('region',{name:'Acknowledged initial routing'})).toBeVisible();expect(writes(f)[0].data.office_id).toBe(id(2));});
test('no active office leaves the proposal inspectable without enabling a write',async({page})=>{const f=await fixture(page);await draft(page);f.offices([]);await b(page,'Compare current routing').click();await b(page,'Use current unassigned source and keep my draft').click();await expect(b(page,'Assign owning office')).toBeDisabled();await expect(reason(page)).toHaveValue(raw);await expect(page.locator('#drawer-body')).toContainText('No active office is available');expect(writes(f)).toHaveLength(0);});
test('pending routing disables fields and ordinary dismissal until the response arrives',async({page})=>{const f=await fixture(page);await draft(page);const gate=f.gate('save');await b(page,'Assign owning office').click();await gate.requested;await expect(reason(page)).toBeDisabled();await expect(office(page)).toBeDisabled();await expect(b(page,'Back to restriction')).toBeDisabled();await page.keyboard.press('Escape');await expect(page.locator('#record-drawer')).toHaveClass(/show/);gate.release();await expect(page.getByRole('region',{name:'Acknowledged initial routing'})).toBeVisible();});
for(const [name,phase,change] of [['hold','source',r=>({...r,id:id(99)})],['person','source',r=>({...r,person_id:id(99)})],['revision','source',r=>({...r,revision:'unsafe'})],['duplicate offices','offices',r=>({...r,items:[r.items[0],r.items[0]]})],['unbounded offices','offices',r=>({...r,items:Array(101).fill(r.items[0])})],['operation','operation',()=>({id:'unsafe'})]])test(`malformed or changed ${name} clears private initial routing`,async({page})=>{const f=await fixture(page);await draft(page);f.damage(phase,change);await b(page,'Compare current routing').click();await denied(page);expect(writes(f)).toHaveLength(0);});
test('loss of independent administrative scope clears the routing proposal',async({page})=>{const f=await fixture(page);await draft(page);f.admin(false);await b(page,'Compare current routing').click();await denied(page);expect(writes(f)).toHaveLength(0);});
test('a malformed assignment acknowledgement clears private routing',async({page})=>{const f=await fixture(page);await draft(page);f.damage('save',()=>({status:'queued'}));await b(page,'Assign owning office').click();await denied(page);});
test('denied save retires an older successful source read and detached reason input',async({page})=>{const f=await fixture(page);await draft(page);await page.evaluate(()=>{window.fictionalOldRoutingReason=document.getElementById('initial-routing-reason');});const gate=f.gate('source');await b(page,'Compare current routing').click();await gate.requested;await b(page,'Resume routing draft').click();f.fault('save',403);await b(page,'Assign owning office').click();await denied(page);gate.release();await page.evaluate(()=>{window.fictionalOldRoutingReason.dispatchEvent(new Event('input'));delete window.fictionalOldRoutingReason;});await expect(reason(page)).toHaveCount(0);expect(f.errors).toEqual([]);});
test('closed routing retires a held source response',async({page})=>{const f=await fixture(page);await draft(page);const gate=f.gate('source');await b(page,'Compare current routing').click();await gate.requested;await page.locator('#record-drawer [data-bs-dismiss="offcanvas"]').click();gate.release();await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);expect(f.errors).toEqual([]);});
test('invalid office and reason have associated errors and make no routing request',async({page})=>{const f=await fixture(page);await reason(page).fill('   ');await b(page,'Assign owning office').click();await expect(office(page)).toHaveAttribute('aria-invalid','true');await expect(reason(page)).toHaveAttribute('aria-invalid','true');expect(writes(f)).toHaveLength(0);});
test('initial routing comparison reflows with literal private text, keyboard adoption and accessible status',async({page})=>{const f=await fixture(page);await draft(page);await b(page,'Compare current routing').click();await page.setViewportSize({width:320,height:900});await expect(page.locator('#drawer-body img,#drawer-body b')).toHaveCount(0);expect(await page.locator('#drawer-body').evaluate(el=>el.scrollWidth<=el.clientWidth+1)).toBe(true);const scan=await new AxeBuilder({page}).include('#record-drawer').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();expect(scan.violations.map(v=>v.id)).toEqual([]);await b(page,'Use current unassigned source and keep my draft').scrollIntoViewIfNeeded();await page.screenshot({path:'/tmp/etsis-initial-routing-phone.png'});await b(page,'Use current unassigned source and keep my draft').focus();await page.keyboard.press('Enter');await expect(reason(page)).toHaveValue(raw);await page.setViewportSize({width:640,height:900});await page.evaluate(()=>{document.body.style.zoom='2';});expect(await page.locator('#drawer-body').evaluate(el=>el.scrollWidth<=el.clientWidth+1)).toBe(true);expect(f.calls.filter(c=>c.data!==null).every(c=>c.csrf==='fictional-test-token')).toBe(true);expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);expect(f.errors).toEqual([]);});

test('check the exact assignment after a later handoff without resending routing', async ({ page }) => {
    const f = await fixture(page);
    await draft(page);
    f.fault('save', 503);
    await b(page, 'Assign owning office').click();
    const check = b(page, 'Check recorded assignment');
    await expect(check).toBeVisible();
    f.change(id(2));
    const later = f.state();
    f.fault('receipt', 503);
    await check.press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('could not be verified');
    await check.press('Enter');
    await expect(page.getByRole('region', { name: 'Acknowledged initial routing' })).toContainText(raw.trim());
    await expect(page.getByRole('region', { name: 'Current hold routing' })).toContainText('Library');
    expect(f.state()).toEqual(later);
    expect(f.calls.filter(c => c.path.endsWith('/office/'))).toHaveLength(1);
});

test('an unrecorded assignment keeps the draft available for comparison', async ({ page }) => {
    const f = await fixture(page);
    await draft(page);
    f.uncommittedUnknown();
    f.fault('save', 503);
    await b(page, 'Assign owning office').click();
    await b(page, 'Check recorded assignment').click();
    await expect(page.locator('#drawer-body')).toContainText('could not be verified');
    await expect(reason(page)).toHaveValue(raw);
    await expect(b(page, 'Assign owning office')).toBeDisabled();
    await expect(b(page, 'Compare current routing')).toBeEnabled();
    expect(f.current().office_id).toBeNull();
});

for (const issue of ['id', 'office_id', 'operation_id', 'denied']) {
    test('initial routing receipt clears private details on ' + issue, async ({ page }) => {
        const f = await fixture(page);
        await draft(page);
        f.fault('save', 503);
        await b(page, 'Assign owning office').click();
        if (issue === 'denied') f.fault('receipt', 403);
        else f.damage('receipt', value => ({ ...value, [issue]: id(99) }));
        await b(page, 'Check recorded assignment').click();
        await denied(page);
        expect(f.calls.filter(c => c.path.endsWith('/office/'))).toHaveLength(1);
    });
}
