const {historyCheckResult}=require('./history-check-contract.cjs');
const { expect } = require("@playwright/test");
const { recordAction } = require("./workspace-actions.cjs");
const id = (suffix) => `01K000000000000000000000${String(suffix).padStart(2, "0")}`;
async function fixture(page, options = {}) {
    const state = { failure: {}, gates: {} };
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
        if (path.startsWith(endpoint)) {
            const stage = path === endpoint ? 'current' : path.split('/').at(-2);
            if (state.gates[stage]) await state.gates[stage];
            if (state.failure[stage]) return route.fulfill({ status: state.failure[stage],
                json: { error: 'Fictional private transfer source unavailable.' },
                headers: { 'Cache-Control': 'private, no-store' } });
        }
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
        if (path === `/sis/students/${student}/directory-privacy/`) {
            result = { student_id: student, name: 'Selected fictional student', institutional_id: 'STUDENT-1',
                status: 'restricted', directory_sharing_restricted: true, as_of: '2026-08-10', timezone: 'UTC' };
        } else if (path.includes('/history-checks/')) {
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
                    operation_id: id(90), student_id: student, award_id: award, previous_term_id: value.term_id,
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
                    operation_id: id(93), student_id: student, award_id: award,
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
                student_id: student, award_id: award, cursor: data.cursor,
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
                student_id: student, award_id: award, cursor: data.cursor,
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
            result = { student_id: student, award_id: award, after: data.after, items: [...operations.values()].reverse(), next_after: null };
        await route.fulfill({ status, json: historyCheckResult(path,result), headers: { "Cache-Control": "private, no-store" } });
    });
    await page.goto(options.support ? "/admin/" : options.limited ? "/admin/transfer-only-fixture/" : "/admin/transfer-fixture/");
    await page.locator('.workspace-nav-link[data-workspace="institutions"]').click();
    await page.locator('#directory-tabs [data-workspace="equivalencies"]').click();
    await page.getByRole("button", { name: "Open EXT.101 → MATH.101", exact: true }).click();
    if (!options.limited) await page.getByRole("button", { name: "Review award", exact: true }).click();
    return { calls, errors, operations, endpoint, release, state };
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


module.exports = { fixture, correction, id };
