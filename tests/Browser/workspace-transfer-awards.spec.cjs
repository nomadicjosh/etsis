const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const { recordAction } = require("./support/workspace-actions.cjs");
const id = (suffix) => `01K000000000000000000000${String(suffix).padStart(2, "0")}`;
async function fixture(page, options = {}) {
    let release;
    const pending = new Promise((resolve) => {
        release = resolve;
    });
    const calls = [],
        errors = [],
        operations = new Map();
    const student = id(41),
        award = id(42),
        equivalency = id(43),
        institution = id(44),
        external = id(45),
        course = id(46),
        creditId = id(47);
    const checks = [];
    let completionFailureUsed = false;
    let serial = 70,
        interrupted = false;
    let courseReview,
        courseCommitted = false,
        courseInterrupted = false,
        courseSerial = 0;
    let periodReview;
    let periodCommitted = false,
        periodInterrupted = false;
    const periodDecisions = [];
    const value = {
        id: award,
        student_id: student,
        equivalency_id: equivalency,
        institution_id: institution,
        given_name: "Alex",
        family_name: "Example",
        institutional_id: "S-FICTIONAL",
        institution_name: "Fictional College",
        external_code: "EXT.101",
        completed_on: "2026-05-01",
        term_code: "26/FA",
        term_id: "01K00000000000000000000060",
        effective_on_default: "2026-08-10",
        earlier_history_unknown: !!options.legacy || !!options.untracked,
        history_recorded: !options.legacy && !options.untracked,
        course_version_id: options.legacy || options.untracked ? null : id(50),
        academic_on: options.periodKnown ? "2026-01-12" : null,
        grade_code: "TR",
        counts_gpa: false,
        credit: {
            id: creditId,
            course_id: course,
            source_id: award,
            credit_type: "transfer",
            course_code: "MATH.101",
            course_title: "Fictional algebra",
            attempted_milli: 3000,
            completed_milli: 3000,
            grade_points_milli: 0,
            grade_id: id(48),
            version: 0,
            status: "A",
        },
    };
    if (options.legacy) {
        const before = {
            ...value.credit,
            attempted_milli: 2000,
            completed_milli: 2000,
            grade_code: "TR",
            counts_gpa: false,
        };
        value.credit.version = 1;
        operations.set(id(55), {
            operation_id: id(55),
            award_id: award,
            credit_id: creditId,
            actor_id: id(49),
            action: "amend",
            version: 1,
            created_at: "2026-07-01T17:00:00+00:00",
            before,
            after: { ...value.credit, grade_code: "TR", counts_gpa: false },
            reason: "Earlier fictional receipt.",
            history_source: "legacy_receipt",
            effective_at: null,
        });
    }
    const entry = {
        id: equivalency,
        institution_id: institution,
        external_course_id: external,
        course_id: course,
        institution_code: "EXT",
        institution_name: "Fictional College",
        external_code: "EXT.101",
        external_title: "External algebra",
        course_code: "MATH.101",
        course_title: "Fictional algebra",
        credits_milli: 3000,
        awarded_grade: "TR",
        minimum_grade_rank: 2,
        starts_on: "2020-01-01",
        ends_on: null,
        counts_gpa: 0,
        points_milli: 0,
        revision: "a".repeat(64),
    };
    const endpoint = `/sis/students/${student}/transfer-awards/${award}/`;
    page.on("pageerror", (error) => errors.push(error.message));
    await page.route("**/sis/**", async (route) => {
        const path = new URL(route.request().url()).pathname,
            raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get("_workspace_json")) : null;
        calls.push({ path, data, csrf: route.request().headers()["x-csrf-token"] });
        let result = {},
            status = 200;
        if ([endpoint + 'confirm/', endpoint + 'source-period/commit/', endpoint + 'accepted-course/commit/'].includes(path)) {
            if (options.deferConfirmation) await options.deferConfirmation();
            if (options.completionStatus && !completionFailureUsed) {
                completionFailureUsed = true;
                if (options.completionStatus === 409) value.credit.version++;
                if (options.statusAfterConflict === 'V') {
                    value.credit.status = 'V';
                    value.credit.completed_milli = 0;
                    value.credit.attempted_milli = 0;
                    value.grade_code = null;
                }
                await route.fulfill({ status: options.completionStatus,
                    json: { error: 'Fictional changed or unavailable transfer confirmation.' },
                    headers: { 'Cache-Control': 'private, no-store' } });
                return;
            }
        }
        if (path.includes('/history-checks/')) {
            if (path.endsWith('/run/')) {
                if (options.delayCheck) await options.delayCheck();
                const status = options.checkStatus || 'verified';
                const receipt = {reference: id(91), status, events_checked: status === 'limited' ? 200 : 2,
                    checked_at: '2026-08-11T10:00:00Z'};
                checks.unshift(receipt);
                result = {result: {status, events_checked: receipt.events_checked, issues: [],
                    records_checked: status === 'limited' ? null : 1, current_records: status === 'limited' ? null : 1},
                    receipt, event_limit: 200};
            } else result = {items: checks, next_after: null};
        }
        else if (path === "/sis/ui/metrics/") result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === "/sis/ui/operation-id/") result = { id: id(serial++) };
        else if (path.startsWith("/sis/ui/data/"))
            result = {
                items: path.includes("/equivalencies/")
                    ? [entry]
                    : path.includes("/terms/")
                      ? [
                            { id: "01K00000000000000000000060", code: "26/FA" },
                            { id: "01K00000000000000000000061", code: "27/SP" },
                        ]
                      : [],
                next_after: null,
            };
        else if (path === `/sis/ui/transfer/equivalencies/${equivalency}/`) result = entry;
        else if (path.endsWith("/awards/"))
            result = {
                items: [
                    { ...value, credits_milli: value.credit.completed_milli, status: value.credit.status },
                ],
                next_after: null,
            };
        else if (path === endpoint) {
            if (options.deferRecord) await pending;
            result = structuredClone(value);
        } else if (path === endpoint + "source-period/review/") {
            if (options.rejectPeriod) {
                status = 409;
                result = { error: "The transfer award changed. Reload before reviewing its period." };
            } else {
                periodReview = {
                    previous_academic_on: value.academic_on,
                    academic_on: data.academic_on,
                    term_id: data.term_id,
                    previous_completed_on: value.completed_on,
                    previous_term_code: value.term_code,
                    term_code: data.term_id === value.term_id ? value.term_code : "27/SP",
                    completed_on: data.completed_on,
                    effective_at: data.effective_on,
                    earlier_history_unknown: !!options.untracked,
                    reason: data.reason,
                    review_token: "fictional-source-period-review",
                };
                result = periodReview;
            }
        } else if (path === endpoint + "accepted-course/search/") {
            result = {
                items: data.search ? [{ id: id(62), code: "ENG.220", title: "Fictional literature" }] : [],
                next_after: null,
                search_required: !data.search,
            };
        } else if (path === endpoint + "accepted-course/choices/") {
            result = {
                items: options.noCourses
                    ? []
                    : [
                          {
                              version_id: data.course_id === id(62) ? id(63) : data.cursor ? id(52) : id(51),
                              version: data.cursor ? 1 : 2,
                              code: data.course_id === id(62) ? "ENG.220" : "MATH.101",
                              title: data.course_id === id(62) ? "Fictional literature" : "Catalog Algebra",
                              transcript_title:
                                  data.course_id === id(62)
                                      ? "Fictional literature"
                                      : data.cursor
                                        ? "Reviewed <script>algebra</script>"
                                        : "Reviewed Algebra",
                              credits_milli: 6000,
                          },
                      ],
                next_cursor: options.moreCourses && !data.cursor ? "frozen-course-choices" : null,
            };
        } else if (path === endpoint + "accepted-course/review/") {
            if (options.staleCourse) {
                status = 409;
                result = { error: "The award changed. Reload before reviewing." };
            } else {
                courseReview = {
                    review_token: `fictional-course-review-${++courseSerial}`,
                    course_id: data.course_id,
                    replacement: data.course_id !== value.credit.course_id,
                    course_version_id: data.course_version_id,
                    previous_course_version_id: value.course_version_id,
                    before: {
                        course_code: value.credit.course_code,
                        course_title: value.credit.course_title,
                    },
                    after: {
                        course_code: data.course_id === id(62) ? "ENG.220" : "MATH.101",
                        course_title:
                            data.course_id === id(62)
                                ? "Fictional literature"
                                : data.course_version_id === id(52)
                                  ? "Reviewed <script>algebra</script>"
                                  : "Reviewed Algebra",
                    },
                    effective_on: data.effective_on,
                    reason: data.reason,
                };
                result = courseReview;
            }
        } else if (path === endpoint + "accepted-course/commit/") {
            if (!courseCommitted) {
                courseCommitted = true;
                value.course_version_id = courseReview.course_version_id;
                value.credit.course_id = courseReview.course_id;
                value.credit.course_code = courseReview.after.course_code;
                value.credit.course_title = courseReview.after.course_title;
                value.credit.version++;
                value.history_recorded = true;
            }
            result = { operation_id: id(93), first_version: 2, last_version: 2, event_ids: [id(94)] };
            if (options.interruptCourse && !courseInterrupted) {
                courseInterrupted = true;
                status = 500;
                result = { error: "The confirmation response was interrupted. Try confirming again." };
            }
        } else if (path === endpoint + "accepted-course/history/") {
            result = {
                items: data.cursor
                    ? [
                          {
                              action: courseReview.replacement ? "course_replaced" : "course_accepted",
                              previous_course_code: courseReview.before.course_code,
                              previous_course_title: courseReview.before.course_title,
                              course_version_id: courseReview.course_version_id,
                              course_code: courseReview.after.course_code,
                              course_title: courseReview.after.course_title,
                              effective_at: courseReview.effective_on,
                              recorded_at: "2026-08-10",
                          },
                      ]
                    : [
                          {
                              action: options.untracked ? "observed_existing" : "award",
                              course_version_id: options.untracked ? null : id(50),
                              course_code: "MATH.101",
                              course_title: "Fictional algebra",
                              effective_at: "2026-08-01",
                              recorded_at: "2026-08-01",
                          },
                      ],
                next_cursor: !data.cursor && courseCommitted ? "frozen-accepted-history" : null,
                earlier_history_unknown: !!options.untracked,
            };
        } else if (path === endpoint + "source-period/commit/") {
            if (!periodCommitted) {
                periodDecisions.push({
                    previous_academic_on: periodReview.previous_academic_on,
                    academic_on: periodReview.academic_on,
                    action:
                        periodReview.term_code === value.term_code
                            ? "dates_recorded"
                            : "posting_term_changed",
                    previous_term_code: value.term_code,
                    term_code: periodReview.term_code,
                    previous_completed_on: periodReview.previous_completed_on,
                    completed_on: periodReview.completed_on,
                    effective_at: periodReview.academic_on || "2026-08-10",
                    recorded_at: "2026-08-10",
                });
                value.academic_on = periodReview.academic_on;
                value.completed_on = periodReview.completed_on;
                value.term_code = periodReview.term_code;
                value.term_id = periodReview.term_id;
                value.credit.version++;
                periodCommitted = true;
            }
            result = { operation_id: id(90), first_version: 2, last_version: 2, event_ids: [id(91)] };
            if (options.interruptPeriod && !periodInterrupted) {
                periodInterrupted = true;
                status = 500;
                result = { error: "The confirmation response was interrupted. Try confirming again." };
            }
        } else if (path === endpoint + "source-period/history/") {
            result = {
                items: options.untracked
                    ? []
                    : data.cursor
                      ? periodDecisions
                      : [{ action: "award", effective_at: "2026-05-01", recorded_at: "2026-08-01" }],
                next_cursor: !data.cursor && periodDecisions.length ? "fictional-frozen-source-cursor" : null,
                earlier_history_unknown: !!options.untracked,
            };
        } else if (path === endpoint + "preview/") {
            const before = { ...value.credit, grade_code: value.grade_code, counts_gpa: value.counts_gpa };
            const after = {
                ...before,
                status: data.action === "void" ? "V" : "A",
                attempted_milli: data.credits_milli || 0,
                completed_milli: data.credits_milli || 0,
                grade_code: data.awarded_grade || null,
                grade_points_milli: data.awarded_grade === "B" ? data.credits_milli * 3 : 0,
                counts_gpa: data.awarded_grade === "B",
                version: before.version + 1,
            };
            result = {
                record: structuredClone(value),
                request: {
                    ...data,
                    awarded_grade: data.awarded_grade || null,
                    credits_milli: data.credits_milli || null,
                },
                before,
                after,
                revision: "b".repeat(64),
                operation_id: id(serial++),
                review_token: "fictional-transfer-review",
            };
        } else if (path === endpoint + "confirm/") {
            if (!operations.has(data.operation_id)) {
                const before = {
                    ...value.credit,
                    grade_code: value.grade_code,
                    counts_gpa: value.counts_gpa,
                };
                value.credit = {
                    ...value.credit,
                    status: data.action === "void" ? "V" : "A",
                    attempted_milli: data.credits_milli || 0,
                    completed_milli: data.credits_milli || 0,
                    grade_points_milli: data.awarded_grade === "B" ? data.credits_milli * 3 : 0,
                    version: value.credit.version + 1,
                };
                value.grade_code = data.awarded_grade;
                value.counts_gpa = data.awarded_grade === "B";
                operations.set(data.operation_id, {
                    operation_id: data.operation_id,
                    award_id: award,
                    credit_id: creditId,
                    actor_id: id(49),
                    action: data.action,
                    version: value.credit.version,
                    created_at: "2026-08-10T17:00:00+00:00",
                    before,
                    after: { ...value.credit, grade_code: value.grade_code, counts_gpa: value.counts_gpa },
                    reason: data.reason,
                    history_source: "journal",
                    effective_at: data.effective_on + "T07:00:00.000000Z",
                });
            }
            result = operations.get(data.operation_id);
            if (options.interrupt && !interrupted) {
                interrupted = true;
                status = 500;
                result = { error: "Unable to complete the request." };
            }
        } else if (path.startsWith(endpoint + "changes/")) {
            result = operations.get(path.split("/").at(-2));
            if (!result) {
                status = 404;
                result = { error: 'Fictional original correction not yet accepted.' };
            }
        }
        else if (path === endpoint + "history/")
            result = { items: [...operations.values()].reverse(), next_after: null };
        await route.fulfill({ status, json: result, headers: { "Cache-Control": "private, no-store" } });
    });
    await page.goto(options.support ? "/admin/" : options.limited ? "/admin/transfer-only-fixture/" : "/admin/transfer-fixture/");
    await page.locator('.workspace-nav-link[data-workspace="institutions"]').click();
    await page.locator('#directory-tabs [data-workspace="equivalencies"]').click();
    await page.getByRole("button", { name: "Open EXT.101 → MATH.101", exact: true }).click();
    if (!options.limited) await page.getByRole("button", { name: "Review award", exact: true }).click();
    return { calls, errors, operations, endpoint, release };
}
async function correction(page, action = "Correct credits or grade") {
    await recordAction(page, action);
    if (action !== "Void this award") {
        if (action === "Correct credits or grade")
            await expect(page.getByLabel("Credits awarded", { exact: false })).toHaveValue("3");
        await page.getByLabel("Credits awarded", { exact: false }).fill("3.125");
        await page.getByLabel("Awarded grade code", { exact: false }).fill("B");
    }
    await page
        .getByLabel("Registrar reason", { exact: false })
        .fill("Fictional correction <script>private</script>");
    await expect(page.getByRole("textbox", { name: "Effective date", exact: true })).toHaveValue(
        "2026-08-10",
    );
    await page.getByRole("textbox", { name: "Effective date", exact: true }).fill("2026-08-09");
    await page.getByRole("button", { name: "Review proposed correction", exact: true }).click();
}

