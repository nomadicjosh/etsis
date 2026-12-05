const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const answerPanel = page => page.locator('[id^="answer-revisions-"]');
const followUp = page => page.getByRole('region', { name: 'Application correction requests', exact: true });

async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { ...headers, Accept: 'application/json' } })
        : await post(page, path, data, headers);
    expect(response.status()).toBe(status);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    return response.json();
}
async function officeView(page) {
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/workspace/applications/');
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await expect(answerPanel(page)).toContainText('Fictional browser application');
    await expect(page.getByLabel('Answer version', { exact: true })).toBeEnabled();
}
async function setup(page) {
    const ids = await start(page, '?applicant=1&answer_corrections=1');
    await page.goto('/portal/apply/');
    await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional original study plans.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
    const application = (await json(page, '/portal/api/applications/', undefined, {})).items[0].id;
    const baseline = await facts(page);
    expect(baseline).toMatchObject({ persons: 2, students: 0, credits: 0, balance_minor: null });
    const office = await page.context().newPage();
    await officeView(office);
    return { ids, application, baseline, office };
}
async function lose(page, pattern) {
    const state = { pattern, command: null, accepted: null, lost: false };
    await page.route(pattern, async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!state.lost) {
            state.lost = true; state.command = command;
            const response = await route.fetch(); expect(response.ok()).toBe(true); state.accepted = await response.json();
            return route.abort('failed');
        }
        expect(JSON.stringify(command) === JSON.stringify(state.command)).toBe(true);
        await route.continue();
    });
    return state;
}
async function requestCorrections(office, interrupted = false, instructions = 'Please clarify your fictional study plans.') {
    await answerPanel(office).getByRole('button', { name: 'Request corrections', exact: true }).click();
    await office.getByLabel('Instructions for the applicant', { exact: true }).fill(instructions);
    await answerPanel(office).getByRole('button', { name: 'Review changes', exact: true }).click();
    const lost = interrupted ? await lose(office, '**/answers/commit/') : null;
    await answerPanel(office).getByRole('button', { name: 'Send request', exact: true }).click();
    if (interrupted) {
        await expect(answerPanel(office).getByRole('button', { name: 'Edit changes', exact: true })).toBeDisabled();
        await expect(office.getByLabel('Answer version', { exact: true })).toBeDisabled();
        await answerPanel(office).getByRole('button', { name: 'Retry original request', exact: true }).click();
    }
    await expect(answerPanel(office).getByRole('heading', { name: 'Corrections requested', exact: true })).toBeVisible();
    if (lost) await office.unroute(lost.pattern);
    return lost;
}
async function editOwner(page, text = 'Fictional corrected study plans.') {
    await page.reload();
    await page.getByRole('button', { name: /^View answers for / }).click();
    await answerPanel(page).getByRole('button', { name: 'Revise answers', exact: true }).click();
    await answerPanel(page).getByRole('textbox', { name: 'Your study plans', exact: true }).fill(text);
    await page.getByLabel('Reason for this change', { exact: true }).fill('Fictional owner clarification.');
    await answerPanel(page).getByRole('button', { name: 'Review changes', exact: true }).click();
}
async function history(page, application, text) {
    const current = await json(page, `/portal/api/applications/${application}/answers/`, undefined, {});
    const original = await json(page, `/portal/api/applications/${application}/answers/?original=1`, undefined, {});
    expect(current.answers.statement).toBe(text);
    expect(original.answers.statement).toBe('Fictional original study plans.');
    return current;
}

