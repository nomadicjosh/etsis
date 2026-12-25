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
async function setup(page, includeReplacement = true, gradeFloor = false) {
    const ids = await start(page, '?degree_exceptions=1&substitutions=1' + (gradeFloor ? '&substitute_grade_floor=1' : ''));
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
    const courses = [[ids.section, ids.course_code]];
    if (includeReplacement) courses.push([ids.substitute_section, ids.substitute_code]);
    let substituteEnrollment;
    for (const [section, code] of courses) {
        await page.goto('/portal/student/registration/');
        await page.locator('.campus-course-card').filter({ hasText: code }).getByRole('button', { name: 'Review & register', exact: true }).click();
        const accepted = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/register/');
        await page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true }).click();
        const enrollment = (await (await accepted).json()).registrations[0].enrollment_id;
        if (section === ids.substitute_section) substituteEnrollment = enrollment;
        await expect(page.getByRole('dialog')).toBeHidden();
        const gradeBase = `/sis/sections/${section}/`;
        const choices = await json(office, gradeBase + `students/${ids.student}/grade-choices/`, { enrollment_id: enrollment });
        const graded = await json(office, gradeBase + 'final-grades/review/', { student_id: ids.student,
            enrollment_id: enrollment, grade_id: choices.items.find(row => row.code === (
                gradeFloor && section === ids.substitute_section ? 'B' : 'A'
            )).id,
            version: 0, initial_only: true });
        await json(office, gradeBase + 'final-grades/commit/', { student_id: ids.student, review_token: graded.review_token });
        const completionBase = gradeBase + `students/${ids.student}/completion-date/`;
        const completion = await json(office, completionBase + 'review/', { enrollment_id: enrollment,
            completed_on: '2027-08-20', version: 1, reason: 'Fictional verified completed coursework.' });
        await json(office, completionBase + 'commit/', { review_token: completion.review_token });
    }
    return { ids, office, pursuit, base, substituteEnrollment,
        adjustments: base + 'degree-adjustments/', records: base + 'degree-requirements/records/' };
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
    await expect(page.getByRole('region', { name: 'Recorded progress summary', exact: true })).toContainText('Placements using approved substitutions in this group: 1.');
    const evaluation = await json(page, `/portal/api/students/${state.ids.student}/programs/${state.pursuit}/graduation/evaluation/`, { version: 1 }, {});
    expect(evaluation.summary.components[0].groups).toContainEqual(expect.objectContaining({ substitution_placement_count: 1 }));
    expect(evaluation.eligible).toBe(true); expect(JSON.stringify(evaluation)).not.toContain('confidential');
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await page.getByRole('button', { name: 'View recorded evaluation', exact: true }).click();
    const historical = page.getByRole('region', { name: 'Retained academic evaluation', exact: true });
    await expect(historical).toContainText('Placements using approved substitutions in this group: 1.');
    await expect(historical).not.toContainText('confidential');
    await json(office, base + 'graduation/review/', { action: 'confer', request: {}, reason }, staff, 422);
    await json(office, adjustments + 'commit/', approval); await json(office, records + 'confirm/', recorded);
    expect(await facts(page)).toEqual(final);
    expect((await json(page, academicPath, undefined, {})).items).toEqual(academic.items);
    expect((await post(page, adjustments + 'commit/', approval)).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('an approved substitute must meet the retained card grade floor', async ({ page }) => {
    const state = await setup(page, true, true);
    const { ids, office, base, pursuit, substituteEnrollment } = state;
    await substitute(state);
    await recover(state, '**/degree-adjustments/commit/', 'Approve reviewed exception');
    const progress = `/portal/api/students/${ids.student}/programs/${pursuit}/degree-progress/`;
    const excluded = await json(page, progress, {}, {});
    expect(excluded.allocation.outcome).toBe('infeasible');
    expect(excluded.gpa.cumulative).toMatchObject({ ready: true, credits_milli: 6000, quality_points_milli: 21000 });
    expect(excluded.records.find(row => row.course_code === ids.substitute_code).recorded_earned_milli).toBe(3000);
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.locator('summary').filter({ hasText: 'Course-group details' }).click();
    await page.locator('summary').filter({ hasText: 'Named-course review' }).click();
    await expect(page.getByText(/Cumulative GPA uses institutional work only. 6 GPA credits · 21 quality points/)).toBeVisible();
    const named = page.getByRole('region', { name: 'Named-course review table' });
    const required = (await json(office, state.adjustments)).courses.find(row => row.course_id === ids.required_course);
    const target = named.getByRole('row').filter({ has: page.getByRole('rowheader').filter({ hasText: required.title }) });
    await target.locator('summary').filter({ hasText: '1 matching attempt' }).click();
    const plan = target.getByRole('link', { name: 'Plan registration for ' + required.code, exact: true });
    await expect(plan).toHaveAttribute('href', '/portal/student/registration/?course=' + ids.required_course);
    await expect(target).toContainText('Check the minimum grade and any repeat rules');
    await expect(target.getByRole('link', { name: 'Plan registration for ' + ids.substitute_code })).toHaveCount(0);
    await expect(target).toContainText('This retained grade does not meet any applicable requirement card’s minimum.');
    await expect(target).toContainText('The registrar approved this course as a substitute. The eligibility checks above still apply.');
    const review = await json(office, state.records + 'review/', { reason });
    await json(office, state.records + 'confirm/', review);
    const retainedPath = progress.replace('degree-progress/', `degree-progress-records/${review.operation_id}/`);
    const original = await json(page, retainedPath, undefined, {});
    const failedCheck = { approval_check_reasons: { substitution: { requirement_grade_insufficient: 1 } } };
    expect(original.summary.components[0].groups).toContainEqual(expect.objectContaining(failedCheck));
    const decision = await json(office, base + 'graduation/review/', { action: 'eligibility', request: {
        proposal: { title: 'Fictional grade threshold certificate', awarded_on: '2027-08-20',
            term_id: ids.term, honors: '' }, attested: true, history_acknowledged: true }, reason });
    expect(decision.summary.eligible).toBe(false);
    await json(office, base + 'graduation/confirm/', decision);
    const evaluationPath = progress.replace('degree-progress/', 'graduation/evaluation/');
    const prior = await json(page, evaluationPath, { version: 1 }, {});
    expect(prior.summary.components[0].groups).toContainEqual(expect.objectContaining(failedCheck));
    // Only the audit frozen with the evaluation names the completed substitute, with the grade it had then.
    const { explanations, ...withoutAudit } = prior.summary;
    expect(JSON.stringify(withoutAudit)).not.toContain(ids.substitute_code);
    expect(explanations.status).toBe('recorded');
    expect(explanations.components[0].report.groups[0].rows.find(row => row.course_code === ids.substitute_code))
        .toMatchObject({ grade: 'B', status: 'not_counted', explanation: { code: 'grade_below_minimum' } });
    const before = await facts(page);
    const gradeBase = `/sis/sections/${ids.substitute_section}/`;
    const choices = await json(office, gradeBase + `students/${ids.student}/grade-choices/`, { enrollment_id: substituteEnrollment });
    const correction = await json(office, gradeBase + 'final-grades/review/', {
        student_id: ids.student, enrollment_id: substituteEnrollment, version: choices.current_version,
        grade_id: choices.items.find(row => row.code === 'A').id, reason: 'Fictional verified grade correction.',
    });
    await json(office, gradeBase + 'final-grades/commit/', { student_id: ids.student, review_token: correction.review_token });
    expect((await json(office, base + 'degree-requirements/combined/', {})).outcome).toBe('feasible');
    const corrected = await json(page, progress, {}, {});
    expect(corrected.allocation.outcome).toBe('feasible');
    expect(corrected.gpa.cumulative).toMatchObject({ ready: true, credits_milli: 6000, quality_points_milli: 24000 });
    expect(corrected.allocation.groups.flatMap(group => group.course_review ?? [])
        .find(row => row.approved_alternative)).not.toHaveProperty('catalog_url');
    expect(corrected.records.find(row => row.course_code === ids.substitute_code).recorded_earned_milli).toBe(3000);
    expect(await json(page, retainedPath, undefined, {})).toEqual(original);
    expect(await json(page, evaluationPath, { version: 1 }, {})).toEqual(prior);
    await json(office, base + 'graduation/review/', { action: 'confer', request: {}, reason }, staff, 422);
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Recorded reviews ·/ }).click();
    await page.getByRole('button', { name: /^Open review ·/ }).click();
    const summary = page.getByRole('region', { name: 'Recorded progress summary', exact: true });
    await summary.locator('summary').filter({ hasText: 'Why approved coursework' }).press('Enter');
    await expect(summary).toContainText('6 GPA credits · 21 quality points');
    await expect(summary).not.toContainText('6 GPA credits · 24 quality points');
    await expect(summary.getByText(/Approved substitute course · This retained grade does not meet .*Matching checks: 1/)).toBeVisible();
    await expect(summary).not.toContainText('Placements using approved substitutions');
    expect(identity(await facts(page))).toEqual(identity(before));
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

test('a student can plan and register the approved alternative before taking it', async ({ page }) => {
    test.setTimeout(120000);
    const state = await setup(page, false);
    const { ids, office, pursuit, adjustments } = state;
    const before = await facts(page);
    const progress = `/portal/api/students/${ids.student}/programs/${pursuit}/degree-progress/`;
    const named = data => data.allocation.groups.flatMap(group => group.course_review || []);
    expect(named(await json(page, progress, {}, {})).some(row => row.approved_alternative)).toBe(false);

    await substitute(state);
    const approved = await recover(state, '**/degree-adjustments/commit/', 'Approve reviewed exception');
    const data = await json(page, progress, {}, {});
    const alternative = named(data).find(row => row.approved_alternative)?.approved_alternative;
    expect(alternative).toEqual({
        course_code: ids.substitute_code,
        course_title: expect.any(String),
        catalog_url: '/portal/courses/?course=' + ids.substitute_course,
    });
    expect(JSON.stringify(data)).not.toContain(ids.substitute_version);
    expect(JSON.stringify(data)).not.toContain(reason);
    expect(identity(await facts(page))).toEqual(identity(before));

    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.getByText('Course-group details', { exact: true }).press('Enter');
    await page.getByText('Named-course review', { exact: true }).press('Enter');
    const namedCourses = page.getByRole('region', { name: 'Named-course review table' });
    const label = `Approved alternative: ${alternative.course_code} · ${alternative.course_title}`;
    await expect(namedCourses.getByText(label, { exact: true })).toBeVisible();
    const plan = namedCourses.getByRole('link', { name: 'Plan registration for ' + ids.substitute_code, exact: true });
    await expect(plan).toHaveAttribute('href', '/portal/student/registration/?course=' + ids.substitute_course);
    await plan.press('Enter');
    const section = page.locator('.campus-course-card').filter({ hasText: ids.substitute_code });
    await expect(section).toHaveCount(1);
    await section.getByRole('button', { name: 'Review & register', exact: true }).click();
    const accepted = page.waitForResponse(r => new URL(r.url()).pathname === '/portal/api/register/');
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true }).click();
    const response = await accepted;
    expect(response.status()).toBe(200);
    expect((await response.json()).section_id).toBe(ids.substitute_section);
    const registered = await facts(page);
    expect(registered.balance_minor).toBe(before.balance_minor + 10000);
    const registeredAlternative = named(await json(page, progress, {}, {})).find(row => row.approved_alternative);
    expect(registeredAlternative.approved_alternative).not.toHaveProperty('catalog_url');

    await revoke(state);
    await recover(state, '**/degree-adjustments/commit/', 'Revoke reviewed exception');
    expect(named(await json(page, progress, {}, {})).some(row => row.approved_alternative)).toBe(false);
    const revoked = await facts(page);
    expect(identity(revoked)).toEqual(identity(registered));
    await json(office, adjustments + 'commit/', approved);
    expect(await facts(page)).toEqual(revoked);
});
