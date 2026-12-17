async function fixture(page, options = {}) {
    const id = (n) => String(n).padStart(26, "0");
    const student = id(1),
        section = id(3),
        enrollment = id(5);
    const state = options.recoveryState || { faults: {}, gates: {}, receipts: new Set(), reviews: 0 };
    const calls = [],
        errors = [];
    let academicOn = options.knownPeriod ? "2026-01-12" : null;
    let periodReview, courseReceiptReview;
    const quantities = {
        attempted_milli: 3000,
        completed_milli: 1000,
        grade_points_milli: 9999,
        expected_completed_milli: 0,
        expected_grade_points_milli: 12000,
    };
    let gradeReviews = 0, correctionStatus = "pending", correctionOutcome;
    let date = options.known ? "2026-08-01" : null,
        version = 3,
        reviewed;
    page.on("pageerror", (e) => errors.push(e.message));
    await page.route("**/sis/**", async (route) => {
        const req = route.request(),
            path = new URL(req.url()).pathname;
        const data = req.postData()
            ? JSON.parse(new URLSearchParams(req.postData()).get("_workspace_json"))
            : {};
        calls.push({ path, data, csrf: req.headers()["x-csrf-token"] });
        const stage = path.endsWith('/grade-choices/') ? 'current' : path.includes('/course-publication/') && path.endsWith('/choices/') ? 'publications'
            : path.includes('/course-publication/') && path.endsWith('/courses/') ? 'search'
            : /\/(academic-details|academic-dates|course-publication)\/(review|commit)\/$/.test(path) ? path.split('/').at(-2) : null;
        if (stage && state.gates[stage]) await state.gates[stage];
        if (stage && state.faults[stage]) return route.fulfill({ status: state.faults[stage], json: { error: 'Fictional private unavailable source.' } });
        if (stage === 'commit') {
            if (state.receipts.has(data.review_token)) return route.fulfill({ json: { items: [], next_after: null } });
            state.receipts.add(data.review_token);
        }

        let result = { items: [], next_after: null };
        if (path === "/sis/ui/metrics/") result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.endsWith('/directory-privacy/')) result = { student_id: student, name: 'Alex Example',
            institutional_id: 'FICTIONAL', status: 'none_recorded', directory_sharing_restricted: false,
            as_of: '2026-08-11', timezone: 'UTC' };
        else if (path === "/sis/ui/data/students/")
            result = {
                items: [
                    {
                        id: student,
                        person_id: id(2),
                        given_name: "Alex",
                        family_name: "Example",
                        institutional_id: "FICTIONAL",
                        active: true,
                    },
                ],
                next_after: null,
            };
        else if (path === "/sis/ui/data/terms/")
            result = {
                items: [
                    { id: id(10), code: "26/FA" },
                    { id: id(11), code: "26/SP" },
                ],
                next_after: null,
            };
        else if (path.endsWith("/record/"))
            result = {
                id: student,
                person_id: id(35),
                given_name: "Alex",
                family_name: "Example",
                institutional_id: "FICTIONAL",
                primary_program: { code: "BA", title: "Fictional program" },
                entry_term: { code: "26/FA" },
                active: true,
            };
        else if (path.endsWith("/transcript/"))
            result = {
                student_id: student,
                credits: [
                    {
                        id: id(81),
                        student_id: student,
                        credit_type: "institutional",
                        source_id: enrollment,
                        section_id: section,
                        course_code: "CS.101",
                        course_title: "Fictional course",
                        grade_code: options.missingGrade ? null : options.withdrawn ? "W" : "A",
                        grade_id: options.missingGrade ? null : id(4),
                        completed_milli: options.reconcile ? 1000 : options.withdrawn ? 0 : 3000,
                        grade_points_milli: options.reconcile ? 9999 : options.withdrawn ? 0 : 12000,
                        status: options.withdrawn ? "W" : "A",
                    },
                ],
            };
        else if (path.endsWith("/grade-choices/"))
            result = {
                items: [{ id: id(4), code: "A", points_milli: 4000 }],
                current_grade_code: options.missingGrade ? null : options.withdrawn ? "W" : "A",
                withdrawal_grade_correction: !!options.withdrawn,
                missing_withdrawal_grade: !!options.missingGrade,
                requires_quantity_reconciliation: !!options.reconcile,
                withdrawal_quantities: options.reconcile ? quantities : null,
                can_correct_credit_units:
                    !!options.unitCorrection && !options.readOnly && !options.missingGrade,
                current_credit_quantities: {
                    attempted_milli: 3000,
                    completed_milli: options.withdrawn ? 0 : 3000,
                    grade_points_milli: options.withdrawn ? 0 : 12000,
                },
                pending_grade_change: options.pending ? { id: id(8), status: "pending" } : null,
                can_correct_posting_term: !!options.placement && !options.readOnly,
                posting_term_id: id(10),
                posting_term_code: "26/FA",
                posted: true,
                can_amend: !options.readOnly,
                can_record_academic_period:
                    !!options.period && !options.readOnly && !options.knownOffering && !options.reconcile,
                academic_on: academicOn,
                can_correct_course: !!options.courseCorrection && !options.readOnly,
                course_id: id(12),
                can_accept_course: !!options.courseAcceptance && !options.readOnly && !options.reconcile,
                current_version: version,
                completed_on: date,
                enrollment_id: enrollment,
                effective_on_default: "2026-08-11",
                needs_assignment: false,
                pursuits: [],
            };
        else if (path.endsWith("/final-grades/review/")) {
            gradeReviews++;
            result = {
                grade: { code: "A", points_milli: 4000 },
                reason: data.reason,
                withdrawal_grade_correction: !!options.withdrawn,
                missing_withdrawal_grade: !!options.missingGrade,
                withdrawal_quantity_reconciliation: !!options.reconcile,
                withdrawal_quantities: quantities,
                earlier_history_unknown: true,
                review_token: `fictional-reconciliation-${gradeReviews}`,
            };
            if (data.attempted_milli !== undefined) {
                result.credit_unit_correction = {
                    previous_attempted_milli: 3000,
                    attempted_milli: data.attempted_milli,
                };
                result.credit_unit_summary = {
                    previous_attempted_milli: 3000,
                    previous_completed_milli: options.withdrawn ? 0 : 3000,
                    previous_grade_points_milli: options.withdrawn ? 0 : 12000,
                    attempted_milli: data.attempted_milli,
                    completed_milli: options.withdrawn ? 0 : data.attempted_milli,
                    grade_points_milli: data.attempted_milli * 4,
                };
            }
        } else if (path === `/sis/grade-changes/${id(8)}/`) {
            result = {
                id: id(8),
                student_id: student,
                institutional_id: "FICTIONAL",
                course_code: "CS.101",
                status: correctionStatus,
                before: { code: "W" },
                grade: { code: "A" },
                effective_at: "2026-08-11T00:00:00Z",
                reason: "Fictional protected reconciliation evidence.",
                withdrawal_grade_correction: !!options.withdrawn,
                withdrawal_quantity_reconciliation: !!options.reconcile,
                withdrawal_quantities: quantities,
                can_approve: true,
                can_reject: true,
                can_cancel: false,
            };
            if (options.unitCorrection) {
                result.credit_unit_correction = { previous_attempted_milli: 3000, attempted_milli: 4500 };
                result.credit_unit_summary = {
                    previous_attempted_milli: 3000,
                    previous_completed_milli: 3000,
                    previous_grade_points_milli: 12000,
                    attempted_milli: 4500,
                    completed_milli: 4500,
                    grade_points_milli: 18000,
                };
            }
        } else if (path.endsWith("/grade-changes/" + id(8) + "/review/")) {
            correctionOutcome = data.outcome;
            result = {
                request_id: id(8),
                student_id: student,
                operation_id: id(23),
                version: 3,
                before: { code: "W" },
                grade: { code: "A" },
                outcome: data.outcome,
                reason: data.reason,
                review_token: "fictional-independent-review",
            };
        } else if (path.endsWith("/grade-changes/" + id(8) + "/commit/")) {
            correctionStatus = correctionOutcome;
            result = { operation_id: id(23), first_version: 3, last_version: 3 };
        } else if (path.endsWith("/academic-details/review/")) {
            if (options.reject)
                return route.fulfill({
                    status: 409,
                    json: { error: "The academic record changed. Reload before reviewing." },
                });
            reviewed = data.completed_on;
            periodReview = data.academic_on;
            result = {
                previous_academic_on: academicOn,
                previous_completed_on: date,
                academic_on: periodReview,
                completed_on: reviewed,
                previous_posting_term_code_display: "26/FA",
                posting_term_code: "26/SP",
                reason: data.reason,
                review_token: "fictional-details-review",
            };
        } else if (path.endsWith("/academic-details/commit/")) {
            version++;
            academicOn = periodReview;
            date = reviewed;
        } else if (path.endsWith("/academic-dates/review/")) {
            if (options.reject || options.rejectPeriod)
                return route.fulfill({
                    status: 409,
                    json: { error: "The academic record changed. Reload it before reviewing." },
                });
            reviewed = data.completed_on;
            periodReview = data.academic_on;
            result = {
                previous_academic_on: academicOn,
                previous_completed_on: date,
                academic_on: periodReview,
                completed_on: reviewed,
                reason: data.reason,
                review_token: "fictional-dates-review",
            };
        } else if (path.endsWith("/academic-dates/commit/")) {
            version += Number(academicOn !== periodReview) + Number(date !== reviewed);
            academicOn = periodReview;
            date = reviewed;
        } else if (path.endsWith("/course-publication/courses/"))
            result = {
                student_id: student, section_id: section, enrollment_id: enrollment,
                search: data.search, after: data.after ?? null,
                items: [{ id: id(data.after ? 15 : 13), code: "ENG.201", title: "Fictional writing" }],
                next_after: data.after ? null : id(13),
            };
        else if (path.endsWith("/course-publication/choices/"))
            result = {
                student_id: student, section_id: section, enrollment_id: enrollment,
                course_id: data.course_id ?? id(12), cursor: data.cursor ?? null,
                items: [
                    {
                        version_id: id(data.course_id === id(13) ? 14 : data.cursor ? 7 : 6),
                        version: data.cursor ? 2 : 1,
                        code: data.course_id === id(13) ? "ENG.201" : "CS.101",
                        transcript_title: data.cursor
                            ? "Revised <b>fictional</b> title"
                            : "Retained course title",
                    },
                ],
                next_cursor: data.cursor ? null : "fictional-next",
                current_version: version,
                effective_on_default: "2026-08-11",
                current_course_code: data.course_id === id(13) ? "ENG.201" : "CS.101",
                current_course_title: "Earlier unknown reference",
            };
        else if (path.includes("/course-publication/") && path.includes("/receipts/")) {
            const reference = path.split("/").at(-2);
            if (courseReceiptReview?.operation_id !== reference || !state.receipts.has(courseReceiptReview.review_token))
                return route.fulfill({status:404,json:{}});
            result = {student_id:student, section_id:section, enrollment_id:enrollment, operation_id:reference,
                first_version:version, kind:courseReceiptReview.course_correction ? "corrected" : "accepted",
                effective_at:"2026-08-10T17:00:00Z", before:{...courseReceiptReview.before,course_version_id:null},
                after:{...courseReceiptReview.after,course_version_id:courseReceiptReview.course_version_id},
                current:{...courseReceiptReview.after,course_version_id:courseReceiptReview.course_version_id,version}};
        }
        else if (path.endsWith("/course-publication/review/")) {
            if (options.rejectCourse)
                return route.fulfill({
                    status: 409,
                    json: { error: "The academic record changed. Reload before reviewing." },
                });
            result = {
                operation_id: id(90 + state.reviews),
                course_version_id: data.course_version_id,
                course_correction: Boolean(data.course_id),
                before: { course_code: "CS.101", course_title: "Earlier unknown reference" },
                after: {
                    course_code: data.course_id === id(13) ? "ENG.201" : "CS.101",
                    course_title: "Revised <b>fictional</b> title",
                },
                reason: data.reason,
                effective_on: data.effective_on,
                review_token: "fictional-course-review",
            };
            courseReceiptReview = result;
        } else if (path.endsWith("/course-publication/commit/")) version++;
        if (stage === 'review' && options.recoveryState) result.review_token += `-${++state.reviews}`;
        await route.fulfill({ json: result, headers: { "Cache-Control": "private, no-store" } });
    });
    await page.goto(options.withdrawn ? "/admin/closed-grade-fixture/" : "/admin/grade-amend-fixture/");
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator("#directory-search").fill("a");
    await page.locator("#directory-search").press("Enter");
    await page.getByRole("button", { name: "Alex Example", exact: true }).click();
    await page.getByRole("button", { name: "View transcript", exact: true }).click();
    if (options.directCourse)
        await page.getByRole("button", { name: "Course publication", exact: true }).click();
    else
        await page
            .getByRole("button", {
                name: options.missingGrade
                    ? "Resolve withdrawn grade"
                    : options.withdrawn
                      ? "Correct withdrawn grade"
                      : "Review final grade",
                exact: true,
            })
            .click();
    return { calls, errors, student, section, enrollment, state };
}

module.exports = { fixture };
