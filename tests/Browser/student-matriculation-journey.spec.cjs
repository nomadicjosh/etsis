const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const body = page => page.locator('#drawer-body');
const button = (page, name) => body(page).getByRole('button', { name, exact: true });
const reason = page => page.getByRole('textbox', { name: 'Reason for matriculation', exact: true });
const payload = req => JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function officeView(office) {
    await office.goto('/admin/workspace/applications/'); await office.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await office.getByLabel('Search this workspace', { exact: true }).press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
}
async function setup(page) {
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    const ids = await start(page, '?applicant=1&admission_return=1'); await page.goto('/portal/apply/');
    await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term);
    await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional original plans retained through initial student creation.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click(); await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
    const application = (await json(page, '/portal/api/applications/')).items[0].id;
    const office = await page.context().newPage(); office.on('pageerror', e => errors.push(e.message)); await office.setExtraHTTPHeaders(staff); await officeView(office);
    const base = `/sis/applications/${application}/`;
    const admission = await json(office, base + 'decision/review/', { decision: 'accept', reason: 'Fictional separate admission.', documents: [] }, staff);
    await json(office, base + 'decision/commit/', { review_token: admission.review_token }, staff);
    const offered = await json(office, base + 'offer/review/', { action: 'issue', title: 'Fictional initial offer', message: 'Fictional current initial intake.', respond_by: '', reason: 'Fictional separate required offer.' }, staff);
    await json(office, base + 'offer/commit/', { review_token: offered.review_token }, staff);
    expect((await post(office, base + 'matriculate/review/', { reason: 'Fictional pending-offer refusal.' }, staff)).status()).toBe(422);
    await page.reload(); await page.getByRole('button', { name: /^Admission offer for / }).click();
    await page.getByRole('button', { name: 'Accept offer', exact: true }).click(); await page.getByRole('button', { name: 'Review', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm', exact: true }).click(); await expect(page.getByText('Offer accepted', { exact: true })).toBeVisible();
    await officeView(office); const baseline = await facts(page); expect(baseline).toMatchObject({ persons: 2, students: 0, credits: 0 });
    await button(office, 'Matriculate student').click(); return { application, base, office, errors, baseline };
}
async function review(s) {
    await reason(s.office).fill('Fictional verified first pursuit, cohort and retained identity.');
    await button(s.office, 'Review matriculation').click(); await expect(button(s.office, 'Confirm matriculation')).toBeEnabled();
}
async function ownerRegister(page) {
    await page.goto('/portal/student/applications/'); await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Student record linked');
    await page.getByRole('table', { name: 'Your admissions applications' }).getByRole('link', { name: 'My campus', exact: true }).click();
    await expect(page).toHaveURL(/\/portal\/student\/$/); await register(page);
    const recorded = await facts(page); expect(recorded).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 }); return recorded;
}
test('initial matriculation recovers one original creation through a lost accepted reply and failed current read before student services and charged registration', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page); await review(s); expect(await facts(page)).toEqual(s.baseline);
    let command, receipt, attempts = 0, failCurrent = false;
    const commitPattern = `**${s.base}matriculate/commit/`, currentPattern = `**${s.base}review/`;
    await s.office.route(currentPattern, route => failCurrent ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable current application.' } }) : route.continue());
    await s.office.route(commitPattern, async route => {
        const data = payload(route.request()); attempts++;
        if (attempts === 1) { command = data; const response = await route.fetch(); expect(response.status()).toBe(201); receipt = await response.json(); return route.abort('failed'); }
        expect(data).toEqual(command); if (attempts === 2) failCurrent = true; await route.continue();
    });
    await button(s.office, 'Confirm matriculation').click(); const retry = button(s.office, 'Retry original request'); await expect(retry).toBeEnabled();
    await expect(button(s.office, 'Revise matriculation')).toBeDisabled(); await expect(button(s.office, 'Back to application')).toBeDisabled();
    const created = await facts(page); expect(created).toMatchObject({ persons: 2, students: 1, credits: 0, balance_minor: null });
    await s.office.keyboard.press('Escape'); await expect(retry).toBeVisible(); await retry.click(); await expect(retry).toBeEnabled();
    expect(await facts(page)).toEqual(created); failCurrent = false; await retry.press('Enter'); await expect(retry).toHaveCount(0); expect(attempts).toBe(3);
    await s.office.unroute(commitPattern); await s.office.unroute(currentPattern);
    await recordAction(s.office, 'Matriculation history'); await expect(body(s.office)).toContainText('No cohort was assigned at matriculation.');
    await expect(body(s.office)).not.toContainText('Fictional verified first pursuit'); expect(await facts(page)).toEqual(created);
    const registered = await ownerRegister(page);
    expect(await json(s.office, s.base + 'matriculate/commit/', command, staff, 201)).toEqual(receipt); expect(await facts(page)).toEqual(registered);
    expect((await post(page, s.base + 'matriculate/commit/', command)).status()).toBe(403);
    expect((await post(s.office, s.base + 'matriculate/commit/', command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(s.base + 'matriculate/history/', { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(registered); expect(s.errors).toEqual([]); await s.office.close();
});
test('revoked matriculation authority clears unfinished work and a competing accepted creation resolves the stale proof without a second student', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page); await review(s);
    await page.request.post('/fixture/admission-return-authority/?matriculation=1'); await button(s.office, 'Confirm matriculation').click();
    await expect(body(s.office).getByRole('alert')).toContainText('unavailable'); await expect(body(s.office)).not.toContainText('Fictional verified first pursuit');
    expect(await facts(page)).toEqual(s.baseline); await page.request.post('/fixture/admission-return-authority/?matriculation=1&restore=1');
    await officeView(s.office); await button(s.office, 'Matriculate student').click(); await review(s);
    const other = await json(s.office, s.base + 'matriculate/review/', { reason: 'Fictional competing independently reviewed initial creation.' }, staff);
    const command = { review_token: other.review_token }, receipt = await json(s.office, s.base + 'matriculate/commit/', command, staff, 201);
    const created = await facts(page); expect(created.students).toBe(1);
    await button(s.office, 'Confirm matriculation').click(); await expect(button(s.office, 'Confirm matriculation')).toBeDisabled();
    await button(s.office, 'Revise matriculation').click(); await expect(reason(s.office)).toHaveValue('Fictional verified first pursuit, cohort and retained identity.');
    await expect(reason(s.office)).toBeDisabled(); await expect(body(s.office)).toContainText('no longer accepts an initial matriculation');
    expect(await facts(page)).toEqual(created); s.office.once('dialog', dialog => dialog.accept()); await button(s.office, 'Back to application').click();
    await expect(button(s.office, 'Matriculate student')).toHaveCount(0);
    await expect(s.office.getByLabel('Answer version', { exact: true })).toBeEnabled(); await recordAction(s.office, 'Matriculation history');
    await expect(body(s.office)).toContainText('Initial matriculation'); const registered = await ownerRegister(page);
    expect(await json(s.office, s.base + 'matriculate/commit/', command, staff, 201)).toEqual(receipt); expect(await facts(page)).toEqual(registered);
    expect(s.errors).toEqual([]); await s.office.close();
});
