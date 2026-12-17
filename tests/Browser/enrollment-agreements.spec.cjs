const {test,expect} = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {fixture,id} = require('./support/enrollment-agreement-fixture.cjs');
const body = page => page.locator('#drawer-body, #agreement-test-body').filter({visible:true});
const b = (page,name) => body(page).getByRole('button',{name,exact:true});
const single = '  Fictional retained single-line name or title.  ';
const raw = '  Fictional private retained working text.\nKeep both lines.  ';
test('agreement choice recovery retries only the failed continuation and refuses a repeated cursor', async ({ page }) => {
    const s = await fixture(page,{owner:false});
    const cursors = [];
    await page.route('**/sis/agreements/terms/**', route => {
        const after = new URL(route.request().url()).searchParams.get('after');
        cursors.push(after);
        if (cursors.length === 2) return route.fulfill({status:409,json:{error:'Fictional private term error.'}});
        const item = after ? {id:id(5),code:'Fictional later term'} : {id:id(4),code:'Fictional original term'};
        return route.fulfill({json:{after,items:[item],next_after:id(4)}});
    });
    await b(page,'Assign enrollment agreement').click();
    const term = body(page).getByLabel('Agreement term',{exact:true});
    await term.selectOption(id(4));
    await b(page,'Load more choices for Agreement term').press('Enter');
    await expect(term).toHaveValue(id(4));
    await expect(body(page)).not.toContainText('Fictional private term error.');
    await b(page,'Retry choices for Agreement term').press('Enter');
    await expect(body(page).getByRole('alert').filter({hasText:/Private workflow details have been cleared/})).toBeVisible();
    await expect(term).toHaveCount(0);
    expect(cursors).toEqual([null,id(4),id(4)]);
    expect(s.calls.filter(c => c.stage === 'review')).toHaveLength(0);
});
async function setup(page,action) {
    const s = await fixture(page,{owner:['sign','decline'].includes(action)});
    if (action === 'publish') {
        await b(page,'Agreement publications').click();await b(page,'Publish enrollment agreement terms').click();
        for (const label of ['Agreement title','Exact agreement terms','Electronic records consent and access requirements',
            'Paper-copy, alternative-signing and consent-withdrawal instructions']) await body(page).getByLabel(label,{exact:true}).fill(label === 'Agreement title' ? single : raw);
    } else if (action === 'assign') {
        await b(page,'Assign enrollment agreement').click();await body(page).getByLabel('Published agreement',{exact:true}).selectOption(id(2));
        await body(page).getByLabel('Agreement term',{exact:true}).selectOption(id(4));
    } else {
        await b(page,'Read agreement').click();await b(page,{sign:'Sign enrollment agreement',decline:'Decline agreement',withdraw:'Withdraw agreement assignment'}[action]).click();
        if (action === 'sign') {
            await body(page).getByLabel('Type your name as your electronic signature',{exact:true}).fill(single);
            for (const label of ['I consent to electronic records and signatures under the displayed disclosures',
                'I intend my typed name to sign these exact enrollment terms','I can access and retain a copy of these terms and the signed record'])
                await body(page).getByLabel(label,{exact:true}).check();
        } else if (action === 'decline') await body(page).getByLabel('I confirm that I want to decline this agreement',{exact:true}).check();
    }
    if (!['sign','decline'].includes(action)) await body(page).getByLabel('Private reason for this agreement decision',{exact:true}).fill(raw);
    return s;
}
async function review(page) {await b(page,'Review agreement decision').click();await expect(b(page,'Confirm agreement decision')).toBeVisible();}
for (const action of ['publish','assign','sign','decline','withdraw']) {
    for (const accepted of [false,true]) test(`${action} retains its original instruction through ${accepted ? 'accepted-current-read conflict' : 'unknown confirmation'}`,async ({page}) => {
        const s = await setup(page,action);await review(page);s.faults[accepted ? action === 'publish' ? 'publication' : 'record' : 'commit'] = accepted ? 409 : 503;
        await b(page,'Confirm agreement decision').click();const retry = b(page,accepted ? 'Retry agreement read' : 'Retry original request');await expect(retry).toBeEnabled();
        await expect(b(page,'Refresh agreement context')).toBeDisabled();await expect(b(page,'Review agreement decision')).toBeDisabled();
        for (const input of await body(page).locator('form input,form textarea,form select').all()) await expect(input).toBeDisabled();
        await page.keyboard.press('Escape');await expect(retry).toBeVisible();
        await page.locator(action === 'sign' || action === 'decline' ? '#agreement-test-modal [data-bs-dismiss]' : '#record-drawer [data-bs-dismiss]').click();
        await expect(retry).toBeVisible();await expect(body(page)).not.toContainText('private upstream');
        if (accepted) await expect(body(page).getByRole('alert')).toContainText('Your decision was recorded.');
        else await expect(body(page).getByRole('alert')).not.toContainText('Your decision was recorded.');
        s.faults = {};await retry.press('Enter');await expect(retry).toHaveCount(0);
        const writes = s.calls.filter(c => c.stage === 'commit');expect(writes).toHaveLength(accepted ? 1 : 2);
        if (!accepted) expect(writes[1].data).toEqual(writes[0].data);
        else {
            const reads = s.calls.slice(s.calls.indexOf(writes[0]) + 1).filter(c => c.stage === (action === 'publish' ? 'publication' : 'record'));
            expect(reads).toHaveLength(2);expect(reads[0].path).toBe(reads[1].path);
        }
        expect(writes.every(c => c.csrf === 'fictional-test-token')).toBe(true);expect(s.errors).toEqual([]);
    });
    test(`${action} keeps working fields through a refused confirmation and unavailable source refresh`,async ({page}) => {
        const s = await setup(page,action);await review(page);s.faults.commit = 409;await b(page,'Confirm agreement decision').click();
        await expect(b(page,'Confirm agreement decision')).toBeDisabled();s.faults[action === 'publish' ? 'templates' : action === 'assign' ? 'list' : 'record'] = 503;
        await b(page,'Refresh agreement context').click();await expect(b(page,'Review agreement decision')).toBeDisabled();
        if (action !== 'decline') await expect(body(page).locator(['publish','sign'].includes(action) ? 'input[type=text]' : 'textarea[name=reason]').first()).toHaveValue(['publish','sign'].includes(action) ? single : raw);
        s.faults = {};await b(page,'Refresh agreement context').click();await expect(b(page,'Review agreement decision')).toBeEnabled();
        if (action !== 'decline') await expect(body(page).locator(['publish','sign'].includes(action) ? 'input[type=text]' : 'textarea[name=reason]').first()).toHaveValue(['publish','sign'].includes(action) ? single : raw);
        await review(page);await b(page,'Confirm agreement decision').click();await expect(b(page,'Confirm agreement decision')).toHaveCount(0);expect(s.errors).toEqual([]);
    });
    test(`${action} clears private work when its required current read loses access`,async ({page}) => {
        const s = await setup(page,action);await review(page);s.faults[action === 'publish' ? 'publication' : 'record'] = 403;
        await b(page,'Confirm agreement decision').click();await expect(body(page).getByRole('alert')).toBeFocused();
        await expect(body(page).locator('input,textarea,select')).toHaveCount(0);await expect(b(page,'Retry original request')).toHaveCount(0);await expect(b(page,'Retry agreement read')).toHaveCount(0);expect(s.errors).toEqual([]);
    });
}
for (const action of ['publish','sign']) test(`${action} recovery supports keyboard retry and 320px doubled-text reflow`,async ({page}) => {
    const s = await setup(page,action);await review(page);s.faults[action === 'publish' ? 'publication' : 'record'] = 503;await b(page,'Confirm agreement decision').click();
    const retry = b(page,'Retry agreement read');await expect(retry).toBeEnabled();const size = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.setViewportSize({width:320,height:1100});await page.locator('html').evaluate(el => el.style.setProperty('font-size','200%','important'));
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
    const selector = action === 'sign' ? '#agreement-test-modal' : '#record-drawer';
    expect((await new AxeBuilder({page}).include(selector).withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);await retry.scrollIntoViewIfNeeded();
    await page.screenshot({path:`/tmp/etsis-agreement-${action}-phone.png`});s.faults = {};await retry.press('Enter');await expect(retry).toHaveCount(0);expect(s.errors).toEqual([]);
});
test('all electronic-signature attestations are required before a review request',async ({page}) => {
    const s = await setup(page,'sign');await body(page).getByLabel('I can access and retain a copy of these terms and the signed record',{exact:true}).uncheck();
    await b(page,'Review agreement decision').click();expect(s.calls.filter(c => c.stage === 'review')).toHaveLength(0);
    await expect(b(page,'Confirm agreement decision')).toHaveCount(0);expect(s.errors).toEqual([]);
});

for (const owner of [false,true]) {
    test(`${owner ? 'owner' : 'staff'} retries an unavailable initial agreement list locally`,async ({page}) => {
        const s = await fixture(page,{owner,configure:s => {s.faults.list = 503;}});
        await expect(body(page).getByRole('alert')).toBeVisible();await expect(b(page,'Read agreement')).toHaveCount(0);
        s.faults = {};await b(page,'Retry agreement read').press('Enter');await expect(b(page,'Read agreement')).toBeVisible();
        expect(s.calls.filter(c => c.stage === 'list')).toHaveLength(2);expect(s.errors).toEqual([]);
    });
    test(`${owner ? 'owner' : 'staff'} ignores a retired agreement-list reply`,async ({page}) => {
        let release;const gate = new Promise(resolve => {release = resolve;});
        const pending = fixture(page,{owner,configure:s => {s.gates.list = gate;}});
        const selector = owner ? '#agreement-test-modal' : '#record-drawer';await expect(page.locator(selector)).toBeVisible();
        await page.waitForFunction(selector => {const el = document.querySelector(selector);return el.classList.contains('modal')
            ? bootstrap.Modal.getInstance(el)?._isTransitioning === false : !el.classList.contains('showing');},selector);
        await page.locator(selector + ' [data-bs-dismiss]').click();await expect(page.locator(selector)).toBeHidden();release();
        const s = await pending;expect(await page.locator(selector).getByRole('button',{name:'Read agreement',exact:true}).count()).toBe(0);expect(s.errors).toEqual([]);
    });
    test(`${owner ? 'owner' : 'staff'} clears a mismatched selected agreement instead of displaying it`,async ({page}) => {
        const s = await fixture(page,{owner});s.alter.record = r => ({...r,definition:{...r.definition,student_id:id(999)}});
        await b(page,'Read agreement').click();await expect(body(page).getByRole('alert')).toBeFocused();
        await expect(body(page)).not.toContainText('Fictional private original terms.');expect(s.errors).toEqual([]);
    });
}

test('a mismatched receipt stays uncertain, then its recovered acceptance retries only the read',async ({page}) => {
    const s = await setup(page,'sign');await review(page);
    s.alter.commit = r => ({...r,operation_id:id(999)});
    await b(page,'Confirm agreement decision').click();
    await expect(b(page,'Retry original request')).toBeEnabled();
    delete s.alter.commit;s.faults.record = 503;
    await b(page,'Retry original request').click();
    await expect(b(page,'Retry agreement read')).toBeEnabled();
    s.faults.record = 0;
    s.record.definition.status = 'withdrawn';s.record.version++;
    s.record.history.push({ action: 'withdraw', version: s.record.version, recorded_at: '2026-08-10T17:00:00+00:00' });
    await b(page,'Retry agreement read').click();await expect(body(page)).toContainText('Assignment withdrawn');
    const writes = s.calls.filter(c => c.stage === 'commit');
    expect(writes).toHaveLength(2);expect(writes[1].data).toEqual(writes[0].data);
    expect(s.accepted.size).toBe(1);expect(s.errors).toEqual([]);
});

test('a stale read cannot replace a newer accepted signature',async ({page}) => {
    const s = await setup(page,'sign');await review(page);
    s.alter.record = r => ({...r,version:r.version - 1});
    await b(page,'Confirm agreement decision').click();
    await expect(body(page).getByRole('alert')).toBeFocused();
    await expect(body(page)).not.toContainText('Fictional private original terms.');
    await expect(b(page,'Retry agreement read')).toHaveCount(0);
    expect(s.calls.filter(c => c.stage === 'commit')).toHaveLength(1);
});

for (const action of ['assign', 'sign', 'withdraw']) test(`a substituted student retires the ${action} review before confirmation`, async ({ page }) => {
    const state = await setup(page, action);
    state.alter.review = value => {
        if (action === 'assign') value.command.input.student_id = id(999);
        else value.comparison.student_id = id(999);
        return value;
    };
    await b(page, 'Review agreement decision').click();
    await expect(body(page).getByRole('alert')).toBeFocused();
    await expect(b(page, 'Confirm agreement decision')).toHaveCount(0);
    await expect(body(page)).not.toContainText('Fictional private original terms.');
    expect(state.calls.filter(call => call.stage === 'commit')).toHaveLength(0);
});

test('an accepted signature with an incomplete current decision history clears private terms and copy links', async ({ page }) => {
    const state = await setup(page, 'sign');
    await review(page);
    state.alter.record = record => ({ ...record, history: record.history.slice(0, 1) });
    await b(page, 'Confirm agreement decision').press('Enter');
    await expect(body(page).getByRole('alert')).toBeFocused();
    await expect(body(page)).not.toContainText('Fictional private original terms.');
    await expect(body(page).getByRole('link', { name: 'Save accessible HTML copy' })).toHaveCount(0);
    expect(state.accepted.size).toBe(1);
    expect(state.errors).toEqual([]);
});
