const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture } = require('./support/academic-source-fixture.cjs');
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const id = n => String(n).padStart(26, '0');
const reason = 'Fictional private retained source evidence.';
async function setup(page, kind, paged = true) {
    const state = { faults: {}, gates: {}, receipts: new Set(), reviews: 0 };
    const course = ['course', 'acceptance'].includes(kind);
    const f = await fixture(page, { recoveryState: state, period: true, placement: kind === 'details',
        courseCorrection: kind === 'course', courseAcceptance: kind === 'acceptance', directCourse: course });
    const labels = course ? { review: kind === 'course' ? 'Review course change' : 'Review course publication acceptance',
        confirm: kind === 'course' ? 'Confirm course change' : 'Confirm course publication acceptance',
        revise: kind === 'course' ? 'Revise course change' : 'Change course publication review', reason: 'Reason and course-publication evidence' }
        : { review: kind === 'details' ? 'Review details' : 'Review dates', confirm: kind === 'details' ? 'Confirm details' : 'Confirm dates',
            revise: kind === 'details' ? 'Revise details' : 'Revise dates', reason: kind === 'details' ? 'Reason for academic correction' : 'Reason for date change' };
    if (!course) await button(page, kind === 'details' ? 'Academic details' : 'Review academic dates').click();
    if (course) {
        if (paged) await button(page, 'Load more course publications').click();
        await body(page).getByLabel('Accepted course publication', { exact: false }).selectOption(id(paged ? 7 : 6));
    } else {
        await body(page).getByLabel('Source academic-period start (blank marks unknown)', { exact: true }).fill('2026-01-04');
        await body(page).getByLabel('Actual completion date (blank marks unknown)', { exact: true }).fill('2026-05-12');
        if (kind === 'details') await body(page).getByRole('combobox', { name: 'Academic posting term', exact: true }).selectOption(id(11));
    }
    await body(page).getByLabel(labels.reason, { exact: false }).fill(reason);
    return { ...f, ...labels, course };
}
for (const stage of ['publications', 'search']) {
    async function read(page) {
        if (stage === 'publications') await button(page, 'Load more course publications').click();
        else {
            await body(page).getByRole('searchbox', { name: 'Find another course', exact: true }).fill('writing');
            await button(page, 'Find course').click();
        }
    }
    test(`denied course ${stage} clears private draft and candidate data`, async ({ page }) => {
        const s = await setup(page, 'course', false); s.state.faults[stage] = 403; await read(page);
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText(reason); await expect(body(page).getByRole('textbox')).toHaveCount(0);
        await expect(body(page).getByRole('combobox')).toHaveCount(0); expect(s.errors).toEqual([]);
    });
    test(`a course ${stage} reply for a different continuation clears the private draft`, async ({ page }) => {
        const s = await setup(page, 'course', false);
        await page.route(stage === 'publications' ? '**/course-publication/choices/' : '**/course-publication/courses/',
            route => route.fulfill({ json: { student_id: id(1), section_id: id(3), enrollment_id: id(5),
                course_id: id(12), cursor: 'different-publication-cursor', next_cursor: null,
                search: 'different search', after: null, items: [] } }), { times: 1 });
        await read(page);
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page).getByRole('combobox')).toHaveCount(0);
        expect(s.errors).toEqual([]);
    });
    test(`late course ${stage} cannot restore private choices after native closure`, async ({ page }) => {
        const s = await setup(page, 'course', false); let release;
        s.state.gates[stage] = new Promise(resolve => { release = resolve; });
        const suffix = stage === 'publications' ? '/choices/' : '/courses/';
        const count = s.calls.filter(c => c.path.endsWith(suffix)).length; await read(page);
        await expect.poll(() => s.calls.filter(c => c.path.endsWith(suffix)).length).toBe(count + 1);
        await page.getByRole('button', { name: 'Close record', exact: true }).click();
        await expect(page.locator('#record-drawer')).not.toBeVisible();
        const returned = page.waitForResponse(r => r.url().endsWith(suffix)); release(); await returned;
        await page.waitForLoadState('networkidle'); await expect(page.locator('#record-drawer')).not.toBeVisible();
        await expect(body(page)).not.toContainText(reason); expect(s.errors).toEqual([]);
    });
}
async function review(page, s) { await button(page, s.review).click(); await expect(button(page, s.confirm)).toBeVisible(); }
for (const kind of ['dates', 'details', 'course', 'acceptance']) {
    for (const accepted of [false, true]) test(`${kind} protects the original ${accepted ? 'accepted confirmation after a current-read conflict' : 'uncertain confirmation'} and supports enlarged keyboard retry`, async ({ page }) => {
        const s = await setup(page, kind); await review(page, s); s.state.faults[accepted ? 'current' : 'commit'] = accepted ? 409 : 503;
        await button(page, s.confirm).click(); const retry = button(page, 'Retry original request');
        await expect(retry).toBeEnabled(); await expect(button(page, s.revise)).toBeDisabled();
        await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible();
        await page.getByRole('button', { name: 'Close record', exact: true }).click();
        await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('[data-workspace="people"]').first().dispatchEvent('click');
        await expect(retry).toBeVisible();
        await page.setViewportSize({ width: 320, height: 1000 });
        const size = await retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize));
        await page.locator('html').evaluate(e => e.style.setProperty('font-size', '200%', 'important'));
        await expect.poll(() => retry.evaluate(e => parseFloat(getComputedStyle(e).fontSize))).toBeGreaterThanOrEqual(size * 2);
        expect((await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
        if (kind === 'course' && accepted) { await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-academic-source-recovery.png' }); }
        s.state.faults = {}; await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
        const commits = s.calls.filter(c => /\/(academic-dates|academic-details|course-publication)\/commit\/$/.test(c.path));
        expect(commits).toHaveLength(2); expect(commits[1].data).toEqual(commits[0].data);
        expect(s.state.receipts.size).toBe(1); expect(s.errors).toEqual([]);
    });
    test(`${kind} refreshes a refused source while preserving all draft fields and a paged publication through refresh failure`, async ({ page }) => {
        const s = await setup(page, kind); await review(page, s); s.state.faults.commit = 409;
        await button(page, s.confirm).click(); await expect(button(page, s.confirm)).toBeDisabled();
        s.state.faults[s.course ? 'publications' : 'current'] = 503;
        await button(page, s.revise).click(); await expect(button(page, s.revise)).toBeEnabled();
        await expect(body(page)).toContainText(reason); await expect(button(page, s.confirm)).toBeDisabled();
        s.state.faults = {}; await button(page, s.revise).click();
        await expect(body(page).getByLabel(s.reason, { exact: false })).toHaveValue(reason);
        if (s.course) {
            await expect(body(page).getByLabel('Accepted course publication', { exact: false })).toHaveValue(id(7));
            await button(page, 'Load more course publications').click();
            await expect(body(page).locator(`select[name="course_version_id"] option[value="${id(7)}"]`)).toHaveCount(1);
        }
        else {
            await expect(body(page).getByLabel('Actual completion date (blank marks unknown)', { exact: true })).toHaveValue('2026-05-12');
            await expect(body(page).getByLabel('Source academic-period start (blank marks unknown)', { exact: true })).toHaveValue('2026-01-04');
            if (kind === 'details') await expect(body(page).getByRole('combobox', { name: 'Academic posting term', exact: true })).toHaveValue(id(11));
        }
        await review(page, s); await button(page, s.confirm).click(); await expect(button(page, s.confirm)).toHaveCount(0);
        const commits = s.calls.filter(c => c.path.endsWith('/commit/')); expect(commits[0].data).not.toEqual(commits[1].data);
    });
    for (const stage of ['review', 'current']) test(`${kind} clears private comparisons after denied ${stage}`, async ({ page }) => {
        const s = await setup(page, kind); if (stage === 'current') await review(page, s);
        s.state.faults[stage] = 403; await button(page, stage === 'review' ? s.review : s.confirm).click();
        await expect(body(page)).toContainText('Private workflow details have been cleared');
        await expect(body(page)).not.toContainText(reason); await expect(body(page).getByRole('textbox')).toHaveCount(0);
        expect(s.errors).toEqual([]);
    });
    test(`${kind} invalidates a pending review when an editable field changes`, async ({ page }) => {
        const s = await setup(page, kind); let release; s.state.gates.review = new Promise(resolve => { release = resolve; });
        await button(page, s.review).click(); await expect.poll(() => s.calls.some(c => c.path.endsWith('/review/'))).toBe(true);
        await body(page).getByLabel(s.reason, { exact: false }).fill('Fictional later unreviewed evidence.');
        const returned = page.waitForResponse(r => r.url().endsWith('/review/')); release(); await returned;
        await page.waitForLoadState('networkidle'); await expect(button(page, s.confirm)).toHaveCount(0);
        await expect(body(page).getByLabel(s.reason, { exact: false })).toHaveValue('Fictional later unreviewed evidence.'); expect(s.errors).toEqual([]);
    });
    for (const stage of ['review', 'commit']) test(`${kind} ignores a late ${stage} after task teardown without starting a private follow-up read`, async ({ page }) => {
        const s = await setup(page, kind); if (stage === 'commit') await review(page, s);
        let release; s.state.gates[stage] = new Promise(resolve => { release = resolve; });
        const reads = s.calls.filter(c => c.path.endsWith('/grade-choices/')).length;
        await button(page, stage === 'review' ? s.review : s.confirm).click();
        await expect.poll(() => s.calls.some(c => c.path.endsWith(`/${stage}/`))).toBe(true);
        await body(page).evaluate(e => e.replaceChildren());
        const returned = page.waitForResponse(r => r.url().endsWith(`/${stage}/`)); release(); await returned;
        await page.waitForLoadState('networkidle'); await expect(button(page, s.confirm)).toHaveCount(0); await expect(body(page)).not.toContainText(reason);
        expect(s.calls.filter(c => c.path.endsWith('/grade-choices/'))).toHaveLength(reads); expect(s.errors).toEqual([]);
    });
}


test('a saved unknown-reference acceptance recovers without another write or an invented earlier publication', async ({ page }) => {
    const s = await setup(page, 'acceptance');
    await review(page, s);
    s.state.faults.current = 503;
    await button(page, s.confirm).click();
    await expect(button(page, 'Retry original request')).toBeEnabled();
    await button(page, 'Check saved course publication decision').press('Enter');
    await expect(body(page).getByRole('heading',{name:'Saved course publication decision',exact:true})).toBeFocused();
    await expect(body(page)).toContainText('Course publication accepted');
    await expect(body(page)).toContainText('Earlier unknown reference · Unknown');
    await expect(body(page)).toContainText(id(7));
    await expect(body(page)).not.toContainText(reason);
    expect(s.calls.filter(call => call.path.endsWith('/course-publication/commit/'))).toHaveLength(1);
    expect(s.errors).toEqual([]);
});
