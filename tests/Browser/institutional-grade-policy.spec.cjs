const {test,expect}=require('@playwright/test');
const AxeBuilder=require('@axe-core/playwright').default;
const {fixture,fill,review,exact,workspaceTool}=require('./support/grade-comparison-policy-fixture.cjs');
const body=page=>page.locator('#drawer-body');
const button=(page,name)=>page.getByRole('button',{name,exact:true});
const reason=page=>page.getByLabel('Reason for policy publication',{exact:true});

test('institutional policy preserves raw zero and false drafts through review and fresh sources with accessible narrow keyboard controls',async({page})=>{
    const f=await fixture(page);await fill(page);await review(page);
    await expect(body(page).locator('img')).toHaveCount(0);
    await button(page,'Revise policy').click();await expect(reason(page)).toHaveValue('  Fictional publication <img src=x onerror=alert(1)>  ');
    await page.getByLabel('Rounding rule',{exact:true}).selectOption('none');
    await button(page,'Refresh policy source').click();await expect(reason(page)).toHaveValue('  Fictional publication <img src=x onerror=alert(1)>  ');
    await page.getByLabel('Rounding rule',{exact:true}).selectOption('half_even');
    await expect(page.getByLabel('Decimal places',{exact:true})).toHaveValue('0');await expect(page.getByLabel('Cap comparison at 100%',{exact:true})).not.toBeChecked();
    await page.setViewportSize({width:320,height:900});
    expect((await new AxeBuilder({page}).withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations.map(v=>v.id)).toEqual([]);
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await page.screenshot({path:'/tmp/etsis-comparison-policy-phone.png'});
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%';});
    expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
    await button(page,'Review institutional policy').focus();await page.keyboard.press('Enter');await button(page,'Publish comparison policy').focus();await page.keyboard.press('Enter');
    await expect(body(page)).toContainText('Original publication: version 1');expect(f.errors).toEqual([]);
    const command=f.calls.find(c=>c.path.endsWith('/publish/'));expect(command.body.rules).toEqual({rounding:'half_even',decimal_places:0,cap_at_hundred:false});expect(command.body.reason).toBe('Fictional publication <img src=x onerror=alert(1)>');
    expect(command.csrf).toBe('fictional-test-token');expect(await page.evaluate(()=>localStorage.length+sessionStorage.length)).toBe(0);
    await button(page,'Back to students').click();await expect(page.locator('#record-drawer')).not.toBeVisible();
});

test('accepted publication retries exactly across a later policy and separates a failed current read from the original receipt',async({page})=>{
    const f=await fixture(page);await fill(page);await review(page);f.fault('publish',503);
    await button(page,'Publish comparison policy').click();await expect(button(page,'Retry original request')).toBeEnabled();
    await expect(button(page,'Revise policy')).toBeDisabled();await page.keyboard.press('Escape');await expect(page.locator('#record-drawer')).toBeVisible();
    await expect(body(page)).not.toContainText('private upstream secret');f.publish(exact);const later=f.source();
    await button(page,'Retry original request').click();await expect(body(page)).toContainText('Original publication: version 1');
    expect(f.source()).toEqual(later);const commands=f.calls.filter(c=>c.path.endsWith('/publish/'));expect(commands).toHaveLength(2);expect(commands[0]).toEqual(commands[1]);
    f.fault('source',503);await button(page,'Open current policy').click();await expect(body(page)).toContainText('Retry this read separately');
    await button(page,'Show original publication receipt').click();await expect(body(page)).toContainText('Original publication: version 1');
    await button(page,'Open current policy').click();await expect(body(page)).toContainText('Current publication: Version 2');await expect(reason(page)).toHaveValue('');
    expect(f.calls.filter(c=>c.path.endsWith('/publish/'))).toHaveLength(2);
});

for(const phase of ['source','review'])test(`${phase} transient read retries locally without clearing the desired draft`,async({page})=>{
    const f=await fixture(page);await fill(page,'  Fictional desired raw reason  ');f.fault(phase,503);
    await button(page,phase==='source'?'Refresh policy source':'Review institutional policy').click();
    await expect(body(page)).not.toContainText('private upstream secret');await button(page,phase==='source'?'Retry policy read':'Retry policy review').click();
    if(phase==='review')await button(page,'Revise policy').click();
    await expect(reason(page)).toHaveValue('  Fictional desired raw reason  ');await expect(page.getByLabel('Decimal places',{exact:true})).toHaveValue('0');
});

for(const phase of ['review','publish'])test(`${phase} definite refusal requires refreshed source and a new reviewed proof`,async({page})=>{
    const f=await fixture(page);await fill(page);if(phase==='publish')await review(page);f.fault(phase,409);
    await button(page,phase==='review'?'Review institutional policy':'Publish comparison policy').click();
    await expect(body(page)).toContainText(phase==='review'?'Refresh its source and review again':'This review is no longer current');await button(page,'Refresh policy source').click();await expect(reason(page)).toHaveValue('  Fictional publication <img src=x onerror=alert(1)>  ');
    await review(page);await button(page,'Publish comparison policy').click();await expect(body(page)).toContainText('Original publication');
    const reviews=f.calls.filter(c=>c.path.endsWith('/review/'));expect(reviews).toHaveLength(2);
});

test('empty reason stays empty after source refresh and replacement explicitly resets the draft',async({page})=>{
    const f=await fixture(page);await fill(page,'');f.publish(exact);await button(page,'Refresh policy source').click();await expect(reason(page)).toHaveValue('');
    await expect(page.getByLabel('Rounding rule',{exact:true})).toHaveValue('half_even');await fill(page);await button(page,'Replace draft with current policy').click();
    await expect(reason(page)).toHaveValue('');await expect(page.getByLabel('Rounding rule',{exact:true})).toHaveValue('none');expect(f.calls.some(c=>c.path.endsWith('/publish/'))).toBe(false);
});

for(const [phase,damage,index] of [
    ['source',v=>({...v,version:-1})],['source',v=>({...v,publication_id:'private-invalid'})],['source',v=>({...v,rules:{...exact,cap_at_hundred:true}})],
    ['source',v=>({...v,rules:{...exact,decimal_places:0}})],['source',v=>({...v,rules:{...exact,rounding:'invalid'}})],
    ['review',v=>({...v,version:v.version+1})],['review',v=>({...v,publication_id:'invalid'})],['review',v=>({...v,rules:{...v.rules,decimal_places:2}})],
    ['review',v=>({...v,reason:'altered private reason'})],['review',v=>({...v,review_token:''})],['review',v=>({...v,review_token:'x'.repeat(8193)})],
    ['publish',v=>({...v,version:v.version+1})],['publish',v=>({...v,publication_id:'00000000000000000000000000'})],['publish',v=>({...v,status:'draft'})],
].map(([phase,damage],i)=>[phase,damage,i]))test(`malformed ${phase} binding ${index} clears private draft and proof`,async({page})=>{
    const f=await fixture(page);await fill(page);if(phase==='publish')await review(page);f.damage(phase,damage);
    await button(page,phase==='source'?'Refresh policy source':phase==='review'?'Review institutional policy':'Publish comparison policy').click();
    await expect(body(page)).toContainText('Private workflow details have been cleared');
    await expect(body(page)).not.toContainText('Fictional publication');await expect(body(page).locator('textarea,select')).toHaveCount(0);
    await button(page,'Back to students').click();await workspaceTool(page,'Publish institutional grade comparison policy');await expect(reason(page)).toHaveValue('');
});

for(const phase of ['source','review','publish'])for(const status of [401,403,404])test(`${phase} denial ${status} clears private draft and leaves a fresh opening empty`,async({page})=>{
    const f=await fixture(page);await fill(page);if(phase==='publish')await review(page);f.fault(phase,status);
    await button(page,phase==='source'?'Refresh policy source':phase==='review'?'Review institutional policy':'Publish comparison policy').click();
    if(status===401) {
        await expect(page).toHaveURL(/\/login\//);await expect(page.locator('body')).not.toContainText('Fictional publication');
        await page.goto('/admin/workspace/students/');
    } else {
        await expect(body(page)).toContainText('Private workflow details have been cleared');await expect(body(page)).not.toContainText('Fictional publication');
        await button(page,'Back to students').click();
    }
    await workspaceTool(page,'Publish institutional grade comparison policy');await expect(reason(page)).toHaveValue('');
});

for(const status of [200,403])test(`retired source ${status} cannot replace or clear a newer private draft`,async({page})=>{
    const f=await fixture(page);await fill(page);const gate=f.gate('source');if(status===403)f.fault('source',403);
    await button(page,'Refresh policy source').click();await gate.arrived;
    await button(page,'Back to students').click();await workspaceTool(page,'Publish institutional grade comparison policy');await fill(page,'Fictional newest private draft');gate.release();
    await expect(reason(page)).toHaveValue('Fictional newest private draft');await expect(body(page)).not.toContainText('details have been cleared');
});

test('retired review and reattached submit controls cannot publish or restore an earlier instruction',async({page})=>{
    const f=await fixture(page);await fill(page);await page.evaluate(()=>{window.oldPolicyForm=document.querySelector('#drawer-body form');});
    const gate=f.gate('review');await button(page,'Review institutional policy').click();await gate.arrived;
    await button(page,'Revise policy').click();await fill(page,'Fictional newer reason');gate.release();
    await page.evaluate(()=>{document.querySelector('#drawer-body').append(window.oldPolicyForm);window.oldPolicyForm.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));window.oldPolicyForm.remove();delete window.oldPolicyForm;});
    await expect(reason(page)).toHaveValue('Fictional newer reason');expect(f.calls.filter(c=>c.path.endsWith('/review/'))).toHaveLength(1);
    await review(page);await expect(body(page)).toContainText('Fictional newer reason');expect(f.calls.some(c=>c.path.endsWith('/publish/'))).toBe(false);
});

