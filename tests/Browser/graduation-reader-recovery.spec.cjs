const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, open, student, pursuit, id } = require('./support/graduation-fixture.cjs');
const b = (page,name) => page.getByRole('button',{name,exact:true});
const current = page => page.locator('[data-graduation-current]');
const history = page => page.locator('[data-graduation-history]');
const entries = count => Array.from({length:count},(_,n) => ({action:'eligibility',eligible:true,credential:null,
    evaluation_version:n + 1,recorded_at:'2026-08-10T11:00:00Z'}));
const reads = (s,suffix) => s.calls.filter(c => c.path.endsWith(suffix));
async function setup(page,owner,configure = () => {}) {
    const state = await fixture(page,{awarded:true}); configure(state);
    if (owner) { await page.goto('/portal/student/progress/'); await b(page,'Graduation & credentials').click(); }
    else await open(page);
    return state;
}
for (const owner of [false,true]) {
    const kind = owner ? 'owner' : 'staff';
    test(`${kind} current graduation read recovers locally and a failed refresh hides the old credential`,async ({page}) => {
        const s = await setup(page,owner,s => {s.faults.current = 503;});
        await expect(b(page,'Retry graduation record')).toBeVisible(); await expect(current(page).getByRole('alert')).toBeFocused();
        await expect(page.locator('body')).not.toContainText('Fictional unavailable private graduation source');
        s.faults.current = null; await b(page,'Retry graduation record').press('Enter');
        await expect(current(page)).toContainText('Bachelor of Arts'); const before = reads(s,'/graduation/').length;
        await b(page,'Refresh graduation record').evaluate(el => {window.oldGraduationRefresh = el;});
        s.faults.current = 503; await b(page,'Refresh graduation record').click();
        await expect(b(page,'Retry graduation record')).toBeVisible(); await expect(current(page)).not.toContainText('Bachelor of Arts');
        await page.evaluate(() => {document.body.append(window.oldGraduationRefresh);window.oldGraduationRefresh.click();});
        expect(reads(s,'/graduation/')).toHaveLength(before + 1); expect(s.errors).toEqual([]);
    });
    test(`${kind} failed history continuation retains its page and retries the same cursor`,async ({page}) => {
        const s = await setup(page,owner,s => {s.timeline = entries(12);}); await b(page,'Credential decision history').click();
        await expect(history(page)).toContainText('History page 1'); s.faults.history = 503;
        await b(page,'More decisions').click(); await expect(b(page,'Retry credential history page')).toBeVisible();
        await expect(history(page)).toContainText('History page 1'); s.faults.history = null;
        await b(page,'Retry credential history page').click(); await expect(history(page)).toContainText('History page 2');
        expect(reads(s,'/history/').slice(-2).map(c => c.data)).toEqual([{cursor:'10:12'},{cursor:'10:12'}]);
        s.timeline.push(...entries(1)); await b(page,'Refresh accepted credential history page').click();
        await expect(history(page)).toContainText('Entries through 12 · Current record version 13');
        const count = reads(s,'/history/').length; await b(page,'Previous credential history page').click();
        await expect(history(page)).toContainText('Entries through 12'); expect(reads(s,'/history/')).toHaveLength(count);
        await b(page,'Read fresh credential history').click(); await expect(history(page)).toContainText('Entries through 13');
        expect(s.errors).toEqual([]);
    });
    test(`${kind} history clears private details when a continuation echoes a different cursor`, async ({page}) => {
        const s = await setup(page,owner,s => {s.timeline = entries(12);});
        await b(page,'Credential decision history').click();
        await expect(b(page,'More decisions')).toBeVisible();
        s.alterHistory = data => {data.cursor = '9:12';};
        await b(page,'More decisions').click();
        await expect(current(page)).toHaveCount(0);
        await expect(b(page,'More decisions')).toHaveCount(0);
        expect(reads(s,'/history/').at(-1).data).toEqual({cursor:'10:12'});
        expect(s.errors).toEqual([]);
    });
    test(`${kind} initial history failure keeps the separate current credential and can retry`,async ({page}) => {
        const s = await setup(page,owner); s.faults.history = 503; await b(page,'Credential decision history').click();
        await expect(b(page,'Retry credential history page')).toBeVisible(); await expect(current(page)).toContainText('Bachelor of Arts');
        s.faults.history = null; await b(page,'Retry credential history page').click();
        await expect(history(page).getByRole('heading',{name:'Credential conferred',exact:true})).toBeVisible();
        expect(reads(s,'/history/').slice(-2).map(c => c.data)).toEqual([{cursor:null},{cursor:null}]); expect(s.errors).toEqual([]);
    });
    test(`${kind} absence of a current credential preserves the earlier award as a separate fact`,async ({page}) => {
        const s = await setup(page,owner,s => {s.awarded = false;s.revoked = true;});
        await expect(current(page)).toContainText('No current credential');
        await expect(current(page)).toContainText('A previous award remains in credential decision history');
        await expect(current(page)).not.toContainText('No credential has been conferred');
        await b(page,'Credential decision history').click();
        await expect(history(page).getByRole('heading',{name:'Credential conferred',exact:true})).toBeVisible(); expect(s.errors).toEqual([]);
    });
    for (const [name,alter] of [
        ['foreign student',data => {data.student_id = 'foreign';}],
        ['foreign pursuit',data => {data.pursuit_id = 'foreign';}],
        ['wrong channel',data => {data.channel = 'unscoped';}],
        ['invalid award date',data => {data.credential.proposal.awarded_on = '2026-02-31';}],
    ]) test(`${kind} invalid current ${name} clears private graduation details`,async ({page}) => {
        const s = await setup(page,owner,s => {s.alterCurrent = alter;});
        await expect(current(page)).toHaveCount(0); await expect(page.locator('body')).not.toContainText('Bachelor of Arts');
        await expect(b(page,'Review conferral')).toHaveCount(0); expect(s.errors).toEqual([]);
    });
    for (const [name,alter] of [
        ['foreign student',data => {data.student_id = 'foreign';}],
        ['wrong channel',data => {data.channel = 'unscoped';}],
        ['duplicate position',data => {data.items[1].position = 1;}],
        ['invalid evaluation reference',data => {data.items[0].evaluation_version = 50;}],
        ['unknown action',data => {data.items[0].action = 'raw_event';}],
    ]) test(`${kind} invalid history ${name} clears the parent credential`,async ({page}) => {
        const s = await setup(page,owner); s.alterHistory = alter; await b(page,'Credential decision history').click();
        await expect(current(page)).toHaveCount(0); await expect(page.locator('body')).not.toContainText('Bachelor of Arts');
        expect(s.errors).toEqual([]);
    });
    test(`${kind} denied history clears the credential and retires an earlier page control`,async ({page}) => {
        const s = await setup(page,owner,s => {s.timeline = entries(12);}); await b(page,'Credential decision history').click();
        await expect(b(page,'More decisions')).toBeVisible(); const old = await b(page,'More decisions').elementHandle();
        s.faults.history = 403; await b(page,'Refresh accepted credential history page').click();
        await expect(current(page)).toHaveCount(0); await expect(page.locator('body')).not.toContainText('Bachelor of Arts');
        const count = reads(s,'/history/').length; await old.evaluate(el => {document.body.append(el);el.click();});
        expect(reads(s,'/history/')).toHaveLength(count); expect(s.errors).toEqual([]);
    });
    test(`${kind} closing pending history prevents its late page and retired evaluation from returning`,async ({page}) => {
        const s = await setup(page,owner,s => {s.timeline = entries(12);}); await b(page,'Credential decision history').click();
        await expect(b(page,'More decisions')).toBeVisible(); const old = await b(page,'View recorded evaluation').first().elementHandle();
        let release; s.gates.history = new Promise(resolve => {release = resolve;});
        const pending = page.waitForRequest(r => r.url().endsWith('/history/') && r.postData()?.includes('10%3A12'));
        await b(page,'More decisions').click(); await pending; await b(page,'Close credential history').click();
        const complete = page.waitForResponse(r => r.url().endsWith('/history/')); release(); await complete;
        await expect(history(page)).toHaveCount(0); const count = reads(s,'/evaluation/').length;
        await old.evaluate(el => {document.body.append(el);el.click();}); expect(reads(s,'/evaluation/')).toHaveLength(count);
        expect(s.errors).toEqual([]);
    });
    test(`${kind} a mismatched recorded evaluation clears its private parent`,async ({page}) => {
        const s = await setup(page,owner); s.alterEvaluation = data => {data.version = 99;};
        await b(page,'Credential decision history').click(); await b(page,'View recorded evaluation').click();
        await expect(current(page)).toHaveCount(0); await expect(page.locator('body')).not.toContainText('Bachelor of Arts');
        expect(s.errors).toEqual([]);
    });
    test(`${kind} local source and history recovery support keyboard and enlarged phone reflow`,async ({page}) => {
        const s = await setup(page,owner,s => {s.faults.current = 503;}); await expect(b(page,'Retry graduation record')).toBeEnabled();
        const size = await b(page,'Retry graduation record').evaluate(el => parseFloat(getComputedStyle(el).fontSize));
        await page.setViewportSize({width:320,height:1000}); await page.locator('html').evaluate(el => el.style.setProperty('font-size','200%','important'));
        await expect.poll(() => b(page,'Retry graduation record').evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
        s.faults.current = null; await b(page,'Retry graduation record').press('Enter'); await expect(b(page,'Credential decision history')).toBeVisible();
        s.faults.history = 503; await b(page,'Credential decision history').press('Enter'); await expect(b(page,'Retry credential history page')).toBeVisible();
        expect((await new AxeBuilder({page}).include('[data-graduation-current]').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
        expect(await current(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
        s.faults.history = null; await b(page,'Retry credential history page').press('Enter');
        await history(page).getByRole('heading',{name:'Credential conferred',exact:true}).scrollIntoViewIfNeeded();
        await page.screenshot({path:`/tmp/etsis-graduation-${kind}-reader-phone.png`});
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
    });
}
test('credential history refuses a changed continuation cutoff',async ({page}) => {
    const s = await setup(page,false,s => {s.timeline = entries(12);}); await b(page,'Credential decision history').click();
    await expect(b(page,'More decisions')).toBeVisible(); s.alterHistory = data => {data.through_version++;};
    await b(page,'More decisions').click(); await expect(current(page)).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('a retired current-record action cannot revive its private credential editor',async ({page}) => {
    const s = await setup(page,false); await expect(b(page,'Correct title or honors')).toBeVisible();
    const old = await b(page,'Correct title or honors').elementHandle(); s.faults.current = 403;
    await b(page,'Refresh graduation record').click(); await expect(current(page)).toHaveCount(0);
    const count = s.calls.length; await old.evaluate(el => {document.body.append(el);el.click();});
    await expect(b(page,'Review decision')).toHaveCount(0); await expect(page.locator('#drawer-body')).not.toContainText('Bachelor of Arts');
    expect(s.calls).toHaveLength(count); expect(s.errors).toEqual([]);
});
test('credential history has a two hundred page bound under the existing event allowance',async ({page}) => {
    test.setTimeout(120000); const s = await setup(page,false,s => {s.timeline = entries(2000);});
    await b(page,'Credential decision history').click();
    for (let n = 1; n < 200; n++) {await b(page,'More decisions').click(); await expect(history(page)).toContainText(`History page ${n + 1}`);}
    await expect(b(page,'More decisions')).toHaveCount(0); await b(page,'Read fresh credential history').click();
    await expect(history(page)).toContainText('History page 1'); expect(reads(s,'/history/')).toHaveLength(201); expect(s.errors).toEqual([]);
});


test('credential history rejects an eligibility result that conflicts with the selected decision', async ({ page }) => {
    const state = await setup(page, true);
    state.alterEvaluation = data => { data.eligible = false; };
    await b(page, 'Credential decision history').click();
    await b(page, 'View recorded evaluation').click();
    await expect(current(page)).toHaveCount(0);
    await expect(page.locator('main').getByRole('alert')).toContainText('Current program access is unavailable');
    await expect(page.locator('main')).not.toContainText('Fictional English requirements');
    expect(state.errors).toEqual([]);
});

test('direct owner evaluation retries the exact read and rejects a different pursuit', async ({ page }) => {
    const state = await fixture(page, { awarded: true });
    state.evaluationStatus = 409;
    const target = `/portal/student/${student}/programs/${pursuit}/graduation/?evaluation=1`;
    await page.goto(target);
    const retry = b(page, 'Retry recorded evaluation');
    await expect(retry).toBeVisible();
    await expect(page.locator('main')).not.toContainText('Fictional unavailable evaluation');
    state.evaluationStatus = null;
    await retry.press('Enter');
    await expect(page.getByRole('heading', { name: 'Recorded graduation evaluation', exact: true })).toBeFocused();
    const attempts = reads(state, '/evaluation/');
    expect(attempts.map(attempt => attempt.data)).toEqual([{ version: 1 }, { version: 1 }]);
    expect(attempts.every(attempt => attempt.csrf === 'fictional-test-token')).toBe(true);
    expect(reads(state, '/api/me/')).toHaveLength(0);
    for (const alter of [data => { data.pursuit_id = id(7); }, data => { data.version = 2; },
        data => { data.channel = 'staff'; }, data => { data.summary.components = []; },
        data => { data.summary.outcome = 'infeasible'; }]) {
        state.alterEvaluation = alter;
        await page.goto(target);
        await expect(page.locator('main').getByRole('alert')).toContainText('This graduation record is no longer available');
        await expect(page.locator('main')).not.toContainText('Bachelor of Arts');
    }
});
