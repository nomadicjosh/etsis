const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { fixture, open, review } = require('./support/grade-certification-fixture.cjs');
async function setup(page, options = {}) {
    const state = await fixture(page, options); await open(page);
    await expect(page.getByRole('heading', { name: 'HIST 101.A · 26/FA', exact: true })).toBeVisible();
    return state;
}
test("class readiness, reviewed certification, history and changed-source notice remain accessible", async ({
    page,
}) => {
    const { calls, errors } = await setup(page);
    await page.setViewportSize({ width: 320, height: 900 });
    await expect(
        page.getByText("Every covered student has a retained final grade.", { exact: true }),
    ).toBeVisible();
    await review(page);
    await expect(
        page.getByRole("button", { name: "Confirm certification", exact: true }),
    ).toBeFocused();
    await page.getByRole("button", { name: "Revise certification", exact: true }).click();
    await expect(page.getByLabel("Certification reason", { exact: true })).toHaveValue(
        "Fictional final review.",
    );
    await page.getByRole("button", { name: "Review certification", exact: true }).click();
    const scan = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(scan.violations.map((v) => ({ id: v.id, nodes: v.nodes.map((n) => n.target) }))).toEqual(
        [],
    );
    await page.getByRole("button", { name: "Confirm certification", exact: true }).click();
    await expect(
        page.getByText("Class grade certification recorded.", { exact: true }),
    ).toBeVisible();
    await page.getByRole("button", { name: "Refresh readiness", exact: true }).click();
    await expect(page.getByText(/previous certification remains retained/)).toBeVisible();
    await page.getByRole("button", { name: "Certification history", exact: true }).click();
    await page.getByRole("button", { name: "Open retained roster", exact: true }).click();
    await expect(page.getByText("Alex Example", { exact: true })).toBeVisible();
    expect(calls.filter((c) => c.path.endsWith("/confirm/"))).toHaveLength(1);
    expect(
        calls
            .filter((c) => c.path.includes("/grade-certification/"))
            .every((c) => c.csrf === "fictional-test-token"),
    ).toBe(true);
    expect(errors).toEqual([]);
});
test("stale certification keeps the reason and requires a fresh review", async ({ page }) => {
    const { calls, errors } = await setup(page, { stale: true });
    await review(page);
    await page.getByRole("button", { name: "Confirm certification", exact: true }).click();
    await expect(
        page.getByRole("button", { name: "Confirm certification", exact: true }),
    ).toBeDisabled();
    await page
        .getByRole("button", { name: "Revise certification", exact: true })
        .click();
    await expect(page.getByLabel("Certification reason", { exact: true })).toHaveValue(
        "Fictional final review.",
    );
    await page.getByRole("checkbox").check();
    await page.getByRole("button", { name: "Review certification", exact: true }).click();
    await page.getByRole("button", { name: "Confirm certification", exact: true }).click();
    await expect(
        page.getByText("Class grade certification recorded.", { exact: true }),
    ).toBeVisible();
    expect(calls.filter((c) => c.path.endsWith("/review/"))).toHaveLength(2);
    expect(errors).toEqual([]);
});
test("pending grade corrections block the class-certification action", async ({ page }) => {
    const { calls, errors } = await setup(page, { ready: false });
    await expect(
        page.getByRole("button", { name: "Review certification", exact: true }),
    ).toBeDisabled();
    await expect(page.getByText("Grade correction pending", { exact: true })).toBeVisible();
    expect(calls.filter((c) => c.path.includes("/grade-certification/review/"))).toHaveLength(0);
    expect(errors).toEqual([]);
});
