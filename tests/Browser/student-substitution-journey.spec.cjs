const { test, expect } = require('@playwright/test');
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const studio = page => page.locator('dialog.degree-audit-studio');
const notice = page => studio(page).getByRole('region', { name: 'Student directory privacy', exact: true });
const button = (page, name) => studio(page).getByRole('button', { name, exact: true });
const reason = 'Fictional confidential reviewed substitution evidence.';
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const identity = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id,
    credit: f.credit_id, balance: f.balance_minor, financial: f.financial_digest });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page) {
    const ids = await start(page, '?degree_exceptions=1&substitutions=1');
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    const pursuit = (await json(office, `/sis/students/${ids.student}/programs/`, {})).items[0].id;
    const base = `/sis/students/${ids.student}/programs/${pursuit}/`;
    const assignment = await json(office, base + 'degree-requirements/review/', { template_id: ids.degree,
        requirements_version_id: ids.requirements_version, pursuit_started_on: '2027-08-20', reason: 'Fictional assigned substitution curriculum.' });
    await json(office, base + 'degree-requirements/assign/', { review_token: assignment.review_token });
    for (const [section, code] of [[ids.section, ids.course_code], [ids.substitute_section, ids.substitute_code]]) {
        await page.goto('/portal/student/registration/');
        await page.locator('.campus-course-card').filter({ hasText: code }).getByRole('button', { name: 'Review & register', exact: true }).click();
        const accepted = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/register/');
        await page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true }).click();
        const enrollment = (await (await accepted).json()).enrollment_id;
        await expect(page.getByRole('dialog')).toBeHidden();
        const gradeBase = `/sis/sections/${section}/`;
        const choices = await json(office, gradeBase + `students/${ids.student}/grade-choices/`, {});
        const graded = await json(office, gradeBase + 'final-grades/review/', { student_id: ids.student,
            enrollment_id: enrollment || choices.enrollment_id, grade_id: choices.items.find(row => row.code === 'A').id,
            version: 0, initial_only: true });
        await json(office, gradeBase + 'final-grades/commit/', { student_id: ids.student, review_token: graded.review_token });
        const completionBase = gradeBase + `students/${ids.student}/completion-date/`;
        const completion = await json(office, completionBase + 'review/', { enrollment_id: enrollment || choices.enrollment_id,
            completed_on: '2027-08-20', version: 1, reason: 'Fictional verified completed coursework.' });
        await json(office, completionBase + 'commit/', { review_token: completion.review_token });
    }
    return { ids, office, pursuit, base, adjustments: base + 'degree-adjustments/', records: base + 'degree-requirements/records/' };
}
async function requirements(state) {
    const { office } = state; await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional'); await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(office, 'Degree requirements');
    await expect(notice(office)).toContainText('Fictional Browser Student');
    await expect(notice(office)).toContainText('FERPA directory restriction recorded');
}
async function exceptions(state) { await requirements(state); await button(state.office, 'Student exceptions').click(); }
async function substitute(state) {
    const { office, ids } = state; await exceptions(state);
    const view = await json(office, state.adjustments), required = view.courses.find(row => row.course_id === ids.required_course);
    await button(office, 'Approve an exception').click(); await button(office, 'Course substitution').click();
    await button(office, `${required.code} · ${required.title}`).click();
    await studio(office).getByLabel('Replacement course search', { exact: true }).fill(ids.substitute_code);
    const searched = office.waitForResponse(r => new URL(r.url()).pathname === state.adjustments + 'replacement-courses/');
    await studio(office).getByLabel('Replacement course search', { exact: true }).locator('xpath=ancestor::form')
        .getByRole('button', { name: 'Search', exact: true }).click();
    await searched;
    await expect(studio(office).locator('details.audit-source-card > summary')).toHaveCount(1);
    const versions = office.waitForResponse(r => new URL(r.url()).pathname === state.adjustments
        + `replacement-courses/${ids.substitute_course}/versions/`);
    await studio(office).locator('.audit-source-card > summary').filter({ hasText: ids.substitute_code }).click();
    const publications = await (await versions).json();
    const publication = publications.items.find(row => row.version_id === ids.substitute_version);
    expect(publication, JSON.stringify(publications)).toBeTruthy();
    await button(office, `Select replacement version ${publication.version}`).click();
    await studio(office).getByLabel('Reason for student exception', { exact: true }).fill(reason);
    await button(office, 'Review exception').click(); await expect(button(office, 'Approve reviewed exception')).toBeVisible();
}
async function recover(state, path, label, currentPath) {
    const { office } = state; let original, count = 0, failedRead = false;
    if (currentPath) await office.route(currentPath, async route => {
        if (failedRead) { failedRead = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current review.' } }); }
        await route.continue();
    });
    await office.route(path, async route => {
        const data = payload(route.request());
        if (++count === 1) {
            original = data; const response = await route.fetch(); expect(response.status()).toBe(200);
            if (!currentPath) return route.abort('failed');
            failedRead = true; return route.fulfill({ response });
        }
        expect(data).toEqual(original); await route.continue();
    });
    await button(office, label).click(); const retry = button(office, 'Retry original request');
    await expect(retry).toBeEnabled(); await expect(notice(office)).toContainText('FERPA directory restriction recorded');
    await office.keyboard.press('Escape'); await expect(studio(office)).toBeVisible();
    await retry.focus(); await office.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    await expect(notice(office)).toContainText('Fictional Browser Student');
    await office.unroute(path); if (currentPath) await office.unroute(currentPath);
    expect(count).toBe(2); return original;
}
async function revoke(state) {
    const { office } = state;
    await studio(office).getByRole('article').filter({ hasText: 'Course substitution' })
        .getByRole('button', { name: 'Review revocation', exact: true }).click();
    await studio(office).getByLabel('Reason for revocation', { exact: true }).fill('Fictional confidential restoration of the named requirement.');
    await button(office, 'Prepare revocation').click(); await expect(button(office, 'Revoke reviewed exception')).toBeVisible();
}

test('a reviewed substitute supports retained progress and eligibility while later revocation preserves earned work and original evaluations', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, base, adjustments, records } = state;
    const before = await facts(page); expect(before).toMatchObject({ student_credits: 2, balance_minor: 20000 });
    const academicPath = `/portal/api/students/${state.ids.student}/transcript/`;
    const academic = await json(page, academicPath, undefined, {});
    expect(academic.items.map(row => row.course_code).sort()).toEqual([state.ids.course_code, state.ids.substitute_code].sort());
    expect(academic.items.every(row => row.grade_code === 'A' && row.completed_milli === 3000)).toBe(true);
    expect((await json(office, base + 'degree-requirements/combined/', {})).outcome).toBe('infeasible');
    await substitute(state); const approval = await recover(state, '**/degree-adjustments/commit/', 'Approve reviewed exception');
    expect(identity(await facts(page))).toEqual(identity(before));
    expect((await json(office, base + 'degree-requirements/combined/', {})).outcome).toBe('feasible');
    await requirements(state); await button(office, 'Recorded progress reviews').click();
    await button(office, 'Record a new progress review').click();
    await studio(office).getByLabel('Reason for recording this review', { exact: true }).fill(reason);
    await button(office, 'Review progress to record').click();
    const recorded = await recover(state, '**/degree-requirements/records/confirm/', 'Confirm recorded progress');
    const retained = await json(office, records + recorded.operation_id + '/');
    const eligible = await json(office, base + 'graduation/review/', { action: 'eligibility', request: {
        proposal: { title: 'Fictional supported substitution certificate', awarded_on: '2027-08-20',
            term_id: state.ids.term, honors: '' }, attested: true, history_acknowledged: true }, reason });
    await json(office, base + 'graduation/confirm/', eligible); expect(eligible.summary.eligible).toBe(true);
    await exceptions(state); await revoke(state);
    await recover(state, '**/degree-adjustments/commit/', 'Revoke reviewed exception', '**/degree-adjustments/');
    const final = await facts(page); expect(identity(final)).toEqual(identity(before));
    expect((await json(office, base + 'degree-requirements/combined/', {})).outcome).toBe('infeasible');
    expect(await json(office, records + recorded.operation_id + '/')).toEqual(retained);
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Recorded reviews ·/ }).click();
    await page.getByRole('button', { name: /^Open review ·/ }).click();
    await expect(page.getByRole('region', { name: 'Recorded progress summary', exact: true })).toContainText('A complete course-group placement was found.');
    const evaluation = await json(page, `/portal/api/students/${state.ids.student}/programs/${state.pursuit}/graduation/evaluation/`, { version: 1 }, {});
    expect(evaluation.eligible).toBe(true); expect(JSON.stringify(evaluation)).not.toContain('confidential');
    await json(office, base + 'graduation/review/', { action: 'confer', request: {}, reason }, staff, 422);
    await json(office, adjustments + 'commit/', approval); await json(office, records + 'confirm/', recorded);
    expect(await facts(page)).toEqual(final);
    expect((await json(page, academicPath, undefined, {})).items).toEqual(academic.items);
    expect((await post(page, adjustments + 'commit/', approval)).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('revoked substitution authority clears the named privacy context and a competing decision requires a fresh retained revocation', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, adjustments } = state;
    await substitute(state); const before = await facts(page);
    await page.request.post('/fixture/degree-exception-authority/');
    await button(office, 'Approve reviewed exception').click();
    await expect(studio(office)).toContainText('Private workflow details have been cleared');
    await expect(studio(office)).not.toContainText(reason); await expect(notice(office)).not.toContainText('Fictional Browser Student');
    expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/degree-exception-authority/?restore=1');
    await substitute(state); const approval = await recover(state, '**/degree-adjustments/commit/', 'Approve reviewed exception', '**/degree-adjustments/');
    await revoke(state);
    const current = await json(office, adjustments);
    const other = await json(office, adjustments + 'review/', { definition: { kind: 'minimum', group_id: null,
        minimum: 'min_credits_milli', required_milli: 5000 }, reason });
    await json(office, adjustments + 'commit/', { review_token: other.review_token }); const competing = await facts(page);
    await button(office, 'Revoke reviewed exception').click(); await expect(button(office, 'Revoke reviewed exception')).toBeDisabled();
    expect(await facts(page)).toEqual(competing);
    await button(office, 'Change review').click();
    await expect(studio(office).getByLabel('Reason for revocation', { exact: true })).toHaveValue('Fictional confidential restoration of the named requirement.');
    await button(office, 'Prepare revocation').click();
    const revoked = await recover(state, '**/degree-adjustments/commit/', 'Revoke reviewed exception');
    const final = await facts(page); expect(identity(final)).toEqual(identity(before));
    await json(office, adjustments + 'commit/', approval); await json(office, adjustments + 'commit/', revoked);
    expect(await facts(page)).toEqual(final);
    expect((await post(office, adjustments + 'commit/', revoked, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await json(office, adjustments)).items.some(row => row.definition.kind === 'substitution')).toBe(false);
    expect(current.items.some(row => row.definition.kind === 'substitution')).toBe(true);
});
