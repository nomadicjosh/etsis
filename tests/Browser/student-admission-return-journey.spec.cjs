const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const offer = page => page.getByRole('region', { name: 'Admission offer', exact: true });
const withdrawal = page => page.getByRole('region', { name: 'Application withdrawal', exact: true });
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
}
async function setup(page) {
    const ids = await start(page, '?applicant=1&admission_return=1');
    await page.goto('/portal/apply/');
    await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional retained plans before withdrawal and return.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click();
    await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
    const application = (await json(page, '/portal/api/applications/')).items[0].id;
    const office = await page.context().newPage(); await officeView(office);
    const baseline = await facts(page); expect(baseline).toMatchObject({ persons: 2, students: 0, credits: 0, balance_minor: null });
    return { ids, application, office, baseline };
}
async function accept(office, application) {
    const base = `/sis/applications/${application}/decision/`;
    const review = await json(office, base + 'review/', { decision: 'accept', reason: 'Fictional fresh admissions approval.', documents: [] }, staff);
    await json(office, base + 'commit/', { review_token: review.review_token }, staff);
    await officeView(office);
}
async function lose(page, pattern) {
    const state = { attempts: 0, command: null };
    await page.route(pattern, async route => {
        if (route.request().method() !== 'POST') return route.continue();
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++state.attempts === 1) {
            state.command = command; const response = await route.fetch();
            expect(response.status()).toBeGreaterThanOrEqual(200); expect(response.status()).toBeLessThan(300);
            return route.abort('failed');
        }
        expect(command).toEqual(state.command); await route.continue();
    });
    state.finish = async () => { expect(state.attempts).toBe(2); await page.unroute(pattern); };
    return state;
}
async function confirm(page, scope, pattern = null, name = 'Confirm', revise = 'Revise') {
    const lost = pattern ? await lose(page, pattern) : null;
    await scope.getByRole('button', { name, exact: true }).click();
    if (lost) {
        const retry = scope.getByRole('button', { name: 'Retry original request', exact: true });
        await expect(retry).toBeEnabled(); await expect(scope.getByRole('button', { name: revise, exact: true })).toBeDisabled();
        await retry.click(); await expect(retry).toHaveCount(0); await lost.finish();
    }
    return lost;
}
async function issueReview(office, title) {
    await office.getByRole('button', { name: 'Admission offer', exact: true }).click();
    await offer(office).getByRole('button', { name: /^(Issue|Replace) offer$/ }).click();
    await offer(office).getByLabel('Letter title', { exact: true }).fill(title);
    await offer(office).getByLabel('Offer letter', { exact: true }).fill('Fictional retained admission letter.');
    await offer(office).getByLabel('Reason', { exact: true }).fill('Fictional independently reviewed offer.');
    await offer(office).getByRole('button', { name: 'Review', exact: true }).click();
    await expect(offer(office).getByRole('button', { name: 'Confirm', exact: true })).toBeEnabled();
}
async function issue(office, title, interrupted = false) {
    await issueReview(office, title);
    const result = await confirm(office, offer(office), interrupted ? '**/offer/commit/' : null);
    await expect(offer(office).getByRole('button', { name: 'Replace offer', exact: true })).toBeVisible();
    return result;
}
async function respond(page, interrupted = false) {
    await page.reload(); await page.getByRole('button', { name: /^Admission offer for / }).click();
    await offer(page).getByRole('button', { name: 'Accept offer', exact: true }).click();
    await offer(page).getByRole('button', { name: 'Review', exact: true }).click();
    const result = await confirm(page, offer(page), interrupted ? '**/offer/commit/' : null);
    await expect(offer(page)).toContainText('Offer accepted'); return result;
}
async function request(page) {
    await page.reload(); await page.getByRole('button', { name: /^Withdrawal for / }).click();
    await withdrawal(page).getByRole('button', { name: 'Request withdrawal', exact: true }).click();
    await withdrawal(page).getByLabel('Reason for withdrawal', { exact: true }).fill('Fictional change of plans for this application only.');
    await withdrawal(page).getByRole('button', { name: 'Review', exact: true }).click();
    const result = await confirm(page, withdrawal(page), '**/withdrawal/commit/');
    await expect(withdrawal(page)).toContainText('Awaiting staff review'); return result;
}
async function approveReview(office) {
    await office.getByRole('button', { name: 'Withdrawal', exact: true }).click();
    await withdrawal(office).getByRole('button', { name: 'Approve withdrawal', exact: true }).click();
    await withdrawal(office).getByLabel('Response to applicant', { exact: true }).fill('Fictional applicant instruction reviewed separately.');
    await withdrawal(office).getByRole('button', { name: 'Review', exact: true }).click();
}
async function matriculate(page, office, application) {
    const base = `/sis/applications/${application}/matriculate/`;
    const review = await json(office, base + 'review/', { reason: 'Fictional fresh matriculation after resolved follow-up.' }, staff);
    await json(office, base + 'commit/', { review_token: review.review_token }, staff, 201);
    await register(page); const current = await facts(page);
    expect(current).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 }); return current;
}

