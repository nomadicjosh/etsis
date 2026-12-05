const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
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
    await office.getByRole('button', { name: 'Return to review', exact: true }).click();
    await office.getByRole('textbox', { name: 'Reason for this change', exact: true }).fill('Fictional separate return for a fresh admissions decision.');
    await office.getByRole('button', { name: 'Review change', exact: true }).click();
    const returned = await confirm(office, office.locator('#drawer-body'), '**/review-state/commit/', 'Confirm return to review', 'Revise change');
    await expect(office.getByRole('button', { name: 'Accept application', exact: true })).toBeVisible();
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
