const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };

async function recoverCredentialByReading(page, base, reference, action) {
    const drawer = page.locator('#drawer-body');
    let submissions = 0;
    await page.route(`**${base}confirm/`, async route => {
        submissions++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    });
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    await page.getByRole('button', { name: 'Check saved credential decision', exact: true }).click();
    await expect(drawer.getByRole('heading', { name: 'Original credential decision', exact: true })).toBeFocused();
    await expect(drawer).toContainText(reference);
    expect(submissions).toBe(1);
    await page.unroute(`**${base}confirm/`);
    const response = await page.request.get(`${base}credential-receipts/${reference}/`, { headers: staff });
    expect(response.status()).toBe(200);
    expect((await response.json()).action).toBe(action);
    await drawer.getByRole('button', { name: 'Back to current graduation record', exact: true }).press('Enter');
}
const credentialReference = async page =>
    (await page.getByText(/^Credential decision reference: /).textContent()).split(' ').at(-1);

async function recordProgress(page, ids) {
    const path = `/sis/students/${ids.student}/programs/${ids.pursuit}/degree-requirements/records/`;
    const review = await post(page, path + 'review/', { reason: 'Fictional final degree progress evidence.' }, staff);
    expect(review.status()).toBe(200);
    const progress = await review.json();
    expect((await post(page, path + 'confirm/', progress, staff)).status()).toBe(200);
    return progress.operation_id;
}

