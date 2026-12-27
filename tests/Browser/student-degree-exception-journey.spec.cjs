const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const studio = page => page.locator('dialog.degree-audit-studio');
const payload = request => JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
const preserved = f => ({ persons: f.persons, students: f.students, enrollment: f.enrollment_id,
    credit: f.credit_id, balance: f.balance_minor, financial: f.financial_digest });
async function json(page, path, data, headers = staff, status = 200) {
    const response = data === undefined ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status); expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined(); return response.json();
}
async function setup(page, extra = '') {
    const ids = await start(page, '?degree_exceptions=1' + extra); await page.clock.setFixedTime(new Date('2027-08-20T17:00:00Z'));
    await page.goto('/portal/student/');
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff); await office.goto('/admin/');
    await office.clock.setFixedTime(new Date('2027-08-20T17:00:00Z'));
    const pursuit = (await json(office, `/sis/students/${ids.student}/programs/`, {})).items[0].id;
    const base = `/sis/students/${ids.student}/programs/${pursuit}/`, records = base + 'degree-requirements/records/';
    const assigned = await json(office, base + 'degree-requirements/review/', { template_id: ids.degree,
        requirements_version_id: ids.requirements_version, pursuit_started_on: '2027-08-20', reason: 'Fictional retained degree assignment.' });
    await json(office, base + 'degree-requirements/assign/', { review_token: assigned.review_token });
    await register(page); const registered = await facts(page), gradeBase = `/sis/sections/${ids.section}/`;
    const choices = await json(office, gradeBase + `students/${ids.student}/grade-choices/`, { enrollment_id: registered.enrollment_id });
    const graded = await json(office, gradeBase + 'final-grades/review/', { student_id: ids.student,
        enrollment_id: registered.enrollment_id, grade_id: choices.items.find(item => item.code === 'A').id, version: 0, initial_only: true });
    await json(office, gradeBase + 'final-grades/commit/', { student_id: ids.student, review_token: graded.review_token });
    const completionBase = gradeBase + `students/${ids.student}/completion-date/`;
    const completion = await json(office, completionBase + 'review/', { enrollment_id: registered.enrollment_id,
        completed_on: '2027-08-20', version: 1, reason: 'Fictional verified independent actual completion.' });
    await json(office, completionBase + 'commit/', { review_token: completion.review_token });
    return { ids, office, pursuit, base, records, adjustments: base + 'degree-adjustments/', registered };
}
async function requirements(state) {
    const { office } = state; await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Fictional'); await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(office, 'Degree requirements');
}
async function exceptions(state) {
    await requirements(state); await studio(state.office).getByRole('button', { name: 'Student exceptions', exact: true }).click();
}