test('application follow-up, retained answer correction, offer and matriculation connect to one owner registration', async ({ page }) => {
    test.setTimeout(120000);
    const { application, baseline, office } = await setup(page);
    const base = `/sis/applications/${application}`;
    const oldDecision = await json(office, base + '/decision/review/', { decision: 'accept', reason: 'Fictional earlier review.', documents: [] });
    await page.getByRole('button', { name: /^Application correction requests/ }).click();
    await followUp(page).getByLabel('What needs attention?', { exact: true }).selectOption('answers');
    await followUp(page).getByLabel('Describe the correction you would like', { exact: true }).fill('Please reopen my fictional study plans.');
    const follow = await lose(page, '**/change-requests/request/');
    await followUp(page).getByRole('button', { name: 'Send request', exact: true }).click();
    await followUp(page).getByRole('button', { name: 'Retry captured action', exact: true }).click();
    await expect(followUp(page)).toContainText('Please reopen my fictional study plans.');
    await page.unroute(follow.pattern);
    expect(await facts(page)).toEqual(baseline);
    await office.getByRole('button', { name: /^Application correction requests/ }).click();
    await followUp(office).getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await followUp(office).getByLabel('Reply visible to the applicant', { exact: true }).fill('Fictional shared reply retained through correction.');
    await followUp(office).getByRole('button', { name: 'Review application answers', exact: true }).click();
    const requested = await requestCorrections(office, true);
    await expect(followUp(office).getByLabel('Reply visible to the applicant', { exact: true })).toHaveValue('Fictional shared reply retained through correction.');
    expect(await facts(page)).toEqual(baseline);
    expect((await post(office, base + '/decision/review/', { decision: 'accept', reason: 'Fictional pending correction refusal.', documents: [] }, staff)).status()).toBe(422);
    await editOwner(page);
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('.campus-application-answers')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const submitted = await lose(page, '**/answers/commit/');
    await answerPanel(page).getByRole('button', { name: 'Resubmit answers', exact: true }).click();
    await expect(answerPanel(page).getByRole('button', { name: 'Edit changes', exact: true })).toBeDisabled();
    await expect(page.getByLabel('Answer version', { exact: true })).toBeDisabled();
    await answerPanel(page).getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(answerPanel(page)).toContainText('Fictional corrected study plans.');
    await page.unroute(submitted.pattern);
    await history(page, application, 'Fictional corrected study plans.');
    const revised = await facts(page);
    expect(revised).toMatchObject({ persons: baseline.persons, students: 0, credits: 0, balance_minor: null });
    expect(revised.events).toBeGreaterThan(baseline.events);
    expect((await post(office, base + '/decision/commit/', { review_token: oldDecision.review_token }, staff)).status()).toBe(409);
    expect(await facts(page)).toEqual(revised);
    await followUp(office).getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(followUp(office).getByLabel('Reply visible to the applicant', { exact: true })).toHaveValue('Fictional shared reply retained through correction.');
    const closed = await lose(office, '**/change-requests/close/');
    await followUp(office).getByRole('button', { name: 'Reply and close follow-up', exact: true }).click();
    await expect(followUp(office).getByRole('button', { name: 'Retry captured action', exact: true })).toBeEnabled();
    const currentPattern = '**/change-requests/?*';
    await office.route(currentPattern, route => route.fulfill({ status: 409, json: { message: 'Fictional unavailable current requests.' } }));
    await followUp(office).getByRole('button', { name: 'Retry captured action', exact: true }).click();
    await expect(followUp(office)).toContainText('follow-up was saved');
    await expect(followUp(office).getByRole('button', { name: 'Refresh requests', exact: true })).toBeDisabled();
    await office.unroute(currentPattern);
    await followUp(office).getByRole('button', { name: 'Retry captured action', exact: true }).click();
    await expect(followUp(office)).toContainText('Follow-up saved.');
    await office.unroute(closed.pattern);
    await officeView(office);
    await office.getByRole('button', { name: 'Accept application', exact: true }).click();
    await office.getByLabel('Reason for admissions decision', { exact: false }).fill('Fictional independent admissions approval.');
    await office.getByRole('button', { name: 'Review admissions decision', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Fictional corrected study plans.');
    await office.getByRole('button', { name: 'Confirm acceptance', exact: true }).click();
    await office.getByRole('button', { name: 'Admission offer', exact: true }).click();
    await office.getByRole('button', { name: 'Issue offer', exact: true }).click();
    await office.getByLabel('Offer letter', { exact: true }).fill('Fictional welcome after corrected answers.');
    await office.getByLabel('Reason', { exact: true }).fill('Fictional required offer.');
    await office.getByRole('button', { name: 'Review', exact: true }).click();
    await office.getByRole('button', { name: 'Confirm', exact: true }).click();
    expect((await post(office, base + '/matriculate/review/', { reason: 'Fictional pending offer refusal.' }, staff)).status()).toBe(422);
    await page.reload();
    await page.getByRole('button', { name: /^Admission offer for / }).click();
    await page.getByRole('button', { name: 'Accept offer', exact: true }).click();
    await page.getByRole('button', { name: 'Review', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm', exact: true }).click();
    await expect(page.getByText('Offer accepted', { exact: true })).toBeVisible();
    await officeView(office);
    await office.getByRole('button', { name: 'Matriculate student', exact: true }).click();
    await office.getByLabel('Reason for matriculation', { exact: false }).fill('Fictional reviewed student creation.');
    await office.getByRole('button', { name: 'Review matriculation', exact: true }).click();
    await office.getByRole('button', { name: 'Confirm matriculation', exact: true }).click();
    await expect.poll(async () => (await facts(page)).students).toBe(1);
    await register(page);
    const registered = await facts(page);
    expect(registered).toMatchObject({ persons: baseline.persons, students: 1, credits: 1, balance_minor: 10000 });
    await json(office, base + '/answers/commit/', requested.command);
    await json(page, `/portal/api/applications/${application}/answers/commit/`, submitted.command, {});
    await json(page, `/portal/api/applications/${application}/change-requests/request/`, follow.command, {});
    await json(office, base + '/change-requests/close/', closed.command);
    await history(page, application, 'Fictional corrected study plans.');
    expect(await facts(page)).toEqual(registered);
    expect((await post(page, `/portal/api/applications/${application}/answers/commit/`, submitted.command,
        { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/applications/${application}/answers/`,
        { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});


test('a closed correction request refuses an old resubmission and revoked amendment authority requires fresh work', async ({ page }) => {
    test.setTimeout(90000);
    const { application, baseline, office } = await setup(page);
    await requestCorrections(office);
    await editOwner(page, 'Fictional draft retained across request changes.');
    const commands = [];
    await page.route('**/answers/commit/', async route => {
        commands.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        await route.continue();
    });
    await answerPanel(office).getByRole('button', { name: 'Close request', exact: true }).click();
    await office.getByLabel('Reason for this change', { exact: true }).fill('Fictional reason to close the initial request.');
    await answerPanel(office).getByRole('button', { name: 'Review changes', exact: true }).click();
    await expect(answerPanel(office).getByRole('heading', { name: 'Review before confirming', exact: true })).toBeVisible();
    await answerPanel(office).getByRole('button', { name: 'Close request', exact: true }).last().click();
    await expect(answerPanel(office).getByRole('heading', { name: 'Corrections requested', exact: true })).toHaveCount(0);
    await answerPanel(page).getByRole('button', { name: 'Resubmit answers', exact: true }).click();
    await expect(answerPanel(page).getByRole('button', { name: 'Resubmit answers', exact: true })).toBeDisabled();
    expect(await facts(page)).toEqual(baseline);
    await answerPanel(page).getByRole('button', { name: 'Edit changes', exact: true }).click();
    await expect(answerPanel(page).getByRole('textbox', { name: 'Your study plans', exact: true })).toHaveValue('Fictional draft retained across request changes.');
    await expect(page.getByLabel('Reason for this change', { exact: true })).toHaveValue('Fictional owner clarification.');
    await answerPanel(office).getByRole('button', { name: 'Request corrections', exact: true }).click();
    await office.getByLabel('Instructions for the applicant', { exact: true }).fill('Fictional private unconfirmed instructions.');
    await answerPanel(office).getByRole('button', { name: 'Review changes', exact: true }).click();
    await page.request.post('/fixture/amendment-authority/');
    await answerPanel(office).getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(answerPanel(office)).not.toContainText('Fictional original study plans.');
    await expect(answerPanel(office)).not.toContainText('Fictional private unconfirmed instructions.');
    await expect(office.getByRole('button', { name: 'Application answers', exact: true })).toBeDisabled();
    expect(await facts(page)).toEqual(baseline);
    await page.request.post('/fixture/amendment-authority/?restore=1');
    await officeView(office);
    await requestCorrections(office, false, 'Fictional fresh authorized instructions.');
    await answerPanel(page).getByRole('button', { name: 'Review changes', exact: true }).click();
    await answerPanel(page).getByRole('button', { name: 'Resubmit answers', exact: true }).click();
    await expect(answerPanel(page)).toContainText('Fictional draft retained across request changes.');
    expect(commands).toHaveLength(2);
    expect(commands[0].review_token === commands[1].review_token).toBe(false);
    await history(page, application, 'Fictional draft retained across request changes.');
    const revised = await facts(page);
    expect(revised).toMatchObject({ persons: baseline.persons, students: 0, credits: 0, balance_minor: null });
    expect((await post(page, `/portal/api/applications/${application}/answers/commit/`, commands[0])).status()).toBe(422);
    expect(await facts(page)).toEqual(revised);
    expect((await post(page, `/sis/applications/${application}/answers/review/`, { action: 'request', instructions: 'Fictional owner refusal.' })).status()).toBe(403);
});


test('stale follow-up replies refresh with the same draft and owner cancellation recovers without changing application facts', async ({ page }) => {
    test.setTimeout(150000);
    const { application, baseline, office } = await setup(page);
    const ownerBase = `/portal/api/applications/${application}/change-requests/`;
    const staffBase = `/sis/applications/${application}/change-requests/`;
    await page.getByRole('button', { name: /^Application correction requests/ }).click();
    await followUp(page).getByLabel('Describe the correction you would like', { exact: true }).fill('Fictional first program follow-up.');
    await followUp(page).getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(followUp(page)).toContainText('Follow-up saved.');
    await office.getByRole('button', { name: /^Application correction requests/ }).click();
    await followUp(office).getByLabel('Reply visible to the applicant', { exact: true }).fill('Fictional current reply remains a separate follow-up.');
    // A separate protected answer resubmission changes the application source, never the working correspondence.
    const review = await json(office, `/sis/applications/${application}/answers/review/`, {
        action: 'request', instructions: 'Fictional formal clarification changes the source.',
    });
    await json(office, `/sis/applications/${application}/answers/commit/`, { review_token: review.review_token });
    const ownerReview = await json(page, `/portal/api/applications/${application}/answers/review/`, {
        action: 'submit', answers: { statement: 'Fictional separately corrected study plans.' }, reason: 'Fictional independent answer correction.',
    }, {});
    await json(page, `/portal/api/applications/${application}/answers/commit/`, { review_token: ownerReview.review_token }, {});
    const revised = await facts(page); expect(revised.events).toBeGreaterThan(baseline.events);
    await followUp(office).getByRole('button', { name: 'Reply and close follow-up', exact: true }).click();
    await expect(followUp(office)).toContainText('Your draft is retained');
    await expect(followUp(office).getByRole('button', { name: 'Reply and close follow-up', exact: true })).toBeDisabled();
    await followUp(office).getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(followUp(office).getByLabel('Reply visible to the applicant', { exact: true })).toHaveValue('Fictional current reply remains a separate follow-up.');
    await followUp(office).getByRole('button', { name: 'Reply and close follow-up', exact: true }).click();
    await expect(followUp(office)).toContainText('Follow-up saved.');
    // The owner's stale cancel is refused rather than applied to another request.
    await followUp(page).getByRole('button', { name: 'Cancel request', exact: true }).click();
    await expect(followUp(page)).toContainText('Your draft is retained');
    await followUp(page).getByRole('button', { name: 'Refresh requests', exact: true }).click();
    await expect(followUp(page).getByRole('button', { name: 'Cancel request', exact: true })).toHaveCount(0);
    await followUp(page).getByLabel('Describe the correction you would like', { exact: true }).fill('Fictional second program follow-up deliberately requested.');
    await followUp(page).getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(followUp(page)).toContainText('Follow-up saved.');
    const cancelled = await lose(page, '**/change-requests/cancel/');
    await followUp(page).getByRole('button', { name: 'Cancel request', exact: true }).click();
    await followUp(page).getByRole('button', { name: 'Retry captured action', exact: true }).click();
    await expect(followUp(page)).toContainText('Follow-up saved.'); await page.unroute(cancelled.pattern);
    await followUp(page).getByRole('button', { name: 'Closed requests', exact: true }).click();
    await expect(followUp(page)).toContainText('Closed by admissions'); await expect(followUp(page)).toContainText('Cancelled by applicant');
    const rows = (await json(page, ownerBase + '?finished=1', undefined, {})).items;
    expect(rows).toHaveLength(2); expect(rows.every(row => row.version === 1)).toBe(true);
    await json(page, ownerBase + 'cancel/', cancelled.command, {}); expect(await facts(page)).toEqual(revised);
    expect((await post(page, ownerBase + 'cancel/', cancelled.command, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(staffBase, { headers: { Accept: 'application/json' } })).status()).toBe(403);
    expect((await page.request.get(ownerBase, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    const answers = await json(page, `/portal/api/applications/${application}/answers/`, undefined, {});
    expect(answers.request_pending).toBe(false); expect(answers.answers.statement).toBe('Fictional separately corrected study plans.');
    expect(await facts(page)).toEqual(revised); await office.close();
});
