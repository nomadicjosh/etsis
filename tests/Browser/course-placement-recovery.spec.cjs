const { test, expect } = require('@playwright/test');
const { fixture } = require('./support/student-degree-fixture.cjs');
const { fixture: recoveryFixture, id } = require('./support/course-placement-read-fixture.cjs');
const AxeBuilder = require('@axe-core/playwright').default;
const b = (page, name) => page.getByRole('button', { name, exact: true });
const studio = page => page.locator('dialog.degree-audit-studio');
const inspect = page => b(page, 'Inspect group General education <b>fictional</b>');

test('an unavailable course-placement review opens locally and offers an exact read-only retry', async ({ page }) => {
    const f = await fixture(page, { assigned: true, rejectAllocation: true });
    await page.getByRole('button', { name: 'Review course placement', exact: true }).click();
    const studio = page.locator('dialog.degree-audit-studio');
    await expect(studio.getByRole('heading', { name: 'Course-group placement', exact: true })).toBeVisible();
    await expect(studio.getByRole('button', { name: 'Retry course placement read', exact: true })).toBeVisible();
    await expect(studio).not.toContainText('Ask a registrar to review this record.');
    expect(f.calls.filter(c => c.path.endsWith('/allocation/'))).toHaveLength(1);
});

for (const status of [409, 503]) test(`placement ${status} clears earlier results and retries only its captured read`, async ({ page }) => {
    const f = await recoveryFixture(page); await f.open();
    await expect(studio(page)).toContainText('A complete group placement was found');
    await b(page, 'Next work records').click();
    await expect(studio(page)).toContainText('Showing 21–21 of 21 records.');
    f.state.fault = status;
    await b(page, 'Refresh course placement').click();
    await expect(b(page, 'Retry course placement read')).toBeVisible();
    await expect(studio(page).getByRole('article')).toHaveCount(0);
    await expect(studio(page)).not.toContainText('Private upstream');
    await expect(studio(page)).not.toContainText('A complete group placement was found');
    await b(page, 'Retry course placement read').click();
    await expect(studio(page)).toContainText('Showing 21–21 of 21 records.');
    expect(f.reads.map(r => r.body)).toEqual([{}, {}, {}]);
    expect(f.reads.every(r => r.csrf === 'fictional-test-token')).toBe(true); expect(f.errors).toEqual([]);
});