test('temporary degree testing follows the selected student directory restriction without saving a result', async ({ page }) => {
    test.setTimeout(120000);
    const ids = await start(page, '?degree_exceptions=1&degree_trials=1');
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    const before = await facts(page);

    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await office.goto('/admin/workspace/programs/');
    const pursuits = await json(office, '/sis/students/' + ids.student + '/programs/', {});
    expect(pursuits.student_id).toBe(ids.student);
    const [pursuit] = pursuits.items;
    await office.getByRole('button', { name: pursuit.program_title, exact: true }).click();
    await office.getByRole('button', { name: 'Degree audit requirements', exact: true }).click();
    await studio(office).getByRole('button', { name: /^Edit .* requirements$/ }).first().click();
    await studio(office).getByRole('button', { name: 'Test with a student', exact: true }).click();
    const lookup = studio(office).getByLabel('Find a student by name or assigned ID', { exact: true });
    await lookup.fill('Browser Student');
    await lookup.press('Enter');
    const notice = studio(office).getByRole('region', { name: 'Student directory privacy', exact: true });
    await studio(office).getByRole('button', { name: /^Fictional Browser Student · / }).click();
    await expect(notice).toHaveCount(0);
    await studio(office).getByRole('button', {
        name: [pursuit.program_title, pursuit.term_code, pursuit.status].join(' · '), exact: true,
    }).click();
    await expect(notice).toContainText('Fictional Browser Student');
    await expect(notice).toContainText('FERPA directory restriction recorded');
    const result = office.waitForResponse(response => response.url().endsWith('/sis/degree-audits/' + ids.degree + '/test/'));
    await studio(office).getByRole('button', { name: 'Run temporary audit', exact: true }).click();
    const response = await result;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect((await response.json()).trial_scope).toMatchObject({
        student_id: ids.student, assignment_id: pursuit.id, template_id: ids.degree, source: 'draft',
    });
    await expect(studio(office).getByRole('heading', { name: 'Temporary degree audit result' })).toBeVisible();
    await expect(notice).toContainText('Fictional Browser Student');
    await office.setViewportSize({ width: 320, height: 850 });
    await office.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    expect(await studio(office).evaluate(dialog => dialog.scrollWidth <= dialog.clientWidth + 1)).toBe(true);
    const scan = await new AxeBuilder({ page: office }).include('dialog.degree-audit-studio')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    await office.route('**/sis/students/' + ids.student + '/directory-privacy/', route =>
        route.fulfill({ status: 403, json: { error: 'Fictional revoked student read access.' } }), { times: 1 });
    await notice.getByRole('button', { name: 'Refresh privacy status', exact: true }).press('Enter');
    await expect(studio(office).getByRole('heading', { name: 'Test a degree audit', exact: true })).toBeVisible();
    await expect(studio(office).getByRole('heading', { name: 'Temporary degree audit result', exact: true })).toHaveCount(0);
    await expect(notice).toHaveCount(0);
    await studio(office).getByRole('button', { name: 'Return to degree builder', exact: true }).click();
    await expect(notice).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
});
async function reviewWaiver(state) {
    const { office, adjustments, ids } = state; await exceptions(state);
    const data = await json(office, adjustments);
    const course = data.courses.find(item => item.course_id === ids.required_course);
    await studio(office).getByRole('button', { name: 'Approve an exception', exact: true }).click();
    await studio(office).getByRole('button', { name: `${course.code} · ${course.title}`, exact: true }).click();
    await studio(office).getByLabel('Reason for student exception', { exact: true }).fill('Fictional confidential waiver evidence; no earned work created.');
    await studio(office).getByRole('button', { name: 'Review exception', exact: true }).click();
}
async function recover(page, path, label, loseRead = null, checkSaved = null) {
    let original, attempts = 0, failRead = false;
    if (loseRead) await page.route(loseRead, async route => {
        if (failRead) { failRead = false; return route.fulfill({ status: 409, json: { error: 'Fictional interrupted current read.' } }); }
        await route.continue();
    });
    await page.route(path, async route => {
        const data = payload(route.request());
        if (++attempts === 1) {
            original = data; const response = await route.fetch(); expect(response.status()).toBe(200);
            if (!loseRead) return route.abort('failed');
            failRead = true; return route.fulfill({ response });
        }
        expect(data).toEqual(original); await route.continue();
    });
    await studio(page).getByRole('button', { name: label, exact: true }).click();
    const retry = studio(page).getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled();
    await page.keyboard.press('Escape'); await expect(studio(page)).toBeVisible();
    await studio(page).getByRole('button', { name: 'Close builder', exact: true }).click(); await expect(studio(page)).toBeVisible();
    const recovery = checkSaved ? studio(page).getByRole('button', { name: checkSaved, exact: true }) : retry;
    await recovery.focus(); await page.keyboard.press('Enter'); await expect(retry).toHaveCount(0);
    expect(attempts).toBe(checkSaved ? 1 : 2); await page.unroute(path); if (loseRead) await page.unroute(loseRead); return original;
}
async function reduceMinimum(state, group = false) {
    const { office } = state;
    await studio(office).getByRole('button', { name: 'Approve an exception', exact: true }).click();
    await studio(office).getByRole('button', { name: 'Requirement minimum', exact: true }).click();
    await studio(office).getByRole('button', { name: group ? /Fictional introductory requirement · Required credits · 3$/ : /Required credits · 6$/ }).click();
    await studio(office).getByLabel('New required minimum', { exact: true }).fill(group ? '2' : '3');
    await studio(office).getByLabel('Reason for student exception', { exact: true }).fill(group
        ? 'Fictional confidential separate group minimum decision.'
        : 'Fictional confidential independent total-credit minimum decision.');
    await studio(office).getByRole('button', { name: 'Review exception', exact: true }).click();
}
async function recordProgress(state) {
    await requirements(state); const { office } = state;
    await studio(office).getByRole('button', { name: 'Recorded progress reviews', exact: true }).click();
    await studio(office).getByRole('button', { name: 'Record a new progress review', exact: true }).click();
    await studio(office).getByLabel('Reason for recording this review', { exact: true }).fill('Fictional confidential retained progress basis.');
    await studio(office).getByRole('button', { name: 'Review progress to record', exact: true }).click();
}
async function ownerProgress(page, state) {
    const data = await json(page, `/portal/api/students/${state.ids.student}/programs/${state.pursuit}/degree-progress/`, {}, {});
    expect(JSON.stringify(data)).not.toMatch(/confidential|review_token|actor_id/); return data;
}

