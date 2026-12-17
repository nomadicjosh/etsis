const {historyCheckResult}=require('./support/history-check-contract.cjs');
const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;

async function openHistory(page, mismatch = null) {
    const id = (n) => String(n).padStart(26, "0");
    const student = id(1),
        person = id(2),
        section = id(3),
        grade = id(4);
    const calls = [],
        errors = [];
    let reviews = 0,
        expireCommit = true;
    page.on("pageerror", (e) => errors.push(e.message));
    let supportReceipts = [];
    await page.route("**/sis/**", async (route) => {
        const req = route.request(),
            path = new URL(req.url()).pathname;
        const data = req.postData()
            ? JSON.parse(new URLSearchParams(req.postData()).get("_workspace_json"))
            : {};
        calls.push({ path, data, csrf: req.headers()["x-csrf-token"] });
        let result = { items: [], next_after: null };
        if (path === `/sis/students/${student}/directory-privacy/`) {
            result = { student_id: student, name: 'Selected fictional student', institutional_id: 'STUDENT-1',
                status: 'restricted', directory_sharing_restricted: true, as_of: '2026-08-10', timezone: 'UTC' };
        } else if (path === "/sis/ui/metrics/") result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === "/sis/ui/data/students/")
            result = {
                items: [
                    {
                        id: student,
                        person_id: person,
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
                person_id: person,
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
                        source_id: id(5),
                        section_id: section,
                        course_code: "CS.101",
                        course_title: "Fictional course",
                        grade_code: "A",
                        status: "A",
                    },
                ],
            };
        else if (path.endsWith("/grade-history/"))
            result = {
                student_id: student, section_id: section, enrollment_id: id(5),
                can_review_scores: true,
                items: [
                    {
                        version: data.cursor ? 11 : 1,
                        action: data.cursor ? "reinstated" : "observed_existing",
                        ...(data.cursor ? {registered_credit_restoration:{original_milli:3000,registered_milli:4500,correction_count:1}} : {}),
                        ...(data.cursor ? { ceu_preservation: { decision_count: 2, award: {
                            earned_milli: 1250, offered_milli: 1250, section_version_id: id(9), completed_on: '2026-08-01',
                        } } } : {}),
                        grade_code: data.cursor ? "A" : "B",
                        effective_at: "2026-08-10",
                        recorded_at: "2026-08-11",
                    },
                    ...data.cursor ? [] : [{
                        version: 2, action: 'grade_decided', grade_code: 'B',
                        coursework_summary: { score_display: '82%', mode: 'points' },
                        effective_at: '2026-08-10', recorded_at: '2026-08-11',
                    }],
                ],
                next_cursor: data.cursor ? null : "fictional-frozen-cursor",
                earlier_history_unknown: true,
                credit_id: data.cursor && mismatch === "credit" ? id(7) : id(6),
            };
        else if (path.endsWith('/accepted-scores/')) {
            const start = data.page === 1 ? 1 : 26;
            result = {
                student_id: student, section_id: section, enrollment_id: id(5), credit_id: id(6),
                decision: data.page === 2 && mismatch === "decision" ? 3 : 2, page: data.page, total: 26,
                items: Array.from({ length: start === 1 ? 25 : 1 }, (_, index) => ({
                    assignment_id: id(start + index), possible_hundredths: index ? 0 : 10000,
                    bonus_hundredths: index ? 150 : 0, earned_hundredths: index ? null : 0,
                    version: index ? 0 : 2, excused: index === 2,
                })),
            };
        }
        else if (path.endsWith("/run/")) {
            result = {result: {status: "verified", events_checked: 4, records_checked: 1, current_records: 1, issues: []},
                receipt: {reference: id(7), status: "verified", events_checked: 4, checked_at: "2026-08-11T10:00:00Z"}, event_limit: 200};
            supportReceipts = [result.receipt];
        } else if (path.startsWith("/sis/history-checks/") && path.endsWith("/history/")) {
            result = {items: supportReceipts, next_after: null};
        } else if (path.endsWith("/grade-choices/"))
            result = {
                enrollment_id: id(5),
                items: [{ id: grade, code: "B", points_milli: 3000 }],
                current_grade_code: "A",
                posted: true,
                can_amend: true,
                current_version: 3,
                effective_on_default: "2026-08-11",
                needs_assignment: false,
                pursuits: [],
            };
        else if (path.endsWith("/final-grades/review/")) {
            reviews++;
            result = {
                grade: { code: "B", points_milli: 3000 },
                reason: data.reason,
                review_token: `fictional-reviewed-correction-${reviews}`,
                earlier_history_unknown: true,
            };
        } else if (path.endsWith("/final-grades/commit/") && expireCommit) {
            expireCommit = false;
            await route.fulfill({
                status: 409,
                json: {
                    error: "This record changed. Reload it before trying again.",
                },
                headers: { "Cache-Control": "private, no-store" },
            });
            return;
        }
        await route.fulfill({
            json: historyCheckResult(path,result),
            headers: { "Cache-Control": "private, no-store" },
        });
    });
    await page.goto("/admin/academic-support-fixture/");
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator("#directory-search").fill("a");
    await page.locator("#directory-search").press("Enter");
    await page.getByRole("button", { name: "Alex Example", exact: true }).click();
    await page.getByRole("button", { name: "View transcript", exact: true }).click();
    await page.getByRole("button", { name: "Grade history", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Earlier history is unknown");
    const action = name => page.getByRole('button', { name, exact: true });
    const saved = action('View saved scores for decision 2');
    await saved.press('Enter');
    const panel = page.getByRole('region', { name: 'Coursework used for decision 2' });
    await expect(panel.getByRole('listitem')).toHaveCount(25);
    await expect(panel).toContainText('Recorded points: 0.00');
    await expect(panel).toContainText('No points recorded');
    await expect(panel).toContainText('Excused');
    await expect(panel).toContainText('Bonus only');
    return { action, panel, saved, calls, errors, id, student, section, grade, person };
}

for (const mismatch of ['credit', 'decision']) {
    test('grade review clears the selected record on a mismatched ' + mismatch, async ({ page }) => {
        const { action, errors } = await openHistory(page, mismatch);
        await action(mismatch === 'credit' ? 'Next page' : 'Next saved scores').press('Enter');
        const drawer = page.locator('#drawer-body');
        await expect(drawer.getByRole('alert')).toBeVisible();
        await expect(drawer).not.toContainText('Recorded points');
        await expect(drawer).not.toContainText('Earlier history is unknown');
        await expect(drawer).not.toContainText('Kept 4.5 registered credits');
        expect(errors).toEqual([]);
    });
}

test("registrar reviews a correction, preserves entries after expiry and reads bounded grade history", async ({
    page,
}) => {
    const { action, panel, saved, calls, errors, id, student, section, grade, person } = await openHistory(page);
    await action('Next saved scores').press('Enter');
    await expect(panel.getByRole('listitem')).toHaveCount(1);
    await expect(panel).toContainText(id(26));
    await action('Previous saved scores').press('Enter');
    await expect(panel.getByRole('listitem')).toHaveCount(25);
    await action('Close saved scores').press('Enter');
    await expect(saved).toBeFocused();
    expect(calls.filter(c => c.path.endsWith('/accepted-scores/')).map(c => c.data.page)).toEqual([1, 2, 1]);
    await page.getByRole("button", { name: "Next page", exact: true }).click();
    await expect
        .poll(() => calls.filter((c) => c.path.endsWith("/grade-history/")).at(-1)?.data)
        .toEqual({ enrollment_id: id(5), cursor: "fictional-frozen-cursor" });
    await expect(page.locator("#drawer-body")).toContainText("Kept 4.5 registered credits; originally 3. Accepted corrections preserved: 1.");
    await expect(page.locator('#drawer-body')).toContainText('Preserve 1.25 CEUs, with verified CEU completion on 2026-08-01');
    await expect(page.locator('#drawer-body')).toContainText('Independent CEU decisions during this withdrawal: 2.');
    await page.getByRole("button", { name: "Check selected academic history", exact: true }).click();
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true }))
        .toContainText('FERPA directory restriction recorded');
    expect(calls.some(c => c.path.endsWith('/run/'))).toBe(false);
    await page.getByRole('button', {name: 'Run history check', exact: true}).click();
    await expect(page.getByRole('region', {name: 'Current check result', exact: true})).toContainText('Academic sources checked: 1');
    expect(calls.find(c => c.path === `/sis/history-checks/credit/${id(6)}/run/`)).toBeTruthy();
    await page.getByRole("button", { name: "Back to record", exact: true }).click();
    await page.getByRole("button", { name: "View transcript", exact: true }).click();
    await page.getByRole("button", { name: "Review final grade", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Alex Example");
    await expect(page.locator("#drawer-body")).toContainText("FICTIONAL");
    await page.getByRole("combobox", { name: "Institutional grade", exact: true }).selectOption(grade);
    await expect(
        page.getByRole("textbox", {
            name: "Reason for correction",
            exact: true,
        }),
    ).toHaveJSProperty("required", true);
    await page
        .getByRole("textbox", { name: "Reason for correction", exact: true })
        .fill("Approved <b>assessment</b> review.");
    await page.getByRole("textbox", { name: "Effective date", exact: true }).fill("2026-08-10");
    await page.getByRole("button", { name: "Review final grade", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Alex Example");
    await expect(page.locator("#drawer-body")).toContainText("FICTIONAL");
    await expect(page.locator("#drawer-body")).toContainText("A → B · 3 grade points");
    await expect(page.locator("#drawer-body b")).toHaveCount(0);
    await page.getByRole("button", { name: "Change review", exact: true }).click();
    await expect(
        page.getByRole("textbox", {
            name: "Reason for correction",
            exact: true,
        }),
    ).toHaveValue("Approved <b>assessment</b> review.");
    await expect(page.getByRole("textbox", { name: "Effective date", exact: true })).toHaveValue(
        "2026-08-10",
    );
    await page.getByRole("button", { name: "Review final grade", exact: true }).click();
    expect(calls.some((c) => c.path.endsWith("/final-grades/commit/"))).toBe(false);
    await expect(page.locator("#drawer-body")).toContainText("This review expires after 20 minutes.");
    await page.setViewportSize({ width: 390, height: 844 });
    const scan = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(scan.violations.map((v) => v.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole("button", { name: "Confirm final grade", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("This review is no longer current");
    await expect(page.getByRole("button", { name: "Confirm final grade", exact: true })).toBeDisabled();
    await page.getByRole("button", { name: "Change review", exact: true }).click();
    await expect(
        page.getByRole("textbox", {
            name: "Reason for correction",
            exact: true,
        }),
    ).toHaveValue("Approved <b>assessment</b> review.");
    await expect(page.getByRole("textbox", { name: "Effective date", exact: true })).toHaveValue(
        "2026-08-10",
    );
    await expect(
        page.getByRole("combobox", {
            name: "Institutional grade",
            exact: true,
        }),
    ).toHaveValue(grade);
    await page.getByRole("button", { name: "Review final grade", exact: true }).click();
    await page.getByRole("button", { name: "Confirm final grade", exact: true }).click();
    await expect
        .poll(() => calls.filter((c) => c.path.endsWith("/final-grades/commit/")).at(-1)?.data)
        .toEqual({
            student_id: student,
            review_token: "fictional-reviewed-correction-3",
        });
    expect(calls.find((c) => c.path.endsWith("/final-grades/review/"))).toMatchObject({
        data: {
            student_id: student,
            enrollment_id: id(5),
            initial_only: false,
            version: 3,
            grade_id: grade,
            effective_on: "2026-08-10",
            reason: "Approved <b>assessment</b> review.",
        },
        csrf: "fictional-test-token",
    });
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

for (const mismatch of ['enrollment_id', 'operation_id', 'credit_unit_correction', 'current', 'stale enrollment']) {
    test('grade submission lookup rejects mismatched ' + mismatch, async ({ page }) => {
        const { action, errors, id, student, section } = await openHistory(page);
        const drawer = page.locator('#drawer-body');
        let reads = 0;
        await page.route('**/final-grade-receipt/', route => {
            if (++reads === 1) return route.fulfill({ status: 404, json: {} });
            if (mismatch === 'stale enrollment') return route.fulfill({ status: 409, json: {} });
            return route.fulfill({ json: {
                student_id: student, section_id: section, enrollment_id: id(5), credit_id: id(6),
                operation_id: id(8), action: 'corrected', version: 4, grade_code: 'WRONG',
                effective_at: '2026-09-01', credit_unit_correction: null,
                current: { version: 4, grade_code: 'A', attempted_milli: 3000, request_status: null },
                [mismatch]: {
                    credit_unit_correction: { previous_attempted_milli: 3000, attempted_milli: -500 },
                    current: { version: 3, grade_code: 'A', attempted_milli: 3000, request_status: null },
                }[mismatch] ?? id(9),
            } });
        });
        await action('Find saved final grade or request').click();
        const field = page.getByLabel('Grade submission reference');
        await field.fill('short');
        await field.press('Enter');
        await expect(drawer.getByRole('alert')).toContainText('26-character');
        expect(reads).toBe(0);
        await field.fill(id(8));
        await field.press('Enter');
        await expect(drawer.getByRole('alert')).toContainText('Could not verify');
        await action('Check saved grade submission').click();
        await expect(field).toHaveCount(0);
        await expect(drawer.getByRole('alert')).toBeVisible();
        await expect(drawer).not.toContainText('Recorded points');
        await expect(drawer).not.toContainText('WRONG');
        expect(reads).toBe(2);
        expect(errors).toEqual([]);
    });
}

for (const fault of ['retry', 'request', 'assignment', 'extra row', 'page']) {
    test('saved assignment lookup keeps the grade decision and page — ' + fault, async ({ page }) => {
        const { action, panel, id, errors, student, section } = await openHistory(page);
        await action('Next saved scores').press('Enter');
        await expect(panel.getByRole('listitem')).toHaveCount(1);
        const field = panel.getByLabel('Saved assignment reference');
        await field.fill('bad');
        await field.press('Enter');
        await expect(field).toBeFocused();
        await expect(field).toHaveAttribute('aria-invalid', 'true');
        const target = { enrollment_id: id(5), credit_id: id(6), decision: 2, assignment_id: id(1) };
        const reads = [];
        await page.route('**/accepted-scores/', route => {
            const data = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
            if (data.page) return route.fallback();
            reads.push(data);
            if (fault === 'retry' && reads.length === 1) return route.abort();
            const row = { assignment_id: fault === 'assignment' ? id(3) : id(1), possible_hundredths: 10000,
                bonus_hundredths: 0, earned_hundredths: 0, version: 2, excused: false };
            return route.fulfill({ json: { ...target, student_id: student, section_id: section, total: 26,
                page: fault === 'page' ? 1 : null, assignment_id: fault === 'request' ? id(4) : id(1),
                items: fault === 'extra row' ? [row, { ...row, assignment_id: id(3) }] : [row] } });
        });
        await field.fill(id(1));
        await field.press('Enter');
        if (fault === 'retry') {
            await action('Retry saved scores').press('Enter');
            await expect(panel.getByRole('listitem')).toHaveCount(1);
            await expect(panel).toContainText('Recorded points: 0.00');
            expect(reads).toEqual([target, target]);
            await action('Return to saved scores page 2').press('Enter');
            await expect(panel).toContainText(id(26));
            await expect(field).toHaveValue('');
        } else {
            await expect(page.locator('#drawer-body').getByRole('alert')).toBeVisible();
            await expect(page.locator('#drawer-body')).not.toContainText('Recorded points');
            expect(reads).toEqual([target]);
        }
        expect(errors).toEqual([]);
    });
}
