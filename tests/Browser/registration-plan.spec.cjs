const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const id = (n) => String(n).padStart(26, "0");
const student = id(1),
    a = id(2),
    b = id(3);
function review(options = {}) {
    return {
        student_id: student,
        sections: [a, b].map((section, i) => ({
            section: {
                id: section,
                code: `SEC.${i + 1}`,
                course_code: `COURSE.${i + 1}`,
                course_title: "Fictional <b>course</b>",
                credits_milli: 3000,
                ...(options.variable ? { student_selectable_credits: true, credit_policy: { minimum_milli: 1000, maximum_milli: 6000, increment_milli: 500 } } : {}),
                seats_remaining: 12,
                term_id: id(4),
                registration_window: { course_limit: options.courseLimit ?? 5 },
                term_starts_on: "2026-08-01",
                term_ends_on: "2026-12-18",
                active: true,
                prerequisite_courses: [],
            },
            student: {
                id: student,
                assignment_id: options.assignment || id(7),
                ...(options.variable ? { credits_milli: options.choices?.[section] ?? 3000 } : {}),
                issues: [],
                readiness: [],
                enrollment_id: null,
                prerequisites: { status: "not_required", course_statuses: [], missing_count: 0 },
                schedule: {
                    status: "clear",
                    blocked: false,
                    conflict_count: 0,
                    unpublished_count: 0,
                    conflicts: [],
                },
                charges: { currency: "USD", total_minor: 1000, items: [], problems: [] },
            },
        })),
        planned_schedule: {
            unpublished_count: 0,
            blocked: !!options.blocked,
            conflicts: options.blocked ? [{ section_code: "SEC.1", other_section_code: "SEC.2" }] : [],
        },
        term_course_limits: [{
            term_id: id(4), registered_courses: 1, selected_courses: 2,
            projected_courses: options.wrongCourseCount ? 2 : 3, course_limit: options.courseLimit ?? 5,
        }],
        totals: { USD: 2000 },
        issues: options.blocked ? ["Selected sections overlap."] : [],
        can_confirm: !options.blocked && (options.courseLimit ?? 5) >= 3,
        operation_id: id(9),
        revision: "a".repeat(64),
        review_token: "fictional-plan-proof",
    };
}
async function mock(page, options = {}) {
    const calls = [],
        errors = [];
    let failed = false;
    let reviewCount = 0;
    page.on("pageerror", (e) => errors.push(e.message));
    const courses = [a, b].map((section, i) => ({
        id: section,
        term_id: id(4),
        code: `SEC.${i + 1}`,
        section_code: `SEC.${i + 1}`,
        course_code: `COURSE.${i + 1}`,
        title: "Fictional course",
        term_code: "26/FA",
        credits_milli: 3000,
        capacity: 20,
        enrolled: 0,
        fee_minor: 1000,
        currency: "USD",
        web_registration: 1,
    }));
    await page.route(/\/(?:sis|portal\/api)\//, async (route) => {
        const req = route.request(),
            path = new URL(req.url()).pathname;
        const data = req.postData()
            ? JSON.parse(new URLSearchParams(req.postData()).get("_workspace_json"))
            : null;
        if (data) calls.push({ path, data, csrf: req.headers()["x-csrf-token"] });
        let result = { items: [], next_after: null };
        if (["/portal/api/student-links/", "/portal/api/registration-context/"].includes(path))
            result = {
                person: { id: id(5), given_name: "Alex", family_name: "Example" },
                students: [{ id: student, primary_program_id: id(6), active: 1, enrollments: [] }],
                applications: [],
                accounts: [],
                news: [],
                restrictions: [],
                transcript_requests: [],
            };
        else if (path.endsWith('/degree-programs/')) {
            if (options.deniedPursuits) return route.fulfill({ status: 403, json: { error: 'Fictional denied choices.' } });
            if (options.pursuitGate) await options.pursuitGate;
            result = { items: options.pursuits || [{ id: id(7), program_code: 'SECOND',
                program_title: 'Fictional second program', term_code: '26/FA', status: 'active' }],
                next_after: null };
            if (options.pagedPursuits) result = data.after ? { items: [{ id: id(8), program_code: 'LATER',
                program_title: 'Fictional later program', term_code: '26/FA', status: 'active' }], next_after: null }
                : { ...result, next_after: id(7) };
            Object.assign(result, { student_id: path.split('/')[4], after: data.after });
        }
        else if (path === "/portal/api/courses/" || path === "/sis/ui/data/sections/")
            result = { items: courses, next_after: null };
        else if (path === "/sis/ui/metrics/") result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === "/sis/ui/data/students/")
            result = {
                items: [
                    {
                        id: student,
                        person_id: id(5),
                        given_name: "Alex",
                        family_name: "Example",
                        institutional_id: "FICTIONAL",
                        active: true,
                    },
                ],
                next_after: null,
            };
        else if (path.endsWith("/record/"))
            result = {
                id: student,
                person_id: id(5),
                given_name: "Alex",
                family_name: "Example",
                institutional_id: "FICTIONAL",
                active: true,
                primary_program: { code: "BA", title: "Fictional program" },
                entry_term: { code: "26/FA" },
            };
        else if (path.includes("registration-plan") && path.endsWith("/review/")) {
            if (options.reviewGate && ++reviewCount === 1) {
                await options.reviewGate;
                return route.fulfill({ status: 403, json: { error: 'Fictional earlier review denied.' } });
            }
            if (options.stale && ++reviewCount === 1)
                return route.fulfill({
                    status: 409,
                    json: { error: "Fictional private server detail." },
                });
            result = review({ ...options, choices: options.swapCredits ? {} : data.credit_choices, assignment: options.wrongPursuit ? id(99) : data.assignment_id });
        } else if (path.includes("registration-plan") && path.endsWith("/commit/")) {
            if (options.commitFailure && !failed) {
                failed = true;
                return route.fulfill({ status: options.commitFailure, json: { error: 'Fictional changed context.' } });
            }
            if (options.uncertain && !failed) {
                failed = true;
                return route.fulfill({
                    status: 503,
                    json: { error: "Could not confirm the response. Retry this request." },
                });
            }
            result = { plan_id: id(9), student_id: student, created: data.section_ids.length,
                registrations: data.section_ids.map((section_id, i) => ({ section_id, enrollment_id: id(70 + i),
                    registered_milli: data.credit_choices?.[section_id] ?? 3000, status: 'N' })) };
        }
        await route.fulfill({ json: result, headers: { "Cache-Control": "private, no-store" } });
    });
    return { calls, errors };
}
async function staffPlan(page, options = {}) {
    const f = await mock(page, options);
    await page.goto("/admin/registration-plan-fixture/");
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator("#directory-search").fill("Alex");
    await page.locator("#directory-search").press("Enter");
    await page.getByRole("button", { name: "Alex Example", exact: true }).click();
    await page.getByRole("button", { name: "Plan registration", exact: true }).click();
    for (const section of [a, b]) {
        await page.getByRole("combobox", { name: "Add a course section", exact: true }).selectOption(section);
        await page.getByRole("button", { name: "Add section", exact: true }).click();
    }
    return f;
}
test("staff selects a schedule, revises it and confirms one accessible private request", async ({ page }) => {
    const f = await staffPlan(page);
    await page.getByRole("button", { name: "Review schedule", exact: true }).click();
    const drawer = page.locator("#drawer-body");
    await expect(drawer).toContainText("20.00");
    await expect(drawer.locator("b")).toHaveCount(0);
    await page.getByRole("button", { name: "Revise selection", exact: true }).click();
    await expect(drawer).toContainText("2 of 10 sections selected");
    await page.getByRole("button", { name: "Review schedule", exact: true }).click();
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const scan = await new AxeBuilder({ page })
        .include("#drawer-body")
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(scan.violations).toEqual([]);
    await page.getByRole("button", { name: "Confirm schedule", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("2 registrations created together");
    await expect(page.locator("#drawer-body")).toContainText("Schedule reference");
    const commit = f.calls.find((c) => c.path.endsWith("/registration-plans/commit/"));
    expect(commit).toMatchObject({
        data: { student_id: student, section_ids: [a, b], review_token: "fictional-plan-proof" },
        csrf: "fictional-test-token",
    });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});
test('registrar cannot leave or revise an unresolved schedule and can retry its exact confirmation', async ({ page }) => {
    const f = await staffPlan(page, { uncertain: true });
    const drawer = page.locator('#record-drawer');
    await drawer.getByRole('button', { name: 'Review schedule', exact: true }).click();
    const confirm = drawer.getByRole('button', { name: 'Confirm schedule', exact: true });
    await confirm.click();
    await expect(drawer.getByRole('alert').filter({ hasText: 'The schedule confirmation outcome is uncertain.' })).toBeFocused();
    await expect(drawer.getByRole('button', { name: 'Revise selection', exact: true })).toBeDisabled();
    await expect(drawer.getByRole('button', { name: 'Refresh schedule review', exact: true })).toBeDisabled();
    await page.keyboard.press('Escape');
    await expect(drawer).toBeVisible();
    await expect(drawer.getByRole('button', { name: 'Check saved schedule', exact: true })).toBeEnabled();
    await confirm.press('Enter');
    await expect(drawer).toContainText('2 registrations created together.');
    const commits = f.calls.filter(call => call.path.endsWith('/registration-plans/commit/'));
    expect(commits).toHaveLength(2);
    expect(commits[0]).toEqual(commits[1]);
    await expect(drawer.locator('[data-private-confirmation-pending]')).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(drawer).toBeHidden();
    expect(f.errors).toEqual([]);
});

test("student builds the same reviewed schedule and retries an uncertain confirmation with the original proof", async ({
    page,
}) => {
    const f = await mock(page, { uncertain: true, variable: true });
    await page.goto("/portal/student/registration/");
    await expect(page.getByRole("button", { name: "Add to schedule", exact: true })).toHaveCount(2);
    for (const add of await page.getByRole("button", { name: "Add to schedule", exact: true }).all())
        await add.click();
    await expect(page.getByRole("region", { name: "Your planned schedule" })).toContainText(
        "2 of 10 sections selected",
    );
    await page.getByRole("button", { name: "Review schedule", exact: true }).click();
    await expect(page.locator("#campus-dialog-body")).toContainText("Term-wide fees are counted once");
    const guide = page.locator('#campus-dialog-body [data-review-guide]');
    await expect(guide).toHaveCount(1);
    await guide.locator(':scope > summary').click();
    const requestCount = f.calls.length;
    await page.getByRole('button', { name: 'Show proposed charges', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Registration charges', exact: true }).first()).toBeFocused();
    expect(f.calls.length).toBe(requestCount);

    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const scan = await new AxeBuilder({ page })
        .include("#campus-dialog-body")
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(scan.violations).toEqual([]);
    await page.getByRole("button", { name: "Confirm schedule", exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'The schedule confirmation outcome is uncertain.' })).toBeFocused();
    await expect(page.getByLabel('SEC.1', { exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Refresh schedule review', exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Revise selection', exact: true })).toBeDisabled();
    await expect(page.getByRole("button", { name: "Confirm schedule", exact: true })).toBeEnabled();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toBeVisible();
    await page.getByRole("button", { name: "Confirm schedule", exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    const commits = f.calls.filter((c) => c.path.endsWith("/registration-plan/commit/"));
    expect(commits).toHaveLength(2);
    expect(commits[0]).toEqual(commits[1]);
    expect(commits[0].csrf).toBe("fictional-test-token");
    expect(commits[0].data.assignment_id).toBe(id(7));
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});
test("blocked proposed meetings disable confirmation and stale reviews retain the selection", async ({
    page,
}) => {
    const f = await staffPlan(page, { blocked: true });
    await page.getByRole("button", { name: "Review schedule", exact: true }).click();
    await expect(page.getByRole("button", { name: "Confirm schedule", exact: true })).toBeDisabled();
    await expect(page.locator("#drawer-body")).toContainText("SEC.1 overlaps SEC.2");
    expect(f.calls.some((c) => c.path.endsWith("/commit/"))).toBe(false);
});

test("a multi-section schedule explains a term course limit and preserves the selection", async ({ page }) => {
    const f = await staffPlan(page, { courseLimit: 2 });
    await page.getByRole('button', { name: 'Review schedule', exact: true }).click();
    const limits = page.getByRole('region', { name: 'Term course limits', exact: true });
    await expect(limits).toContainText('1 registered + 2 selected = 3 of 2 allowed.');
    await expect(limits).toContainText('Reduce this term’s selection by at least 1.');
    await expect(page.getByRole('button', { name: 'Confirm schedule', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Revise selection', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('2 of 10 sections selected');
    expect(f.calls.some(c => c.path.endsWith('/commit/'))).toBe(false);
});

test("a mismatched term count clears the review before allowing confirmation", async ({ page }) => {
    const f = await staffPlan(page, { wrongCourseCount: true });
    await page.getByRole('button', { name: 'Review schedule', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Term course limits', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm schedule', exact: true })).toHaveCount(0);
    expect(f.calls.some(c => c.path.endsWith('/commit/'))).toBe(false);
});

test("a stale review leaves a path back to the unchanged selection without confirming", async ({ page }) => {
    const f = await staffPlan(page, { stale: true });
    await page.getByRole("button", { name: "Review schedule", exact: true }).click();
    const drawer = page.locator('#drawer-body');
    await expect(drawer.getByRole('alert').filter({ hasText: 'This schedule review is no longer valid.' })).toBeFocused();
    await expect(drawer).not.toContainText('Fictional private server detail.');
    await expect(drawer.getByRole('button', { name: 'Confirm schedule', exact: true })).toHaveCount(0);
    await page.getByRole("button", { name: "Revise selection", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("2 of 10 sections selected");
    expect(f.calls.some((c) => c.path.endsWith("/commit/"))).toBe(false);
});


test('student chooses different exact quantities per planned section and edits invalidate confirmation', async ({ page }) => {
    const f = await mock(page, { variable: true });
    await page.goto('/portal/student/registration/');
    await expect(page.getByRole('button', { name: 'Add to schedule', exact: true })).toHaveCount(2);
    for (const add of await page.getByRole('button', { name: 'Add to schedule', exact: true }).all()) await add.click();
    await page.getByRole('button', { name: 'Review schedule', exact: true }).click();
    await page.getByLabel('SEC.1', { exact: true }).fill('1.5');
    await page.getByLabel('SEC.2', { exact: true }).fill('4.5');
    await expect(page.getByRole('button', { name: 'Confirm schedule', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Refresh schedule review', exact: true }).click();
    await expect(page.getByLabel('SEC.1', { exact: true })).toHaveValue('1.5');
    await expect(page.getByLabel('SEC.2', { exact: true })).toHaveValue('4.5');
    await page.setViewportSize({ width: 320, height: 812 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include('#campus-dialog-body').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await page.screenshot({ path: '/tmp/etsis-student-credits-phone.png', fullPage: true });
    await page.getByRole('button', { name: 'Confirm schedule', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    expect(f.calls.find(call => call.path.endsWith('/commit/')).data.credit_choices).toEqual({ [a]: 1500, [b]: 4500 });
    await expect(page.getByText('Credits at registration: 1.5', { exact: true })).toBeVisible();
    await expect(page.getByText('Credits at registration: 4.5', { exact: true })).toBeVisible();
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test('multiple active schedule pursuits require an explicit choice and ignore a detached earlier denial', async ({ page }) => {
    let release;
    const reviewGate = new Promise(resolve => { release = resolve; });
    const f = await mock(page, { reviewGate, pursuits: [
        { id: id(7), program_code: 'FIRST', program_title: 'Fictional first program', term_code: '26/FA', status: 'active' },
        { id: id(8), program_code: 'SECOND', program_title: 'Fictional second program', term_code: '26/FA', status: 'active' },
        { id: id(10), program_code: 'CLOSED', program_title: 'Fictional closed program', term_code: '26/FA', status: 'closed' },
    ] });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Add to schedule', exact: true }).first().click();
    const selector = page.getByLabel('Program pursuit for this schedule', { exact: true });
    await expect(selector.locator('option')).toHaveCount(3);
    const review = page.getByRole('button', { name: 'Review schedule', exact: true });
    await expect(review).toBeDisabled();
    await selector.selectOption(id(7));
    const first = page.waitForRequest(request => request.url().includes('/registration-plan/review/'));
    await review.click(); await first;
    await page.getByRole('button', { name: 'Revise selection', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    await selector.selectOption(id(8));
    // The fixture returns two reviewed sections, matching the two selected sections.
    await page.getByRole('button', { name: 'Add to schedule', exact: true }).nth(1).click();
    await review.click();
    const confirm = page.getByRole('button', { name: 'Confirm schedule', exact: true });
    await expect(confirm).toBeEnabled();
    release();
    await expect(page.locator('#campus-dialog-body')).toContainText('SECOND · Fictional second program');
    await expect(confirm).toBeEnabled();
    await confirm.click();
    await expect(page.getByRole('dialog')).toBeHidden();
    expect(f.calls.find(call => call.path.endsWith('/registration-plan/commit/')).data.assignment_id).toBe(id(8));
    expect(f.errors).toEqual([]);
});

test('denied schedule pursuit choices clear the private workspace and cannot open confirmation', async ({ page }) => {
    const f = await mock(page, { deniedPursuits: true });
    await page.goto('/portal/student/registration/');
    await expect(page.getByRole('alert').filter({ hasText: 'Private registration details and your schedule draft have been cleared' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Add to schedule', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Review schedule', exact: true })).toHaveCount(0);
    expect(f.calls.some(call => call.path.includes('/registration-plan/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

for (const status of [403, 409]) test(`schedule confirmation ${status} clears denied detail or requires fresh review`, async ({ page }) => {
    const f = await mock(page, { commitFailure: status });
    await page.goto('/portal/student/registration/');
    await expect(page.getByRole('button', { name: 'Add to schedule', exact: true })).toHaveCount(2);
    for (const add of await page.getByRole('button', { name: 'Add to schedule', exact: true }).all()) await add.click();
    await page.getByRole('button', { name: 'Review schedule', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm schedule', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm schedule', exact: true })).toBeHidden();
    if (status === 403) {
        await expect(page.getByRole('alert').filter({ hasText: 'Private registration details and your schedule draft have been cleared' }).last()).toBeFocused();
        await expect(page.locator('#campus-dialog-body table')).toHaveCount(0);
        await expect(page.getByLabel('Program pursuit for this schedule', { exact: true })).toHaveCount(0);
    } else {
        await expect(page.getByRole('alert').filter({ hasText: 'This schedule review is no longer valid.' })).toBeFocused();
        await expect(page.getByRole('region', { name: 'Schedule reference' })).toHaveCount(0);
        await expect(page.locator('#campus-dialog-body [data-private-confirmation-pending]')).toHaveCount(0);
        await page.getByRole('button', { name: 'Refresh schedule review', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Confirm schedule', exact: true })).toBeEnabled();
    }
    expect(f.calls.filter(call => call.path.endsWith('/commit/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('a student can retry a stale schedule with the original sections and pursuit before confirmation', async ({ page }) => {
    const f = await mock(page, { stale: true });
    await page.goto('/portal/student/registration/');
    const add = page.getByRole('button', { name: 'Add to schedule', exact: true });
    await expect(add).toHaveCount(2);
    for (const button of await add.all()) await button.click();
    await page.getByRole('button', { name: 'Review schedule', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Review schedule' });
    await expect(dialog.getByRole('alert')).toContainText('This schedule review is no longer valid.');
    await expect(dialog.getByRole('alert')).toBeFocused();
    await expect(dialog.getByRole('button', { name: 'Confirm schedule', exact: true })).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Refresh schedule review', exact: true }).press('Enter');
    await expect(dialog.getByRole('button', { name: 'Confirm schedule', exact: true })).toBeEnabled();
    const reads = f.calls.filter(call => call.path.endsWith('/registration-plan/review/'));
    expect(reads).toHaveLength(2);
    expect(reads[1].data).toEqual(reads[0].data);
    expect(f.calls.some(call => call.path.endsWith('/commit/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('a schedule review for another pursuit cannot enable confirmation', async ({ page }) => {
    const f = await mock(page, { wrongPursuit: true });
    await page.goto('/portal/student/registration/');
    await expect(page.getByRole('button', { name: 'Add to schedule', exact: true })).toHaveCount(2);
    for (const add of await page.getByRole('button', { name: 'Add to schedule', exact: true }).all()) await add.click();
    await page.getByRole('button', { name: 'Review schedule', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Course registration' });
    await expect(dialog.getByRole('alert')).toContainText('Private registration details and your schedule draft have been cleared');
    await expect(dialog.getByRole('alert')).toBeFocused();
    await expect(page.getByLabel('Program pursuit for this schedule', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm schedule', exact: true })).toHaveCount(0);
    expect(f.calls.some(call => call.path.endsWith('/commit/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('a pursuit beyond the first page remains selectable without assuming the first active choice', async ({ page }) => {
    const f = await mock(page, { pagedPursuits: true });
    await page.goto('/portal/student/registration/');
    await expect(page.getByRole('button', { name: 'Add to schedule', exact: true })).toHaveCount(2);
    await expect(page.getByRole('button', { name: 'Add to schedule', exact: true })).toHaveCount(2);
    for (const add of await page.getByRole('button', { name: 'Add to schedule', exact: true }).all()) await add.click();
    const choices = page.getByLabel('Program pursuit for this schedule', { exact: true });
    await expect(choices).toBeEnabled();
    await expect(choices).toHaveValue('');
    await expect(page.getByRole('button', { name: 'Review schedule', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Load more program pursuits', exact: true }).click();
    await expect(choices.locator('option')).toHaveCount(3);
    await choices.selectOption(id(8));
    await page.getByRole('button', { name: 'Review schedule', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('LATER · Fictional later program');
    await page.getByRole('button', { name: 'Refresh schedule review', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm schedule', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    expect(f.calls.filter(call => call.path.endsWith('/registration-plan/review/')).map(call => call.data.assignment_id))
        .toEqual([id(8), id(8)]);
    expect(f.calls.find(call => call.path.endsWith('/commit/')).data.assignment_id).toBe(id(8));
    expect(f.calls.filter(call => call.path.endsWith('/degree-programs/')).map(call => call.data.after)).toEqual([null, id(7)]);
    expect(f.errors).toEqual([]);
});

for (const mismatch of ['student', 'row owner', 'duplicate section', 'different section', 'revoked access']) {
    test('staff schedule clears private details after ' + mismatch, async ({ page }) => {
        const f = await staffPlan(page, { commitFailure: mismatch === 'revoked access' ? 403 : null });
        const drawer = page.locator('#drawer-body');
        const button = name => drawer.getByRole('button', { name, exact: true });
        if (mismatch !== 'revoked access') {
            const data = review();
            if (mismatch === 'student') data.student_id = id(98);
            if (mismatch === 'row owner') data.sections[1].student.id = id(98);
            if (mismatch === 'duplicate section') data.sections[1].section.id = a;
            if (mismatch === 'different section') data.sections[1].section.id = id(99);
            await page.route('**/registration-plans/review/', route => route.fulfill({ json: data }));
        }
        await button('Review schedule').click();
        if (mismatch === 'revoked access') {
            await expect(button('Confirm schedule')).toBeEnabled();
            await button('Refresh schedule review').evaluate(element => { window.oldRefresh = element; });
            await button('Revise selection').evaluate(element => { window.oldRevise = element; });
            await button('Confirm schedule').click();
        }
        const alert = drawer.getByRole('alert').filter({ hasText: 'Private schedule details have been cleared' });
        await expect(alert).toBeFocused();
        if (mismatch === 'revoked access') await page.evaluate(() => {
            window.oldRefresh.click();
            window.oldRevise.click();
        });
        await expect(alert).toBeVisible();
        await expect(drawer).not.toContainText(/Alex Example|SEC\.[12]|20\.00|FICTIONAL/);
        await expect(button('Revise selection')).toHaveCount(0);
        await expect(button('Confirm schedule')).toHaveCount(0);
        expect(f.calls.filter(call => call.path.endsWith('/commit/'))).toHaveLength(mismatch === 'revoked access' ? 1 : 0);
        expect(f.errors).toEqual([]);
    });
}

for (const [title, path, label] of [
    ['course registration', 'registration', 'Registration reference'],
    ['schedule', 'schedule', 'Schedule reference'],
    ['section change', 'section-change', 'Section change reference'],
    ['course drop or withdrawal', 'drop', 'Drop or withdrawal reference'],
]) {
    test('staff ' + path + ' lookup retries a missing reference and retires a mismatched receipt', async ({ page }) => {
        const f = await mock(page);
        await page.goto('/admin/registration-plan-fixture/');
        await page.locator('.workspace-nav-link[data-workspace="students"]').click();
        await page.locator('#directory-search').fill('Alex');
        await page.locator('#directory-search').press('Enter');
        await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
        const drawer = page.locator('#drawer-body');
        await drawer.getByRole('button', { name: 'Find saved ' + title, exact: true }).click();
        const field = drawer.getByLabel(label, { exact: true });
        await field.evaluate(input => { window.previousReference = input; });
        await drawer.getByRole('button', { name: 'Back to student', exact: true })
            .evaluate(button => { window.previousBack = button; });
        let reads = 0;
        await page.route('**/students/' + student + '/' + path + '-receipts/*/', route => {
            reads++;
            if (reads === 1) return route.fulfill({ status: 404, json: {} });
            return route.fulfill({ json: { student_id: id(22), operation_id: id(8), change_id: id(8),
                plan_id: id(8), batch_id: id(8), grade_code: 'Foreign evidence' } });
        });
        await field.fill(id(7));
        await field.press('Enter');
        await expect(drawer.getByRole('alert')).toBeFocused();
        await expect(field).toHaveValue(id(7));
        await field.fill(id(8));
        await field.press('Enter');
        await expect(field).toHaveCount(0);
        await page.evaluate(() => {
            window.previousBack.click();
            window.previousReference.form.requestSubmit();
        });
        await expect(drawer.getByRole('alert')).toBeFocused();
        await expect(drawer).not.toContainText(/Alex Example|Foreign evidence|FICTIONAL/);
        await expect(drawer.getByRole('button', { name: 'Back to student', exact: true })).toHaveCount(0);
        expect(await page.evaluate(() => window.previousReference.value)).toBe('');
        expect(reads).toBe(2);
        expect(f.errors).toEqual([]);
    });
}

test('a student refreshes registrations after an interruption while keeping a planned section and pursuit', async ({ page }) => {
    const f = await mock(page);
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Add to schedule', exact: true }).first().click();
    const review = page.getByRole('button', { name: 'Review schedule', exact: true });
    await expect(review).toBeEnabled();
    const draft = page.locator('[data-planned-section]');
    await expect(draft).toHaveCount(1);
    const pursuit = page.getByLabel('Program pursuit for this schedule', { exact: true });
    const chosen = await pursuit.inputValue();
    const refresh = page.getByRole('button', { name: 'Refresh registered sections', exact: true });
    let reads = 0;
    await page.route('**/portal/api/registration-context/', route => {
        expect(route.request().headers()['x-profile-person']).toBe(id(5));
        if (++reads === 1) return route.abort('failed');
        const record = { id: id(13), section_id: b, section_code: 'SEC.2', course_code: 'COURSE.2', status: reads === 2 ? 'A' : 'W' };
        return route.fulfill({ json: { person: { id: id(5) },
            students: [{ id: student, primary_program_id: id(6), enrollments: [record] }] } });
    });
    await refresh.press('Enter');
    await expect(page.getByRole('alert').filter({ hasText: 'Could not update your sections' })).toBeFocused();
    await expect(review).toBeEnabled();
    await refresh.press('Enter');
    const old = page.getByRole('button', { name: 'Drop / withdraw', exact: true });
    await expect(old).toBeVisible();
    const detached = await old.elementHandle();
    await refresh.press('Enter');
    await expect(page.getByRole('table', { name: 'Your course registrations' })).toContainText('Withdrawn');
    await expect(old).toHaveCount(0);
    await detached.evaluate(element => { document.body.append(element); element.click(); element.remove(); });
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(pursuit).toHaveValue(chosen);
    await expect(draft).toHaveCount(1);
    await expect(review).toBeEnabled();
    expect(f.calls.filter(call => /drop-review|registration-plan/.test(call.path))).toEqual([]);
    expect(f.errors).toEqual([]);
});

for (const problem of ['person', 'student', 'duplicate', 'denied']) {
    test('a changed registration context clears planned sections on refresh — ' + problem, async ({ page }) => {
        const f = await mock(page);
        await page.goto('/portal/student/registration/');
        await page.getByRole('button', { name: 'Add to schedule', exact: true }).first().click();
        await expect(page.locator('[data-planned-section]')).toHaveCount(1);
        const record = { id: id(13), section_id: b, section_code: 'Private section', course_code: 'COURSE.2', status: 'W' };
        await page.route('**/portal/api/registration-context/', route => route.fulfill({
            status: problem === 'denied' ? 403 : 200, json: {
                person: { id: problem === 'person' ? id(8) : id(5) },
                students: [{ id: problem === 'student' ? id(9) : student, primary_program_id: id(6),
                    enrollments: problem === 'duplicate' ? [record, record] : [record] }],
            },
        }));
        await page.getByRole('button', { name: 'Refresh registered sections', exact: true }).press('Enter');
        await expect(page.getByRole('alert').filter({ hasText: 'Private registration details' })).toBeFocused();
        await expect(page.locator('[data-planned-section]')).toHaveCount(0);
        await expect(page.locator('body')).not.toContainText('Private section');
        expect(f.errors).toEqual([]);
    });
}

function registrations(first, count = 100) {
    const enrollments = Array.from({ length: count }, (_, i) => ({
        id: id(first - i), section_id: id(1000 + first - i), section_code: 'SEC.' + (first - i),
        course_code: 'HISTORY.' + (first - i), status: 'C',
    }));
    return { enrollments, next_after: count === 100 ? enrollments.at(-1).id : null };
}

async function registrationPages(page) {
    const fixture = await mock(page);
    await page.route('**/portal/api/registration-context/', route => route.fulfill({ json: {
        person: { id: id(5) }, students: [{ id: student, primary_program_id: id(6), ...registrations(500) }],
    } }));
    return fixture;
}

test('registered sections page back and forth without losing the schedule', async ({ page }) => {
    const f = await registrationPages(page);
    const cursors = [];
    await page.route('**/portal/api/registered-sections/', route => {
        const { after } = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        cursors.push(after);
        return route.fulfill({ json: { person_id: id(5), student_id: student, enrollment_id: null, after,
            ...(after === id(401) ? registrations(400) : registrations(300, 1)) } });
    });
    await page.goto('/portal/student/registration/');
    const press = name => page.getByRole('button', { name, exact: true }).press('Enter');
    await page.getByRole('button', { name: 'Add to schedule', exact: true }).first().click();
    const pursuit = page.getByLabel('Program pursuit for this schedule', { exact: true });
    const chosen = await pursuit.inputValue();
    const list = page.getByRole('table', { name: 'Your course registrations' });
    for (const [label, first] of [['Older', 400], ['Older', 300], ['Newer', 400], ['Return to latest', 500]]) {
        await press(label + ' registered sections');
        await expect(list).toContainText('HISTORY.' + first);
        await expect(pursuit).toHaveValue(chosen);
        await expect(page.locator('[data-planned-section]')).toHaveCount(1);
    }
    expect(cursors).toEqual([id(401), id(301), id(401)]);
    expect(f.errors).toEqual([]);
});

for (const problem of ['owner', 'cursor', 'student', 'order']) {
    test('registered sections reject mismatched pages — ' + problem, async ({ page }) => {
        const f = await registrationPages(page);
        await page.route('**/portal/api/registered-sections/', route => route.fulfill({ json: {
            person_id: problem === 'owner' ? id(9) : id(5), student_id: problem === 'student' ? id(7) : student,
            after: problem === 'cursor' ? id(402) : id(401), enrollment_id: null,
            ...registrations(problem === 'order' ? 402 : 400, 1),
        } }));
        await page.goto('/portal/student/registration/');
        await page.getByRole('button', { name: 'Older registered sections' }).press('Enter');
        await expect(page.getByRole('alert').filter({ hasText: 'Private registration details' })).toBeFocused();
        await expect(page.locator('body')).not.toContainText('HISTORY.');
        expect(f.errors).toEqual([]);
    });
}

for (const fault of ['retry', 'mismatch', 'late']) {
    test('lookup by enrollment reference protects the current plan — ' + fault, async ({ page }) => {
        const f = await mock(page);
        let resolve, arrive, reads = 0;
        const pending = new Promise(done => { resolve = done; });
        const started = new Promise(done => { arrive = done; });
        await page.route('**/portal/api/registered-sections/', async route => {
            const { enrollment_id } = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
            if (++reads === 1) {
                arrive();
                if (fault === 'retry') return route.abort();
                if (fault === 'late') await pending;
            }
            return route.fulfill({ json: { person_id: id(5), student_id: student, enrollment_id, after: null,
                ...registrations(fault === 'mismatch' ? 402 : Number(enrollment_id), 1) } });
        });
        await page.goto('/portal/student/registration/');
        await page.getByRole('button', { name: 'Add to schedule', exact: true }).first().click();
        await page.getByText('Find a registered section by enrollment reference', { exact: true }).click();
        const field = page.getByLabel('Enrollment reference', { exact: true });
        await field.fill('bad');
        await field.press('Enter');
        await expect(field).toHaveAttribute('aria-invalid', 'true');
        await field.fill(id(400));
        await field.press('Enter');
        await started;
        if (fault === 'mismatch') {
            await expect(page.getByRole('alert').filter({ hasText: 'Private registration details' })).toBeFocused();
            await expect(page.locator('[data-planned-section]')).toHaveCount(0);
            await expect(page.locator('body')).not.toContainText('HISTORY.');
        } else {
            if (fault === 'retry') {
                await expect(page.getByRole('alert').filter({ hasText: 'Could not update your sections' })).toBeFocused();
                await field.press('Enter');
            } else {
                await page.evaluate(ref => { location.hash = 'enrollment-' + ref; }, id(401));
            }
            const list = page.getByRole('table', { name: 'Your course registrations' });
            const chosen = fault === 'late' ? 'HISTORY.401' : 'HISTORY.400';
            await expect(list.getByText(chosen, { exact: true })).toBeFocused();
            if (fault === 'late') {
                const finished = page.waitForResponse('**/portal/api/registered-sections/');
                resolve();
                await finished;
                await page.evaluate(() => new Promise(done => requestAnimationFrame(() => requestAnimationFrame(done))));
                await expect(list).not.toContainText('HISTORY.400');
            }
            await expect(list).toContainText(chosen);
            await expect(page.locator('[data-planned-section]')).toHaveCount(1);
        }
        expect(f.errors).toEqual([]);
    });
}

for (const office of [false, true]) test(`${office ? 'staff' : 'student'} keep unfinished credits through revision without sending an invalid choice`, async ({ page }) => {
    const f = office ? await staffPlan(page, { variable: true }) : await mock(page, { variable: true });
    const button = name => page.getByRole('button', { name, exact: true });
    if (!office) {
        await page.goto('/portal/student/registration/');
        await expect(button('Add to schedule')).toHaveCount(2);
        for (const add of await button('Add to schedule').all()) await add.click();
    }
    const first = page.getByLabel('SEC.1', { exact: true });
    const second = page.getByLabel('SEC.2', { exact: true });
    await button('Review schedule').click();
    await first.fill('1.5');
    await second.fill('4.2');
    await button('Revise selection').click();
    await button('Review schedule').click();
    await expect(first).toHaveValue('1.5');
    await expect(second).toHaveValue('4.2');
    await expect(button('Confirm schedule')).toBeDisabled();
    await expect(page.getByRole('region', { name: 'Schedule reference' })).toHaveCount(0);
    expect(f.calls.filter(c => c.path.includes('registration-plan') && c.path.endsWith('review/')).at(-1)
        .data.credit_choices).toEqual({ [a]: 1500 });
    await second.fill('4.5');
    await button('Refresh schedule review').click();
    await expect(button('Confirm schedule')).toBeEnabled();
    await button('Confirm schedule').click();
    await expect.poll(() => f.calls.find(c => c.path.endsWith('/commit/'))?.data.credit_choices)
        .toEqual({ [a]: 1500, [b]: 4500 });
    expect(f.errors).toEqual([]);
});

for (const office of [false, true]) {
    test((office ? 'staff' : 'student') + ' refuses a plan reviewed for another credit quantity', async ({ page }) => {
        const options = { variable: true, swapCredits: true };
        const f = office ? await staffPlan(page, options) : await mock(page, options);
        const button = name => page.getByRole('button', { name, exact: true });
        if (!office) {
            await page.goto('/portal/student/registration/');
            await expect(button('Add to schedule')).toHaveCount(2);
            for (const add of await button('Add to schedule').all()) await add.click();
        }
        await button('Review schedule').click();
        await page.getByLabel('SEC.1', { exact: true }).fill('1.5');
        await button('Refresh schedule review').click();
        if (office) await expect(page.getByText('Access changed. Private schedule details have been cleared.', { exact: true })).toBeVisible();
        else await expect(page.getByRole('dialog').getByRole('alert')).toBeFocused();
        await expect(button('Confirm schedule')).toHaveCount(0);
        expect(f.calls.some(call => call.path.endsWith('/commit/'))).toBe(false);
        expect(f.errors).toEqual([]);
    });
}