test('separate waiver and minimum decisions reach current progress and retained evaluation while later revocation preserves original observations', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, adjustments, records, base } = state;
    const before = await facts(page), initial = await json(office, base + 'degree-requirements/combined/', {});
    expect(initial.outcome).toBe('infeasible');
    await reviewWaiver(state);
    const decisionCode = () => studio(office).getByText('Exception decision reference', { exact: false })
        .locator('code').textContent();
    const approvalId = await decisionCode();
    const waiver = await recover(office, '**/degree-adjustments/commit/', 'Approve reviewed exception',
        null, 'Check saved exception decision');
    const waived = await json(office, adjustments);
    expect(waived.effective_minimums.degree.min_credits_milli).toBe(6000);
    expect(waived.effective_minimums.waived_course_ids).toContain(state.ids.required_course);
    const minimum = await json(office, base + 'degree-requirements/combined/', {});
    expect(minimum.components[0].progress.minimums.find(item => item.key === 'min_credits_milli')).toMatchObject({ status: 'below_minimum' });
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    const gap = page.getByText('Remaining earned credits needed for this minimum: 3.', { exact: false });
    await expect(gap).toBeVisible();
    await reduceMinimum(state);
    const reduced = await recover(office, '**/degree-adjustments/commit/', 'Approve reviewed exception', '**/degree-adjustments/');
    await reduceMinimum(state, true);
    const groupId = await decisionCode();
    const groupMinimum = await recover(office, '**/degree-adjustments/commit/', 'Approve reviewed exception',
        null, 'Check saved exception decision');
    const ready = await json(office, base + 'degree-requirements/combined/', {}); expect(ready.outcome).toBe('feasible');
    expect(preserved(await facts(page))).toEqual(preserved(before));
    const live = await ownerProgress(page, state);
    expect(live.allocation.groups[0].minimum_reductions).toEqual([
        { key: 'min_credits_milli', published_milli: 3000, required_milli: 2000 },
    ]);
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.locator('summary').filter({ hasText: 'Course-group details' }).click();
    await expect(page.getByText('Group credit minimum reduced from 3 to 2.')).toBeVisible();
    await expect(gap).toHaveCount(0);
    await recordProgress(state);
    await office.setViewportSize({ width: 320, height: 950 }); await office.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page: office }).include('dialog.degree-audit-studio').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    const reference = await studio(office).getByText('Recorded progress reference', { exact: false }).locator('code').textContent();
    const recorded = await recover(office, '**/records/confirm/', 'Confirm recorded progress', '**/records/*/', 'Check saved progress review');
    expect(recorded.operation_id).toBe(reference);
    const saved = await json(office, records + recorded.operation_id + '/'); expect(saved.summary.outcome).toBe('feasible');
    await requirements(state);
    await studio(office).getByRole('button', { name: 'Recorded progress reviews', exact: true }).click();
    const finder = studio(office).getByRole('button', { name: 'Find recorded progress review', exact: true });
    await finder.press('Enter');
    await studio(office).getByLabel('Recorded progress reference', { exact: true }).fill(reference.toLowerCase());
    await studio(office).getByRole('button', { name: 'Check saved progress review', exact: true }).press('Enter');
    await expect(studio(office)).toContainText(reference);
    await expect(studio(office)).toContainText('Courses waived in this group: 1.');
    await expect(studio(office)).toContainText('Group credit minimum reduced from 3 to 2.');
    await expect(studio(office)).toContainText('The approved reduction changed the published minimum from 6 to 3.');
    await expect(studio(office)).not.toContainText('Fictional confidential retained progress basis');
    const staffComparisonRead = office.waitForResponse(response => response.url().endsWith('/degree-requirements/combined/'));
    await studio(office).getByRole('button', { name: 'Compare with current degree progress', exact: true }).press('Enter');
    expect((await staffComparisonRead).status()).toBe(200);
    const staffComparison = studio(office).getByRole('region', { name: 'Course-group placement comparison', exact: true });
    await expect(staffComparison.getByRole('heading')).toBeFocused();
    await expect(staffComparison).toContainText('Current degree progress');
    await expect(staffComparison).toContainText('A complete course-group placement was found.');
    const useReview = studio(office).getByRole('button', { name: 'Use this review for graduation eligibility', exact: true });
    await useReview.press('Enter');
    await expect(office.getByRole('button', { name: 'Review eligibility', exact: true })).toBeVisible();
    const privacyPath = `/sis/students/${state.ids.student}/directory-privacy/`;
    const privacyReloaded = office.waitForResponse(response => response.url().endsWith(privacyPath));
    await office.getByRole('button', { name: 'Back to the saved degree progress review', exact: true }).press('Enter');
    await expect(studio(office)).toContainText(reference);
    expect((await privacyReloaded).status()).toBe(200);
    await useReview.press('Enter');
    await office.getByRole('button', { name: 'Review eligibility', exact: true }).click();
    const proposal = { title: 'Fictional supported completion certificate', awarded_on: '2027-08-20', term_id: state.ids.term, honors: '' };
    const eligibilityInput = { action: 'eligibility', request: { proposal, progress_reference: reference,
        attested: true, history_acknowledged: true }, reason: 'Fictional confidential separate graduation clearances.' };
    const drawer = office.locator('#drawer-body');
    await expect(drawer.getByLabel('Saved degree progress reference (optional)', { exact: true })).toHaveValue(reference);
    await expect(drawer.getByLabel('Graduation date', { exact: false })).toHaveValue(proposal.awarded_on);
    await drawer.getByLabel('Credential title', { exact: false }).fill(proposal.title);
    await drawer.getByLabel('Graduation term', { exact: false }).selectOption(proposal.term_id);
    await drawer.getByLabel('I verified the institution’s other graduation requirements and release clearances.').check();
    await drawer.getByLabel('I reviewed any earlier-history gaps and verified the supporting records.').check();
    await drawer.getByLabel('Reason and supporting evidence').fill(eligibilityInput.reason);
    const checkedEligibility = office.waitForResponse(response => response.url().endsWith(base + 'graduation/review/'));
    await drawer.getByRole('button', { name: 'Review decision', exact: true }).click();
    const eligibilityResponse = await checkedEligibility;
    expect(eligibilityResponse.status()).toBe(200);
    const eligibility = await eligibilityResponse.json();
    expect(eligibility.request).toEqual(eligibilityInput.request);
    await json(office, base + 'graduation/confirm/', eligibility);
    expect(eligibility.summary.eligible).toBe(true);
    await exceptions(state);
    const course = waived.items.find(item => item.definition.kind === 'waiver');
    await studio(office).getByRole('article').filter({ hasText: 'Course waiver' }).getByRole('button', { name: 'Review revocation', exact: true }).click();
    await studio(office).getByLabel('Reason for revocation', { exact: true }).fill('Fictional confidential withdrawal of the waiver approval.');
    await studio(office).getByRole('button', { name: 'Prepare revocation', exact: true }).click();
    const revokeId = await decisionCode();
    expect(revokeId).not.toBe(approvalId);
    await recover(office, '**/degree-adjustments/commit/', 'Revoke reviewed exception',
        '**/degree-adjustments/', 'Check saved exception decision');
    expect(approvalId).toBe(course.adjustment_id);
    for (const [operation, title] of [[approvalId, 'Approval recorded'], [revokeId, 'Revocation recorded'], [groupId, 'Approval recorded']]) {
        await exceptions(state);
        await studio(office).locator('summary').filter({ hasText: 'Find an exception receipt' }).press('Enter');
        await studio(office).getByLabel('Exception decision reference', { exact: true }).fill(operation.toLowerCase());
        await studio(office).getByRole('button', { name: 'Find an exception receipt', exact: true }).press('Enter');
        await expect(studio(office).getByRole('heading', { name: title, exact: true })).toBeFocused();
        await expect(studio(office)).toContainText(operation);
        if (operation === groupId) {
            await expect(studio(office)).toContainText('Fictional introductory requirement');
            await expect(studio(office)).toContainText('Published minimum 3 reduced to 2.');
            await expect(studio(office)).toContainText('The approval is still on file.');
        } else {
            await expect(studio(office)).toContainText(approvalId);
            await expect(studio(office)).toContainText('The approval has been replaced or revoked.');
        }
        await expect(studio(office)).not.toContainText('confidential');
    }
    const receipt = { operation_id: revokeId };
    expect((await post(page, adjustments + 'receipt/', receipt)).status()).toBe(403);
    expect((await post(office, adjustments + 'receipt/', receipt, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    const observed = await json(office, adjustments + 'receipt/', receipt);
    expect(observed.receipt).toMatchObject({ action: 'revoke', adjustment_id: approvalId, active: false });
    expect(JSON.stringify(observed)).not.toMatch(/confidential|review_token|actor_id/);
    const current = await facts(page); expect(preserved(current)).toEqual(preserved(before));
    expect((await json(office, base + 'degree-requirements/combined/', {})).outcome).toBe('infeasible');
    expect(await json(office, records + recorded.operation_id + '/')).toEqual(saved);
    const retainedEligibility = await json(office, base + 'graduation/evaluation/', { version: 1 });
    expect(retainedEligibility.progress_reference).toBe(reference);
    expect(await json(office, base + 'graduation/verify-evaluation/', { version: 1 })).toMatchObject({ verified: true });
    const staleEligibility = await post(office, base + 'graduation/review/', eligibilityInput, staff);
    expect(staleEligibility.status()).toBe(422);
    expect(await staleEligibility.text()).toContain('The saved progress review does not match');
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Recorded reviews ·/ }).click();
    await page.getByRole('button', { name: /^Open review ·/ }).click();
    await expect(page.getByRole('region', { name: 'Recorded progress summary', exact: true })).toContainText('A complete course-group placement was found.');
    await expect(page.getByRole('region', { name: 'Recorded progress summary', exact: true })).toContainText('Courses waived in this group: 1.');
    const currentRead = page.waitForResponse(response => response.url().endsWith('/degree-progress/'));
    await page.getByRole('button', { name: 'Compare with current degree progress', exact: true }).press('Enter');
    const currentProgress = await currentRead;
    expect(currentProgress.status()).toBe(200);
    expect(currentProgress.headers()['cache-control']).toContain('no-store');
    const comparison = page.getByRole('region', { name: 'Course-group placement comparison', exact: true });
    await expect(comparison.getByRole('heading')).toBeFocused();
    await expect(comparison).toContainText('A complete course-group placement was found.');
    await expect(comparison).toContainText('A complete course-group placement was not found.');
    const savedChecklist = page.getByRole('region', { name: 'Recorded progress summary', exact: true })
        .getByText('Recorded requirement checklist', { exact: true });
    await savedChecklist.press('Enter');
    await expect(savedChecklist.locator('..')).toContainText('1 course requirement waived. No credit created.');
    await expect(savedChecklist.locator('..')).toContainText('3 applied credits · 1 distinct course.');
    await expect(page.getByRole('button', { name: 'Use this review for graduation eligibility' })).toHaveCount(0);
    expect(await page.locator('main').innerText()).not.toContain('confidential');
    const originalEvaluation = await json(page, `/portal/api/students/${state.ids.student}/programs/${state.pursuit}/graduation/evaluation/`, { version: 1 }, {});
    expect(originalEvaluation.summary.components[0].groups).toContainEqual(expect.objectContaining({ waived_course_count: 1 }));
    await expect(page.getByRole('region', { name: 'Recorded progress summary', exact: true }))
        .toContainText('The approved reduction changed the published minimum from 6 to 3.');
    expect(originalEvaluation.eligible).toBe(true);
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    await page.getByRole('button', { name: 'Credential decision history', exact: true }).click();
    await page.getByRole('button', { name: 'View recorded evaluation', exact: true }).click();
    const historical = page.getByRole('region', { name: 'Retained academic evaluation', exact: true });
    await expect(historical).toContainText('Courses waived in this group: 1.');
    await expect(historical).toContainText('Group credit minimum reduced from 3 to 2.');
    const eligibilityChecklist = historical.getByText('Recorded requirement checklist', { exact: true });
    await eligibilityChecklist.press('Enter');
    await expect(eligibilityChecklist.locator('..')).toContainText('1 course requirement waived. No credit created.');
    await expect(eligibilityChecklist.locator('..')).toContainText('3 applied credits · 1 distinct course.');
    await expect(historical).toContainText('The approved reduction changed the published minimum from 6 to 3.');
    await expect(historical).not.toContainText('confidential');
    expect(originalEvaluation).not.toHaveProperty('progress_reference');
    expect(JSON.stringify(originalEvaluation)).not.toContain('confidential');
    const refused = await post(office, base + 'graduation/review/', { action: 'confer', request: {},
        reason: 'Fictional changed-source conferral must be refused.' }, staff);
    expect(refused.status()).toBe(422);
    expect(await refused.text()).toContain('Record a new eligibility decision');
    await json(office, adjustments + 'commit/', groupMinimum);
    await json(office, adjustments + 'commit/', waiver); await json(office, adjustments + 'commit/', reduced); await json(office, records + 'confirm/', recorded);
    expect(await facts(page)).toEqual(current);
    const history = await json(office, adjustments + 'history/', {});
    expect(history.items.some(item => item.adjustment_id === course.adjustment_id)).toBe(true);
    expect(JSON.stringify(history)).not.toContain('confidential');
    expect((await post(page, adjustments + 'commit/', waiver)).status()).toBe(403);
    expect((await post(office, adjustments + 'commit/', waiver, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('students resume the exact recorded review and page after interrupted reads', async ({ page }) => {
    test.setTimeout(120000);
    const state = await setup(page);
    const before = await facts(page);
    for (let i = 0; i < 6; i++) {
        const review = await json(state.office, state.records + 'review/', { reason: `Fictional confidential observation ${i}.` });
        await json(state.office, state.records + 'confirm/', review);
    }
    const base = `/portal/api/students/${state.ids.student}/programs/${state.pursuit}/degree-progress-records/`;
    const first = await json(page, base + 'page/', {}, {});
    expect(first.items).toHaveLength(5);
    const next = await json(page, base + 'page/', { after: first.next_after }, {});
    expect(next.items).toHaveLength(1);
    const selected = next.items[0].id;
    const requests = [];
    await page.route(`**${base}page/`, async route => {
        const data = payload(route.request()); requests.push(data);
        if (data.after && requests.filter(item => item.after).length === 1) return route.fulfill({ status: 503 });
        await route.continue();
    });
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Recorded reviews ·/ }).click();
    const section = page.getByRole('region', { name: 'Recorded progress reviews', exact: true });
    await section.getByRole('button', { name: 'More recorded reviews', exact: true }).click();
    const retry = section.getByRole('button', { name: 'Retry recorded progress read', exact: true });
    await expect(section.getByRole('alert')).toBeFocused();
    await retry.press('Enter');
    const entry = section.getByRole('button', { name: /^Open review ·/ });
    await expect(entry).toHaveCount(1);
    expect(requests).toEqual([{}, { after: first.next_after }, { after: first.next_after }]);
    await page.route(`**${base}${selected}/`, route => route.fulfill({ status: 503 }), { times: 1 });
    await entry.press('Enter');
    await expect(section.getByRole('alert')).toBeFocused();
    await retry.press('Enter');
    await expect(section.getByRole('region', { name: 'Recorded progress summary' })).toBeVisible();
    await expect(section).not.toContainText('confidential');
    await section.getByRole('button', { name: 'Back to recorded reviews', exact: true }).press('Enter');
    await expect(entry).toHaveCount(1);
    await expect(entry).toBeFocused();
    expect(requests.at(-1)).toEqual({ after: first.next_after });
    await section.getByRole('button', { name: 'Previous recorded reviews', exact: true }).click();
    await expect(entry).toHaveCount(5);
    const find = section.getByRole('button', { name: 'Find recorded progress review', exact: true });
    await find.press('Enter');
    const reference = section.getByLabel('Recorded progress reference', { exact: true });
    const check = section.getByRole('button', { name: 'Check saved progress review', exact: true });
    await expect(reference).toBeFocused();
    await reference.fill(state.ids.student);
    await check.press('Enter');
    await expect(section).toContainText('No recorded review was found for this reference.');
    await reference.fill(selected.toLowerCase());
    await page.route(`**${base}${selected}/`, route => route.fulfill({ status: 503 }), { times: 1 });
    await check.press('Enter');
    await expect(section).toContainText('Check the same reference again.');
    await expect(reference).toHaveValue(selected);
    await check.press('Enter');
    await expect(section.getByRole('region', { name: 'Recorded progress summary' })).toBeVisible();
    await expect(section).not.toContainText('confidential');
    await section.getByRole('button', { name: 'Back to recorded reviews', exact: true }).press('Enter');
    await expect(find).toBeFocused();
    await expect(entry).toHaveCount(5);
    const denied = await page.request.get(base + selected + '/', { headers: { 'X-Fictional-Outsider': '1' } });
    expect(denied.status()).toBe(403);
    expect(denied.headers()['cache-control']).toContain('no-store');
    expect(preserved(await facts(page))).toEqual(preserved(before));
});

test('competing exceptions and revoked approval authority refuse unfinished confirmations while fresh revocation preserves original receipts', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page), { office, adjustments } = state;
    await reviewWaiver(state);
    const other = await json(office, adjustments + 'review/', { definition: { kind: 'minimum', group_id: null,
        minimum: 'min_credits_milli', required_milli: 3000 }, reason: 'Fictional competing independent minimum approval.' });
    await json(office, adjustments + 'commit/', { review_token: other.review_token }); const changed = await facts(page);
    await studio(office).getByRole('button', { name: 'Approve reviewed exception', exact: true }).click();
    await expect(studio(office)).toContainText('This review is no longer current'); expect(await facts(page)).toEqual(changed);
    await studio(office).getByRole('button', { name: 'Change review', exact: true }).click();
    await expect(studio(office).getByLabel('Reason for student exception', { exact: true })).toHaveValue('Fictional confidential waiver evidence; no earned work created.');
    await studio(office).getByRole('button', { name: 'Review exception', exact: true }).click();
    await page.request.post('/fixture/degree-exception-authority/');
    await studio(office).getByRole('button', { name: 'Approve reviewed exception', exact: true }).click();
    await expect(studio(office)).toContainText('Private workflow details have been cleared');
    expect(await studio(office).innerText()).not.toContain('confidential'); expect(await facts(page)).toEqual(changed);
    await page.request.post('/fixture/degree-exception-authority/?restore=1');
    await reviewWaiver(state); const approved = await recover(office, '**/degree-adjustments/commit/', 'Approve reviewed exception');
    await studio(office).getByRole('article').filter({ hasText: 'Course waiver' }).getByRole('button', { name: 'Review revocation', exact: true }).click();
    await studio(office).getByLabel('Reason for revocation', { exact: true }).fill('Fictional confidential current revocation evidence.');
    await studio(office).getByRole('button', { name: 'Prepare revocation', exact: true }).click();
    await recover(office, '**/degree-adjustments/commit/', 'Revoke reviewed exception');
    const after = await facts(page); await json(office, adjustments + 'commit/', approved); expect(await facts(page)).toEqual(after);
    expect((await json(office, adjustments)).effective_minimums.waived_course_ids).toEqual([]);
});

