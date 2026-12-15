'use strict';
const { expect } = require('@playwright/test');
const id = (n) => String(n).padStart(26, "0");
async function fixture(page, mode = "retry", quantity = null, ceus = null, offering = null, options = {}) {
    const calls = [],
        errors = [];
    let restored = false,
        confirms = 0,
        reviews = 0;
    page.on("pageerror", (error) => errors.push(error.stack || error.message));
    await page.route("**/sis/**", async (route) => {
        const req = route.request(),
            path = new URL(req.url()).pathname;
        const data = req.postData()
            ? JSON.parse(new URLSearchParams(req.postData()).get("_workspace_json"))
            : {};
        calls.push({ path, data, csrf: req.headers()["x-csrf-token"] });
        let result = { items: [], next_after: null },
            status = 200;
        if (path === "/sis/ui/metrics/")
            result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === "/sis/ui/data/students/")
            result.items = [
                {
                    id: id(1),
                    given_name: "Alex",
                    family_name: "Example",
                    institutional_id: "FICTIONAL",
                    active: true,
                },
            ];
        else if (path.endsWith("/record/"))
            result = {
                id: id(1),
                person_id: id(35),
                given_name: "Alex",
                family_name: "Example",
                institutional_id: "FICTIONAL",
                active: true,
                primary_program: { code: "BA", title: "Fictional program" },
                entry_term: { code: "26/FA" },
            };
        else if (path.endsWith("/registration-history/")) {
            Object.assign(result, { student_id: id(1), after: data.after || null, enrollment_id: data.enrollment_id || null });
            result.items = [
                {
                    student_id: id(1), enrollment_id: id(2),
                    section_id: id(3),
                    section_code: "HIST.101.A",
                    term_code: "26/FA",
                    status: restored ? "A" : "W",
                    current_records_removed: false,
                    earlier_history_unknown: false,
                    items: [
                        {
                            action: "registered",
                            section_sequence: 1,
                            effective_at: "2026-08-10T17:00:00Z",
                            recorded_at: "2026-08-10T17:00:00Z",
                        },
                        {
                            action: "late_drop",
                            section_sequence: 2,
                            effective_at: "2026-08-20T17:00:00Z",
                            recorded_at: "2026-08-20T17:00:00Z",
                        },
                        ...(restored
                            ? [
                                  {
                                      action: "reinstated",
                                      offering_changes: offering || [],
                                      section_sequence: 3,
                                      effective_at: "2026-08-21T17:00:00Z",
                                      recorded_at: "2026-08-21T17:00:00Z",
                                  },
                              ]
                            : []),
                    ],
                },
            ];
        } else if (path.endsWith("/reinstatement/review/")) {
            reviews++;
            result = {
                operation_id: id(reviews + 10),
                enrollment_id: id(2),
                revision: "a".repeat(64),
                review_token: `fictional-review-${reviews}`,
                reason: data.reason?.trim(),
                can_confirm: mode !== "blocked" || reviews > 1,
                previous_status: "W",
                restored_status: "A",
                withdrawn_at: "2026-08-20T17:00:00Z",
                attempted_milli: 3000,
                financial_effect: "preserve_existing_postings",
                expires_at: "2026-08-21T17:20:00Z",
                ...(quantity ? {registered_credit_restoration: quantity} : {}),
                ...(ceus ? {ceu_preservation: ceus} : {}),
                offering_changes: offering || [],
                section: {
                    id: id(3), active: true, seats_remaining: 1,
                    code: "HIST.101.A",
                    section_version_id: null,
                    prerequisite_courses: [],
                    corequisite_courses: [],
                },
                student: {
                    id: id(1), enrollment_id: null, institutional_id: "FICTIONAL", issues: [],
                    given_name: "Alex",
                    family_name: "Example",
                    schedule: {
                        status: "verified",
                        conflict_count: 0,
                        unpublished_count: 0,
                        blocked: false,
                    },
                    readiness: [
                        {
                            label: "Waitlist priority",
                            status: mode === "blocked" && reviews === 1 ? "blocked" : "met",
                            message: "Earlier accepted waitlist requests have priority.",
                            next_step: "Review the queue.",
                        },
                    ],
                    prerequisites: { status: "met" },
                    corequisites: { status: "not_required" },
                },
            };
            if (mode === "validation" && reviews === 1) {
                status = 422;
                result = {
                    error: "Please correct the highlighted fields.",
                    errors: [
                        {
                            field: "reason",
                            message:
                                "Give a clear reason for this fictional withdrawal correction.",
                        },
                    ],
                };
            }
        } else if (path.endsWith("/reinstatement/confirm/")) {
            confirms++;
            if (mode === "denied") {
                status = 403;
                result = { error: "Access changed." };
            } else if (mode === 'stale' && confirms === 1) {
                status = 409;
                result = { error: 'The current section settings changed. Review reinstatement again.' };
            } else if (mode === "retry" && confirms === 1) {
                status = 503;
                result = { error: "Fictional interrupted response. Retry the same confirmation." };
            } else {
                restored = true;
                result = {
                    operation_id: data.operation_id, academic_version: 2, enrollment_id: id(2),
                    academic_credit_id: id(4),
                    status: "A",
                    version: 2,
                };
            }
        }
        if (options.result) result = options.result(result, path, data);
        await route.fulfill({
            status,
            json: result,
            headers: { "Cache-Control": "private, no-store" },
        });
    });
    await page.goto("/admin/reinstatement-fixture/");
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator("#directory-search").fill("Alex");
    await page.locator("#directory-search").press("Enter");
    await page.getByRole("button", { name: "Alex Example", exact: true }).click();
    if (options.skipOpen) return { calls, errors, id };
    await page.getByRole("button", { name: "Registration history", exact: true }).click();
    if (!options.historyOnly) await page.getByRole("button", { name: "Reinstate this withdrawal", exact: true }).click();
    return { calls, errors, id };
}
async function review(page) {
    await page
        .getByLabel("Reason for reinstating this withdrawal")
        .fill("Fictional reviewed correction <img src=x onerror=alert(1)>");
    await page.getByRole("button", { name: "Review reinstatement", exact: true }).click();
    await expect(
        page.getByRole("button", { name: "Confirm reinstatement", exact: true }),
    ).toBeVisible();
}

module.exports = { fixture, review, id };