test("posted award tasks support keyboard menus, phone layouts and explicit void review", async ({
    page,
}) => {
    const f = await fixture(page);
    const tasks = page.getByRole("group", { name: "Transfer award tasks", exact: true });
    await expect(tasks.getByRole("button", { name: "Correct credits or grade", exact: true })).toBeVisible();
    const menu = tasks.getByRole("button", { name: "More transfer award actions", exact: true });
    await menu.focus();
    await page.keyboard.press("ArrowDown");
    await expect(page.getByRole("button", { name: "Correction history", exact: true })).toBeFocused();
    await page.keyboard.press("Escape");
    await expect(menu).toBeFocused();
    for (const viewport of [
        { width: 1440, height: 1000 },
        { width: 320, height: 812 },
    ]) {
        await page.setViewportSize(viewport);
        const scan = await new AxeBuilder({ page })
            .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
            .analyze();
        expect(scan.violations).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        if (viewport.width === 1440)
            await page.screenshot({ path: "test-results/workspace-polished-transfer-award.png" });
    }
    await page.screenshot({ path: "test-results/workspace-polished-transfer-award-phone.png" });
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.addStyleTag({ content: "html { font-size: 200% !important; }" });
    const scan = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await recordAction(page, "Void this award");
    await expect(page.getByRole("button", { name: "Review proposed correction", exact: true })).toBeVisible();
    await expect(page.getByLabel("Registrar reason", { exact: false })).toBeVisible();
    expect(f.calls.some((call) => call.path.endsWith("/preview/") || call.path.endsWith("/confirm/"))).toBe(
        false,
    );
    expect(f.errors).toEqual([]);
});

