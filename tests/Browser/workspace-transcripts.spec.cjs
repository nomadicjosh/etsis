const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const id = (n) => `01K000000000000000000000${String(n).padStart(2, "0")}`;
async function accessible(page) {
    const scan = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(
        scan.violations.map((item) => ({ id: item.id, targets: item.nodes.map((node) => node.target) })),
    ).toEqual([]);
}

for (const [academicCheck, dates, gpaMode] of [["verified", true], ["history_gaps", true], ["unavailable", true], ["verified", false],
    ['verified', true, 'mixed'], ['verified', true, 'unknown'], ['verified', true, 'no_eligible']])
    test(`transcript fulfillment retains documents with ${academicCheck} current history and ${dates ? "dated" : "label-only"} standing${gpaMode ? ` and ${gpaMode} GPA contexts` : ''}`, async ({
        page,
    }) => {
        const request = id(1),
            student = id(2),
            document = id(3),
            operation = id(4);
        const calls = [],
            errors = [];
        let status = "pending",
            saved = false,
            evidence = null;
        const policy = { revision: 3, checks: [
            { id: id(11), label: "Check release authorization", details: "Use the fictional office reference.", stage: "preparation" },
            { id: id(12), label: "Verify delivery recipient", details: "Use the institution's approved identity check.", stage: "delivery" },
        ] };
        const layout = { code: 'classic-letter', label: 'Classic · Letter', paper: 'letter', revision: 'a'.repeat(64) };
        const snapshot = {
            presentation: layout,
            student: { name: "Alex Example", institutional_id: "S-FICTIONAL" },
            program: { code: "BS.CS", title: "Computer Science" },
            issuer: { name: "Fictional University", address: "Fictional campus" },
            identity_verification: { earlier_history_unknown: academicCheck === "history_gaps" },
            program_verification: { status: "closed", labels_retained: true, definition_recorded: true },
            academic_verification: { status: academicCheck === "history_gaps" ? "history_gaps" : "verified" },
            standing: { through: "2026-08-10", ...(dates ? {} : { presentation: { periods: "effective_at_cutoff", show_dates: false } }), periods: [{ code: "GOOD", title: "Retained <b>Standing</b>", starts_on: "2026-08-01", ends_on: null }] },
            credits: [
                {
                    history_recorded: true,
                    completed_on: "2026-05-12",
                    academic_on: "2026-01-12",
                    earlier_history_unknown: academicCheck === "history_gaps",
                    term_code: "26/FA",
                    course_code: "MATH.101",
                    course_title: "Algebra <script>example</script>",
                    attempted_milli: 3000,
                    completed_milli: 3000,
                    grade_code: "A",
                },
            ],
            totals: { attempted_milli: 3000, completed_milli: 3000, gpa_milli: 4000 },
        };
        const metadata = {
            request_id: request,
            id: document,
            created_at: "2026-11-07T12:00:00Z",
            prepared_version: 1,
            pdf_hash: "a".repeat(64),
        };
        if (gpaMode) {
            snapshot.totals.gpa_milli = null;
            snapshot.credits[0].counts_gpa = gpaMode !== 'no_eligible';
            snapshot.credits[0].gpa_context = gpaMode === 'no_eligible' ? null : 1;
            const groups = gpaMode === 'no_eligible' ? [] : [{ number: 1, gpa_credits_milli: 3000,
                quality_points_milli: 12000, gpa_milli: 4000, publications: [] }];
            if (gpaMode !== 'no_eligible') {
                snapshot.credits.push({ ...snapshot.credits[0], course_code: 'HIST.101', course_title: 'Fictional history',
                    gpa_context: gpaMode === 'mixed' ? 2 : null });
                snapshot.totals.attempted_milli = snapshot.totals.completed_milli = 6000;
            }
            if (gpaMode === 'mixed') groups.push({ number: 2, gpa_credits_milli: 3000,
                quality_points_milli: 15000, gpa_milli: 5000, publications: [] });
            if (gpaMode === 'no_eligible') {
                snapshot.credits[0].grade_code = null;
                snapshot.credits[0].completed_milli = snapshot.totals.completed_milli = 0;
            }
            snapshot.gpa_review = { status: gpaMode === 'no_eligible' ? 'not_applicable' : 'undetermined',
                groups, unknown_records: gpaMode === 'unknown' ? 1 : 0, value_milli: null };
        }
        page.on("pageerror", (error) => errors.push(error.message));
        const handler = async (route) => {
            const path = new URL(route.request().url()).pathname,
                raw = route.request().postData();
            const data = raw ? JSON.parse(new URLSearchParams(raw).get("_workspace_json")) : null;
            if (data) calls.push({ path, data, csrf: route.request().headers()["x-csrf-token"] });
            if (path.endsWith("/pdf/")) {
                await route.fulfill({
                    body: "%PDF-1.4 Fictional PDF fixture",
                    contentType: "application/pdf",
                    headers: { "Cache-Control": "private, no-store" },
                });
                return;
            }
            let result = {};
            if (path === "/sis/transcript-policy/") {
                await route.fulfill({ json: policy }); return;
            }
            if (path === "/sis/ui/metrics/") result = { cards: [], intake: [], pipeline: [], queue: [] };
            else if ((path.startsWith("/sis/ui/data/") || path === "/sis/transcript-worklist/"))
                result = {
                    items: (path.includes("/transcripts/") || path === "/sis/transcript-worklist/")
                        ? [
                              {
                                  id: request,
                                  student_id: student,
                                  delivery: "pickup",
                                  status,
                                  version: saved ? 1 : 0,
                                  requested_at: "2026-11-07T12:00:00Z",
                                  assignee_name: "Unassigned",
                              },
                          ]
                        : [],
                    next_after: null,
                };
            else if (path === `/portal/api/transcripts/${request}/`)
                result = {
                    id: request,
                    student_id: student,
                    delivery: "pickup",
                    recipient: "",
                    status,
                    version: saved ? 1 : 0,
                };
            else if (path.endsWith("/assignment/"))
                result = { request_id: request, version: 0, request_version: saved ? 1 : 0, status,
                    can_assign: ['pending', 'ready'].includes(status), assignee_id: null, assignee_person_id: null,
                    assignee_name: 'Unassigned', actor_id: id(90), actor_person_id: id(91) };
            else if (path.endsWith("/fulfillment/"))
                result = { request_id: request, status, version: saved ? 1 : 0, document: saved ? metadata : null };
            else if (path.endsWith("/review/"))
                result = {
                    request_id: request, student_id: student,
                    layout, layouts: [layout],
                    snapshot, release_policy: policy,
                    operation_id: document,
                    revision: "f".repeat(64),
                    delivery: "pickup",
                    request_version: 0,
                    review_token: "fictional-preparation-proof",
                };
            else if (path.endsWith("/prepare/")) {
                saved = true;
                status = "ready";
                result = metadata;
            } else if (path === "/sis/ui/operation-id/") result = { id: operation };
            else if (path.endsWith("/delivery-review/"))
                result = {
                    operation_id: operation,
                    review_token: "fictional-delivery-proof",
                    delivery: { ...data, request_id: request, document_id: document }, release_policy: policy,
                };
            else if (path.endsWith("/deliver/")) {
                status = "fulfilled";
                evidence = { evidence: data.evidence, delivered_at: data.delivered_at };
                result = { status, request_id: request, document_id: document, operation_id: data.operation_id,
                    delivered_at: data.delivered_at };
            } else if (path === `/sis/transcript-requests/${request}/documents/${document}/`)
                result = {
                    ...metadata,
                    snapshot, release_policy: policy,
                    is_latest: true,
                    academic_check: academicCheck,
                    academic_changed: academicCheck === "unavailable" ? null : false,
                    delivery: evidence,
                };
            if (path === '/sis/transcript-worklist/' && new URL(route.request().url()).searchParams.get('status') === 'active'
                && ['fulfilled', 'cancelled'].includes(status)) result.items = [];
            if (path === '/sis/transcript-worklist/') {
                // The worklist echoes the accepted filters, as TranscriptWorklistService::page does.
                const filters = new URL(route.request().url()).searchParams;
                Object.assign(result, { scope: filters.get('scope'), status: filters.get('status'),
                    search: filters.get('search') ?? '', after: filters.get('after') || null });
            }
            await route.fulfill({ json: result, headers: { "Cache-Control": "private, no-store" } });
        };
        await page.route("**/sis/**", handler);
        await page.route("**/portal/api/transcripts/**", handler);
        await page.goto("/admin/");
        await page.locator('.workspace-nav-link[data-workspace="transcripts"]').click();
        await page.locator("#directory-results tbody button").first().click();
        await page.getByRole("button", { name: "Review preparation", exact: true }).click();
        await expect(page.getByRole("button", { name: "Prepare transcript", exact: true })).toBeDisabled();
        expect(await page.locator('#drawer-body').evaluate(node =>
            [...node.childNodes].filter(child => child.nodeType === Node.TEXT_NODE)
                .map(child => child.textContent.trim()).filter(Boolean))).not.toContain('null');
        await expect(page.locator('.transcript-totals').getByText("GPA", { exact: true }).locator("..").locator("dd"))
            .toHaveText(gpaMode === 'no_eligible' ? 'Not applicable' : gpaMode ? 'Undetermined' : '4.000');
        if (gpaMode) {
            const context = page.getByRole('region', { name: 'GPA calculation context', exact: true });
            await expect(context).toContainText('all posted GPA-eligible attempts');
            if (gpaMode === 'mixed') {
                await expect(context).toContainText('4.000');
                await expect(context).toContainText('5.000');
                await expect(context).not.toContainText('4.500');
            }
            if (gpaMode === 'unknown') await expect(context).toContainText('no retained grading policy');
            if (gpaMode === 'no_eligible') await expect(context).toContainText('No posted GPA-eligible credits');
            if (gpaMode === 'mixed') {
                await context.scrollIntoViewIfNeeded();
                await page.screenshot({ path: '/tmp/etsis-transcript-gpa-desktop.png', fullPage: true });
            }
        }
        await expect(page.getByRole("region", { name: "Transcript academic standing", exact: true })).toContainText("Retained <b>Standing</b>");
        if (!dates) {
            await expect(page.getByRole('region', { name: 'Transcript academic standing', exact: true })).not.toContainText('2026-08-01');
            await expect(page.getByRole('region', { name: 'Transcript academic standing', exact: true })).toContainText('effective at the preparation cutoff');
        }
        await expect(page.locator("#drawer-body b")).toHaveCount(0);
        await expect(page.locator("#drawer-body script")).toHaveCount(0);
        expect(calls.some((call) => call.path.endsWith("/prepare/"))).toBe(false);
        await page.setViewportSize({ width: gpaMode ? 320 : 375, height: 812 });
        if (gpaMode) await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
        await accessible(page);
        if (gpaMode) expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        if (gpaMode === 'mixed') {
            const context = page.getByRole('region', { name: 'GPA calculation context', exact: true });
            await context.scrollIntoViewIfNeeded();
            await page.screenshot({ path: '/tmp/etsis-transcript-gpa-mobile.png', fullPage: true });
        }
        await page
            .getByLabel("I reviewed the academic record and institutional release requirements")
            .check();
        await expect(page.getByRole("button", { name: "Prepare transcript", exact: true })).toBeDisabled();
        await page.getByLabel("Check release authorization", { exact: true }).check();
        await page.getByRole("button", { name: "Prepare transcript", exact: true }).click();
        await expect(page.locator("#drawer-body")).toContainText("Prepared at");
        const downloaded = page.waitForEvent("download");
        await page.getByRole("button", { name: "Download protected PDF", exact: true }).click();
        expect((await downloaded).suggestedFilename()).toBe(`transcript-${document}.pdf`);
        expect(status).toBe("ready");
        expect(calls.some((call) => call.path.endsWith("/deliver/"))).toBe(false);
        await page.locator("#drawer-body summary").filter({ hasText: "Dates & history" }).first().click();
        await expect(page.locator("#drawer-body")).toContainText("2026-05-12");
        await expect(page.locator("#drawer-body")).toContainText("Closed at preparation");
        await expect(page.locator("#drawer-body")).toContainText("Retained cohort publication");
        if (academicCheck === "history_gaps")
            await expect(page.locator("#drawer-body")).toContainText(
                "Current-state observations are identified",
            );
        if (academicCheck === "unavailable") {
            await expect(page.locator("#drawer-body")).toContainText(
                "Current identity, program or academic history could not be verified",
            );
            await expect(page.getByRole("button", { name: "Record delivery", exact: true })).toHaveCount(0);
            await accessible(page);
            expect(
                calls.some(
                    (call) => call.path.endsWith("/delivery-review/") || call.path.endsWith("/deliver/"),
                ),
            ).toBe(false);
            expect(errors).toEqual([]);
            return;
        }
        if (academicCheck === "verified" && dates && !gpaMode) {
            const drawer = page.locator("#drawer-body");
            const reopen = async () => {
                await page.goto("/admin/workspace/transcripts/");
                await page.locator("#directory-results tbody button").first().click();
                await drawer.getByRole("button", { name: "Find saved transcript preparation", exact: true }).press("Enter");
                await expect(drawer.getByLabel("Preparation reference", { exact: true })).toBeFocused();
            };
            const documentPath = `**/sis/transcript-requests/${request}/documents/${document}/`;
            await reopen();
            await page.route(documentPath, route => route.fulfill({ json: { ...metadata, request_id: id(96), snapshot } }), { times: 1 });
            await drawer.getByLabel("Preparation reference", { exact: true }).fill(document);
            await drawer.getByRole("button", { name: "Check preparation reference", exact: true }).press("Enter");
            await expect(drawer.getByLabel("Preparation reference", { exact: true })).toHaveCount(0);
            await expect(drawer).not.toContainText("Alex Example");

            await reopen();
            await page.route(`**/sis/transcript-requests/${request}/fulfillment/`, route => route.fulfill({
                json: { request_id: request, status: "ready", version: 2, document: { ...metadata, id: id(97) } },
            }), { times: 1 });
            await drawer.getByLabel("Preparation reference", { exact: true }).fill(document);
            await drawer.getByRole("button", { name: "Check preparation reference", exact: true }).press("Enter");
            await expect(drawer).toContainText("Earlier document");
            await expect(drawer.getByRole("button", { name: "Record delivery", exact: true })).toHaveCount(0);
            await drawer.getByRole("button", { name: "Back to transcript request", exact: true }).press("Enter");
            await drawer.getByRole("button", { name: "Review transcript", exact: true }).press("Enter");
            await expect(drawer).toContainText("Current document");
        }
        await page.getByRole("button", { name: "Record delivery", exact: true }).click();
        await page.getByLabel("Actual delivery time").fill("2026-11-07T12:00");
        await page
            .getByLabel("Delivery evidence / institutional reference")
            .fill("Fictional pickup evidence <script>example</script>");
        await accessible(page);
        await expect(page.getByRole("button", { name: "Review delivery", exact: true })).toBeDisabled();
        await page.getByLabel("Verify delivery recipient", { exact: true }).check();
        await page.getByRole("button", { name: "Review delivery", exact: true }).click();
        expect(calls.some((call) => call.path.endsWith("/deliver/"))).toBe(false);
        await accessible(page);
        await page.getByRole("button", { name: "Confirm delivery", exact: true }).click();
        await expect(
            page.getByRole("region", { name: "Recorded delivery evidence", exact: true }),
        ).toContainText("Fictional pickup evidence");
        await expect(page.getByRole("button", { name: "Record delivery", exact: true })).toHaveCount(0);
        expect(calls.find((call) => call.path.endsWith("/prepare/"))).toMatchObject({
            data: {
                operation_id: document,
                release_reviewed: true,
                layout_code: 'classic-letter',
                release_confirmation: { revision: 3, checks: [id(11)] },
                revision: "f".repeat(64),
                review_token: "fictional-preparation-proof",
            },
            csrf: "fictional-test-token",
        });
        expect(calls.find((call) => call.path.endsWith("/deliver/"))).toMatchObject({
            data: { operation_id: operation, version: 1, review_token: "fictional-delivery-proof",
                release_confirmation: { revision: 3, checks: [id(12)] } },
            csrf: "fictional-test-token",
        });
        expect(errors).toEqual([]);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    });

