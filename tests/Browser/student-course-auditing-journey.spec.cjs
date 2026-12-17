const { test, expect } = require('@playwright/test');
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } }) : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store'); expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    return response.json();
}
async function registerAudit(page) {
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    await page.getByLabel('Enrollment basis', { exact: true }).selectOption('audit');
    const requested = page.waitForRequest(r => new URL(r.url()).pathname === '/portal/api/register/');
    const response = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/register/' && r.request().method() === 'POST');
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true }).click();
    const original = payload(await requested), accepted = await response; expect(accepted.status()).toBe(200);
    expect(original.basis).toBe('audit'); await expect(page.getByRole('dialog')).toBeHidden(); return { original, receipt: await accepted.json() };
}
async function setup(page) {
    const ids = await start(page, '?auditing=1'), registration = await registerAudit(page), before = await facts(page);
    expect(before).toMatchObject({ student_credits: 1, balance_minor: 2500 });
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    return { ids, office, registration, before, base: `/sis/sections/${ids.section}/auditing/` };
}
async function openRules(state) {
    const { office, base } = state; const current = await json(office, base + 'current/', {});
    await office.goto('/admin/workspace/sections/'); await office.getByRole('button', { name: current.section_code, exact: true }).click();
    await recordAction(office, 'Course auditing'); await expect(office.getByLabel('Audit section fee (USD)', { exact: true })).toBeVisible();
}
async function draft(office, fee, self = false) {
    await office.getByLabel('Allow auditing for this section', { exact: true }).check();
    await office.getByLabel('Allow students to request an audit seat', { exact: true }).setChecked(self);
    await office.getByLabel('Audit section fee (USD)', { exact: true }).fill(fee);
}
async function saveRules(state, fee, self = true) {
    const current = await json(state.office, state.base + 'current/', {});
    return json(state.office, state.base + 'save/', { allowed: true, self_service: self, fee_minor: fee, revision: current.revision });
}
async function ownerAudit(page, state, code = 'AU') {
    const record = await json(page, `/portal/api/students/${state.ids.student}/transcript/`, undefined, {});
    expect(record.items).toHaveLength(1); expect(record.items[0]).toMatchObject({ grade_code: code, attempted_milli: 0, completed_milli: 0, counts_gpa: false });
    const ceus = await json(page, `/portal/api/students/${state.ids.student}/transcript/?purpose=continuing_education`, undefined, {}); expect(ceus.items).toEqual([]);
    await page.goto('/portal/student/transcripts/');
    await page.getByRole('button', { name: /^View unofficial record ·/ }).click();
    const row = page.locator('#campus-dialog tbody tr');
    await expect(row).toContainText('Audit');
    await expect(row).toContainText(code);
    await page.goto('/portal/student/grades/'); await expect(page.getByRole('table', { name: 'Your unofficial academic record', exact: true })).toContainText(code);
    await expect(page.getByRole('link', { name: /View current grade details/ })).toHaveCount(0);
}
async function drop(page, late = false) {
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText(late
        ? 'The transcript will show AU/W for this withdrawn audit.'
        : 'Remove this audit from current enrollment');
    const response = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/drop/' && r.request().method() === 'POST');
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    expect((await response).status()).toBe(200); await expect(page.getByRole('dialog')).toBeHidden();
}

