const {
    recordAction,
    chooseAction,
} = require('./support/workspace-actions.cjs');
const { test, expect } = require('@playwright/test');
const { start, facts, post } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const b = (page, name) => page.getByRole('button', { name, exact: true });
const payload = (request) =>
    JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json'));
async function json(page, path, data, headers = staff, status = 200) {
    const response =
        data === undefined
            ? await page.request.get(path, {
                  headers: { Accept: 'application/json', ...headers },
              })
            : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    return response.json();
}
async function student(state) {
    const { office } = state;
    await office.goto('/admin/workspace/students/');
    await office
        .getByRole('searchbox', { name: 'Search this workspace', exact: true })
        .fill('Fictional');
    await b(office, 'Search').click();
    await b(office, 'Fictional Browser Student').click();
}
async function register(page, section, assignment = null) {
    await page.goto(`/portal/student/registration/?section=${section}`);
    await b(page, 'Review & register').click();
    if (assignment)
        await page
            .getByRole('dialog')
            .getByLabel('Program pursuit for this registration', {
                exact: true,
            })
            .selectOption(assignment);
    const requested = page.waitForRequest(
            (r) => new URL(r.url()).pathname === '/portal/api/register/',
        ),
        responded = page.waitForResponse(
            (r) => new URL(r.url()).pathname === '/portal/api/register/',
        );
    await page
        .getByRole('dialog')
        .getByRole('button', { name: 'Confirm registration', exact: true })
        .click();
    const command = payload(await requested),
        response = await responded;
    expect(response.status()).toBe(200);
    await expect(page.getByRole('dialog')).toBeHidden();
    return { command, receipt: await response.json() };
}
async function setup(page, placement = '') {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const ids = await start(page, '?hiatus=1&academic_read_recovery=1' + '&course_placement=' + placement),
        registration = await register(page, ids.section),
        office = await page.context().newPage();
    office.on('pageerror', (error) => errors.push(error.message));
    await office.setExtraHTTPHeaders(staff);
    await office.goto('/admin/workspace/students/');
    return {
        page,
        office,
        ids,
        errors,
        registration,
        before: await facts(page),
    };
}

const raw = '  Fictional protected selection reason. <img src=x>\n';
async function prepare(page, placement = '') {
    const state = await setup(page, placement),
        { office, ids } = state;
    const programs = await json(
        office,
        `/sis/students/${ids.student}/programs/`,
        {},
    );
    state.assignment = programs.items.find((row) => row.is_primary).id;
    const catalog = `/sis/students/${ids.student}/programs/${state.assignment}/catalog/`,
        source = await json(office, catalog, {});
    const plan = await json(office, catalog + 'review/', {
        catalog_id: ids.specialization_catalog,
        version: source.version,
        note: 'Fictional separately approved curriculum.',
    });
    await json(office, catalog + 'commit/', {
        catalog_id: ids.specialization_catalog,
        version: plan.version,
        note: 'Fictional separately approved curriculum.',
        operation_id: plan.operation_id,
        review_token: plan.review_token,
    });
    state.base = `/sis/students/${ids.student}/programs/${state.assignment}/specializations/`;
    return state;
}
async function decide(state, specialization_ids) {
    const source = await json(state.office, state.base),
        plan = await json(state.office, state.base + 'review/', {
            revision: source.revision,
            specialization_ids,
            reason: 'Fictional separate selection decision.',
        });
    const command = { review_token: plan.review_token };
    return {
        command,
        receipt: await json(state.office, state.base + 'commit/', command),
    };
}
async function open(state) {
    await student(state);
    await recordAction(state.office, 'Specializations');
    await expect(
        state.office.getByLabel('Reason for this selection change', {
            exact: true,
        }),
    ).toBeVisible();
}
function stable(value) {
    const { events, history_digest, ...rest } = value;
    return rest;
}
async function ready(page, placement = '') {
    const state = await prepare(page, placement);
    state.degree = `/sis/students/${state.ids.student}/programs/${state.assignment}/degree-requirements/`;
    return state;
}
async function openAssignment(state) {
    await student(state);
    await recordAction(state.office, 'Degree requirements');
    await b(state.office, 'Assign published requirements').click();
    await expect(
        state.office.getByRole('radio', {
            name: /Version 1 · Fictional degree requirements 1/,
        }),
    ).toBeVisible();
}
async function assign(state, version, started = '2026-02-01') {
    const reviewed = await json(state.office, state.degree + 'review/', {
            template_id: state.ids.degree_template,
            requirements_version_id: version,
            pursuit_started_on: started,
            reason: 'Fictional separately approved degree assignment.',
        }),
        command = { review_token: reviewed.review_token };
    return {
        command,
        receipt: await json(state.office, state.degree + 'assign/', command),
    };
}
async function openRequirements(state) {
    await student(state);
    await recordAction(state.office, 'Degree requirements');
    await expect(
        b(state.office, 'Refresh selected requirements'),
    ).toBeVisible();
}
const decision = (page, n) =>
    page.getByRole('heading', { name: `Decision ${n}`, exact: true });