test("the issued transcript HTML companion is accessible and reflows on narrow screens", async ({ page }) => {
    await page.goto("/fixture/transcript-document/");
    await expect(
        page.getByRole("heading", { name: "Official academic transcript", exact: true }),
    ).toBeVisible();
    await expect(page.getByRole("table")).toContainText("MATH.101");
    await expect(page.getByRole("region", { name: "Recorded academic standing", exact: true })).toContainText("Fictional <b>Good standing</b>");
    await expect(page.locator(".academic-standing b")).toHaveCount(0);
    await accessible(page);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(await page.evaluate(() => document.scripts.length)).toBe(0);
});

test("closed student records keep their primary pursuit and cohort visible", async ({ page }) => {
    const student = id(11),
        person = id(12),
        errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    await page.route("**/sis/**", async (route) => {
        const path = new URL(route.request().url()).pathname;
        let result = { items: [], next_after: null };
        const record = {
            id: student,
            person_id: person,
            given_name: "Alex",
            family_name: "Example",
            institutional_id: "F-CLOSED",
            active: false,
            primary_program: { code: "BA", title: "Fictional retained program" },
            primary_program_status: "closed",
            entry_term: { code: "24/FA" },
            catalog: { year_code: "2024-2025" },
        };
        if (path === "/sis/ui/metrics/") result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === "/sis/ui/data/students/") result = { items: [record], next_after: null };
        else if (path.endsWith("/record/")) result = record;
        await route.fulfill({ json: result, headers: { "Cache-Control": "private, no-store" } });
    });
    await page.goto("/admin/grade-amend-fixture/");
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator("#directory-search").fill("Alex");
    await page.locator("#directory-search").press("Enter");
    await page.getByRole("button", { name: "Alex Example", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Fictional retained program");
    await expect(page.getByText("Primary pursuit", { exact: true }).locator("..")).toContainText("Closed");
    await expect(page.getByText("This primary pursuit is closed. Its history and transcript remain available.")).toBeVisible();
    await expect(page.getByRole("button", { name: "Change program", exact: true })).toHaveCount(0);
    await expect(page.getByRole("button", { name: "Assign an additional program", exact: true })).toHaveCount(0);
    await expect(page.getByRole("heading", { name: "Register a student", exact: true })).toHaveCount(0);
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(errors).toEqual([]);
});
