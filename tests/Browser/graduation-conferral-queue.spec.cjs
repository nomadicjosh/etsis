const {test,expect} = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const {fixture,open,id,proposal} = require('./support/graduation-fixture.cjs');
const b = (page,name) => page.getByRole('button',{name,exact:true});
const root = page => page.locator('[data-conferral-queue]');
const reason = page => root(page).getByLabel('Reason and supporting evidence',{exact:true});
const row = (page,n) => page.locator(`[data-conferral-candidate="${id(1000 + n)}"]`);
const reads = s => s.calls.filter(c => c.path === '/sis/graduation-conferral/page/');
const reviewCalls = s => s.calls.filter(c => c.path === '/sis/graduation-conferral/review/');
async function setup(page,count = 21,configure = () => {}) {
    const s = await fixture(page); s.queueRows = Array.from({length:count},(_,n) => ({student_id:id(n + 100),
        pursuit_id:id(n + 1001),name:`Fictional Candidate ${n + 1}`,student_number:`Q-${n + 1}`,proposal:{...proposal}}));
    configure(s); await open(page); await b(page,'Group conferral queue').click(); return s;
}
test('an initial candidate failure has a local exact retry without private upstream text',async ({page}) => {
    const s = await setup(page,21,s => {s.faults.queue = 503;});
    await expect(b(page,'Retry conferral candidate page')).toBeVisible(); await expect(root(page).getByRole('alert')).toBeFocused();
    await expect(root(page)).not.toContainText('unavailable private graduation source'); s.faults.queue = null;
    await b(page,'Retry conferral candidate page').press('Enter'); await expect(root(page).getByRole('checkbox')).toHaveCount(10);
    expect(reads(s)[0].data).toEqual(reads(s)[1].data); expect(s.errors).toEqual([]);
});
test('selection and raw reason span pages through an exact failed continuation and a previous-page return',async ({page}) => {
    const s = await setup(page); await expect(row(page,1)).toBeVisible(); await row(page,1).check();
    await reason(page).fill('  Fictional raw ceremony reason.\nRetain both lines.  '); s.faults.queue = 503;
    await b(page,'Next candidates').click(); await expect(b(page,'Retry conferral candidate page')).toBeVisible();
    await expect(row(page,1)).toBeChecked(); s.faults.queue = null; await b(page,'Retry conferral candidate page').click();
    await expect(row(page,11)).toBeVisible(); await row(page,11).check();
    expect(reads(s).slice(-2).map(c => c.data)).toEqual([{after:id(1010)},{after:id(1010)}]);
    await b(page,'Previous candidates').click(); await expect(row(page,1)).toBeChecked();
    await expect(root(page)).toContainText('Selected for review: 2 of 10'); await expect(reason(page)).toHaveValue('  Fictional raw ceremony reason.\nRetain both lines.  ');
    await b(page,'Review selected conferrals').click(); await expect(b(page,'Confer selected group')).toBeVisible();
    expect(reviewCalls(s).at(-1).data.candidates.map(c => c.pursuit_id)).toEqual([id(1001),id(1011)]); expect(s.errors).toEqual([]);
});
test('the tenth selection is a global limit across pages and explicit removal permits another',async ({page}) => {
    const s = await setup(page); await expect(row(page,1)).toBeVisible();
    for (let n = 1; n <= 10; n++) await row(page,n).check();
    await b(page,'Next candidates').click(); await row(page,11).click(); await expect(row(page,11)).not.toBeChecked();
    await expect(root(page)).toContainText('Choose no more than ten candidates across all pages');
    await b(page,'Remove Fictional Candidate 1 from selection').click(); await row(page,11).check();
    await expect(root(page)).toContainText('Selected for review: 10 of 10'); expect(s.errors).toEqual([]);
});
test('a selected record returns to the accepted cursor and focus without changing the draft',async ({page}) => {
    const s = await setup(page); await b(page,'Next candidates').click(); await expect(row(page,11)).toBeVisible();
    await row(page,11).check(); await reason(page).fill('Fictional selected record follow-up.'); const accepted = reads(s).at(-1).data;
    await page.locator(`[data-conferral-details="${id(1011)}"]`).click();
    await b(page,'Back to conferral queue').click(); await expect(page.locator(`[data-conferral-details="${id(1011)}"]`)).toBeFocused();
    await expect(row(page,11)).toBeChecked(); await expect(reason(page)).toHaveValue('Fictional selected record follow-up.');
    expect(reads(s).at(-1).data).toEqual(accepted);
    await b(page,'Previous candidates').click(); await expect(row(page,1)).toBeVisible();
    await page.locator(`[data-conferral-details="${id(1001)}"]`).click(); await b(page,'Back to conferral queue').click();
    await expect(page.locator(`[data-conferral-details="${id(1001)}"]`)).toBeFocused();
    expect(reads(s).at(-1).data).toEqual({after:null});
    await expect(root(page)).toContainText('Selected for review: 1 of 10');
    await expect(reason(page)).toHaveValue('Fictional selected record follow-up.'); expect(s.errors).toEqual([]);
});
test('a candidate leaving the current page is explained while the working selection stays explicit',async ({page}) => {
    const s = await setup(page,11); await b(page,'Next candidates').click(); await row(page,11).check();
    await reason(page).fill('Fictional retained reason after membership changes.'); await b(page,'Credential details').click(); s.queueRows.pop();
    await b(page,'Back to conferral queue').click(); await expect(root(page)).toContainText('The opened candidate is no longer on this page');
    await expect(root(page)).toContainText('Selected for review: 1 of 10'); await expect(root(page).getByRole('checkbox')).toHaveCount(0);
    await b(page,'Remove Fictional Candidate 11 from selection').click(); await expect(b(page,'Review selected conferrals')).toBeDisabled(); expect(s.errors).toEqual([]);
});
for (const code of [403,404]) test(`candidate denial ${code} clears names selection reason and earlier actions`,async ({page}) => {
    const s = await setup(page); await row(page,1).check(); await reason(page).fill('Fictional restricted ceremony evidence.');
    const old = await page.locator(`[data-conferral-details="${id(1001)}"]`).elementHandle(); s.faults.queue = code;
    await b(page,'Refresh accepted candidate page').click(); await expect(root(page)).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional Candidate'); await expect(page.locator('#drawer-body')).not.toContainText('restricted ceremony');
    const count = s.calls.length; await old.evaluate(el => {document.body.append(el);el.click();}); expect(s.calls).toHaveLength(count); expect(s.errors).toEqual([]);
});
for (const [name,alter] of [
    ['different cursor',data => {data.after = 'foreign';}],
    ['duplicate candidate',data => {data.items[1] = data.items[0];}],
    ['reversed candidate order',data => {data.items.reverse();}],
    ['unbound continuation',data => {data.next_after = id(9000);}],
    ['invalid proposal date',data => {data.items[0].proposal = {...proposal,awarded_on:'2026-02-31'};}],
    ['oversized page',data => {data.items.push(data.items[0]);}],
]) test(`malformed ${name} clears private work before partial rendering`,async ({page}) => {
    const s = await setup(page,21,s => {s.alterQueue = alter;}); await expect(root(page)).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional Candidate'); expect(s.errors).toEqual([]);
});
test('native close protects a working selection and an explicit discard retires its pending reply',async ({page}) => {
    const s = await setup(page); await row(page,1).check(); await reason(page).fill('Fictional unfinished selection.');
    page.once('dialog',dialog => dialog.dismiss()); await b(page,'Close record').click(); await expect(root(page)).toBeVisible();
    let release; s.gates.queue = new Promise(resolve => {release = resolve;});
    const pending = page.waitForRequest(r => r.url().endsWith('/graduation-conferral/page/'));
    await b(page,'Refresh accepted candidate page').click(); await pending;
    page.once('dialog',dialog => dialog.accept()); await b(page,'Close record').click(); await expect(page.locator('#record-drawer')).toBeHidden();
    const complete = page.waitForResponse(r => r.url().endsWith('/graduation-conferral/page/')); release(); await complete;
    await expect(root(page)).toHaveCount(0); expect(s.errors).toEqual([]);
});
test('candidate controls captured before paging cannot open their retired record',async ({page}) => {
    const s = await setup(page); await expect(row(page,1)).toBeVisible(); const old = await page.locator(`[data-conferral-details="${id(1001)}"]`).elementHandle();
    await b(page,'Next candidates').click(); await expect(row(page,11)).toBeVisible(); const count = s.calls.length;
    await old.evaluate(el => {document.body.append(el);el.click();}); expect(s.calls).toHaveLength(count); expect(s.errors).toEqual([]);
});
test('current discovery retains the explicit selection instead of silently discarding a group',async ({page}) => {
    const s = await setup(page); await row(page,1).check(); await reason(page).fill('Fictional deliberate group.');
    await b(page,'Next candidates').click(); await row(page,11).check(); await b(page,'Find current conferral candidates').click();
    await expect(row(page,1)).toBeChecked(); await expect(root(page)).toContainText('Selected for review: 2 of 10');
    await expect(reason(page)).toHaveValue('Fictional deliberate group.'); expect(s.errors).toEqual([]);
});
test('selection and retry controls reflow at 320px with measured doubled text and keyboard access',async ({page}) => {
    const s = await setup(page,21,s => {s.faults.queue = 503;}); const retry = b(page,'Retry conferral candidate page'); await expect(retry).toBeEnabled();
    const size = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize)); await page.setViewportSize({width:320,height:1000});
    await page.locator('html').evaluate(el => el.style.setProperty('font-size','200%','important'));
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
    s.faults.queue = null; await retry.press('Enter'); await row(page,1).press('Space'); await reason(page).fill('Fictional accessible group.');
    expect((await new AxeBuilder({page}).include('[data-conferral-queue]').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    expect(await root(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await b(page,'Next candidates').press('Enter'); await row(page,11).press('Space');
    await root(page).getByRole('heading',{name:'Selected for review: 2 of 10',exact:true}).scrollIntoViewIfNeeded();
    await page.screenshot({path:'/tmp/etsis-conferral-selection-phone.png'}); expect(s.errors).toEqual([]);
});
test('candidate browsing is bounded to fifty pages while retaining a working selection',async ({page}) => {
    test.setTimeout(120000); const s = await setup(page,501); await row(page,1).check();
    for (let n = 1; n < 50; n++) {await b(page,'Next candidates').click(); await expect(root(page)).toContainText(`Candidate page ${n + 1}`);}
    await expect(b(page,'Next candidates')).toHaveCount(0); await expect(root(page)).toContainText('Fifty candidate pages reached');
    await b(page,'Find current conferral candidates').click(); await expect(row(page,1)).toBeChecked();
    expect(reads(s)).toHaveLength(51); expect(s.errors).toEqual([]);
});

test('one candidate privacy notice follows keyboard selection and preserves the group draft and review', async ({page}) => {
    const s = await setup(page, 2);
    await expect(row(page, 1)).toBeVisible();
    const requests = [];
    await page.route('**/directory-privacy/', route => {
        const student = new URL(route.request().url()).pathname.split('/')[3];
        requests.push(student);
        if (student === id(101)) return route.fulfill({status:403, json:{}});
        return route.fulfill({json:{student_id:student, name:'Fictional Candidate 1', institutional_id:'Q-1',
            status:'restricted', directory_sharing_restricted:true, as_of:'2026-08-10', timezone:'UTC'}});
    });
    const draft = 'Fictional group evidence for two candidates.';
    for (const n of [1, 2]) await row(page, n).check();
    await reason(page).fill(draft);
    const notice = page.getByRole('region', {name:'Student directory privacy'});
    const second = b(page, 'Check directory privacy for Fictional Candidate 2');
    expect(requests).toEqual([]);
    await b(page, 'Check directory privacy for Fictional Candidate 1').press('Enter');
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await second.press('Enter');
    await expect(notice).toContainText('no longer available');
    await expect(notice).not.toContainText('Q-1');
    await b(page, 'Close privacy notice').press('Enter');
    await expect(second).toBeFocused();
    await expect(reason(page)).toHaveValue(draft);
    for (const n of [1, 2]) await expect(row(page, n)).toBeChecked();
    await b(page, 'Review selected conferrals').click();
    await b(page, 'Check directory privacy for Fictional Graduate 100').press('Enter');
    await expect(notice).toContainText('Q-1');
    await expect(b(page, 'Confer selected group')).toBeEnabled();
    expect(requests).toEqual([id(100), id(101), id(100)]);
    expect(reviewCalls(s)).toHaveLength(1);
    expect(s.errors).toEqual([]);
});