test('pending publication locks native close and workspace navigation until the exact result is recovered',async({page})=>{
    const f=await fixture(page);await fill(page);await review(page);const gate=f.gate('publish');
    await button(page,'Publish comparison policy').click();await gate.arrived;await page.keyboard.press('Escape');
    await page.locator('a.brand').dispatchEvent('click');await expect(page.locator('#record-drawer')).toBeVisible();
    await expect(button(page,'Revise policy')).toBeDisabled();gate.release();await expect(body(page)).toContainText('Original publication: version 1');
    expect(f.calls.filter(c=>c.path.endsWith('/publish/'))).toHaveLength(1);
});

for (const issue of ['different reference', 'invalid rules', 'lost permission']) {
    test('saved comparison policy lookup clears private details after ' + issue, async ({ page }) => {
        const f = await fixture(page);
        await fill(page, 'Fictional unfinished change');
        const saved = f.publish(exact);
        await page.route('**/grade-comparison-policy/receipt/', route => issue === 'lost permission'
            ? route.fulfill({ status: 403, json: {} })
            : route.fulfill({ json: { ...saved, status: 'published',
                ...(issue === 'different reference' ? { publication_id: '0'.repeat(25) + '9' }
                    : { rules: { ...exact, rounding: 'half_up' } }) } }));
        await button(page, 'Find a saved comparison policy').click();
        await page.getByLabel('Comparison publication reference').fill(saved.publication_id);
        await button(page, 'Check saved comparison policy').click();
        await expect(button(page, 'Return to policy draft')).toHaveCount(0);
        await expect(body(page)).not.toContainText('Fictional unfinished change');
        await expect(body(page)).not.toContainText('Original publication: version');
        await expect(body(page)).not.toContainText(saved.publication_id);
        expect(f.calls.some(call => call.path.endsWith('/publish/'))).toBe(false);
        expect(f.errors).toEqual([]);
    });
}
