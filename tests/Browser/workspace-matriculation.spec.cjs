const { recordAction } = require('./support/workspace-actions.cjs');
const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const id = (number) => String(number).padStart(26, "0");
async function accessible(page) {
    const scan = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(scan.violations.map((item) => item.id)).toEqual([]);
}

async function fixture(page) {
    const app = id(1),
        person = id(2),
        student = id(3),
        assignment = id(4),
        program = id(5),
        term = id(6);
    let status = "accepted";
    const control = { reviews: 0, reviewHold: null, commitHold: null, reviewError: null, commitError: null };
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
        if (data) posted.push({ path, data });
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
        else if (path === `/sis/applications/${app}/review/`)
            result = {
                application: {
                    id: { value: app },
                    status,
                    version: status === "accepted" ? 1 : 2,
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
        else if (path.endsWith("/matriculate/review/")) {
            if (control.reviewHold) await control.reviewHold;
            if (control.reviewError) return route.fulfill({ status: control.reviewError, json: { error: "Fictional review unavailable." } });
            result = {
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
            result = { student_id: student };
        } else if (path.endsWith("/matriculate/history/"))
            result = {
                history_recorded: true,
                earlier_history_unknown: false,
                acceptance_history_unknown: false,
                source: {
                    ...source,
                    cohort: { ...source.cohort, catalog_id: id(7) },
                },
                matriculation: {
                    application_id: app,
                    student_id: student,
                    assignment_id: assignment,
                    program_id: program,
                    entry_term_id: term,
                    effective_at: "2026-08-10T10:00:00-07:00",
                },
            };
        else throw new Error(`Unexpected request: ${path}`);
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
    await page
        .getByRole("button", { name: "Matriculate student", exact: true })
        .click();
    return { posted, errors, control };
}

test("matriculation reviews the derived cohort, preserves revisions and shows curated history", async ({ page }) => {
    const { posted, errors } = await fixture(page);
    await page
        .getByLabel("Reason for matriculation")
        .fill("Fictional completed admissions review");
    await accessible(page);
    await page
        .getByRole("button", { name: "Review matriculation", exact: true })
        .click();
    await expect(
        page.getByRole("heading", { name: "Fictional Prospect", exact: true }),
    ).toBeFocused();
    await expect(page.locator("#drawer-body")).toContainText("2026-2027");
    await expect(page.locator("#drawer-body")).toContainText(
        "will be created on confirmation",
    );
    expect(
        posted.filter((call) => call.path.endsWith("/commit/")),
    ).toHaveLength(0);
    await page
        .getByRole("button", { name: "Revise matriculation", exact: true })
        .click();
    await expect(page.getByLabel("Reason for matriculation")).toHaveValue(
        "Fictional completed admissions review",
    );
    await page
        .getByRole("button", { name: "Review matriculation", exact: true })
        .click();
    await page.setViewportSize({ width: 390, height: 844 });
    await accessible(page);
    expect(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= window.innerWidth,
        ),
    ).toBe(true);
    await page
        .getByRole("button", { name: "Confirm matriculation", exact: true })
        .click();
    await recordAction(page, 'Matriculation history');
    await expect(page.locator("#drawer-body")).toContainText(
        "Original cohort: 2026-2027",
    );
    await expect(page.locator("#drawer-body")).toContainText(
        "Acceptance is retained in Application history",
    );
    await expect(page.locator("#drawer-body")).not.toContainText(
        "Fictional completed admissions review",
    );
    expect(posted.find((call) => call.path.endsWith("/commit/")).data).toEqual({
        review_token: "fictional-protected-review-token-2",
    });
    await accessible(page);
    expect(
        await page.evaluate(() => localStorage.length + sessionStorage.length),
    ).toBe(0);
    expect(errors).toEqual([]);
});

test('a changed matriculation preserves the reviewed reason and requires a fresh proof at narrow enlarged layout', async ({ page }) => {
    const { posted, errors, control } = await fixture(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.evaluate(() => document.documentElement.style.fontSize = '200%');
    const reason = 'Fictional reviewed reason <script>literal text</script>';
    await page.getByLabel('Reason for matriculation').fill(reason);
    await page.getByRole('button', { name: 'Review matriculation', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText(reason);
    await expect(page.locator('#drawer-body script')).toHaveCount(0);
    control.commitError = 409;
    await page.getByRole('button', { name: 'Confirm matriculation', exact: true }).click();
    const status = page.locator('#drawer-body [role=alert]');
    await expect(status).toHaveText('The matriculation context changed. Review the application and student setup again.');
    await expect(status).toBeFocused();
    await expect(page.getByRole('button', { name: 'Confirm matriculation', exact: true })).toHaveCount(0);
    await expect(page.locator('#drawer-body')).toContainText(reason);
    await accessible(page);
    const again = page.getByRole('button', { name: 'Review matriculation again', exact: true });
    await again.focus(); await page.keyboard.press('Enter');
    await expect(page.getByLabel('Reason for matriculation')).toHaveValue(reason);
    await page.getByRole('button', { name: 'Review matriculation', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm matriculation', exact: true }).click();
    const attempts = posted.filter(call => call.path.endsWith('/matriculate/commit/'));
    expect(attempts.map(call => call.data.review_token)).toEqual([
        'fictional-protected-review-token-1', 'fictional-protected-review-token-2',
    ]);
    expect(errors).toEqual([]);
});

test('an uncertain matriculation confirmation keeps the exact original proof for an explicit retry', async ({ page }) => {
    const { posted, errors, control } = await fixture(page);
    await page.getByLabel('Reason for matriculation').fill('Fictional uncertain confirmation.');
    await page.getByRole('button', { name: 'Review matriculation', exact: true }).click();
    control.commitError = 503;
    await page.getByRole('button', { name: 'Confirm matriculation', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm matriculation', exact: true })).toBeEnabled();
    expect(posted.filter(call => call.path.endsWith('/matriculate/commit/'))).toHaveLength(1);
    await page.getByRole('button', { name: 'Confirm matriculation', exact: true }).click();
    const attempts = posted.filter(call => call.path.endsWith('/matriculate/commit/'));
    expect(attempts).toHaveLength(2);
    expect(attempts[1]).toEqual(attempts[0]);
    expect(control.reviews).toBe(1);
    expect(errors).toEqual([]);
});

for (const phase of ['review', 'commit']) {
    test(`matriculation ${phase} access loss clears private values and focuses the local status`, async ({ page }) => {
        const { errors, control } = await fixture(page);
        await page.getByLabel('Reason for matriculation').fill('Fictional private reason.');
        if (phase === 'review') control.reviewError = 403;
        await page.getByRole('button', { name: 'Review matriculation', exact: true }).click();
        if (phase === 'commit') {
            control.commitError = 403;
            await page.getByRole('button', { name: 'Confirm matriculation', exact: true }).click();
        }
        const status = page.locator('#drawer-body [role=alert]');
        await expect(status).toHaveText('Matriculation information is unavailable with your current access.');
        await expect(status).toBeFocused();
        await expect(page.locator('#drawer-body')).not.toContainText('Fictional private reason.');
        await expect(page.locator('#drawer-body')).not.toContainText('S-FICTIONAL');
        await expect(page.getByRole('button', { name: 'Confirm matriculation', exact: true })).toHaveCount(0);
        expect(errors).toEqual([]);
    });

    test(`a detached matriculation ${phase} response cannot reopen the confirmation or application`, async ({ page }) => {
        const { errors, control } = await fixture(page);
        await page.getByLabel('Reason for matriculation').fill('Fictional pending operation.');
        let release;
        const held = new Promise(resolve => release = resolve);
        if (phase === 'review') control.reviewHold = held;
        if (phase === 'commit') {
            await page.getByRole('button', { name: 'Review matriculation', exact: true }).click();
            control.commitHold = held;
        }
        const pending = page.waitForRequest(request => request.url().endsWith(`/matriculate/${phase}/`));
        await page.getByRole('button', { name: phase === 'review' ? 'Review matriculation' : 'Confirm matriculation', exact: true }).click();
        await pending;
        await page.getByRole('button', { name: 'Back to application', exact: true }).click();
        const completed = page.waitForResponse(response => response.url().endsWith(`/matriculate/${phase}/`));
        release(); await completed;
        await expect(page.getByRole('button', { name: 'Confirm matriculation', exact: true })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Matriculate student', exact: true })).toBeVisible();
        expect(errors).toEqual([]);
    });
}
