const { expect } = require('@playwright/test');
const { recordAction } = require('./workspace-actions.cjs');
const id = number => String(number).padStart(26, '0');
async function fixture(page, options = {}) {
    const app = id(1),
        person = id(2),
        student = id(3),
        assignment = id(4),
        program = id(5),
        term = id(6);
    let status = options.status || "accepted";
    const control = { reviews: 0, reviewHold: null, commitHold: null, reviewError: null, commitError: null, ...options.control };
    const receipts = new Map(), reads = [];
    const posted = [],
        errors = [];
    const source = {
        program_code: "BS.CS",
        program_title: "Fictional computing",
        entry_term_code: "26/FA",
        cohort: { year_code: "2026-2027", revision: 1, catalog_id: null },
    };
    page.on("pageerror", (error) => errors.push(error.message));
    await page.route("**/sis/**", async (route) => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw
            ? JSON.parse(new URLSearchParams(raw).get("_workspace_json"))
            : null;
        if (data) posted.push({ path, data }); else reads.push(path);
        let result = {};
        if (path === "/sis/ui/metrics/")
            result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.endsWith('/notices/')) result = { items: [] };
        else if (path.startsWith("/sis/ui/data/"))
            result = {
                items: path.includes("/applications/")
                    ? [
                          {
                              id: app,
                              given_name: "Fictional",
                              family_name: "Prospect",
                              status,
                          },
                      ]
                    : [],
                next_after: null,
            };
        else if (path === `/sis/applications/${app}/review/`) {
            if (control.currentHold) await control.currentHold;
            if (control.currentError) return route.fulfill({ status: control.currentError, json: { error: "Fictional private context failure." } });
            result = {
                application: {
                    id: { value: control.mismatchCurrent ? id(99) : app },
                    status: control.currentStatus || status,
                    version: status === "accepted" ? 1 : 2,
                    programId: { value: program },
                    entryTermId: { value: term },
                },
                person: {
                    id: { value: person },
                    givenName: "Fictional",
                    familyName: "Prospect",
                    institutionalId: { value: "S-FICTIONAL" },
                },
                labels: {
                    program_code: source.program_code,
                    program_title: source.program_title,
                    term_code: source.entry_term_code,
                },
            };
        } else if (path.endsWith("/matriculate/review/")) {
            if (control.reviewHold) await control.reviewHold;
            if (control.reviewError) return route.fulfill({ status: control.reviewError, json: { error: "Fictional review unavailable." } });
            result = {
                application_id: app, person_id: person, version: 1,
                student_id: student, assignment_id: assignment, program_id: program,
                entry_term_id: control.mismatchReview ? id(99) : term,
                reason: data.reason.trim(),
                source,
                person: {
                    given_name: "Fictional",
                    family_name: "Prospect",
                    institutional_id: "S-FICTIONAL",
                },
                effective_on: "2026-08-10",
                review_token: `fictional-protected-review-token-${++control.reviews}`,
            };
        } else if (path.endsWith("/matriculate/commit/")) {
            if (control.commitHold) await control.commitHold;
            if (control.commitError) {
                const status = control.commitError; control.commitError = null;
                return route.fulfill({ status, json: { error: "Fictional matriculation context changed." } });
            }
            status = "matriculated";
            if (!receipts.has(data.review_token)) receipts.set(data.review_token, {
                application_id: app, student_id: student, assignment_id: control.mismatchReceipt ? id(99) : assignment,
                program_id: program, entry_term_id: term, effective_at: "2026-08-10T10:00:00-07:00",
            });
            result = receipts.get(data.review_token);
            if (control.lostAccepted) { control.lostAccepted = false; return route.abort('failed'); }
        } else if (path.endsWith("/matriculate/history/")) {
            if (control.historyHold) await control.historyHold;
            if (control.historyError) return route.fulfill({ status: control.historyError, json: { error: "Fictional private history failure." } });
            result = {
                application_id: app, person_id: control.mismatchHistoryPerson ? id(99) : person,
                history_recorded: true,
                earlier_history_unknown: false,
                acceptance_history_unknown: false,
                source: {
                    ...source,
                    cohort: { ...source.cohort, catalog_id: id(7) },
                },
                matriculation: {
                    application_id: control.mismatchHistory ? id(99) : app,
                    student_id: student,
                    assignment_id: assignment,
                    program_id: program,
                    entry_term_id: term,
                    effective_at: "2026-08-10T10:00:00-07:00",
                },
            };
        } else throw new Error(`Unexpected request: ${path}`);
        await route.fulfill({
            json: result,
            headers: { "Cache-Control": "private, no-store" },
        });
    });
    await page.goto("/admin/");
    await page
        .locator('.workspace-nav-link[data-workspace="applications"]')
        .click();
    await page
        .getByRole("button", { name: "Fictional Prospect", exact: true })
        .click();
    if (status === 'matriculated') await recordAction(page, 'Matriculation history');
    else {
        await page.getByRole('button', { name: 'Matriculate student', exact: true }).click();
        await expect(page.getByRole('button', { name: 'Refresh matriculation context', exact: true })).toBeEnabled();
    }
    return { posted, errors, control, reads, receipts, app };
}

module.exports = { fixture };