test('registrar graduation survives a lost response and owners retain original evidence after correction and revocation', async ({ page }) => {
    test.setTimeout(90000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.status() >= 500) errors.push(`${response.status()} ${new URL(response.url()).pathname}`);
    });
    const ids = await start(page, '?graduation=1');
    await page.clock.setFixedTime(new Date('2027-12-20T10:00:00-08:00'));
    const base = `/sis/students/${ids.student}/programs/${ids.pursuit}/graduation/`;
    const scopedHistory = `/portal/student/${ids.student}/programs/${ids.pursuit}/graduation/`;
    const before = await facts(page);
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/');
    const progressReference = await recordProgress(page, ids);
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(page, 'Graduation & credentials');
    await page.getByRole('button', { name: 'Review eligibility', exact: true }).click();
    await page.getByLabel('Credential title', { exact: false }).fill('Fictional completion certificate');
    await page.getByLabel('Graduation date', { exact: false }).fill('2027-12-20');
    await page.getByLabel('Graduation term', { exact: false }).selectOption(ids.term);
    await page.getByLabel('Saved degree progress reference (optional)', { exact: true })
        .fill(progressReference.toLowerCase());
    await page.getByLabel('I verified the institution’s other graduation requirements and release clearances.', { exact: true }).check();
    await page.getByLabel('I reviewed any earlier-history gaps and verified the supporting records.', { exact: true }).check();
    await page.getByLabel('Reason and supporting evidence', { exact: false }).fill('Fictional verified academic and office clearances.');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('all supported academic minimums are satisfied');
    await expect(page.locator('#drawer-body')).toContainText(`Saved degree progress reference: ${progressReference}`);
    const evaluationReviewText = await page.getByText(/^Evaluation reference: /).textContent();
    const reference = evaluationReviewText.split(' ').at(-1);
    const receiptPath = `${base}evaluation-receipts/${reference}/`;
    expect((await page.request.get(receiptPath, { headers: staff })).status()).toBe(404);
    let eligibilityPosts = 0;
    await page.route(`**${base}confirm/`, async route => {
        eligibilityPosts++;
        expect((await route.fetch()).status()).toBe(200);
        await route.abort('failed');
    });
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    const check = page.getByRole('button', { name: 'Check saved graduation evaluation', exact: true });
    const retryOriginal = page.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retryOriginal).toBeEnabled();
    await page.route(`**${receiptPath}`, route => route.fulfill({ status: 404, json: {} }), { times: 1 });
    await check.click();
    await expect(page.locator('#drawer-body')).toContainText('The saved evaluation could not be verified');
    await expect(retryOriginal).toBeEnabled();
    await check.click();
    await expect(page.getByRole('heading', { name: 'Recorded graduation evaluation', exact: true })).toBeFocused();
    await expect(page.locator('#drawer-body')).toContainText(`Saved degree progress reference: ${progressReference}`);
    expect(eligibilityPosts).toBe(1);
    await page.unroute(`**${base}confirm/`);
    await page.getByRole('button', { name: 'Back to current graduation record', exact: true }).press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('Eligible for conferral');
    const owner = await page.context().newPage();
    const ownerReads = [];
    owner.on('request', request => ownerReads.push(new URL(request.url()).pathname));
    await owner.goto(scopedHistory);
    await owner.locator('#campus-notifications-open').click();
    await owner.getByRole('button', { name: 'View graduation decision', exact: true }).click();
    const evaluationLink = owner.getByRole('link', { name: 'Open original eligibility evaluation', exact: true });
    const originalEvaluation = `${scopedHistory}?evaluation=1`;
    await expect(evaluationLink).toHaveAttribute('href', originalEvaluation);
    await evaluationLink.click();
    await expect(owner.getByText('This is the original eligibility evaluation, not a current credential or a new review.')).toBeVisible();
    await expect(owner.locator('main')).toContainText('Fictional completion certificate');
    expect(ownerReads).not.toContain('/portal/api/me/');
    await page.getByRole('button', { name: 'Review conferral', exact: true }).click();
    await page.getByLabel('Reason and supporting evidence', { exact: false }).fill('Fictional authorized ceremony conferral.');
    const reviewedResponse = page.waitForResponse(r => new URL(r.url()).pathname === `${base}review/`);
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    const reviewed = await (await reviewedResponse).json();
    const conferralReference = await credentialReference(page);
    expect(conferralReference).toBe(reviewed.operation_id);
    const conferralReceiptPath = `${base}credential-receipts/${conferralReference}/`;
    expect((await page.request.get(conferralReceiptPath, { headers: staff })).status()).toBe(404);
    let conferralPosts = 0;
    let accepted;
    await page.route(`**${base}confirm/`, async route => {
        conferralPosts++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        accepted = await response.json();
        await route.abort('failed');
    });
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Revise review', exact: true })).toBeDisabled();
    const conferred = await facts(page);
    expect(conferred.events).toBeGreaterThan(before.events);
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await page.route(`**${conferralReceiptPath}`, route => route.fulfill({ status: 404, json: {} }), { times: 1 });
    const checkConferral = page.getByRole('button', { name: 'Check saved credential decision', exact: true });
    await checkConferral.click();
    await expect(page.locator('#drawer-body')).toContainText('The saved decision could not be verified.');
    await checkConferral.click();
    await expect(page.getByRole('heading', { name: 'Original credential decision', exact: true })).toBeFocused();
    expect(conferralPosts).toBe(1);
    await page.unroute(`**${base}confirm/`);
    await page.getByRole('button', { name: 'Back to current graduation record', exact: true }).press('Enter');
    await expect(page.getByRole('button', { name: 'Correct title or honors', exact: true })).toBeVisible();
    expect(await facts(page)).toEqual(conferred);
    const read = async () => {
        const response = await page.request.get(base, { headers: { Accept: 'application/json', ...staff } });
        expect(response.status()).toBe(200);
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        return response.json();
    };
    const original = (await read()).credential;
    await page.getByRole('button', { name: 'Correct title or honors', exact: true }).click();
    await page.getByLabel('Credential title', { exact: false }).fill('Fictional corrected certificate');
    await page.getByLabel('Honors (optional)', { exact: true }).fill('With distinction');
    await page.getByLabel('Reason and supporting evidence', { exact: false }).fill('Fictional verified credential wording.');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    const correctionReference = await credentialReference(page);
    await recoverCredentialByReading(page, base, correctionReference, 'correct');
    await expect(page.locator('#drawer-body')).toContainText('Fictional corrected certificate');
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    await expect(page.locator('main')).toContainText('With distinction');
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    const correctedLink = page.getByRole('button', { name: 'View original evaluation for the corrected credential' });
    await correctedLink.press('Enter');
    await expect(page.locator('main')).toContainText(`Credential title: ${original.proposal.title}`);
    await correctedLink.press('Enter');
    const requestedEvaluation = page.waitForRequest(request => request.url().endsWith('/evaluation/')
        && request.method() === 'POST');
    await page.getByRole('button', { name: 'View evaluation used for this conferral', exact: true }).press('Enter');
    const input = new URLSearchParams((await requestedEvaluation).postData()).get('_workspace_json');
    expect(JSON.parse(input)).toEqual({ version: 1 });
    await expect(page.locator('main')).toContainText(`Credential title: ${original.proposal.title}`);
    await expect(page.locator('main')).not.toContainText(progressReference);
    await expect(page.locator('main')).not.toContainText('Fictional verified academic and office clearances.');
    const denied = await post(page, `${base}confirm/`, reviewed);
    expect(denied.status()).toBe(403);
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(page, 'Graduation & credentials');
    await page.getByRole('button', { name: 'Revoke credential', exact: true }).click();
    await page.getByLabel('Reason and supporting evidence', { exact: false }).fill('Fictional reasoned institutional revocation.');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    const revocationReference = await credentialReference(page);
    await recoverCredentialByReading(page, base, revocationReference, 'revoke');
    await expect(page.locator('#drawer-body')).toContainText('No current credential');
    const revoked = await facts(page);
    const retryAccepted = await post(page, `${base}confirm/`, reviewed, staff);
    expect(retryAccepted.status()).toBe(200);
    expect(await retryAccepted.json()).toEqual(accepted);
    expect(await facts(page)).toEqual(revoked);
    expect((await read()).credential).toBeNull();
    const programs = await post(page, `/sis/students/${ids.student}/programs/`, {}, staff);
    expect((await programs.json()).items[0].status).toBe('closed');
    expect(revoked).toMatchObject({ persons: before.persons, students: before.students,
        credit_id: before.credit_id, financial_digest: before.financial_digest, balance_minor: before.balance_minor });
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    const staffFinder = page.getByRole('button', { name: 'Find recorded evaluation', exact: true });
    await staffFinder.press('Enter');
    await page.getByLabel('Evaluation version or your saved reference', { exact: true }).fill(reference.toLowerCase());
    const staffHistory = page.locator('[data-graduation-history]');
    await staffHistory.locator('form').getByRole('button', { name: 'Find recorded evaluation', exact: true }).press('Enter');
    await expect(staffHistory).toContainText('Evaluation version: 1');
    await expect(staffHistory).toContainText(reference);
    const verifyCalculation = staffHistory.getByRole('button', { name: 'Verify recorded calculation', exact: true });
    await page.route('**/graduation/verify-evaluation/', async route => {
        const accepted = await route.fetch();
        expect(accepted.status()).toBe(200);
        await route.fulfill({ response: accepted, json: { ...await accepted.json(), version: 2 } });
    }, { times: 1 });
    await verifyCalculation.press('Enter');
    await expect(page.getByText('This graduation record is no longer available to you. Reopen it from your authorized records.', {
        exact: true,
    }))
        .toBeFocused();
    await expect(verifyCalculation).toHaveCount(0);
    const fresh = await page.context().newPage();
    await fresh.setExtraHTTPHeaders(staff);
    await fresh.goto('/admin/workspace/students/');
    await fresh.locator('#directory-search').fill('Fictional'); await fresh.locator('#directory-search').press('Enter');
    await fresh.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(fresh, 'Graduation & credentials');
    await fresh.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    const newHistory = fresh.locator('[data-graduation-history]');
    const findEvaluation = newHistory.getByRole('button', { name: 'Find recorded evaluation', exact: true });
    await findEvaluation.press('Enter');
    await newHistory.getByLabel('Evaluation version or your saved reference', { exact: true }).fill(reference);
    await newHistory.locator('form').getByRole('button', { name: 'Find recorded evaluation', exact: true }).press('Enter');
    await newHistory.getByRole('button', { name: 'Verify recorded calculation', exact: true }).press('Enter');
    await expect(newHistory.getByText('The original inputs reproduce the recorded calculation.', { exact: true }))
        .toBeFocused();
    await newHistory.getByRole('button', { name: 'Back to the history page', exact: true }).press('Enter');
    await expect(findEvaluation).toBeFocused();
    const findDecision = newHistory.getByRole('button', { name: 'Find saved credential decision', exact: true });
    for (const [key, wording] of [[conferralReference, original.proposal.title],
        [correctionReference, 'Fictional corrected certificate'], [revocationReference, 'Credential revoked']]) {
        await findDecision.press('Enter');
        const field = newHistory.getByLabel('Credential decision reference', { exact: true });
        await field.fill(key.toLowerCase());
        await newHistory.locator('form').getByRole('button', { name: 'Find saved credential decision', exact: true }).press('Enter');
        await expect(newHistory.getByRole('heading', { name: 'Original credential decision', exact: true })).toBeFocused();
        await expect(newHistory).toContainText(wording);
        await expect(newHistory).not.toContainText('Fictional verified credential wording.');
        const comparisonPath = `**${base}credential-receipts/${key}/?compare=1`;
        const compare = newHistory.getByRole('button', { name: 'Check current credential', exact: true });
        if (key === conferralReference) {
            await fresh.route(comparisonPath, route => route.fulfill({ status: 409, json: {} }), { times: 1 });
            await compare.press('Enter');
            await expect(newHistory.getByRole('alert')).toContainText('Try again from the original decision.');
            await expect(newHistory.getByRole('heading', { name: 'Original credential decision', exact: true })).toBeVisible();
        }
        const compared = fresh.waitForResponse(comparisonPath);
        await compare.press('Enter');
        const read = await compared;
        expect(read.headers()['cache-control']).toContain('no-store');
        const result = await read.json();
        expect(result.current).toMatchObject({ pursuit_id: ids.pursuit, channel: 'staff', credential: null });
        await expect(newHistory.getByRole('region', { name: 'Current credential on this pursuit', exact: true }))
            .toContainText('No current credential');
        await expect(newHistory).toContainText(wording);
        await newHistory.getByRole('button', { name: 'Back to the history page', exact: true }).press('Enter');
        await expect(findDecision).toBeFocused();
    }
    await findDecision.press('Enter');
    await newHistory.getByLabel('Credential decision reference', { exact: true }).fill(conferralReference);
    await newHistory.locator('form').getByRole('button', { name: 'Find saved credential decision', exact: true }).press('Enter');
    await expect(newHistory.getByRole('heading', { name: 'Original credential decision', exact: true })).toBeVisible();
    await fresh.route(`**${conferralReceiptPath}?compare=1`, async route => {
        const actual = await route.fetch();
        const result = await actual.json();
        await route.fulfill({ response: actual, json: { ...result, current: { ...result.current, pursuit_id: ids.student } } });
    }, { times: 1 });
    await newHistory.getByRole('button', { name: 'Check current credential', exact: true }).press('Enter');
    await expect(fresh.getByRole('heading', { name: 'Original credential decision', exact: true })).toHaveCount(0);
    expect((await owner.request.get(conferralReceiptPath)).status()).toBe(403);
    await fresh.close();
    expect(await facts(page)).toEqual(revoked);
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    await expect(page.locator('main')).toContainText('No current credential');
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Credential revoked', exact: true })).toBeVisible();
    const ownerHistory = page.locator('[data-graduation-history]');
    const revokedLink = ownerHistory.getByRole('button', { name: 'View original evaluation for the revoked credential' });
    await revokedLink.press('Enter');
    await expect(ownerHistory).toContainText(`Credential title: ${original.proposal.title}`);
    await expect(ownerHistory).toContainText('Evaluation version: 1');
    await revokedLink.press('Enter');
    await ownerHistory.getByRole('button', { name: 'Find recorded evaluation', exact: true }).press('Enter');
    const version = ownerHistory.getByLabel('Evaluation version', { exact: true });
    const search = ownerHistory.locator('form').getByRole('button', { name: 'Find recorded evaluation', exact: true });
    await version.fill('2');
    await search.press('Enter');
    await expect(ownerHistory).toContainText('No recorded evaluation was found');
    await version.fill('1');
    await search.press('Enter');
    await expect(ownerHistory).toContainText(`Credential title: ${original.proposal.title}`);
    await expect(ownerHistory).toContainText('Evaluation version: 1');
    await expect(ownerHistory).not.toContainText(reference);
    await expect(ownerHistory.getByRole('button', { name: 'Verify recorded calculation', exact: true })).toHaveCount(0);
    const beforeNotice = await facts(page);
    const reads = [];
    await page.route('**/portal/api/graduation-updates/*/read/', async route => {
        const sent = route.request();
        reads.push({ url: sent.url(), data: sent.postData() });
        if (reads.length === 1) {
            const accepted = await route.fetch();
            expect(accepted.status()).toBe(200);
            expect(accepted.headers()['cache-control']).toContain('no-store');
            return route.abort('failed');
        }
        await route.continue();
    });
    await page.locator('#campus-notifications-open').click();
    await page.getByRole('button', { name: 'View graduation decision', exact: true }).click();
    const noticeDialog = page.locator('.workspace-notification-dialog');
    await expect(noticeDialog.getByRole('alert')).toBeFocused();
    await expect(noticeDialog.getByRole('link', { name: 'Open graduation history' })).toHaveCount(0);
    await noticeDialog.getByRole('button', { name: 'Retry opening graduation decision', exact: true }).press('Enter');
    await expect(noticeDialog.getByRole('heading', { name: 'Credential revoked', exact: true })).toBeFocused();
    await expect(noticeDialog.getByRole('link', { name: 'Open original eligibility evaluation' }))
        .toHaveAttribute('href', originalEvaluation);
    expect(reads).toHaveLength(2);
    expect(reads[1]).toEqual(reads[0]);
    await expect(noticeDialog.getByRole('link', { name: 'Open graduation history', exact: true })).toHaveAttribute('href', scopedHistory);
    await expect(noticeDialog).not.toContainText('Fictional reasoned institutional revocation.');
    await page.setViewportSize({ width: 320, height: 900 });
    const noticeScan = await new AxeBuilder({ page }).include('.workspace-notification-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(noticeScan.violations).toEqual([]);
    await noticeDialog.getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(noticeDialog.getByRole('heading', { name: 'Credential revoked', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(beforeNotice);
    expect((await (await page.request.get('/portal/api/graduation-updates/?include_read=1')).json()).items).toEqual([]);
    expect((await post(page, `${base}confirm/`, reviewed, staff)).status()).toBe(200);
    expect((await (await page.request.get('/portal/api/graduation-updates/')).json()).items).toEqual([]);
    expect(await facts(page)).toEqual(beforeNotice);
    ownerReads.length = 0;
    const historyResponse = await owner.goto(scopedHistory);
    expect(historyResponse.headers()['cache-control']).toContain('no-store');
    expect(historyResponse.headers()['referrer-policy']).toBe('no-referrer');
    await expect(owner.getByRole('heading', { name: 'Credential revoked', exact: true })).toBeVisible();
    await expect(owner.locator('main')).toContainText('No current credential');
    await expect(owner.locator('main')).toContainText('Current program label');
    await owner.setViewportSize({ width: 320, height: 900 });
    await owner.goto(originalEvaluation);
    await expect(owner.locator('main')).toContainText(`Credential title: ${original.proposal.title}`);
    await expect(owner.locator('main')).not.toContainText('Fictional verified academic and office clearances.');
    await expect(owner.locator('main')).not.toContainText('Fictional corrected certificate');
    await expect(owner.getByRole('link', { name: 'Back to graduation history', exact: true })).toHaveAttribute('href', scopedHistory);
    expect(ownerReads).not.toContain('/portal/api/me/');
    const evaluationScan = await new AxeBuilder({ page: owner }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(evaluationScan.violations).toEqual([]);
    expect(await owner.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await owner.close();
    expect(await facts(page)).toEqual(beforeNotice);
    expect(errors).toEqual([]);
    expect(await page.evaluate(() => ({ local: localStorage.length, session: sessionStorage.length }))).toEqual({ local: 0, session: 0 });
});

test('an owner reopens recorded graduation eligibility after completion evidence changes', async ({ page }) => {
    const ids = await start(page, '?graduation=1');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await office.goto('/admin/');
    const before = await facts(page);
    const base = `/sis/students/${ids.student}/programs/${ids.pursuit}/graduation/`;
    const progressReference = await recordProgress(office, ids);
    const input = {
        action: 'eligibility',
        request: {
            proposal: { title: 'Fictional saved certificate', awarded_on: '2027-12-20', term_id: ids.term, honors: '' },
            attested: true,
            history_acknowledged: true,
            progress_reference: progressReference,
        },
        reason: 'Fictional confidential graduation evidence.',
    };
    const review = await post(office, base + 'review/', input, staff);
    expect(review.status()).toBe(200);
    const confirmation = await post(office, base + 'confirm/', await review.json(), staff);
    expect(confirmation.status()).toBe(200);
    const conferralInput = { action: 'confer', request: [], reason: 'Fictional authorized conferral review.' };
    const conferralReview = await post(office, base + 'review/', conferralInput, staff);
    expect(conferralReview.status()).toBe(200);
    const staleConferral = await conferralReview.json();
    await office.close();

    expect((await page.request.post('/fixture/academic-source-authority/?kind=amend&restore=1')).ok()).toBe(true);
    const registrar = await page.context().newPage();
    await registrar.setExtraHTTPHeaders(staff);
    await registrar.goto('/admin/');
    const date = `/sis/sections/${ids.section}/students/${ids.student}/completion-date/`;
    const correction = await post(registrar, date + 'review/', {
        enrollment_id: before.enrollment_id,
        version: 2,
        completed_on: null,
        reason: 'Fictional newer review found no verified completion date.',
    }, staff);
    expect(correction.status()).toBe(200);
    const { review_token } = await correction.json();
    expect((await post(registrar, date + 'commit/', { review_token }, staff)).status()).toBe(200);
    const missingCompletion = await post(registrar, base + 'review/', input, staff);
    expect(missingCompletion.status()).toBe(422);
    expect(await missingCompletion.text()).toContain('Verify actual completion dates');
    expect((await post(registrar, base + 'confirm/', staleConferral, staff)).status()).toBe(422);
    expect((await post(registrar, base + 'review/', conferralInput, staff)).status()).toBe(422);

    const retained = `/portal/student/${ids.student}/programs/${ids.pursuit}/graduation/?evaluation=1`;
    await page.goto(retained);
    const main = page.locator('main');
    await expect(main).toContainText('Fictional saved certificate');
    await expect(main).toContainText('This is the original eligibility evaluation, not a current credential or a new review.');
    await expect(main).not.toContainText('Fictional confidential graduation evidence.');
    await expect(main.getByRole('button', { name: 'Verify recorded calculation', exact: true })).toHaveCount(0);
    expect((await post(page, base + 'verify-evaluation/', { version: 1 })).status()).toBe(403);

    await registrar.goto('/admin/workspace/students/');
    await registrar.locator('#directory-search').fill('Fictional');
    await registrar.locator('#directory-search').press('Enter');
    await registrar.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(registrar, 'Graduation & credentials');
    await registrar.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await registrar.getByRole('button', { name: 'View recorded evaluation', exact: true }).click();
    const verified = registrar.waitForResponse(response => response.url().endsWith(base + 'verify-evaluation/'));
    await registrar.getByRole('button', { name: 'Verify recorded calculation', exact: true }).press('Enter');
    const verification = await verified;
    expect(verification.status()).toBe(200);
    expect(verification.headers()['cache-control']).toContain('no-store');
    expect(verification.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await verification.json()).toMatchObject({ version: 1, verified: true });
    await expect(registrar.getByText('The original inputs reproduce the recorded calculation.', { exact: true }))
        .toBeFocused();

    const restored = await post(registrar, date + 'review/', {
        enrollment_id: before.enrollment_id,
        version: 3,
        completed_on: '2027-12-16',
        reason: 'Fictional verified completion evidence is now available.',
    }, staff);
    expect(restored.status()).toBe(200);
    const restoreProof = await restored.json();
    expect((await post(registrar, date + 'commit/', { review_token: restoreProof.review_token }, staff)).status()).toBe(200);
    const staleProgress = await post(registrar, base + 'review/', input, staff);
    expect(staleProgress.status()).toBe(422);
    expect(await staleProgress.text()).toContain('The saved progress review does not match');
    const refreshedProgressReference = await recordProgress(registrar, ids);
    expect(refreshedProgressReference).not.toBe(progressReference);
    await registrar.goto('/admin/workspace/students/');
    await registrar.locator('#directory-search').fill('Fictional');
    await registrar.locator('#directory-search').press('Enter');
    await registrar.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(registrar, 'Graduation & credentials');
    await registrar.getByRole('button', { name: 'Review conferral', exact: true }).click();
    await registrar.getByLabel('Reason and supporting evidence').fill(conferralInput.reason);
    const outdatedReview = registrar.waitForResponse(response => response.url().endsWith(base + 'review/'));
    await registrar.getByRole('button', { name: 'Review decision', exact: true }).click();
    expect((await outdatedReview).status()).toBe(422);
    await expect(registrar.getByText('Eligibility is incomplete or the inputs changed. Record a new eligibility decision.'))
        .toBeVisible();
    await expect(registrar.getByRole('button', { name: 'Confirm decision', exact: true })).toHaveCount(0);
    const nextReview = await post(registrar, base + 'review/', {
        ...input,
        request: { ...input.request, progress_reference: refreshedProgressReference,
            proposal: { ...input.request.proposal, title: 'Fictional refreshed certificate' } },
    }, staff);
    expect(nextReview.status()).toBe(200);
    expect((await post(registrar, base + 'confirm/', await nextReview.json(), staff)).status()).toBe(200);
    const freshConferral = await post(registrar, base + 'review/', conferralInput, staff);
    expect(freshConferral.status()).toBe(200);
    const conferred = await post(registrar, base + 'confirm/', await freshConferral.json(), staff);
    expect(conferred.status()).toBe(200);
    expect((await conferred.json()).action).toBe('confer');
    await page.goto('/portal/student/progress/');
    await page.locator('#campus-notifications-open').click();
    const awardNotice = page.locator('.workspace-notification-dialog');
    await awardNotice.getByRole('button', { name: 'View graduation decision', exact: true }).click();
    const linkedNoticeEvaluation = awardNotice.getByRole('link', {
        name: 'Open original eligibility evaluation', exact: true,
    });
    await expect(linkedNoticeEvaluation).toHaveAttribute('href', retained.replace('evaluation=1', 'evaluation=2'));
    await linkedNoticeEvaluation.press('Enter');
    await expect(main).toContainText('Fictional refreshed certificate');
    await page.goto(retained);
    await expect(main).toContainText('Fictional saved certificate');
    await expect(main).not.toContainText('Fictional refreshed certificate');
    await page.goto(retained.split('?')[0]);
    await expect(main.getByRole('heading', { name: 'Fictional refreshed certificate', level: 3 })).toBeVisible();
    await expect(main.getByRole('heading', { name: 'Fictional saved certificate', level: 3 })).toHaveCount(0);
    const linkedEvaluation = page.waitForResponse(response => response.url().endsWith('/evaluation/'));
    await main.getByRole('button', { name: 'View evaluation used for this conferral', exact: true }).press('Enter');
    expect(await (await linkedEvaluation).json()).toMatchObject({ version: 2 });
    const after = await facts(page);
    expect(after).toMatchObject({
        enrollment_id: before.enrollment_id,
        credit_id: before.credit_id,
        financial_digest: before.financial_digest,
    });
});

test('an awarded pursuit supports a separate receiving transfer and exact private read recovery', async ({ page }) => {
    test.setTimeout(90000);
    const ids = await start(page, '?graduation=1&internal_transfer=1');
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/');
    const graduation = `/sis/students/${ids.student}/programs/${ids.pursuit}/graduation/`;
    const base = `/sis/students/${ids.student}/programs/${ids.target_pursuit}/internal-transfers/`;
    for (const action of ['eligibility', 'confer']) {
        const request = action === 'confer' ? [] : {
            proposal: { title: 'Fictional first certificate', awarded_on: '2027-12-20', term_id: ids.term, honors: '' },
            attested: true, history_acknowledged: true, progress_reference: await recordProgress(page, ids),
        };
        const review = await post(page, graduation + 'review/', { action, request, reason: 'Fictional completed pursuit.' }, staff);
        expect(review.status()).toBe(200);
        expect((await post(page, graduation + 'confirm/', await review.json(), staff)).status()).toBe(200);
    }
    const before = await facts(page);
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    const { chooseAction } = require('./support/workspace-actions.cjs');
    await chooseAction(page.getByRole('article', { name: /^NEXT\.UG/ }), 'Same-institution transfer evaluation');
    const drawer = page.locator('#drawer-body');
    const privacy = drawer.getByRole('region', { name: 'Student directory privacy', exact: true });
    await expect(privacy).toContainText('Fictional Browser Student');
    const evaluate = drawer.getByRole('button', { name: 'Evaluate completed-degree work', exact: true });
    await page.route('**' + base + 'candidates/', route => route.abort('failed'), { times: 1 });
    await evaluate.click();
    const retry = drawer.getByRole('button', { name: 'Retry transfer read' });
    await retry.press('Enter');
    await expect(drawer).toContainText('Fictional first certificate');
    await page.route('**' + base + 'courses/*/publications/', route => route.abort('failed'), { times: 1 });
    await evaluate.click();
    const reason = page.getByLabel('Evaluation reason', { exact: false });
    await reason.fill('Fictional receiving decision.');
    await retry.press('Enter');
    const publication = page.getByLabel('Published receiving definition', { exact: false });
    await expect(publication).toBeFocused();
    await drawer.locator('summary').filter({ hasText: 'Find receiving course' }).click();
    await page.route('**' + base + 'search/', route => route.abort('failed'), { times: 1 });
    const search = drawer.getByRole('searchbox', { name: 'Find receiving course' });
    await search.fill(ids.course_code);
    await search.press('Enter');
    await retry.press('Enter');
    await expect(drawer.getByRole('button', { name: /^Select course:/ }).first()).toBeFocused();
    await expect(reason).toHaveValue('Fictional receiving decision.');
    await publication.selectOption({ index: 1 });
    await page.getByRole('combobox', { name: 'Posting term', exact: true }).selectOption(ids.term);
    await page.getByLabel('Receiving grade', { exact: false }).selectOption('A');
    await drawer.getByRole('button', { name: 'Review evaluation', exact: true }).click();
    await expect(drawer).toContainText('Fictional first certificate');
    await page.route('**' + base + '*/history/', route => route.abort('failed'), { times: 1 });
    const award = await drawer.locator('.internal-transfer-workbench code').textContent();
    const receiptPath = base + award + '/decisions/' + award + '/';
    expect((await page.request.get(receiptPath, { headers: staff })).status()).toBe(404);
    let writes = 0;
    await page.route('**' + base + 'confirm/', async route => {
        writes++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        expect((await response.json()).award_id).toBe(award);
        await route.abort('failed');
    });
    await drawer.getByRole('button', { name: 'Confirm evaluation', exact: true }).click();
    const check = drawer.getByRole('button', { name: 'Check saved receiving decision', exact: true });
    await expect(check).toBeEnabled();
    await expect(drawer.getByRole('button', { name: 'Revise evaluation', exact: true })).toBeDisabled();
    await page.keyboard.press('Escape');
    await expect(check).toBeVisible();
    await page.route('**' + receiptPath, route => route.abort('failed'), { times: 1 });
    await check.press('Enter');
    await expect(drawer).toContainText('The saved decision could not be verified.');
    await check.press('Enter');
    const original = drawer.getByRole('heading', { name: 'Original receiving decision', exact: true });
    await expect(original).toBeFocused();
    await expect(drawer).not.toContainText('Fictional receiving decision.');
    await drawer.getByRole('button', { name: 'Open current evaluation', exact: true }).click();
    await expect(retry).toBeVisible();
    const after = await facts(page);
    expect(after.student_credits).toBe(before.student_credits + 1);
    expect(after.balance_minor).toBe(before.balance_minor);
    await retry.press('Enter');
    await expect(drawer).toContainText('Fictional receiving decision.');
    await expect(privacy).toContainText('Fictional Browser Student');
    const owner = await page.context().newPage();
    await owner.goto('/portal/student/progress/');
    await owner.getByRole('button', { name: /^Review progress · NEXT\.UG ·/ }).click();
    const reviewResidency = owner.getByRole('button', { name: 'Review coursework for residency' });
    await reviewResidency.press('Enter');
    await expect(owner.getByRole('heading', { name: 'Recorded work in this review' })).toBeFocused();
    await expect(owner.getByRole('columnheader', { name: 'Credit origin' })).toBeVisible();
    const transferRow = owner.getByRole('row').filter({ hasText: 'Transfer from another program at this institution' });
    await expect(transferRow).toBeVisible();
    await expect(transferRow).toContainText('These credits do not count toward institutional residency.');
    const filter = owner.getByRole('combobox', { name: 'Filter recorded work' });
    await filter.selectOption('transfer');
    await expect(transferRow).toBeVisible();
    await expect(owner.getByRole('columnheader', { name: 'Attempted credits', exact: true })).toBeVisible();
    await owner.getByRole('button', { name: 'Return to the residency minimum' }).press('Enter');
    await expect(reviewResidency).toBeFocused();
    const contributions = owner.getByRole('button', { name: 'Review earned credit contributions', exact: true });
    await contributions.press('Enter');
    await expect(filter).toHaveValue('credit');
    await expect(transferRow).toContainText('Included once in this total');
    await owner.getByRole('button', { name: /Return to earned credits and restore/ }).press('Enter');
    await expect(contributions).toBeFocused();
    await expect(filter).toHaveValue('transfer');
    const report = await post(owner, `/portal/api/students/${ids.student}/programs/${ids.target_pursuit}/degree-progress/`, {});
    expect(report.status()).toBe(200);
    const progress = await report.json();
    expect(progress.minimums.find(row => row.key === 'min_resident_milli')).toMatchObject({
        actual_minimum_milli: 0, actual_maximum_milli: 0, required_milli: 3000, status: 'below_minimum',
    });
    expect(progress.minimums.find(row => row.key === 'min_credits_milli')).toMatchObject({
        actual_minimum_milli: 3000, actual_maximum_milli: 3000, required_milli: 3000, status: 'satisfied',
    });
    expect(progress.records).toMatchObject([{ credit_type: 'transfer', transfer_source: 'same_institution',
        recorded_earned_milli: 3000 }]);
    for (const secret of [award, ids.pursuit, ids.target_pursuit, 'Fictional receiving decision.']) {
        expect(JSON.stringify(progress)).not.toContain(secret);
    }
    expect(await facts(page)).toEqual(after);
    const detail = await page.request.get(base + award + '/', { headers: staff });
    expect(detail.headers()['cache-control']).toContain('no-store');
    expect(await detail.json()).toMatchObject({ id: award, student_id: ids.student,
        receiving_assignment_id: ids.target_pursuit, source: { source_pursuit_id: ids.pursuit } });
    expect(await facts(page)).toEqual(after);
    await page.unroute('**' + base + 'confirm/');
    const recorded = await recordProgress(page, { ...ids, pursuit: ids.target_pursuit });
    const targetPath = `/portal/api/students/${ids.student}/programs/${ids.target_pursuit}/`;
    const savedPath = targetPath + `degree-progress-records/${recorded}/`;
    const retained = await owner.request.get(savedPath, { headers: { Accept: 'application/json' } });
    expect(retained.status()).toBe(200);
    const originalSummary = await retained.json();
    const amendedTitle = 'Fictional amended first certificate';
    const titleReview = await post(page, graduation + 'review/', {
        action: 'correct', request: { title: amendedTitle, honors: '' }, reason: 'Fictional credential wording correction.',
    }, staff);
    expect(titleReview.status()).toBe(200);
    expect((await post(page, graduation + 'confirm/', await titleReview.json(), staff)).status()).toBe(200);
    await drawer.getByRole('button', { name: 'Correct receiving units or grade', exact: true }).click();
    await page.getByLabel('Academic credits to accept', { exact: false }).fill('1');
    await reason.fill('Fictional reviewed reduction in the receiving pursuit.');
    await drawer.getByRole('button', { name: 'Review evaluation', exact: true }).click();
    const region = name => drawer.getByRole('region', { name, exact: true });
    await expect(region('Source evidence retained with this award')).toContainText('Fictional first certificate');
    await expect(region('Source evidence verified for this review')).toContainText(amendedTitle);
    await expect(region('Current receiving award')).toContainText('Receiving credits3');
    await expect(region('Proposed receiving award')).toContainText('Receiving credits1');
    await drawer.getByRole('button', { name: 'Confirm evaluation', exact: true }).click();
    await expect(drawer).toContainText('Fictional reviewed reduction in the receiving pursuit.');
    const amended = await page.request.get(base + award + '/', { headers: staff });
    expect(await amended.json()).toMatchObject({ source: { credential_title: 'Fictional first certificate' },
        credit: { completed_milli: 1000, grade_code: 'A' } });
    const revised = await post(owner, targetPath + 'degree-progress/', {});
    expect((await revised.json()).records).toMatchObject([{ transfer_source: 'same_institution', recorded_earned_milli: 1000 }]);
    const previous = await owner.request.get(savedPath, { headers: { Accept: 'application/json' } });
    expect(await previous.json()).toEqual(originalSummary);
    const corrections = [];
    for (const kind of ['receiving course', 'posting term']) {
        const courseChange = kind === 'receiving course';
        await drawer.getByRole('button', { name: 'Correct ' + kind, exact: true }).click();
        if (courseChange) {
            await drawer.locator('summary').filter({ hasText: 'Find receiving course' }).click();
            await search.fill('REC.301');
            await search.press('Enter');
            await drawer.getByRole('button', { name: /^Select course: REC.301/ }).click();
            await expect(publication.locator('option').last()).toContainText('REC.301');
            await publication.selectOption({ index: 1 });
        } else {
            const term = drawer.getByRole('combobox', { name: 'Posting term', exact: true });
            const value = await term.locator('option').filter({ hasText: 'REC.27' }).getAttribute('value');
            await term.selectOption(value);
        }
        await reason.fill('Fictional change of ' + kind + '.');
        await drawer.getByRole('button', { name: 'Review ' + kind, exact: true }).click();
        const reference = await drawer.locator('.internal-transfer-workbench code').textContent();
        expect(reference.startsWith(award + '/')).toBe(true);
        const path = '/sis/students/' + ids.student + '/transfer-awards/' + award
            + (courseChange ? '/accepted-course/commit/' : '/source-period/commit/');
        await page.route('**' + path, async route => {
            const accepted = await route.fetch();
            expect(accepted.status()).toBe(200);
            corrections.push((await accepted.json()).operation_id);
            await route.abort('failed');
        });
        await drawer.getByRole('button', { name: 'Confirm ' + kind, exact: true }).click();
        await check.press('Enter');
        await expect(original).toBeFocused();
        await expect(drawer).toContainText(courseChange ? 'REC.301' : 'REC.27');
        await expect(drawer).toContainText(reference);
        await drawer.getByRole('button', { name: 'Open current evaluation', exact: true }).click();
        await expect(drawer).toContainText('Fictional change of ' + kind + '.');
        await expect(drawer).toContainText('2027-12-15');
    }
    await owner.getByRole('button', { name: 'Refresh degree progress', exact: true }).click();
    await reviewResidency.press('Enter');
    await expect(transferRow).toContainText('REC.301');
    await expect(transferRow).toContainText('REC.27');
    await expect(transferRow).toContainText('Recorded grade: A');
    const correctedReport = await post(owner, targetPath + 'degree-progress/', {});
    const current = await correctedReport.json();
    expect(current.records).toMatchObject([{ transfer_source: 'same_institution', recorded_earned_milli: 1000,
        course_code: 'REC.301', term_code: 'REC.27', retained_grade: { code: 'A' } }]);
    expect(current.minimums.find(row => row.key === 'min_resident_milli')).toMatchObject({
        actual_minimum_milli: 0, actual_maximum_milli: 0, status: 'below_minimum',
    });
    for (const secret of [award, ...corrections, 'Fictional change of', 'Fictional reviewed reduction']) {
        expect(JSON.stringify(current)).not.toContain(secret);
    }
    const unchanged = await owner.request.get(savedPath, { headers: { Accept: 'application/json' } });
    expect(await unchanged.json()).toEqual(originalSummary);
    const historyPath = base + award + '/history/';
    const historyRequest = { cursor: null };
    const originalHistory = await post(page, historyPath, historyRequest, staff);
    expect(originalHistory.status()).toBe(200);
    expect(originalHistory.headers()['cache-control']).toContain('no-store');
    const savedHistory = await originalHistory.json();
    expect(savedHistory.items).toEqual(expect.arrayContaining([
        expect.objectContaining({ action: 'grant', reason: 'Fictional receiving decision.' }),
    ]));
    const authority = '/fixture/transfer-authority/';
    expect((await page.request.post(authority)).ok()).toBe(true);
    expect((await post(page, historyPath, historyRequest, staff)).status()).toBe(403);
    const ownerAfterRevocation = await post(owner, targetPath + 'degree-progress/', {});
    expect(ownerAfterRevocation.status()).toBe(200);
    expect((await ownerAfterRevocation.json()).records).toMatchObject([{ recorded_earned_milli: 1000 }]);
    expect((await page.request.post(authority + '?restore=1')).ok()).toBe(true);
    const reopened = await post(page, historyPath, historyRequest, staff);
    expect(reopened.status()).toBe(200);
    expect(await reopened.json()).toEqual(savedHistory);
    await owner.close();
    const history = region('Receiving decision history');
    await expect(history.getByText('Previous receiving course', { exact: true })).toBeVisible();
    await expect(history.getByText('Previous posting term', { exact: true })).toBeVisible();
    await expect(history).toContainText('REC.301');
    await expect(history).toContainText('REC.27');
    expect(new Set(corrections).size).toBe(2);
    const corrected = await facts(page);
    expect(corrected.student_credits).toBe(after.student_credits);
    expect(corrected.balance_minor).toBe(after.balance_minor);
    await page.reload();
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await chooseAction(page.getByRole('article', { name: /^NEXT\.UG/ }), 'Same-institution transfer evaluation');
    await drawer.getByText('Find a saved receiving decision', { exact: true }).click();
    await drawer.getByLabel('Receiving decision reference', { exact: true }).fill(award.toLowerCase());
    await check.press('Enter');
    await expect(original).toBeFocused();
    await expect(drawer).toContainText(award);
    const compare = drawer.getByRole('button', { name: 'Compare current receiving award', exact: true });
    await page.route('**/internal-transfers/' + award + '/', route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await compare.press('Enter');
    await expect(original).toBeVisible();
    await drawer.getByRole('button', { name: 'Retry transfer read', exact: true }).press('Enter');
    const currentAward = drawer.getByRole('region', { name: 'Current receiving award', exact: true });
    await expect(currentAward).toContainText('REC.301');
    await expect(currentAward).toContainText('REC.27');
    await expect(original).toBeVisible();
    await expect(currentAward.getByRole('heading')).toBeFocused();
    await page.setViewportSize({ width: 320, height: 850 });
    const magnification = await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await magnification.evaluate(style => style.remove());
    await page.setViewportSize({ width: 1280, height: 900 });
    for (const [index, operation] of corrections.entries()) {
        await drawer.getByRole('button', { name: 'Back to evaluations', exact: true }).click();
        await drawer.getByText('Find a saved receiving decision', { exact: true }).click();
        await drawer.getByLabel('Receiving decision reference', { exact: true }).fill(award + '/' + operation);
        await check.press('Enter');
        await expect(original).toBeFocused();
        await expect(drawer).toContainText(index === 0 ? 'REC.301' : 'REC.27');
        await expect(drawer).toContainText(award + '/' + operation);
    }
    expect(writes).toBe(1);
    expect(await facts(page)).toEqual(corrected);
    expect((await page.request.post('/fixture/transfer-authority/')).ok()).toBe(true);
    await drawer.getByRole('button', { name: 'Back to evaluations', exact: true }).click();
    await expect(drawer).toContainText('Private details have been cleared');
    await expect(drawer).not.toContainText('Fictional Browser Student');
    await expect(drawer).not.toContainText('Fictional receiving decision.');
});
