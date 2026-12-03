const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const id = n => String(n).padStart(26, "0");
const body = page => page.locator("#drawer-body");
async function fixture(page) {
    const state = { calls: [], errors: [], deny: false, stale: false, hold: null, unknown: false };
    page.on("pageerror", error => state.errors.push(error.message));
    const amount = minor => ({ minor: String(minor), decimal: state.unknown ? null
        : `${BigInt(minor) / 100n}.${String(BigInt(minor) % 100n).padStart(2, "0")}` });
    const account = n => ({ id: id(n), code: `GL.${n}`, title: "Fictional account <script>", currency: state.currency,
        debits: amount(4000000000), credits: amount(0), net: amount(4000000000) });
    await page.route("**/sis/**", async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const value = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get("_workspace_json")) : {};
        state.calls.push({ path, value, csrf: req.headers()["x-csrf-token"] });
        let result = { items: [], next_after: null };
        if (path === "/sis/ui/metrics/") result = { cards: [], intake: [], pipeline: [], queue: [] };
        if (path.startsWith("/sis/accounting/report/")) {
            state.currency = value.currency || state.currency || "USD";
            if (state.hold) await state.hold;
            if (state.deny || state.stale) return route.fulfill({ status: state.deny ? 403 : 409,
                json: { error: state.deny ? "Fictional access lost." : "Fictional report changed." } });
            result = { currency: state.currency, starts_on: "2026-08-01", ends_on: "2026-08-31", report_token: "fictional-snapshot",
                debits: amount(4000000000), credits: amount(4000000000), next_offset: value.offset ? null : 20,
                total_items: path.endsWith("summary/") ? 22 : 21 };
            if (path.endsWith("summary/")) result.items = Array.from({ length: value.offset ? 2 : 20 },
                (_, n) => account(n + (value.offset || 0) + 1));
            else {
                result.account = account(1);
                result.items = Array.from({ length: value.offset ? 1 : 20 }, (_, n) => ({
                    journal_id: id(90), reference: "GL.FICTIONAL", posted_on: "2026-08-10",
                    recorded_at: "2026-08-11T17:00:00+00:00", movement: n === 1 ? "reversal" : "posting",
                    line_number: n + 1, debits: amount(n === 1 ? 0 : 10), credits: amount(n === 1 ? 10 : 0),
                }));
            }
        }
        if (path === `/sis/journals/${id(90)}/`) result = { id: id(90), reference: "GL.FICTIONAL", position: 2,
            posted_on: "2026-08-10", currency: "USD", reversed: true, accounting: null,
            lines: [{ account_id: id(1), account_code: "GL.1", account_title: "Fictional account <script>", amount_minor: 10 },
                { account_id: id(2), account_code: "GL.2", account_title: "Fictional counterpart", amount_minor: -10 }] };
        await route.fulfill({ json: result, headers: { "Cache-Control": "private, no-store" } });
    });
    await page.goto("/admin/workspace/accounts/");
    await page.getByRole("button", { name: "General Ledger report", exact: false }).click();
    await page.getByLabel("First posting date", { exact: true }).fill("2026-08-01");
    await page.getByLabel("Last posting date", { exact: true }).fill("2026-08-31");
    return state;
}
const run = page => body(page).getByRole("button", { name: "Run ledger report", exact: true }).click();

test("summary pages, transaction details and journal return preserve the verified report context", async ({ page }) => {
    const state = await fixture(page);
    await run(page);
    await expect(body(page)).toContainText("22 accounts with activity");
    await expect(body(page)).toContainText("USD 40000000.00");
    await expect(body(page).locator("script")).toHaveCount(0);
    await body(page).getByRole("button", { name: "Next report page", exact: true }).click();
    await expect(body(page)).toContainText("GL.21");
    await body(page).getByRole("button", { name: "Previous report page", exact: true }).click();
    await body(page).getByRole("button", { name: "View account activity", exact: true }).first().click();
    await expect(body(page)).toContainText("21 transaction lines");
    await expect(body(page)).toContainText("Reversal");
    await expect(body(page)).toContainText("2026-08-01 through 2026-08-31");
    await body(page).getByRole("button", { name: "View journal", exact: true }).first().click();
    await expect(body(page)).toContainText("Journal lines");
    await body(page).getByRole("button", { name: "Back to ledger detail", exact: true }).click();
    await body(page).getByRole("button", { name: "Next report page", exact: true }).click();
    await expect(body(page).getByRole("button", { name: "View journal", exact: true })).toHaveCount(1);
    await body(page).getByRole("button", { name: "Back to ledger summary", exact: true }).click();
    await expect(page.getByLabel("First posting date", { exact: true })).toHaveValue("2026-08-01");
    expect(state.calls.filter(call => call.path.includes("/report/")).every(call => call.csrf === "fictional-test-token")).toBe(true);
    expect(state.calls.filter(call => call.path.endsWith("/detail/")).every(call => call.value.report_token === "fictional-snapshot")).toBe(true);
    expect(state.errors).toEqual([]);
});

