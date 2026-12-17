const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction, workspaceTool } = require('./support/workspace-actions.cjs');
const { start, facts, post, register, drop, recoverNoticeAcknowledgment } = require('./student-workflows-helpers.cjs');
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
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, { enrollment_id: state.registered.enrollment_id }, officer);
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
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, { enrollment_id: state.registered.enrollment_id }, officer);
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
    const focusedCourse = returned.getByRole('cell').first().getByRole('link', { name: /View current grade details/ });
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
    await expect(corrected.getByRole('cell').first().getByRole('link', { name: /View current grade details/ })).toBeFocused();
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
    const history = await json(office, `${base}/students/${ids.student}/grade-history/`, { enrollment_id: graded.enrollment_id, cursor: null }, officer);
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
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, { enrollment_id: state.registered.enrollment_id }, officer);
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
    await json(page, scorePath, { enrollment_id: state.registered.enrollment_id }, { 'X-Fictional-Outsider': '1' }, 404);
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
    const choices = await json(state.office, `${state.base}/students/${state.ids.student}/grade-choices/`, { enrollment_id: state.registered.enrollment_id }, officer);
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
    await certificationOffice(state);
    const notice = office.getByRole('region', { name: 'Student directory privacy', exact: true });
    const checkPrivacy = office.getByRole('button', { name: 'Check directory privacy for Fictional Browser Student', exact: true });
    const reason = office.getByLabel('Certification reason', { exact: true });
    await reason.fill('Fictional separately verified class-grade observation.');
    await expect(notice).toHaveCount(0);
    await checkPrivacy.press('Enter');
    await expect(notice).toContainText('Fictional Browser Student');
    await office.getByRole('button', { name: 'Close privacy notice' }).press('Enter');
    await expect(checkPrivacy).toBeFocused();
    await expect(reason).toHaveValue('Fictional separately verified class-grade observation.');
    await certificationReview(office);
    await expect(notice).toHaveCount(0);
    let original, receipt, attempts = 0;
    await office.route('**/grade-certification/confirm/', async route => {
        const command = payload(route.request());
        if (++attempts === 1) { original = command; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); return route.abort('failed'); }
        expect(command).toEqual(original); await route.continue();
    });
    await office.getByRole('button', { name: 'Confirm certification', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await expect(office.getByRole('button', { name: 'Revise certification', exact: true })).toBeDisabled();
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, { enrollment_id: state.registered.enrollment_id }, officer);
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
    await checkPrivacy.press('Enter');
    await expect(notice).toContainText('Fictional Browser Student');
    await expect(office.locator('#drawer-body').getByRole('cell', { name: 'B', exact: true })).toBeVisible();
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
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, { enrollment_id: state.registered.enrollment_id }, officer);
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
    const choices = await json(grader, base + `/students/${ids.student}/grade-choices/`, { enrollment_id: state.registered.enrollment_id }, officer); expect(choices).toMatchObject({ posted: true, current_grade_code: 'A' });
    const inherited = await json(grader, base + '/gradebook/calculation/', undefined, officer);
    expect(inherited.grade_policy).toEqual({ rounding: 'floor', decimal_places: 2, cap_at_hundred: false });
    expect(inherited.grade_policy_reference).toMatchObject({ scope: 'institution', version: 2 });
    const history = await json(grader, base + `/students/${ids.student}/grade-history/`, { enrollment_id: choices.enrollment_id, cursor: null }, officer);
    expect(history.items.find(item => item.coursework_summary)?.coursework_summary.grade_policy).toEqual(original.rules);
    const calculationPath = base + '/gradebook/calculation/';
    const override = await json(grader, calculationPath, {
        mode: inherited.mode, weights: {}, categories: [], revision: inherited.revision,
        grade_policy_scope: 'section',
        grade_policy: { rounding: 'half_even', decimal_places: 0, cap_at_hundred: true },
    }, officer);
    expect(override.grade_policy_scope).toBe('section');
    const restored = await json(grader, calculationPath, {
        mode: override.mode, weights: {}, categories: [], revision: override.revision,
        grade_policy_scope: 'institution', grade_policy: inherited.grade_policy,
    }, officer);
    expect(restored.grade_policy_reference).toMatchObject({ scope: 'institution', version: 2 });
    expect(restored.grade_policy).toEqual(inherited.grade_policy);
    const retainedHistory = await json(grader, base + `/students/${ids.student}/grade-history/`, {
        enrollment_id: choices.enrollment_id, cursor: null,
    }, officer);
    expect(retainedHistory.items).toEqual(history.items);
    expect(preserved(await facts(page))).toEqual(preserved(accepted));
    expect(history.can_review_scores).toBe(true);
    const decision = history.items.find(item => item.coursework_summary).version;
    const savedPath = base + '/students/' + ids.student + '/accepted-scores/';
    const target = { enrollment_id: registered.enrollment_id, credit_id: history.credit_id, decision, page: 1 };
    await json(page, savedPath, target, {}, 403);
    await json(grader, '/sis/assignments/' + assignment.id + '/scores/', {
        student_id: ids.student, earned_hundredths: 15000, version: 1,
        assignment_revision: definition.revision, enrollment_id: registered.enrollment_id,
    }, officer);
    const afterEdit = await facts(page);
    await grader.goto('/admin/workspace/sections/');
    const button = name => grader.getByRole('button', { name, exact: true });
    await button('JOURNEY.101').click();
    await button('Grade & attendance').click();
    await button('Grade history').click();
    await grader.route('**' + savedPath, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    const open = button('View saved scores for decision ' + decision);
    await open.press('Enter');
    await expect(button('Retry saved scores')).toBeVisible();
    const fetched = grader.waitForResponse(r => new URL(r.url()).pathname === savedPath);
    await button('Retry saved scores').press('Enter');
    const scores = await fetched;
    expect(scores.status()).toBe(200);
    expect(scores.headers()['cache-control']).toContain('no-store');
    expect(scores.headers()['phpdebugbar-id']).toBeUndefined();
    expect(payload(scores.request())).toEqual(target);
    const saved = await scores.json();
    expect(saved.items).toEqual([{ assignment_id: assignment.id, earned_hundredths: 17999,
        possible_hundredths: 20000, bonus_hundredths: 0, version: 1, excused: false }]);
    const panel = grader.getByRole('region', { name: 'Coursework used for decision ' + decision });
    await expect(panel).toContainText('Recorded points: 179.99');
    await expect(panel).not.toContainText('150.00');
    await expect(panel).not.toContainText('Fictional exact boundary assessment');
    const reference = panel.getByLabel('Saved assignment reference');
    const exact = { enrollment_id: registered.enrollment_id, credit_id: history.credit_id, decision, assignment_id: assignment.id };
    await json(page, savedPath, exact, {}, 403);
    await json(grader, savedPath, { ...exact, page: 1 }, officer, 422);
    await reference.fill(ids.student);
    await reference.press('Enter');
    await expect(panel).toContainText('This assignment was not part of the saved calculation.');
    await expect(panel).not.toContainText('179.99');
    const found = grader.waitForResponse('**' + savedPath);
    await reference.fill(assignment.id.toLowerCase());
    await button('Find saved assignment').press('Enter');
    const match = await found;
    expect(payload(match.request())).toEqual(exact);
    expect(match.headers()['cache-control']).toContain('no-store');
    expect(match.headers()['phpdebugbar-id']).toBeUndefined();
    await expect(panel).toContainText('Recorded points: 179.99');
    await expect(panel).not.toContainText('150.00');
    await grader.setViewportSize({ width: 360, height: 800 });
    expect((await new AxeBuilder({ page: grader }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    await button('Close saved scores').press('Enter');
    await expect(open).toBeFocused();
    await expect(grader.locator('#drawer-body')).not.toContainText('179.99');
    expect(await facts(page)).toEqual(afterEdit);
    await ownerRecord(page, 'A'); expect(preserved(await facts(page))).toEqual(preserved(registered));
    await page.setViewportSize({ width: 360, height: 800 });
    await page.goto('/portal/student/grades/');
    const link = page.getByRole('link', { name: /View current grade details/ });
    await expect(link).toHaveAttribute('href', '/portal/student/grades/records/' + history.credit_id + '/');
    const path = '/portal/api/academic-records/' + history.credit_id + '/';
    const response = page.waitForResponse(r => new URL(r.url()).pathname === path);
    await link.press('Enter');
    const record = await (await response).json();
    expect(record.coursework_summary).toEqual({ mode: 'points', assignment_count: 1,
        rounding: 'half_up', decimal_places: 2, cap_at_hundred: false,
        score_display: '89.995%', grading_display: '90%' });
    expect(JSON.stringify(record)).not.toMatch(/assignment_id|grade_policy|rationale|earned_hundredths|review_token/);
    const content = page.locator('#campus-service-content');
    await expect(content).toContainText('Coursework average at posting');
    await expect(content).toContainText('89.995%');
    await expect(content).toContainText('Nearest value, with ties rounded up');
    await expect(content).not.toContainText('Round down');
    await expect(content).toContainText('90%');
    await expect(content).not.toContainText('75%');
    expect((await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    await page.route('**' + path, route => route.fulfill({ json: { ...record,
        coursework_summary: { ...record.coursework_summary, assignment_count: 501 } } }), { times: 1 });
    await content.getByRole('button', { name: 'Refresh academic record' }).press('Enter');
    await expect(content.getByRole('alert')).toBeVisible();
    await expect(content).not.toContainText('89.995%');
    await page.reload();
    const returnLink = content.getByRole('link', { name: 'Open Grades & academic status' });
    await expect(returnLink).toHaveAttribute('href', '/portal/student/grades/#credit-' + history.credit_id);
    await returnLink.press('Enter');
    await expect(link).toBeFocused();
    expect(await facts(page)).toEqual(afterEdit);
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

test('section grading opens the selected student’s CEUs and reloads privacy on return', async ({ page }) => {
    const { office, ids, registered } = await setup(page);
    const drawer = office.locator('#drawer-body');
    const notice = drawer.getByRole('region', { name: 'Student directory privacy', exact: true });
    const privacy = '/sis/students/' + ids.student + '/directory-privacy/';
    const award = '/sis/students/' + ids.student + '/sections/' + ids.section
        + '/enrollments/' + registered.enrollment_id + '/earned-ceus/view/';
    await office.goto('/admin/workspace/sections/');
    await office.getByRole('button', { name: 'JOURNEY.101', exact: true }).click();
    await office.getByRole('button', { name: 'Grade & attendance', exact: true }).click();
    await expect(notice).toContainText('Fictional Browser Student');
    await drawer.getByRole('button', { name: 'Record final grade', exact: true }).click();
    const ceus = drawer.getByRole('button', { name: 'Earned CEUs', exact: true });
    await expect(ceus).toBeVisible();
    await expect(notice).toContainText('Fictional Browser Student');
    const view = office.waitForResponse(response => response.url().endsWith(award));
    await ceus.press('Enter');
    expect((await view).status()).toBe(200);
    await expect(drawer.getByRole('heading', { name: 'Earned CEUs', exact: true })).toBeFocused();
    await expect(notice).toContainText('Fictional Browser Student');
    const refreshed = office.waitForResponse(response => response.url().endsWith(privacy));
    await drawer.getByRole('button', { name: 'Back to record', exact: true }).press('Enter');
    expect((await refreshed).status()).toBe(200);
    await expect(ceus).toBeVisible();
    await expect(notice).toContainText('Fictional Browser Student');
    expect(preserved(await facts(page))).toEqual(preserved(registered));

    await ceus.press('Enter');
    await expect(drawer.getByRole('heading', { name: 'Earned CEUs', exact: true })).toBeFocused();
    const transcript = await page.context().newPage();
    await transcript.setExtraHTTPHeaders(officer);
    await transcript.goto('/admin/workspace/students/');
    await transcript.locator('#directory-search').fill('Fictional');
    await transcript.locator('#directory-search').press('Enter');
    await transcript.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await transcript.getByRole('button', { name: 'View transcript', exact: true }).click();
    const history = transcript.getByRole('button', { name: 'Grade history', exact: true });
    await expect(history).toBeVisible();
    await drop(page);
    await register(page);
    const replacement = await facts(page);
    expect(replacement.enrollment_id).toBeTruthy();
    expect(replacement.enrollment_id).not.toBe(registered.enrollment_id);
    const historyPath = '/sis/sections/' + ids.section + '/students/' + ids.student + '/grade-history/';
    const refused = transcript.waitForResponse(response => response.url().endsWith(historyPath));
    await history.press('Enter');
    const response = await refused;
    expect(payload(response.request()).enrollment_id).toBe(registered.enrollment_id);
    expect(response.status()).toBe(409);
    await expect(transcript.locator('#drawer-body')).toContainText('This registration changed.');
    await expect(transcript.locator('#drawer-body table')).toHaveCount(0);
    const choicesPath = historyPath.replace('grade-history/', 'grade-choices/');
    await json(office, choicesPath, {}, officer, 422);
    const stale = await json(office, choicesPath, { enrollment_id: registered.enrollment_id }, officer, 409);
    expect(stale).not.toHaveProperty('items');
    expect(JSON.stringify(stale)).not.toContain(replacement.enrollment_id);
    const choices = await json(office, choicesPath, { enrollment_id: replacement.enrollment_id }, officer);
    expect(choices.enrollment_id).toBe(replacement.enrollment_id);
    await json(office, historyPath, {}, officer, 422);
    const fresh = await json(office, historyPath, { enrollment_id: replacement.enrollment_id }, officer);
    expect(fresh.credit_id).toBe(replacement.credit_id);
    await drawer.getByRole('button', { name: 'Back to record', exact: true }).press('Enter');
    await expect(drawer).toContainText('This registration changed.');
    await expect(ceus).toHaveCount(0);
    await expect(drawer.getByLabel('Institutional grade')).toHaveCount(0);
    await drawer.getByRole('button', { name: 'Back to record', exact: true }).click();
    await office.getByRole('button', { name: 'Grade & attendance', exact: true }).click();
    await drawer.getByRole('button', { name: 'Record final grade', exact: true }).click();
    const current = office.waitForResponse(response => response.url().endsWith(
        award.replace(registered.enrollment_id, replacement.enrollment_id)));
    await ceus.press('Enter');
    expect((await current).status()).toBe(200);
    expect(preserved(await facts(page))).toEqual(preserved(replacement));
});

test('individual score and attendance drafts cannot move to a replacement registration', async ({ page }) => {
    test.setTimeout(150000);
    const { office, ids, base, registered } = await setup(page);
    const assignment = await json(office, base + '/assignments/', {
        title: 'Fictional first exercise', possible_hundredths: 1000, due_on: '2027-08-16',
    }, officer, 201);
    const scorePath = '/sis/assignments/' + assignment.id + '/scores/';
    const attendancePath = base + '/attendance/';
    const attendance = await page.context().newPage();
    await attendance.setExtraHTTPHeaders(officer);
    const drawer = tab => tab.locator('#drawer-body');
    const button = (tab, name) => drawer(tab).getByRole('button', { name, exact: true });
    async function open(tab, action) {
        await tab.goto('/admin/workspace/sections/');
        await tab.getByRole('button', { name: 'JOURNEY.101', exact: true }).click();
        await button(tab, 'Grade & attendance').click();
        await button(tab, action).click();
        await expect(drawer(tab).getByRole('region', { name: 'Student directory privacy', exact: true }))
            .toContainText('Fictional Browser Student');
    }
    async function ownerPoints(expected) {
        await page.goto('/portal/student/grades/');
        await ownerScoreButton(page).click();
        const table = page.getByRole('table', { name: 'Your assignment scores', exact: true });
        const row = table.getByRole('row').filter({ hasText: 'Fictional first exercise' });
        await expect(row.getByRole('cell').nth(1)).toHaveText(expected);
        await page.getByRole('button', { name: 'Close details', exact: true }).click();
    }
    async function save(tab, name, path, enrollment, status) {
        const result = tab.waitForResponse(response => response.url().endsWith(path));
        await button(tab, name).press('Enter');
        const response = await result;
        expect(payload(response.request())).toMatchObject({ student_id: ids.student, enrollment_id: enrollment });
        expect(response.status()).toBe(status);
        expect(response.headers()['cache-control']).toContain('no-store');
        if (status === 409) await expect(tab.locator('#drawer-error')).toBeVisible();
    }
    const definition = await json(office, '/sis/assignments/' + assignment.id + '/', undefined, officer);
    await json(office, scorePath, {
        student_id: ids.student, enrollment_id: registered.enrollment_id, earned_hundredths: 700, version: 0,
        assignment_revision: definition.revision,
    }, officer);
    await json(office, attendancePath, {
        student_id: ids.student, enrollment_id: registered.enrollment_id, held_on: '2027-08-16', status: 'late',
    }, officer);
    await ownerPoints('7');
    await open(office, 'Enter score');
    await expect(office.getByLabel('Points earned')).toHaveValue('7');
    await office.getByLabel('Points earned').fill('8.25');
    await open(attendance, 'Correct mark');
    await expect(attendance.getByLabel('Class date')).toHaveValue('2027-08-16');
    await attendance.getByRole('combobox', { name: 'Attendance' }).selectOption('absent');
    await drop(page);
    await register(page);
    const replacement = await facts(page);
    expect(replacement.enrollment_id).toBeTruthy();
    expect(replacement.enrollment_id).not.toBe(registered.enrollment_id);
    await save(office, 'Save score', scorePath, registered.enrollment_id, 409);
    await save(attendance, 'Save attendance correction', attendancePath, registered.enrollment_id, 409);
    const student = base + '/students/' + ids.student;
    const scope = { enrollment_id: replacement.enrollment_id };
    for (const feed of ['score-page', 'attendance', 'gradebook-summary', 'scores']) {
        const endpoint = student + '/' + feed + '/';
        await json(office, endpoint, {}, officer, 422);
        await json(office, endpoint, { enrollment_id: registered.enrollment_id }, officer, 409);
    }
    const scores = await json(office, student + '/score-page/', scope, officer);
    expect(scores.items[0]).toMatchObject({ assignment_id: assignment.id, earned_hundredths: null });
    const overview = await json(office, student + '/scores/', scope, officer);
    expect(overview.scores[0]).toMatchObject({ assignment_id: assignment.id, earned_hundredths: null });
    expect((await json(office, student + '/attendance/', scope, officer)).items).toEqual([]);
    await ownerPoints('Not yet graded');
    await open(office, 'Enter score');
    await expect(office.getByLabel('Points earned')).toHaveValue('');
    await office.getByLabel('Points earned').fill('9.5');
    await json(office, '/sis/assignments/' + assignment.id + '/edit/', {
        title: 'Fictional first exercise', possible_hundredths: 1200, due_on: '2027-08-16',
        revision: definition.revision,
    }, officer);
    await save(office, 'Save score', scorePath, replacement.enrollment_id, 409);
    await expect(office.getByLabel('Points earned')).toHaveValue('9.5');
    await open(office, 'Enter score');
    await expect(office.getByLabel('Points earned')).toHaveValue('');
    await expect(office.getByLabel('Points earned')).toHaveAttribute('max', '12');
    await office.getByLabel('Points earned').fill('9.5');
    await save(office, 'Save score', scorePath, replacement.enrollment_id, 200);
    await open(attendance, 'Record attendance');
    await expect(attendance.getByLabel('Class date')).toHaveAttribute('min', /^2027-/);
    await attendance.getByLabel('Class date').fill('2027-08-16');
    await attendance.getByRole('combobox', { name: 'Attendance' }).selectOption('present');
    await save(attendance, 'Save attendance', attendancePath, replacement.enrollment_id, 200);
    expect((await json(office, student + '/score-page/', scope, officer)).items[0].earned_hundredths).toBe(950);
    expect((await json(office, student + '/attendance/', scope, officer)).items[0].status).toBe('present');
    await ownerPoints('9.5');
    expect(preserved(await facts(page))).toEqual(preserved(replacement));
});

test('roster export requires review again after the same student registers again', async ({ page }) => {
    const { office, ids, registered } = await setup(page);
    await page.goto('/portal/student/profile/');
    const privacy = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await privacy.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await privacy.getByRole('checkbox').check();
    await privacy.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(privacy).toContainText('Your online directory-information restriction is recorded.');
    const drawer = office.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await office.goto('/admin/workspace/sections/');
    await office.getByRole('button', { name: 'JOURNEY.101', exact: true }).click();
    const checkPrivacy = button('Check directory privacy for Fictional Browser Student');
    await checkPrivacy.press('Enter');
    await expect(drawer.getByRole('region', { name: 'Student directory privacy', exact: true }))
        .toContainText('FERPA directory restriction recorded');
    await button('Close privacy notice').press('Enter');
    await expect(checkPrivacy).toBeFocused();
    const exportButton = button('Export roster page');
    await expect(exportButton).toBeVisible();
    const downloads = [];
    office.on('download', download => downloads.push(download));
    await drop(page);
    await register(page);
    const replacement = await facts(page);
    expect(replacement.enrollment_id).not.toEqual(registered.enrollment_id);
    const refused = office.waitForResponse(response => response.url().endsWith('/sis/ui/exports/roster/' + ids.section + '/'));
    await exportButton.press('Enter');
    const reply = await refused;
    expect(reply.status()).toBe(409);
    expect(reply.headers()['cache-control']).toContain('no-store');
    await expect(drawer.getByRole('alert').filter({ hasText: 'The roster changed' })).toBeFocused();
    await expect(drawer).not.toContainText('Fictional Browser Student');
    expect(downloads).toHaveLength(0);
    await button('Reload roster').press('Enter');
    await expect(drawer).toContainText('Fictional Browser Student');
    const ready = office.waitForEvent('download');
    await exportButton.press('Enter');
    const file = await ready;
    expect(file.suggestedFilename()).toEqual('section-roster.csv');
    const csv = await require('node:fs/promises').readFile(await file.path(), 'utf8');
    expect(csv).toContain('Fictional');
    expect(csv).not.toContain(replacement.enrollment_id);
    expect(csv).not.toContain(payload(reply.request()).export_revision);
    expect(csv).not.toMatch(/FERPA|directory privacy|restriction recorded/i);
    expect(downloads).toHaveLength(1);
    expect(preserved(await facts(page))).toEqual(preserved(replacement));
});

test('old Grades and Registration tabs cannot display another attempt’s coursework', async ({ page, context }) => {
    test.setTimeout(150000);
    const state = await setup(page);
    const { ids, registered } = state;
    await coursework(state);
    const grades = await context.newPage(), registration = await context.newPage();
    const gradeContext = grades.waitForResponse('**/portal/api/grade-context/');
    await grades.goto('/portal/student/grades/');
    const response = await gradeContext;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const data = await response.json();
    expect(Object.keys(data).sort()).toEqual(['person_id', 'restrictions', 'students']);
    expect(data.students[0].enrollments).toEqual([expect.objectContaining({ id: registered.enrollment_id, section_id: ids.section })]);
    await json(grades, '/portal/api/grade-context/', undefined, { 'X-Profile-Person': ids.student }, 403);
    const registrationContext = registration.waitForResponse('**/portal/api/registration-context/');
    await registration.goto('/portal/student/registration/');
    const schedule = await registrationContext;
    expect(schedule.status()).toBe(200);
    expect(schedule.headers()['cache-control']).toContain('no-store');
    expect(schedule.headers()['phpdebugbar-id']).toBeUndefined();
    const currentSchedule = await schedule.json();
    expect(Object.keys(currentSchedule).sort()).toEqual(['person', 'students']);
    expect(currentSchedule.person).toEqual({ id: data.person_id });
    expect(currentSchedule.students[0].enrollments[0].id).toBe(registered.enrollment_id);
    await json(registration, '/portal/api/registration-context/', undefined, { 'X-Profile-Person': ids.student }, 403);
    await expect(ownerScoreButton(grades)).toBeVisible();
    await expect(ownerScoreButton(registration)).toBeVisible();
    await drop(page);
    await register(page);
    const current = await facts(page);
    expect(current.enrollment_id).not.toBe(registered.enrollment_id);
    const endpoints = [
        [grades, `/portal/api/students/${ids.student}/sections/${ids.section}/scores/`],
        [registration, `/portal/api/coursework/${ids.section}/`],
    ];
    for (const [tab, path] of endpoints) {
        const dialog = tab.getByRole('dialog');
        await json(tab, path, {}, {}, 422);
        for (const button of [ownerScoreButton(tab), dialog.getByRole('button', { name: 'Retry assignment scores' })]) {
            const read = tab.waitForResponse(response => response.url().endsWith(path));
            await button.press('Enter');
            const response = await read;
            expect(response.status()).toBe(409);
            expect(response.headers()['cache-control']).toContain('no-store');
            expect(payload(response.request())).toEqual({ enrollment_id: registered.enrollment_id });
            await expect(dialog.getByRole('alert')).toContainText('The registration may have changed');
            await expect(dialog).not.toContainText('Fictional retained coursework');
        }
        await dialog.getByRole('button', { name: 'Close details' }).click();
        await tab.reload();
        const fresh = tab.waitForResponse(response => response.url().endsWith(path));
        await ownerScoreButton(tab).press('Enter');
        const data = await (await fresh).json();
        expect(data.enrollment_id).toBe(current.enrollment_id);
        expect(data.section_id).toBe(ids.section);
        if (tab === grades) expect(data.student_id).toBe(ids.student);
        expect(JSON.stringify(data)).not.toMatch(/institutional_id|assignment_id|grade_policy_context|person_id/);
        await expect(dialog.getByRole('table', { name: 'Your assignment scores' })).toContainText('Not yet graded');
    }
    expect(await facts(page)).toEqual(current);
});

test('class worksheets stop on a change of access and fresh access reads the untouched marks', async ({ page }) => {
    test.setTimeout(150000);
    const state = await setup(page);
    const { office, ids, registered, base } = state;
    const assignment = await coursework(state);
    const drawer = office.locator('#record-drawer');
    const button = name => drawer.getByRole('button', { name, exact: true });
    const before = await facts(page);
    const scope = { enrollment_id: registered.enrollment_id };
    const student = base + '/students/' + ids.student;
    async function startSheet(name) {
        await office.setExtraHTTPHeaders(officer);
        await office.goto('/admin/workspace/sections/');
        await office.getByRole('button', { name: 'JOURNEY.101', exact: true }).click();
        await button(name).press('Enter');
    }
    async function denied(action, path) {
        await expect(drawer).toContainText('Fictional Browser Student');
        await expect(button(action)).toBeEnabled();
        await button('Check directory privacy for Fictional Browser Student').press('Enter');
        const notice = drawer.getByRole('region', { name: 'Student directory privacy', exact: true });
        await expect(notice).toContainText('Fictional Browser Student');
        await office.setExtraHTTPHeaders({ 'X-Fictional-Outsider': '1' });
        const result = office.waitForResponse(response => response.url().endsWith(path));
        await button(action).press('Enter');
        const response = await result;
        expect([403, 404]).toContain(response.status());
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        await expect(drawer.getByRole('alert').filter({ hasText: 'Private worksheet details have been cleared' })).toBeFocused();
        await expect(drawer).not.toContainText('Fictional Browser Student');
        await expect(drawer.locator('table, form, input, select')).toHaveCount(0);
        await button('Close record').press('Enter');
        await expect(drawer).toBeHidden();
    }
    await startSheet('Grade assignment');
    const points = drawer.getByLabel('Points earned for Fictional Browser Student');
    await expect(points).toHaveValue('8');
    await points.fill('9');
    await denied('Save changes', '/sis/assignments/' + assignment + '/scores/');
    await startSheet('Take attendance');
    await drawer.getByLabel('Class date').fill('2027-08-16');
    await button('Load register').press('Enter');
    await expect(button('Fill unmarked as present')).toBeEnabled();
    await button('Fill unmarked as present').press('Enter');
    await expect(drawer.getByLabel('Attendance for Fictional Browser Student')).toHaveValue('present');
    await denied('Save changes', base + '/attendance/');
    await startSheet('Final-grade worksheet');
    await denied('Load grade choices', student + '/grade-choices/');
    await startSheet('Final-grade worksheet');
    const choicesReply = office.waitForResponse(response => response.url().endsWith(student + '/grade-choices/'));
    await button('Load grade choices').click();
    const choicesResponse = await choicesReply;
    expect(choicesResponse.status()).toBe(200);
    const choices = await choicesResponse.json();
    if (choices.needs_assignment) {
        await drawer.getByRole('combobox', { name: 'Program pursuit for Fictional Browser Student' })
            .selectOption(choices.pursuits[0].id);
        await button('Use program for Fictional Browser Student').click();
    }
    const grade = drawer.getByRole('combobox', { name: 'Final grade for Fictional Browser Student' });
    await expect(grade).toBeEnabled();
    await grade.selectOption({ index: 1 });
    await button('Review selected').press('Enter');
    await denied('Post reviewed grades', base + '/final-grades/commit/');
    await office.setExtraHTTPHeaders(officer);
    expect((await json(office, student + '/score-page/', scope, officer)).items[0].earned_hundredths).toBe(800);
    expect((await json(office, student + '/attendance/', scope, officer)).items).toEqual([]);
    expect(await facts(page)).toEqual(before);
});

test('grading approval receipt survives a later scale while registration keeps the selected grade publication', async ({ page }) => {
    test.setTimeout(180000);
    const ids = await start(page, '?registration=early-return');
    await register(page);
    const before = await facts(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(officer);
    const open = async () => {
        await office.goto('/admin/workspace/courses/');
        await workspaceTool(office, 'Grading scales');
    };
    await open();
    const button = name => office.getByRole('button', { name, exact: true });
    const dialog = office.getByRole('dialog');
    const base = '/sis/grading-scales/global/';
    const choices = async enrollment => (await json(office,
        '/sis/sections/' + ids.section + '/students/' + ids.student + '/grade-choices/',
        { enrollment_id: enrollment }, officer)).items.map(item => [item.id, item.code]);
    const initial = await choices(before.enrollment_id);
    const reason = office.getByLabel('Reason for grading scale change', { exact: true });
    const original = await json(office, base, undefined, officer);
    await reason.fill('Fictional original grading scale approval');
    const review = office.waitForResponse(r => new URL(r.url()).pathname === base + 'review/');
    await button('Review grading scale').press('Enter');
    const plan = await (await review).json();
    await expect(dialog).toContainText(plan.operation_id);
    await expect(dialog).toContainText('No earned credit');
    let commits = 0;
    await office.route('**' + base + 'commit/', async route => {
        commits++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    });
    await button('Approve reviewed grading scale').press('Enter');
    const check = button('Check saved grading approval');
    await expect(check).toBeVisible();
    await expect(button('Change scale review')).toBeDisabled();
    await office.keyboard.press('Escape');
    await expect(dialog).toBeVisible();
    const current = await json(office, base, undefined, officer);
    expect(current.scale.version_id).toBe(plan.operation_id);
    const definition = { grades: current.scale.definition.grades.map(g => g.code === 'F' ? { ...g, code: 'NP' } : g) };
    const proposal = { definition, reason: 'Fictional replacement grade definition' };
    await json(office, base + 'review/', { ...proposal, revision: original.revision }, officer, 409);
    const later = await json(office, base + 'review/', { ...proposal, revision: current.revision }, officer);
    await json(office, base + 'commit/', { review_token: later.review_token }, officer);
    await office.route('**' + base + 'receipt/', route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await check.press('Enter');
    await expect(dialog).toContainText('The approval could not be verified.');
    const saved = office.waitForResponse(r => new URL(r.url()).pathname === base + 'receipt/');
    await check.press('Enter');
    const response = await saved;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(payload(response.request())).toEqual({ operation_id: plan.operation_id });
    const receipt = await response.json();
    expect(receipt).toEqual({ operation_id: plan.operation_id, program_id: null, version: plan.expected_version + 1,
        grade_count: 2, inherits_global: false, recorded_at: expect.any(String) });
    await expect(dialog).toContainText('Saved grading approval ' + plan.operation_id);
    await expect(dialog).toContainText('NP');
    await expect(reason).toHaveValue('');
    await button('Close builder').click();
    await open();
    const reference = office.getByLabel('Grading approval reference', { exact: true });
    await reference.fill(plan.operation_id.toLowerCase());
    await button('Find saved grading approval').press('Enter');
    await expect(dialog).toContainText('Saved grading approval ' + plan.operation_id);
    await office.setViewportSize({ width: 360, height: 820 });
    expect((await new AxeBuilder({ page: office }).include('.degree-audit-studio')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    await button('Close grading receipt').press('Enter');
    await expect(reference).toBeFocused();
    await expect(reference).toHaveValue('');
    expect(commits).toBe(1);
    expect(await choices(before.enrollment_id)).toEqual(initial);
    expect(preserved(await facts(page))).toEqual(preserved(before));
    await json(page, base + 'receipt/', { operation_id: plan.operation_id }, {}, 403);
    await drop(page);
    await register(page);
    const replacement = await facts(page);
    expect(replacement.enrollment_id).not.toBe(before.enrollment_id);
    const codes = (await choices(replacement.enrollment_id)).map(([, code]) => code);
    expect(codes).toContain('NP');
    expect(codes).not.toContain('F');
    await reference.fill(plan.operation_id);
    expect((await page.request.post('/fixture/grading-scale-authority/')).status()).toBe(200);
    await button('Find saved grading approval').press('Enter');
    await expect(reference).toHaveCount(0);
    await expect(dialog).not.toContainText(plan.operation_id);
    expect(await facts(page)).toEqual(replacement);
});

test('program grading override and reviewed return to inheritance protect earlier attempts and recover the original decision', async ({ page }) => {
    test.setTimeout(180000);
    const ids = await start(page, '?registration=early-return');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(officer);
    const button = name => office.getByRole('button', { name, exact: true });
    const dialog = office.getByRole('dialog');
    const base = '/sis/programs/' + ids.program + '/grading-scale/';
    const global = '/sis/grading-scales/global/';
    const open = async () => {
        await office.goto('/admin/workspace/courses/');
        await office.locator('#directory-tabs [data-workspace="programs"]').click();
        await office.getByRole('button', { name: /BSCS|Computer Science/ }).first().click();
        await recordAction(office, 'Program grading scale');
    };
    const review = async reason => {
        await office.getByLabel('Reason for grading scale change', { exact: true }).fill(reason);
        const result = office.waitForResponse(r => new URL(r.url()).pathname === base + 'review/');
        await button('Review grading scale').click();
        const plan = await (await result).json();
        await expect(dialog).toContainText(plan.operation_id);
        return plan;
    };
    const choices = async enrollment => (await json(office,
        '/sis/sections/' + ids.section + '/students/' + ids.student + '/grade-choices/',
        { enrollment_id: enrollment }, officer)).items.map(item => item.code);
    await open();
    await button('Create program override').click();
    await button('Edit grade F').click();
    await office.getByLabel('Grade', { exact: true }).fill('NC');
    const override = await review('Fictional program grading requirements');
    await button('Approve reviewed grading scale').click();
    await expect(dialog).toContainText('Saved grading approval ' + override.operation_id);
    await register(page);
    const first = await facts(page);
    expect(await choices(first.enrollment_id)).toContain('NC');
    await button('Use global scale').click();
    await review('Fictional earlier global grading rules');
    await expect(dialog).toContainText('F: 50–100%');
    const current = await json(office, global, undefined, officer);
    const definition = { grades: current.scale.definition.grades.map(g => g.code === 'F' ? { ...g, code: 'NP' } : g) };
    const next = await json(office, global + 'review/', { definition, revision: current.revision,
        reason: 'Fictional updated global grading rules' }, officer);
    await json(office, global + 'commit/', { review_token: next.review_token }, officer);
    const stale = office.waitForResponse(r => new URL(r.url()).pathname === base + 'commit/');
    await button('Approve reviewed grading scale').press('Enter');
    expect((await stale).status()).toBe(409);
    await expect(button('Approve reviewed grading scale')).toBeDisabled();
    await button('Reload current grading scale').press('Enter');
    await button('Use global scale').click();
    const restored = await review('Fictional verified new global rules');
    await expect(dialog).toContainText('NP: 50–100%');
    await button('Approve reviewed grading scale').click();
    await expect(dialog).toContainText('Approved a return to the global scale.');
    await button('Close builder').click();
    await open();
    const reference = office.getByLabel('Grading approval reference');
    await reference.fill(next.operation_id);
    await button('Find saved grading approval').click();
    await expect(dialog).toContainText('The approval could not be verified.');
    await reference.fill(restored.operation_id);
    await button('Find saved grading approval').click();
    await expect(dialog).toContainText('Approved a return to the global scale.');
    await reference.fill(override.operation_id);
    await button('Find saved grading approval').click();
    await expect(dialog).toContainText('Approved 2 grade definitions.');
    expect(await choices(first.enrollment_id)).toContain('NC');
    expect(preserved(await facts(page))).toEqual(preserved(first));
    await drop(page);
    await register(page);
    const later = await facts(page);
    expect(later.enrollment_id).not.toBe(first.enrollment_id);
    const fresh = await choices(later.enrollment_id);
    expect(fresh).toContain('NP');
    expect(fresh).not.toContain('NC');
});

test('comparison publication can be confirmed without repeating the command and found after closing the drawer', async ({ page }) => {
    test.setTimeout(120000);
    const { office } = await setup(page, true);
    await policyOffice(office);
    const button = name => office.getByRole('button', { name, exact: true });
    const drawer = office.locator('#drawer-body');
    const base = '/sis/grade-comparison-policy/';
    const reason = 'Fictional confidential policy decision';
    await policyReview(office, 'half_up', reason);
    let command, writes = 0;
    await office.route('**' + base + 'publish/', async route => {
        writes++;
        command = payload(route.request());
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    });
    await button('Publish comparison policy').press('Enter');
    const check = button('Check saved comparison policy');
    await expect(check).toBeVisible();
    await expect(drawer).toContainText(command.publication_id);
    const later = await laterPolicy(office, 'floor', 1);
    const before = await facts(page);
    const read = office.waitForResponse(r => new URL(r.url()).pathname === base + 'receipt/');
    await check.press('Enter');
    const result = await read;
    expect(result.status()).toBe(200);
    expect(result.headers()['cache-control']).toContain('no-store');
    expect(result.headers()['phpdebugbar-id']).toBeUndefined();
    expect(payload(result.request())).toEqual({ publication_id: command.publication_id });
    expect(await result.json()).toEqual({ status: 'published', publication_id: command.publication_id,
        rules: command.rules, version: 1, current: { publication_id: later.publication_id, version: 2,
            rules: { rounding: 'floor', decimal_places: 2, cap_at_hundred: false } } });
    await expect(drawer).toContainText('Original publication: version 1');
    await expect(drawer).toContainText('Current publication: Version 2');
    await expect(drawer).not.toContainText(reason);
    await button('Back to students').press('Enter');
    await expect(office.locator('#record-drawer')).toBeHidden();
    await policyOffice(office);
    await expect(drawer).toContainText('Current publication: Version 2');
    const draft = office.getByLabel('Reason for policy publication', { exact: true });
    await draft.fill('Fictional unsubmitted policy');
    const find = button('Find a saved comparison policy');
    await find.press('Enter');
    const input = office.getByLabel('Comparison publication reference', { exact: true });
    await expect(input).toBeFocused();
    await input.fill('missing');
    await check.press('Enter');
    await expect(drawer).toContainText('Enter the full 26-character publication reference.');
    await input.fill('0'.repeat(25) + '9');
    await check.press('Enter');
    await expect(drawer).toContainText('This publication could not be verified.');
    await input.fill(command.publication_id.toLowerCase());
    await check.press('Enter');
    await expect(drawer).toContainText('Original publication: version 1');
    await expect(drawer).toContainText('Half up');
    await expect(drawer).toContainText('Current publication: Version 2');
    await expect(drawer).not.toContainText(reason);
    await office.setViewportSize({ width: 320, height: 810 });
    expect((await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    await button('Return to policy draft').press('Enter');
    await expect(find).toBeFocused();
    await expect(draft).toHaveValue('Fictional unsubmitted policy');
    await expect(office.getByLabel('Rounding rule', { exact: true })).toHaveValue('floor');
    expect(writes).toBe(1);
    expect((await json(office, base, undefined, officer)).publication_id).toBe(later.publication_id);
    await json(page, base + 'receipt/', { publication_id: command.publication_id }, {}, 403);
    expect(await facts(page)).toEqual(before);
});

test('original grade submission receipt survives lost replies, closed tabs and later approval', async ({ page }) => {
    const state = await setup(page), { ids, office, reviewer, base, registered } = state;
    const path = base + '/students/' + ids.student + '/final-grade-receipt/';
    const button = name => office.getByRole('button', { name, exact: true });
    const body = plan => ({ enrollment_id: registered.enrollment_id, operation_id: plan.operation_id });
    const check = 'Check saved grade submission';
    const posted = 'Original final grade posted', requested = 'Grade correction request submitted';
    let submissions = 0;
    await office.route('**/final-grades/commit/', async route => {
        submissions++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    });
    async function verify(plan, title, grade = 'B', status = null) {
        const reply = office.waitForResponse(response => new URL(response.url()).pathname === path);
        await button(check).press('Enter');
        const result = await reply;
        expect(result.status()).toBe(200);
        expect(result.headers()['cache-control']).toContain('no-store');
        expect(result.headers()['phpdebugbar-id']).toBeUndefined();
        expect(payload(result.request())).toEqual(body(plan));
        const receipt = await result.json();
        expect(receipt).toMatchObject({ grade_code: plan.grade.code, operation_id: plan.operation_id,
            action: title === posted ? 'posted' : 'requested', current: { grade_code: grade, request_status: status } });
        expect(JSON.stringify(receipt)).not.toMatch(/confidential|review_token|actor_id|reason/);
        await expect(office.getByRole('heading', { name: title, exact: true })).toBeFocused();
        const current = office.getByRole('region', { name: 'Current academic record', exact: true });
        await expect(current.getByText(grade, { exact: true })).toBeVisible();
        if (status) await expect(current.getByText(status[0].toUpperCase() + status.slice(1), { exact: true })).toBeVisible();
    }
    const initial = await gradeReview(state, 'B');
    await button('Confirm final grade').press('Enter');
    await verify(initial, posted);
    await button('Continue grading').click();
    await ownerRecord(page, 'B');
    const correction = await gradeReview(state, 'A', '1.5');
    await button('Submit request').click();
    await verify(correction, requested, 'B', 'pending');
    await office.goto('about:blank');
    await requestRecord(reviewer, correction.operation_id);
    await decisionReview(reviewer);
    const approval = reviewer.waitForResponse('**/grade-changes/*/commit/');
    await reviewer.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    expect((await approval).status()).toBe(200);
    await ownerRecord(page, 'A', '1.5');
    const current = await facts(page);
    await json(page, path, body(initial), {}, 403);
    await json(reviewer, path, body(initial), approver, 404);
    await office.goto('/admin/workspace/sections/');
    await button('JOURNEY.101').click();
    await button('Grade & attendance').click();
    await button('Grade history').click();
    await office.setViewportSize({ width: 360, height: 850 });
    const find = button('Find saved final grade or request');
    for (const [plan, title] of [[initial, posted], [correction, requested]]) {
        await find.click();
        const reference = office.getByLabel('Grade submission reference', { exact: true });
        await expect(reference).toBeFocused();
        await reference.fill(plan.operation_id.toLowerCase());
        await verify(plan, title, 'A', plan === correction ? 'approved' : null);
        if (plan === correction) {
            await expect(office.locator('#drawer-body')).toContainText('1.5');
            expect((await new AxeBuilder({ page: office }).include('#record-drawer')
                .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
            expect(await office.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        }
        await button('Close grade submission receipt').click();
        await expect(find).toBeFocused();
    }
    expect(submissions).toBe(2);
    expect(await facts(page)).toEqual(current);
});
