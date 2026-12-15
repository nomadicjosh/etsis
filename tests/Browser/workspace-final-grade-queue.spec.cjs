const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const id = (number) => String(number).padStart(26, "0");

// All institutional endpoints use fictional responses; no application database is opened.
async function fixture(
    page,
    {
        interruptedCommit = false,
        postedDuringReview = false,
        noScale = false,
        holdCommit = false,
        ambiguousProgram = false,
        coursework = false,
        worksheet = false,
        changedEnrollment = false,
        wrongRoster = false,
        interruptedRosterPage = false,
    } = {},
) {
    const section = id(801),
        grade = id(802),
        calls = [],
        posted = new Map(),
        errors = [];
    const rows = [
        {
            id: id(813),
            student_id: id(823),
            given_name: "Alex",
            family_name: "Example",
            institutional_id: "F-1",
            status: "A",
            grade_code: null,
        },
        {
            id: id(812),
            student_id: id(822),
            given_name: "Jamie",
            family_name: "Example",
            institutional_id: "F-2",
            status: "N",
            grade_code: null,
        },
        {
            id: id(811),
            student_id: id(821),
            given_name: "Rowan",
            family_name: "Other",
            institutional_id: "F-3",
            status: "A",
            grade_code: null,
        },
    ];
    let releaseCommit;
    let failedRosterPage = false;
    const waitingCommit = new Promise((resolve) => {
        releaseCommit = resolve;
    });
    page.on("pageerror", (error) => errors.push(error.message));
    await page.route("**/sis/**", async (route) => {
        const req = route.request(),
            path = new URL(req.url()).pathname;
        const data = req.postData()
            ? JSON.parse(new URLSearchParams(req.postData()).get("_workspace_json"))
            : {};
        calls.push({ path, data, csrf: req.headers()["x-csrf-token"] });
        let result = { items: [], next_after: null, counts: {}, term: null };
        if (path === "/sis/ui/metrics/") result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === "/sis/ui/data/teaching/")
            result = {
                items: [{ id: section, code: "FIC.101.A", course_title: "Fictional course", capacity: 20 }],
                next_after: null,
            };
        else if (path.endsWith("/directory-privacy/")) {
            const row = rows.find(candidate => candidate.student_id === path.split("/")[3]);
            result = {
                student_id: row.student_id,
                name: row.given_name + " " + row.family_name,
                institutional_id: row.institutional_id,
                status: row === rows[0] ? "restricted" : "none_recorded",
                directory_sharing_restricted: row === rows[0],
                as_of: "2026-08-10",
                timezone: "America/Los_Angeles",
            };
        }
        else if (path.includes("/context/roster/")) {
            if (interruptedRosterPage && data.after && !failedRosterPage) {
                failedRosterPage = true;
                return route.fulfill({ status: 503, json: { error: "Fictional interrupted roster response." } });
            }
            result = {
                items: rows.filter(
                    (row) =>
                        (!data.after || row.id < data.after) &&
                        (!data.search || `${row.given_name} ${row.family_name}`.includes(data.search)) &&
                        (data.grade_status !== "needs_grade" || !posted.has(row.student_id)),
                ),
                next_after: null,
                can_grade: true,
            };
            if (interruptedRosterPage && data.grade_status === "needs_grade" && !data.after) {
                result.items = result.items.slice(0, 1);
                result.next_after = result.items[0].id;
            }
        }
        else if (path.endsWith("/grade-choices/")) {
            const student = path.split("/")[5];
            if (changedEnrollment === "conflict" && student === rows[0].student_id) {
                return route.fulfill({ status: 409, json: { error: "Fictional private registration details" } });
            }
            const alreadyPosted = postedDuringReview && student === rows[0].student_id;
            if (alreadyPosted) posted.set(student, "another-authorized-review");
            result = {
                enrollment_id:
                    changedEnrollment && student === rows[0].student_id
                        ? id(999)
                        : rows.find((row) => row.student_id === student).id,
                items:
                    noScale && student === rows[1].student_id
                        ? []
                        : [{ id: grade, code: "P", points_milli: 4000 }],
                posted: alreadyPosted,
                current_grade_code: alreadyPosted ? "P" : null,
                current_version: alreadyPosted ? 1 : 0,
                effective_on_default: "2026-08-11",
                needs_assignment: ambiguousProgram && !data.assignment_id,
                pursuits: [
                    { id: id(831), code: "BA", title: "Fictional arts" },
                    { id: id(832), code: "BS", title: "Fictional science" },
                ],
                coursework:
                    coursework && student === rows[0].student_id
                        ? {
                              available: true,
                              score_display: "96%",
                              grade_code: "P",
                              grade_id: grade,
                              revision: "fictional-coursework-revision",
                          }
                        : null,
            };
        } else if (path.endsWith("/final-grades/review/"))
            result = {
                student_id: data.student_id,
                enrollment_id: data.enrollment_id,
                operation_id: `operation-${data.student_id}`,
                amendment: false,
                earlier_history_unknown: data.student_id === rows[0].student_id,
                effective_at: "2026-08-11",
                grade: { id: data.grade_id, code: "P", points_milli: 4000 },
                reason: data.reason,
                review_token: `fictional-${data.student_id}`,
            };
        else if (path.endsWith("/final-grades/commit/")) {
            if (posted.has(data.student_id)) expect(posted.get(data.student_id)).toBe(data.review_token);
            else posted.set(data.student_id, data.review_token);
            if (holdCommit) await waitingCommit;
            if (interruptedCommit) {
                interruptedCommit = false;
                await route.fulfill({
                    status: 503,
                    json: { error: "Fictional interrupted reply. Retry the same confirmation." },
                });
                return;
            }
            result = { recorded: true, operation_id: `operation-${data.student_id}` };
        } else if (path.endsWith("/gradebook-summary/")) {
            await route.fulfill({ status: 422, json: { error: "Fictional unavailable average." } });
            return;
        }
        if (path.includes('/context/roster/')) result.roster_scope = { section_id: path.split('/').at(-2),
            after: data?.after || null, search: data?.search || '', grade_status: data?.grade_status || 'all' };
        if (wrongRoster && data?.grade_status === "needs_grade" && result.roster_scope) {
            result.roster_scope.search = "Fictional unrelated search";
        }
        await route.fulfill({ json: result, headers: { "Cache-Control": "private, no-store" } });
    });
    await page.goto("/admin/");
    await page.locator('.workspace-nav-link[data-workspace="teaching"]').click();
    await page.getByRole("button", { name: "FIC.101.A", exact: true }).click();
    await page
        .getByRole("searchbox", { name: "Student name or institutional ID", exact: true })
        .fill("Example");
    await page.getByRole("button", { name: "Apply filters", exact: true }).click();
    await expect(page.locator('section[aria-label="Section roster"] tbody tr')).toHaveCount(2);
    if (!worksheet) await page.getByRole("button", {name:"More class actions",exact:true}).click();
    await page
        .getByRole("button", { name: worksheet ? "Final-grade worksheet" : "Review ungraded", exact: true })
        .click();
    return { calls, posted, errors, rows, releaseCommit, section, grade };
}

