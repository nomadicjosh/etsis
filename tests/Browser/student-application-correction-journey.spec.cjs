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
async function editOwner(page, text = 'Fictional corrected study plans.', fromNextSteps = false) {
    await page.reload();
    if (fromNextSteps) {
        await page.getByRole('button', { name: /^Next steps for / }).click();
        const guidance = page.getByRole('region', { name: 'Application next steps', exact: true });
        await expect(guidance).toContainText('Admissions requested changes to your submitted answers.');
        await guidance.getByRole('button', { name: 'Open requested answer changes', exact: true }).press('Enter');
    } else {
        await page.getByRole('button', { name: /^View answers for / }).click();
    }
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
    const steps = page.getByRole('button', { name: /^Next steps for / });
    await steps.press('Enter');
    const topic = followUp(page).getByLabel('What needs attention?', { exact: true });
    for (const [name, area] of [
        ['Review program questions', 'program'],
        ['Review entry term questions', 'entry_term'],
        ['Review application document questions', 'documents'],
        ['Review submitted answer questions', 'answers'],
    ]) {
        await page.getByRole('button', { name, exact: true }).press('Enter');
        await expect(topic).toBeFocused();
        await expect(topic).toHaveValue(area);
    }
    await followUp(page).getByLabel('Describe the correction you would like', { exact: true }).fill('Please reopen my fictional study plans.');
    await page.getByRole('button', { name: 'Review application document questions' }).press('Enter');
    await expect(followUp(page)).toContainText('Your unsent request is still on its original topic.');
    await expect(topic).toHaveValue('answers');
    await steps.press('Enter');
    const shortcut = followUp(page).getByRole('button', { name: 'Check my submitted answers' });
    await shortcut.press('Enter');
    await expect(answerPanel(page)).toContainText('Fictional original study plans.');
    await page.getByRole('button', { name: 'Close answers', exact: true }).press('Enter');
    await expect(shortcut).toBeFocused();
    await expect(followUp(page).getByLabel('Describe the correction you would like')).toHaveValue('Please reopen my fictional study plans.');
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
    await editOwner(page, undefined, true);
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('.campus-application-answers')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const submitted = await lose(page, '**/answers/commit/');
    await answerPanel(page).getByRole('button', { name: 'Resubmit answers', exact: true }).click();
    await expect(answerPanel(page).getByRole('button', { name: 'Edit changes', exact: true })).toBeDisabled();
    await expect(page.getByLabel('Answer version', { exact: true })).toBeDisabled();
    await answerPanel(page).getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(answerPanel(page)).toContainText('Fictional corrected study plans.');
    const guidance = page.getByRole('region', { name: 'Application next steps', exact: true });
    await expect(guidance).not.toContainText('Admissions requested changes to your submitted answers.');
    await expect(guidance.getByRole('button', { name: 'Open requested answer changes', exact: true })).toHaveCount(0);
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
    await page.getByRole('button', { name: /^Next steps for / }).click();
    const guidance = page.locator('.admission-guidance:visible');
    const corrections = guidance.getByRole('button', { name: 'Review open correction requests', exact: true });
    await expect(guidance.getByRole('heading', { level: 3 })).toBeVisible();
    await expect(corrections).toHaveCount(0);
    await page.getByRole('button', { name: /^Application correction requests/ }).click();
    await followUp(page).getByLabel('Describe the correction you would like', { exact: true }).fill('Fictional first program follow-up.');
    await followUp(page).getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(followUp(page)).toContainText('Follow-up saved.');
    await expect(followUp(page).getByRole('button', { name: 'Send request', exact: true })).toBeDisabled();
    await expect(followUp(page)).toContainText('A new follow-up is currently unavailable for this topic.');
    await expect(corrections).toBeVisible();
    await expect(guidance).not.toContainText('Fictional first program follow-up.');
    await followUp(page).getByRole('button', { name: 'Closed requests', exact: true }).click();
    await expect(corrections).toBeEnabled();
    await corrections.focus();
    await page.keyboard.press('Enter');
    await expect(followUp(page).getByRole('button', { name: 'Open requests', exact: true })).toBeFocused();
    await expect(followUp(page)).toContainText('Fictional first program follow-up.');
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
    await expect(corrections).toHaveCount(0);
    await expect(guidance.getByRole('heading', { level: 3 })).toBeVisible();
    await followUp(page).getByRole('button', { name: 'Closed requests', exact: true }).click();
    await expect(followUp(page)).toContainText('Closed by admissions'); await expect(followUp(page)).toContainText('Cancelled by applicant');
    const replies = guidance.getByRole('button', { name: 'Review admissions replies', exact: true });
    await expect(replies).toBeVisible();
    await expect(guidance).not.toContainText('Fictional current reply');
    await followUp(page).getByRole('button', { name: 'Open requests', exact: true }).click();
    const draft = followUp(page).getByLabel('Describe the correction you would like', { exact: true });
    await draft.fill('Fictional unsent wording to retain.');
    await replies.press('Enter');
    await expect(followUp(page).getByRole('button', { name: 'Admissions replies', exact: true })).toBeFocused();
    await expect(followUp(page)).toContainText('Fictional current reply remains a separate follow-up.');
    await expect(followUp(page)).not.toContainText('Cancelled by applicant');
    await followUp(page).getByRole('button', { name: 'Open requests', exact: true }).click();
    await expect(draft).toHaveValue('Fictional unsent wording to retain.');
    await draft.fill('');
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

test('lost answer change replies recover by reference across requests, resubmission and closure', async ({ page }) => {
    test.setTimeout(180000);
    const { office, application, baseline } = await setup(page);
    const lookupPath = '**/answers/receipt/';
    async function recover(actor, label, outcome) {
        const panel = answerPanel(actor);
        const reference = await panel.locator('code').textContent();
        const intercepted = await lose(actor, '**/answers/commit/');
        const commits = [];
        actor.on('request', request => {
            if (request.url().endsWith('/answers/commit/')) commits.push(request.method());
        });
        await panel.getByRole('button', { name: label, exact: true }).last().click();
        const check = panel.getByRole('button', { name: 'Check saved answer change' });
        await expect(check).toBeEnabled();
        if (actor === page) {
            await page.getByRole('button', { name: 'Refresh status', exact: true }).click();
            await expect(panel.getByRole('button', { name: 'Retry original request' })).toBeEnabled();
            await page.getByRole('button', { name: 'Close answers', exact: true }).click();
            await expect(check).toBeEnabled();
        }
        await actor.route(lookupPath, route => route.abort('failed'), { times: 1 });
        await check.press('Enter');
        await expect(actor.getByText(/This change could not be confirmed/)).toBeFocused();
        await expect(panel.getByRole('button', { name: 'Edit changes' })).toBeDisabled();
        const read = actor.waitForResponse(lookupPath);
        await check.press('Enter');
        const response = await read;
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        const { receipt } = await response.json();
        expect(receipt).toEqual({ application_id: application, reference, status: outcome, at: expect.any(String) });
        await expect(panel.locator('code')).toHaveCount(0);
        expect(commits).toEqual(['POST']);
        await actor.unroute(intercepted.pattern);
        return reference;
    }
    async function lookup(actor, reference, message) {
        const panel = answerPanel(actor);
        await panel.locator('summary').filter({ hasText: 'Find answer change receipt' }).press('Enter');
        const input = panel.getByRole('textbox', { name: 'Answer change reference' });
        await input.fill(reference.toLowerCase());
        await input.press('Enter');
        await expect(panel.getByText(message)).toBeFocused();
        await expect(panel.locator('details')).not.toContainText('Fictional');
        await panel.locator('summary').filter({ hasText: 'Find answer change receipt' }).press('Enter');
        await expect(panel.locator('details input')).toHaveCount(0);
    }
    const panel = answerPanel(office);
    await panel.getByRole('button', { name: 'Request corrections' }).click();
    await office.getByLabel('Instructions for the applicant').fill('Fictional private correction instructions.');
    await panel.getByRole('button', { name: 'Review changes' }).click();
    const request = await recover(office, 'Send request', 'requested');
    await editOwner(page);
    const revision = await recover(page, 'Resubmit answers', 'submitted');
    await officeView(office);
    await lookup(office, request, /Correction request recorded/);
    await requestCorrections(office);
    await panel.getByRole('button', { name: 'Close request', exact: true }).click();
    await office.getByLabel('Reason for this change').fill('Fictional private closure reason.');
    await panel.getByRole('button', { name: 'Review changes' }).click();
    const closed = await recover(office, 'Close request', 'cancelled');
    await officeView(office);
    await lookup(office, closed, /Correction request closed/);
    await lookup(office, revision, /This change could not be confirmed/);
    await page.reload();
    await page.getByRole('button', { name: /^View answers for / }).click();
    await lookup(page, revision, /Revised answers submitted/);
    await lookup(page, request, /This change could not be confirmed/);
    const current = await history(page, application, 'Fictional corrected study plans.');
    expect(current.versions).toHaveLength(1);
    expect(await facts(page)).toMatchObject({ persons: baseline.persons, students: 0, credits: 0 });
    expect(await page.evaluate(() => sessionStorage.length + localStorage.length)).toBe(0);
});

test('follow-up receipts recover lost sends, cancellations and office replies without repeating a write', async ({ page }) => {
    test.setTimeout(180000);
    const { application, baseline, office } = await setup(page);
    const owner = `/portal/api/applications/${application}/change-requests/`;
    const writes = [];
    for (const actor of [page, office]) actor.on('request', request => {
        if (/change-requests\/(request|cancel|close)\/$/.test(request.url())) writes.push(request.method());
    });
    const open = actor => actor.getByRole('button', { name: /^Application correction requests/ }).click();
    async function confirm(actor, action, label, expected) {
        const panel = followUp(actor);
        const lost = await lose(actor, '**/change-requests/' + action + '/');
        await panel.getByRole('button', { name: label, exact: true }).click();
        const check = panel.getByRole('button', { name: 'Check saved follow-up' });
        await expect(check).toBeEnabled();
        const pattern = '**/change-requests/receipts/';
        await actor.route(pattern, route => route.abort('failed'), { times: 1 });
        await check.press('Enter');
        await expect(panel.getByText(/No matching receipt/)).toBeFocused();
        const reading = actor.waitForResponse(pattern);
        await check.press('Enter');
        const response = await reading;
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        const id = lost.command.request_id;
        expect(lost.accepted).toEqual({ id, application_id: application, area: 'program', status: expected,
            application_revision: lost.command.application_revision, version: action === 'request' ? 0 : 1 });
        expect(await response.json()).toEqual({ items: [{ request_id: id, application_id: application,
            area: 'program', status: expected, at: expect.any(String) }] });
        await expect(panel).toContainText('Follow-up saved.');
        await actor.unroute(lost.pattern);
        return id;
    }
    async function lookup(actor, id, statuses) {
        const details = followUp(actor).locator('details').filter({ hasText: 'Find follow-up receipts' });
        await details.locator('summary').press('Enter');
        const input = details.getByRole('textbox', { name: 'Follow-up reference' });
        await input.fill(id.toLowerCase());
        const reading = actor.waitForResponse('**/change-requests/receipts/');
        await input.press('Enter');
        const response = await reading;
        expect(JSON.parse(new URLSearchParams(response.request().postData()).get('_workspace_json'))).toEqual({ request_id: id });
        const receipts = await response.json();
        expect(receipts.items.map(item => item.status)).toEqual(statuses);
        await expect(details.getByRole('status')).toBeFocused();
        await expect(details).not.toContainText('Fictional');
        const read = details.getByRole('button', { name: 'Read this follow-up' });
        if (statuses.length) {
            expect(receipts.current).toEqual({ status: statuses.includes('cancelled') ? 'cancelled' : 'closed', version: 1 });
            await expect(details).toContainText('Current follow-up status');
            const thread = '**/change-requests/thread/';
            await actor.route(thread, route => route.abort('failed'), { times: 1 });
            await read.press('Enter');
            await expect(details.getByText(/The follow-up could not be loaded/)).toBeFocused();
            const opened = actor.waitForResponse(thread);
            await read.press('Enter');
            const current = await opened;
            expect(current.status()).toBe(200);
            expect(current.headers()['cache-control']).toContain('no-store');
            expect(JSON.stringify(await current.json())).not.toMatch(/owner_user_id|actor_id|intent_hash|receipts/);
            await expect(details.getByRole('heading')).toBeFocused();
            if (statuses.includes('cancelled')) {
                await expect(details).toContainText('Fictional second follow-up.');
                await expect(details).not.toContainText('Fictional reply.');
            } else {
                await expect(details).toContainText('Fictional program follow-up.');
                await expect(details).toContainText('Fictional reply.');
            }
            await input.fill('');
            await expect(details).not.toContainText('Fictional');
        } else await expect(read).toHaveCount(0);
        await details.locator('summary').press('Enter');
        await expect(details.locator('input')).toHaveCount(0);
    }
    await open(page);
    const message = followUp(page).getByLabel('Describe the correction you would like', { exact: true });
    await message.fill('Fictional program follow-up.');
    const first = await confirm(page, 'request', 'Send request', 'requested');
    await open(office);
    await followUp(office).getByLabel('Reply visible to the applicant').fill('Fictional reply.');
    expect(await confirm(office, 'close', 'Reply and close follow-up', 'closed')).toBe(first);
    await page.reload();
    await open(page);
    await lookup(page, first, ['requested']);
    await message.fill('Fictional second follow-up.');
    const second = await confirm(page, 'request', 'Send request', 'requested');
    expect(await confirm(page, 'cancel', 'Cancel request', 'cancelled')).toBe(second);
    await page.reload();
    await open(page);
    await lookup(page, second, ['requested', 'cancelled']);
    await officeView(office);
    await open(office);
    await lookup(office, first, ['closed']);
    await lookup(office, second, []);
    expect((await post(page, owner + 'thread/', { request_id: second }, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, owner + 'thread/', { request_id: first }, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect((await post(office, '/sis/applications/' + application + '/change-requests/thread/', { request_id: second })).status()).toBe(403);
    expect((await post(page, owner + 'receipts/', { request_id: second }, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, owner + 'receipts/', { request_id: first }, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect(writes).toHaveLength(4);
    expect(await facts(page)).toEqual(baseline);
});

test('an applicant can reopen an older submission after fifty newer records without crossing ownership', async ({ page }) => {
    test.setTimeout(100000);
    const ids = await start(page, '?applicant=1&application_paging=1');
    const baseline = await facts(page);
    const path = '/portal/api/applications/';
    const headers = { 'X-Profile-Person': ids.person };
    const first = await json(page, path, undefined, headers);
    expect(first.items).toHaveLength(50);
    expect(first.next_after).toBe(first.items.at(-1).id);
    await json(page, path + '?after=' + ids.other_application, undefined, headers, 403);
    await json(page, path + '?after=invalid', undefined, headers, 422);
    await json(page, path + '?application=' + ids.other_application, undefined, headers, 403);
    await json(page, path + '?application=', undefined, headers, 422);
    await page.goto('/portal/apply/');
    const list = page.getByRole('table', { name: 'Your admissions applications' });
    await expect(list.getByRole('row')).toHaveCount(51);
    await page.getByRole('button', { name: 'Older applications', exact: true }).press('Enter');
    await expect(list.getByRole('row')).toHaveCount(2);
    const refresh = page.getByRole('button', { name: 'Refresh status', exact: true });
    const refreshedPage = page.waitForResponse(response => {
        const url = new URL(response.url());
        return url.pathname === path && url.searchParams.get('after') === first.next_after;
    });
    await refresh.press('Enter');
    expect((await refreshedPage).status()).toBe(200);
    await expect(page.getByText('Application page 2', { exact: true })).toBeVisible();
    await expect(list.getByRole('row')).toHaveCount(2);
    const answerReads = [];
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.pathname.endsWith('/answers/') || url.pathname.startsWith('/sis/form-submissions/')) {
            answerReads.push({ method: request.method(), owner: request.headers()['x-profile-person'] });
        }
    });
    await list.getByRole('button', { name: /View answers for/ }).click();
    await expect(answerPanel(page)).toContainText('Fictional earlier study plans.');
    expect(answerReads).toEqual([{ method: 'GET', owner: ids.person }]);
    await page.getByRole('button', { name: 'Newer applications', exact: true }).click();
    await expect(list.getByRole('row')).toHaveCount(51);
    await expect(answerPanel(page)).toHaveCount(0);
    await page.getByText('Find submission receipt', { exact: true }).first().press('Enter');
    const reference = page.getByRole('textbox', { name: 'Application submission reference' });
    await reference.fill(ids.earlier_submission.toLowerCase());
    await reference.press('Enter');
    const open = page.getByRole('button', { name: 'View this application', exact: true });
    await open.press('Enter');
    await expect(list.getByRole('row')).toHaveCount(2);
    await expect(list.getByRole('button', { name: /View answers for/ })).toBeVisible();
    await expect(page.getByText('Fictional earlier study plans.')).toHaveCount(0);
    await page.getByRole('button', { name: 'Return to latest applications', exact: true }).click();
    await expect(list.getByRole('row')).toHaveCount(51);
    expect(await facts(page)).toEqual(baseline);
});

for (const area of ['checklist', 'documents']) {
    test('applicant and admissions resolve a ' + area + ' follow-up independently of the application', async ({ page }) => {
        test.setTimeout(150000);
        const { application, baseline, office } = await setup(page);
        const topic = 'Application ' + area;
        const message = 'Please check the fictional ' + area + ' status.';
        const reply = 'Fictional separate review completed for ' + area + '.';
        const writes = [];
        for (const tab of [page, office]) tab.on('request', req => {
            const path = new URL(req.url()).pathname;
            if (req.method() === 'POST' && path.includes('/applications/' + application + '/')) writes.push(path);
        });
        await page.getByRole('button', { name: /^Application correction requests/ }).click();
        await followUp(page).getByLabel('What needs attention?').selectOption(area);
        const wording = followUp(page).getByLabel('Describe the correction you would like');
        await wording.fill(message);
        const ownerPanel = page.getByRole('region', { name: area === 'documents' ? topic : 'Application next steps', exact: true });
        const openDetails = followUp(page).getByRole('button', { name: 'Check my application ' + area, exact: true });
        await openDetails.press('Enter');
        await expect(ownerPanel.locator(area === 'documents' ? 'legend' : 'h3').first()).toBeFocused();
        await expect(wording).toHaveValue(message);
        await followUp(page).getByRole('button', { name: 'Send request', exact: true }).click();
        await expect(followUp(page)).toContainText('Follow-up saved.');
        await office.getByRole('button', { name: /^Application correction requests/ }).click();
        await expect(followUp(office)).toContainText(message);
        const draft = followUp(office).getByLabel('Reply visible to the applicant');
        await draft.fill(reply);
        const review = followUp(office).getByRole('button', { name: 'Review application ' + area, exact: true });
        await review.press('Enter');
        const panel = office.getByRole('region', { name: area === 'documents' ? topic : 'Application checklist and follow-up', exact: true });
        await expect(panel.locator('legend').first()).toBeVisible();
        await expect(area === 'documents' ? panel.locator('legend').first() : panel).toBeFocused();
        await review.press('Enter');
        await expect(panel).toBeVisible();
        await expect(draft).toHaveValue(reply);
        await followUp(office).getByRole('button', { name: 'Reply and close follow-up' }).click();
        await expect(followUp(office)).toContainText('Follow-up saved.');
        await followUp(page).getByRole('button', { name: 'Closed requests' }).click();
        await expect(followUp(page)).toContainText(reply);
        await expect(followUp(page).getByRole('heading', { name: topic, exact: true })).toBeVisible();
        await openDetails.press('Enter');
        await expect(ownerPanel).toBeVisible();
        await expect(followUp(page)).toContainText(reply);
        expect(writes).toEqual([`/portal/api/applications/${application}/change-requests/request/`,
            `/sis/applications/${application}/change-requests/close/`]);
        expect(await facts(page)).toEqual(baseline);
    });
}
