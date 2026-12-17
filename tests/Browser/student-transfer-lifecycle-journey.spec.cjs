const { test, expect } = require('@playwright/test');
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const button = (page, name) => page.getByRole('button', { name, exact: true });
const reason = 'Fictional confidential reviewed transfer evidence.';
const identity = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id,
    credit: f.credit_id, account: f.account_id, balance: f.balance_minor, financial: f.financial_digest });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page) {
    const ids = await start(page, '?transfer=1&transfer_lifecycle=1');
    await page.goto('/portal/student/registration/');
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    const equivalency = await json(office, `/sis/ui/transfer/equivalencies/${ids.equivalency}/`);
    const publications = await json(office, `/sis/transfer-equivalencies/${ids.equivalency}/course-versions/`, {});
    const original = { operation_id: publications.operation_id, student_id: ids.student, equivalency_id: ids.equivalency,
        institution_id: ids.institution, term_id: ids.term, course_version_id: ids.course_version,
        assignment_id: ids.target_pursuit, revision: equivalency.revision, completed_on: '2027-08-09', grade_rank: 3 };
    const opening = await json(office, '/sis/transfer-awards/', original, staff, 201);
    const awards = await json(office, `/sis/ui/transfer/equivalencies/${ids.equivalency}/awards/`, {});
    const award = awards.items.find(row => row.credit_id === opening.credit_id);
    expect(award).toBeTruthy();
    return { ids, office, award, original, opening,
        base: `/sis/students/${ids.student}/transfer-awards/${award.id}/` };
}
async function open(state) {
    const { office } = state; await office.goto('/admin/workspace/institutions/');
    await button(office, 'Fictional Sending College').click();
    await button(office, 'Open external course').click(); await button(office, 'Review equivalency').click();
    await button(office, 'Review award').click();
}
async function findCorrection(state, rows) {
    await open(state);
    const { office } = state;
    await office.getByText('Find an original transfer correction', { exact: true }).click();
    for (const [operation, expected, current] of rows) {
        await office.getByLabel('Original confirmation reference', { exact: true }).fill(operation.toLowerCase());
        await button(office, 'Check saved correction').press('Enter');
        const result = office.locator('details').filter({ hasText: 'Find an original transfer correction' }).getByRole('status').first();
        await expect(result).toBeFocused();
        await expect(result).toContainText(operation);
        await expect(result).toContainText(expected);
        await expect(result).not.toContainText(reason);
        if (current) {
            const comparison = office.getByRole('region', { name: 'Latest transfer award facts', exact: true });
            await office.route('**' + state.base, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
            await button(office, 'Compare with the current transfer award').press('Enter');
            await expect(comparison.getByRole('alert')).toContainText('Try the comparison again.');
            await expect(result).toContainText(expected);
            const response = office.waitForResponse(response => response.url().endsWith(state.base));
            await button(office, 'Compare with the current transfer award').press('Enter');
            const fresh = await response;
            expect(fresh.status()).toBe(200);
            expect(fresh.headers()['cache-control']).toContain('no-store');
            await expect(comparison.getByRole('heading')).toBeFocused();
            await expect(comparison).toContainText(current);
            await expect(comparison).not.toContainText(expected);
            await expect(result).toContainText(expected);
        }
    }
}
async function review(state, action, credits = '3', grade = 'B') {
    const { office } = state;
    await recordAction(office, { void: 'Void this award', reinstate: 'Reinstate this award', amend: 'Correct credits or grade' }[action]);
    if (action !== 'void') {
        await office.getByLabel('Credits awarded', { exact: false }).fill(credits);
        await office.getByLabel('Awarded grade code', { exact: false }).fill(grade);
    }
    await office.getByLabel('Registrar reason', { exact: false }).fill(reason);
    await office.getByRole('textbox', { name: 'Effective date', exact: true }).fill('2027-08-10');
    await button(office, 'Review proposed correction').click();
    await expect(button(office, 'Confirm academic correction')).toBeVisible();
}
async function recover(state, path = 'confirm/', readFailure = false) {
    const { office, base } = state;
    let original, receipt, count = 0, interruptRead = false;
    if (readFailure) await office.route('**' + base, async route => {
        if (interruptRead) { interruptRead = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current transfer read.' } }); }
        await route.continue();
    });
    await office.route('**' + base + path, async route => {
        const command = payload(route.request());
        if (++count === 1) {
            original = command; const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
            if (!readFailure) return route.abort('failed');
            interruptRead = true; return route.fulfill({ response });
        }
        expect(command).toEqual(original); await route.continue();
    });
    await button(office, path === 'confirm/' ? 'Confirm academic correction' : 'Confirm details').click();
    const retry = button(office, 'Retry original confirmation');
    await expect(retry).toBeEnabled(); await expect(button(office, 'Review current award')).toBeDisabled();
    await office.keyboard.press('Escape'); await button(office, 'Close record').click();
    await expect(office.locator('#record-drawer')).toBeVisible();
    if (path === 'confirm/') {
        await retry.focus(); await office.keyboard.press('Enter');
    } else {
        const response = office.waitForResponse(r => r.url().endsWith(base + 'corrections/' + receipt.operation_id + '/'));
        await button(office, 'Check saved correction').press('Enter');
        const saved = await response;
        expect(saved.status()).toBe(200);
        expect(saved.headers()['cache-control']).toContain('no-store');
        expect((await saved.json()).operation_id).toBe(receipt.operation_id);
    }
    await expect(retry).toHaveCount(0);
    await expect(office.locator('#drawer-body')).toContainText(path === 'confirm/' ? 'Saved ' : 'Current award');
    await office.unroute('**' + base + path); if (readFailure) await office.unroute('**' + base);
    expect(count).toBe(path === 'confirm/' ? 2 : 1); return { original, receipt };
}
async function registration(page, state, index, confirm = true) {
    await page.goto('/portal/student/registration/');
    const row = state.ids.follow_sections[index];
    await page.locator('.campus-course-card').filter({ hasText: row.course_code })
        .getByRole('button', { name: 'Review & register', exact: true }).click();
    await page.getByLabel('Program pursuit for this registration', { exact: true }).selectOption(state.ids.target_pursuit);
    await expect(button(page, 'Confirm registration')).toBeEnabled();
    if (confirm) {
        await button(page, 'Confirm registration').click(); await expect(page.getByRole('dialog')).toBeHidden();
    }
}
async function prerequisites(page, state, index, expected) {
    const data = await json(page, '/portal/api/registration/review/', { student_id: state.ids.student,
        section_id: state.ids.follow_sections[index].id, assignment_id: state.ids.target_pursuit }, {});
    expect(data.students[0].prerequisites.status).toBe(expected);
}
async function ownerRecord(page, state, grade) {
    const data = await json(page, `/portal/api/students/${state.ids.student}/transcript/`, undefined, {});
    const row = data.items.find(item => item.id === state.opening.credit_id);
    expect(row).toMatchObject({ grade_code: grade });
    expect(JSON.stringify(data)).not.toMatch(/confidential|actor_id|review_token/);
    return row;
}

test('transfer void and reinstatement change future prerequisite decisions while existing registrations and charges retain their lineage', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base } = state;
    await ownerRecord(page, state, 'B'); await prerequisites(page, state, 0, 'met');
    await registration(page, state, 0); const registered = await facts(page);
    expect(registered).toMatchObject({ student_credits: 2, balance_minor: 10000 });
    await registration(page, state, 1, false);
    await open(state); await review(state, 'void'); const voided = await recover(state);
    const afterVoid = await facts(page); expect(identity(afterVoid)).toEqual(identity(registered));
    const current = await json(office, base);
    expect(current.credit).toMatchObject({ id: state.opening.credit_id, status: 'V', attempted_milli: 0, completed_milli: 0, grade_points_milli: 0 });
    await ownerRecord(page, state, 'Voided'); await prerequisites(page, state, 1, 'missing');
    const rejected = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/register/');
    await button(page, 'Confirm registration').click(); expect([409, 422]).toContain((await rejected).status());
    expect(await facts(page)).toEqual(afterVoid);
    await open(state); await review(state, 'reinstate'); const restored = await recover(state, 'confirm/', true);
    expect(identity(await facts(page))).toEqual(identity(registered));
    await ownerRecord(page, state, 'B'); await prerequisites(page, state, 1, 'met');
    await registration(page, state, 1); const second = await facts(page);
    expect(second).toMatchObject({ student_credits: 3, balance_minor: 20000, enrollment_id: registered.enrollment_id,
        credit_id: registered.credit_id });
    await open(state); await review(state, 'void'); const later = await recover(state);
    const final = await facts(page); expect(identity(final)).toEqual(identity(second)); await ownerRecord(page, state, 'Voided');
    for (const accepted of [voided, restored, later]) expect(await json(office, base + 'confirm/', accepted.original)).toEqual(accepted.receipt);
    expect(await json(office, '/sis/transfer-awards/', state.original, staff, 201)).toEqual(state.opening);
    expect(await facts(page)).toEqual(final);
    await findCorrection(state, [[voided.receipt.operation_id, 'Award voided'], [restored.receipt.operation_id, 'Award reinstated']]);
    await expect(office.getByRole('region', { name: 'Current transfer award' })).toContainText('Voided');
    expect(await facts(page)).toEqual(final);
    const history = await json(office, base + 'history/', {});
    expect(history.items.map(row => row.action)).toEqual(['void', 'reinstate', 'void']);
    expect(history).toMatchObject({ student_id: state.ids.student, award_id: state.award.id, after: null });
    const drawer = office.locator('#drawer-body');
    for (const [label, expected] of [
        ['Correction history', 'Before this decision'],
        ['Academic history', 'Award reinstated'],
        ['Course definition history', 'Original award'],
    ]) {
        await recordAction(office, label);
        await expect(drawer).toContainText(expected);
        if (label === 'Correction history') await expect(drawer.locator('.private-text')).toHaveCount(3);
        else await expect(drawer).not.toContainText(reason);
        await button(office, 'Back to award').press('Enter');
    }
    expect(await facts(page)).toEqual(final);
    expect((await post(page, base + 'confirm/', restored.original)).status()).toBe(403);
    expect((await post(office, base + 'confirm/', restored.original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('transfer source correction stales an unfinished credit review and revoked authority clears it before fresh recovery preserves later dates', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base } = state;
    await open(state); await review(state, 'amend', '1.5', 'A');
    const source = await json(office, base + 'source-period/review/', { version: 0, academic_on: '2027-08-01',
        completed_on: '2027-08-08', term_id: state.ids.term, effective_on: '2027-08-10', reason: 'Fictional earlier source evidence.' });
    const sourceCommand = { review_token: source.review_token };
    const sourceReceipt = await json(office, base + 'source-period/commit/', sourceCommand);
    const before = await facts(page);
    await button(office, 'Confirm academic correction').click(); await expect(button(office, 'Confirm academic correction')).toBeDisabled();
    expect(await facts(page)).toEqual(before);
    await button(office, 'Change correction').click();
    await expect(office.getByLabel('Credits awarded', { exact: false })).toHaveValue('1.5');
    await expect(office.getByLabel('Registrar reason', { exact: false })).toHaveValue(reason);
    await button(office, 'Review proposed correction').click();
    await expect(button(office, 'Confirm academic correction')).toBeVisible();
    await page.request.post('/fixture/transfer-authority/');
    await button(office, 'Confirm academic correction').click();
    await expect(office.locator('#drawer-body')).toContainText('Private review details have been cleared.');
    await expect(office.locator('#drawer-body')).not.toContainText(reason); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/transfer-authority/?restore=1');
    await open(state); await review(state, 'amend', '1.5', 'A'); const corrected = await recover(state, 'confirm/', true);
    await button(office, 'Review current award').click(); await button(office, 'Academic details').click();
    await office.getByRole('textbox', { name: 'External completion date', exact: true }).fill('2027-08-07');
    await office.getByRole('textbox', { name: 'Reason and source evidence', exact: true }).fill(reason);
    await button(office, 'Review details').click(); const dated = await recover(state, 'source-period/commit/');
    const current = await json(office, base); expect(current).toMatchObject({ completed_on: '2027-08-07', academic_on: '2027-08-01',
        grade_code: 'A', credit: { id: state.opening.credit_id, completed_milli: 1500 } });
    const final = await facts(page); expect(identity(final)).toEqual(identity(before));
    await ownerRecord(page, state, 'A');
    await page.goto('/portal/student/progress/');
    const programs = await json(page, `/portal/api/students/${state.ids.student}/degree-programs/`, {}, {});
    const target = programs.items.find(row => row.id === state.ids.target_pursuit);
    await button(page, `Review progress · ${target.program_code} · ${target.term_code}`).click();
    await expect(page.locator('main')).toContainText('Recorded grade: A · 4 grade points');
    await expect(page.locator('main')).not.toContainText(reason);
    await findCorrection(state, [[sourceReceipt.operation_id, '2027-08-08', '2027-08-07'], [corrected.receipt.operation_id, '1.5'],
        [dated.receipt.operation_id, '2027-08-07']]);
    await json(page, base + 'corrections/' + dated.receipt.operation_id + '/', undefined, {}, 403);
    expect(await json(office, base + 'confirm/', corrected.original)).toEqual(corrected.receipt);
    expect(await json(office, base + 'source-period/commit/', sourceCommand)).toEqual(sourceReceipt);
    expect(await json(office, base + 'source-period/commit/', dated.original)).toEqual(dated.receipt);
    expect(await facts(page)).toEqual(final);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