test('a placement read opens while pending, permits return and cannot replace the newer source screen', async ({ page }) => {
    const f = await recoveryFixture(page); let release;
    f.state.gate = new Promise(resolve => { release = resolve; });
    await f.open(); await expect(studio(page)).toContainText('Reading current course placement…');
    await expect(studio(page).getByRole('article')).toHaveCount(0);
    await b(page, 'Back to previous screen').click();
    await expect(b(page, 'Refresh selected requirements')).toBeVisible();
    const replied = page.waitForResponse(r => r.url().endsWith('/allocation/')); release(); await replied;
    await expect(b(page, 'Refresh selected requirements')).toBeVisible(); await expect(inspect(page)).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('local group and work-page returns retain the captured result until an explicit fresh review', async ({ page }) => {
    const f = await recoveryFixture(page); await f.open();
    await b(page, 'Next work records').click(); await inspect(page).click();
    await b(page, 'Next placements').click();
    await expect(studio(page)).toContainText('Showing 21–21 of 21 placements.');
    await b(page, 'Back to course groups').click();
    await expect(studio(page)).toContainText('Showing 21–21 of 21 records.');
    expect(f.reads).toHaveLength(1);
    f.state.alter = data => { data.records = []; data.groups = []; data.current_record_count = 0; data.outcome = 'infeasible'; };
    await b(page, 'Refresh course placement').click();
    await expect(studio(page)).toContainText('Current work no longer reaches the earlier page.');
    await expect(studio(page)).toContainText('No current contribution records to display.');
    await expect(studio(page)).not.toContainText('LAST.101'); expect(f.reads).toHaveLength(2); expect(f.errors).toEqual([]);
});

for (const status of ['limited', 'needs_selection']) test(`placement ${status} does not invent a changed work count or discard the requested position`, async ({ page }) => {
    const f = await recoveryFixture(page); await f.open(); await b(page, 'Next work records').click();
    f.state.alter = data => { data.status = status; };
    await b(page, 'Refresh course placement').click();
    await expect(studio(page)).toContainText(status === 'limited' ? 'The review reached its work limit' : 'Select published degree requirements');
    await expect(studio(page)).not.toContainText('Current work no longer reaches');
    await expect(studio(page).getByRole('article')).toHaveCount(0);
    f.state.alter = null; await b(page, 'Refresh course placement').click();
    await expect(studio(page)).toContainText('Showing 21–21 of 21 records.'); expect(f.errors).toEqual([]);
});

for (const [name, alter] of [
    ['foreign student', d => { d.student_id = id(999); }],
    ['foreign pursuit', d => { d.assignment_id = id(999); }],
    ['wrong read mode', d => { d.read_mode = 'academic_calculations'; }],
    ['missing publication', d => { delete d.context.requirements_version_id; }],
    ['duplicate work', d => { d.records.push(d.records[0]); }],
    ['duplicate group', d => { d.groups.push(d.groups[0]); }],
    ['foreign supporting work', d => { d.groups[0].placements[0].work_options = [[id(999)]]; }],
    ['partial unsuccessful placement', d => { d.outcome = 'needs_review'; }],
    ['missing rule target', d => { delete d.groups[0].courses[d.groups[0].rules[0].course_ids[0]]; }],
    ['oversized work', d => { d.current_record_count = 201; }],
]) test(`placement rejects ${name} before displaying partial results`, async ({ page }) => {
    const f = await recoveryFixture(page); f.state.alter = alter; await f.open();
    await expect(studio(page)).toContainText('Private workflow details have been cleared');
    await expect(studio(page).getByRole('article')).toHaveCount(0); await expect(b(page, 'Retry course placement read')).toHaveCount(0);
    await expect(studio(page)).not.toContainText('Alex Example'); expect(f.errors).toEqual([]);
});

for (const status of [403, 404]) test(`placement ${status} clears the parent and older captured controls remain retired`, async ({ page }) => {
    const f = await recoveryFixture(page); await f.open();
    await b(page, 'Next work records').evaluate(el => { window.retiredPlacement = el; });
    f.state.fault = status; await b(page, 'Refresh course placement').click();
    await expect(studio(page)).toContainText('Private workflow details have been cleared');
    await page.evaluate(() => { document.querySelector('dialog[open] .report-workbench-body').append(window.retiredPlacement); window.retiredPlacement.click(); });
    await expect(studio(page).getByRole('article')).toHaveCount(0);
    await expect(studio(page)).not.toContainText('LAST.101'); expect(f.reads).toHaveLength(2); expect(f.errors).toEqual([]);
});

test('denial retires the loading-screen return control within the same private modal', async ({ page }) => {
    const f = await recoveryFixture(page); let release;
    f.state.gate = new Promise(resolve => { release = resolve; }); f.state.fault = 403;
    await f.open(); await expect(studio(page)).toContainText('Reading current course placement…');
    await b(page, 'Back to previous screen').evaluate(el => { window.loadingPlacementBack = el; });
    const replied = page.waitForResponse(r => r.url().endsWith('/allocation/')); release(); await replied;
    await expect(studio(page)).toContainText('Private workflow details have been cleared');
    const before = f.calls.length;
    await page.evaluate(() => {
        document.querySelector('dialog[open] .report-workbench-body').append(window.loadingPlacementBack);
        window.loadingPlacementBack.click();
    });
    await expect(studio(page)).toContainText('Private workflow details have been cleared');
    await expect(b(page, 'Refresh selected requirements')).toHaveCount(0);
    expect(f.calls).toHaveLength(before); expect(f.errors).toEqual([]);
});

test('an old denial cannot clear a new placement review and a closed read cannot reopen it', async ({ page }) => {
    const f = await recoveryFixture(page); let release;
    f.state.gate = new Promise(resolve => { release = resolve; }); f.state.fault = 403;
    await f.open(); await expect(studio(page)).toContainText('Reading current course placement…');
    await b(page, 'Back to previous screen').click(); await f.open();
    await expect(inspect(page)).toBeVisible();
    let replied = page.waitForResponse(r => r.url().endsWith('/allocation/') && r.status() === 403);
    release(); await replied; await expect(inspect(page)).toBeVisible();
    f.state.gate = new Promise(resolve => { release = resolve; });
    await b(page, 'Refresh course placement').click(); await b(page, 'Close builder').click();
    replied = page.waitForResponse(r => r.url().endsWith('/allocation/')); release(); await replied;
    await expect(studio(page)).toHaveCount(0); expect(f.errors).toEqual([]);
});

test('keyboard read recovery and captured group paging stay accessible at 320px with doubled text', async ({ page }) => {
    const f = await recoveryFixture(page); f.state.fault = 503; await f.open();
    const retry = b(page, 'Retry course placement read'); await expect(retry).toBeVisible();
    await page.setViewportSize({ width: 320, height: 900 });
    const size = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
    await page.locator('html').evaluate(el => el.style.setProperty('font-size', '200%', 'important'));
    await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
    expect((await new AxeBuilder({ page }).include('dialog[open]').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    await retry.focus(); await page.keyboard.press('Enter'); await expect(inspect(page)).toBeVisible();
    expect(await page.evaluate(() => document.querySelector('dialog[open]').contains(document.activeElement))).toBe(true);
    await inspect(page).click(); await b(page, 'Next placements').click();
    await expect(studio(page)).toContainText('Showing 21–21 of 21 placements.');
    expect((await new AxeBuilder({ page }).include('dialog[open]').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze()).violations).toEqual([]);
    expect(await studio(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await studio(page).getByText('Showing 21–21 of 21 placements.', { exact: true }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: '/tmp/etsis-course-placement-phone.png' }); expect(f.errors).toEqual([]);
});
