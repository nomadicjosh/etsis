const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const follow = page => page.getByRole('region', { name: 'Application correction requests', exact: true });
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status()).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function officeView(page) {
    await page.setExtraHTTPHeaders(staff); await page.goto('/admin/workspace/applications/');
    await page.locator('#directory-search').fill('Fictional'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional original plans and targets remain recorded.');
}
async function setup(page, query = '') {
    const ids = await start(page, '?applicant=1&target_intake=1' + query);
    await page.goto('/portal/apply/');
    await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional original plans and targets remain recorded.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
    const application = (await json(page, '/portal/api/applications/')).items[0].id;
    const original = (await json(page, `/portal/api/applications/${application}/history/`)).original;
    expect(original.entry_term.code).toBe('27/FA'); expect(original.program.code).toBe('BSCS');
    const office = await page.context().newPage(); await officeView(office);
    return { ids, application, original, office, baseline: await facts(page) };
}

test('a different published form requires fresh applicant answers and a separate admission review', async ({ page }) => {
    const { ids, application, original, office, baseline } = await setup(page, '&separate_target_form=1');
    await recordAction(office, 'Correct application program');
    await office.getByRole('button', { name: 'Find programs', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('A new application is required.');
    await expect(office.getByRole('radio', { name: /FICT-ARTS/ })).toHaveCount(0);
    await json(office, `/sis/applications/${application}/program/review/`,
        { target_program: ids.target_program, reason: 'Fictional attempted reuse.' }, staff, 422);
    expect(await facts(page)).toEqual(baseline);

    await page.goto('/portal/apply/');
    await page.getByLabel('Choose your academic program').selectOption(ids.target_program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.target_term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    const portfolio = page.getByRole('textbox', { name: 'Your portfolio plans', exact: true });
    await expect(portfolio).toHaveValue('');
    await expect(page.getByRole('textbox', { name: 'Your study plans', exact: true })).toHaveCount(0);
    await portfolio.fill('Fictional fresh answers for the target program.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Fictional target arts');
    const applications = (await json(page, '/portal/api/applications/')).items;
    expect(applications).toHaveLength(2);
    const target = applications.find(item => item.id !== application).id;
    const history = await json(page, `/portal/api/applications/${target}/history/`);
    expect(history.original).toMatchObject({ program: { code: 'FICT-ARTS' }, entry_term: { code: '28/FA' } });
    const oldPath = `/portal/api/applications/${application}/`;
    expect((await json(page, oldPath + 'history/')).original).toEqual(original);
    expect((await json(page, oldPath + 'answers/?original=1')).answers)
        .toEqual({ statement: 'Fictional original plans and targets remain recorded.' });
    expect((await json(page, `/portal/api/applications/${target}/answers/?original=1`)).answers)
        .toEqual({ portfolio: 'Fictional fresh answers for the target program.' });
    await admit(office, target);
    expect((await json(page, oldPath + 'next-steps/')).application_status).toBe('submitted');
    expect((await json(page, `/portal/api/applications/${target}/next-steps/`)).application_status).toBe('accepted');
    expect(await facts(page)).toMatchObject({ persons: baseline.persons, students: 0, credits: 0 });

    const offerPath = `/sis/applications/${target}/offer/`;
    const letter = await json(office, offerPath + 'review/', {
        action: 'issue', title: 'Fictional offer for the new application', message: 'Fictional program offer.',
        respond_by: '', reason: 'Fictional review of the new target submission.',
    }, staff);
    await json(office, offerPath + 'commit/', { review_token: letter.review_token }, staff);
    const responsePath = `/portal/api/applications/${target}/offer/`;
    const response = await json(page, responsePath + 'review/', { action: 'accept' });
    await json(page, responsePath + 'commit/', { review_token: response.review_token });
    await matriculate(page, office, target, 'FICT-ARTS', '28/FA', '2028-2029',
        { program_id: ids.target_program, entry_term_id: ids.target_term });
    expect((await json(page, oldPath + 'next-steps/')).application_status).toBe('submitted');
    expect((await json(page, oldPath + 'history/')).original).toEqual(original);
});
async function interrupted(page, path, confirm, revise = 'Revise') {
    const state = { command: null, attempts: 0 };
    await page.route(path, async route => {
        if (route.request().method() !== 'POST') return route.continue();
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++state.attempts === 1) {
            state.command = command; const response = await route.fetch(); expect(response.status()).toBe(200);
            return route.abort('failed');
        }
        expect(command).toEqual(state.command); await route.continue();
    });
    await page.getByRole('button', { name: confirm, exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled(); await expect(page.getByRole('button', { name: revise, exact: true })).toBeDisabled();
    await retry.click(); await expect(retry).toHaveCount(0); expect(state.attempts).toBe(2);
    await page.unroute(path); return state.command;
}
async function intakeReview(office, kind, code) {
    await office.getByRole('button', { name: kind === 'correct' ? 'Correct entry term' : kind === 'defer' ? 'Choose later intake' : 'Review current intake', exact: true }).click();
    if (kind !== 'reconfirm') {
        await office.locator('#drawer-body').getByRole('searchbox').fill(code);
        await office.getByRole('button', { name: 'Find terms', exact: true }).click();
        await office.getByRole('radio', { name: new RegExp(code) }).check();
    }
    await office.getByLabel(kind === 'correct' ? 'Reason for correction' : 'Reason for approval', { exact: true }).fill('Fictional reasoned intake instruction.');
    const [review] = await Promise.all([office.waitForResponse(response => response.url().endsWith('/entry/review/')),
        office.getByRole('button', { name: 'Review intake', exact: true }).click()]);
    expect(await review.json()).toMatchObject({ review_token: expect.any(String) });
    expect(review.status()).toBe(200);
}
async function admit(office, application) {
    const base = `/sis/applications/${application}/decision/`;
    const review = await json(office, base + 'review/', { decision: 'accept', reason: 'Fictional current-target admission.', documents: [] }, staff);
    await json(office, base + 'commit/', { review_token: review.review_token }, staff);
}
async function letter(page, office, application) {
    const base = `/sis/applications/${application}/offer/`;
    const review = await json(office, base + 'review/', { action: 'issue', title: 'Fictional current intake offer', message: 'Fictional current target letter.', respond_by: '', reason: 'Fictional reviewed letter.' }, staff);
    const issued = { review_token: review.review_token }; await json(office, base + 'commit/', issued, staff);
    await page.reload(); await page.getByRole('button', { name: /^Admission offer for / }).click();
    await page.getByRole('button', { name: 'Accept offer', exact: true }).click();
    await page.getByRole('button', { name: 'Review', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm', exact: true }).click();
    await expect(page.getByText('Offer accepted', { exact: true })).toBeVisible();
    return issued;
}
async function matriculate(page, office, application, program, term, year, expected) {
    const base = `/sis/applications/${application}/matriculate/`;
    const review = await json(office, base + 'review/', { reason: 'Fictional target and cohort verified before matriculation.' }, staff);
    expect(review.source).toMatchObject({ program_code: program, entry_term_code: term });
    expect(review.source.cohort.year_code).toBe(year);
    const result = await json(office, base + 'commit/', { review_token: review.review_token }, staff, 201);
    expect(result).toMatchObject(expected);
    await page.reload();
    const row = page.getByRole('row').filter({ hasText: term }).filter({ hasText: 'Student record linked' });
    await row.getByRole('button', { name: /^Next steps for / }).press('Enter');
    const link = row.getByRole('link', { name: 'Check registration options', exact: true });
    await expect(link).toHaveAttribute('href', '/portal/student/registration/?term=' + expected.entry_term_id);
    await link.press('Enter');
    await register(page, expected.entry_term_id);
    const recorded = await facts(page);
    expect(recorded).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 });
    return recorded;
}

test('owner target follow-up reaches compatible program and intake corrections, fresh admission and registration under the corrected pursuit', async ({ page }) => {
    test.setTimeout(150000);
    const { ids, application, original, office, baseline } = await setup(page);
    const decision = await json(office, `/sis/applications/${application}/decision/review/`, { decision: 'accept', reason: 'Fictional earlier unconfirmed decision.', documents: [] }, staff);
    await page.getByRole('button', { name: /^Application correction requests/ }).click();
    for (const [index, area] of ['program', 'entry_term'].entries()) {
        await follow(page).getByLabel('What needs attention?', { exact: true }).selectOption(area);
        await follow(page).getByLabel('Describe the correction you would like', { exact: true }).fill(`Fictional ${area} correction request.`);
        await follow(page).getByRole('button', { name: 'Send request', exact: true }).click();
        await expect(follow(page).getByRole('article')).toHaveCount(index + 1);
    }
    expect(await facts(page)).toEqual(baseline);
    await office.getByRole('button', { name: /^Application correction requests/ }).click();
    const programRequest = follow(office).getByRole('article').filter({ hasText: 'Fictional program correction request.' });
    await programRequest.getByLabel('Reply visible to the applicant', { exact: true }).fill('Fictional program response retained through correction.');
    await programRequest.getByRole('button', { name: 'Review program correction', exact: true }).click();
    await office.getByRole('button', { name: 'Find programs', exact: true }).click();
    await office.getByRole('radio', { name: /FICT-ARTS/ }).check();
    await office.getByLabel('Reason for program correction', { exact: true }).fill('Fictional shared-form program correction.');
    await office.getByRole('button', { name: 'Review program correction', exact: true }).click();
    const program = await interrupted(office, '**/program/commit/', 'Confirm program correction');
    await expect(follow(office).getByLabel('Reply visible to the applicant', { exact: true }).first()).toHaveCount(1);
    await expect(office.locator('#drawer-body')).toContainText('Fictional original plans and targets remain recorded.');
    const entryRequest = follow(office).getByRole('article').filter({ hasText: 'Fictional entry_term correction request.' });
    await entryRequest.getByRole('button', { name: 'Review entry-term correction', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Current entry term');
    await intakeReview(office, 'correct', '28/FA');
    await office.setViewportSize({ width: 320, height: 1000 });
    expect((await new AxeBuilder({ page: office }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const intake = await interrupted(office, '**/entry/commit/', 'Confirm entry-term correction');
    await expect(follow(office).getByRole('article')).toHaveCount(2);
    await expect(follow(office).getByRole('article').filter({ hasText: 'Fictional program correction request.' }).getByLabel('Reply visible to the applicant', { exact: true }))
        .toHaveValue('Fictional program response retained through correction.');
    const corrected = await facts(page);
    expect(corrected).toMatchObject({ persons: 2, students: 0, credits: 0, balance_minor: null });
    expect((await post(office, `/sis/applications/${application}/decision/commit/`, { review_token: decision.review_token }, staff)).status()).toBe(409);
    while (await follow(office).getByRole('article').count()) {
        const count = await follow(office).getByRole('article').count(), card = follow(office).getByRole('article').first();
        await card.getByLabel('Reply visible to the applicant', { exact: true }).fill('Fictional verified current target; follow-up closed separately.');
        await card.getByRole('button', { name: 'Reply and close follow-up', exact: true }).click();
        await expect(follow(office).getByRole('article')).toHaveCount(count - 1);
    }
    expect(await facts(page)).toEqual(corrected);
    await admit(office, application); await letter(page, office, application);
    const registered = await matriculate(page, office, application, 'FICT-ARTS', '28/FA', '2028-2029',
        { program_id: ids.target_program, entry_term_id: ids.target_term });
    await json(office, `/sis/applications/${application}/program/commit/`, program, staff);
    await json(office, `/sis/applications/${application}/entry/commit/`, intake, staff);
    expect(await facts(page)).toEqual(registered);
    const history = await json(page, `/portal/api/applications/${application}/history/`);
    expect(history.original).toEqual(original); expect(history.current).toMatchObject({ program: { code: 'FICT-ARTS' }, entry_term: { code: '28/FA' } });
    expect((await json(page, `/portal/api/applications/${application}/answers/?original=1`)).answers.statement).toBe('Fictional original plans and targets remain recorded.');
    expect((await json(page, '/portal/api/grade-context/')).students[0]).toMatchObject({ entry_term_id: ids.target_term });
});

test('deferment and calendar reapproval require current authority and a fresh offer while old receipts preserve the later intake and cohort', async ({ page }) => {
    test.setTimeout(150000);
    const { ids, application, original, office } = await setup(page, '&deferred=1');
    await admit(office, application); const oldOffer = await letter(page, office, application);
    const oldMatriculation = await json(office, `/sis/applications/${application}/matriculate/review/`, { reason: 'Fictional original intake matriculation review.' }, staff);
    const beforeFollowUp = await facts(page);
    const steps = page.getByRole('button', { name: /^Next steps for / });
    await steps.press('Enter');
    await page.getByRole('button', { name: 'Review entry term questions' }).press('Enter');
    const topic = follow(page).getByLabel('What needs attention?', { exact: true });
    await expect(topic).toBeFocused();
    await expect(page.getByRole('button', { name: 'Review program questions' })).toHaveCount(0);
    await steps.press('Enter');
    await expect(topic).toHaveValue('entry_term');
    await expect(topic.locator('option')).toHaveText(['Entry term', 'Admission offer']);
    const question = 'Fictional request to move my accepted intake.';
    await follow(page).getByLabel('Describe the correction you would like', { exact: true }).fill(question);
    const submitted = page.waitForResponse(response => response.url().includes('/change-requests/request/'));
    await follow(page).getByRole('button', { name: 'Send request', exact: true }).click();
    const sent = await submitted;
    expect(sent.status()).toBe(200);
    const originalQuestion = JSON.parse(new URLSearchParams(sent.request().postData()).get('_workspace_json'));
    await expect(follow(page).getByRole('article')).toContainText(question);
    expect(await facts(page)).toEqual(beforeFollowUp);
    await officeView(office); await recordAction(office, 'Entry term'); await intakeReview(office, 'defer', '29/FA');
    const before = await facts(page);
    await page.request.post('/fixture/target-intake-authority/?defer=1');
    await office.getByRole('button', { name: 'Approve intake', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(office.getByLabel('Reason for approval', { exact: true })).toHaveCount(0); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/target-intake-authority/?defer=1&restore=1');
    await officeView(office);
    await office.getByRole('button', { name: /^Application correction requests/ }).click();
    const staffQuestion = follow(office).getByRole('article').filter({ hasText: question });
    const reply = 'Fictional later intake approved. Check the fresh admission offer.';
    await staffQuestion.getByLabel('Reply visible to the applicant', { exact: true }).fill(reply);
    await staffQuestion.getByRole('button', { name: 'Review intake deferment', exact: true }).click();
    await intakeReview(office, 'defer', '29/FA');
    const deferred = await interrupted(office, '**/entry/commit/', 'Approve intake');
    await expect(staffQuestion.getByLabel('Reply visible to the applicant', { exact: true })).toHaveValue(reply);
    const afterDeferment = await facts(page);
    await page.getByRole('button', { name: /^Next steps for / }).press('Enter');
    const stale = page.getByRole('region', { name: 'Application next steps', exact: true });
    await expect(stale.getByRole('alert')).toContainText('The program or entry term has changed');
    await expect(stale.getByRole('button', { name: 'Check this application’s admission offer' })).toHaveCount(0);
    await stale.getByRole('button', { name: 'Refresh this application' }).press('Enter');
    await expect(page.getByRole('heading', { name: 'Your applications', exact: true })).toBeFocused();
    await page.getByRole('button', { name: /^Next steps for .*29\/FA/ }).press('Enter');
    await expect(stale).toContainText('Admission accepted');
    expect(await facts(page)).toEqual(afterDeferment);
    await staffQuestion.getByRole('button', { name: 'Reply and close follow-up', exact: true }).click();
    await expect(staffQuestion).toHaveCount(0);
    expect(await facts(page)).toEqual(afterDeferment);
    expect((await post(office, `/sis/applications/${application}/matriculate/commit/`, { review_token: oldMatriculation.review_token }, staff)).status()).toBe(422);
    expect((await post(office, `/sis/applications/${application}/matriculate/review/`, { reason: 'Fictional fresh letter required.' }, staff)).status()).toBe(422);
    await page.request.post('/fixture/target-calendar-change/');
    expect((await post(office, `/sis/applications/${application}/offer/review/`, { action: 'issue', title: 'Fictional blocked letter', message: 'Fictional calendar not reapproved.', reason: 'Fictional stale calendar check.' }, staff)).status()).toBe(422);
    await officeView(office); await recordAction(office, 'Entry term'); await intakeReview(office, 'reconfirm');
    await expect(office.locator('#drawer-body')).toContainText('2029-12-15'); await expect(office.locator('#drawer-body')).toContainText('2029-12-14');
    const reapproved = await interrupted(office, '**/entry/commit/', 'Approve intake');
    await letter(page, office, application);
    const registered = await matriculate(page, office, application, 'BSCS', '29/FA', '2029-2030',
        { program_id: ids.program, entry_term_id: ids.deferred_term });
    await json(office, `/sis/applications/${application}/entry/commit/`, deferred, staff);
    await json(office, `/sis/applications/${application}/entry/commit/`, reapproved, staff);
    await json(office, `/sis/applications/${application}/offer/commit/`, oldOffer, staff);
    await json(page, `/portal/api/applications/${application}/change-requests/request/`, originalQuestion);
    expect(await facts(page)).toEqual(registered);
    const history = await json(page, `/portal/api/applications/${application}/history/`); expect(history.original).toEqual(original);
    expect(history.current.entry_term.code).toBe('29/FA');
    expect((await json(page, '/portal/api/grade-context/')).students[0].entry_term_id).toBe(ids.deferred_term);
    expect((await post(office, `/sis/applications/${application}/entry/commit/`, deferred, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/applications/${application}/history/`, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