test("edited filters discard a late response and never offer an old summary for new dates", async ({ page }) => {
    const state = await fixture(page);
    let release;
    state.hold = new Promise(resolve => { release = resolve; });
    await run(page);
    await expect.poll(() => state.calls.filter(call => call.path.endsWith("/summary/")).length).toBe(1);
    await page.getByLabel("Last posting date", { exact: true }).fill("2026-09-30");
    release();
    state.hold = null;
    await expect(body(page).getByRole("button", { name: "Run ledger report", exact: true })).toBeEnabled();
    await expect(body(page).getByRole("button", { name: "View account activity", exact: true })).toHaveCount(0);
    await run(page);
    await expect(body(page)).toContainText("22 accounts with activity");
    expect(state.calls.filter(call => call.path.endsWith("/summary/")).at(-1).value.ends_on).toBe("2026-09-30");
    expect(state.errors).toEqual([]);
});

for (const kind of ["deny", "stale"]) test(`${kind} responses remove previously displayed financial totals`, async ({ page }) => {
    const state = await fixture(page);
    await run(page);
    await expect(body(page)).toContainText("22 accounts with activity");
    state[kind] = true;
    await body(page).getByRole("button", { name: "Refresh ledger report", exact: true }).click();
    await expect(body(page)).not.toContainText("USD 40000000.00");
    await expect(body(page).getByRole("button", { name: "View account activity", exact: true })).toHaveCount(0);
    await expect(body(page).getByRole("status")).toContainText(kind === "deny" ? "current permissions" : "unavailable");
    expect(state.errors).toEqual([]);
});

test("unknown precision uses exact minor units without guessing decimal places", async ({ page }) => {
    const state = await fixture(page);
    state.unknown = true;
    await page.getByLabel("Report currency", { exact: true }).fill("ZZZ");
    await run(page);
    await expect(body(page)).toContainText("ZZZ 4000000000 minor units; decimal precision is unknown");
    await expect(body(page)).not.toContainText("40000000.00");
    expect(state.errors).toEqual([]);
});

test("a journal return rechecks the report and removes details after access is lost", async ({ page }) => {
    const state = await fixture(page);
    await run(page);
    await body(page).getByRole("button", { name: "View account activity", exact: true }).first().click();
    await body(page).getByRole("button", { name: "View journal", exact: true }).first().click();
    state.deny = true;
    await body(page).getByRole("button", { name: "Back to ledger detail", exact: true }).click();
    await expect(body(page).getByRole("status")).toContainText("current permissions");
    await expect(body(page)).not.toContainText("GL.FICTIONAL");
    await expect(body(page).getByRole("button", { name: "View journal", exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test("a late detail response cannot replace a new report screen", async ({ page }) => {
    const state = await fixture(page);
    await run(page);
    let release;
    state.hold = new Promise(resolve => { release = resolve; });
    await body(page).getByRole("button", { name: "View account activity", exact: true }).first().click();
    await expect.poll(() => state.calls.some(call => call.path.endsWith("/detail/"))).toBe(true);
    await body(page).getByRole("button", { name: "Change report dates or currency", exact: true }).click();
    release();
    state.hold = null;
    await expect(page.getByLabel("Report currency", { exact: true })).toBeVisible();
    await expect(body(page)).not.toContainText("GL.FICTIONAL");
    await expect(body(page).getByRole("button", { name: "View journal", exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test("summary and details remain accessible at a narrow width with keyboard navigation", async ({ page }) => {
    const state = await fixture(page);
    await page.setViewportSize({ width: 640, height: 1000 });
    await page.evaluate(() => { document.documentElement.style.zoom = "2"; });
    await run(page);
    await expect(body(page).getByRole("heading", { name: "Account activity summary", exact: true })).toBeFocused();
    await page.keyboard.press("Tab");
    await expect(body(page).getByRole("region", { name: "Account activity summary", exact: true })).toBeFocused();
    for (const detail of [false, true]) {
        if (detail) await body(page).getByRole("button", { name: "View account activity", exact: true }).first().click();
        const result = await new AxeBuilder({ page }).include("#record-drawer").withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"]).analyze();
        expect(result.violations).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1)).toBe(true);
    }
    expect(state.errors).toEqual([]);
});
