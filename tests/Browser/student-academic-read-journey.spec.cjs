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
async function startWork(page, placement = '') {
    const state = await ready(page, placement);
    state.assigned = await assign(
        state,
        state.ids.degree_requirements_1,
        '2026-08-01',
    );
    state.work = state.degree + 'academic-work/';
    return state;
}
async function openWork(state) {
    await openRequirements(state);
    await b(state.office, 'Academic work').click();
    await expect(b(state.office, 'Refresh academic work')).toBeEnabled();
}
async function initialGrade(state, section = state.ids.section, code = 'A') {
    const { office, ids } = state,
        base = `/sis/sections/${section}/`,
        choices = await json(
            office,
            base + `students/${ids.student}/grade-choices/`,
            {},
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
    for (const section of ids.academic_read_sections) await register(page, section);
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
    const grade = await initialGrade(state, ids.placement_section);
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
    await register(page, ids.placement_section);
    await initialGrade(state, ids.placement_section); await openRequirements(state);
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
    await register(page, ids.placement_section);
    await initialGrade(state, ids.placement_section);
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

test('different course publication needs a reviewed student exception and returns to review after revocation', async ({ page }) => {
    const state = await startWork(page, 'different');
    const { office, ids, assignment, work } = state;
    await register(page, ids.placement_section);
    await initialGrade(state, ids.placement_section);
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
    await verify(true);
    await b(office, 'Review revocation').click();
    await office.getByLabel('Reason for revocation', { exact: true }).fill('Fictional review restores original requirement.');
    await b(office, 'Prepare revocation').click();
    const committed = office.waitForResponse(path);
    await b(office, 'Revoke reviewed exception').click();
    expect((await committed).status()).toBe(200);
    await verify(false);
    expect(state.errors).toEqual([]);
});

test('a verified completion date resolves a retained course placement window', async ({ page }) => {
    const state = await startWork(page, 'completion');
    const { office, ids, assignment, work } = state;
    await register(page, ids.placement_section);
    await initialGrade(state, ids.placement_section);
    const before = await facts(page);
    const progress = `/portal/api/students/${ids.student}/programs/${assignment}/degree-progress/`;
    const initial = await json(page, progress, {}, {});
    expect(initial.allocation.eligibility_issues).toContain('completion_date_unknown');
    const initialWork = initial.records.find(value => value.retained_grade?.code === 'A');
    expect(initialWork).toMatchObject({ completed_on: null, recorded_earned_milli: 3000 });
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await b(page, 'Open degree progress guide').click();
    await b(page, 'What should I review next?').click();
    await expect(page.getByRole('complementary', { name: 'Degree progress guide', exact: true }))
        .toContainText('Review actual completion dates');

    async function recordCompletion(date) {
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
    const earlier = await recordCompletion('2026-08-07');
    const outside = await json(page, progress, {}, {});
    expect(outside.allocation.outcome).toBe('infeasible');
    expect(outside.allocation.eligibility_issues).not.toContain('completion_date_unknown');
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.locator('summary').filter({ hasText: 'Course-group details' }).click();
    await page.locator('summary').filter({ hasText: 'Named-course review' }).click();
    const namedCourses = page.getByRole('region', { name: 'Named-course review table' });
    await namedCourses.locator('summary').filter({ hasText: '1 matching attempt' }).click();
    await expect(namedCourses)
        .toContainText("Completed before this group's permitted window.");
    const records = `/sis/students/${ids.student}/programs/${assignment}/degree-requirements/records/`;
    const review = await json(office, records + 'review/', { reason: 'Fictional retained placement observation.' });
    await json(office, records + 'confirm/', review);
    const recordedPath = progress.replace('degree-progress/', `degree-progress-records/${review.operation_id}/`);
    const originalReview = await json(page, recordedPath, undefined, {});
    expect(originalReview.summary.outcome).toBe('infeasible');
    await recordCompletion('2026-08-09');
    const gradePath = `/sis/sections/${ids.placement_section}/students/${ids.student}/`;
    const grade = await json(office, gradePath + 'grade-choices/', {});
    const receiptPath = gradePath + `academic-dates/${grade.enrollment_id}/receipts/${earlier.operation_id}/`;
    const saved = await json(office, receiptPath);
    expect(saved.changes.completed_on.after).toBe('2026-08-07');
    expect((await json(office, work + 'allocation/', {})).outcome).toBe('feasible');
    const refreshed = await json(page, progress, {}, {});
    expect(refreshed.allocation.outcome).toBe('feasible');
    expect(refreshed.allocation.eligibility_issues).not.toContain('completion_date_unknown');
    expect(refreshed.records.find(value => value.retained_grade?.code === 'A')).toMatchObject({
        completed_on: '2026-08-09',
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
    await expect(summary).not.toContainText('Fictional retained placement observation.');
    const after = await facts(page);
    expect(stable(after)).toEqual(stable(before));
    expect(after.events).toBe(before.events + 3);
    expect(state.errors).toEqual([]);
});

test('a retained requirement-card grade floor excludes lower passing work until a verified correction', async ({ page }) => {
    const state = await startWork(page, 'card-grade');
    const { office, ids, assignment, work } = state;
    await register(page, ids.placement_section);
    const { base } = await initialGrade(state, ids.placement_section, 'B');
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

    const choices = await json(office, base + `students/${ids.student}/grade-choices/`, {});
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
    await expect(summary).not.toContainText('Fictional private grade placement review.');
    expect(stable(await facts(page))).toEqual(stable(before));
    expect(state.errors).toEqual([]);
});
