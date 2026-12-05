const { test, expect } = require('@playwright/test');
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const work = page => page.getByRole('region', { name: 'Application checklist and follow-up', exact: true });
const guidance = page => page.getByRole('region', { name: 'Application next steps', exact: true });
const payload = req => JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json'));
async function json(page, path, data, headers = {}, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function officeView(office) {
    await office.goto('/admin/workspace/applications/'); await office.getByLabel('Search this workspace', { exact: true }).fill('Fictional');
    await office.getByLabel('Search this workspace', { exact: true }).press('Enter'); await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await expect(office.getByLabel('Answer version', { exact: true })).toBeEnabled();
    await office.getByRole('button', { name: 'Checklist & follow-up', exact: true }).click();
}
async function setup(page, presets = false) {
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    const ids = await start(page, '?applicant=1&admission_evidence=1' + (presets ? '&checklist_authoring=1' : ''));
    await page.goto('/portal/apply/'); await page.getByLabel('Choose your academic program').selectOption(ids.program);
    await page.getByLabel('When would you like to begin?').selectOption(ids.term); await page.getByRole('button', { name: 'Continue to your application', exact: true }).click();
    await page.getByRole('textbox', { name: 'Your study plans', exact: true }).fill('Fictional original plans retained through checklist handoff.');
    await page.getByRole('button', { name: 'Review answers', exact: true }).click(); await page.getByRole('button', { name: 'Submit application', exact: true }).click();
    await expect(page.getByRole('table', { name: 'Your admissions applications' })).toContainText('Submitted');
    const application = (await json(page, '/portal/api/applications/')).items[0].id, base = `/sis/applications/${application}/`;
    const office = await page.context().newPage(); office.on('pageerror', e => errors.push(e.message)); await office.setExtraHTTPHeaders(staff); await officeView(office);
    const colleagues = await json(office, '/sis/admissions/assignees/?search=Fictional', undefined, staff);
    expect(colleagues.items.length).toBeGreaterThan(0);
    expect(Object.keys(colleagues.items[0])).toEqual(['id', 'given_name', 'family_name', 'institutional_id']);
    await work(office).getByRole('button', { name: 'Add item', exact: true }).click();
    await work(office).getByLabel('Item', { exact: true }).fill('Fictional institution-reviewed requirement');
    await work(office).getByLabel('Instructions', { exact: true }).fill('Fictional public instructions for this application.');
    await work(office).getByLabel('Progress', { exact: true }).selectOption('received');
    await work(office).getByText('Routing & next steps', { exact: true }).click();
    await work(office).getByLabel('Office shown to applicant', { exact: true }).fill('Fictional admissions office');
    await work(office).getByLabel('Next step shown to applicant', { exact: true }).fill('Fictional owner handoff before admission.');
    await work(office).getByLabel('Private staff notes', { exact: true }).fill('Fictional restricted checklist review note.');
    await work(office).getByLabel('Assignment', { exact: true }).selectOption('me');
    return { office, application, base, errors, baseline: await facts(page) };
}
async function recover(office, pattern, current, label) {
    let command, result, attempts = 0, failRead = false;
    await office.route(pattern, async route => {
        if (route.request().method() !== 'POST') return route.continue();
        const data = payload(route.request()); attempts++;
        if (attempts === 1) { command = data; const accepted = await route.fetch(); expect(accepted.status()).toBe(200); result = await accepted.json(); return route.abort('failed'); }
        expect(data).toEqual(command); if (attempts === 2) failRead = true; await route.continue();
    });
    const currentPattern = typeof current === 'string' ? current : '**/sis/admissions/checklists/*/';
    await office.route(currentPattern, route => {
        if (route.request().method() === 'GET' && failRead) return route.fulfill({ status: 409, json: { message: 'Fictional interrupted required current read.' } });
        return route.fallback();
    });
    await work(office).getByRole('button', { name: label, exact: true }).click();
    const retry = work(office).getByRole('button', { name: 'Retry original casework save', exact: true }); await expect(retry).toBeEnabled();
    await expect(work(office).getByRole('button', { name: 'Discard casework draft', exact: true })).toBeDisabled();
    await office.keyboard.press('Escape'); await expect(retry).toBeVisible(); await retry.click(); await expect(work(office)).toContainText('save was accepted');
    failRead = false; await retry.press('Enter'); await expect(retry).toBeHidden(); expect(attempts).toBe(3);
    await office.unroute(pattern); await office.unroute(currentPattern); return { command, result };
}
async function finish(page, s) {
    const before = await facts(page), reviewed = await json(s.office, s.base + 'decision/review/', { decision: 'accept', reason: 'Fictional saved checklist independently verified.', documents: [] }, staff);
    expect(reviewed.checklist).toMatchObject({ required: true, ready: true }); expect(await facts(page)).toEqual(before);
    await json(s.office, s.base + 'decision/commit/', { review_token: reviewed.review_token }, staff);
    const offer = await json(s.office, s.base + 'offer/review/', { action: 'issue', title: 'Fictional checklist-complete offer', message: 'Fictional reviewed initial intake.', respond_by: '', reason: 'Fictional separate required letter.' }, staff);
    await json(s.office, s.base + 'offer/commit/', { review_token: offer.review_token }, staff);
    await page.reload(); await page.getByRole('button', { name: /^Admission offer for / }).click(); await page.getByRole('button', { name: 'Accept offer', exact: true }).click();
    await page.getByRole('button', { name: 'Review', exact: true }).click(); await page.getByRole('button', { name: 'Confirm', exact: true }).click();
    await expect(page.getByText('Offer accepted', { exact: true })).toBeVisible();
    const matriculation = await json(s.office, s.base + 'matriculate/review/', { reason: 'Fictional separate initial student creation.' }, staff);
    await json(s.office, s.base + 'matriculate/commit/', { review_token: matriculation.review_token }, staff, 201); await register(page);
    const current = await facts(page); expect(current).toMatchObject({ persons: 2, students: 1, credits: 1, balance_minor: 10000 }); return current;
}
test('uncertain casework reaches private owner guidance, completed readiness, fresh admission and charged registration while older working retries remain superseded', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page);
    const saved = await recover(s.office, `**${s.base}casework/`, `**${s.base}casework/`, 'Save casework');
    expect((await json(s.office, s.base + 'casework/', undefined, staff)).case.version).toBe(1); expect(await facts(page)).toEqual(s.baseline);
    const before = await json(page, '/portal/api/admissions-updates/'); await json(s.office, s.base + 'casework/', saved.command, staff);
    expect(await json(page, '/portal/api/admissions-updates/')).toEqual(before);
    await page.reload(); await page.getByRole('button', { name: /^Next steps for / }).click();
    await expect(guidance(page)).toContainText('Fictional owner handoff before admission.'); await expect(guidance(page)).toContainText('Received');
    await expect(guidance(page)).not.toContainText('restricted checklist review');
    const owner = await json(page, `/portal/api/applications/${s.application}/next-steps/`); expect(JSON.stringify(owner)).not.toContain('restricted checklist review');
    expect((await post(s.office, s.base + 'decision/review/', { decision: 'accept', reason: 'Fictional received-only refusal.', documents: [] }, staff)).status()).toBe(422);
    await work(s.office).locator('details > summary').filter({ hasText: 'Fictional institution-reviewed requirement' }).click();
    await work(s.office).getByLabel('Progress', { exact: true }).selectOption('complete'); await work(s.office).getByRole('button', { name: 'Save casework', exact: true }).click();
    await expect(work(s.office)).toContainText('The saved checklist is ready');
    await page.route(`**/portal/api/applications/${s.application}/next-steps/`, route => route.fulfill({ status: 503, json: { message: 'Fictional private read interruption.' } }));
    await guidance(page).getByRole('button', { name: 'Reload next steps', exact: true }).click(); await expect(guidance(page)).toContainText('could not be loaded');
    await expect(guidance(page)).not.toContainText('Fictional owner handoff'); await page.unroute(`**/portal/api/applications/${s.application}/next-steps/`);
    await guidance(page).getByRole('button', { name: 'Reload next steps', exact: true }).click(); await expect(guidance(page).getByText('Complete', { exact: true })).toBeVisible();
    const registered = await finish(page, s); await json(s.office, s.base + 'casework/', saved.command, staff, 409); expect(await facts(page)).toEqual(registered);
    expect((await post(page, s.base + 'casework/', saved.command)).status()).toBe(403);
    expect((await post(s.office, s.base + 'casework/', saved.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(`/portal/api/applications/${s.application}/next-steps/`, { headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' } })).status()).toBe(403);
    expect(await facts(page)).toEqual(registered); expect(s.errors).toEqual([]); await s.office.close();
});
test('reusable checklist recovery preserves the separate unsaved casework before deliberate student readiness and registration', async ({ page }) => {
    test.setTimeout(150000); const s = await setup(page, true);
    await work(s.office).getByText('Reusable checklists', { exact: true }).click(); await work(s.office).getByRole('button', { name: 'Create preset from draft', exact: true }).click();
    await work(s.office).getByLabel('Preset name', { exact: true }).fill('Fictional independently reusable checklist');
    const saved = await recover(s.office, '**/sis/admissions/checklists/*/', true, 'Save preset');
    expect(JSON.stringify(saved.command)).not.toContain('restricted checklist review'); expect(saved.command.values.items[0]).not.toHaveProperty('status');
    expect((await json(s.office, s.base + 'casework/', undefined, staff)).case.version).toBe(0);
    await expect(work(s.office).getByLabel('Private staff notes', { exact: true })).toHaveValue('Fictional restricted checklist review note.'); expect(await facts(page)).toEqual(s.baseline);
    await work(s.office).getByRole('button', { name: 'Back to checklist draft', exact: true }).click();
    await json(s.office, s.base + 'casework/', { version: 0, claim: 'keep', assignee_id: null, values: {
        office: 'Fictional newer colleague office', work_status: 'open', follow_up_on: '', private_notes: 'Fictional newer private review.',
        next_step: 'Fictional newer colleague next step.', items: [],
    } }, staff);
    await work(s.office).getByLabel('Progress', { exact: true }).selectOption('complete');
    await work(s.office).getByRole('button', { name: 'Save casework', exact: true }).click(); await expect(work(s.office)).toContainText('Your draft is retained');
    await work(s.office).getByRole('button', { name: 'Refresh saved casework', exact: true }).click();
    await expect(work(s.office).getByLabel('Private staff notes', { exact: true })).toHaveValue('Fictional restricted checklist review note.');
    await work(s.office).getByText('Current saved values', { exact: true }).click(); await expect(work(s.office)).toContainText('Fictional newer private review.');
    await work(s.office).getByText('Routing & next steps', { exact: true }).click();
    await work(s.office).getByLabel('Office shown to applicant', { exact: true }).fill('Fictional newer colleague office');
    await work(s.office).getByRole('button', { name: 'Save casework', exact: true }).click();
    await expect(work(s.office)).toContainText('The saved checklist is ready');
    const registered = await finish(page, s); expect(await facts(page)).toEqual(registered); expect(s.errors).toEqual([]); await s.office.close();
});
