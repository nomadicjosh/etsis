const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const notice = page => page.getByRole('region', { name: 'Student directory privacy', exact: true });
const choice = page => page.getByRole('region', { name: 'Your directory-information choice', exact: true });
const commandData = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));

test('an owner restriction follows independent registrar grade approval, uncertain retry and later rescission', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.status() >= 500) errors.push(`${response.status()} ${new URL(response.url()).pathname}`);
    });
    const ids = await start(page, '?grade_correction=1');
    const base = `/sis/grade-changes/${ids.grade_request}/`;
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: /^View unofficial record ·/ }).click();
    await expect(page.getByRole('dialog').getByRole('cell', { name: 'B', exact: true })).toBeVisible();
    const before = await facts(page);
    await page.goto('/portal/student/profile/');
    await choice(page).getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice(page).getByRole('checkbox').check();
    const electionPost = page.waitForRequest(request => request.method() === 'POST'
        && new URL(request.url()).pathname === '/portal/api/directory-privacy/');
    await choice(page).getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    const election = commandData(await electionPost);
    await expect(choice(page)).toContainText('Your online directory-information restriction is recorded.');
    const restricted = await facts(page);
    expect(restricted.events).toBeGreaterThan(before.events);
    expect(restricted).toMatchObject({ enrollment_id: before.enrollment_id, credit_id: before.credit_id,
        financial_digest: before.financial_digest, balance_minor: 10000, student_credits: 1 });
    const denied = await post(page, `${base}review/`, { outcome: 'approved', reason: 'Fictional owner cannot approve.' });
    expect(denied.status()).toBe(403);
    expect(await facts(page)).toEqual(restricted);

    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.getByRole('button', { name: 'Review requested grade corrections', exact: true }).click();
    await page.getByRole('button', { name: 'Review request', exact: true }).click();
    await expect(notice(page)).toContainText('Fictional Browser Student');
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    await page.getByRole('textbox', { name: 'Reason for decision', exact: true })
        .fill('Fictional independent registrar verification of corrected marking.');
    const reviewReply = page.waitForResponse(response => new URL(response.url()).pathname === `${base}review/`);
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    const review = await (await reviewReply).json();
    expect(review).toMatchObject({ request_id: ids.grade_request, student_id: ids.student, outcome: 'approved' });
    await expect(page.getByRole('button', { name: 'Confirm decision', exact: true })).toBeEnabled();
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);

    let accepted = null;
    await page.route(`**${base}commit/`, async route => {
        const result = await route.fetch();
        expect(result.status()).toBe(200);
        accepted = await result.json();
        await route.abort('failed');
    });
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect.poll(() => accepted !== null).toBe(true);
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Change review', exact: true })).toBeDisabled();
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    const corrected = await facts(page);
    expect(corrected.events).toBeGreaterThan(restricted.events);
    expect(corrected).toMatchObject({ enrollment_id: before.enrollment_id, credit_id: before.credit_id,
        financial_digest: before.financial_digest, balance_minor: 10000, student_credits: 1 });
    await page.unroute(`**${base}commit/`);
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Grade corrections');
    await expect(page.getByRole('button', { name: 'Review request', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(corrected);
    const resolved = await page.request.get(base, { headers: staff });
    expect(resolved.status()).toBe(200);
    expect(await resolved.json()).toMatchObject({ student_id: ids.student, status: 'approved', grade: { code: 'A' } });

    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: /^View unofficial record ·/ }).click();
    await expect(page.getByRole('dialog').getByRole('cell', { name: 'A', exact: true })).toBeVisible();
    await page.goto('/portal/student/profile/');
    await expect(choice(page)).toContainText('Your online directory-information restriction is recorded.');
    await choice(page).getByRole('button', { name: 'Rescind my online request', exact: true }).click();
    await choice(page).getByRole('checkbox').check();
    await choice(page).getByRole('button', { name: 'Confirm rescission of my online request', exact: true }).click();
    await expect(choice(page)).toContainText('You rescinded your online directory-information restriction.');
    const rescinded = await facts(page);
    expect(rescinded.events).toBeGreaterThan(corrected.events);
    const oldElection = await post(page, '/portal/api/directory-privacy/', election);
    expect(oldElection.status()).toBe(200);
    const oldApproval = await post(page, `${base}commit/`, { review_token: review.review_token }, staff);
    expect(oldApproval.status()).toBe(200);
    expect(await oldApproval.json()).toEqual(accepted);
    expect(await facts(page)).toEqual(rescinded);
    const current = await page.request.get('/portal/api/directory-privacy/');
    expect((await current.json()).choice).toBe('rescinded');
    const privacy = await page.request.get(`/sis/students/${ids.student}/directory-privacy/`, { headers: staff });
    expect((await privacy.json()).status).toBe('none_recorded');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});