async function review(page, grade, note = "") {
    if (grade)
        await page.getByRole("combobox", { name: "Institutional grade", exact: false }).selectOption(grade);
    await page.getByRole("textbox", { name: "Decision note", exact: false }).fill(note);
    await page.getByRole("button", { name: "Review final grade", exact: true }).click();
    await expect(page.locator("#drawer-title")).toHaveText("Confirm final grade");
}

async function accessible(page) {
    const scan = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(
        scan.violations.map((item) => ({ id: item.id, targets: item.nodes.map((node) => node.target) })),
    ).toEqual([]);
}

for (const worksheet of [false, true]) {
    test(`${worksheet ? "worksheet" : "ungraded queue"} refuses a roster for a different search before showing students`, async ({ page }) => {
        const f = await fixture(page, { worksheet, wrongRoster: true });
        const drawer = page.locator("#drawer-body");
        await expect(drawer.getByRole("alert")).toContainText("Private worksheet details have been cleared");
        await expect(drawer).not.toContainText("Alex Example");
        await expect(drawer.getByRole("combobox")).toHaveCount(0);
        expect(f.calls.some(call => call.path.endsWith("/grade-choices/"))).toBe(false);
    });
}

test("ungraded queue retains recipient identity, retries the same confirmation and resets the next grade", async ({
    page,
}) => {
    const f = await fixture(page, { interruptedCommit: true, coursework: true });
    await expect(page.locator("#drawer-body")).toContainText("Alex Example");
    const notice = page.getByRole("region", { name: "Student directory privacy", exact: true });
    await expect(notice).toContainText("Alex Example");
    await expect(page.locator("#drawer-body")).toContainText("Applied roster search: Example");
    await page.getByRole("button", { name: "Use suggested grade", exact: true }).click();
    await review(page, null, "Fictional first decision");
    await expect(page.locator("#drawer-body")).toContainText("F-1");
    await page.getByRole("button", { name: "Change review", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Alex Example");
    await expect(page.getByRole("textbox", { name: "Decision note", exact: false })).toHaveValue(
        "Fictional first decision",
    );
    await page.getByRole("button", { name: "Review final grade", exact: true }).click();
    await page.getByRole("button", { name: "Confirm final grade", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("The result is uncertain");
    await expect(page.getByRole("button", { name: "Change review", exact: true })).toBeDisabled();
    await expect(page.locator("#drawer-body")).toContainText("Alex Example");
    await page.getByRole("button", { name: "Retry original request", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Jamie Example");
    await expect(notice).toContainText("Jamie Example");
    await expect(page.locator("#drawer-body")).not.toContainText("Alex Example");
    await expect(page.getByRole("combobox", { name: "Institutional grade", exact: false })).toHaveValue("");
    await expect(page.getByRole("textbox", { name: "Decision note", exact: false })).toHaveValue("");
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await review(page, f.grade);
    await accessible(page);
    await page.getByRole("button", { name: "Confirm final grade", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("End of this pass");
    await expect(notice).toHaveCount(0);
    expect(f.posted.size).toBe(2);
    const commits = f.calls.filter((call) => call.path.endsWith("/final-grades/commit/"));
    expect(commits).toHaveLength(3);
    expect(commits[0].data).toEqual(commits[1].data);
    const reviews = f.calls.filter((call) => call.path.endsWith("/final-grades/review/"));
    expect(reviews[0].data.coursework_revision).toBe("fictional-coursework-revision");
    expect(reviews[1].data.coursework_revision).toBe("fictional-coursework-revision");
    expect(reviews[2].data).not.toHaveProperty("coursework_revision");
    expect(commits.every((call) => call.csrf === "fictional-test-token")).toBe(true);
    expect(
        f.calls
            .filter(
                (call) => call.path.includes("/context/roster/") && call.data.grade_status === "needs_grade",
            )
            .map((call) => call.data),
    ).toEqual([
        { search: "Example", grade_status: "needs_grade", after: null },
        { search: "Example", grade_status: "needs_grade", after: f.rows[0].id },
        { search: "Example", grade_status: "needs_grade", after: f.rows[1].id },
    ]);
    await page.getByRole("button", { name: "Back to roster", exact: true }).click();
    await expect(
        page.getByRole("searchbox", { name: "Student name or institutional ID", exact: true }),
    ).toHaveValue("Example");
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test("queue does not correct a newly posted grade and allows missing-scale records to be skipped and revisited", async ({
    page,
}) => {
    const f = await fixture(page, { postedDuringReview: true, noScale: true });
    await expect(page.locator("#drawer-body")).toContainText("already has an official grade");
    await expect(page.getByRole("button", { name: "Review final grade", exact: true })).toHaveCount(0);
    await page.getByRole("button", { name: "Next student", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Jamie Example");
    await expect(page.locator("#drawer-body")).toContainText("publish the applicable grading scale");
    await page.getByRole("button", { name: "Skip student", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText(
        "Skipped or newly registered students may still need review",
    );
    await page.getByRole("button", { name: "Restart queue", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Jamie Example");
    expect(f.calls.some((call) => call.path.includes("/final-grades/"))).toBe(false);
    expect(f.posted.size).toBe(1);
    expect(f.errors).toEqual([]);
});

test("pending close is protected and a late accepted confirmation cannot reopen a replaced queue", async ({ page }) => {
    const f = await fixture(page, { holdCommit: true });
    await review(page, f.grade);
    const response = page.waitForResponse((res) =>
        new URL(res.url()).pathname.endsWith("/final-grades/commit/"),
    );
    await page.getByRole("button", { name: "Confirm final grade", exact: true }).click();
    await expect.poll(() => f.posted.size).toBe(1);
    await page.getByRole("button", { name: "Close record", exact: true }).click();
    await expect(page.locator("#record-drawer")).toBeVisible();
    // Simulate replacement independently of the protected native close control.
    await page.locator("#drawer-body").evaluate(element => element.replaceChildren());
    f.releaseCommit();
    await response;
    await page.getByRole("button", { name: "Close record", exact: true }).click();
    await expect(page.locator("#record-drawer")).not.toBeVisible();
    // A subsequent user action runs after the fulfilled response without reopening a detached task.
    await page.locator('.workspace-nav-link[data-workspace="teaching"]').click();
    await expect(page.getByRole("button", { name: "FIC.101.A", exact: true })).toBeVisible();
    await expect(page.locator("#record-drawer")).not.toBeVisible();
    expect(f.calls.filter((call) => call.path.endsWith("/grade-choices/"))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test("queue asks for each student's grading pursuit without carrying a prior program choice", async ({
    page,
}) => {
    const f = await fixture(page, { ambiguousProgram: true });
    await expect(page.locator("#drawer-body")).toContainText("Alex Example");
    await expect(page.locator("#drawer-title")).toHaveText("Choose grading program");
    await page.getByRole("combobox", { name: "Program pursuit", exact: true }).selectOption(id(832));
    await page.getByRole("button", { name: "Use selected program", exact: true }).click();
    await review(page, f.grade);
    expect(f.calls.find((call) => call.path.endsWith("/final-grades/review/")).data.assignment_id).toBe(
        id(832),
    );
    await page.getByRole("button", { name: "Confirm final grade", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Jamie Example");
    await expect(page.locator("#drawer-title")).toHaveText("Choose grading program");
    await expect(page.getByRole("combobox", { name: "Program pursuit", exact: true })).toHaveValue("");
    expect(f.calls.findLast((call) => call.path.endsWith("/grade-choices/")).data).toEqual({ enrollment_id: f.rows[1].id });
    await page.getByRole("button", { name: "Skip student", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("End of this pass");
    expect(f.posted.size).toBe(1);
    expect(f.errors).toEqual([]);
});

test("a failed worksheet page keeps the prior view and retries the same cursor", async ({ page }) => {
    const f = await fixture(page, { worksheet: true, interruptedRosterPage: true });
    const drawer = page.locator("#drawer-body");
    await drawer.getByRole("button", { name: "Load grade choices", exact: true }).click();
    const draft = drawer.getByRole("combobox", { name: "Final grade for Alex Example", exact: true });
    await draft.selectOption(f.grade);
    await drawer.getByRole("button", { name: "Next page", exact: true }).press("Enter");
    await expect(drawer).toContainText("You have unposted selections");
    await expect(draft).toHaveValue(f.grade);
    await drawer.getByRole("button", { name: "Discard selections", exact: true }).press("Enter");
    const search = drawer.getByRole("searchbox", { name: "Student name or ID", exact: true });
    await search.fill("Unapplied search");
    await drawer.getByRole("button", { name: "Next page", exact: true }).press("Enter");
    await expect(drawer.getByRole("alert")).toContainText("Retry the same page.");
    await expect(search).toHaveValue("Unapplied search");
    await expect(draft).toBeDisabled();
    await expect(drawer.getByRole("button", { name: "Review selected", exact: true })).toBeDisabled();
    await drawer.getByRole("button", { name: "Retry page", exact: true }).press("Enter");
    await expect(drawer).toContainText("Jamie Example");
    await expect(draft).toHaveCount(0);
    const reads = f.calls.filter(call => call.path.includes("/context/roster/") && call.data.after);
    expect(reads.map(call => call.data)).toEqual([reads[0].data, reads[0].data]);
    expect(f.posted.size).toBe(0);
});

test("the final-grade worksheet reviews a class page before posting and preserves revisions", async ({
    page,
}) => {
    const f = await fixture(page, { worksheet: true, coursework: true });
    await expect(page.locator("#drawer-title")).toHaveText("Final-grade worksheet");
    expect(f.calls.filter((call) => call.path.endsWith("/grade-choices/"))).toHaveLength(0);
    await page.getByRole("button", { name: "Load grade choices", exact: true }).click();
    const alex = page.getByRole("combobox", { name: "Final grade for Alex Example", exact: true });
    const jamie = page.getByRole("combobox", { name: "Final grade for Jamie Example", exact: true });
    await expect(alex).toBeEnabled();
    await page
        .getByRole("button", { name: "Use coursework suggestion for Alex Example", exact: true })
        .click();
    await jamie.selectOption(f.grade);
    await page.getByRole("button", { name: "Close record", exact: true }).click();
    await expect(page.locator("#record-drawer")).toBeVisible();
    await page.setViewportSize({ width: 375, height: 812 });
    const notice = page.getByRole("region", { name: "Student directory privacy", exact: true });
    const checkAlex = page.getByRole("button", { name: "Check directory privacy for Alex Example" });
    await expect(notice).toHaveCount(0);
    await checkAlex.press("Enter");
    await expect(notice).toContainText("FERPA directory restriction recorded");
    await expect(jamie).toHaveValue(f.grade);
    await accessible(page);
    await page.getByRole("button", { name: "Review selected", exact: true }).click();
    await expect(page.getByRole("heading", { name: "Review final grades", exact: true })).toBeFocused();
    expect(f.posted.size).toBe(0);
    await expect(page.locator("#drawer-body")).toContainText("Some earlier academic history is unknown.");
    await expect(page.getByRole("region", { name: "Final-grade confirmations", exact: true })).toContainText(
        "Jamie Example",
    );
    const reviewed = page.getByRole("region", { name: "Reviewed final grades", exact: true });
    const checkReviewed = reviewed.getByRole("button", { name: "Check directory privacy for Alex Example" });
    await expect(notice).toHaveCount(0);
    await checkReviewed.press("Enter");
    await expect(notice).toContainText("FERPA directory restriction recorded");
    expect(f.posted.size).toBe(0);
    await accessible(page);
    await page.getByRole("button", { name: "Revise grades", exact: true }).click();
    await expect(notice).toHaveCount(0);
    await expect(checkAlex).toHaveAttribute("aria-expanded", "false");
    await expect(alex).toHaveValue(f.grade);
    await expect(jamie).toHaveValue(f.grade);
    await page.getByRole("button", { name: "Review selected", exact: true }).click();
    await page.getByRole("button", { name: "Post reviewed grades", exact: true }).click();
    await expect(
        page.getByRole("progressbar", { name: "Final-grade task progress", exact: true }),
    ).toHaveAttribute("value", "2");
    await expect(page.locator("#drawer-body")).toContainText("2 grades confirmed posted");
    expect(f.posted.size).toBe(2);
    expect(f.calls.find((call) => call.path.endsWith("/final-grades/review/"))).toMatchObject({
        csrf: "fictional-test-token",
        data: {
            student_id: f.rows[0].student_id,
            enrollment_id: f.rows[0].id,
            initial_only: true,
            grade_id: f.grade,
            coursework_revision: "fictional-coursework-revision",
        },
    });
    await page.getByRole("button", { name: "Back to roster", exact: true }).click();
    await expect(page.locator("#drawer-title")).not.toHaveText("Final-grade worksheet");
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("an interrupted class-grade response retries the same student proof before continuing", async ({
    page,
}) => {
    const f = await fixture(page, { worksheet: true, interruptedCommit: true });
    await page.getByRole("button", { name: "Load grade choices", exact: true }).click();
    await page
        .getByRole("combobox", { name: "Final grade for Alex Example", exact: true })
        .selectOption(f.grade);
    await page
        .getByRole("combobox", { name: "Final grade for Jamie Example", exact: true })
        .selectOption(f.grade);
    await page.getByRole("button", { name: "Review selected", exact: true }).click();
    await page.getByRole("button", { name: "Post reviewed grades", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("The outcome is unknown");
    await expect(page.getByRole("button", { name: "Discard selections", exact: true })).toBeDisabled();
    expect(f.calls.filter((call) => call.path.endsWith("/final-grades/commit/"))).toHaveLength(1);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    await page.getByRole("button", { name: "Retry confirmation", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("2 grades confirmed posted");
    const commits = f.calls.filter((call) => call.path.endsWith("/final-grades/commit/"));
    expect(commits).toHaveLength(3);
    expect(commits[0].data).toEqual(commits[1].data);
    expect(f.posted.size).toBe(2);
    expect(f.errors).toEqual([]);
});

test("class grading keeps program choices independent and does not offer corrections for posted records", async ({
    page,
}) => {
    const f = await fixture(page, { worksheet: true, ambiguousProgram: true, postedDuringReview: true });
    await page.getByRole("button", { name: "Load grade choices", exact: true }).click();
    await expect(
        page.getByRole("combobox", { name: "Final grade for Alex Example", exact: true }),
    ).toBeDisabled();
    await expect(page.locator("#drawer-body")).toContainText(
        "Already posted. Use the individual correction workflow",
    );
    const pursuit = page.getByRole("combobox", { name: "Program pursuit for Jamie Example", exact: true });
    await expect(pursuit).toHaveValue("");
    await pursuit.selectOption(id(832));
    await page.getByRole("button", { name: "Use program for Jamie Example", exact: true }).click();
    await page
        .getByRole("combobox", { name: "Final grade for Jamie Example", exact: true })
        .selectOption(f.grade);
    await page.getByRole("button", { name: "Review selected", exact: true }).click();
    await page.getByRole("button", { name: "Post reviewed grades", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("1 grade confirmed posted");
    expect(f.calls.filter((call) => call.path.endsWith("/final-grades/review/"))).toHaveLength(1);
    expect(f.calls.find((call) => call.path.endsWith("/final-grades/review/")).data.assignment_id).toBe(
        id(832),
    );
    expect(f.errors).toEqual([]);
});

for (const changedEnrollment of ["conflict", "mismatch"]) {
    test(`a queue selection stays with the original registration after a ${changedEnrollment}`, async ({ page }) => {
        const f = await fixture(page, { changedEnrollment });
        await expect(page.getByRole("alert").filter({ hasText: "This registration changed" })).toBeFocused();
        const request = f.calls.find(call => call.path.endsWith("/grade-choices/"));
        expect(request.data.enrollment_id).toBe(f.rows[0].id);
        await expect(page.locator("#drawer-body")).not.toContainText("Fictional private registration details");
        await expect(page.getByRole("button", { name: "Review final grade", exact: true })).toHaveCount(0);
        await page.getByRole("button", { name: "Skip student", exact: true }).click();
        await expect(page.locator("#drawer-body")).toContainText("Jamie Example");
        expect(f.calls.some((call) => call.path.endsWith("/final-grades/review/"))).toBe(false);
        expect(f.errors).toEqual([]);
    });
}

for (const step of ["roster", "grade-choices", "review", "commit"]) {
    test("final grade worksheet clears the whole class on denied " + step, async ({ page }) => {
        const f = await fixture(page, { worksheet: true });
        const drawer = page.locator("#record-drawer");
        const button = name => drawer.getByRole("button", { name, exact: true });
        await expect(drawer).toContainText("Jamie Example");
        let attempts = 0;
        const refuse = route => {
            const path = new URL(route.request().url()).pathname;
            if (step === "roster" ? !path.includes("/context/roster/") : !path.endsWith("/" + step + "/")) {
                return route.fallback();
            }
            if (++attempts === 1 && step === "commit") return route.fallback();
            return route.fulfill({ status: 403, json: { error: "Private refusal" } });
        };
        await page.route("**/sis/**", refuse);
        await button(step === "roster" ? "Refresh" : "Load grade choices").press("Enter");
        if (["review", "commit"].includes(step)) {
            for (const name of ["Alex Example", "Jamie Example"]) {
                await drawer.getByRole("combobox", { name: "Final grade for " + name }).selectOption(f.grade);
            }
            await button("Review selected").press("Enter");
            if (step === "commit") await button("Post reviewed grades").press("Enter");
        }
        const alert = drawer.getByRole("alert").filter({ hasText: "Private worksheet details have been cleared" });
        await expect(alert).toBeFocused();
        await expect(drawer).not.toContainText(/Alex Example|Jamie Example|Private refusal/);
        await expect(drawer.locator("table, input, select, form")).toHaveCount(0);
        expect(attempts).toBe(step === "commit" ? 2 : 1);
        expect(f.posted.size).toBe(step === "commit" ? 1 : 0);
        if (step === "commit") await expect(alert).toContainText("1 of 2");
        await button("Close record").press("Enter");
        await expect(drawer).toBeHidden();
        await page.unroute("**/sis/**", refuse);
        await page.getByRole("button", { name: "FIC.101.A", exact: true }).click();
        await expect(drawer.getByRole("searchbox", { name: "Student name or institutional ID" })).toHaveValue("");
        expect(f.errors).toEqual([]);
    });
}
