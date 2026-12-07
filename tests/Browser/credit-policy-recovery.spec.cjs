const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture}=require('./support/credit-policy-fixture.cjs');
const button=(page,name)=>page.getByRole('button',{name,exact:true});
const body=page=>page.locator('#drawer-body');
async function draft(page,kind,value='4.500') {
    if(kind==='courses')await page.getByLabel('Default academic credits',{exact:true}).fill(value);
    else {await page.getByLabel('Use the retained course default',{exact:true}).uncheck();await page.getByLabel('Default credits for this offering',{exact:true}).fill(value);}
}
const valueInput=(page,kind)=>page.getByLabel(kind==='courses'?'Default academic credits':'Default credits for this offering',{exact:true});
async function compare(page){await button(page,'Compare current credit settings').click();await expect(button(page,'Use current source and keep my credit draft')).toBeVisible();}

for(const kind of ['courses','sections']) {
    test(`${kind} unknown accepted save compares a later edit without repeating the write or inventing an original receipt`,async({page})=>{
        const f=await fixture(page,kind);await draft(page,kind);f.fault('save',503);await button(page,'Save credit draft').click();
        await expect(body(page)).toContainText('The save result is unknown');await expect(button(page,'Save credit draft')).toBeDisabled();await expect(button(page,'Review publication')).toBeHidden();
        f.change(kind==='courses'?{credits_milli:5000}:{offering_credits_milli:5000,student_selectable:false});
        f.fault('read',503);await button(page,'Compare current credit settings').click();await expect(body(page)).not.toContainText('private credit upstream');
        await button(page,'Retry credit settings read').click();await expect(body(page)).toContainText('does not prove that the earlier interrupted save was accepted');
        await expect(page.getByRole('region',{name:'Current saved credit settings'})).toContainText('5');await expect(page.getByRole('region',{name:'Your unfinished credit draft'})).toContainText('4.500');
        await button(page,'Return to credit draft').click();await expect(valueInput(page,kind)).toHaveValue('4.500');await expect(button(page,'Save credit draft')).toBeDisabled();
        await compare(page);await button(page,'Replace credit draft with current settings').click();await expect(valueInput(page,kind)).toHaveValue('5');await expect(button(page,'Review publication')).toBeVisible();
        expect(f.calls).toHaveLength(1);expect(f.calls[0].csrf).toBe('fictional-test-token');expect(f.errors).toEqual([]);
        expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    });
    test(`${kind} refused save retains raw and empty values until explicit source adoption obtains a fresh revision`,async({page})=>{
        const f=await fixture(page,kind,{reject:409});await draft(page,kind);await button(page,'Save credit draft').click();
        await expect(valueInput(page,kind)).toHaveValue('4.500');await expect(button(page,'Save credit draft')).toBeDisabled();
        await valueInput(page,kind).fill('');await compare(page);await expect(page.getByRole('region',{name:'Your unfinished credit draft'})).toContainText('Not entered');
        await button(page,'Use current source and keep my credit draft').click();await expect(valueInput(page,kind)).toHaveValue('');
        await valueInput(page,kind).fill('3.500');await button(page,'Save credit draft').click();await expect(button(page,'Review publication')).toBeVisible();expect(f.calls).toHaveLength(2);
    });
    test(`${kind} save locks native close and record return only while the request is in flight`,async({page})=>{
        const f=await fixture(page,kind);await draft(page,kind);const held=f.gate('save');await button(page,'Save credit draft').click();await held.requested;
        await page.keyboard.press('Escape');await button(page,'Back to record').click();await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('a.brand').dispatchEvent('click');held.release();await expect(button(page,'Review publication')).toBeVisible();expect(f.calls).toHaveLength(1);
        await button(page,'Back to record').click();await expect(page.locator('#drawer-title')).toHaveText(kind==='courses'?'Fictional Algebra':'MATH.101.A');
    });
    for(const phase of ['read','save'])for(const status of [403,404])test(`${kind} ${phase} denial ${status} clears private fields and allows a safe record return`,async({page})=>{
        const f=await fixture(page,kind);await draft(page,kind);f.fault(phase,status);
        await button(page,phase==='read'?'Compare current credit settings':'Save credit draft').click();await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page).locator('input,select')).toHaveCount(0);await button(page,'Back to record').click();await expect(page.locator('#drawer-title')).toHaveText(kind==='courses'?'Fictional Algebra':'MATH.101.A');
    });
    for(const status of [200,403])test(`${kind} retired current read ${status} cannot restore or clear a returned draft`,async({page})=>{
        const f=await fixture(page,kind);await draft(page,kind);const held=f.gate('read');
        if(status===403)f.fault('read',403);
        await button(page,'Compare current credit settings').click();await held.requested;
        await button(page,'Return to credit draft').click();await valueInput(page,kind).fill('3.500');held.release();
        await expect(valueInput(page,kind)).toHaveValue('3.500');await expect(body(page)).not.toContainText('details have been cleared');
    });
}

