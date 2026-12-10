const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction, workspaceTool } = require('./support/workspace-actions.cjs');
const { start, facts, post, register, recoverNoticeAcknowledgment } = require('./student-workflows-helpers.cjs');
const officer = { 'X-Fictional-Staff': '1' }, approver = { 'X-Fictional-Grade-Approver': '1' };
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
const preserved = value => ({ person: value.persons, students: value.students, enrollment: value.enrollment_id,
    credit: value.credit_id, status: value.enrollment_status, balance: value.balance_minor, finance: value.financial_digest });
async function setup(page, comparisonPolicy = false) {
    const ids = await start(page, '?final_grading=1' + (comparisonPolicy ? '&comparison_policy=1' : '')); await register(page);
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(officer); await office.goto('/admin/');
    await json(office, '/sis/grade-change-policy/', { mode: 'approval', revision: 0 }, officer);
    const reviewer = await page.context().newPage(); await reviewer.setExtraHTTPHeaders(approver); await reviewer.goto('/admin/');
    return { ids, office, reviewer, base: `/sis/sections/${ids.section}`, registered: await facts(page) };
}
async function gradeReview(state, code, units = null) {
    const { office, ids, base } = state;
    await office.goto('/admin/workspace/sections/');
    await office.getByRole('button', { name: 'JOURNEY.101', exact: true }).click();
    await office.getByRole('button', { name: 'Grade & attendance', exact: true }).click();
    await office.getByRole('button', { name: /^(Record|Review) final grade$/, exact: true }).click();
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, {}, officer);
    await office.getByLabel('Institutional grade', { exact: false }).selectOption(choices.items.find(item => item.code === code).id);
    await office.getByRole('textbox', { name: /^(Decision note|Reason for correction)/ }).fill('Fictional confidential verified marking and credit evidence.');
    if (units !== null) {
        await office.getByLabel('Correct credit units', { exact: true }).check();
        await office.getByLabel('Corrected attempted credits', { exact: false }).fill(units);
    }
    const review = office.waitForResponse(response => new URL(response.url()).pathname === `${base}/final-grades/review/`);
    await office.getByRole('button', { name: choices.posted ? 'Review request' : 'Review final grade', exact: true }).click();
    return (await (await review).json());
}
async function recover(page, path, label, loseRead = null, savedPath = null) {
    let original, receipt, count = 0, failRead = false;
    if (loseRead) await page.route(loseRead, async route => {
        if (failRead) { failRead = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current read.' } }); }
        return route.continue();
    });
    await page.route(path, async route => {
        const data = payload(route.request());
        if (++count === 1) {
            original = data; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            if (!loseRead) return route.abort('failed');
            failRead = true; return route.fulfill({ response });
        }
        expect(data).toEqual(original); return route.continue();
    });
    await page.getByRole('button', { name: label, exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled(); await expect(page.getByRole('button', { name: 'Change review', exact: true })).toBeDisabled();
    await page.keyboard.press('Escape'); await expect(page.locator('#record-drawer')).toBeVisible();
    if (savedPath) {
        await page.route('**' + savedPath, route => route.fulfill({status:503,json:{}}), {times:1});
        const check = page.getByRole('button',{name:'Check saved grade correction decision',exact:true});
        await check.press('Enter');
        await expect(page.locator('#drawer-body').getByRole('alert')
            .filter({hasText:'Could not read a saved grade correction decision'})).toBeVisible();
        await expect(retry).toBeEnabled();
        await check.press('Enter');
        await expect(page.locator('#drawer-body').getByRole('heading',{name:'Saved grade correction decision',exact:true})).toBeFocused();
        await expect(page.locator('#drawer-body')).not.toContainText('Fictional confidential independent institutional review.');
    } else {
        await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    }
    expect(count).toBe(savedPath ? 1 : 2); await page.unroute(path); if (loseRead) await page.unroute(loseRead);
    return { original, receipt };
}
async function requestRecord(reviewer, id) {
    await reviewer.goto('/admin/workspace/students/');
    await reviewer.getByRole('button', { name: 'Review requested grade corrections', exact: true }).click();
    await reviewer.getByRole('button', { name: 'Review request', exact: true }).click();
    return json(reviewer, `/sis/grade-changes/${id}/`, undefined, approver);
}
async function decisionReview(reviewer, outcome = 'approved') {
    await reviewer.getByRole('combobox', { name: 'Decision', exact: true }).selectOption(outcome);
    await reviewer.getByRole('textbox', { name: 'Reason for decision', exact: true }).fill('Fictional confidential independent institutional review.');
    const reply = reviewer.waitForResponse(response => new URL(response.url()).pathname.endsWith('/review/'));
    await reviewer.getByRole('button', { name: 'Review decision', exact: true }).click(); return (await (await reply).json());
}
async function ownerRecord(page, code, credits) {
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: /^View unofficial record ·/ }).click();
    await expect(page.getByRole('dialog').getByRole('cell', { name: code, exact: true })).toBeVisible();
    if (credits) await expect(page.getByRole('dialog')).toContainText(credits);
    expect(await page.getByRole('dialog').innerText()).not.toMatch(/confidential|review_token|actor_id/);
}
async function ownerNotice(page, expected, interrupted = false) {
    await page.goto('/portal/student/'); await page.locator('#campus-notifications-open').click();
    if (interrupted) await recoverNoticeAcknowledgment(page, 'academic', 'View academic record', 'Open this academic record');
    else await page.getByRole('button', { name: 'View academic record', exact: true }).click();
    const dialog = page.locator('.workspace-notification-dialog');
    await expect(dialog).toContainText('Current final grade');
    await expect(dialog.getByText(expected, { exact: true })).toBeVisible();
    expect(await dialog.innerText()).not.toMatch(/confidential|review_token|actor_id/);
}
async function newRequest(state, code, version, units = null) {
    const { office, ids, base, registered } = state;
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, {}, officer);
    const review = await json(office, `${base}/final-grades/review/`, { student_id: ids.student,
        enrollment_id: registered.enrollment_id, grade_id: choices.items.find(item => item.code === code).id,
        version, ...(units === null ? {} : { attempted_milli: units }), reason: 'Fictional later independent correction evidence.' }, officer);
    return json(office, `${base}/final-grades/commit/`, { student_id: ids.student, review_token: review.review_token }, officer);
}