test('a required course order and a transfer credit limit change only through approved, retained exceptions', async ({ page }) => {
    test.setTimeout(180000);
    const state = await setup(page, '&group_rules=1'), { office, adjustments, base, records } = state;
    const before = await facts(page);
    const initial = await json(office, base + 'degree-requirements/combined/', {});
    const group = () => initial.components[0].progress.allocation.groups[0];
    expect(initial.outcome).toBe('infeasible');
    expect(group().sequences[0]).toMatchObject({ status: 'not_followed', same_term: false });
    expect(group().credit_limits.transfer).toMatchObject({ limit_milli: 0, adjusted: false });
    const owner = await ownerProgress(page, state);
    expect(owner.allocation.groups[0].sequences[0]).not.toHaveProperty('id');
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.locator('summary').filter({ hasText: 'Course-group details' }).click();
    await expect(page.locator('[data-course-sequence="not_followed"]')).toContainText('was not completed first');
    await expect(page.locator('[data-credit-limit="transfer"]')).toContainText('At most 0 transfer credits count toward this group.');
    await exceptions(state);
    const targets = (await json(office, adjustments)).targets;
    const sequence = targets.find(item => String(item.minimum).startsWith('sequence:'));
    expect(sequence).toMatchObject({ original_milli: 1000, label: 'Fictional introductory requirement' });
    await studio(office).getByRole('button', { name: 'Approve an exception', exact: true }).click();
    await studio(office).getByRole('button', { name: 'Requirement minimum', exact: true }).click();
    const order = studio(office).getByRole('button', {
        name: `Fictional introductory requirement · Course sequence · ${sequence.sequence.first_code} before ${sequence.sequence.then_code}`, exact: true });
    await order.focus(); await office.keyboard.press('Enter');
    await expect(studio(office)).toContainText('Waive this required order for this student.');
    await expect(studio(office).getByLabel('New required minimum', { exact: true })).toBeHidden();
    await studio(office).getByLabel('Reason for student exception', { exact: true }).fill('Fictional confidential order waiver.');
    await studio(office).getByRole('button', { name: 'Review exception', exact: true }).click();
    await expect(studio(office)).toContainText(`Course sequence · ${sequence.sequence.first_code} before ${sequence.sequence.then_code} · waived`);
    await studio(office).getByRole('button', { name: 'Approve reviewed exception', exact: true }).click();
    await expect(studio(office).getByRole('button', { name: 'Approve reviewed exception', exact: true })).toHaveCount(0);
    await expect(studio(office)).toContainText('Applies to this pursuit');
    await studio(office).getByRole('button', { name: 'Approve an exception', exact: true }).click();
    await studio(office).getByRole('button', { name: 'Requirement minimum', exact: true }).click();
    await studio(office).getByRole('button', { name: 'Fictional introductory requirement · Most transfer credits that count · 0', exact: true }).click();
    const limit = studio(office).getByLabel('New required minimum', { exact: true });
    await expect(limit).toHaveAttribute('min', '0.001');
    await limit.fill('3');
    await studio(office).getByLabel('Reason for student exception', { exact: true }).fill('Fictional confidential limit raise.');
    await studio(office).getByRole('button', { name: 'Review exception', exact: true }).click();
    await expect(studio(office)).toContainText('Most transfer credits that count: 3');
    await office.setViewportSize({ width: 375, height: 900 });
    expect((await new AxeBuilder({ page: office }).include('dialog.degree-audit-studio').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await office.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await studio(office).getByRole('button', { name: 'Approve reviewed exception', exact: true }).click();
    await expect(studio(office).getByRole('button', { name: 'Approve reviewed exception', exact: true })).toHaveCount(0);
    await expect(studio(office)).toContainText('Group minimums for this student');
    await expect(studio(office)).toContainText('Most transfer credits that count: 3');
    const ready = await json(office, base + 'degree-requirements/combined/', {});
    const readyGroup = ready.components[0].progress.allocation.groups[0];
    expect(readyGroup.sequences[0].status).toBe('waived');
    expect(readyGroup.credit_limits.transfer).toMatchObject({ limit_milli: 3000, published_milli: 0, adjusted: true });
    expect(preserved(await facts(page))).toEqual(preserved(before));
    // The retained review keeps the rule and the exception as evaluated, without internal identities.
    await recordProgress(state);
    const recorded = await recover(office, '**/records/confirm/', 'Confirm recorded progress', '**/records/*/', 'Check saved progress review');
    const saved = JSON.stringify((await json(office, records + recorded.operation_id + '/')).summary);
    expect(saved).toContain('"sequences":[{');
    expect(saved).toContain('"status":"waived"');
    expect(saved).toContain('"published_milli":0');
    expect(saved).not.toContain(sequence.minimum.slice('sequence:'.length));
    expect(saved).not.toMatch(/confidential/);
});