test('approved applicant withdrawal returns through a fresh admission and offer to the same person and one charged registration', async ({ page }) => {
    test.setTimeout(150000);
    const { application, office } = await setup(page);
    await accept(office, application); await issue(office, 'Fictional earlier offer'); await respond(page);
    const oldOffer = await json(page, `/portal/api/applications/${application}/offer/`);
    const before = await facts(page);
    const requested = await request(page); expect(await facts(page)).toEqual(before);
    expect((await post(office, `/sis/applications/${application}/matriculate/review/`, { reason: 'Fictional pending-request refusal.' }, staff)).status()).toBe(422);
    await officeView(office); await approveReview(office);
    const approved = await confirm(office, withdrawal(office), '**/withdrawal/commit/');
    await expect(office.getByRole('button', { name: 'Return to review', exact: true })).toBeVisible();
    const withdrawn = await facts(page); expect(withdrawn).toMatchObject({ persons: 2, students: 0, credits: 0, balance_minor: null });
    await page.reload();
    await page.getByRole('button', { name: /^Next steps for / }).press('Enter');
    const shortcut = page.getByRole('button', { name: 'Review withdrawal questions', exact: true });
    await shortcut.press('Enter');
    const follow = page.getByRole('region', { name: 'Application correction requests', exact: true });
    await expect(follow.getByLabel('What needs attention?')).toBeFocused();
    await expect(follow.getByLabel('What needs attention?')).toHaveValue('withdrawal');
    await expect(follow).toContainText('does not reopen your application');
    const question = 'Fictional question about reapplying after withdrawal.';
    await follow.getByLabel('Describe the correction you would like').fill(question);
    await follow.getByRole('button', { name: 'Send request' }).press('Enter');
    await expect(follow.getByRole('article')).toContainText(question);
    const changes = `/sis/applications/${application}/change-requests/`;
    const pending = await json(office, changes + '?finished=0', undefined, staff);
    expect(pending.items[0]).toMatchObject({ area: 'withdrawal', message: question });
    const answer = 'Fictional guidance about the next application period.';
    await office.getByRole('button', { name: /^Application correction requests/ }).click();
    const card = office.getByRole('region', { name: 'Application correction requests', exact: true }).getByRole('article');
    const draft = card.getByLabel('Reply visible to the applicant');
    await draft.fill(answer);
    await card.getByRole('button', { name: 'Review application history', exact: true }).press('Enter');
    await expect(office.locator('[data-admission-history]')).toContainText('Fictional');
    await office.getByRole('button', { name: 'Back to application', exact: true }).press('Enter');
    await expect(draft).toBeFocused();
    await expect(draft).toHaveValue(answer);
    await card.getByRole('button', { name: 'Reply and close follow-up' }).click();
    await expect(card).toHaveCount(0);
    await follow.getByRole('button', { name: 'Admissions replies', exact: true }).press('Enter');
    await expect(follow.getByRole('article')).toContainText(answer);
    expect(await facts(page)).toEqual(withdrawn);
    await office.getByRole('button', { name: 'Return to review', exact: true }).click();
    await office.getByRole('textbox', { name: 'Reason for this change', exact: true }).fill('Fictional separate return for a fresh admissions decision.');
    await office.getByRole('button', { name: 'Review change', exact: true }).click();
    const returned = await confirm(office, office.locator('#drawer-body'), '**/review-state/commit/', 'Confirm return to review', 'Revise change');
    await expect(office.getByRole('button', { name: 'Accept application', exact: true })).toBeVisible();
    await page.reload();
    await page.getByRole('button', { name: /^Next steps for / }).press('Enter');
    await expect(page.getByRole('button', { name: 'Review admissions replies', exact: true })).toBeVisible();
    await expect(shortcut).toHaveCount(0);
    expect((await post(office, `/sis/applications/${application}/matriculate/review/`, { reason: 'Fictional returned status is not acceptance.' }, staff)).status()).toBe(422);
    await accept(office, application);
    expect((await post(office, `/sis/applications/${application}/matriculate/review/`, { reason: 'Fictional fresh offer still required.' }, staff)).status()).toBe(422);
    const issued = await issue(office, 'Fictional fresh offer after return', true);
    await page.reload(); await page.getByRole('button', { name: /^Admission offer for / }).click();
    await offer(page).getByRole('button', { name: 'Accept offer', exact: true }).click();
    await offer(page).getByRole('button', { name: 'Review', exact: true }).click();
    await page.setViewportSize({ width: 320, height: 1000 });
    expect((await new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const accepted = await confirm(page, offer(page), '**/offer/commit/');
    await expect(offer(page)).toContainText('Offer accepted');
    const latest = await json(page, `/portal/api/applications/${application}/offer/`);
    expect(latest.offer.id).not.toBe(oldOffer.offer.id); expect(latest.offer.title).toBe('Fictional fresh offer after return');
    const registered = await matriculate(page, office, application);
    await json(page, `/portal/api/applications/${application}/withdrawal/commit/`, requested.command);
    await json(office, `/sis/applications/${application}/withdrawal/commit/`, approved.command, staff);
    await json(office, `/sis/applications/${application}/review-state/commit/`, returned.command, staff);
    await json(office, `/sis/applications/${application}/offer/commit/`, issued.command, staff);
    await json(page, `/portal/api/applications/${application}/offer/commit/`, accepted.command);
    expect(await facts(page)).toEqual(registered);
    const original = await json(page, `/portal/api/applications/${application}/answers/?original=1`);
    expect(original.answers.statement).toBe('Fictional retained plans before withdrawal and return.');
    expect((await post(page, `/portal/api/applications/${application}/withdrawal/commit/`, requested.command, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/applications/${application}/withdrawal/`, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('cancellation and independent authority checks refuse stale approvals and matriculation without undoing later registration', async ({ page }) => {
    test.setTimeout(150000);
    const { application, office } = await setup(page); await accept(office, application);
    await issueReview(office, 'Fictional unaccepted private letter'); const before = await facts(page);
    await page.request.post('/fixture/admission-return-authority/?offers=1');
    await offer(office).getByRole('button', { name: 'Confirm', exact: true }).click();
    await expect(offer(office)).not.toContainText('Fictional unaccepted private letter');
    await expect(offer(office).getByRole('textbox')).toHaveCount(0); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/admission-return-authority/?offers=1&restore=1');
    await officeView(office); await issue(office, 'Fictional authorized offer'); await respond(page);
    const oldMatriculation = await json(office, `/sis/applications/${application}/matriculate/review/`, { reason: 'Fictional earlier matriculation review.' }, staff);
    const accepted = await facts(page); const requested = await request(page); expect(await facts(page)).toEqual(accepted);
    await officeView(office); await approveReview(office);
    await page.request.post('/fixture/admission-return-authority/');
    await withdrawal(office).getByRole('button', { name: 'Confirm', exact: true }).click();
    await expect(withdrawal(office).getByRole('textbox')).toHaveCount(0);
    await expect(withdrawal(office)).not.toContainText('Fictional change of plans'); expect(await facts(page)).toEqual(accepted);
    await page.request.post('/fixture/admission-return-authority/?restore=1');
    await officeView(office); await approveReview(office);
    await withdrawal(page).getByRole('button', { name: 'Cancel request', exact: true }).click();
    await withdrawal(page).getByRole('button', { name: 'Review', exact: true }).click();
    const cancelled = await confirm(page, withdrawal(page), '**/withdrawal/commit/');
    await expect(withdrawal(page)).toContainText('Request cancelled'); expect(await facts(page)).toEqual(accepted);
    const conflict = office.waitForResponse(r => r.url().endsWith('/withdrawal/commit/') && r.request().method() === 'POST');
    await withdrawal(office).getByRole('button', { name: 'Confirm', exact: true }).click();
    expect((await conflict).status()).toBe(409);
    await expect(withdrawal(office).getByRole('button', { name: 'Confirm', exact: true })).toBeDisabled();
    await withdrawal(office).getByRole('button', { name: 'Revise', exact: true }).click();
    await expect(withdrawal(office)).toContainText('The selected request or action is no longer available');
    await expect(withdrawal(office).getByRole('button', { name: 'Confirm', exact: true })).toHaveCount(0);
    await expect(withdrawal(office).getByRole('textbox')).toHaveCount(0);
    expect((await post(office, `/sis/applications/${application}/matriculate/commit/`, { review_token: oldMatriculation.review_token }, staff)).status()).toBe(409);
    expect(await facts(page)).toEqual(accepted);
    const registered = await matriculate(page, office, application);
    await json(page, `/portal/api/applications/${application}/withdrawal/commit/`, requested.command);
    await json(page, `/portal/api/applications/${application}/withdrawal/commit/`, cancelled.command);
    expect(await facts(page)).toEqual(registered);
});

async function recordedTimeline(page) {
    const s = await setup(page), base = `/sis/applications/${s.application}/`;
    for (let n = 0; n < 5; n++) for (const withdraw of [true, false]) {
        const preview = await json(s.office, base + 'review-state/review/', { withdraw,
            reason: `Fictional deliberate ${withdraw ? 'withdrawal' : 'fresh review'} ${n + 1}; retained privately.` }, staff);
        await json(s.office, base + 'review-state/commit/', { review_token: preview.review_token }, staff);
    }
    const preview = await json(s.office, base + 'decision/review/', { decision: 'accept',
        reason: 'Fictional separate admission after reviewed returns.', documents: [] }, staff);
    const command = { review_token: preview.review_token }, receipt = await json(s.office, base + 'decision/commit/', command, staff);
    await officeView(s.office); await expect(s.office.getByLabel('Answer version', { exact: true })).toBeEnabled();
    return { ...s, base, command, receipt };
}

test('real frozen application pages recover exactly and preserve later offer matriculation and billed registration', async ({ page }) => {
    test.setTimeout(180000); const errors = []; page.on('pageerror', e => errors.push(e.message));
    const s = await recordedTimeline(page), office = s.office; office.on('pageerror', e => errors.push(e.message));
    const history = s.base + 'decision/history/', reads = []; let lose = true;
    await office.route('**' + history + '**', async route => {
        const request = route.request(), data = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : null;
        reads.push({ path: new URL(request.url()).pathname, data }); const response = await route.fetch(); expect(response.status()).toBe(200);
        expect(JSON.stringify(await response.json())).not.toContain('retained privately');
        if (lose && data?.cursor) { lose = false; return route.abort('failed'); }
        return route.fulfill({ response });
    });
    const before = await facts(page); await recordAction(office, 'Application history');
    await expect(office.locator('#drawer-body')).toContainText('History page 1 · Entries through 12');
    await office.getByRole('button', { name: 'Next application history page', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Retry application history page', exact: true })).toBeVisible();
    await expect(office.locator('#drawer-body')).toContainText('History page 1');
    await office.getByRole('button', { name: 'Retry application history page', exact: true }).press('Enter');
    await expect(office.locator('#drawer-body')).toContainText('History page 2 · Entries through 12');
    expect(reads.at(-1)).toEqual(reads.at(-2)); const frozen = reads.at(-1); expect(await facts(page)).toEqual(before);
    await office.getByRole('button', { name: 'Back to application', exact: true }).click();
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
    await issue(office, 'Fictional later current offer'); await respond(page);
    const registered = await matriculate(page, office, s.application);
    expect(await json(office, s.base + 'decision/commit/', s.command, staff)).toEqual(s.receipt);
    const oldPage = await json(office, history + 'page/', frozen.data, staff);
    expect(oldPage).toMatchObject({ through_version: 12, current_status: 'matriculated' }); expect(oldPage.items).toHaveLength(2);
    await officeView(office); await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
    await recordAction(office, 'Application history'); await expect(office.locator('#drawer-body')).toContainText('Entries through 14');
    await office.getByRole('button', { name: 'Next application history page', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Fictional later current offer');
    await office.getByRole('button', { name: 'Back to application', exact: true }).click();
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
    await recordAction(office, 'Matriculation history'); await expect(office.locator('#drawer-body')).toContainText('Initial matriculation');
    expect((await post(office, history + 'page/', frozen.data, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(history, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(registered); expect(errors).toEqual([]);
});

test('real history duty loss clears a new read and retires an earlier accepted page without changing the student journey', async ({ page }) => {
    test.setTimeout(180000); const s = await recordedTimeline(page), office = s.office, history = s.base + 'decision/history/';
    const errors = []; office.on('pageerror', e => errors.push(e.message));
    await issue(office, 'Fictional approved offer before private history loss'); await respond(page);
    const registered = await matriculate(page, office, s.application); await officeView(office);
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled(); await recordAction(office,'Application history');
    await expect(office.getByRole('button', { name: 'Refresh accepted history page', exact: true })).toBeVisible();
    let arrive, release; const held = new Promise(resolve => { arrive = resolve; }), gate = new Promise(resolve => { release = resolve; }); let hold = true;
    await office.route('**' + history, async route => {
        if (!hold) return route.continue(); hold = false; const response = await route.fetch(); expect(response.status()).toBe(200);
        arrive(); await gate; return route.fulfill({ response });
    });
    await office.getByRole('button', { name: 'Refresh accepted history page', exact: true }).click(); await held;
    await page.request.post('/fixture/admission-return-authority/?matriculation=1');
    await office.getByRole('button', { name: 'Back to application', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    const refused = await office.request.get(history, { headers: { Accept: 'application/json', ...staff } }); expect(refused.status()).toBe(403);
    const complete = office.waitForResponse(r => new URL(r.url()).pathname === history && r.status() === 200); release(); await complete;
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional approved offer');
    await expect(office.locator('[data-admission-history]')).toHaveCount(0);
    const owner = await json(page, `/portal/api/applications/${s.application}/history/`); expect(owner.current.status).toBe('matriculated');
    expect(await facts(page)).toEqual(registered); expect(errors).toEqual([]);
});

test('a verified matriculation question survives a lost send and reply without changing registration', async ({ page }) => {
    test.setTimeout(150000);
    const { application, office } = await setup(page);
    await accept(office, application);
    await issue(office, 'Fictional approved offer for a registration handoff');
    await respond(page);
    const registered = await matriculate(page, office, application);
    await page.goto('/portal/apply/');
    await page.getByRole('button', { name: /^Next steps for / }).press('Enter');
    await page.getByRole('button', { name: 'Review matriculation questions', exact: true }).press('Enter');
    const panel = target => target.getByRole('region', { name: 'Application correction requests', exact: true });
    const owner = panel(page);
    await expect(owner.getByLabel('What needs attention?')).toHaveValue('matriculation');
    await expect(owner).toContainText('does not change your student record');
    const question = 'Fictional question about my first registration after starting.';
    const reply = 'Fictional guidance about your entry term.';
    const retry = target => panel(target).getByRole('button', { name: 'Retry captured action', exact: true });
    const sent = await lose(page, '**/change-requests/request/');
    await owner.getByLabel('Describe the correction you would like').fill(question);
    await owner.getByRole('button', { name: 'Send request' }).press('Enter');
    await expect(retry(page)).toBeVisible();
    await expect(retry(page)).toBeEnabled();
    await retry(page).press('Enter');
    await expect(owner.getByRole('article')).toContainText(question);
    await sent.finish();
    const answersUrl = `**/sis/applications/${application}/answers/`;
    let releaseAnswers, startAnswers;
    const waitForAnswers = new Promise(resolve => { startAnswers = resolve; });
    const answerHold = new Promise(resolve => { releaseAnswers = resolve; });
    await office.route(answersUrl, async route => {
        startAnswers();
        await answerHold;
        await route.continue();
    }, { times: 1 });
    await officeView(office);
    const card = panel(office).getByRole('article');
    try {
        await waitForAnswers;
        await office.getByRole('button', { name: /^Application correction requests/ }).click();
        await expect(card).toContainText('Starting as a student');
    } finally {
        releaseAnswers();
    }
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
    await expect(card).toContainText(question);
    const closed = await lose(office, '**/change-requests/close/');
    const draft = card.getByLabel('Reply visible to the applicant', { exact: true });
    await draft.fill(reply);
    await card.getByRole('button', { name: 'Review matriculation history', exact: true }).press('Enter');
    await expect(office.locator('#drawer-body')).toContainText('Initial matriculation');
    await office.getByRole('button', { name: 'Back to application', exact: true }).press('Enter');
    await expect(draft).toBeFocused();
    await expect(draft).toHaveValue(reply);
    await card.getByRole('button', { name: 'Reply and close follow-up' }).click();
    await expect(retry(office)).toBeVisible();
    await expect(retry(office)).toBeEnabled();
    await retry(office).press('Enter');
    await expect(retry(office)).toHaveCount(0);
    await closed.finish();
    await owner.getByRole('button', { name: 'Admissions replies', exact: true }).click();
    await expect(owner.getByRole('article')).toHaveCount(1);
    await expect(owner.getByRole('article')).toContainText(reply);
    const base = '/portal/api/applications/' + application + '/';
    expect(JSON.stringify(await json(page, base + 'next-steps/'))).not.toContain(reply);
    expect((await page.request.get(base + 'change-requests/?finished=1', {
        headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' },
    })).status()).toBe(403);
    expect(await facts(page)).toEqual(registered);
});
