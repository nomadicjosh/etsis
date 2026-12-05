const { recordAction } = require('./support/workspace-actions.cjs');
const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const { fixture } = require('./support/matriculation-fixture.cjs');
async function accessible(page) {
    const scan = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(scan.violations.map((item) => item.id)).toEqual([]);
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
    await expect(page.getByRole('button', { name: 'Confirm matriculation', exact: true })).toBeDisabled();
    await expect(page.locator('#drawer-body')).toContainText(reason);
    await accessible(page);
    const again = page.getByRole('button', { name: 'Revise matriculation', exact: true });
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
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    expect(posted.filter(call => call.path.endsWith('/matriculate/commit/'))).toHaveLength(1);
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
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
        if (phase === 'review') {
            page.once('dialog', dialog => dialog.accept());
            await page.getByRole('button', { name: 'Back to application', exact: true }).click();
        } else await page.locator('#drawer-body').evaluate(e => e.replaceChildren());
        const completed = page.waitForResponse(response => response.url().endsWith(`/matriculate/${phase}/`));
        release(); await completed;
        await expect(page.getByRole('button', { name: 'Confirm matriculation', exact: true })).toHaveCount(0);
        if (phase === 'review') await expect(page.getByRole('button', { name: 'Matriculate student', exact: true })).toBeVisible();
        else await expect(page.locator('#drawer-body')).toBeEmpty();
        expect(errors).toEqual([]);
    });
}
