const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const region = page => page.getByRole('region', { name: 'Admission offer', exact: true });
const button = (page, name) => region(page).getByRole('button', { name, exact: true });
const payload = req => JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
test.use({ timezoneId: 'UTC' });
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function officeView(office) {
    await office.goto('/admin/workspace/applications/'); await office.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await office.getByLabel('Search this workspace', { exact: true }).press('Enter'); await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
}
async function setup(page) {
    const errors = []; page.on('pageerror', e => errors.push(e.message)); const ids = await start(page, '?applicant=1&admission_return=1');
    await page.goto('/portal/apply/'); await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term); await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional original plans retained across admission offers.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click(); await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    const application = (await json(page, '/portal/api/applications/')).items[0].id;
    const office = await page.context().newPage(); office.on('pageerror', e => errors.push(e.message)); await office.setExtraHTTPHeaders(staff); await officeView(office);
    const base = `/sis/applications/${application}/decision/`, reviewed = await json(office, base + 'review/', { decision: 'accept', reason: 'Fictional independently authorized admissions decision.', documents: [] }, staff);
    await json(office, base + 'commit/', { review_token: reviewed.review_token }, staff); await officeView(office);
    return { ids, application, office, errors, base: `/sis/applications/${application}/offer/`, owner: `/portal/api/applications/${application}/offer/` };
}
async function openOwner(page) {
    await page.goto('/portal/student/applications/'); await page.getByRole('button', { name: /^Admission offer for / }).click();
    await expect(button(page, 'Refresh admission offer')).toBeVisible();
}
async function issueReview(office, title, action = 'Issue offer') {
    await office.getByRole('button', { name: 'Admission offer', exact: true }).click(); await button(office, action).click();
    await region(office).getByLabel('Letter title', { exact: true }).fill(title);
    await region(office).getByLabel('Offer letter', { exact: true }).fill('Fictional original private admission wording.');
    await region(office).getByLabel('Response deadline', { exact: true }).fill('2026-12-31');
    await region(office).getByLabel('Reason', { exact: true }).fill('Fictional retained independent office reason.');
    await button(office, 'Review').click(); await expect(button(office, 'Confirm')).toBeEnabled();
}
async function recover(page, base, lookup = false) {
    let original, receipt, attempts = 0, failRead = false;
    await page.route(`**${base}`, route => {
        if (failRead) { failRead = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted required current read.' } }); }
        return route.continue();
    });
    await page.route(`**${base}commit/`, async route => {
        const command = payload(route.request()); attempts++;
        if (attempts === 1) {
            original = command; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); return route.abort('failed');
        }
        expect(command).toEqual(original); if (attempts === 2) failRead = true; await route.continue();
    });
    await button(page, 'Confirm').click(); const retry = button(page, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(button(page, 'Revise')).toBeDisabled(); await expect(button(page, 'Refresh admission offer')).toBeDisabled();
    const old = page.url(); await page.locator('a[href]').first().dispatchEvent('click'); expect(page.url()).toBe(old);
    expect(await page.evaluate(() => { const event = new Event('beforeunload', { cancelable: true }); dispatchEvent(event); return event.defaultPrevented; })).toBe(true);
    await page.keyboard.press('Escape'); await expect(retry).toBeVisible();
    if (lookup) {
        const response = page.waitForResponse(r => r.url().endsWith(base + 'receipts/' + receipt.operation_id + '/'));
        await button(page, 'Check saved offer confirmation').press('Enter');
        const result = await response;
        expect(result.status()).toBe(200);
        expect(result.headers()['cache-control']).toContain('no-store');
        const saved = await result.json();
        expect(saved).toMatchObject({ offer_id: receipt.offer.id, status: receipt.offer.status, action: receipt.action });
        expect(saved).not.toHaveProperty('offer');
        expect(saved).not.toHaveProperty('reason');
    } else {
        await retry.press('Enter'); await expect(retry).toBeEnabled(); await retry.press('Enter');
    }
    await expect(retry).toHaveCount(0); expect(attempts).toBe(lookup ? 1 : 3); await page.unroute(`**${base}`); await page.unroute(`**${base}commit/`);
    return { command: original, receipt };
}
async function apiIssue(s, title) {
    const review = await json(s.office, s.base + 'review/', { action: 'issue', title, message: 'Fictional separately reviewed replacement letter.',
        respond_by: '', reason: 'Fictional separate authorized letter.' }, staff);
    const command = { review_token: review.review_token }, receipt = await json(s.office, s.base + 'commit/', command, staff); return { command, receipt };
}
async function matriculate(page, s) {
    const base = `/sis/applications/${s.application}/matriculate/`, review = await json(s.office, base + 'review/', { reason: 'Fictional separate matriculation after the current accepted offer.' }, staff);
    await json(s.office, base + 'commit/', { review_token: review.review_token }, staff, 201); await register(page);
    const result = await facts(page); expect(result).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 }); return result;
}
test('staff issue and owner acceptance recover original proofs through required reads before one matriculation and charged registration', async ({ page }) => {
    test.setTimeout(180000); const s = await setup(page); await issueReview(s.office, 'Fictional original reviewed offer');
    const issued = await recover(s.office, s.base); await expect(region(s.office)).toContainText('Offer pending');
    const afterIssue = await facts(page); expect(afterIssue.students).toBe(0);
    await page.goto('/portal/student/applications/');
    await page.getByRole('button', { name: /^Next steps for / }).click();
    await expect(page.getByRole('region', { name: 'Current application status', exact: true }))
        .toContainText('Open your current offer to check its response deadline and available actions.');
    const opens = [];
    await page.route(`**${s.owner}`, route => {
        opens.push(new URL(route.request().url()).pathname);
        if (opens.length === 1) return route.fulfill({ status: 503, json: { error: 'Fictional private read detail' } });
        return route.continue();
    });
    await page.getByRole('region', { name: 'Application next steps', exact: true })
        .getByRole('button', { name: 'Check this application’s admission offer', exact: true }).press('Enter');
    await expect(region(page).getByRole('alert')).toBeFocused();
    await expect(region(page)).not.toContainText('Fictional private read detail');
    await expect(button(page, 'Accept offer')).toHaveCount(0);
    await button(page, 'Retry admission offer read').press('Enter');
    await expect(region(page).getByRole('heading', { name: 'Admission offer', exact: true })).toBeFocused();
    await expect(region(page)).toContainText('Fictional original reviewed offer');
    expect(opens).toEqual([s.owner, s.owner]);
    await page.unroute(`**${s.owner}`);
    expect(await facts(page)).toEqual(afterIssue);
    const follow = target => target.getByRole('region', { name: 'Application correction requests', exact: true });
    const question = 'Fictional question about the offer conditions.';
    await page.getByRole('button', { name: 'Review admission offer questions', exact: true }).press('Enter');
    await expect(follow(page).getByLabel('What needs attention?', { exact: true })).toBeFocused();
    await expect(follow(page).getByLabel('What needs attention?', { exact: true })).toHaveValue('offer');
    await follow(page).getByLabel('Describe the correction you would like', { exact: true }).fill(question);
    await follow(page).getByRole('button', { name: 'Check my admission offer', exact: true }).click();
    await expect(follow(page).getByLabel('Describe the correction you would like', { exact: true })).toHaveValue(question);
    await follow(page).getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(follow(page).getByRole('article')).toContainText(question);
    await page.getByRole('button', { name: 'Review admission offer questions', exact: true }).press('Enter');
    await expect(follow(page).getByRole('article').getByRole('heading')).toBeFocused();
    await expect(follow(page).getByRole('article')).toHaveCount(1);
    expect(await facts(page)).toEqual(afterIssue);
    await s.office.getByRole('button', { name: /^Application correction requests/ }).click();
    const staffQuestion = follow(s.office).getByRole('article').filter({ hasText: question });
    const reply = 'Fictional explanation of the current offer conditions.';
    await staffQuestion.getByLabel('Reply visible to the applicant', { exact: true }).fill(reply);
    await staffQuestion.getByRole('button', { name: 'Review admission offer', exact: true }).click();
    await expect(region(s.office)).toContainText('Fictional original reviewed offer');
    await expect(staffQuestion.getByLabel('Reply visible to the applicant', { exact: true })).toHaveValue(reply);
    await staffQuestion.getByRole('button', { name: 'Reply and close follow-up', exact: true }).click();
    await expect(staffQuestion).toHaveCount(0);
    await follow(page).getByRole('button', { name: 'Closed requests', exact: true }).click();
    await expect(follow(page)).toContainText(reply);
    expect((await json(page, s.owner)).offer).toMatchObject({ id: issued.receipt.offer.id, status: 'pending' });
    expect(await facts(page)).toEqual(afterIssue);
    await button(page, 'Accept offer').click(); await button(page, 'Review').click(); const accepted = await recover(page, s.owner, true);
    await expect(region(page)).toContainText('Offer accepted');
    await expect(region(page)).toContainText(
        'Your acceptance is recorded. Contact admissions for the next steps toward creating your student record.',
    );
    await expect(page.getByRole('region', { name: 'Current application status', exact: true }))
        .toContainText('Your offer response is recorded. The admissions office must complete matriculation before registration.');
    expect((await facts(page)).students).toBe(0);
    expect((await json(page, s.owner)).offer.id).toBe(issued.receipt.offer.id);
    const registered = await matriculate(page, s);
    expect(await json(s.office, s.base + 'commit/', issued.command, staff)).toEqual(issued.receipt);
    expect(await json(page, s.owner + 'commit/', accepted.command)).toEqual(accepted.receipt); expect(await facts(page)).toEqual(registered);
    const answers = await json(page, `/portal/api/applications/${s.application}/answers/?original=1`);
    expect(answers.answers.statement).toBe('Fictional original plans retained across admission offers.');
    expect((await post(page, s.owner + 'commit/', accepted.command, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(s.owner, { headers: { 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(registered); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});
test('decline, competing replacement and cancellation retain draft and later history under original offer receipts', async ({ page }) => {
    test.setTimeout(240000); const s = await setup(page), initial = await apiIssue(s, 'Fictional earlier admission offer');
    await openOwner(page); await button(page, 'Decline offer').click(); await button(page, 'Review').click(); const declined = await recover(page, s.owner, true);
    await expect(region(page)).toContainText('Offer declined');
    await expect(region(page)).toContainText(
        'Your decline is recorded. Contact admissions if you want to discuss your options.',
    );
    await page.getByRole('button', { name: /^Next steps for / }).click();
    await expect(page.getByRole('region', { name: 'Current application status', exact: true }))
        .toContainText('You declined the current offer. Contact admissions to discuss your options.');
    expect((await facts(page)).students).toBe(0);
    const follow = target => target.getByRole('region', { name: 'Application correction requests', exact: true });
    const question = 'Fictional question about whether a replacement offer is available.';
    await page.getByRole('button', { name: 'Review admission offer questions', exact: true }).press('Enter');
    await expect(follow(page).getByLabel('What needs attention?', { exact: true })).toBeFocused();
    await expect(follow(page).getByLabel('What needs attention?', { exact: true })).toHaveValue('offer');
    await follow(page).getByLabel('Describe the correction you would like', { exact: true }).fill(question);
    await follow(page).getByRole('button', { name: 'Send request', exact: true }).click();
    await expect(follow(page).getByRole('article')).toContainText(question);
    await officeView(s.office);
    await s.office.getByRole('button', { name: /^Application correction requests/ }).click();
    const request = follow(s.office).getByRole('article').filter({ hasText: question });
    const reply = request.getByLabel('Reply visible to the applicant', { exact: true });
    await reply.fill('Fictional separate reply about the replacement offer.');
    await issueReview(s.office, 'Fictional retained replacement title', 'Replace offer');
    const competing = await apiIssue(s, 'Fictional genuinely competing letter');
    const refused = s.office.waitForResponse(r => r.url().endsWith('/offer/commit/') && r.request().method() === 'POST');
    await button(s.office, 'Confirm').click(); expect((await refused).status()).toBe(409); await expect(button(s.office, 'Confirm')).toBeDisabled();
    await s.office.route(`**${s.base}`, route => route.fulfill({ status: 503, json: { error: 'Fictional unavailable refresh.' } }), { times: 1 });
    await button(s.office, 'Revise').click(); await expect(region(s.office)).toContainText('Your draft is retained');
    await expect(region(s.office).getByLabel('Offer letter', { exact: true })).toHaveValue('Fictional original private admission wording.');
    await button(s.office, 'Revise').click(); await expect(region(s.office)).toContainText('Fictional genuinely competing letter');
    await expect(region(s.office).getByLabel('Letter title', { exact: true })).toHaveValue('Fictional retained replacement title');
    await expect(region(s.office).getByLabel('Response deadline', { exact: true })).toHaveValue('2026-12-31');
    await expect(region(s.office).getByLabel('Reason', { exact: true })).toHaveValue('Fictional retained independent office reason.');
    await button(s.office, 'Review').click(); const replaced = await recover(s.office, s.base, true);
    await expect(reply).toHaveValue('Fictional separate reply about the replacement offer.');
    await request.getByRole('button', { name: 'Reply and close follow-up', exact: true }).click();
    await expect(request).toHaveCount(0);
    expect(replaced.receipt.offer.id).not.toBe(competing.receipt.offer.id); await button(s.office, 'Cancel offer').click();
    await region(s.office).getByLabel('Reason', { exact: true }).fill('Fictional unauthorized cancellation must be refused.'); await button(s.office, 'Review').click();
    const before = await facts(page); await page.request.post('/fixture/admission-return-authority/?offers=1'); await button(s.office, 'Confirm').click();
    await expect(region(s.office)).toContainText('Private workflow details have been cleared'); await expect(region(s.office).getByRole('textbox')).toHaveCount(0); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/admission-return-authority/?offers=1&restore=1'); await officeView(s.office);
    await s.office.getByRole('button', { name: 'Admission offer', exact: true }).click(); await button(s.office, 'Cancel offer').click();
    await region(s.office).getByLabel('Reason', { exact: true }).fill('Fictional independently authorized cancellation.'); await button(s.office, 'Review').click();
    const cancelled = await recover(s.office, s.base, true); await openOwner(page); await expect(region(page)).toContainText('Offer cancelled');
    await expect(region(page)).toContainText('Contact admissions to ask about a replacement offer.');
    await region(page).getByText('Find a saved offer confirmation', { exact: true }).click();
    await region(page).getByLabel('Offer confirmation reference').fill(declined.receipt.operation_id.toLowerCase());
    await button(page, 'Check saved offer confirmation').press('Enter');
    const original = region(page).locator('details [role=status]');
    await expect(original).toBeFocused();
    await expect(original).toContainText('Offer declined');
    await expect(original).toContainText(initial.receipt.offer.id);
    const currentOffer = original.getByRole('heading', { name: 'Current application offer', exact: true })
        .locator('xpath=following-sibling::p[1]');
    await expect(currentOffer).toContainText('cancelled');
    await expect(currentOffer).toContainText(cancelled.receipt.offer.id);
    await expect(region(page)).not.toContainText('Fictional earlier admission offer');
    await expect(region(page)).toContainText('Offer cancelled');
    await expect(button(page, 'Accept offer')).toHaveCount(0); expect((await post(s.office, `/sis/applications/${s.application}/matriculate/review/`, { reason: 'Fictional cancelled-offer refusal.' }, staff)).status()).toBe(422);
    await page.getByRole('button', { name: /^Next steps for / }).click();
    const status = page.getByRole('region', { name: 'Current application status', exact: true });
    await expect(status).toContainText('Admissions cancelled the current offer. Contact the office about a replacement.');
    await expect(status.getByRole('link', { name: 'Check registration options', exact: true })).toHaveCount(0);
    await apiIssue(s, 'Fictional final current offer'); const response = await json(page, s.owner + 'review/', { action: 'accept' });
    await json(page, s.owner + 'commit/', { review_token: response.review_token }); const registered = await matriculate(page, s);
    for (const saved of [initial, competing, replaced, cancelled]) expect(await json(s.office, s.base + 'commit/', saved.command, staff)).toEqual(saved.receipt);
    expect(await json(page, s.owner + 'commit/', declined.command)).toEqual(declined.receipt); expect(await facts(page)).toEqual(registered);
    expect((await json(page, s.owner)).offer.status).toBe('accepted'); expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(s.errors).toEqual([]);
});

test('next steps explains an elapsed response deadline while preserving the offer and recognizing a replacement', async ({ page }) => {
    const s = await setup(page);
    const issued = await json(s.office, s.base + 'review/', {
        action: 'issue', title: 'Fictional offer with a deadline', message: 'Fictional original letter.',
        respond_by: '2026-08-12', reason: 'Fictional authorization for the dated offer.',
    }, staff);
    const original = await json(s.office, s.base + 'commit/', { review_token: issued.review_token }, staff);
    await openOwner(page);
    await expect(button(page, 'Accept offer')).toBeVisible();
    await page.getByRole('button', { name: /^Next steps for / }).click();
    const status = page.getByRole('region', { name: 'Current application status', exact: true });
    await expect(status).toContainText('Open your current offer to check its response deadline and available actions.');
    await expect(status.locator('time')).toHaveAttribute('datetime', original.offer.respond_by);
    // The deadline was chosen as a date, so it reads as the end of that day in the institution's zone, named.
    await expect(status).toContainText(/Offer response deadline · end of Aug 12, 2026 \(11:59\sPM (Coordinated Universal Time|GMT[+-]\d{2}:\d{2})\)/);
    const before = await facts(page);
    expect((await page.request.post('/fixture/advance/?phase=withdrawal')).ok()).toBe(true);
    await page.getByRole('button', { name: 'Reload next steps', exact: true }).click();
    await expect(status).toContainText('The response deadline has passed. Contact admissions to discuss your options.');
    await expect(status.locator('time')).toHaveAttribute('datetime', original.offer.respond_by);
    const questions = page.getByRole('button', { name: 'Review admission offer questions', exact: true });
    await questions.press('Enter');
    const area = page.getByLabel('What needs attention?', { exact: true });
    await expect(area).toHaveValue('offer');
    await area.selectOption('entry_term');
    const draft = page.getByLabel('Describe the correction you would like', { exact: true });
    await draft.fill('Fictional unsent entry term question');
    await questions.press('Enter');
    await expect(area).toBeFocused();
    await expect(area).toHaveValue('entry_term');
    await expect(draft).toHaveValue('Fictional unsent entry term question');
    await draft.fill('');
    const shortcut = page.getByRole('button', { name: 'Check this application’s admission offer', exact: true });
    await shortcut.press('Enter');
    await expect(region(page).getByRole('heading', { name: 'Admission offer', exact: true })).toBeFocused();
    await expect(button(page, 'Accept offer')).toHaveCount(0);
    expect(await json(page, s.owner)).toMatchObject({ offer: original.offer, response_open: false });
    expect(await facts(page)).toEqual(before);
    const replacement = await apiIssue(s, 'Fictional replacement after the deadline');
    await page.getByRole('button', { name: 'Reload next steps', exact: true }).click();
    await expect(status).toContainText('Open your current offer to check its response deadline and available actions.');
    await expect(status.locator('time')).toHaveCount(0);
    await shortcut.press('Enter');
    await expect(region(page)).toContainText('Fictional replacement after the deadline');
    await expect(region(page)).not.toContainText('Fictional original letter.');
    await expect(button(page, 'Accept offer')).toBeVisible();
    expect(await json(page, s.owner)).toMatchObject({ offer: replacement.receipt.offer, response_open: true });
    expect(await json(s.office, s.base + 'commit/', { review_token: issued.review_token }, staff)).toEqual(original);
});