test('course inactive ranges and explicit zero survive source comparison with narrow keyboard access',async({page})=>{
    const f=await fixture(page);await page.getByLabel('Minimum academic credits',{exact:true}).fill('0.000');await page.getByLabel('Maximum academic credits',{exact:true}).fill('0.500');
    await page.getByLabel('Credit increment',{exact:true}).fill('0.125');await page.getByLabel('Course credit rule',{exact:true}).selectOption('fixed');await valueInput(page,'courses').fill('0');
    await compare(page);await button(page,'Use current source and keep my credit draft').click();await page.getByLabel('Course credit rule',{exact:true}).selectOption('range');
    await expect(page.getByLabel('Minimum academic credits',{exact:true})).toHaveValue('0.000');await expect(page.getByLabel('Credit increment',{exact:true})).toHaveValue('0.125');
    await page.setViewportSize({width:320,height:900});expect((await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    await page.screenshot({path:'/tmp/etsis-credit-recovery-phone.png'});await page.addStyleTag({content:'html{font-size:200% !important}'});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await button(page,'Save credit draft').focus();await page.keyboard.press('Enter');await expect(button(page,'Review publication')).toBeVisible();expect(f.calls[0].data).toMatchObject({credits_milli:0,minimum_milli:0,maximum_milli:500,increment_milli:125});
});


for(const [kind,phase,change,index] of [
    ['courses','read',v=>({...v,revision:'invalid'})],
    ['courses','read',v=>({...v,credit_policy:{minimum_milli:1000,maximum_milli:6000,increment_milli:0}})],
    ['courses','save',v=>({...v,credits_milli:3000})],
    ['courses','save',v=>({...v,revision:'a'.repeat(64)})],
    ['sections','read',v=>({...v,student_selectable:'false'})],
    ['sections','read',v=>({...v,course_version_id:'private-invalid'})],
    ['sections','save',v=>({...v,course_version_id:'00000000000000000000000009'})],
    ['sections','save',v=>({...v,student_selectable:true})],
].map((v,i)=>[...v,i]))test(`malformed ${kind} ${phase} binding ${index} clears private work`,async({page})=>{
    const f=await fixture(page,kind);await draft(page,kind);f.damage(phase,change);await button(page,phase==='read'?'Compare current credit settings':'Save credit draft').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');await expect(body(page).locator('input,select')).toHaveCount(0);
});

test('offering inactive default and unchecked student choice survive a changed retained-course context without implicit conversion',async({page})=>{
    const f=await fixture(page,'sections');await draft(page,'sections','2.500');await page.getByLabel('Use the retained course default',{exact:true}).check();
    f.change({credits_milli:3000,course_version_id:'00000000000000000000000007',credit_policy:{minimum_milli:3000,maximum_milli:6000,increment_milli:1000}});
    await compare(page);await button(page,'Use current source and keep my credit draft').click();
    await expect(page.getByLabel('Default credits for this offering',{exact:true})).toHaveValue('2.500');await expect(page.getByLabel('Use the retained course default',{exact:true})).toBeChecked();
    await page.getByLabel('Use the retained course default',{exact:true}).uncheck();await button(page,'Save credit draft').click();
    await expect(body(page)).toContainText('Use an aligned credit minimum');expect(f.calls).toHaveLength(0);
    await valueInput(page,'sections').fill('4');await button(page,'Save credit draft').click();await expect(button(page,'Review publication')).toBeVisible();expect(f.calls[0].data.student_selectable).toBe(false);
});

for(const phase of ['read','save'])test(`sign-in expiry during ${phase} removes private credit work through the existing login redirect`,async({page})=>{
    const f=await fixture(page);await draft(page,'courses');f.fault(phase,401);await button(page,phase==='read'?'Compare current credit settings':'Save credit draft').click();
    await expect(page).toHaveURL(/\/login\//);await expect(page.locator('#drawer-body input')).toHaveCount(0);
});

test('reattached earlier credit form cannot resubmit after current-source comparison',async({page})=>{
    const f=await fixture(page);await draft(page,'courses');await page.evaluate(()=>{window.oldCreditForm=document.querySelector('#drawer-body form');});
    await compare(page);await button(page,'Use current source and keep my credit draft').click();await valueInput(page,'courses').fill('5');
    await page.evaluate(()=>{document.querySelector('#drawer-body').append(window.oldCreditForm);window.oldCreditForm.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));window.oldCreditForm.remove();delete window.oldCreditForm;});
    expect(f.calls).toHaveLength(0);await expect(valueInput(page,'courses')).toHaveValue('5');
});