async function startWork(page, placement = '', pursuitStart = '2026-08-01') {
    const state = await ready(page, placement);
    state.assigned = await assign(
        state,
        state.ids.degree_requirements_1,
        pursuitStart,
    );
    state.work = state.degree + 'academic-work/';
    return state;
}
async function openWork(state) {
    await openRequirements(state);
    await b(state.office, 'Academic work').click();
    await expect(b(state.office, 'Refresh academic work')).toBeEnabled();
}
async function initialGrade(state, registration = state.registration, code = 'A') {
    const section = registration.receipt.section_id;
    const enrollment = registration.receipt.registrations[0].enrollment_id;
    const { office, ids } = state,
        base = `/sis/sections/${section}/`,
        choices = await json(
            office,
            base + `students/${ids.student}/grade-choices/`,
            { enrollment_id: enrollment },
        ),
        review = await json(office, base + 'final-grades/review/', {
            student_id: ids.student,
            enrollment_id: choices.enrollment_id,
            grade_id: choices.items.find((item) => item.code === code).id,
            version: 0,
            initial_only: true,
        }),
        command = {
            student_id: ids.student,
            review_token: review.review_token,
        };
    return {
        command,
        enrollment,
        receipt: await json(office, base + 'final-grades/commit/', command),
        base,
    };
}
test('actual paged academic work retains matching context through verification, a posted grade and later billed registration', async ({
    page,
}) => {
    test.setTimeout(240000);
    const state = await startWork(page),
        { office, ids, work } = state;
    for (const section of ids.academic_read_sections)
        await register(page, section);
    const before = await facts(page);
    expect(before).toMatchObject({
        persons: 2,
        students: 1,
        credits: 21,
        balance_minor: 10000,
    });
    await openWork(state);
    const reads = [];
    let fail = true;
    await office.route(`**${work}`, async (route) => {
        reads.push(payload(route.request()));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (fail) {
            fail = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional private unavailable academic page.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Next page').click();
    await expect(b(office, 'Try academic read again')).toBeEnabled();
    await expect(office.getByRole('dialog').getByRole('article')).toHaveCount(
        0,
    );
    await b(office, 'Try academic read again').click();
    await expect(b(office, 'Refresh academic work')).toBeEnabled();
    expect(reads[0]).toEqual(reads[1]);
    expect(reads[0].after).toBeTruthy();
    await b(office, 'Check requirement matches').click();
    await expect(b(office, 'Refresh requirement matches')).toBeEnabled();
    await expect(office.getByRole('dialog')).toContainText(
        'No course is applied',
    );
    let verifyFail = true;
    await office.route(`**${work}verify/`, async (route) => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (verifyFail) {
            verifyFail = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional private verification failure.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Verify academic inputs').click();
    await expect(b(office, 'Try academic read again')).toBeEnabled();
    await b(office, 'Try academic read again').click();
    await expect(office.getByRole('dialog')).toContainText(
        '21 current academic records checked',
    );
    await b(office, 'Back to academic work').click();
    await expect(b(office, 'Refresh requirement matches')).toBeEnabled();
    await b(office, 'Credits & GPA').click();
    await expect(b(office, 'Refresh credits & GPA')).toBeVisible();
    const originalCalculation = await json(office, work + 'calculations/', {});
    expect(originalCalculation).toMatchObject({
        status: 'review',
        totals: { earned_milli: 0, gpa_milli: null },
    });
    const grade = await initialGrade(state);
    await register(page, ids.next_section);
    const later = await facts(page);
    expect(later).toMatchObject({
        persons: 2,
        students: 1,
        credits: 22,
        balance_minor: 17500,
    });
    let calcFail = true;
    await office.route(`**${work}calculations/`, async (route) => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        if (calcFail) {
            calcFail = false;
            return route.fulfill({
                status: 503,
                json: { error: 'Fictional interrupted calculation read.' },
            });
        }
        await route.fulfill({ response });
    });
    await b(office, 'Refresh credits & GPA').click();
    await expect(b(office, 'Try academic read again')).toBeEnabled();
    await expect(
        office
            .getByRole('dialog')
            .getByRole('heading', { name: 'Earned credits', exact: true }),
    ).toHaveCount(0);
    await b(office, 'Try academic read again').click();
    await expect(b(office, 'Refresh credits & GPA')).toBeVisible();
    const current = await json(office, work + 'calculations/', {});
    expect(current).toMatchObject({
        student_id: ids.student,
        assignment_id: state.assignment,
        read_mode: 'academic_calculations',
        current_record_count: 22,
        totals: {
            earned_milli: 3000,
            gpa_milli: 4000,
            gpa_credits_milli: 3000,
        },
    });
    await b(office, 'Back to previous screen').click();
    await expect(b(office, 'Refresh requirement matches')).toBeEnabled();
    expect(await facts(page)).toEqual(later);
    expect(
        await json(office, grade.base + 'final-grades/commit/', grade.command),
    ).toEqual(grade.receipt);
    expect(
        await json(office, state.degree + 'assign/', state.assigned.command),
    ).toEqual(state.assigned.receipt);
    expect(
        await json(
            page,
            '/portal/api/register/',
            state.registration.command,
            {},
        ),
    ).toEqual(state.registration.receipt);
    const owner = await json(page, work + 'verify/', {}, {});
    expect(owner.current_record_count).toBe(22);
    expect(owner.items).toBeUndefined();
    expect(owner.references).toBeUndefined();
    for (const suffix of ['', 'matches/', 'verify/', 'calculations/'])
        await json(
            page,
            work + suffix,
            {},
            { 'X-Fictional-Outsider': '1' },
            403,
        );
    const csrf = await office.request.post(work, {
        form: { _workspace_json: '{}' },
        headers: staff,
    });
    expect(csrf.status()).toBe(403);
    expect(await facts(page)).toEqual(later);
    expect(state.errors).toEqual([]);
});

test('actual read-duty loss clears academic comparisons and retires an earlier successful calculation', async ({
    page,
}) => {
    test.setTimeout(180000);
    const state = await startWork(page),
        { office, ids, work } = state;
    await initialGrade(state);
    const before = await facts(page);
    await openWork(state);
    let release, arrive;
    const held = new Promise((resolve) => (arrive = resolve)),
        gate = new Promise((resolve) => (release = resolve));
    await office.route(`**${work}calculations/`, async (route) => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        arrive();
        await gate;
        await route.fulfill({ response });
    });
    await b(office, 'Credits & GPA').click();
    await held;
    await office.request.post('/fixture/specialization-authority/?read=1');
    await b(office, 'Back to previous screen').click();
    await expect(office.getByRole('dialog')).toContainText(
        'Private workflow details have been cleared',
    );
    const returned = office.waitForResponse(
        (response) =>
            new URL(response.url()).pathname === work + 'calculations/' &&
            response.status() === 200,
    );
    release();
    await returned;
    await expect(office.getByRole('dialog')).not.toContainText('FICTIONAL-1');
    await expect(
        office
            .getByRole('dialog')
            .getByRole('heading', { name: 'Earned credits', exact: true }),
    ).toHaveCount(0);
    for (const suffix of ['', 'matches/', 'verify/', 'calculations/'])
        await json(office, work + suffix, {}, staff, 403);
    const owner = await json(page, work + 'calculations/', {}, {});
    expect(owner).toMatchObject({
        student_id: ids.student,
        assignment_id: state.assignment,
        read_mode: 'academic_calculations',
        totals: { earned_milli: 3000, gpa_milli: 4000 },
    });
    expect(await facts(page)).toEqual(before);
    expect(state.errors).toEqual([]);
});

test('course placement recovers a lost verified read and keeps local group returns separate from later grades and billed work', async ({ page }) => {
    test.setTimeout(240000);
    const state = await startWork(page, 'matching'), { office, ids, work } = state;
    let placement;
    for (const section of ids.academic_read_sections) {
        const applied = await register(page, section);
        if (section === ids.placement_section) placement = applied;
    }
    expect(placement).toBeDefined();
    const before = await facts(page), path = work + 'allocation/';
    const original = await json(office, path, {});
    expect(original).toMatchObject({ student_id: ids.student, assignment_id: state.assignment,
        read_mode: 'course_group_placement', status: 'review', outcome: 'infeasible', current_record_count: 21 });
    await openRequirements(state);
    const reads = []; let lost = true;
    await office.route('**' + path, async route => {
        reads.push(payload(route.request()));
        const response = await route.fetch(); expect(response.status()).toBe(200);
        if (lost) { lost = false; return route.abort('failed'); }
        return route.fulfill({ response });
    });
    await b(office, 'Review course placement').click();
    await expect(b(office, 'Retry course placement read')).toBeVisible();
    await expect(office.getByRole('dialog').getByRole('article')).toHaveCount(0);
    await b(office, 'Retry course placement read').click();
    await expect(office.getByRole('dialog')).toContainText('21 current academic records checked');
    await b(office, 'Next work records').click();
    await expect(office.getByRole('dialog')).toContainText('Showing 21–21 of 21 records.');
    const group = original.groups[0].name;
    await b(office, 'Inspect group ' + group).click();
    const grade = await initialGrade(state, placement);
    await register(page, ids.next_section);
    const later = await facts(page);
    expect(later).toMatchObject({ persons: 2, students: 1, credits: 22, balance_minor: 17500 });
    await b(office, 'Back to course groups').click();
    await expect(office.getByRole('dialog')).toContainText('Showing 21–21 of 21 records.');
    await expect(office.getByRole('dialog')).toContainText('No complete group placement found');
    expect(reads).toEqual([{}, {}]);
    await b(office, 'Refresh course placement').click();
    await expect(office.getByRole('dialog')).toContainText('Showing 21–22 of 22 records.');
    await expect(office.getByRole('dialog')).toContainText('A complete group placement was found');
    await b(office, 'Inspect group ' + group).click();
    await office.getByRole('dialog').getByText('Supporting coursework', { exact: true }).click();
    await expect(office.getByRole('table', {
        name: 'Retained course records supporting this proposed placement', exact: true,
    })).toContainText('Recorded grade: A · 4 grade points');
    expect(reads).toEqual([{}, {}, {}]); expect(await facts(page)).toEqual(later);
    const accepted = await json(office, grade.base + 'final-grades/commit/', grade.command);
    expect(accepted).toEqual(grade.receipt);
    expect(await json(page, '/portal/api/register/', state.registration.command, {})).toEqual(state.registration.receipt);
    expect(await facts(page)).toEqual(later);
    await json(office, path, {}, { 'X-Fictional-Outsider': '1' }, 403);
    const csrf = await office.request.post(path, { form: { _workspace_json: '{}' }, headers: staff });
    expect(csrf.status()).toBe(403);
    expect(original.outcome).toBe('infeasible'); expect(original.current_record_count).toBe(21);
    expect(before.credit_id).toBe(later.credit_id); expect(state.errors).toEqual([]);
});

test('real placement read-duty loss clears the selected pursuit and rejects an older successful placement response', async ({ page }) => {
    test.setTimeout(180000);
    const state = await startWork(page, 'matching'), { office, ids, work } = state;
    const placement = await register(page, ids.placement_section);
    await initialGrade(state, placement); await openRequirements(state);
    const before = await facts(page), path = work + 'allocation/';
    let release, arrive;
    const held = new Promise(resolve => { arrive = resolve; }), gate = new Promise(resolve => { release = resolve; });
    await office.route('**' + path, async route => {
        const response = await route.fetch(); expect(response.status()).toBe(200);
        const result = await response.json(); expect(result.read_mode).toBe('course_group_placement');
        arrive(); await gate; return route.fulfill({ response });
    });
    await b(office, 'Review course placement').click(); await held;
    await expect(office.getByRole('dialog')).toContainText('Reading current course placement…');
    await office.request.post('/fixture/specialization-authority/?read=1');
    await b(office, 'Back to previous screen').click();
    await expect(office.getByRole('dialog')).toContainText('Private workflow details have been cleared');
    const returned = office.waitForResponse(r => new URL(r.url()).pathname === path && r.status() === 200);
    release(); await returned;
    await expect(office.getByRole('dialog').getByRole('article')).toHaveCount(0);
    await expect(office.getByRole('dialog')).not.toContainText('FICTIONAL-1');
    await json(office, path, {}, staff, 403);
    const owner = await json(page, path, {}, {});
    expect(owner).toMatchObject({ student_id: ids.student, assignment_id: state.assignment,
        read_mode: 'course_group_placement', outcome: 'feasible' });
    expect(await facts(page)).toEqual(before); expect(state.errors).toEqual([]);
});

test('student resolves an unknown course publication through reviewed registrar evidence', async ({ page }) => {
    const state = await startWork(page, 'unbound');
    const { office, ids, assignment, work } = state;
    const placement = await register(page, ids.placement_section);
    await initialGrade(state, placement);
    const before = await facts(page);
    const original = await json(office, work + 'allocation/', {});
    expect(original.outcome).toBe('needs_review');
    expect(original.issues).toContain('course_version_unknown');

    const progress = `/portal/api/students/${ids.student}/programs/${assignment}/degree-progress/`;
    const ownerBefore = await json(page, progress, {}, {});
    expect(ownerBefore.allocation.eligibility_issues).toContain('course_version_unknown');
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await b(page, 'Open degree progress guide').click();
    await b(page, 'What should I review next?').click();
    const guide = page.getByRole('complementary', { name: 'Degree progress guide', exact: true });
    await expect(guide).toContainText('Review the missing course publication');
    await expect(guide).toContainText("Today's catalog cannot establish the earlier course publication.");
    expect(await facts(page)).toEqual(before);

    await student(state);
    await b(office, 'View transcript').click();
    const drawer = office.locator('#drawer-body');
    const grade = drawer.getByRole('row').filter({ has: office.getByRole('cell', { name: 'A', exact: true }) })
        .getByRole('button', { name: 'Review final grade', exact: true });
    await grade.click();
    const choices = office.waitForResponse(response => response.url().endsWith('/course-publication/choices/'));
    await b(office, 'Review course publication').click();
    const available = await choices;
    expect(available.status()).toBe(200);
    expect((await available.json()).items.map(item => item.version_id)).toContain(ids.degree_course_version);
    await drawer.getByRole('combobox', { name: 'Accepted course publication', exact: true })
        .selectOption(ids.degree_course_version);
    await drawer.getByLabel('Reason and course-publication evidence')
        .fill('Fictional retained academic evidence identifies this publication.');
    await b(office, 'Review course publication acceptance').click();
    const committed = office.waitForResponse(response => response.url().endsWith('/course-publication/commit/'));
    await b(office, 'Confirm course publication acceptance').click();
    expect((await committed).status()).toBe(200);

    const after = await facts(page);
    expect(stable(after)).toEqual(stable(before));
    expect(after.events).toBe(before.events + 1);
    expect((await json(office, work + 'allocation/', {})).outcome).toBe('feasible');
    const ownerAfter = await json(page, progress, {}, {});
    expect(ownerAfter.allocation.outcome).toBe('feasible');
    expect(ownerAfter.allocation.eligibility_issues).not.toContain('course_version_unknown');
    expect(JSON.stringify(ownerAfter)).not.toContain('Fictional retained academic evidence');
});

async function recoverException(office) {
    const path = '**/degree-adjustments/commit/';
    let original;
    await office.route(path, async route => {
        original = payload(route.request());
        expect((await route.fetch()).status()).toBe(200);
        await route.abort('failed');
    }, { times: 1 });
    await b(office, 'Approve reviewed exception').click();
    const retry = office.waitForRequest(path);
    await b(office, 'Retry original request').click();
    expect(payload(await retry)).toEqual(original);
    await expect(b(office, 'Review revocation')).toBeVisible();
    return path;
}

test('different course publication needs a reviewed student exception and returns to review after revocation', async ({ page }) => {
    const state = await startWork(page, 'different');
    const { office, ids, assignment, work } = state;
    const placement = await register(page, ids.placement_section);
    await initialGrade(state, placement);
    const placementPath = `/sis/sections/${ids.placement_section}/students/${ids.student}/`;
    const completion = await json(office, placementPath + 'completion-date/review/', {
        enrollment_id: placement.receipt.registrations[0].enrollment_id,
        completed_on: '2026-08-09', version: 1, reason: 'Fictional confirmed completion date.',
    });
    await json(office, placementPath + 'completion-date/commit/', { review_token: completion.review_token });
    const before = await facts(page);
    expect(before.academic_digest).toMatch(/^[a-f0-9]{64}$/);
    const adjustments = `/sis/students/${ids.student}/programs/${assignment}/degree-adjustments/`;
    const progress = `/portal/api/students/${ids.student}/programs/${assignment}/degree-progress/`;
    const evidence = 'Fictional confidential individual equivalence decision.';
    async function verify(accepted) {
        const placement = await json(office, work + 'allocation/', {});
        const owner = await json(page, progress, {}, {});
        expect(placement.outcome).toBe(accepted ? 'feasible' : 'needs_review');
        expect(owner.allocation.outcome).toBe(placement.outcome);
        expect(owner.allocation.eligibility_issues.includes('course_version_differs')).toBe(!accepted);
        expect(JSON.stringify(owner)).not.toContain(evidence);
        await page.goto('/portal/student/progress/');
        await page.getByRole('button', { name: /^Review progress ·/ }).click();
        if (accepted) {
            expect(owner.allocation.groups.flatMap(group => group.placements))
                .toContainEqual(expect.objectContaining({ via_course_publication_acceptance: true }));
            await page.getByText('Course-group details', { exact: true }).click();
            await expect(page.getByText(/^Reviewed publication accepted for /)).toBeVisible();
            await expect(page.getByText(/Approved alternative for /)).toHaveCount(0);
            await page.locator('summary').filter({ hasText: 'Named-course review' }).first().click();
            await page.locator('summary').filter({ hasText: '1 matching attempt' }).first().click();
            await expect(page.getByText('The registrar accepted this publication of the same course.')).toBeVisible();
        }
        await b(page, 'Open degree progress guide').click();
        await b(page, 'What should I review next?').click();
        const guide = page.getByRole('complementary', { name: 'Degree progress guide', exact: true });
        await expect(guide).toBeVisible();
        if (accepted) await expect(guide).not.toContainText('Review course publication equivalence');
        else await expect(guide).toContainText('Review course publication equivalence');
        expect(stable(await facts(page))).toEqual(stable(before));
    }
    await verify(false);
    await openRequirements(state);
    await b(office, 'Student exceptions').click();
    const view = await json(office, adjustments);
    const required = view.courses.find(row => row.course_id === ids.degree_course);
    await b(office, 'Approve an exception').click();
    await b(office, 'Accept course publication').click();
    const versions = office.waitForResponse(r => r.url().endsWith(`/replacement-courses/${required.course_id}/versions/`));
    await b(office, `${required.code} · ${required.title}`).click();
    const publication = (await (await versions).json()).items.find(row => row.version_id === ids.placement_version);
    await b(office, `Accept publication version ${publication.version}`).click();
    await office.getByLabel('Reason for student exception', { exact: true }).fill(evidence);
    await b(office, 'Review exception').click();
    const path = await recoverException(office);
    await verify(true);
    const staffProgram = `/sis/students/${ids.student}/programs/${assignment}/`;
    const savedReview = await json(office, staffProgram + 'degree-requirements/records/review/', {
        reason: 'Fictional saved publication acceptance evidence.',
    });
    await json(office, staffProgram + 'degree-requirements/records/confirm/', savedReview);
    const retainedPath = progress.replace('degree-progress/', `degree-progress-records/${savedReview.operation_id}/`);
    const held = await json(page, retainedPath, undefined, {});
    const graduation = staffProgram + 'graduation/';
    const eligibility = await json(office, graduation + 'review/', {
        action: 'eligibility',
        request: {
            proposal: { title: 'Fictional recognition of completed requirements', awarded_on: '2026-08-10',
                term_id: ids.term, honors: '' },
            attested: true, history_acknowledged: true, progress_reference: savedReview.operation_id,
        },
        reason: 'Fictional reviewed eligibility evidence.',
    });
    await json(office, graduation + 'confirm/', eligibility);
    await b(office, 'Review revocation').click();
    await office.getByLabel('Reason for revocation', { exact: true }).fill('Fictional review restores original requirement.');
    await b(office, 'Prepare revocation').click();
    const committed = office.waitForResponse(path);
    await b(office, 'Revoke reviewed exception').click();
    expect((await committed).status()).toBe(200);
    await verify(false);
    expect(await json(page, retainedPath, undefined, {})).toEqual(held);
    const evaluation = await json(page, graduation.replace('/sis/', '/portal/api/') + 'evaluation/', { version: 1 }, {});
    for (const summary of [held.summary, evaluation.summary]) {
        const groups = summary.components.flatMap(component => component.groups);
        expect(groups).toContainEqual(expect.objectContaining({ course_publication_acceptance_count: 1 }));
        expect(groups.every(group => !group.substitution_placement_count)).toBe(true);
        expect(JSON.stringify(summary)).not.toContain(evidence);
    }
    expect(await json(office, graduation + 'verify-evaluation/', { version: 1 })).toMatchObject({ verified: true });
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    await b(page, 'Credential decision history').click();
    await b(page, 'View recorded evaluation').click();
    await expect(page.getByRole('region', { name: 'Retained academic evaluation', exact: true }))
        .toContainText('Placements using an approved course publication: 1.');
    expect(state.errors).toEqual([]);
});

async function recordCompletion(state, date) {
    const { office } = state;
    await student(state);
    await b(office, 'View transcript').click();
    const drawer = office.locator('#drawer-body');
    await drawer.getByRole('row').filter({ has: office.getByRole('cell', { name: 'A', exact: true }) })
        .getByRole('button', { name: 'Review final grade', exact: true }).click();
    await b(office, 'Review academic dates').click();
    await drawer.getByLabel('Actual completion date (blank marks unknown)', { exact: true }).fill(date);
    await drawer.getByLabel('Reason for date change').fill('Fictional verified completion evidence.');
    await b(office, 'Review dates').click();
    const committed = office.waitForResponse(response => response.url().endsWith('/academic-dates/commit/'));
    await b(office, 'Confirm dates').click();
    const response = await committed;
    expect(response.status()).toBe(200);
    await expect(b(office, 'Confirm dates')).toBeHidden();
    return response.json();
}

for (const sincePursuitStart of [false, true]) {
    test(`a verified completion date resolves ${sincePursuitStart ? 'the recorded pursuit-start cutoff' : 'a retained course placement window'}`, async ({ page }) => {
        const state = sincePursuitStart
            ? await startWork(page, 'since-pursuit-start', '2026-08-08')
            : await startWork(page, 'completion');
        const { office, ids, assignment, work } = state;
        const placement = await register(page, ids.placement_section);
        const { enrollment } = await initialGrade(state, placement);
        const before = await facts(page);
        const progress = `/portal/api/students/${ids.student}/programs/${assignment}/degree-progress/`;
        const initial = await json(page, progress, {}, {});
        expect(initial.allocation.eligibility_issues).toContain('completion_date_unknown');
        const initialWork = initial.records.find(value => value.retained_grade?.code === 'A');
        expect(initialWork).toMatchObject({ completed_on: null, recorded_earned_milli: 3000 });
        await page.goto('/portal/student/progress/');
        await page.getByRole('button', { name: /^Review progress ·/ }).click();
        await expect(page.getByRole('article').filter({ hasText: 'Institutional residency credits' }))
            .toContainText('Credits from institutional work count toward this minimum.');
        await b(page, 'Open degree progress guide').click();
        await b(page, 'What should I review next?').click();
        await expect(page.getByRole('complementary', { name: 'Degree progress guide', exact: true }))
            .toContainText('Review actual completion dates');

        await page.getByRole('button', { name: 'Close progress guide' }).click();
        await page.locator('summary').filter({ hasText: 'Course-group details' }).click();
        await page.locator('summary').filter({ hasText: 'Named-course review' }).click();
        const pending = page.getByRole('region', { name: 'Named-course review table' });
        await pending.locator('summary').filter({ hasText: '1 matching attempt' }).click();
        await expect(pending).toContainText('Actual completion date unavailable');

        const earlier = await recordCompletion(state, '2026-08-07');
        const outside = await json(page, progress, {}, {});
        expect(outside.allocation.outcome).toBe('infeasible');
        expect(outside.allocation.eligibility_issues).not.toContain('completion_date_unknown');
        await page.goto('/portal/student/progress/');
        await page.getByRole('button', { name: /^Review progress ·/ }).click();
        await page.locator('summary').filter({ hasText: 'Course-group details' }).click();
        await page.locator('summary').filter({ hasText: 'Named-course review' }).click();
        const namedCourses = page.getByRole('region', { name: 'Named-course review table' });
        await namedCourses.locator('summary').filter({ hasText: '1 matching attempt' }).click();
        await expect(namedCourses).toContainText('Actual completion on 2026-08-07');
        await expect(namedCourses).toContainText(sincePursuitStart
            ? 'Pursuit starts on 2026-08-08' : 'Window starts on 2026-08-08 · Window ends on 2026-08-10');
        await expect(namedCourses).toContainText('Boundary dates are included.');
        await expect(namedCourses)
            .toContainText(sincePursuitStart ? 'Completed before the recorded pursuit start required by this group.'
                : "Completed before this group's permitted window.");
        const records = `/sis/students/${ids.student}/programs/${assignment}/degree-requirements/records/`;
        const review = await json(office, records + 'review/', { reason: 'Fictional retained placement observation.' });
        await json(office, records + 'confirm/', review);
        const recordedPath = progress.replace('degree-progress/', `degree-progress-records/${review.operation_id}/`);
        const originalReview = await json(page, recordedPath, undefined, {});
        expect(originalReview.summary.outcome).toBe('infeasible');
        const qualifyingDate = sincePursuitStart ? '2026-08-08' : '2026-08-09';
        await recordCompletion(state, qualifyingDate);
        const gradePath = `/sis/sections/${ids.placement_section}/students/${ids.student}/`;
        const grade = await json(office, gradePath + 'grade-choices/', { enrollment_id: enrollment });
        const receiptPath = gradePath + `academic-dates/${grade.enrollment_id}/receipts/${earlier.operation_id}/`;
        const saved = await json(office, receiptPath);
        expect(saved.changes.completed_on.after).toBe('2026-08-07');
        expect((await json(office, work + 'allocation/', {})).outcome).toBe('feasible');
        const refreshed = await json(page, progress, {}, {});
        expect(refreshed.allocation.outcome).toBe('feasible');
        expect(refreshed.allocation.eligibility_issues).not.toContain('completion_date_unknown');
        expect(refreshed.records.find(value => value.retained_grade?.code === 'A')).toMatchObject({
            completed_on: qualifyingDate,
            retained_grade: initialWork.retained_grade,
            attempted_milli: initialWork.attempted_milli,
            recorded_earned_milli: initialWork.recorded_earned_milli,
        });
        expect(JSON.stringify(refreshed)).not.toContain('Fictional verified completion evidence.');
        expect(await json(page, recordedPath, undefined, {})).toEqual(originalReview);
        expect(JSON.stringify(originalReview)).not.toContain('Fictional retained placement observation.');
        await page.goto('/portal/student/progress/');
        await page.getByRole('button', { name: /^Recorded reviews ·/ }).click();
        const recordsPanel = page.getByRole('region', { name: 'Recorded progress reviews', exact: true });
        await recordsPanel.getByRole('button', { name: /^Open review ·/ }).click();
        const summary = recordsPanel.getByRole('region', { name: 'Recorded progress summary', exact: true });
        await expect(summary).toContainText('A complete course-group placement was not found.');
        await expect(summary).toContainText('Credits from institutional work count toward this minimum.');
        await expect(summary).not.toContainText('Fictional retained placement observation.');
        const after = await facts(page);
        expect(stable(after)).toEqual(stable(before));
        expect(after.events).toBe(before.events + 3);
        expect(state.errors).toEqual([]);
    });
}

test('coursework expires in a fresh degree review while the accepted boundary-day review stays available', async ({ page }) => {
    const state = await startWork(page, 'review-age');
    const { office, ids, assignment } = state;
    await initialGrade(state, await register(page, ids.placement_section));
    const progress = `/portal/api/students/${ids.student}/programs/${assignment}/degree-progress/`;
    const records = `/sis/students/${ids.student}/programs/${assignment}/degree-requirements/records/`;
    expect((await json(page, progress, {}, {})).allocation.eligibility_issues).toContain('completion_date_unknown');
    await recordCompletion(state, '2026-08-08');
    expect((await page.request.post('/fixture/advance/?phase=course_age_boundary')).status()).toBe(200);
    const boundary = await json(page, progress, {}, {});
    expect(boundary.allocation.outcome).toBe('feasible');
    const review = await json(office, records + 'review/', { reason: 'Fictional boundary-day observation.' });
    await json(office, records + 'confirm/', review);
    const recordedPath = progress.replace('degree-progress/', `degree-progress-records/${review.operation_id}/`);
    const original = await json(page, recordedPath, undefined, {});
    expect(original.summary.outcome).toBe('feasible');
    const before = await facts(page);

    expect((await page.request.post('/fixture/advance/?phase=course_age_expired')).status()).toBe(200);
    const expired = await json(page, progress, {}, {});
    expect(expired.allocation.outcome).toBe('infeasible');
    const academicFacts = records => records.map(({ placement, ...facts }) => facts);
    expect(academicFacts(expired.records)).toEqual(academicFacts(boundary.records));
    expect(await json(page, recordedPath, undefined, {})).toEqual(original);
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.locator('summary').filter({ hasText: 'Course-group details' }).click();
    await page.locator('summary').filter({ hasText: 'Named-course review' }).click();
    const namedCourses = page.getByRole('region', { name: 'Named-course review table' });
    await namedCourses.locator('summary').filter({ hasText: '1 matching attempt' }).click();
    await expect(namedCourses).toContainText('Actual completion on 2026-08-08');
    await expect(namedCourses).toContainText('Earliest completion for the review on 2027-08-09 is 2026-08-09');
    await expect(namedCourses).toContainText('Completed too early for this group at the retained review date.');
    expect(await facts(page)).toEqual(before);
    expect(state.errors).toEqual([]);
});

test('a retained requirement-card grade floor excludes lower passing work until a verified correction', async ({ page }) => {
    const state = await startWork(page, 'card-grade');
    const { office, ids, assignment, work } = state;
    const placement = await register(page, ids.placement_section);
    const { base, enrollment } = await initialGrade(state, placement, 'B');
    const before = await facts(page);
    const progress = `/portal/api/students/${ids.student}/programs/${assignment}/degree-progress/`;
    const lower = await json(page, progress, {}, {});
    expect(lower.allocation.outcome).toBe('infeasible');
    const originalWork = lower.records.find(value => value.retained_grade?.code === 'B');
    expect(originalWork.recorded_earned_milli).toBe(3000);

    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.locator('summary').filter({ hasText: 'Course-group details' }).click();
    await expect(page.getByText('Requirement 1: Per-course minimum 3.5 grade points.')).toBeVisible();
    await page.locator('summary').filter({ hasText: 'Named-course review' }).click();
    const namedCourses = page.getByRole('region', { name: 'Named-course review table' });
    await namedCourses.locator('summary').filter({ hasText: '1 matching attempt' }).click();
    await expect(namedCourses).toContainText('This retained grade does not meet any applicable requirement card’s minimum.');

    const records = `/sis/students/${ids.student}/programs/${assignment}/degree-requirements/records/`;
    const recorded = await json(office, records + 'review/', { reason: 'Fictional private grade placement review.' });
    await json(office, records + 'confirm/', recorded);
    const recordedPath = progress.replace('degree-progress/', `degree-progress-records/${recorded.operation_id}/`);
    const original = await json(page, recordedPath, undefined, {});
    expect(original.summary.outcome).toBe('infeasible');
    const recordedGroup = original.summary.components[0].groups[0];
    expect(recordedGroup.gaps).toEqual(lower.allocation.groups[0].gaps);
    expect(recordedGroup.gaps).toMatchObject({ has_shortfall: true, credit_upper_bound_milli: 0 });
    expect(recordedGroup.coverage).toBeNull();

    const choices = await json(office, base + `students/${ids.student}/grade-choices/`, { enrollment_id: enrollment });
    const correction = await json(office, base + 'final-grades/review/', {
        student_id: ids.student,
        enrollment_id: choices.enrollment_id,
        grade_id: choices.items.find(item => item.code === 'A').id,
        version: 1,
        reason: 'Fictional verified correction to the recorded grade.',
    });
    await json(office, base + 'final-grades/commit/', {
        student_id: ids.student,
        review_token: correction.review_token,
    });
    expect((await json(office, work + 'allocation/', {})).outcome).toBe('feasible');
    const updated = await json(page, progress, {}, {});
    expect(updated.allocation.outcome).toBe('feasible');
    expect(updated.records.find(value => value.retained_grade?.code === 'A')).toMatchObject({
        attempted_milli: originalWork.attempted_milli,
        recorded_earned_milli: originalWork.recorded_earned_milli,
    });
    expect(await json(page, recordedPath, undefined, {})).toEqual(original);
    expect(JSON.stringify(original)).not.toContain('Fictional private grade placement review.');
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Recorded reviews ·/ }).click();
    const saved = page.getByRole('region', { name: 'Recorded progress reviews', exact: true });
    await saved.getByRole('button', { name: /^Open review ·/ }).click();
    const summary = saved.getByRole('region', { name: 'Recorded progress summary', exact: true });
    await expect(summary).toContainText('Per-course minimum 3.5 grade points.');
    await expect(summary).toContainText('A complete course-group placement was not found.');
    await expect(summary).toContainText('Verified eligible work fell short of this group’s requirements at that review.');
    const availability = summary.getByText('Recorded requirement availability', { exact: true });
    await availability.press('Enter');
    await expect(availability.locator('..')).toContainText('Required courses with eligible evidence: 0');
    await expect(summary.getByText('Recorded requirement checklist', { exact: true })).toHaveCount(0);
    await expect(summary).not.toContainText('Fictional private grade placement review.');
    expect(stable(await facts(page))).toEqual(stable(before));
    expect(state.errors).toEqual([]);
});

test('a transfer-only card keeps its credit minimum after a recovered waiver and later revocation', async ({ page }) => {
    const state = await startWork(page, 'card-origin');
    const { office, ids, assignment, work } = state;
    await initialGrade(state, await register(page, ids.placement_section), 'A');
    const before = await facts(page);
    const pursuit = `/sis/students/${ids.student}/programs/${assignment}/`;
    const progress = `/portal/api/students/${ids.student}/programs/${assignment}/degree-progress/`;
    const evidence = 'Fictional private waiver for a named course.';
    async function verify(waived) {
        const owner = await json(page, progress, {}, {});
        expect(owner.allocation.outcome).toBe('infeasible');
        expect((await json(office, work + 'allocation/', {})).outcome).toBe('infeasible');
        expect(owner.records.find(row => row.retained_grade?.code === 'A').recorded_earned_milli).toBe(3000);
        expect(JSON.stringify(owner)).not.toContain(evidence);
        const data = await json(office, pursuit + 'degree-adjustments/');
        expect(data.effective_minimums.waived_course_ids.includes(ids.degree_course)).toBe(waived);
        expect(data.effective_minimums.degree.min_credits_milli).toBe(6000);
        return data.courses.find(row => row.course_id === ids.degree_course);
    }
    const required = await verify(false);
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.locator('summary').filter({ hasText: 'Course-group details' }).click();
    await expect(page.getByText('Requirement 1: Transfer work only.')).toBeVisible();
    await page.locator('summary').filter({ hasText: 'Named-course review' }).click();
    const named = page.getByRole('region', { name: 'Named-course review table' });
    await named.locator('summary').filter({ hasText: '1 matching attempt' }).click();
    await expect(named).toContainText('No requirement card in this group accepts this work’s recorded origin.');

    await openRequirements(state);
    await b(office, 'Student exceptions').click();
    await b(office, 'Approve an exception').click();
    await b(office, `${required.code} · ${required.title}`).click();
    await office.getByLabel('Reason for student exception', { exact: true }).fill(evidence);
    await b(office, 'Review exception').click();
    const path = await recoverException(office);
    await verify(true);
    const records = pursuit + 'degree-requirements/records/';
    const review = await json(office, records + 'review/', { reason: 'Fictional retained source review.' });
    await json(office, records + 'confirm/', review);
    const saved = progress.replace('degree-progress/', `degree-progress-records/${review.operation_id}/`);
    const original = await json(page, saved, undefined, {});
    expect(original.summary.outcome).toBe('infeasible');
    expect(original.summary.components[0].groups[0]).toMatchObject({
        waived_course_count: 1,
        required_credits_milli: 3000,
        requirement_origins: [{ requirement: 1, credit_origin: 'transfer' }],
        coverage: null,
    });
    expect(JSON.stringify(original)).not.toContain(evidence);

    await b(office, 'Review revocation').click();
    await office.getByLabel('Reason for revocation', { exact: true }).fill('Fictional restoration of course requirement.');
    await b(office, 'Prepare revocation').click();
    const committed = office.waitForResponse(path);
    await b(office, 'Revoke reviewed exception').click();
    expect((await committed).status()).toBe(200);
    await verify(false);
    expect(await json(page, saved, undefined, {})).toEqual(original);
    expect(stable(await facts(page))).toEqual(stable(before));
    expect(state.errors).toEqual([]);
});

test('the student can inspect saved rule checks for the exact retained academic work', async ({ page }) => {
    test.setTimeout(120000);
    const state = await startWork(page, 'saved-rule-checks');
    const { ids, assignment, work, office } = state;
    await initialGrade(state, await register(page, ids.placement_section));
    const before = await facts(page);
    const path = `/portal/api/students/${ids.student}/programs/${assignment}/degree-progress/`;
    const scoped = await json(page, path, {}, {});
    const group = scoped.allocation.groups[0];
    expect(scoped.allocation.outcome).toBe('needs_review');
    expect(scoped.allocation.eligibility_issues).toContain('rule_facts_unknown');
    expect(group.placements).toEqual([]);
    const retained = group.course_rule_checks.find(check => check.requirement === 2 && check.outcome === 'matches');
    expect(retained).toBeDefined();
    expect(group.course_rule_checks.filter(check => check.record_index === retained.record_index)).toEqual([
        { requirement: 2, record_index: retained.record_index, outcome: 'matches' },
        { requirement: 3, record_index: retained.record_index, outcome: 'does_not_match' },
        { requirement: 4, record_index: retained.record_index, outcome: 'unknown' },
    ]);
    const staffProgress = await json(office, work + 'allocation/', {});
    expect(JSON.stringify(scoped)).not.toContain('DA.MATCH');
    expect(JSON.stringify(scoped)).not.toContain(ids.degree_course_version);
    expect(staffProgress.outcome).toBe('needs_review');
    const denied = await json(page, path, {}, { 'X-Fictional-Outsider': '1' }, 404);
    expect(denied).not.toHaveProperty('allocation');

    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.getByRole('button', { name: 'Open degree progress guide' }).click();
    await expect(page.getByText('Review missing saved course rule evidence', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Close progress guide' }).click();
    await page.getByText('Course-group details', { exact: true }).press('Enter');
    const toggle = page.getByText('Saved course rule checks', { exact: true });
    const checks = toggle.locator('..');
    await toggle.press('Enter');
    await expect(checks).toContainText('Actual completion date unavailable');
    await expect(checks.getByText('Matches the saved course conditions.', { exact: true }).first()).toBeVisible();
    await expect(checks.getByText('Does not match the saved course conditions.', { exact: true }).first()).toBeVisible();
    await expect(checks.getByText('Ask the registrar to verify the missing course information.', { exact: true }).first())
        .toBeVisible();
    await expect(checks).toContainText(scoped.records[retained.record_index].course_code);
    await checks.getByRole('combobox', { name: 'Filter checks by requirement' }).selectOption('4');
    await checks.getByRole('combobox', { name: 'Filter checks by course match' }).selectOption('unknown');
    await expect(checks.getByRole('listitem')).toHaveCount(group.course_rule_checks.filter(check =>
        check.requirement === 4 && check.outcome === 'unknown').length);
    await expect(checks).toContainText(scoped.records[retained.record_index].course_code);
    await expect(checks).toContainText('Recorded grade points 4');
    await expect(checks).toContainText('Recorded credit origin is institutional');
    await expect(checks).not.toContainText('DA.LEVEL');
    await expect(checks).not.toContainText('Matches the saved course conditions.');
    expect(await facts(page)).toEqual(before);
    expect(state.errors).toEqual([]);
});
