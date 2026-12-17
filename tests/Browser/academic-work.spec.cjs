const { test, expect } = require("@playwright/test");
const { fixture, accessible, id } = require("./support/student-degree-fixture.cjs");

test("academic work is fetched on demand, pages retained facts, and is accessible without changing requirements", async ({
    page,
}) => {
    const f = await fixture(page, { readOnly: true, internalAward: true });
    expect(f.calls.some((c) => c.path.endsWith("academic-work/"))).toBe(false);
    await page.getByRole("button", { name: "Academic work", exact: true }).click();
    const studio = page.locator("dialog.degree-audit-studio");
    await expect(studio.getByRole("heading", { name: "Academic work", exact: true })).toBeVisible();
    await expect(studio).toContainText("not been allocated to this program");
    const retained = studio.getByRole("article").filter({ hasText: "MATH.101" });
    await expect(retained).toContainText('Transfer from another program at this institution.');
    await expect(retained).not.toContainText(id(77));
    await expect(retained).toContainText("Grade points per course: 4");
    await expect(retained).toContainText("quality points: 12");
    await expect(retained).toContainText("Recorded history verified");
    await expect(studio.getByRole("article").filter({ hasText: "OLD.101" })).toContainText(
        "retained grade definition is unavailable",
    );
    await expect(studio).toContainText("Earlier history is unknown");
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    await studio.getByRole("button", { name: "Next page", exact: true }).click();
    await expect(studio).toContainText("Late drop");
    await expect(studio).toContainText("Voided award");
    await expect(studio).toContainText("Fictional late drop <b>unsafe</b>");
    await expect(studio.locator("b")).toHaveCount(0);
    await expect(studio.getByRole("button", { name: "Next page", exact: true })).toBeDisabled();
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await studio.getByRole("button", { name: "Previous page", exact: true }).click();
    await expect(studio).toContainText("MATH.101");
    await studio.getByRole("button", { name: "Refresh academic work", exact: true }).click();
    await studio.getByRole("button", { name: "Back to degree requirements", exact: true }).click();
    await expect(studio).toContainText("No published requirements have been assigned");
    const calls = f.calls.filter((c) => c.path === `${f.base}academic-work/`);
    expect(calls.map((c) => c.body)).toEqual([{}, { after: id(41) }, {}, {}]);
    expect(calls.every((c) => c.csrf === "fictional-test-token")).toBe(true);
    expect(f.calls.some((c) => /\/(assign|commit|review)\/$/.test(c.path))).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("a denied academic-work page clears private records and requires renewed access", async ({
    page,
}) => {
    const settings = { rejectAcademicPage: true };
    const f = await fixture(page, settings);
    await page.getByRole("button", { name: "Academic work", exact: true }).click();
    const studio = page.locator("dialog.degree-audit-studio");
    await studio.getByRole("button", { name: "Next page", exact: true }).click();
    await expect(studio.getByRole("alert")).toBeVisible();
    await expect(studio).not.toContainText("MATH.101");
    await expect(studio).not.toContainText("Voided award");
    await expect(studio).toContainText("Private workflow details have been cleared");
    await expect(studio.getByRole("button", { name: "Try academic read again", exact: true })).toHaveCount(0);
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test("requirement matches explain candidates and unused work, retain mode while paging, and never allocate", async ({
    page,
}) => {
    const f = await fixture(page, {
        assigned: true,
        readOnly: true,
        changed: true,
        approvalConflicts: true,
        moreMatches: true,
        namedCardChecks: true,
    });
    await page.getByRole("button", { name: "Academic work", exact: true }).click();
    expect(f.calls.some((c) => c.path.endsWith("/matches/"))).toBe(false);
    await page.getByRole("button", { name: "Check requirement matches", exact: true }).click();
    const studio = page.locator("dialog.degree-audit-studio");
    await expect(
        studio.getByRole("heading", { name: "Requirement matches", exact: true, level: 1 }),
    ).toBeVisible();
    await expect(studio).toContainText("Candidate for allocation");
    await expect(studio).toContainText("No course is applied");
    await expect(studio).toContainText("B.S. Computing <b>fictional</b>");
    await expect(studio).toContainText("Algebra <b>fictional</b>");
    await expect(studio.locator("b")).toHaveCount(0);
    await expect(studio).toContainText("matriculation cohort changed");
    await expect(studio).toContainText("Some course approvals conflict");
    await expect(studio).toContainText("first 25 matches");
    await expect(studio).toContainText("Group minimum per-course grade points: 2.7");
    await studio.getByText('Named requirement checks', { exact: true }).press('Enter');
    await expect(studio.getByText('Credit origin: transfer', { exact: true })).toBeVisible();
    await expect(studio.getByText('Minimum grade points: 3', { exact: true })).toBeVisible();
    await expect(studio.getByText('The recorded grade is below this requirement card’s minimum.', { exact: true }))
        .toBeVisible();
    await expect(studio).toContainText(
        "does not decide whether the work counts toward overall credits or GPA",
    );
    await page.setViewportSize({ width: 375, height: 812 });
    await accessible(page);
    await studio.getByRole("button", { name: "Next page", exact: true }).click();
    await expect(studio).toContainText("A dropped course cannot satisfy");
    await expect(studio).toContainText("A voided award cannot satisfy");
    await expect(studio).toContainText("Approved alternative for");
    await accessible(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await studio.getByRole("button", { name: "Previous page", exact: true }).click();
    await studio.getByRole("button", { name: "Refresh requirement matches", exact: true }).click();
    await studio.getByRole("button", { name: "View academic work only", exact: true }).click();
    await expect(studio.getByRole("heading", { name: "Academic work", exact: true })).toBeVisible();
    await expect(studio).not.toContainText("Candidate for allocation");
    const calls = f.calls.filter((c) => c.path === `${f.base}academic-work/matches/`);
    expect(calls.map((c) => c.body)).toEqual([{}, { after: id(41) }, {}, {}]);
    expect(calls.every((c) => c.csrf === "fictional-test-token")).toBe(true);
    expect(f.calls.some((c) => /\/(assign|commit|review)\/$/.test(c.path))).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

test("a missing degree selection explains setup instead of inventing matches", async ({ page }) => {
    const f = await fixture(page, { readOnly: true });
    await page.getByRole("button", { name: "Academic work", exact: true }).click();
    await page.getByRole("button", { name: "Check requirement matches", exact: true }).click();
    const studio = page.locator("dialog.degree-audit-studio");
    await expect(studio).toContainText("Select published degree requirements for this pursuit");
    await expect(studio).not.toContainText("Candidate for allocation");
    await expect(studio).toContainText("MATH.101");
    await accessible(page);
    expect(f.errors).toEqual([]);
});

test("denied matching clears coursework and named privacy context", async ({ page }) => {
    const settings = { assigned: true, rejectAcademicMatches: true };
    const f = await fixture(page, settings);
    await page.getByRole("button", { name: "Academic work", exact: true }).click();
    await page.getByRole("button", { name: "Check requirement matches", exact: true }).click();
    const studio = page.locator("dialog.degree-audit-studio");
    await expect(studio.getByRole("heading", { name: "Requirement matches", exact: true })).toBeVisible();
    await expect(studio.getByRole("alert")).toBeVisible();
    await expect(studio).not.toContainText("MATH.101");
    await expect(studio).not.toContainText("Candidate for allocation");
    await accessible(page);
    await expect(studio).toContainText("Private workflow details have been cleared");
    await expect(studio).not.toContainText("Alex Example");
    await expect(studio.getByRole("button", { name: "Try academic read again", exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

for (const state of ["verified", "history_gaps", "limited"]) {
    test(`academic input verification is on demand and explains ${state} without calculating or changing records`, async ({
        page,
    }) => {
        const f = await fixture(page, {
            readOnly: true,
            inputHistoryGaps: state === "history_gaps",
            inputLimit: state === "limited",
        });
        await page.getByRole("button", { name: "Academic work", exact: true }).click();
        expect(f.calls.some((c) => c.path.endsWith("academic-work/verify/"))).toBe(false);
        await page.getByRole("button", { name: "Verify academic inputs", exact: true }).click();
        const studio = page.locator("dialog.degree-audit-studio");
        await expect(
            studio.getByRole("heading", { name: "Academic input verification", exact: true }),
        ).toBeVisible();
        await expect(studio).toContainText("does not calculate degree completion");
        await expect(studio).toContainText("certify a complete historical archive");
        if (state === "limited") {
            await expect(studio).toContainText("Verification reached its work limit");
            await expect(studio).toContainText("No complete input set was produced");
            await expect(studio).not.toContainText("0 current academic records");
        } else {
            await expect(studio).toContainText("2 current academic records checked");
            await expect(studio).toContainText(
                state === "history_gaps"
                    ? "Missing history has not been invented"
                    : "Available references checked",
            );
        }
        await page.setViewportSize({ width: 375, height: 812 });
        await accessible(page);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        await studio.getByRole("button", { name: "Refresh verification", exact: true }).click();
        await studio.getByRole("button", { name: "Back to academic work", exact: true }).click();
        await expect(studio).toContainText("MATH.101");
        const calls = f.calls.filter((c) => c.path === `${f.base}academic-work/verify/`);
        expect(calls).toHaveLength(2);
        expect(calls.every((c) => c.csrf === "fictional-test-token")).toBe(true);
        expect(calls.map((c) => c.body)).toEqual([{}, {}]);
        expect(f.calls.some((c) => /\/(assign|commit|review)\/$/.test(c.path))).toBe(false);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
        expect(f.errors).toEqual([]);
    });
}

test("inconsistent academic inputs clear earlier results and provide a verified recovery path", async ({
    page,
}) => {
    const settings = { rejectInputVerification: true };
    const f = await fixture(page, settings);
    await page.getByRole("button", { name: "Academic work", exact: true }).click();
    await page.getByRole("button", { name: "Verify academic inputs", exact: true }).click();
    const studio = page.locator("dialog.degree-audit-studio");
    await expect(studio.getByRole("heading", { name: "Academic input verification", exact: true })).toBeVisible();
    await expect(studio.getByRole("alert")).toContainText("academic read could not be verified");
    await expect(studio).not.toContainText("MATH.101");
    await accessible(page);
    settings.rejectInputVerification = false;
    await studio.getByRole("button", { name: "Try academic read again", exact: true }).click();
    await expect(studio).toContainText("Available references checked");
    await studio.getByRole("button", { name: "Back to academic work", exact: true }).click();
    await expect(studio).toContainText("MATH.101");
    expect(f.errors).toEqual([]);
});

test("a delayed academic-read failure cannot place an error over a later task", async ({ page }) => {
    const f = await fixture(page, { assigned: true });
    let release, started;
    const pending = new Promise(resolve => { release = resolve; });
    const requested = new Promise(resolve => { started = resolve; });
    await page.route(`**${f.base}academic-work/matches/`, async route => {
        started();
        await pending;
        await route.fulfill({ status: 403, json: { error: "Fictional delayed access failure." } });
    });
    await page.getByRole("button", { name: "Academic work", exact: true }).click();
    await page.getByRole("button", { name: "Check requirement matches", exact: true }).click();
    await requested;
    const response = page.waitForResponse(result => result.url().endsWith("/academic-work/matches/"));
    await page.getByRole("button", { name: "Close builder", exact: true }).click();
    release();
    await response;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(resolve)));
    await expect(page.locator("dialog.degree-audit-studio")).toHaveCount(0);
    await expect(page.getByRole("alert").filter({ hasText: "Fictional delayed access failure" })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});
