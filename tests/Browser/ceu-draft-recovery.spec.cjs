const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture,id}=require('./support/ceu-draft-fixture.cjs');
const button=(page,name)=>page.getByRole('button',{name,exact:true});
const body=page=>page.locator('#drawer-body');
const mode=page=>page.getByLabel('CEU declaration',{exact:true});
const value=page=>page.getByLabel('Continuing education units (CEUs)',{exact:true});
async function draft(page,raw='0.000'){await mode(page).selectOption('fixed');await value(page).fill(raw);}
async function compare(page){await button(page,'Compare current CEU settings').click();await expect(button(page,'Use current source and keep my CEU draft')).toBeVisible();}
for(const kind of ['courses','sections']) {
    test(`${kind} unknown accepted save compares later CEUs without repeating the write or claiming an original receipt`,async({page})=>{
        const f=await fixture(page,kind);await draft(page);f.fault('save',503);await button(page,'Save CEU draft').click();
        await expect(body(page)).toContainText('The save result is unknown');await value(page).fill('0.00');await expect(body(page)).toContainText('The save result is unknown');await value(page).fill('0.000');await expect(button(page,'Save CEU draft')).toBeDisabled();await expect(button(page,'Review publication')).toBeHidden();
        f.change({mode:'fixed',ceu_milli:3500});f.fault('read',503);await button(page,'Compare current CEU settings').click();await expect(body(page)).not.toContainText('private CEU upstream');
        await button(page,'Retry CEU settings read').click();await expect(body(page)).toContainText('does not prove that the earlier interrupted save was accepted');
        await expect(page.getByRole('region',{name:'Current saved CEU settings'})).toContainText('3.5 CEUs');await expect(page.getByRole('region',{name:'Your unfinished CEU draft'})).toContainText('0.000 CEUs');
        await button(page,'Return to CEU draft').click();await expect(body(page)).toContainText('The save result is unknown');await expect(value(page)).toHaveValue('0.000');await expect(button(page,'Save CEU draft')).toBeDisabled();
        await compare(page);await button(page,'Replace CEU draft with current settings').click();await expect(value(page)).toHaveValue('3.5');await expect(button(page,'Review publication')).toBeVisible();
        expect(f.calls).toHaveLength(1);expect(f.calls[0].csrf).toBe('fictional-test-token');expect(f.errors).toEqual([]);expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    });
    test(`${kind} refused save preserves empty and raw inactive CEUs until explicit source adoption`,async({page})=>{
        const f=await fixture(page,kind,{reject:409});await draft(page,'2.500');await button(page,'Save CEU draft').click();await expect(value(page)).toHaveValue('2.500');
        await value(page).fill('');await mode(page).selectOption('none');await expect(body(page)).toContainText('Compare current settings before saving again');await compare(page);await expect(page.getByRole('region',{name:'Your unfinished CEU draft'})).toContainText('No CEUs');
        await expect(page.getByRole('region',{name:'Your unfinished CEU draft'})).toContainText('Not entered');await button(page,'Use current source and keep my CEU draft').click();
        await mode(page).selectOption('fixed');await expect(value(page)).toHaveValue('');await value(page).fill('0');await button(page,'Save CEU draft').click();
        await expect(button(page,'Review publication')).toBeVisible();expect(f.calls[1].data).toMatchObject({mode:'fixed',ceu_milli:0});
    });
    test(`${kind} initial read retries locally and leaves a separate safe record return`,async({page})=>{
        const f=await fixture(page,kind,{openingStatus:503});await expect(body(page)).toContainText('CEU settings could not be read');await expect(body(page)).not.toContainText('private CEU upstream');
        await button(page,'Retry CEU settings read').click();await expect(mode(page)).toHaveValue(kind==='courses'?'fixed':'inherit');expect(f.calls).toHaveLength(0);
        await button(page,'Back to record').click();await expect(page.locator('#drawer-title')).toHaveText(kind==='courses'?'Fictional Algebra':'MATH.101.A');
    });
    test(`${kind} in-flight save blocks native close, record return and workspace navigation`,async({page})=>{
        const f=await fixture(page,kind);await draft(page);const held=f.gate('save');await button(page,'Save CEU draft').click();await held.requested;
        await page.keyboard.press('Escape');await button(page,'Back to record').click();await page.locator('a.brand').dispatchEvent('click');await expect(page.locator('#record-drawer')).toBeVisible();
        await expect(value(page)).toBeDisabled();held.release();await expect(button(page,'Review publication')).toBeVisible();expect(f.calls).toHaveLength(1);
    });
    for(const phase of ['read','save'])for(const status of [403,404])test(`${kind} ${phase} denial ${status} clears private CEU controls`,async({page})=>{
        const f=await fixture(page,kind);await draft(page);f.fault(phase,status);await button(page,phase==='read'?'Compare current CEU settings':'Save CEU draft').click();
        await expect(body(page)).toContainText('Private workflow details have been cleared');await expect(body(page).locator('input,select')).toHaveCount(0);
        await button(page,'Back to record').click();await expect(page.locator('#drawer-title')).toHaveText(kind==='courses'?'Fictional Algebra':'MATH.101.A');
    });
    for(const status of [200,403])test(`${kind} retired read ${status} cannot restore or clear a newer declaration`,async({page})=>{
        const f=await fixture(page,kind);await draft(page);const held=f.gate('read');if(status===403)f.fault('read',403);
        await button(page,'Compare current CEU settings').click();await held.requested;await button(page,'Return to CEU draft').click();await value(page).fill('4.500');held.release();
        await expect(value(page)).toHaveValue('4.500');await expect(body(page)).not.toContainText('details have been cleared');
    });
}
for(const [kind,phase,change,index] of [
    ['courses','read',v=>({...v,mode:'inherit'})],['courses','read',v=>({...v,mode:'none',ceu_milli:0})],
    ['courses','save',v=>({...v,ceu_milli:1250})],['courses','save',v=>({...v,revision:'a'.repeat(64)})],
    ['sections','read',v=>({...v,course_continuing_education:{ceu_milli:'0'}})],['sections','read',v=>({...v,course_version_id:'invalid'})],
    ['sections','save',v=>({...v,course_continuing_education:{ceu_milli:null}})],['sections','save',v=>({...v,course_version_id:id(9)})],
].map((v,i)=>[...v,i]))test(`malformed ${kind} ${phase} binding ${index} clears private CEU work`,async({page})=>{
    const f=await fixture(page,kind);await draft(page);f.damage(phase,change);await button(page,phase==='read'?'Compare current CEU settings':'Save CEU draft').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');await expect(body(page).locator('input,select')).toHaveCount(0);
});
for(const [declaration,expected,index] of [[null,'Not recorded in this publication'],[{ceu_milli:null},'No CEUs'],[{ceu_milli:0},'0 CEUs']].map((v,i)=>[...v,i]))
test(`current inherited source distinguishes unknown, none and zero declaration ${index} without converting the draft`,async({page})=>{
    const f=await fixture(page,'sections');await draft(page,'0.000');await mode(page).selectOption('inherit');f.change({course_continuing_education:declaration,course_version_id:id(8)});
    await compare(page);await expect(body(page)).toContainText('Course declaration: '+expected);await button(page,'Use current source and keep my CEU draft').click();
    await expect(mode(page)).toHaveValue('inherit');await mode(page).selectOption('fixed');await expect(value(page)).toHaveValue('0.000');expect(f.calls).toHaveLength(0);
});
test('CEU zero, inactive raw value and separate no-declaration modes support narrow keyboard completion',async({page})=>{
    const f=await fixture(page,'sections');await draft(page,'0.000');await mode(page).selectOption('none');await compare(page);await button(page,'Use current source and keep my CEU draft').click();
    await mode(page).selectOption('fixed');await expect(value(page)).toHaveValue('0.000');await page.setViewportSize({width:320,height:900});
    expect((await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);await page.screenshot({path:'/tmp/etsis-ceu-draft-recovery-phone.png'});
    await page.addStyleTag({content:'html{font-size:200% !important}'});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await button(page,'Save CEU draft').focus();await page.keyboard.press('Enter');await expect(button(page,'Review publication')).toBeVisible();expect(f.calls[0].data).toMatchObject({mode:'fixed',ceu_milli:0});
});
for(const phase of ['read','save'])test(`sign-in expiry during CEU ${phase} removes private work through the existing login redirect`,async({page})=>{
    const f=await fixture(page);await draft(page);f.fault(phase,401);await button(page,phase==='read'?'Compare current CEU settings':'Save CEU draft').click();await expect(page).toHaveURL(/\/login\//);await expect(page.locator('#drawer-body input')).toHaveCount(0);
});
test('reattached earlier CEU form cannot submit after verified source comparison',async({page})=>{
    const f=await fixture(page);await draft(page);await page.evaluate(()=>{window.oldCeuForm=document.querySelector('#drawer-body form');});await compare(page);await button(page,'Use current source and keep my CEU draft').click();await value(page).fill('3.500');
    await page.evaluate(()=>{document.querySelector('#drawer-body').append(window.oldCeuForm);window.oldCeuForm.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));window.oldCeuForm.remove();delete window.oldCeuForm;});
    expect(f.calls).toHaveLength(0);await expect(value(page)).toHaveValue('3.500');
});


test('unbound CEU comparison labels draft inheritance and retains an empty inactive value',async({page})=>{
    const f=await fixture(page,'sections',{unbound:true});await expect(mode(page)).toHaveValue('inherit');await compare(page);
    await expect(page.getByRole('region',{name:'Current saved CEU settings'})).toContainText('Use the course draft declaration');
    await expect(page.getByRole('region',{name:'Your unfinished CEU draft'})).toContainText('Use the course draft declaration');
    await button(page,'Use current source and keep my CEU draft').click();await draft(page,'');await expect(value(page)).toHaveValue('');expect(f.calls).toHaveLength(0);
});
