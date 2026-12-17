'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const student = id(1), assignment = id(2), course = id(4), publication = id(5), sourceId = id(6), award = id(7), term = id(10);
const root = `/sis/students/${student}/programs/${assignment}/internal-transfers/`;
const source = { source_credit_id: sourceId, source_pursuit_id: id(3), source_credential_id: id(9),
    course_id: course, course_code: 'HIST.201', course_title: 'Original <b>history</b>', credits_milli: 3000,
    completed_on: '2026-08-01', source_program_code: 'ARTS.UG', source_program_title: 'Fictional original arts',
    credential_title: 'Bachelor of Arts', credential_awarded_on: '2026-08-10', grade: { code: 'B' } };
const receiving = { student_id: student, assignment_id: assignment, program_id: id(12), program_code: 'NEXT.UG',
    program_title: 'Fictional receiving degree', status: 'active', identity: { name: 'Fictional Learner', institutional_id: 'S-FICTIONAL' } };
async function fixture(page, { stale = false } = {}) {
    const state = { calls: [], errors: [], granted: false, voided: false, units: 3000, grade: 'TR', stale };
    const grades = [{ code: 'TR', counts_gpa: false }, { code: 'A', counts_gpa: true }];
    const record = () => ({ id: award, history_version: 1, student_id: student, receiving_assignment_id: assignment, source, completed_on: source.completed_on, term_code: 'REC.26', course_version_id: publication,
        effective_on_default: '2026-08-10', academic_on: null, retained_credits_milli: state.units, retained_grade_code: state.grade, grades, credit: { id: id(8), student_id: student, source_id: award, course_id: course, course_code: 'REC.301',
            course_title: 'Receiving seminar', completed_milli: state.voided ? 0 : state.units, attempted_milli: state.voided ? 0 : state.units,
            grade_code: state.voided ? null : state.grade, counts_gpa: !state.voided && state.grade === 'A', term_id: term, status: state.voided ? 'V' : 'A', version: 0 } });
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const r = route.request(), path = new URL(r.url()).pathname;
        const data = r.postData() ? JSON.parse(new URLSearchParams(r.postData()).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, data, csrf: r.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/') result.items = [{ id: student, person_id: id(13), given_name: 'Fictional', family_name: 'Learner', institutional_id: 'S-FICTIONAL', active: true }];
        else if (path === '/sis/ui/data/terms/') result.items = [{ id: term, code: 'REC.26' }, { id: id(11), code: 'REC.27' }];
        else if (path.endsWith('/record/')) result = { id: student, person_id: id(13), given_name: 'Fictional', family_name: 'Learner', institutional_id: 'S-FICTIONAL', active: true,
            primary_program: { id: id(12), code: 'NEXT.UG', title: 'Fictional receiving degree' }, entry_term: { code: 'REC.26' }, primary_program_status: 'active', revision: 'fictional' };
        else if (path === `/sis/students/${student}/programs/`) result.items = [{ id: assignment, program_code: 'NEXT.UG', program_title: 'Fictional receiving degree', term_code: 'REC.26', status: 'active', is_primary: true }];
        else if (path === `/sis/students/${student}/transcript/`) result = { student_id: student, credits: [{ student_id: student, id: id(8), course_code: 'REC.301', course_title: 'Receiving seminar', term_code: 'REC.26', grade_code: 'TR', credit_type: 'transfer', source_id: award }] };
        else if (path === `/sis/students/${student}/transfer-awards/${award}/`) result = { ...record(), source_kind: 'same_institution', receiving_assignment_id: assignment };
        else if (path === root + 'page/') result = { after: data.after, items: state.granted ? [record()] : [], receiving, next_after: null };
        else if (path === root + 'candidates/') result = { after: data.after, items: state.granted ? [] : [source], receiving, grades, next_after: null };
        else if (path === root + 'search/') result = { student_id: student, receiving_assignment_id: assignment,
            search: data.search, after: data.after, items: [{ id: course, code: 'REC.301', title: 'Receiving seminar' }], next_after: null };
        else if (path === root + `courses/${course}/publications/`) result = { student_id: student,
            receiving_assignment_id: assignment, course_id: course, cursor: data.cursor, items: [{ version_id: publication, version: 3, code: 'REC.301', title: 'Receiving seminar', credits_milli: 3000 }, { version_id: id(21), version: 4, code: 'REC.399', title: 'Corrected receiving seminar', credits_milli: 3000 }], next_cursor: null };
        else if (path === root + 'review/') result = { operation_id: data.action === 'grant' ? award : id(20), action: data.action, request: data.request, reason: data.reason, revision: 'a'.repeat(64), review_token: 'fictional-receiving-proof',
            summary: { receiving, source, before: data.action === 'grant' ? null : record().credit, course: data.action === 'void' ? null : { course_id: course, version_id: publication, definition: { code: 'REC.301', title: 'Receiving seminar' } },
                credits_milli: data.request.credits_milli ?? null, grade_code: data.request.grade_code ?? null,
                counts_gpa: data.request.grade_code === 'A', term: data.action === 'void' ? null : { id: term, code: 'REC.26' } } };
        else if (path === root + 'confirm/') {
            if (state.stale) return route.fulfill({ status: 409, json: { error: 'The original evidence changed. Review the current records again.' } });
            state.granted = true; state.voided = data.action === 'void';
            if (data.request.credits_milli) state.units = data.request.credits_milli;
            if (data.request.grade_code) state.grade = data.request.grade_code;
            result = { award_id: award, operation_id: data.operation_id, status: 'recorded' };
        } else if (path === root + award + '/') result = record();
        else if (path === root + award + '/history/') result = { student_id: student, receiving_assignment_id: assignment, award_id: award,
            cursor: data.cursor, through_version: 1, items: [{ position: 1, action: 'grant', course_code: 'REC.301',
                course_title: 'Receiving seminar', term_code: 'REC.26', effective_at: '2026-08-10T10:00:00Z', reason: 'Fictional original receiving decision.', recorded_at: '2026-08-10T10:00:00Z', credits_milli: state.units, grade_code: state.grade }], next_cursor: null };
        else if (path.endsWith('/accepted-course/review/')) result = { operation_id: id(40), student_id: student, award_id: award,
            course_id: data.course_id, course_version_id: data.course_version_id, before: { course_code: 'REC.301' }, after: { course_code: 'REC.399' }, effective_on: data.effective_on, reason: data.reason, review_token: 'fictional-course-proof' };
        else if (path.endsWith('/accepted-course/commit/')) result = { operation_id: id(40) };
        else if (path.endsWith('/source-period/review/')) result = { ...data, operation_id: id(41), student_id: student, award_id: award,
            previous_term_id: term, term_code: 'REC.27', effective_at: data.effective_on + 'T00:00:00Z', review_token: 'fictional-posting-proof' };
        else if (path.endsWith('/source-period/commit/')) result = { operation_id: id(41) };
        if (state.alter && path.startsWith(root)) {
            result = structuredClone(result);
            state.alter(path.slice(root.length), result);
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return state;
}
async function open(page) {
    await page.goto('/admin/workspace/students/');
    await page.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await page.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Learner', exact: true }).click();
    await recordAction(page, 'Same-institution transfer evaluation');
}
async function evaluate(page) {
    await page.getByRole('button', { name: 'Evaluate completed-degree work', exact: true }).click();
    await page.getByRole('button', { name: 'Evaluate completed-degree work', exact: true }).click();
    await page.getByLabel('Published receiving definition', { exact: false }).selectOption(publication);
    await page.getByRole('combobox', { name: 'Posting term', exact: true }).selectOption(term);
    await page.getByLabel('Receiving grade', { exact: false }).selectOption('TR');
    await page.getByLabel('Evaluation reason', { exact: false }).fill('Fictional registrar review of original degree work.');
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
}
test('registrar reviews original evidence and a separate receiving award with preserved drafts', async ({ page }) => {
    const state = await fixture(page); await open(page); await evaluate(page);
    await page.getByRole('button', { name: 'Review evaluation', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Original <b>history</b>');
    await expect(page.locator('#drawer-body b')).toHaveCount(0);
    await expect(page.locator('#drawer-body')).toContainText('Grade excludes GPA');
    await page.getByRole('button', { name: 'Revise evaluation', exact: true }).click();
    await expect(page.getByLabel('Evaluation reason', { exact: false })).toHaveValue('Fictional registrar review of original degree work.');
    await expect(page.getByLabel('Published receiving definition', { exact: false })).toHaveValue(publication);
    await page.getByRole('button', { name: 'Review evaluation', exact: true }).click();
    await page.setViewportSize({ width: 320, height: 900 }); await accessible(page);
    await page.getByRole('button', { name: 'Confirm evaluation', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('REC.301');
    const call = state.calls.find(c => c.path === root + 'confirm/');
    expect(call.csrf).toBe('fictional-test-token'); expect(call.data.request.credits_milli).toBe(3000);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Student programs', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});
test('a stale source leaves the review editable and cannot appear accepted', async ({ page }) => {
    const state = await fixture(page, { stale: true }); await open(page); await evaluate(page);
    await page.getByRole('button', { name: 'Review evaluation', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm evaluation', exact: true }).click();
    await expect(page.locator('#drawer-body').getByRole('alert')).toContainText('Source evidence or receiving details may have changed.');
    expect(state.granted).toBe(false);
    await page.getByRole('button', { name: 'Revise evaluation', exact: true }).click();
    await expect(page.getByLabel('Receiving grade', { exact: false })).toHaveValue('TR');
    expect(state.errors).toEqual([]);
});
test('void and reinstatement keep source evidence and allow a corrected receiving amount', async ({ page }) => {
    const state = await fixture(page); state.granted = true; await open(page);
    await page.getByRole('button', { name: 'View evaluation', exact: true }).click();
    await page.getByRole('button', { name: 'Void receiving award', exact: true }).click();
    await page.getByLabel('Evaluation reason', { exact: false }).fill('Fictional reason for void.');
    await page.getByRole('button', { name: 'Review evaluation', exact: true }).click();
    const before = page.getByRole('region', { name: 'Current receiving award', exact: true });
    const after = page.getByRole('region', { name: 'Proposed receiving award', exact: true });
    await expect(before).toContainText('Receiving credits3');
    await expect(before).toContainText('Receiving gradeTR');
    await expect(after).toContainText('Receiving credits0');
    await expect(after).toContainText('No GPA contribution');
    await page.getByRole('button', { name: 'Confirm evaluation', exact: true }).click();
    await page.getByRole('button', { name: 'Reinstate receiving award', exact: true }).click();
    await page.getByLabel('Academic credits to accept', { exact: false }).fill('2');
    await page.getByLabel('Receiving grade', { exact: false }).selectOption('TR');
    await page.getByLabel('Evaluation reason', { exact: false }).fill('Fictional receiving reinstatement.');
    await page.getByRole('button', { name: 'Review evaluation', exact: true }).click();
    await expect(before).toContainText('No current grade');
    await expect(after).toContainText('Receiving credits2');
    await expect(after).toContainText('Receiving gradeTR');
    await page.getByRole('button', { name: 'Confirm evaluation', exact: true }).click();
    expect(state.units).toBe(2000); expect(state.voided).toBe(false);
    await expect(page.locator('#drawer-body')).toContainText('Bachelor of Arts');
    expect(await page.evaluate(() => Object.keys(localStorage).filter(k => /internal-transfer/i.test(k)))).toEqual([]);
    expect(state.errors).toEqual([]);
});
test('posting-term correction keeps the original completion read-only', async ({ page }) => {
    const state = await fixture(page); state.granted = true; await open(page);
    await page.getByRole('button', { name: 'View evaluation', exact: true }).click();
    await page.getByRole('button', { name: 'Correct posting term', exact: true }).click();
    await page.getByRole('combobox', { name: 'Posting term', exact: true }).selectOption(id(11));
    await page.getByLabel('Evaluation reason', { exact: false }).fill('Fictional posting attribution correction.');
    await expect(page.getByLabel('External completion date')).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 900 }); await accessible(page);
    await page.getByRole('button', { name: 'Review posting term', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm posting term', exact: true }).click();
    expect(state.calls.find(c => c.path.endsWith('/source-period/review/')).data.completed_on).toBe('2026-08-01');
    expect(state.errors).toEqual([]);
});

test('receiving-course correction uses a published definition and preserves the original evidence', async ({ page }) => {
    const state = await fixture(page); state.granted = true; await open(page);
    await page.getByRole('button', { name: 'View evaluation', exact: true }).click();
    await page.getByRole('button', { name: 'Correct receiving course', exact: true }).click();
    await page.getByRole('combobox', { name: 'Published receiving definition', exact: true }).selectOption(id(21));
    await page.getByLabel('Evaluation reason', { exact: false }).fill('Fictional receiving publication correction.');
    await page.getByRole('button', { name: 'Review receiving course', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('REC.301 → REC.399');
    await page.getByRole('button', { name: 'Confirm receiving course', exact: true }).click();
    const call = state.calls.find(c => c.path.endsWith('/accepted-course/review/'));
    expect(call.data.course_version_id).toBe(id(21)); expect(call.csrf).toBe('fictional-test-token');
    await expect(page.locator('#drawer-body')).toContainText('Original <b>history</b>');
    expect(state.errors).toEqual([]);
});

test('the transcript drilldown opens the receiving case rather than an external equivalency drawer', async ({ page }) => {
    const state = await fixture(page); state.granted = true;
    await page.goto('/admin/workspace/students/');
    await page.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await page.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Fictional Learner', exact: true }).click();
    await page.getByRole('button', { name: 'View transcript', exact: true }).click();
    await page.getByRole('button', { name: 'Review transfer award', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Same-institution transfer evaluation', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Back to equivalency', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Correct receiving units or grade', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});

for (const resource of ['page/', 'candidates/', award + '/', award + '/history/']) {
    test(`internal transfer read retries only ${resource} and keeps the original target`, async ({ page }) => {
        const state = await fixture(page);
        state.granted = true;
        await page.route('**' + root + resource, route => route.fulfill({ status: 503,
            json: { error: 'Fictional private diagnostics.' } }), { times: 1 });
        await open(page);
        const drawer = page.locator('#drawer-body');
        if (resource !== 'page/') await drawer.getByRole('button', {
            name: resource === 'candidates/' ? 'Evaluate completed-degree work' : 'View evaluation', exact: true,
        }).click();
        const retry = drawer.getByRole('button', { name: 'Retry transfer read' });
        await expect(retry).toBeVisible();
        await expect(drawer).not.toContainText('Fictional private diagnostics.');
        const before = state.calls.filter(call => call.path.startsWith(root)).length;
        await retry.press('Enter');
        await expect(retry).toHaveCount(0);
        await expect(drawer).toContainText(resource === 'page/' ? 'Receiving seminar'
            : resource === 'candidates/' ? 'Fictional receiving degree' : 'Fictional original receiving decision.');
        const reads = state.calls.filter(call => call.path.startsWith(root)).slice(before);
        expect(reads[0].path).toBe(root + resource);
        expect(reads.every(call => !/review|confirm/.test(call.path))).toBe(true);
        expect(state.errors).toEqual([]);
    });
}

for (const [resource, change] of [
    ['page/', data => { data.receiving = { ...data.receiving, student_id: id(77) }; }],
    ['candidates/', data => { data.receiving = { ...data.receiving, assignment_id: id(77) }; }],
    [award + '/', data => { data.id = id(77); }],
    [award + '/history/', data => { data.award_id = id(77); }],
]) {
    test(`internal transfer refuses a mismatched ${resource} before exposing a decision`, async ({ page }) => {
        const state = await fixture(page);
        state.granted = true;
        state.alter = (path, data) => { if (path === resource) change(data); };
        await open(page);
        const drawer = page.locator('#drawer-body');
        if (resource !== 'page/') await drawer.getByRole('button', {
            name: resource === 'candidates/' ? 'Evaluate completed-degree work' : 'View evaluation', exact: true,
        }).click();
        await expect(drawer.getByRole('alert').filter({ hasText: 'This transfer is unavailable' })).toBeFocused();
        await expect(drawer).not.toContainText('Receiving seminar');
        await expect(drawer).not.toContainText('Fictional Learner');
        await expect(drawer).not.toContainText('Fictional original receiving decision.');
        expect(state.errors).toEqual([]);
    });
}

test('an older receiving search cannot replace a later course result or its draft', async ({ page }) => {
    const state = await fixture(page);
    await open(page);
    await evaluate(page);
    await page.getByText('Find receiving course', { exact: true }).first().click();
    const search = page.getByRole('searchbox', { name: 'Find receiving course' });
    let release;
    const held = new Promise(resolve => { release = resolve; });
    const path = root + 'search/';
    await page.route('**' + path, async route => {
        await held;
        await route.fulfill({ json: { student_id: student, receiving_assignment_id: assignment, search: 'older',
            after: null, items: [{ id: id(67), code: 'OLD.100', title: 'Obsolete result' }], next_after: null } });
    }, { times: 1 });
    await search.fill('older');
    const sent = page.waitForRequest(request => request.url().endsWith(path));
    await search.press('Enter');
    await sent;
    await search.fill('Receiving');
    await search.press('Enter');
    await expect(page.getByRole('button', { name: /Select course: REC.301/ })).toBeVisible();
    const done = page.waitForResponse(response => response.url().endsWith(path));
    release();
    await done;
    await expect(page.locator('#drawer-body')).not.toContainText('Obsolete result');
    await expect(page.getByLabel('Evaluation reason', { exact: false })).toHaveValue('Fictional registrar review of original degree work.');
    await expect(page.getByLabel('Published receiving definition', { exact: false })).toHaveValue(publication);
    expect(state.errors).toEqual([]);
});

test('publication reads clear the entire private transfer when another course is returned', async ({ page }) => {
    const state = await fixture(page);
    state.alter = (path, data) => { if (path.endsWith('/publications/')) data.course_id = id(95); };
    await open(page);
    const evaluate = page.getByRole('button', { name: 'Evaluate completed-degree work', exact: true });
    await evaluate.click();
    await evaluate.click();
    await expect(page.locator('#drawer-body')).toContainText('This transfer is unavailable');
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional original arts');
    await expect(page.getByRole('button', { name: 'Review evaluation' })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('a lost receiving confirmation retries exactly and cannot be revised while uncertain', async ({ page }) => {
    const state = await fixture(page);
    await open(page);
    await evaluate(page);
    await page.getByRole('button', { name: 'Review evaluation', exact: true }).click();
    const attempts = [];
    await page.route('**' + root + 'confirm/', async route => {
        attempts.push(route.request().postData());
        if (attempts.length === 1) await route.abort('failed');
        else await route.fallback();
    });
    await page.getByRole('button', { name: 'Confirm evaluation', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original confirmation', exact: true });
    await expect(retry).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Revise evaluation', exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Back to record', exact: true })).toBeDisabled();
    await page.setViewportSize({ width: 320, height: 900 });
    await accessible(page);
    await retry.press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('Fictional original receiving decision.');
    expect(attempts).toHaveLength(2);
    expect(attempts[1]).toBe(attempts[0]);
    expect(state.errors).toEqual([]);
});

for (const fault of ['wrong award', 'old history', 'wrong student']) {
    test(`receiving receipt comparison clears the drawer on ${fault}`, async ({ page }) => {
        const state = await fixture(page);
        state.granted = true;
        await open(page);
        const drawer = page.locator('#drawer-body');
        await page.route('**' + root + award + '/decisions/' + id(20) + '/', route => route.fulfill({ json: {
            student_id: student, receiving_assignment_id: assignment, award_id: award, operation_id: id(20),
            position: 2, action: 'amend', credits_milli: 1500, grade_code: 'TR', recorded_at: '2026-08-10T13:00:00Z',
        } }));
        await drawer.getByText('Find a saved receiving decision', { exact: true }).click();
        await drawer.getByLabel('Receiving decision reference', { exact: true }).fill(award + '/' + id(20));
        await drawer.getByRole('button', { name: 'Check saved receiving decision', exact: true }).press('Enter');
        await expect(drawer.getByRole('heading', { name: 'Original receiving decision', exact: true })).toBeFocused();
        state.alter = (resource, result) => {
            if (resource !== award + '/') return;
            result.history_version = fault === 'old history' ? 1 : 3;
            if (fault === 'wrong award') result.credit.source_id = id(28);
            if (fault === 'wrong student') result.credit.student_id = id(29);
        };
        await drawer.getByRole('button', { name: 'Compare current receiving award', exact: true }).press('Enter');
        await expect(drawer).toContainText('Private details have been cleared.');
        await expect(drawer).not.toContainText(award);
        expect(state.errors).toEqual([]);
    });
}

for (const fault of ['wrong award', 'wrong decision', 'access lost']) {
    test(`receiving decision recovery clears private controls on ${fault}`, async ({ page }) => {
        const state = await fixture(page);
        state.granted = true;
        await open(page);
        await page.getByRole('button', { name: 'View evaluation', exact: true }).click();
        await page.getByRole('button', { name: 'Void receiving award', exact: true }).click();
        await page.getByLabel('Evaluation reason', { exact: false }).fill('Fictional withdrawal evidence.');
        await page.getByRole('button', { name: 'Review evaluation', exact: true }).click();
        await page.route('**' + root + 'confirm/', route => route.abort('failed'));
        await page.getByRole('button', { name: 'Confirm evaluation', exact: true }).click();
        await page.route('**' + root + award + '/decisions/' + id(20) + '/', route => route.fulfill({
            status: fault === 'access lost' ? 403 : 200,
            json: { student_id: student, receiving_assignment_id: assignment, action: 'void',
                award_id: fault === 'wrong award' ? id(88) : award, operation_id: fault === 'wrong decision' ? id(90) : id(20),
                credits_milli: null, grade_code: null, position: 2, recorded_at: '2026-08-10T13:00:00Z' },
        }));
        await page.getByRole('button', { name: 'Check saved receiving decision', exact: true }).press('Enter');
        await expect(page.locator('#drawer-body')).toContainText('Private details have been cleared.');
        await expect(page.locator('#drawer-body')).not.toContainText('Fictional withdrawal evidence.');
        await expect(page.locator('[data-private-confirmation-pending]')).toHaveCount(0);
        expect(state.errors).toEqual([]);
    });
}

for (const [field, alter] of [
    ['source quantity', summary => summary.source.credits_milli = 2000],
    ['source grade', summary => summary.source.grade.code = 'C'],
    ['source completion', summary => summary.source.completed_on = '2026-07-01'],
    ['credential', summary => summary.source.source_credential_id = id(55)],
    ['publication', summary => summary.course.version_id = id(56)],
    ['term', summary => summary.term.id = id(57)],
    ['GPA treatment', summary => summary.counts_gpa = true],
    ['quantity', summary => summary.credits_milli = 2000],
]) {
    test(`a changed ${field} in the review clears the receiving draft`, async ({ page }) => {
        const state = await fixture(page);
        state.alter = (path, data) => { if (path === 'review/') alter(data.summary); };
        await open(page); await evaluate(page);
        await page.getByRole('button', { name: 'Review evaluation', exact: true }).click();
        const drawer = page.locator('#drawer-body');
        await expect(drawer).toContainText('Private details have been cleared');
        await expect(drawer).not.toContainText('Fictional Learner');
        await expect(drawer.getByRole('button', { name: 'Confirm evaluation' })).toHaveCount(0);
        expect(state.errors).toEqual([]);
    });
}

test('a failed review unlocks the original draft and a denied retry clears it', async ({ page }) => {
    const state = await fixture(page);
    await open(page); await evaluate(page);
    let release;
    const pending = new Promise(resolve => { release = resolve; });
    await page.route('**/internal-transfers/review/', async route => {
        await pending;
        await route.fulfill({ status: 503, json: { error: 'Review unavailable.' } });
    }, { times: 1 });
    const reason = page.getByLabel('Evaluation reason', { exact: false });
    const review = page.getByRole('button', { name: 'Review evaluation', exact: true });
    await review.click();
    await expect(reason.locator('xpath=ancestor::form')).toHaveJSProperty('inert', true);
    release();
    await expect(review).toBeEnabled();
    await expect(reason).toHaveValue('Fictional registrar review of original degree work.');
    await expect(page.getByLabel('Published receiving definition', { exact: false })).toHaveValue(publication);
    await page.route('**/internal-transfers/review/', route => route.fulfill({ status: 403, json: {} }));
    await review.click();
    await expect(page.locator('#drawer-body')).toContainText('Private details have been cleared');
    await expect(reason).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

for (const [field, value] of Object.entries({ completed_milli: 2000, grade_code: 'B', counts_gpa: true, term_id: id(92) })) {
    test('a changed receiving ' + field + ' cannot be used as the prior award for a void', async ({ page }) => {
        const state = await fixture(page);
        state.granted = true;
        state.alter = (path, data) => { if (path === 'review/') data.summary.before[field] = value; };
        await open(page);
        await page.getByRole('button', { name: 'View evaluation', exact: true }).click();
        await page.getByRole('button', { name: 'Void receiving award', exact: true }).click();
        await page.getByLabel('Evaluation reason', { exact: false }).fill('Fictional review of the prior award.');
        await page.getByRole('button', { name: 'Review evaluation', exact: true }).click();
        await expect(page.locator('#drawer-body')).toContainText('Private details have been cleared');
        expect(state.calls.some(call => call.path.endsWith('/confirm/'))).toBe(false);
        expect(state.errors).toEqual([]);
    });
}

for (const fault of ['interrupted', 'revision', 'position', 'missing prior term']) {
    test('receiving history verifies a later page after ' + fault, async ({ page }) => {
        const state = await fixture(page);
        state.granted = true;
        state.alter = (path, data) => { if (path === award + '/') data.history_version = 21; };
        const calls = [];
        await page.route('**' + root + award + '/history/', route => {
            const { cursor } = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
            calls.push(cursor);
            if (fault === 'interrupted' && calls.length === 2) return route.abort('failed');
            const common = { recorded_at: '2026-08-10T10:00:00Z', effective_at: '2026-08-09T10:00:00Z' };
            const items = cursor === null ? Array.from({ length: 20 }, (_, i) => ({ ...common, position: i + 1,
                action: i ? 'amend' : 'grant', credits_milli: i % 2 ? 2000 : 3000, grade_code: 'TR',
                reason: 'Fictional prior decision ' + (i + 1), ...(i ? {} : { course_code: 'REC.301',
                    course_title: 'Receiving seminar', term_code: 'REC.25' }) })) : [
                { ...common, action: 'posting_term_changed', previous_term_code: fault === 'missing prior term' ? null : 'REC.25',
                    term_code: 'REC.26', position: fault === 'position' ? 20 : 21, grade_code: null,
                    credits_milli: null, reason: 'Fictional final term correction' },
            ];
            return route.fulfill({ json: { student_id: student, receiving_assignment_id: assignment, award_id: award,
                cursor, items, through_version: cursor && fault === 'revision' ? 22 : 21, next_cursor: cursor ? null : 'continue' } });
        });
        await open(page);
        await page.getByRole('button', { name: 'View evaluation', exact: true }).click();
        const drawer = page.locator('#drawer-body');
        await drawer.getByRole('button', { name: 'More decisions' }).press('Enter');
        if (fault === 'interrupted') {
            await expect(drawer).toContainText('Fictional prior decision 20');
            await drawer.getByRole('button', { name: 'Retry transfer read' }).press('Enter');
            const latest = drawer.getByRole('region', { name: 'Receiving posting term changed', exact: true });
            await expect(latest).toBeFocused();
            await expect(latest).toContainText('Previous posting termREC.25');
            await expect(latest).toContainText('Posting termREC.26');
            await expect(latest).toContainText('Effective date2026-08-09');
            expect(calls).toEqual([null, 'continue', 'continue']);
        } else {
            await expect(drawer).toContainText('Private details have been cleared');
            await expect(drawer).not.toContainText('Fictional prior decision');
            await expect(drawer).not.toContainText('Fictional final term correction');
        }
        expect(state.errors).toEqual([]);
    });
}
