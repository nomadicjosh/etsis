const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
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
async function setup(page) {
    const ids = await start(page, '?final_grading=1'); await register(page);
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
async function recover(page, path, label, loseRead = null) {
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
    await retry.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    expect(count).toBe(2); await page.unroute(path); if (loseRead) await page.unroute(loseRead);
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
async function ownerNotice(page, expected) {
    await page.goto('/portal/student/'); await page.locator('#campus-notifications-open').click();
    await page.getByRole('button', { name: 'View academic record', exact: true }).click();
    const dialog = page.locator('.workspace-notification-dialog');
    await expect(dialog).toContainText('Current final grade');
    await expect(dialog.getByText(expected, { exact: true })).toBeVisible();
    expect(await dialog.innerText()).not.toMatch(/confidential|review_token|actor_id/);
}
async function newRequest(state, code, version) {
    const { office, ids, base, registered } = state;
    const choices = await json(office, `${base}/students/${ids.student}/grade-choices/`, {}, officer);
    const review = await json(office, `${base}/final-grades/review/`, { student_id: ids.student,
        enrollment_id: registered.enrollment_id, grade_id: choices.items.find(item => item.code === code).id,
        version, reason: 'Fictional later independent correction evidence.' }, officer);
    return json(office, `${base}/final-grades/commit/`, { student_id: ids.student, review_token: review.review_token }, officer);
}

test('final grading and combined correction reach independent approval and private student records while exact retries preserve later grades', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { ids, office, reviewer, base } = state;
    const initial = await gradeReview(state, 'B');
    const initialAccepted = await recover(office, '**/final-grades/commit/', 'Confirm final grade');
    const graded = await facts(page); expect(preserved(graded)).toEqual(preserved(state.registered));
    await ownerNotice(page, 'B'); await ownerRecord(page, 'B');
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
    const approved = await recover(reviewer, '**/grade-changes/*/commit/', 'Confirm decision', '**/grade-changes/' + requestId + '/');
    const after = await facts(page); expect(preserved(after)).toEqual(preserved(graded));
    await ownerNotice(page, 'A'); await ownerRecord(page, 'A', '1.5');
    const ownerUpdates = await json(page, '/portal/api/academic-updates/?include_read=1');
    expect(ownerUpdates.items).toHaveLength(1);
    expect(JSON.stringify(ownerUpdates)).not.toMatch(/confidential|review_token|credit_id|grade_points|reason/);
    const history = await json(office, `${base}/students/${ids.student}/grade-history/`, { cursor: null }, officer);
    expect(JSON.stringify(history)).toContain('B'); expect(JSON.stringify(history)).toContain('A');
    const later = await newRequest(state, 'B', 2);
    const laterReview = await json(reviewer, `/sis/grade-changes/${later.operation_id}/review/`,
        { outcome: 'approved', reason: 'Fictional later independent approved correction.' }, approver);
    await json(reviewer, `/sis/grade-changes/${later.operation_id}/commit/`, { review_token: laterReview.review_token }, approver);
    const final = await facts(page); await ownerRecord(page, 'B', '1.5');
    await json(office, `${base}/final-grades/commit/`, initialAccepted.original, officer);
    await json(office, `${base}/final-grades/commit/`, requested.original, officer);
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