test("a late posted-award read does not reopen a closed review", async ({ page }) => {
    const f = await fixture(page, { deferRecord: true });
    await page.getByRole("button", { name: "Close record", exact: true }).click();
    await expect(page.locator("#drawer-body")).toBeEmpty();
    const finished = page.waitForEvent("requestfinished", {
        predicate: (request) => new URL(request.url()).pathname === f.endpoint,
    });
    f.release();
    await finished;
    await page.waitForLoadState("networkidle");
    await expect(page.locator("#drawer-body")).toBeEmpty();
    expect(f.calls.some((call) => call.path.endsWith("/confirm/"))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("registrar reviews a correction before saving and sees encrypted-history values as escaped text", async ({
    page,
}) => {
    const f = await fixture(page);
    await expect(page.locator("#drawer-body")).toContainText(
        "Accepted course publication: retained with this award.",
    );
    await correction(page);
    await expect(
        page.getByRole("region", { name: "Transfer correction comparison", exact: true }),
    ).toContainText("3.125");
    expect(f.calls.filter((call) => call.path.endsWith("/confirm/"))).toHaveLength(0);
    await page.screenshot({ path: test.info().outputPath("transfer-correction-review.png"), fullPage: true });
    await page.getByRole("button", { name: "Confirm academic correction", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Saved correction");
    const write = f.calls.find((call) => call.path.endsWith("/confirm/"));
    expect(write).toMatchObject({
        data: {
            action: "amend",
            credits_milli: 3125,
            awarded_grade: "B",
            effective_on: "2026-08-09",
            revision: "b".repeat(64),
            operation_id: id(70),
        },
        csrf: "fictional-test-token",
    });
    await recordAction(page, "Correction history");
    await expect(page.locator("#drawer-body")).toContainText("Fictional correction <script>private</script>");
    await expect(page.locator("#drawer-body script")).toHaveCount(0);
    await expect(page.locator("#drawer-body")).toContainText("Effective: 2026-08-09");
    await page.setViewportSize({ width: 375, height: 812 });
    const scan = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(scan.violations.map((item) => item.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test("voiding and reinstatement are explicit reviewed actions", async ({ page }) => {
    const f = await fixture(page);
    await correction(page, "Void this award");
    await expect(page.locator('#drawer-body input[name="credits_milli"]')).toHaveCount(0);
    await page.getByRole("button", { name: "Confirm academic correction", exact: true }).click();
    await page.getByRole("button", { name: "Review current award", exact: true }).click();
    await expect(page.getByRole("button", { name: "Correct credits or grade", exact: true })).toHaveCount(0);
    await correction(page, "Reinstate this award");
    await page.getByRole("button", { name: "Confirm academic correction", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Saved reinstatement");
    expect(f.calls.filter((call) => call.path.endsWith("/confirm/")).map((call) => call.data.action)).toEqual(
        ["void", "reinstate"],
    );
    expect(f.errors).toEqual([]);
});

test("interrupted confirmation retains the same operation and permits receipt-based recovery", async ({
    page,
}) => {
    const f = await fixture(page, { interrupt: true });
    await correction(page);
    await page.getByRole("button", { name: "Confirm academic correction", exact: true }).click();
    await expect(page.locator('#drawer-body .record-task-content [role="status"]')).toContainText('The result is uncertain.');
    await expect(page.getByRole("button", { name: "Change correction", exact: true })).toBeDisabled();
    await page.getByRole("button", { name: "Check saved correction", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Saved correction");
    expect(f.operations.size).toBe(1);
    expect(f.calls.filter((call) => call.path.endsWith("/confirm/"))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test("transfer catalog access alone does not expose academic correction controls or endpoints", async ({
    page,
}) => {
    const f = await fixture(page, { limited: true });
    await expect(page.getByRole("button", { name: "Review award", exact: true })).toHaveCount(0);
    expect(f.calls.some((call) => call.path.includes("/transfer-awards/"))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("an unchanged retry after an interrupted confirmation uses one durable academic operation", async ({
    page,
}) => {
    const f = await fixture(page, { interrupt: true });
    await correction(page);
    await page.getByRole("button", { name: "Confirm academic correction", exact: true }).click();
    await expect(page.locator('#drawer-body .record-task-content [role="status"]')).toContainText('The result is uncertain.');
    await page.getByRole("button", { name: "Retry original confirmation", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Saved correction");
    const writes = f.calls.filter((call) => call.path.endsWith("/confirm/"));
    expect(writes).toHaveLength(2);
    expect(writes[1].data).toEqual(writes[0].data);
    expect(f.operations.size).toBe(1);
    expect(f.errors).toEqual([]);
});

test("changing a review preserves the effective date and private correction fields", async ({ page }) => {
    const f = await fixture(page);
    await correction(page);
    await page.getByRole("button", { name: "Change correction", exact: true }).click();
    await expect(page.getByRole("textbox", { name: "Effective date", exact: true })).toHaveValue(
        "2026-08-09",
    );
    await expect(page.getByLabel("Credits awarded", { exact: false })).toHaveValue("3.125");
    await expect(page.getByLabel("Registrar reason", { exact: false })).toHaveValue(
        "Fictional correction <script>private</script>",
    );
    await page.getByRole("textbox", { name: "Effective date", exact: true }).fill("2026-08-08");
    await page.getByRole("button", { name: "Review proposed correction", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Effective date: 2026-08-08");
    expect(f.calls.some((c) => c.path.endsWith("/confirm/"))).toBe(false);
    expect(f.errors).toEqual([]);
});
test("earlier saved receipts show their limited provenance without an invented effective date", async ({
    page,
}) => {
    const f = await fixture(page, { legacy: true });
    await expect(page.locator("#drawer-body")).toContainText("Earlier award decisions are unknown");
    await expect(page.locator("#drawer-body")).toContainText("Accepted course publication: unknown");
    await recordAction(page, "Correction history");
    await expect(page.locator("#drawer-body")).toContainText(
        "Earlier saved receipt · effective time unknown",
    );
    await expect(page.locator("#drawer-body")).toContainText("Earlier fictional receipt.");
    expect(f.calls.some((c) => c.path.endsWith("/confirm/"))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("registrar reviews a source period independently from completion, credits and the posting term", async ({
    page,
}) => {
    const f = await fixture(page);
    await expect(page.locator("#drawer-body")).toContainText("Sending institution's period start: Unknown");
    await page.getByRole("button", { name: "Academic details", exact: true }).click();
    const date = page.getByLabel("Source period start", { exact: true });
    await expect(date).toHaveJSProperty("required", false);
    await expect(date).toHaveAttribute("max", "2026-05-01");
    await date.fill("2026-01-12");
    const reason = page.getByRole("textbox", { name: "Reason and source evidence", exact: true });
    await expect(reason).toHaveJSProperty("required", true);
    await reason.fill("Fictional <b>source</b> transcript verification.");
    await page.getByRole("button", { name: "Review details", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Unknown → 2026-01-12");
    await expect(page.locator("#drawer-body b")).toHaveCount(0);
    expect(f.calls.some((c) => c.path.endsWith("source-period/commit/"))).toBe(false);
    await page.getByRole("button", { name: "Revise details", exact: true }).click();
    await expect(page.getByRole("textbox", { name: "Reason and source evidence", exact: true })).toHaveValue(
        "Fictional <b>source</b> transcript verification.",
    );
    await page.getByRole("button", { name: "Review details", exact: true }).click();
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const audit = await new AxeBuilder({ page })
        .include("#drawer-body")
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(audit.violations).toEqual([]);
    await page.getByRole("button", { name: "Confirm details", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText(
        "Sending institution's period start: 2026-01-12",
    );
    await expect(page.locator("#drawer-body")).toContainText("Completed 2026-05-01 · Posting term 26/FA");
    const review = f.calls.find((c) => c.path.endsWith("source-period/review/"));
    expect(review).toMatchObject({
        data: {
            version: 0,
            academic_on: "2026-01-12",
            reason: "Fictional <b>source</b> transcript verification.",
        },
        csrf: "fictional-test-token",
    });
    expect(f.calls.find((c) => c.path.endsWith("source-period/commit/"))).toMatchObject({
        data: { review_token: "fictional-source-period-review" },
        csrf: "fictional-test-token",
    });
    expect(f.calls.some((c) => c.path === f.endpoint + "confirm/")).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("clearing source period is explicit and curated history pages preserve the previous date", async ({
    page,
}) => {
    const f = await fixture(page, { periodKnown: true });
    await page.getByRole("button", { name: "Academic details", exact: true }).click();
    await page.getByLabel("Source period start", { exact: true }).fill("");
    await page
        .getByRole("textbox", { name: "Reason and source evidence", exact: true })
        .fill("Fictional source evidence withdrawn.");
    await page.getByRole("button", { name: "Review details", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("2026-01-12 → Unknown");
    await page.getByRole("button", { name: "Confirm details", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Sending institution's period start: Unknown");
    await recordAction(page, "Academic history");
    await expect(page.locator("#drawer-body")).toContainText("Award established");
    await page.getByRole("button", { name: "Next source history page", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("2026-01-12 → Unknown");
    await expect(page.locator("#drawer-body")).not.toContainText("Fictional source evidence withdrawn");
    await page.getByRole("button", { name: "Previous source history page", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Award established");
    expect(f.calls.find((c) => c.path.endsWith("source-period/review/"))?.data.academic_on).toBeNull();
    expect(
        f.calls.some(
            (c) =>
                c.path.endsWith("source-period/history/") &&
                c.data.cursor === "fictional-frozen-source-cursor",
        ),
    ).toBe(true);
    expect(f.errors).toEqual([]);
});

test("untracked source history stays unknown before a reviewed date decision", async ({ page }) => {
    const f = await fixture(page, { untracked: true });
    await expect(page.getByRole("button", { name: "Academic details", exact: true })).toHaveCount(1);
    await recordAction(page, "Academic history");
    await expect(page.locator("#drawer-body")).toContainText("Earlier source history is unknown");
    await expect(page.locator("#drawer-body")).toContainText("No recorded source decisions on this page");
    expect(f.calls.some((c) => c.path.endsWith("source-period/commit/"))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("a stale source review keeps entered fields and never confirms the date", async ({ page }) => {
    const f = await fixture(page, { rejectPeriod: true });
    await page.getByRole("button", { name: "Academic details", exact: true }).click();
    await page.getByLabel("Source period start", { exact: true }).fill("2026-01-12");
    await page
        .getByRole("textbox", { name: "Reason and source evidence", exact: true })
        .fill("Fictional concurrent source review.");
    await page.getByRole("button", { name: "Review details", exact: true }).click();
    await expect(page.locator("#drawer-error")).toContainText("The transfer award changed");
    await expect(page.getByLabel("Source period start", { exact: true })).toHaveValue("2026-01-12");
    expect(f.calls.some((c) => c.path.endsWith("source-period/commit/"))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("an interrupted confirmation reuses the same reviewed source-period command", async ({ page }) => {
    const f = await fixture(page, { interruptPeriod: true });
    await page.getByRole("button", { name: "Academic details", exact: true }).click();
    await page.getByLabel("Source period start", { exact: true }).fill("2026-01-12");
    await page
        .getByRole("textbox", { name: "Reason and source evidence", exact: true })
        .fill("Fictional reviewed source.");
    await page.getByRole("button", { name: "Review details", exact: true }).click();
    await page.getByRole("button", { name: "Confirm details", exact: true }).click();
    await expect(page.locator('#drawer-body .record-task-content [role="status"]')).toContainText('The result is uncertain.');
    await expect(page.getByRole('button', { name: 'Revise details', exact: true })).toBeDisabled();
    await page.getByRole("button", { name: "Retry original confirmation", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText(
        "Sending institution's period start: 2026-01-12",
    );
    const calls = f.calls.filter((c) => c.path.endsWith("source-period/commit/"));
    expect(calls).toHaveLength(2);
    expect(calls[0].data).toEqual(calls[1].data);
    expect(f.errors).toEqual([]);
});

test("registrar resolves unknown acceptance with explicit choices, review and interrupted-retry recovery", async ({
    page,
}) => {
    const f = await fixture(page, { untracked: true, moreCourses: true, interruptCourse: true });
    await page.getByRole("button", { name: "Review accepted course", exact: true }).click();
    const choice = page.getByLabel("Accepted course publication", { exact: false });
    await expect(choice).toHaveValue("");
    await expect(page.locator("#drawer-body")).toContainText("earlier accepted publication is unknown");
    await page.getByRole("button", { name: "More course choices", exact: true }).click();
    await expect(choice).toBeFocused();
    await choice.selectOption(id(52));
    await page.getByRole("textbox", { name: "Effective date", exact: true }).fill("2026-08-01");
    await page
        .getByRole("textbox", { name: "Reason and acceptance evidence", exact: true })
        .fill("Fictional evidence <script>retained</script>");
    await page.getByRole("button", { name: "Review accepted definition", exact: true }).click();
    await expect(page.getByRole("region", { name: "Accepted course comparison", exact: true })).toContainText(
        "Reviewed <script>algebra</script>",
    );
    await expect(page.locator("#drawer-body script")).toHaveCount(0);
    await page.getByRole("button", { name: "Revise accepted course", exact: true }).click();
    await expect(choice).toHaveValue(id(52));
    await expect(page.getByRole("textbox", { name: "Effective date", exact: true })).toHaveValue(
        "2026-08-01",
    );
    await expect(
        page.getByRole("textbox", { name: "Reason and acceptance evidence", exact: true }),
    ).toHaveValue("Fictional evidence <script>retained</script>");
    await page.getByRole("button", { name: "Review accepted definition", exact: true }).click();
    await page.setViewportSize({ width: 375, height: 812 });
    const a11y = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(a11y.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole("button", { name: "Confirm course acceptance", exact: true }).click();
    await expect(page.locator('#drawer-body .record-task-content [role="status"]')).toContainText('The result is uncertain.');
    await expect(page.getByRole('button', { name: 'Revise accepted course', exact: true })).toBeDisabled();
    await page.getByRole("button", { name: "Retry original confirmation", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Reviewed <script>algebra</script>");
    await expect(page.getByRole("region", { name: "Current transfer award", exact: true })).toContainText(
        "3",
    );
    const writes = f.calls.filter((c) => c.path.endsWith("accepted-course/commit/"));
    expect(writes).toHaveLength(2);
    expect(writes[0].data).toEqual(writes[1].data);
    expect(writes[0].csrf).toBe("fictional-test-token");
    await recordAction(page, "Course definition history");
    await expect(page.locator("#drawer-body")).toContainText("Earlier facts observed");
    await page.getByRole("button", { name: "Next course history page", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Reviewed <script>algebra</script>");
    await page.getByRole("button", { name: "Previous course history page", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Fictional algebra");
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test("stale accepted-course review preserves entered values and never submits a confirmation", async ({
    page,
}) => {
    const f = await fixture(page, { staleCourse: true });
    await page.getByRole("button", { name: "Review accepted course", exact: true }).click();
    await page.getByLabel("Accepted course publication", { exact: false }).selectOption(id(51));
    await page
        .getByRole("textbox", { name: "Reason and acceptance evidence", exact: true })
        .fill("Fictional source.");
    await page.getByRole("button", { name: "Review accepted definition", exact: true }).click();
    await expect(page.locator("#drawer-error")).toContainText("award changed");
    await expect(page.getByLabel("Accepted course publication", { exact: false })).toHaveValue(id(51));
    await expect(
        page.getByRole("textbox", { name: "Reason and acceptance evidence", exact: true }),
    ).toHaveValue("Fictional source.");
    expect(f.calls.some((c) => c.path.endsWith("accepted-course/commit/"))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("course acceptance explains missing publications without creating a review", async ({ page }) => {
    const f = await fixture(page, { noCourses: true });
    await page.getByRole("button", { name: "Review accepted course", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Catalog staff must publish");
    expect(f.calls.some((c) => c.path.endsWith("accepted-course/review/"))).toBe(false);
    expect(f.errors).toEqual([]);
});

test("registrar corrects posting term and completion in one academic review", async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole("button", { name: "Academic details", exact: true }).click();
    await page
        .getByRole("combobox", { name: "Posting term", exact: true })
        .selectOption("01K00000000000000000000061");
    await page.getByRole("textbox", { name: "External completion date", exact: true }).fill("2026-05-12");
    await page
        .getByRole("textbox", { name: "Reason and source evidence", exact: true })
        .fill("Fictional term correction.");
    const accessibility = await new AxeBuilder({ page })
        .include("#drawer-body")
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(accessibility.violations).toEqual([]);
    await page.getByRole("button", { name: "Review details", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Posting term: 26/FA → 27/SP");
    await page.getByRole("button", { name: "Confirm details", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Completed 2026-05-12 · Posting term 27/SP");
    await recordAction(page, "Academic history");
    await page.getByRole("button", { name: "Next source history page", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Posting term corrected");
    expect(f.calls.filter((c) => c.path.endsWith("source-period/commit/"))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test("registrar searches and replaces a receiving course without re-awarding credit", async ({ page }) => {
    const f = await fixture(page);
    await page.getByRole("button", { name: "Review accepted course", exact: true }).click();
    const reason = page.getByRole("textbox", { name: "Reason and acceptance evidence", exact: true });
    await reason.fill("Fictional replacement evaluation.");
    expect(f.calls.some((c) => c.path.endsWith("accepted-course/search/"))).toBe(false);
    await page.getByText("Choose another course", { exact: true }).click();
    await page.getByRole("searchbox", { name: "Find receiving course", exact: true }).fill("ENG");
    await page.getByRole("button", { name: "Find courses", exact: true }).click();
    await expect(
        page.getByRole("button", { name: "ENG.220 · Fictional literature", exact: true }),
    ).toBeVisible();
    const searchAccessibility = await new AxeBuilder({ page })
        .include("#drawer-body")
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(searchAccessibility.violations).toEqual([]);
    await page.getByRole("button", { name: "ENG.220 · Fictional literature", exact: true }).click();
    await expect(reason).toHaveValue("Fictional replacement evaluation.");
    await page
        .getByRole("combobox", { name: "Accepted course publication", exact: true })
        .selectOption(id(63));
    const accessibility = await new AxeBuilder({ page })
        .include("#drawer-body")
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(accessibility.violations).toEqual([]);
    await page.getByRole("button", { name: "Review accepted definition", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("replaces the receiving course");
    await page.getByRole("button", { name: "Revise accepted course", exact: true }).click();
    await expect(
        page.getByRole("combobox", { name: "Accepted course publication", exact: true }),
    ).toHaveValue(id(63));
    await page.getByRole("button", { name: "Review accepted definition", exact: true }).click();
    await page.getByRole("button", { name: "Confirm course acceptance", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("ENG.220");
    await recordAction(page, "Course definition history");
    await page.getByRole("button", { name: "Next course history page", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Receiving course replaced");
    await expect(page.locator("#drawer-body")).toContainText("MATH.101");
    expect(f.calls.filter((c) => c.path.endsWith("accepted-course/commit/"))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

for (const status of ['verified', 'limited']) {
    test(`selected transfer credit ${status} check returns to its award`, async ({page}) => {
        const {calls, errors} = await fixture(page, {support: true, checkStatus: status});
        await recordAction(page, 'Check selected academic history');
        await expect(page.getByRole('heading', {name: 'Selected academic record', exact: true})).toBeVisible();
        expect(calls.some(c => c.path.endsWith('/run/'))).toBe(false);
        const run = page.getByRole('button', {name: 'Run history check', exact: true});
        await expect(run).toBeEnabled();
        await run.focus(); await page.keyboard.press('Enter');
        const result = page.getByRole('region', {name: 'Current check result', exact: true});
        await expect(result).toContainText(status === 'limited' ? 'Check limit reached' : 'Academic sources checked: 1');
        expect(calls.find(c => c.path === `/sis/history-checks/credit/${id(47)}/run/`)).toBeTruthy();
        await page.setViewportSize({width: 320, height: 812});
        await page.evaluate(() => {document.documentElement.style.fontSize = '200%';});
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        const axe = await new AxeBuilder({page}).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
        expect(axe.violations.map(v => v.id)).toEqual([]);
        if (status === 'verified') await page.screenshot({path: '/tmp/etsis-selected-credit-phone.png'});
        await page.getByRole('button', {name: 'Back to record', exact: true}).click();
        await expect(page.getByRole('button', {name: 'Correct credits or grade', exact: true})).toBeVisible();
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
        expect(errors).toEqual([]);
    });
}

test('selected transfer credit check discards late results after returning to the award', async ({page}) => {
    let requested, release;
    const pending = new Promise(resolve => {requested = resolve;});
    const held = new Promise(resolve => {release = resolve;});
    const {errors} = await fixture(page, {support: true, delayCheck: async () => {requested(); await held;}});
    await recordAction(page, 'Check selected academic history');
    await page.getByRole('button', {name: 'Run history check', exact: true}).click();
    await pending;
    await page.getByRole('button', {name: 'Back to record', exact: true}).click();
    const response = page.waitForResponse(r => r.url().endsWith('/run/'));
    release(); await response;
    await expect(page.getByRole('button', {name: 'Correct credits or grade', exact: true})).toBeVisible();
    await expect(page.getByRole('region', {name: 'Current check result', exact: true})).toHaveCount(0);
    expect(errors).toEqual([]);
});

test('selected transfer credit check clears results after permission loss', async ({page}) => {
    const {errors} = await fixture(page, {support: true});
    await recordAction(page, 'Check selected academic history');
    await page.getByRole('button', {name: 'Run history check', exact: true}).click();
    const result = page.getByRole('region', {name: 'Current check result', exact: true});
    await expect(result).toContainText('Support reference:');
    await page.route('**/history-checks/**', r => r.fulfill({status: 403, json: {error: 'Current support duty is required.'}}));
    await page.getByRole('button', {name: 'Refresh previous checks', exact: true}).click();
    await expect(result).toBeEmpty();
    await expect(page.getByRole('region', {name: 'Previous history checks', exact: true})).toBeEmpty();
    expect(errors).toEqual([]);
});

const completionFlows = [
    { kind: 'correction', confirm: 'Confirm academic correction', revise: 'Change correction',
        review: 'Review proposed correction', reason: 'Registrar reason', write: 'confirm/' },
    { kind: 'details', confirm: 'Confirm details', revise: 'Revise details',
        review: 'Review details', reason: 'Reason and source evidence', write: 'source-period/commit/' },
    { kind: 'course', confirm: 'Confirm course acceptance', revise: 'Revise accepted course',
        review: 'Review accepted definition', reason: 'Reason and acceptance evidence', write: 'accepted-course/commit/' },
];
async function prepareCompletion(page, flow) {
    if (flow.kind === 'correction') return correction(page);
    await page.getByRole('button', { name: flow.kind === 'course' ? 'Review accepted course' : 'Academic details', exact: true }).click();
    if (flow.kind === 'course') await page.getByLabel('Accepted course publication', { exact: false }).selectOption(id(51));
    else await page.getByLabel('Source period start', { exact: true }).fill('2026-01-12');
    await page.getByRole('textbox', { name: flow.reason, exact: true }).fill('Fictional recovery <script>private</script>');
    await page.getByRole('button', { name: flow.review, exact: true }).click();
}
for (const flow of completionFlows) {
    test(`${flow.kind} review directs a changed award status to its current tasks`, async ({ page }) => {
        const f = await fixture(page, { completionStatus: 409, statusAfterConflict: 'V' });
        await prepareCompletion(page, flow);
        await page.getByRole('button', { name: flow.confirm, exact: true }).click();
        await expect(page.locator('#drawer-body .record-task-content [role="status"]')).toContainText('The transfer award or review changed.');
        await page.getByRole('button', { name: flow.revise, exact: true }).click();
        await expect(page.locator('#drawer-body .record-task-content [role="status"]')).toContainText('The award status no longer supports this action.');
        await expect(page.getByRole('button', { name: flow.revise, exact: true })).toBeDisabled();
        await page.getByRole('button', { name: 'Review current award', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Reinstate this award', exact: true })).toBeVisible();
        expect(f.calls.filter(c => c.path.endsWith(flow.kind === 'correction' ? '/preview/' : '/review/'))).toHaveLength(1);
        expect(f.errors).toEqual([]);
    });
    test(`${flow.kind} confirmation refreshes changed sources and preserves the reviewed draft`, async ({ page }) => {
        const f = await fixture(page, { completionStatus: 409 });
        await prepareCompletion(page, flow);
        await page.getByRole('button', { name: flow.confirm, exact: true }).click();
        const status = page.locator('#drawer-body .record-task-content [role="status"]');
        await expect(status).toContainText('The transfer award or review changed.');
        await expect(status).toBeFocused();
        await expect(page.getByRole('button', { name: flow.confirm, exact: true })).toBeDisabled();
        if (flow.kind === 'correction') await page.screenshot({ path: '/tmp/etsis-transfer-completion-desktop.png' });
        await page.setViewportSize({ width: 320, height: 900 });
        await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
        const a11y = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
        expect(a11y.violations).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        if (flow.kind === 'correction') {
            await status.scrollIntoViewIfNeeded();
            await page.screenshot({ path: '/tmp/etsis-transfer-completion-mobile.png' });
        }
        await page.getByRole('button', { name: flow.revise, exact: true }).click();
        await expect(page.getByRole('textbox', { name: flow.reason, exact: false })).toHaveValue(
            flow.kind === 'correction' ? 'Fictional correction <script>private</script>' : 'Fictional recovery <script>private</script>',
        );
        if (flow.kind === 'course') await expect(page.getByLabel('Accepted course publication', { exact: false })).toHaveValue(id(51));
        if (flow.kind === 'details') await expect(page.getByLabel('Source period start', { exact: true })).toHaveValue('2026-01-12');
        await page.getByRole('button', { name: flow.review, exact: true }).click();
        const reviews = f.calls.filter(c => c.path.endsWith(flow.kind === 'correction' ? '/preview/' : '/review/'));
        expect(reviews).toHaveLength(2);
        if (flow.kind !== 'correction') expect(reviews[1].data.version).toBe(1);
        await page.getByRole('button', { name: flow.confirm, exact: true }).click();
        await expect(page.locator('#drawer-body')).toContainText(flow.kind === 'correction' ? 'Saved correction' : 'Current award');
        expect(f.calls.filter(c => c.path === f.endpoint).length).toBeLessThanOrEqual(8);
        expect(f.errors).toEqual([]);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });
    test(`${flow.kind} confirmation clears private review details after access loss`, async ({ page }) => {
        const f = await fixture(page, { completionStatus: 403 });
        await prepareCompletion(page, flow);
        await page.getByRole('button', { name: flow.confirm, exact: true }).click();
        const body = page.locator('#drawer-body'), status = body.locator('.record-task-content').getByRole('status');
        await expect(status).toContainText('Private review details have been cleared.');
        await expect(status).toBeFocused();
        for (const text of ['Alex', 'Example', 'Fictional College', 'private</script>', '3.125']) await expect(body).not.toContainText(text);
        await expect(body.locator('input, textarea')).toHaveCount(0);
        await expect(body.getByRole('button', { name: flow.confirm, exact: true })).toHaveCount(0);
        await expect(body.getByRole('button', { name: flow.revise, exact: true })).toHaveCount(0);
        expect(f.errors).toEqual([]);
    });
    test(`${flow.kind} confirmation discards a late result after the drawer closes`, async ({ page }) => {
        let release;
        const pending = new Promise(resolve => { release = resolve; });
        const f = await fixture(page, { deferConfirmation: () => pending });
        await prepareCompletion(page, flow);
        await expect(page.getByRole('button', { name: flow.confirm, exact: true })).toBeVisible();
        const contextReads = f.calls.filter(c => c.path === f.endpoint).length;
        const response = page.waitForResponse(r => r.url().endsWith(f.endpoint + flow.write));
        await page.getByRole('button', { name: flow.confirm, exact: true }).click();
        await expect(page.getByRole('button', { name: flow.revise, exact: true })).toBeDisabled();
        await page.getByRole('button', { name: 'Close record', exact: true }).click();
        release();
        await response;
        await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
        expect(f.calls.filter(c => c.path === f.endpoint)).toHaveLength(contextReads);
        expect(f.errors).toEqual([]);
    });
}
test('an uncertain correction with no accepted receipt can still retry its original confirmation', async ({ page }) => {
    const f = await fixture(page, { completionStatus: 500 });
    await correction(page);
    await page.getByRole('button', { name: 'Confirm academic correction', exact: true }).click();
    await expect(page.locator('#drawer-body .record-task-content [role="status"]')).toContainText('The result is uncertain.');
    await page.getByRole('button', { name: 'Check saved correction', exact: true }).click();
    await expect(page.locator('#drawer-body .record-task-content [role="status"]')).toContainText('The original receipt could not be loaded.');
    await expect(page.locator('#drawer-body')).toContainText('Fictional correction <script>private</script>');
    await page.getByRole('button', { name: 'Retry original confirmation', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Saved correction');
    const writes = f.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(writes).toHaveLength(2);
    expect(writes[0].data).toEqual(writes[1].data);
    expect(f.operations.size).toBe(1);
    expect(f.errors).toEqual([]);
});
