const {test,expect} = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {fixture,ownerFixture,openRequest,arrangement,id,drawer} = require('./support/payment-plan-fixture.cjs');
const button = (page,name) => drawer(page).getByRole('button',{name,exact:true});
const reason = '  Fictional confidential installment evidence.\nRetain both lines.  ';
const reasonField = page => drawer(page).getByLabel(/Reason for this payment plan decision|Explanation for the student/);
const stage = kind => kind === 'new' || kind === 'edit' ? 'template' : kind === 'assignment' ? 'assignment' : 'bill';
async function setup(page,kind) {
    const s = await fixture(page);
    if (['new','edit'].includes(kind)) {
        await button(page,'Payment plan templates').click(); await button(page,kind === 'new' ? 'Create payment plan template' : 'Edit payment plan template').click();
        await drawer(page).getByLabel('Plan name',{exact:false}).fill('Fictional retained installment policy');
        await drawer(page).getByLabel('Installment percentage',{exact:false}).first().fill('33.33');
        await drawer(page).getByLabel('Installment percentage',{exact:false}).last().fill('66.67');
    } else if (kind === 'assignment') {
        await button(page,'Tuition schedules').click(); await button(page,'Set schedule payment plan default').click();
        await drawer(page).getByLabel('Payment plan template',{exact:true}).selectOption(id(3));
    } else {
        if (kind === 'cancel') s.active = true;
        await openRequest(page);
        if (kind === 'plan') {
            await arrangement(page);
            await drawer(page).getByLabel('Installment amount',{exact:false}).first().fill('100.00');
            await drawer(page).getByLabel('Installment amount',{exact:false}).last().fill('200.00');
        } else await button(page,kind === 'cancel' ? 'Cancel payment plan' : 'Decline payment plan request').click();
    }
    await reasonField(page).fill(reason); return s;
}
async function review(page) {await button(page,'Review payment plan decision').click();await expect(button(page,'Confirm payment plan decision')).toBeVisible();}
for (const kind of ['new','edit','assignment','plan','cancel','decline']) {
    for (const accepted of [false,true]) test(`${kind} retains its original proof through ${accepted ? 'accepted-command current-read refusal' : 'unknown confirmation'} and guarded exits`,async ({page}) => {
        const s = await setup(page,kind); await review(page);
        s.faults[accepted ? stage(kind) : 'commit'] = accepted ? 409 : 503;
        await button(page,'Confirm payment plan decision').click(); const retry = button(page,'Retry original request'); await expect(retry).toBeEnabled();
        await expect(reasonField(page)).toBeDisabled(); await expect(button(page,'Refresh payment plan details')).toBeDisabled();
        await expect(button(page,'Review payment plan decision')).toBeDisabled();
        await page.keyboard.press('Escape'); await page.getByRole('button',{name:'Close record',exact:true}).click();
        await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('[data-workspace="people"]').first().dispatchEvent('click'); await expect(retry).toBeVisible();
        await expect(drawer(page)).not.toContainText('private upstream');
        s.faults = {}; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
        const commits = s.calls.filter(c => c.stage === 'commit'); expect(commits).toHaveLength(2); expect(commits[1].data).toEqual(commits[0].data);
        expect(commits.every(c => c.csrf === 'fictional-test-token')).toBe(true); expect(s.errors).toEqual([]);
    });
    test(`${kind} preserves its refused raw draft through unavailable refresh before a fresh review`,async ({page}) => {
        const s = await setup(page,kind); await review(page); s.faults.commit = 409;
        await button(page,'Confirm payment plan decision').click(); await expect(button(page,'Confirm payment plan decision')).toBeDisabled();
        s.faults[kind === 'new' ? 'list' : stage(kind)] = 503;
        await button(page,'Refresh payment plan details').click(); await expect(button(page,'Refresh payment plan details')).toBeEnabled();
        await expect(reasonField(page)).toHaveValue(reason); await expect(button(page,'Review payment plan decision')).toBeDisabled();
        s.faults = {}; s.template.version++; s.version++;
        await button(page,'Refresh payment plan details').click(); await expect(button(page,'Review payment plan decision')).toBeEnabled();
        await expect(reasonField(page)).toHaveValue(reason);
        if (kind === 'plan') {
            await expect(drawer(page).getByLabel('Installment amount',{exact:false}).first()).toHaveValue('100.00');
            await expect(drawer(page).getByLabel('Installment amount',{exact:false}).last()).toHaveValue('200.00');
        }
        if (kind === 'assignment') await expect(drawer(page).getByLabel('Payment plan template',{exact:true})).toHaveValue(id(3));
        if (['new','edit'].includes(kind)) await expect(drawer(page).getByLabel('Installment percentage',{exact:false}).first()).toHaveValue('33.33');
        await review(page); await button(page,'Confirm payment plan decision').click(); await expect(button(page,'Confirm payment plan decision')).toHaveCount(0);
        const commits = s.calls.filter(c => c.stage === 'commit'); expect(commits[1].data).not.toEqual(commits[0].data); expect(s.errors).toEqual([]);
    });
    test(`${kind} clears private inputs and obsolete proof when the required current source is denied`,async ({page}) => {
        const s = await setup(page,kind); await review(page); s.faults[stage(kind)] = 403;
        await button(page,'Confirm payment plan decision').click(); await expect(drawer(page).getByRole('alert')).toBeFocused();
        await expect(drawer(page).locator('input,textarea,select')).toHaveCount(0); await expect(drawer(page)).not.toContainText('confidential installment');
        await expect(button(page,'Retry original request')).toHaveCount(0); expect(s.errors).toEqual([]);
    });
}
test('an unavailable quote retains custom raw rows and can be deliberately loaded again',async ({page}) => {
    const s = await setup(page,'plan'); s.faults.quote = 503; await button(page,'Load current eligible charges').click();
    await expect(drawer(page)).toContainText('Payment plan details could not be read');
    await expect(drawer(page).getByLabel('Installment amount',{exact:false}).first()).toHaveValue('100.00');
    s.faults = {}; await button(page,'Load current eligible charges').click();
    await expect(drawer(page).getByLabel('Installment amount',{exact:false}).first()).toHaveValue('150'); expect(s.errors).toEqual([]);
});
for (const source of ['bill','quote']) test(`a foreign ${source} clears private arrangement work`,async ({page}) => {
    const s = await setup(page,'plan'); await review(page); s.alter[source] = r => source === 'bill' ? {...r,bill_id:id(99)} : {...r,definition:{...r.definition,bill_id:id(99)}};
    await button(page,source === 'bill' ? 'Refresh payment plan details' : 'Load current eligible charges').click();
    await expect(drawer(page)).toContainText('Private workflow details have been cleared'); await expect(drawer(page).locator('textarea')).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('payment-plan confirmation recovery reflows at 320px with measured doubled text and keyboard retry',async ({page}) => {
    const s = await setup(page,'plan'); await review(page); s.faults.bill = 409; await button(page,'Confirm payment plan decision').click();
    const retry = button(page,'Retry original request'); await expect(retry).toBeEnabled();
    const size = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize)); await page.setViewportSize({width:320,height:1000});
    await page.locator('html').evaluate(el => el.style.setProperty('font-size','200%','important'));
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({page}).include('#record-drawer').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    expect(await drawer(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await retry.scrollIntoViewIfNeeded(); await page.screenshot({path:'/tmp/etsis-payment-plan-recovery-phone.png'});
    s.faults = {}; await retry.press('Enter'); await expect(drawer(page)).toContainText('Accepted'); expect(s.errors).toEqual([]);
});
test('a declined request cannot silently retarget a retained arrangement draft during refresh',async ({page}) => {
    const s = await setup(page,'plan'); await review(page); s.faults.commit = 409; await button(page,'Confirm payment plan decision').click();
    s.faults = {}; s.status = 'declined'; await button(page,'Refresh payment plan details').click();
    await expect(button(page,'Review payment plan decision')).toBeDisabled(); await expect(reasonField(page)).toHaveValue(reason); expect(s.errors).toEqual([]);
});

const modal = page => page.locator('#campus-dialog-body');
const ownerButton = (page,name) => modal(page).getByRole('button',{name,exact:true});
const note = '  Fictional private request.\nRetain every working line.  ';
async function ownerDraft(page) {
    const s = await ownerFixture(page); await ownerButton(page,'Request a payment plan').click();
    await modal(page).getByLabel('Preferred first payment date',{exact:true}).fill('2026-08-31');
    await modal(page).getByLabel('Note for the finance team',{exact:true}).fill(note); return s;
}
for (const accepted of [false,true]) test(`owner request retains its exact instruction through ${accepted ? 'required current-read conflict' : 'unknown submission'} and protected modal exits`,async ({page}) => {
    const s = await ownerDraft(page);
    if (accepted) s.afterRequest = () => {s.faults.bill = 409;}; else s.faults.request = 503;
    await ownerButton(page,'Send payment plan request').click(); const retry = ownerButton(page,'Retry original request'); await expect(retry).toBeEnabled();
    await expect(modal(page).getByLabel('Note for the finance team',{exact:true})).toBeDisabled();
    await expect(ownerButton(page,'Refresh payment plan details')).toBeDisabled();
    await page.keyboard.press('Escape'); await page.locator('#campus-dialog [data-bs-dismiss="modal"]').click();
    await expect(page.locator('#campus-dialog')).toBeVisible();
    if (accepted) s.request = {...s.request,status:'declined',decision_note:'Fictional later shared decision.'};
    s.faults = {}; await retry.press('Enter'); await expect(retry).toHaveCount(0);
    await expect(modal(page)).toContainText(accepted ? 'Declined' : 'Awaiting staff review');
    const requests = s.calls.filter(c => c.stage === 'request'); expect(requests).toHaveLength(2); expect(requests[1].data).toEqual(requests[0].data);
    expect(requests[0].data.note).toBe(note); expect(s.errors).toEqual([]);
});
test('a refused owner request retains raw preferences through failed refresh and obtains a fresh operation',async ({page}) => {
    const s = await ownerDraft(page); s.faults.request = 409; await ownerButton(page,'Send payment plan request').click();
    await expect(ownerButton(page,'Send payment plan request')).toBeDisabled(); s.faults.bill = 503;
    await ownerButton(page,'Refresh payment plan details').click(); await expect(modal(page).getByLabel('Note for the finance team',{exact:true})).toHaveValue(note);
    s.faults = {}; await ownerButton(page,'Refresh payment plan details').click();
    await expect(modal(page).getByLabel('Note for the finance team',{exact:true})).toHaveValue(note);
    await ownerButton(page,'Send payment plan request').click(); await expect(modal(page)).toContainText('Awaiting staff review');
    const requests = s.calls.filter(c => c.stage === 'request'); expect(requests[1].data.operation_id).not.toBe(requests[0].data.operation_id);
    expect(requests[1].data.note).toBe(note); expect(s.errors).toEqual([]);
});
for (const source of ['bill','request']) test(`denied owner ${source} clears private request inputs and proof`,async ({page}) => {
    const s = await ownerDraft(page);
    if (source === 'bill') s.afterRequest = () => {s.faults.bill = 403;}; else s.faults.request = 403;
    await ownerButton(page,'Send payment plan request').click(); await expect(modal(page).getByRole('alert')).toBeFocused();
    await expect(modal(page).locator('input,textarea,select')).toHaveCount(0); await expect(ownerButton(page,'Retry original request')).toHaveCount(0);
    await expect(modal(page)).not.toContainText('private request.'); expect(s.errors).toEqual([]);
});
test('a held owner current read cannot restore a closed record and its previous buttons stay retired',async ({page}) => {
    const s = await ownerFixture(page); const old = await ownerButton(page,'Request a payment plan').elementHandle();
    let release; s.gates.bill = new Promise(resolve => {release = resolve;}); await old.click();
    await ownerButton(page,'Back').click(); await page.locator('#campus-dialog [data-bs-dismiss="modal"]').click();
    release(); await expect(page.locator('#campus-dialog')).toBeHidden();
    const count = s.calls.length; await old.evaluate(el => {document.body.append(el);el.click();}); expect(s.calls).toHaveLength(count); expect(s.errors).toEqual([]);
});
test('owner request recovery has keyboard access and 320px doubled-text reflow',async ({page}) => {
    const s = await ownerDraft(page); s.afterRequest = () => {s.faults.bill = 409;}; await ownerButton(page,'Send payment plan request').click();
    const retry = ownerButton(page,'Retry original request'); await expect(retry).toBeEnabled(); const size = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.setViewportSize({width:320,height:1000}); await page.locator('html').evaluate(el => el.style.setProperty('font-size','200%','important'));
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({page}).include('#campus-dialog').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    expect(await modal(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await retry.scrollIntoViewIfNeeded(); await page.screenshot({path:'/tmp/etsis-payment-plan-request-phone.png'});
    s.faults = {}; await retry.press('Enter'); await expect(modal(page)).toContainText('Awaiting staff review'); expect(s.errors).toEqual([]);
});

for (const owner of [false,true]) test(`${owner ? 'owner' : 'staff'} has a local initial-record retry without an upstream diagnostic`,async ({page}) => {
    let s;
    if (owner) s = await ownerFixture(page,s => {s.faults.bill = 503;});
    else {s = await fixture(page);s.faults.bill = 503;await openRequest(page);}
    const scope = owner ? modal(page) : drawer(page), retry = scope.getByRole('button',{name:'Retry payment plan details',exact:true});
    await expect(retry).toBeEnabled(); await expect(scope.getByRole('alert')).toBeFocused(); await expect(scope).not.toContainText('upstream');
    s.faults = {}; await retry.press('Enter'); await expect(retry).toHaveCount(0); await expect(scope).toContainText('Fictional Student');
    await expect(scope.getByRole('heading',{name:'Fictional Student · Fictional August',exact:true})).toBeFocused(); expect(s.errors).toEqual([]);
});
test('an invalid quote date clears private work before rendering installments',async ({page}) => {
    const s = await setup(page,'plan'); s.alter.quote = r => ({...r,definition:{...r.definition,
        installments:[{due_on:'2026-02-31',minor:30000}]}});
    await button(page,'Load current eligible charges').click(); await expect(drawer(page)).toContainText('Private workflow details have been cleared');
    await expect(drawer(page).locator('input,textarea')).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('a removed installment control cannot remove another row when reattached',async ({page}) => {
    const s = await setup(page,'plan'), old = await button(page,'Remove installment').first().elementHandle(); await old.click();
    await expect(drawer(page).getByLabel('Installment amount',{exact:false})).toHaveCount(1);
    await old.evaluate(el => {document.getElementById('drawer-body').append(el);el.click();});
    await expect(drawer(page).getByLabel('Installment amount',{exact:false})).toHaveCount(1);
    await expect(drawer(page).getByLabel('Installment amount',{exact:false})).toHaveValue('200.00'); expect(s.errors).toEqual([]);
});
