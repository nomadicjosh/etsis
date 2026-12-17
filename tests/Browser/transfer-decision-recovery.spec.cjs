const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, correction, id } = require('./support/transfer-award-fixture.cjs');
const button = (page, name) => page.getByRole('button', { name, exact: true });
const body = page => page.locator('#drawer-body');
const flows = [
    { kind: 'correction', confirm: 'Confirm academic correction', revise: 'Change correction',
        review: 'Review proposed correction', reason: 'Registrar reason', write: 'confirm/', preview: 'preview/' },
    { kind: 'details', confirm: 'Confirm details', revise: 'Revise details',
        review: 'Review details', reason: 'Reason and source evidence', write: 'source-period/commit/', preview: 'source-period/review/' },
    { kind: 'course', confirm: 'Confirm course acceptance', revise: 'Revise accepted course',
        review: 'Review accepted definition', reason: 'Reason and acceptance evidence', write: 'accepted-course/commit/', preview: 'accepted-course/review/' },
];
async function prepare(page, flow, submit = true) {
    if (flow.kind === 'correction') {
        if (submit) {
            await correction(page); await expect(button(page, flow.confirm)).toBeVisible(); return;
        }
        await button(page, 'Correct credits or grade').click();
        await page.getByLabel('Credits awarded', { exact: false }).fill('3.125');
        await page.getByLabel('Awarded grade code', { exact: false }).fill('B');
    } else {
        await button(page, flow.kind === 'course' ? 'Review accepted course' : 'Academic details').click();
        if (flow.kind === 'course') await page.getByLabel('Accepted course publication', { exact: false }).selectOption(id(51));
        else await page.getByLabel('Source period start', { exact: true }).fill('2026-01-12');
    }
    await page.getByRole('textbox', { name: flow.reason, exact: false }).fill('Fictional retained private transfer draft.');
    if (submit) {
        await button(page, flow.review).click(); await expect(button(page, flow.confirm)).toBeVisible();
    }
}
for (const flow of flows) {
    for (const readFailure of [null, 409, 503]) test(`${flow.kind} protects the original confirmation after ${readFailure ? `accepted-command/current-read ${readFailure}` : 'command 503'}`, async ({ page }) => {
        const f = await fixture(page); await prepare(page, flow);
        f.state.failure[readFailure ? 'current' : flow.kind === 'correction' ? 'confirm' : 'commit'] = readFailure || 503;
        await button(page, flow.confirm).click();
        const retry = button(page, 'Retry original confirmation');
        await expect(retry).toBeEnabled(); await expect(button(page, flow.revise)).toBeDisabled();
        await expect(button(page, 'Review current award')).toBeDisabled();
        await page.keyboard.press('Escape'); await button(page, 'Close record').click();
        await expect(page.locator('#record-drawer')).toBeVisible();
        await page.locator('.workspace-nav-link[data-workspace="students"]').evaluate(el => el.click());
        await expect(retry).toBeEnabled();
        if (readFailure === 409) {
            await page.setViewportSize({ width: 320, height: 950 });
            const size = await retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize));
            await page.addStyleTag({ content: 'html { font-size: 200%; }' });
            await expect.poll(() => retry.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(size * 2);
            expect((await new AxeBuilder({ page }).include('#record-drawer')
                .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
            expect(await page.locator('#drawer-body .record-task-content').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
            if (flow.kind === 'course') {
                await retry.scrollIntoViewIfNeeded(); await page.screenshot({ path: '/tmp/etsis-transfer-recovery-phone.png' });
            }
            if (flow.kind === 'correction') {
                f.state.failure.current = 503;
                await button(page, 'Check saved correction').click();
                await expect(body(page)).toContainText('The original receipt could not be loaded.');
                await expect(button(page, flow.revise)).toBeDisabled();
                await expect(button(page, 'Review current award')).toBeDisabled();
            }
        }
        f.state.failure = {};
        await retry.focus(); await page.keyboard.press('Enter');
        await expect(body(page)).toContainText(flow.kind === 'correction' ? 'Saved correction' : 'Current award');
        const commands = f.calls.filter(c => c.path === f.endpoint + flow.write);
        expect(commands).toHaveLength(2); expect(commands[1].data).toEqual(commands[0].data);
        if (flow.kind === 'correction') expect(f.operations.size).toBe(1);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
        expect(f.errors).toEqual([]);
    });

    test(`${flow.kind} retains its refused comparison and draft through a failed explicit refresh`, async ({ page }) => {
        const f = await fixture(page, { completionStatus: 409 }); await prepare(page, flow);
        await button(page, flow.confirm).click(); await expect(button(page, flow.confirm)).toBeDisabled();
        f.state.failure.current = 503;
        await button(page, flow.revise).click(); await expect(button(page, flow.confirm)).toBeDisabled();
        await expect(body(page)).toContainText(flow.kind === 'correction' ? 'Fictional correction <script>private</script>' : 'Fictional retained private transfer draft.');
        f.state.failure = {};
        await button(page, flow.revise).click();
        await expect(page.getByRole('textbox', { name: flow.reason, exact: false })).toHaveValue(
            flow.kind === 'correction' ? 'Fictional correction <script>private</script>' : 'Fictional retained private transfer draft.');
        if (flow.kind === 'course') await expect(page.getByLabel('Accepted course publication', { exact: false })).toHaveValue(id(51));
        if (flow.kind === 'details') await expect(page.getByLabel('Source period start', { exact: true })).toHaveValue('2026-01-12');
        await button(page, flow.review).click(); await button(page, flow.confirm).click();
        await expect(body(page)).toContainText(flow.kind === 'correction' ? 'Saved correction' : 'Current award');
        expect(f.errors).toEqual([]);
    });

    test(`${flow.kind} clears private comparisons after a denied current read and releases protected close`, async ({ page }) => {
        const f = await fixture(page); await prepare(page, flow); f.state.failure.current = 403;
        await button(page, flow.confirm).click();
        await expect(body(page)).toContainText('Private review details have been cleared.');
        await expect(body(page)).not.toContainText('private</script>');
        await expect(body(page)).not.toContainText('retained private transfer draft');
        await expect(button(page, flow.confirm)).toHaveCount(0);
        await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeHidden();
        expect(f.errors).toEqual([]);
    });

    test(`${flow.kind} locks reviewed fields and discards a late preview after replacement`, async ({ page }) => {
        const f = await fixture(page); await prepare(page, flow, false);
        let release;
        f.state.gates[flow.kind === 'correction' ? 'preview' : 'review'] = new Promise(resolve => { release = resolve; });
        await button(page, flow.review).click();
        await expect(page.getByRole('textbox', { name: flow.reason, exact: false })).toBeDisabled();
        const count = f.calls.length;
        await page.locator('#drawer-body .record-task-content').evaluate(el => el.replaceWith(document.createTextNode('Replacement task')));
        const response = page.waitForResponse(r => new URL(r.url()).pathname === f.endpoint + flow.preview);
        release(); await response; await page.waitForLoadState('networkidle');
        await expect(body(page)).toContainText('Replacement task'); await expect(button(page, flow.confirm)).toHaveCount(0);
        expect(f.calls.filter(c => c.path === f.endpoint + flow.write)).toHaveLength(0);
        expect(f.calls.slice(count).filter(c => c.path === f.endpoint)).toHaveLength(0);
        expect(f.errors).toEqual([]);
    });

    test(`${flow.kind} requires another review when pending inputs change and restores the editable draft`, async ({ page }) => {
        const f = await fixture(page); await prepare(page, flow, false);
        let release;
        f.state.gates[flow.kind === 'correction' ? 'preview' : 'review'] = new Promise(resolve => { release = resolve; });
        await button(page, flow.review).click();
        const input = page.getByRole('textbox', { name: flow.reason, exact: false });
        await expect(input).toBeDisabled();
        await input.evaluate(el => {
            el.value = 'Fictional changed pending transfer draft.';
            el.dispatchEvent(new Event('input', { bubbles: true }));
        });
        const response = page.waitForResponse(r => new URL(r.url()).pathname === f.endpoint + flow.preview);
        release(); await response;
        await expect(input).toBeEnabled(); await expect(input).toHaveValue('Fictional changed pending transfer draft.');
        await expect(button(page, flow.confirm)).toHaveCount(0);
        f.state.gates = {};
        await button(page, flow.review).click(); await expect(button(page, flow.confirm)).toBeVisible();
        const reviews = f.calls.filter(c => c.path === f.endpoint + flow.preview);
        expect(reviews).toHaveLength(2); expect(reviews[1].data.reason).toBe('Fictional changed pending transfer draft.');
        expect(f.errors).toEqual([]);
    });
}

for (const flow of flows.slice(1)) {
    for (const mismatch of [false, true]) {
        test(`${flow.kind} checks an interrupted correction without a second write and ${mismatch ? 'clears mismatched facts' : 'opens the verified award'}`, async ({ page }) => {
            const f = await fixture(page);
            await prepare(page, flow);
            f.state.failure.current = 503;
            await button(page, flow.confirm).click();
            await expect(button(page, 'Retry original confirmation')).toBeEnabled();
            const course = flow.kind === 'course';
            const operation = id(course ? 93 : 90);
            const path = '**' + f.endpoint + 'corrections/' + operation + '/';
            const result = {
                operation_id: operation, student_id: id(41), award_id: id(42), recorded_at: '2026-08-10T18:00:00Z',
                ...course ? { action: 'course_accepted', course_id: id(46), course_version_id: id(mismatch ? 52 : 51),
                    course_code: 'MATH.101', course_title: 'Reviewed Algebra' }
                    : { action: 'dates_recorded', term_id: null, term_code: null,
                        academic_on: mismatch ? null : '2026-01-12', completed_on: '2026-05-01' },
            };
            f.state.failure = {};
            await page.route(path, route => route.fulfill({ json: result }));
            await page.route(path, route => route.fulfill({ status: 404, json: {} }), { times: 1 });
            const check = button(page, 'Check saved correction');
            await check.press('Enter');
            await expect(body(page)).toContainText('The original receipt could not be loaded.');
            await expect(button(page, flow.revise)).toBeDisabled();
            await check.press('Enter');
            await expect(body(page)).toContainText(mismatch ? 'Private review details have been cleared.' : 'Current award');
            expect(f.calls.filter(call => call.path === f.endpoint + flow.write)).toHaveLength(1);
            expect(f.errors).toEqual([]);
        });
    }
}

test('a changed transfer reference discards late evidence and clears mismatched private results', async ({ page }) => {
    const f = await fixture(page);
    const find = page.getByText('Find an original transfer correction', { exact: true });
    await find.click();
    const input = page.getByLabel('Original confirmation reference', { exact: true });
    const check = button(page, 'Check saved correction');
    const saved = { operation_id: id(93), student_id: id(41), award_id: id(42), recorded_at: '2026-08-10T18:00:00Z',
        action: 'course_replaced', course_id: id(46), course_version_id: id(51),
        course_code: 'MATH.101', course_title: 'Original <b>title</b>' };
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    await page.route('**' + f.endpoint + 'corrections/*/', async route => {
        const path = route.request().url();
        if (path.endsWith(id(91) + '/')) await gate;
        const json = path.endsWith(id(93) + '/') ? saved : { ...saved, student_id: id(42), operation_id: id(92) };
        await route.fulfill({ json });
    });
    await input.fill(id(91));
    const request = page.waitForRequest('**/corrections/' + id(91) + '/');
    await check.press('Enter'); await request;
    await input.fill(id(93)); await check.press('Enter');
    await expect(body(page)).toContainText('Original <b>title</b>');
    const old = page.waitForResponse('**/corrections/' + id(91) + '/');
    release(); await old;
    await page.setViewportSize({ width: 320, height: 900 });
    await expect(body(page)).toContainText('Original <b>title</b>');
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await body(page).evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await find.click(); await expect(input).toHaveValue('');
    await find.click(); await input.fill(id(92)); await check.press('Enter');
    await expect(input).toHaveCount(0);
    await expect(body(page)).not.toContainText('Original <b>title</b>');
    await expect(body(page)).not.toContainText('Alex Example');
    expect(f.errors).toEqual([]);
});

for (const mode of ['substituted credit', 'late comparison']) {
    test('original transfer comparison protects the selected receipt · ' + mode, async ({ page }) => {
        const f = await fixture(page);
        const reference = id(93);
        await page.route('**' + f.endpoint + 'corrections/' + reference + '/', route => route.fulfill({ json: {
            operation_id: reference, student_id: id(41), award_id: id(42), recorded_at: '2026-08-10T18:00:00Z',
            action: 'dates_recorded', academic_on: '2026-01-12', completed_on: '2026-05-10',
        } }));
        let release;
        const wait = new Promise(resolve => { release = resolve; });
        await page.route('**' + f.endpoint, async route => {
            if (mode === 'late comparison') await wait;
            return route.fulfill({ json: {
                id: id(42), student_id: id(41), source_kind: 'external',
                credit: { id: mode === 'substituted credit' ? id(49) : id(47) },
                academic_on: '2026-01-12', completed_on: '2026-05-13', term_code: '26/FA',
            } });
        });
        const finder = page.getByText('Find an original transfer correction', { exact: true });
        await finder.click();
        await page.getByLabel('Original confirmation reference', { exact: true }).fill(reference);
        await button(page, 'Check saved correction').press('Enter');
        await expect(body(page)).toContainText('2026-05-10');
        await button(page, 'Compare with the current transfer award').press('Enter');
        if (mode === 'substituted credit') {
            await expect(body(page)).toContainText('This task needs additional access');
            await expect(body(page)).not.toContainText('2026-05-10');
            await expect(body(page)).not.toContainText('2026-05-13');
        } else {
            await expect(body(page).getByRole('region', { name: 'Latest transfer award facts' })).toContainText('Refreshing');
            await finder.click();
            const finished = page.waitForResponse('**' + f.endpoint);
            release();
            await (await finished).finished();
            await expect(body(page)).not.toContainText('2026-05-13');
            await expect(body(page).getByRole('region', { name: 'Latest transfer award facts' })).toHaveCount(0);
        }
        expect(f.errors).toEqual([]);
    });
}

for (const [action, original, expected] of [
    ['amend', { credits_milli: 1500, grade_code: 'B' }, 'Award voided'],
    ['course_replaced', { course_id: id(45), course_version_id: id(49), course_code: 'OLD.101', course_title: 'Earlier course' }, id(51)],
    ['posting_term_changed', { academic_on: null, completed_on: '2026-05-10', term_id: id(56), term_code: '26/FA' }, '27/SP'],
]) {
    test('transfer comparison shows current facts for ' + action, async ({ page }) => {
        const f = await fixture(page);
        const reference = id(93);
        await page.route('**' + f.endpoint + 'corrections/' + reference + '/', route => route.fulfill({ json: {
            operation_id: reference, student_id: id(41), award_id: id(42), recorded_at: '2026-08-10T18:00:00Z',
            action, ...original,
        } }));
        await page.route('**' + f.endpoint, route => route.fulfill({ json: {
            id: id(42), student_id: id(41), source_kind: 'external', course_version_id: id(51),
            credit: { id: id(47), status: 'V', completed_milli: 0, course_code: 'NEW.101', course_title: 'Later course' },
            grade_code: null, academic_on: null, completed_on: '2026-05-13', term_code: '27/SP',
        } }));
        await page.getByText('Find an original transfer correction', { exact: true }).click();
        await page.getByLabel('Original confirmation reference', { exact: true }).fill(reference);
        await button(page, 'Check saved correction').press('Enter');
        await button(page, 'Compare with the current transfer award').press('Enter');
        const comparison = body(page).getByRole('region', { name: 'Latest transfer award facts', exact: true });
        await expect(comparison.getByRole('heading')).toBeFocused();
        await expect(comparison).toContainText(expected);
        await expect(body(page)).toContainText(reference);
        expect(f.errors).toEqual([]);
    });
}