test('final grading and combined correction reach independent approval and private student records while exact retries preserve later grades', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { ids, office, reviewer, base } = state;
    const initial = await gradeReview(state, 'B');
    const initialAccepted = await recover(office, '**/final-grades/commit/', 'Confirm final grade');
    const graded = await facts(page); expect(preserved(graded)).toEqual(preserved(state.registered));
    await ownerNotice(page, 'B', true);
    const api = `/portal/api/academic-records/${graded.credit_id}/`;
    const savedPath = `/portal/student/grades/records/${graded.credit_id}/`;
    const shortcut = page.getByRole('link', { name: 'Open this academic record', exact: true });
    await expect(shortcut).toHaveAttribute('href', savedPath);
    const paths = [];
    const track = request => paths.push(new URL(request.url()).pathname);
    page.on('request', track);
    let fail = true;
    await page.route(`**${api}`, route => {
        if (!fail) return route.continue();
        fail = false;
        return route.fulfill({ status: 409, json: { error: 'Fictional private read error' } });
    });
    await shortcut.click();
    const content = page.locator('#campus-service-content');
    const grade = code => content.getByText(code, { exact: true });
    const refresh = content.getByRole('button', { name: 'Refresh academic record', exact: true });
    const openGrades = content.getByRole('link', { name: 'Open Grades & academic status', exact: true });
    await expect(content.getByRole('alert')).toContainText('could not be loaded');
    await expect(openGrades).toHaveAttribute('href', '/portal/student/grades/');
    await refresh.press('Enter');
    await expect(grade('B')).toBeVisible();
    expect(paths.filter(path => path === api)).toHaveLength(2);
    expect(paths).not.toContain('/portal/api/me/');
    page.off('request', track);
    await page.unroute(`**${api}`);
    await expect(openGrades).toHaveAttribute('href', `/portal/student/grades/#credit-${graded.credit_id}`);
    await page.route(`**/portal/api/students/${ids.student}/transcript/`, route => route.fulfill({
        status: 409, json: { error: 'Fictional record list error.' },
    }), { times: 1 });
    await openGrades.press('Enter');
    const table = content.getByRole('table', { name: 'Your unofficial academic record', exact: true });
    await content.getByRole('button', { name: 'Retry academic record', exact: true }).press('Enter');
    const returned = table.getByRole('row').filter({ has: page.getByRole('cell', { name: 'B', exact: true }) });
    const focusedCourse = returned.getByRole('cell').first().locator('[tabindex="-1"]');
    await expect(focusedCourse).toBeFocused();
    await expect(page).toHaveURL(/\/portal\/student\/grades\/$/);
    await page.goto(savedPath);
    await page.locator('#campus-notifications-open').click();
    await page.getByRole('button', { name: 'View academic record', exact: true }).click();
    await page.locator('.workspace-notification-dialog').getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(shortcut).toHaveCount(0);
    const savedShell = await page.goto(savedPath);
    expect(savedShell.headers()['referrer-policy']).toBe('no-referrer');
    expect(savedShell.headers()['cache-control']).toContain('no-store');
    await expect(grade('B')).toBeVisible();
    expect(await facts(page)).toEqual(graded);
    await ownerRecord(page, 'B');
    const correction = await gradeReview(state, 'A', '1.5');
    expect(correction).toMatchObject({ requires_approval: true, credit_unit_summary: { attempted_milli: 1500 } });
    const requested = await recover(office, '**/final-grades/commit/', 'Submit request');
    const requestId = requested.receipt.operation_id, requestBase = `/sis/grade-changes/${requestId}/`;
    const pending = await facts(page); expect(preserved(pending)).toEqual(preserved(graded));
    await ownerRecord(page, 'B');
    expect((await post(office, requestBase + 'review/', { outcome: 'approved', reason: 'Fictional forbidden self approval.' }, officer)).status()).toBe(403);
    expect((await post(page, requestBase + 'review/', { outcome: 'approved', reason: 'Fictional owner cannot approve.' })).status()).toBe(403);
    const record = await requestRecord(reviewer, requestId);
    expect(record).toMatchObject({ status: 'pending', can_approve: true, credit_unit_summary: { attempted_milli: 1500 } });
    const approval = await decisionReview(reviewer);
    await reviewer.setViewportSize({ width: 320, height: 950 }); await reviewer.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page: reviewer }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await reviewer.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const resolutionPath = requestBase + 'receipts/' + approval.operation_id + '/';
    const approved = await recover(reviewer, '**/grade-changes/*/commit/', 'Confirm decision', '**/grade-changes/' + requestId + '/', resolutionPath);
    expect((await json(reviewer, resolutionPath, undefined, approver)).grade_code).toBe('A');
    await json(page, resolutionPath, undefined, {}, 403);
    const after = await facts(page); expect(preserved(after)).toEqual(preserved(graded));
    await ownerNotice(page, 'A'); await ownerRecord(page, 'A', '1.5');
    await page.goto(savedPath);
    await expect(grade('A')).toBeVisible();
    await expect(content).toContainText('1.5');
    await expect(content).not.toContainText('Fictional confidential independent institutional review.');
    await openGrades.press('Enter');
    const corrected = table.getByRole('row').filter({ has: page.getByRole('cell', { name: 'A', exact: true }) });
    await expect(corrected.getByRole('cell').first().locator('[tabindex="-1"]')).toBeFocused();
    await expect(corrected.getByRole('cell', { name: '1.5', exact: true }).first()).toBeVisible();
    await page.goto(savedPath);
    await expect(grade('A')).toBeVisible();
    const denied = await page.request.get(api, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } });
    expect(denied.status()).toBe(403);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    const ownerUpdates = await json(page, '/portal/api/academic-updates/?include_read=1');
    expect(ownerUpdates.items).toHaveLength(1);
    expect(JSON.stringify(ownerUpdates)).not.toMatch(/confidential|review_token|credit_id|grade_points|reason/);
    const history = await json(office, `${base}/students/${ids.student}/grade-history/`, { cursor: null }, officer);
    expect(JSON.stringify(history)).toContain('B'); expect(JSON.stringify(history)).toContain('A');
    const later = await newRequest(state, 'B', 2);
    const laterReview = await json(reviewer, `/sis/grade-changes/${later.operation_id}/review/`,
        { outcome: 'approved', reason: 'Fictional later independent approved correction.' }, approver);
    await json(reviewer, `/sis/grade-changes/${later.operation_id}/commit/`, { review_token: laterReview.review_token }, approver);
    const final = await facts(page);
    await refresh.press('Enter');
    await expect(grade('B')).toBeVisible();
    await expect(grade('A')).toHaveCount(0);
    await ownerRecord(page, 'B', '1.5');
    await json(office, `${base}/final-grades/commit/`, initialAccepted.original, officer);
    await json(office, `${base}/final-grades/commit/`, requested.original, officer);
    await reviewer.goto('/admin/workspace/students/');
    await reviewer.getByRole('button',{name:'Review requested grade corrections',exact:true}).click();
    await reviewer.getByRole('button',{name:'Find saved grade correction decision',exact:true}).click();
    const savedRequest = reviewer.getByRole('textbox',{name:'Grade correction request reference',exact:true});
    const savedDecision = reviewer.getByRole('textbox',{name:'Grade correction decision reference',exact:true});
    await savedRequest.fill(requestId);await savedDecision.fill(laterReview.operation_id);await savedDecision.press('Enter');
    await expect(reviewer.locator('#drawer-body').getByRole('alert')).toContainText('Could not read a saved grade correction decision');
    await savedDecision.fill(approval.operation_id);await savedDecision.press('Enter');
    await expect(reviewer.locator('#drawer-body').getByRole('heading',{name:'Saved grade correction decision',exact:true})).toBeFocused();
    await expect(reviewer.locator('#drawer-body')).toContainText('Grade recorded by this decision');
    expect((await json(reviewer, resolutionPath, undefined, approver)).grade_code).toBe('A');
    expect(await json(reviewer, requestBase + 'commit/', approved.original, approver)).toEqual(approved.receipt);
    expect(await facts(page)).toEqual(final);
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, {}, officer);
    expect(choices).toMatchObject({ current_grade_code: 'B', current_credit_quantities: { attempted_milli: 1500 } });
    expect(initial.review_token).toBeTruthy(); expect(approval.review_token).toBeTruthy();
    expect((await post(reviewer, requestBase + 'commit/', approved.original, { ...approver, 'X-CSRF-Token': '' })).status()).toBe(403);
    const noticeId = ownerUpdates.items[0].id;
    expect((await page.request.get(`/portal/api/academic-updates/${noticeId}/`, { headers: { 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('revoked independent approval and competing cancellation refuse old confirmations while rejection preserves the posted record', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, reviewer, base } = state;
    await gradeReview(state, 'B'); await office.getByRole('button', { name: 'Confirm final grade', exact: true }).click();
    await expect(office.locator('#drawer-title')).not.toHaveText('Confirm final grade');
    const requested = await newRequest(state, 'A', 1), requestBase = `/sis/grade-changes/${requested.operation_id}/`;
    await requestRecord(reviewer, requested.operation_id); await decisionReview(reviewer);
    const pending = await facts(page); await page.request.post('/fixture/final-grade-authority/');
    await reviewer.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect(reviewer.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    expect(await reviewer.locator('#drawer-body').innerText()).not.toContain('confidential'); expect(await facts(page)).toEqual(pending);
    await page.request.post('/fixture/final-grade-authority/?restore=1');
    await requestRecord(reviewer, requested.operation_id); await decisionReview(reviewer);
    const cancelReview = await json(office, requestBase + 'review/', { outcome: 'cancelled', reason: 'Fictional requester cancels the pending correction.' }, officer);
    await json(office, requestBase + 'commit/', { review_token: cancelReview.review_token }, officer);
    const cancelled = await facts(page);
    await reviewer.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect(reviewer.locator('#drawer-body')).toContainText('This review is no longer current');
    await expect(reviewer.getByRole('button', { name: 'Confirm decision', exact: true })).toBeDisabled();
    expect(await facts(page)).toEqual(cancelled);
    await reviewer.getByRole('button', { name: 'Change review', exact: true }).click();
    await expect(reviewer.locator('#drawer-body')).toContainText('cancelled');
    await expect(reviewer.getByRole('button', { name: 'Review decision', exact: true })).toHaveCount(0);
    const next = await newRequest(state, 'A', 1);
    await requestRecord(reviewer, next.operation_id); await decisionReview(reviewer, 'rejected');
    const rejected = await recover(reviewer, '**/grade-changes/*/commit/', 'Confirm decision');
    const after = await facts(page); expect(preserved(after)).toEqual(preserved(pending));
    await ownerRecord(page, 'B');
    expect(await json(reviewer, `/sis/grade-changes/${next.operation_id}/commit/`, rejected.original, approver)).toEqual(rejected.receipt);
    expect(await facts(page)).toEqual(after);
});

async function coursework(state) {
    const { office, ids, base, registered } = state;
    const assignment = await json(office, `${base}/assignments/`, { title: 'Fictional retained coursework',
        possible_hundredths: 1000, due_on: '2026-11-01' }, officer, 201);
    const definition = await json(office, `/sis/assignments/${assignment.id}/`, undefined, officer);
    await json(office, `/sis/assignments/${assignment.id}/scores/`, { student_id: ids.student, earned_hundredths: 800,
        version: 0, assignment_revision: definition.revision, enrollment_id: registered.enrollment_id }, officer);
    return assignment.id;
}
const ownerScoreButton = page => page.getByRole('button', { name: /JOURNEY\.101.*assignment scores/, exact: false });

test('owner grades recover independent record and coursework reads through actual final posting and independent credit correction', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, reviewer, ids, base } = state; await coursework(state);
    await gradeReview(state, 'B'); const posted = await recover(office, '**/final-grades/commit/', 'Confirm final grade');
    const graded = await facts(page); let recordFails = true, scoreFails = true, recordCalls = 0, scoreCalls = 0;
    const recordPath = `/portal/api/students/${ids.student}/transcript/`, scorePath = `/portal/api/students/${ids.student}/sections/${ids.section}/scores/`;
    await page.route('**' + recordPath, route => { recordCalls++; if (recordFails) { recordFails = false;
        return route.fulfill({ status: 503, json: { error: 'Fictional private record service trace.' } }); } return route.continue(); });
    await page.route('**' + scorePath, route => { scoreCalls++; if (scoreFails) { scoreFails = false;
        return route.fulfill({ status: 409, json: { error: 'Fictional private coursework service trace.' } }); } return route.continue(); });
    await page.goto('/portal/student/grades/');
    await expect(page.getByRole('button', { name: 'Retry academic record', exact: true })).toBeVisible();
    await ownerScoreButton(page).click(); const dialog = page.getByRole('dialog');
    await expect(dialog.getByRole('alert')).toBeFocused();
    await dialog.getByRole('button', { name: 'Retry assignment scores', exact: true }).click();
    await expect(dialog.getByRole('table', { name: 'Your assignment scores', exact: true })).toContainText('Fictional retained coursework');
    await expect(dialog).toContainText('80.00%');
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click(); await expect(ownerScoreButton(page)).toBeFocused();
    await page.getByRole('button', { name: 'Retry academic record', exact: true }).click();
    const record = page.getByRole('table', { name: 'Your unofficial academic record', exact: true });
    await expect(record.getByRole('cell', { name: 'B', exact: true })).toBeVisible();
    expect({ recordCalls, scoreCalls }).toEqual({ recordCalls: 2, scoreCalls: 2 }); expect(await facts(page)).toEqual(graded);
    await gradeReview(state, 'A', '1.5'); const requested = await recover(office, '**/final-grades/commit/', 'Submit request');
    await requestRecord(reviewer, requested.receipt.operation_id); await decisionReview(reviewer);
    await recover(reviewer, '**/grade-changes/*/commit/', 'Confirm decision');
    const corrected = await facts(page); expect(preserved(corrected)).toEqual(preserved(graded));
    await page.getByRole('button', { name: 'Refresh grades and coursework', exact: true }).click();
    await expect(record.getByRole('cell', { name: 'A', exact: true })).toBeVisible(); await expect(record).toContainText('1.5');
    await ownerScoreButton(page).click(); await expect(dialog).toContainText('80.00%'); await expect(dialog).not.toContainText('confidential');
    await json(office, `${base}/final-grades/commit/`, posted.original, officer);
    await json(office, `${base}/final-grades/commit/`, requested.original, officer);
    expect(await facts(page)).toEqual(corrected);
    expect((await page.request.get(scorePath, { headers: { 'X-Fictional-Outsider': '1' } })).status()).toBe(404);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('owner score denial clears an earlier accepted academic response and fresh access restores actual coursework without changing protected facts', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids } = state; await coursework(state);
    await gradeReview(state, 'B'); await recover(office, '**/final-grades/commit/', 'Confirm final grade');
    const before = await facts(page); let release, accepted;
    const held = new Promise(resolve => { release = resolve; });
    const recordPath = `/portal/api/students/${ids.student}/transcript/`, scorePath = `/portal/api/students/${ids.student}/sections/${ids.section}/scores/`;
    await page.route('**' + recordPath, async route => {
        const response = await route.fetch(); expect(response.status()).toBe(200); accepted = await response.json();
        await held; await route.fulfill({ response });
    });
    await page.route('**' + scorePath, async route => {
        const response = await route.fetch({ headers: { ...route.request().headers(), 'X-Fictional-Outsider': '1' } });
        expect(response.status()).toBe(404); await route.fulfill({ response });
    });
    await page.goto('/portal/student/grades/'); await expect.poll(() => accepted?.items?.length).toBe(1);
    await ownerScoreButton(page).click(); const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('Private grade and coursework details have been cleared');
    await expect(page.locator('#campus-dialog-title')).toHaveText('Assignment scores');
    release(); await page.waitForTimeout(150);
    await expect(page.getByRole('table', { name: 'Your unofficial academic record', exact: true })).toHaveCount(0);
    await expect(ownerScoreButton(page)).toHaveCount(0); expect(await page.locator('#campus-main').innerText()).not.toContain('JOURNEY.101');
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click();
    await page.unroute('**' + recordPath); await page.unroute('**' + scorePath);
    await page.getByRole('button', { name: 'Refresh grades and coursework', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your unofficial academic record', exact: true }).getByRole('cell', { name: 'B', exact: true })).toBeVisible();
    await ownerScoreButton(page).click(); await expect(dialog).toContainText('Fictional retained coursework'); await expect(dialog).toContainText('80.00%');
    expect(await facts(page)).toEqual(before); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

async function initialCertificationGrade(state) {
    await gradeReview(state, 'B');
    await state.office.getByRole('button', { name: 'Confirm final grade', exact: true }).click();
    await expect(state.office.getByRole('button', { name: 'Confirm final grade', exact: true })).toHaveCount(0);
    const choices = await json(state.office, `${state.base}/students/${state.ids.student}/grade-choices/`, {}, officer);
    expect(choices.current_grade_code).toBe('B');
}
async function certificationOffice(state) {
    const { office } = state;
    await office.goto('/admin/workspace/sections/');
    await office.getByRole('button', { name: 'JOURNEY.101', exact: true }).click();
    await recordAction(office, 'Class grade certification');
    await expect(office.getByLabel('Certification reason', { exact: true })).toBeVisible();
}
async function certificationReview(office, reason = 'Fictional separately verified class-grade observation.') {
    await office.getByLabel('Certification reason', { exact: true }).fill(reason);
    const ack = office.getByRole('checkbox'); if (await ack.count()) await ack.check();
    await office.getByRole('button', { name: 'Review certification', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Confirm certification', exact: true })).toBeEnabled();
}
async function recordCertification(state, reason) {
    const base = state.base + '/grade-certification/';
    const plan = await json(state.office, base + 'review/', { reason, acknowledged_history_gaps: true }, officer);
    const original = Object.fromEntries(['operation_id', 'revision', 'expected_version', 'reason', 'acknowledged_history_gaps', 'review_token'].map(key => [key, plan[key]]));
    return { original, receipt: await json(state.office, base + 'confirm/', original, officer) };
}
async function approveGrade(state, request) {
    const base = `/sis/grade-changes/${request.operation_id}/`;
    const decision = await json(state.reviewer, base + 'review/', { outcome: 'approved', reason: 'Fictional independent grade and credit-unit evidence.' }, approver);
    await json(state.reviewer, base + 'commit/', { review_token: decision.review_token }, approver);
}

test('class certification original recovery preserves later approved grade quantities and later certification while retained rosters keep their own facts', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, base } = state; await initialCertificationGrade(state);
    await certificationOffice(state); await certificationReview(office);
    let original, receipt, attempts = 0;
    await office.route('**/grade-certification/confirm/', async route => {
        const command = payload(route.request());
        if (++attempts === 1) { original = command; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); return route.abort('failed'); }
        expect(command).toEqual(original); await route.continue();
    });
    await office.getByRole('button', { name: 'Confirm certification', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await expect(office.getByRole('button', { name: 'Revise certification', exact: true })).toBeDisabled();
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, {}, officer);
    const change = await newRequest(state, 'A', choices.current_version, 1500); await approveGrade(state, change);
    const later = await recordCertification(state, 'Fictional later class observation after independent correction.');
    const afterLater = await facts(page); expect(later.receipt.version).toBe(receipt.version + 1);
    await office.keyboard.press('Escape'); await office.getByRole('button', { name: 'Close record', exact: true }).click(); await expect(retry).toBeVisible();
    const receiptPath = base + `/grade-certification/receipts/${original.operation_id}/`;
    await office.route('**' + receiptPath, route => route.fulfill({status:503,json:{}}), {times:1});
    const check = office.getByRole('button',{name:'Check saved certification',exact:true});
    await check.press('Enter');
    await expect(office.locator('#drawer-body').getByRole('alert').filter({hasText:'Could not read a saved certification'})).toBeVisible();
    await expect(retry).toBeEnabled();await check.press('Enter');
    await expect(office.locator('#drawer-body')).toContainText(`Certification ${receipt.version} confirms the original instruction.`);
    await expect(office.locator('#drawer-body').getByRole('table')).toHaveCount(0);
    await expect(office.locator('#drawer-body')).not.toContainText(original.reason);
    expect(attempts).toBe(1); expect(await facts(page)).toEqual(afterLater); await office.unroute('**/grade-certification/confirm/');
    let reads = 0;
    await office.route(`**${base}/grade-certification/`, async route => {
        if (++reads === 1) return route.fulfill({ status: 503, json: { error: 'Fictional interrupted current readiness.' } });
        await route.continue();
    });
    await office.getByRole('button', { name: 'Refresh readiness', exact: true }).click();
    await office.getByRole('button', { name: 'Retry certification read', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('1.500');
    await expect(office.locator('#drawer-body')).toContainText(`Certification ${later.receipt.version} matches the current recorded grades and roster.`);
    await office.getByRole('button', { name: 'Certification history', exact: true }).click();
    await office.locator(`#drawer-body section[aria-label="Certification ${receipt.version}"]`).getByRole('button', { name: 'Open retained roster', exact: true }).click();
    await expect(office.locator('#drawer-body').getByRole('cell', { name: 'B', exact: true })).toBeVisible();
    await expect(office.locator('#drawer-body')).toContainText('3.000'); await expect(office.locator('#drawer-body')).not.toContainText('1.500');
    await certificationOffice(state);
    await office.getByRole('button',{name:'Find saved certification',exact:true}).click();
    const reference = office.getByRole('textbox',{name:'Class certification reference',exact:true});
    await expect(reference).toBeFocused();
    await reference.fill('00000000000000000000000001');await reference.press('Enter');
    await expect(office.locator('#drawer-body').getByRole('alert').filter({hasText:'Could not read a saved certification'})).toBeVisible();
    await reference.fill(original.operation_id);await reference.press('Enter');
    await expect(office.locator('#drawer-body')).toContainText(`Certification ${receipt.version} confirms the original instruction.`);
    const saved = await json(office, receiptPath, undefined, officer);
    expect(saved).toMatchObject({section_id:ids.section,student_count:1,version:receipt.version});
    expect(saved).not.toHaveProperty('rows');
    await json(page, receiptPath, undefined, {}, 403);
    expect(await json(office, base + '/grade-certification/confirm/', original, officer)).toEqual(receipt);
    expect(await json(office, base + '/grade-certification/confirm/', later.original, officer)).toEqual(later.receipt); expect(await facts(page)).toEqual(afterLater);
    await ownerRecord(page, 'A', '1.5');
    await json(page, base + `/grade-certification/history/${original.operation_id}/`, undefined, {}, 403);
    expect((await post(office, base + '/grade-certification/confirm/', original, { ...officer, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(preserved(await facts(page))).toEqual(preserved(state.registered));
});

test('class certification stale source and actual certification-duty loss retain genuine earlier outcomes while requiring a fresh draft', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base, ids } = state; await initialCertificationGrade(state);
    await certificationOffice(state); await certificationReview(office, '  Fictional retained class rationale.  ');
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, {}, officer);
    const change = await newRequest(state, 'A', choices.current_version); const pending = await facts(page);
    await office.getByRole('button', { name: 'Confirm certification', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Confirm certification', exact: true })).toBeDisabled(); expect(await facts(page)).toEqual(pending);
    await office.getByRole('button', { name: 'Revise certification', exact: true }).click();
    await expect(office.getByLabel('Certification reason', { exact: true })).toHaveValue('  Fictional retained class rationale.  ');
    await expect(office.getByRole('button', { name: 'Review certification', exact: true })).toBeDisabled();
    await approveGrade(state, change); await office.getByRole('button', { name: 'Refresh readiness', exact: true }).click();
    await expect(office.getByLabel('Certification reason', { exact: true })).toHaveValue('  Fictional retained class rationale.  ');
    await office.getByRole('button', { name: 'Review certification', exact: true }).click();
    let original, receipt;
    await office.route('**/grade-certification/confirm/', async route => {
        original = payload(route.request()); const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); await route.abort('failed');
    });
    await office.getByRole('button', { name: 'Confirm certification', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled(); await office.unroute('**/grade-certification/confirm/');
    const accepted = await facts(page); await page.request.post('/fixture/grade-certification-authority/'); await retry.click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional retained class rationale'); expect(await facts(page)).toEqual(accepted);
    await page.request.post('/fixture/grade-certification-authority/?restore=1');
    expect(await json(office, base + '/grade-certification/confirm/', original, officer)).toEqual(receipt); expect(await facts(page)).toEqual(accepted);
    await certificationOffice(state); await expect(office.getByLabel('Certification reason', { exact: true })).toHaveValue('');
    await ownerRecord(page, 'A', '3'); expect(preserved(await facts(page))).toEqual(preserved(state.registered));
});

test('class certification cursor and retired retained roster recover independently after actual archive-duty loss', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base } = state; await initialCertificationGrade(state);
    const original = await recordCertification(state, 'Fictional original retained class observation.');
    for (let n = 0; n < 10; n++) await recordCertification(state, `Fictional separately reviewed class observation ${n + 2}.`);
    const before = await facts(page); await certificationOffice(state);
    await office.getByLabel('Certification reason', { exact: true }).fill('Fictional private unfinished certification rationale.');
    await office.getByRole('button', { name: 'Certification history', exact: true }).click();
    let pages = 0, query;
    await office.route('**/grade-certification/history/**', async route => {
        const url = new URL(route.request().url());
        if (url.pathname.endsWith('/history/') && url.searchParams.get('before') === '2') {
            if (++pages === 1) { query = url.search; return route.fulfill({ status: 503, json: { error: 'Fictional interrupted older certification page.' } }); }
            expect(url.search).toBe(query);
        }
        await route.continue();
    });
    await office.getByRole('button', { name: 'Next page', exact: true }).click(); await office.getByRole('button', { name: 'Retry certification read', exact: true }).click();
    expect(pages).toBe(2); await office.unroute('**/grade-certification/history/**');
    let release, arrived; const gate = new Promise(resolve => { release = resolve; }), accepted = new Promise(resolve => { arrived = resolve; }); let reads = 0;
    await office.route(`**/grade-certification/history/${original.receipt.operation_id}/`, async route => {
        if (++reads === 1) { const response = await route.fetch(); expect(response.status()).toBe(200); arrived(); await gate; return route.fulfill({ response }); }
        await route.continue();
    });
    await office.getByRole('button', { name: 'Open retained roster', exact: true }).click(); await accepted;
    await office.getByRole('button', { name: 'Back to certification history', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Open retained roster', exact: true })).toBeFocused();
    await office.getByRole('button', { name: 'Back to readiness', exact: true }).click();
    await expect(office.getByLabel('Certification reason', { exact: true })).toHaveValue('Fictional private unfinished certification rationale.');
    await page.request.post('/fixture/grade-certification-authority/?archive=1');
    await office.getByRole('button', { name: 'Certification history', exact: true }).click();
    await office.getByRole('button', { name: 'Open retained roster', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared'); release();
    await expect(office.locator('#drawer-body table')).toHaveCount(0); await expect(office.locator('#drawer-body')).not.toContainText('Fictional private unfinished'); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/grade-certification-authority/?archive=1&restore=1'); await certificationOffice(state);
    await expect(office.getByLabel('Certification reason', { exact: true })).toHaveValue('');
    expect((await json(office, base + '/grade-certification/history/', undefined, officer)).items).toHaveLength(10);
    expect(await json(office, base + '/grade-certification/confirm/', original.original, officer)).toEqual(original.receipt); expect(await facts(page)).toEqual(before);
});


async function policyOffice(office) {
    await office.goto('/admin/workspace/students/'); await workspaceTool(office, 'Publish institutional grade comparison policy');
}
async function policyReview(office, rounding, reason) {
    await office.getByLabel('Rounding rule', { exact: true }).selectOption(rounding);
    if (rounding !== 'none') await office.getByLabel('Decimal places', { exact: true }).selectOption('2');
    await office.getByLabel('Reason for policy publication', { exact: true }).fill(reason);
    await office.getByRole('button', { name: 'Review institutional policy', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Publish comparison policy', exact: true })).toBeEnabled();
}
async function laterPolicy(office, rounding, version) {
    const plan = await json(office, '/sis/grade-comparison-policy/review/', { version,
        rules: { rounding, decimal_places: 2, cap_at_hundred: false }, reason: 'Fictional later separately reviewed comparison policy.' }, officer);
    return json(office, '/sis/grade-comparison-policy/publish/', plan, officer);
}

test('institutional comparison publication recovers its original receipt after a later genuine policy and preserves the coursework grade decision', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page, true), { office, ids, base, registered } = state;
    await policyOffice(office); await policyReview(office, 'half_up', '  Fictional original institutional comparison rationale.  ');
    let original, receipt;
    await office.route('**/grade-comparison-policy/publish/', async route => {
        original = payload(route.request()); const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); await route.abort('failed');
    });
    await office.getByRole('button', { name: 'Publish comparison policy', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled(); await office.unroute('**/grade-comparison-policy/publish/');
    await expect(office.getByRole('button', { name: 'Revise policy', exact: true })).toBeDisabled();
    const grader = await page.context().newPage(); await grader.setExtraHTTPHeaders(officer); await grader.goto('/admin/');
    const assignment = await json(grader, base + '/assignments/', { title: 'Fictional exact boundary assessment', possible_hundredths: 20000, due_on: '2026-11-01' }, officer, 201);
    const definition = await json(grader, `/sis/assignments/${assignment.id}/`, undefined, officer);
    await json(grader, `/sis/assignments/${assignment.id}/scores/`, { student_id: ids.student, earned_hundredths: 17999,
        version: 0, assignment_revision: definition.revision, enrollment_id: registered.enrollment_id }, officer);
    await grader.goto('/admin/workspace/sections/'); await grader.getByRole('button', { name: 'JOURNEY.101', exact: true }).click();
    await grader.getByRole('button', { name: 'Grade & attendance', exact: true }).click(); await grader.getByRole('button', { name: 'Record final grade', exact: true }).click();
    await grader.getByRole('button', { name: 'Use suggested grade', exact: true }).click();
    await grader.getByRole('textbox', { name: 'Decision note', exact: false }).fill('Fictional retained coursework boundary decision.');
    const reviewReply = grader.waitForResponse(response => new URL(response.url()).pathname === base + '/final-grades/review/');
    await grader.getByRole('button', { name: 'Review final grade', exact: true }).click(); const plan = await (await reviewReply).json();
    expect(plan.coursework_summary.grade_policy).toEqual(original.rules);
    expect(plan.coursework_summary.grade_policy_context).toMatchObject({ scope: 'institution', version: 1 });
    await grader.getByRole('button', { name: 'Confirm final grade', exact: true }).click(); await ownerRecord(page, 'A');
    const later = await laterPolicy(grader, 'floor', 1); const accepted = await facts(page);
    let confirmations = 0; await office.route('**/grade-comparison-policy/publish/', async route => { confirmations++; expect(payload(route.request())).toEqual(original); await route.continue(); });
    await retry.click(); await expect(office.locator('#drawer-body')).toContainText('Original publication: version 1');
    expect(confirmations).toBe(1); expect(await facts(page)).toEqual(accepted);
    let fail = true; await office.route('**/sis/grade-comparison-policy/', async route => {
        if (fail) { fail = false; return route.fulfill({ status: 503, json: { error: 'Fictional interrupted current policy read.' } }); } await route.continue();
    });
    await office.getByRole('button', { name: 'Open current policy', exact: true }).click();
    await office.getByRole('button', { name: 'Retry policy read', exact: true }).click(); await expect(office.locator('#drawer-body')).toContainText('Current publication: Version 2');
    await expect(office.getByLabel('Reason for policy publication', { exact: true })).toHaveValue('');
    expect(await json(grader, '/sis/grade-comparison-policy/', undefined, officer)).toMatchObject({ version: 2, publication_id: later.publication_id });
    const choices = await json(grader, base + `/students/${ids.student}/grade-choices/`, {}, officer); expect(choices).toMatchObject({ posted: true, current_grade_code: 'A' });
    const inherited = await json(grader, base + '/gradebook/calculation/', undefined, officer);
    expect(inherited.grade_policy).toEqual({ rounding: 'floor', decimal_places: 2, cap_at_hundred: false });
    expect(inherited.grade_policy_reference).toMatchObject({ scope: 'institution', version: 2 });
    const history = await json(grader, base + `/students/${ids.student}/grade-history/`, { cursor: null }, officer);
    expect(history.items.find(item => item.coursework_summary)?.coursework_summary.grade_policy).toEqual(original.rules);
    await ownerRecord(page, 'A'); expect(preserved(await facts(page))).toEqual(preserved(registered));
    expect((await page.request.get('/sis/grade-comparison-policy/')).status()).toBe(403);
    expect((await page.request.post('/sis/grade-comparison-policy/publish/', { headers: officer, form: { _workspace_json: JSON.stringify(original) } })).status()).toBe(403);
});

test('institutional comparison stale review and actual publication-duty loss clear private work while section overrides retain their rules', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page, true), { office, base } = state;
    const current = await json(office, base + '/gradebook/calculation/', undefined, officer);
    const override = { rounding: 'half_even', decimal_places: 0, cap_at_hundred: true };
    await json(office, base + '/gradebook/calculation/', { mode: current.mode, weights: {}, categories: [], revision: current.revision,
        grade_policy: override, grade_policy_scope: 'section' }, officer);
    await policyOffice(office); await office.getByLabel('Rounding rule', { exact: true }).selectOption('floor');
    await office.getByLabel('Decimal places', { exact: true }).selectOption('2');
    await office.getByLabel('Reason for policy publication', { exact: true }).fill('  Fictional unfinished institutional policy reason.  ');
    await laterPolicy(office, 'half_up', 0);
    await office.getByRole('button', { name: 'Review institutional policy', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Refresh its source and review again');
    await office.getByRole('button', { name: 'Refresh policy source', exact: true }).click();
    await expect(office.getByLabel('Reason for policy publication', { exact: true })).toHaveValue('  Fictional unfinished institutional policy reason.  ');
    await office.getByRole('button', { name: 'Review institutional policy', exact: true }).click();
    let original, receipt; await office.route('**/grade-comparison-policy/publish/', async route => {
        original = payload(route.request()); const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); await route.abort('failed');
    });
    await office.getByRole('button', { name: 'Publish comparison policy', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled(); await office.unroute('**/grade-comparison-policy/publish/');
    const accepted = await facts(page); await page.request.post('/fixture/grade-comparison-authority/'); await retry.click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared'); await expect(office.locator('#drawer-body')).not.toContainText('unfinished institutional policy reason');
    expect(await facts(page)).toEqual(accepted); await page.request.post('/fixture/grade-comparison-authority/?restore=1');
    expect(await json(office, '/sis/grade-comparison-policy/publish/', original, officer)).toEqual(receipt); expect(await facts(page)).toEqual(accepted);
    await policyOffice(office); await expect(office.getByLabel('Reason for policy publication', { exact: true })).toHaveValue('');
    const section = await json(office, base + '/gradebook/calculation/', undefined, officer); expect(section.grade_policy).toEqual(override); expect(section.grade_policy_scope).toBe('section');
    expect(preserved(await facts(page))).toEqual(preserved(state.registered));
});