test('audit-rule save uncertainty preserves later draft rules and original published fees through audited re-registration', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base, before } = state; await openRules(state); await draft(office, '50.00', true); let writes = 0;
    await office.route('**/auditing/save/', async route => {
        writes++; const response = await route.fetch(); expect(response.status()).toBe(200); await route.abort('failed');
    }, { times: 1 });
    await office.getByRole('button', { name: 'Save audit rules', exact: true }).click(); await expect(office.locator('#drawer-body')).toContainText('The save result is unknown.');
    expect(await facts(page)).toEqual(before); await saveRules(state, 7500, false); const afterLater = await facts(page); expect(afterLater).toEqual(before);
    let reads = 0;
    await office.route('**/auditing/current/', async route => {
        if (++reads === 1) return route.fulfill({ status: 503, json: { error: 'Fictional interrupted current audit-rule read.' } });
        await route.continue();
    });
    await office.getByRole('button', { name: 'Read and compare current audit rules', exact: true }).click(); await office.getByRole('button', { name: 'Retry audit-rule read', exact: true }).click();
    await expect(office.getByRole('region', { name: 'Current saved audit rules', exact: true })).toContainText('75.00 USD');
    await expect(office.getByRole('region', { name: 'Your proposed audit rules', exact: true })).toContainText('50.00 USD');
    await expect(office.locator('#drawer-body')).toContainText('The earlier save result remains unknown.');
    await office.getByRole('button', { name: 'Replace my draft with current rules', exact: true }).click();
    await expect(office.getByLabel('Audit section fee (USD)', { exact: true })).toHaveValue('75.00'); await expect(office.getByRole('button', { name: 'Review offering publication', exact: true })).toBeEnabled();
    await expect(office.locator('#drawer-body')).not.toContainText('Audit rules saved.'); expect(writes).toBe(1); expect(await facts(page)).toEqual(before);
    await office.getByRole('button', { name: 'Review offering publication', exact: true }).click();
    await expect(office.locator('#drawer-title')).toHaveText('Published section details');
    await office.getByRole('button', { name: 'Back to section', exact: true }).click();
    await expect(office.getByLabel('Audit section fee (USD)', { exact: true })).toHaveValue('75.00'); expect(await facts(page)).toEqual(before);
    await ownerAudit(page, state); await drop(page); expect(await facts(page)).toMatchObject({ enrollment_id: null, credit_id: null, balance_minor: 0 });
    const removed = await facts(page);
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    await page.getByLabel('Enrollment basis', { exact: true }).selectOption('audit');
    await expect(page.getByRole('dialog')).toContainText("Review the section's published offering settings before registration.");
    await expect(page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true })).toBeDisabled();
    await page.keyboard.press('Escape'); expect(await facts(page)).toEqual(removed);
    await saveRules(state, 2500, true);
    await registerAudit(page); const registered = await facts(page); expect(registered).toMatchObject({ student_credits: 1, balance_minor: 2500 }); expect(registered.enrollment_id).not.toBe(before.enrollment_id);
    expect(await json(page, '/portal/api/register/', state.registration.original, {}, 200)).toEqual(state.registration.receipt); expect(await facts(page)).toEqual(registered); await ownerAudit(page, state);
    expect((await post(page, base + 'current/', {})).status()).toBe(403);
    const current = await json(office, base + 'current/', {});
    expect((await post(office, base + 'save/', { allowed: false, self_service: false, fee_minor: 0, revision: current.revision }, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await office.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('stale audit-rule save retains its proposal while actual catalog-duty loss clears it and retires an earlier authorized read', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, before } = state; await openRules(state); await draft(office, '0.00', false);
    await saveRules(state, 1500, true); await office.getByRole('button', { name: 'Save audit rules', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Save audit rules', exact: true })).toBeDisabled(); await expect(office.getByLabel('Audit section fee (USD)', { exact: true })).toHaveValue('0.00');
    expect(await facts(page)).toEqual(before); await office.getByRole('button', { name: 'Read and compare current audit rules', exact: true }).click();
    await expect(office.getByRole('region', { name: 'Current saved audit rules', exact: true })).toContainText('15.00 USD');
    await office.getByRole('button', { name: 'Use current version and keep my draft', exact: true }).click(); await office.getByRole('button', { name: 'Save audit rules', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Audit rules saved.'); expect(await facts(page)).toEqual(before); await draft(office, '3.21', true);
    let release, arrived, reads = 0; const gate = new Promise(resolve => { release = resolve; }), held = new Promise(resolve => { arrived = resolve; });
    await office.route('**/auditing/current/', async route => {
        if (++reads !== 1) return route.continue(); const response = await route.fetch(); expect(response.status()).toBe(200); arrived(); await gate; await route.fulfill({ response });
    });
    await office.getByRole('button', { name: 'Read and compare current audit rules', exact: true }).click(); await held;
    await office.getByRole('button', { name: 'Return to my audit draft', exact: true }).click(); await expect(office.getByLabel('Audit section fee (USD)', { exact: true })).toHaveValue('3.21');
    await page.request.post('/fixture/course-auditing-authority/'); await office.getByRole('button', { name: 'Read and compare current audit rules', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    const retired = office.waitForResponse(response => new URL(response.url()).pathname.endsWith('/auditing/current/') && response.status() === 200); release(); await retired; await office.waitForLoadState('networkidle');
    await office.unroute('**/auditing/current/'); await expect(office.locator('#drawer-body input')).toHaveCount(0); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/course-auditing-authority/?restore=1'); await openRules(state);
    await expect(office.getByLabel('Audit section fee (USD)', { exact: true })).toHaveValue('0.00'); await expect(office.getByLabel('Allow students to request an audit seat', { exact: true })).not.toBeChecked();
    await ownerAudit(page, state); expect(await facts(page)).toEqual(before);
});

test('a withdrawn audit retains AU/W, charge and zero-credit exclusions while current published rules permit genuine restoration', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, ids, before } = state;
    const choices = await json(office, `/sis/sections/${ids.section}/students/${ids.student}/grade-choices/`, { enrollment_id: before.enrollment_id }); expect(choices.auditing).toBe(true); expect(choices.items).toEqual([]);
    const ceuBase = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${before.enrollment_id}/earned-ceus/`;
    const ceus = await json(office, ceuBase + 'view/', {}); expect(ceus.can_record).toBe(false);
    const certification = await json(office, `/sis/sections/${ids.section}/grade-certification/`, undefined); expect(certification).toMatchObject({ ready: false, rows: [] });
    expect(await facts(page)).toEqual(before); await page.request.post('/fixture/advance/?phase=withdrawal');
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Drop selected courses', exact: true }).click();
    await page.locator('.registration-drops').getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Review selected drops', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('The transcript will show AU/W for this withdrawn audit.');
    await expect(page.getByRole('dialog')).not.toContainText('with grade W');
    page.once('dialog', dialog => dialog.accept());
    await drop(page, true);
    await expect(page.locator('[data-enrollment-receipt]')).toContainText('The transcript designation is AU/W.');
    const withdrawn = await facts(page); expect(withdrawn).toMatchObject({ enrollment_status: 'W', balance_minor: 2500 }); await ownerAudit(page, state, 'AU/W');
    await openRules(state); await office.getByLabel('Allow auditing for this section', { exact: true }).uncheck(); await office.getByRole('button', { name: 'Save audit rules', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Audit rules saved.'); expect(await facts(page)).toEqual(withdrawn);
    const base = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${before.enrollment_id}/reinstatement/`;
    await json(office, base + 'review/', { reason: 'Fictional withheld restoration while the offering draft differs.' }, staff, 409);
    expect(await facts(page)).toEqual(withdrawn); await saveRules(state, 2500, true);
    const review = await json(office, base + 'review/', { reason: 'Fictional independently verified audit withdrawal restoration.' }); expect(review.can_confirm).toBe(true);
    const receipt = await json(office, base + 'confirm/', review); const restored = await facts(page);
    expect(restored).toMatchObject({ enrollment_id: before.enrollment_id, credit_id: before.credit_id, enrollment_status: before.enrollment_status,
        balance_minor: before.balance_minor, financial_digest: before.financial_digest, persons: before.persons, students: before.students });
    expect(restored.events).toBeGreaterThan(withdrawn.events); await ownerAudit(page, state);
    expect(await json(office, base + 'confirm/', review)).toEqual(receipt); expect(await facts(page)).toEqual(restored);
    expect((await post(page, base + 'review/', { reason: 'Fictional owner refusal.' })).status()).toBe(403);
});
