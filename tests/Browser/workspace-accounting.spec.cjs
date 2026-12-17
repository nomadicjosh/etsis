const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const id = (n) => String(n).padStart(26, "0");
const body = (page) => page.locator("#drawer-body");
async function fixture(page) {
    const state = { calls: [], errors: [], deny: false, stale: false, closed: false, saved: null,
        reviewCount: 0, confirmFailures: [], accepted: new Set() };
    const account = (n, code, title) => ({ id: id(n), code, title, currency: "USD" });
    const ar = account(1, "AR", "Fictional receivable"), revenue = account(2, "REV", "Fictional income <script>"),
        bank = account(3, "BANK", "Fictional bank"), liability = account(8, "UNEARN", "Fictional unearned fees"),
        expense = account(9, "COST", "Fictional processing expense");
    state.feeMap = { cash: bank, liability, expense, application: revenue, transcript: revenue, recognition: "acceptance" };
    state.definition = { currency: "USD", timezone: "America/Los_Angeles", receivable: ar, charge: revenue,
        payment: bank, refund: bank, charge_sources: {}, payment_methods: {} };
    const period = () => ({ id: id(5), position: 4, definition: { book_id: id(4), currency: "USD", label: "Fictional August",
        starts_on: "2026-08-01", ends_on: "2026-08-31", closed: state.closed, movement_count: 21, ar_net: "123456" } });
    page.on("pageerror", (error) => state.errors.push(error.message));
    await page.route("**/sis/**", async (route) => {
        const request = route.request(), path = new URL(request.url()).pathname;
        const value = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get("_workspace_json")) : {};
        state.calls.push({ path, value, csrf: request.headers()["x-csrf-token"] });
        let result = { items: [], next_after: null };
        if (path === "/sis/ui/metrics/") result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === "/sis/ui/data/ledger/") result = { items: [ar, revenue, bank, liability, expense], next_after: null };
        else if (path === "/sis/accounting/") result = { currency: "USD", book: { id: id(4), position: 2,
            definition: state.definition }, periods: [period()], next_after: null, default_date: "2026-08-10" };
        else if (path === "/sis/accounting/fees/review/") {
            state.saved = { ...value, action: "fee_mapping" };
            result = { action: "fee_mapping", definition: { ...state.definition,
                service_fees: { ...state.feeMap, recognition: value.recognition } }, review_token: "fictional-review" };
        } else if (path === "/sis/accounting/expense/review/") {
            state.saved = { ...value, action: "expense" };
            result = { action: "expense", definition: { ...value, minor: value.amount_minor,
                asset: bank, expense }, review_token: "fictional-review" };
        }
        else if (path === "/sis/accounting/mapping/review/") {
            state.saved = value;
            if (state.holdReview) await state.holdReview;
            result = { action: "mapping", definition: state.definition, review_token: "fictional-review" };
        } else if (path === "/sis/accounting/periods/review/") {
            state.saved = value;
            result = { action: "open", definition: { ...period().definition, ...value }, review_token: "fictional-review" };
        } else if (path.endsWith("/reconcile/")) {
            if (state.deny) return route.fulfill({ status: 403, json: { error: "Fictional access lost." } });
            result = { items: [{ journal_id: id(6), reference: "SA.FICTIONAL", posted_on: "2026-08-10", ar_effect_minor: 123456 }],
                checked: value.continuation ? 21 : 20, total: 21, ar_net_minor: "123456", currency: "USD",
                done: !!value.continuation, continuation: value.continuation ? "fictional-complete" : "fictional-next" };
        } else if (path === `/sis/accounting/periods/${id(5)}/review/`) {
            state.saved = value;
            result = { action: value.action, definition: { ...period().definition, closed: value.action === "close" },
                review_token: "fictional-review" };
        } else if (path === "/sis/accounting/confirm/") {
            if (state.holdConfirm) await state.holdConfirm;
            const failure = state.confirmFailures.shift();
            if (failure) {
                if (failure === 503) state.accepted.add(value.review_token);
                return route.fulfill({ status: failure, json: { error: "Fictional confirmation interruption." } });
            }
            if (state.stale) { state.stale = false; return route.fulfill({ status: 409,
                json: { error: "Fictional accounting source changed. Review again." } }); }
            if (state.saved.action === "fee_mapping") state.definition.service_fees = { ...state.feeMap,
                recognition: state.saved.recognition };
            else if (["close", "reopen"].includes(state.saved.action)) state.closed = state.saved.action === "close";
            state.accepted.add(value.review_token);
            result = { id: state.saved.action === "expense" ? id(6) : id(5), action: state.saved.action || "mapping", position: 5 };
        } else if (path === `/sis/accounts/${id(7)}/`) result = {
            id: id(7), currency: "USD", balance_minor: 123456, position: 1, institutional_id: "FICTIONAL.007", entries: [],
        };
        else if (path === `/sis/journals/${id(6)}/`) result = { id: id(6), reference: "SA.FICTIONAL", position: 1,
            posted_on: "2026-08-10", currency: "USD", reversed: false, lines: [
                { account_id: ar.id, account_code: ar.code, account_title: ar.title, amount_minor: 123456 },
                { account_id: revenue.id, account_code: revenue.code, account_title: revenue.title, amount_minor: -123456 }],
            accounting: { book_id: id(4), period_id: id(5), source: { account_id: id(7) } } };
        if (path === `/sis/journals/${id(6)}/` && state.saved?.action === "expense") result.accounting.source = null;
        if (path === `/sis/journals/${id(6)}/` && state.feeSource) result.accounting.source = {
            kind: "service_fee", fee_id: id(10) };
        if (path === `/sis/journals/${id(6)}/` && state.wrongJournal) result.id = id(11);
        if (path === `/sis/students/${id(12)}/directory-privacy/`) {
            state.privacyPerson = new URL(request.url()).searchParams.get("person_id");
            result = { student_id: id(12), person_id: id(15), name: "Fictional Student",
                institutional_id: "S-FICTIONAL", directory_sharing_restricted: false, status: "restricted",
                as_of: "2026-11-20", timezone: "UTC" };
        }
        if (path === `/sis/service-fees/${id(10)}/`) result = { required: true, fee_id: id(10), purpose: "transcript",
            labels: { title: "Fictional transcript", term: "" }, target: { student_id: id(12) },
            policy: { revision: 1, minor: 2500, currency: "USD", waivers: true }, net_minor: 2500,
            cleared: true, waived: false, applied_to: id(13), accounting: "retained", version: 3,
            payments: [{ payment_id: id(14), minor: 2500, currency: "USD", channel: "provider" }], refunds: [],
            person_id: id(15), bank_returns: [], ...state.feeOverride };
        if (path === `/sis/service-fees/${id(10)}/history/`) result = {
            fee_id: id(10), before: value.before, next_before: null,
            items: ["apply", "payment", "assess"].map((action, i) => ({
                ...(action === 'assess' ? { policy: { revision: 1, minor: 2500, currency: 'USD', waivers: true } } : {}),
                ...(action === 'payment' ? { currency: 'USD',
                    balance_after: { basis: 'quote', quote_minor: 2500, due_minor: 0, excess_minor: 0 } } : {}),
                action, version: 3 - i, minor: i === 1 ? 2500 : null, net_minor: i === 2 ? 0 : 2500, payment_version: null,
                recorded_at: "2026-08-10T10:00:00Z", reason: "Fictional fee history.",
            })),
        };
        if (result.review_token) {
            if (state.reviewFailure) {
                const status = state.reviewFailure; state.reviewFailure = null;
                return route.fulfill({ status, json: { error: "Fictional review interruption." } });
            }
            result.review_token = `fictional-review-${++state.reviewCount}`;
            result.reason = state.reviewReason || value.reason.trim();
        }
        await route.fulfill({ json: result, headers: { "Cache-Control": "private, no-store" } });
    });
    await page.goto("/admin/workspace/accounts/");
    await page.getByRole("button", { name: "Accounting controls", exact: false }).click();
    return state;
}

test("mapping reviews preserve drafts on stale confirmation and require a fresh review after editing", async ({ page }) => {
    const state = await fixture(page);
    await body(page).getByRole("button", { name: "Review mapping setup", exact: true }).click();
    await page.getByLabel("Reason for this accounting decision").fill("Fictional institutional approval.");
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await expect(body(page)).toContainText("Fictional income <script>");
    await expect(body(page).locator("script")).toHaveCount(0);
    state.stale = true;
    await body(page).getByRole("button", { name: "Confirm accounting change", exact: true }).click();
    await expect(page.getByLabel("Reason for this accounting decision")).toHaveValue("Fictional institutional approval.");
    await expect(body(page).getByRole("button", { name: "Confirm accounting change", exact: true })).toHaveCount(0);
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await page.getByLabel("Accounts-receivable code").fill("AR.REVISED");
    await expect(body(page).getByRole("button", { name: "Confirm accounting change", exact: true })).toHaveCount(0);
    expect(state.saved.charge_sources).toEqual([]);
    expect(state.saved.payment_methods).toEqual([]);
    expect(state.errors).toEqual([]);
});

test("paged verification links journals back to the reconciliation and supports reviewed closing", async ({ page }) => {
    const state = await fixture(page);
    await body(page).getByRole("button", { name: "Reconcile period", exact: true }).click();
    await expect(body(page)).toContainText("20 of 21 entries verified");
    await expect(body(page).getByRole("button", { name: "Review period closing", exact: true })).toHaveCount(0);
    await body(page).getByRole("button", { name: "View journal", exact: true }).click();
    await expect(body(page)).toContainText("Automatic student-account journal");
    await expect(body(page)).toContainText("Fictional income <script>");
    await expect(body(page).locator("script")).toHaveCount(0);
    await expect(body(page).getByRole("button", { name: "Reverse journal", exact: true })).toHaveCount(0);
    await body(page).getByRole("button", { name: "Open student account", exact: true }).click();
    await expect(body(page)).toContainText("FICTIONAL.007");
    await body(page).getByRole("button", { name: "Back to journal", exact: true }).click();
    await body(page).getByRole("button", { name: "Back to reconciliation", exact: true }).click();
    await body(page).getByRole("button", { name: "Verify next entries", exact: true }).click();
    await body(page).getByRole("button", { name: "Review period closing", exact: true }).click();
    await page.getByLabel("Reason for this accounting decision").fill("Close the reconciled fictional period.");
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await body(page).getByRole("button", { name: "Confirm accounting change", exact: true }).click();
    await expect(body(page)).toContainText("Closed");
    expect(state.saved.reconciliation).toBe("fictional-complete");
    expect(state.calls.filter((call) => call.path.includes("accounting/") && call.value.review_token)
        .every((call) => call.csrf === "fictional-test-token")).toBe(true);
    expect(state.errors).toEqual([]);
});

test("a late mapping review cannot approve a draft edited while the request was pending", async ({ page }) => {
    const state = await fixture(page);
    await body(page).getByRole("button", { name: "Review mapping setup", exact: true }).click();
    await page.getByLabel("Reason for this accounting decision").fill("Fictional first draft.");
    let release;
    state.holdReview = new Promise((resolve) => { release = resolve; });
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await expect.poll(() => !!state.saved).toBe(true);
    await page.getByLabel("Reason for this accounting decision").fill("Fictional revised draft.");
    release();
    state.holdReview = null;
    await expect(body(page).getByRole("button", { name: "Review accounting change", exact: true })).toBeEnabled();
    await expect(body(page).getByRole("button", { name: "Confirm accounting change", exact: true })).toHaveCount(0);
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await expect(body(page).getByRole("button", { name: "Confirm accounting change", exact: true })).toBeVisible();
    expect(state.saved.reason).toBe("Fictional revised draft.");
    expect(state.errors).toEqual([]);
});

test("the closed-period Bootstrap menu remains in the narrow viewport and opens a reasoned reopening", async ({ page }) => {
    const state = await fixture(page);
    state.closed = true;
    await page.setViewportSize({ width: 320, height: 800 });
    await body(page).getByRole("button", { name: "Refresh accounting controls", exact: true }).click();
    await body(page).getByRole("button", { name: "Fictional August", exact: true }).click();
    const action = page.getByRole("button", { name: "Review period reopening", exact: true });
    await expect(action).toBeVisible();
    const rect = await action.boundingBox();
    expect(rect.x).toBeGreaterThanOrEqual(0);
    expect(rect.x + rect.width).toBeLessThanOrEqual(321);
    await action.click();
    await page.getByLabel("Reason for this accounting decision").fill("Reopen for a fictional attributed correction.");
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await body(page).getByRole("button", { name: "Confirm accounting change", exact: true }).click();
    await expect(body(page)).toContainText("Open");
    expect(state.saved.action).toBe("reopen");
    expect(state.errors).toEqual([]);
});

test("accounting screens reflow at 320px and clear private results on access loss", async ({ page }) => {
    const state = await fixture(page);
    await page.setViewportSize({ width: 320, height: 800 });
    const scan = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"]).analyze();
    expect(scan.violations.map((item) => item.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await body(page).getByRole("button", { name: "Reconcile period", exact: true }).click();
    state.deny = true;
    await body(page).getByRole("button", { name: "Verify next entries", exact: true }).click();
    await expect(body(page)).toContainText("Accounting access is no longer available");
    await expect(body(page)).not.toContainText("SA.FICTIONAL");
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});

test("service fee setup reviews recognition and preserves its draft after a stale source", async ({ page }) => {
    const state = await fixture(page);
    await body(page).getByRole("button", { name: "Review service-fee accounting", exact: true }).click();
    for (const [label, value] of [["Staff receipt and refund asset", 3], ["Unearned fees liability", 8],
        ["Processing expense account", 9], ["Application fee income", 2], ["Transcript fee income", 2]]) {
        await page.getByLabel(label, { exact: false }).selectOption(id(value));
    }
    await expect(page.getByLabel("Recognize fee income", { exact: false })).toHaveValue("acceptance");
    await page.getByLabel("Reason for this accounting decision").fill("Approve fictional fee recognition.");
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await expect(body(page)).toContainText("Fictional unearned fees");
    state.stale = true;
    await body(page).getByRole("button", { name: "Confirm accounting change", exact: true }).click();
    await expect(page.getByLabel("Reason for this accounting decision")).toHaveValue("Approve fictional fee recognition.");
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await body(page).getByRole("button", { name: "Confirm accounting change", exact: true }).click();
    await expect(body(page).getByRole("button", { name: "Record processing expense", exact: true })).toBeVisible();
    expect(state.saved.recognition).toBe("acceptance");
    expect(state.errors).toEqual([]);
});

test("actual processing expense shows both accounts and amount before posting with CSRF", async ({ page }) => {
    const state = await fixture(page);
    state.definition.service_fees = state.feeMap;
    await body(page).getByRole("button", { name: "Refresh accounting controls", exact: true }).click();
    await body(page).getByRole("button", { name: "Record processing expense", exact: true }).click();
    await page.getByLabel("Actual expense amount", { exact: false }).fill("1.50");
    await page.getByLabel("Unique accounting reference", { exact: false }).fill("COST.FICTIONAL");
    await page.getByLabel("Reason for this accounting decision").fill("Fictional actual statement transaction txn_123.");
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await expect(body(page)).toContainText("Fictional processing expense");
    await expect(body(page)).toContainText("1.50");
    expect(state.saved.amount_minor).toBe(150);
    expect(state.saved.asset).toBe(id(3));
    const call = state.calls.find(c => c.path === "/sis/accounting/expense/review/");
    expect(call.csrf).toBe("fictional-test-token");
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include("#record-drawer").withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"]).analyze();
    expect(scan.violations).toEqual([]);
    expect(await body(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    await page.screenshot({ path: test.info().outputPath("processing-expense-narrow.png") });
    await body(page).getByRole("button", { name: "Confirm accounting change", exact: true }).click();
    await expect(body(page)).toContainText("Journal lines");
    expect(state.errors).toEqual([]);
});

test("a service fee journal opens its original fee and returns to the journal and reconciliation", async ({ page }) => {
    const state = await fixture(page); state.feeSource = true;
    await body(page).getByRole("button", { name: "Reconcile period", exact: true }).click();
    await body(page).getByRole("button", { name: "View journal", exact: true }).click();
    await body(page).getByRole("button", { name: "Open service fee", exact: true }).click();
    await expect(body(page)).toContainText("Fictional fee history.");
    await expect(body(page)).toContainText("FERPA directory restriction recorded");
    expect(state.privacyPerson).toBe(id(15));
    await expect(body(page)).toContainText("Automatic journals use the accounting setup retained by this quote.");
    await body(page).getByRole("button", { name: "Back to journal", exact: true }).click();
    await expect(body(page)).toContainText("Journal lines");
    await expect(body(page)).not.toContainText("FERPA directory restriction recorded");
    await body(page).getByRole("button", { name: "Back to reconciliation", exact: true }).click();
    await expect(body(page)).toContainText("SA.FICTIONAL");
    expect(state.errors).toEqual([]);
});

for (const [field, override] of Object.entries({
    journal: null, fee: { fee_id: id(11) }, person: { person_id: null },
    currency: { policy: { revision: 1, minor: 2500, currency: "EUR", waivers: true } },
})) test(`a different or invalid ${field} clears the journal handoff before showing private details`, async ({ page }) => {
    const state = await fixture(page);
    state.feeSource = true;
    state.wrongJournal = !override;
    state.feeOverride = override;
    await body(page).getByRole("button", { name: "Reconcile period", exact: true }).click();
    await body(page).getByRole("button", { name: "View journal", exact: true }).click();
    if (override) await body(page).getByRole("button", { name: "Open service fee", exact: true }).click();
    await expect(body(page)).toContainText("Private workflow details have been cleared");
    await expect(body(page)).not.toContainText("Fictional transcript");
    expect(state.calls.filter(call => call.path.startsWith("/sis/service-fees/")).map(call => call.path))
        .toEqual(override ? [`/sis/service-fees/${id(10)}/`] : []);
    expect(state.privacyPerson).toBeUndefined();
    expect(state.errors).toEqual([]);
});

async function expenseReview(page, state) {
    state.definition.service_fees = state.feeMap;
    await body(page).getByRole("button", { name: "Refresh accounting controls", exact: true }).click();
    await body(page).getByRole("button", { name: "Record processing expense", exact: true }).click();
    await page.getByLabel("Actual expense amount", { exact: false }).fill("1.50");
    await page.getByLabel("Unique accounting reference", { exact: false }).fill("COST.FICTIONAL");
    await page.getByLabel("Reason for this accounting decision").fill("  Fictional actual statement charge.  ");
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await expect(body(page).getByRole("button", { name: "Confirm accounting change", exact: true })).toBeVisible();
}

test("an unknown expense reply freezes the reviewed draft and explicitly retries its original proof", async ({ page }) => {
    const state = await fixture(page);
    state.reviewReason = "Fictional normalized reviewed reason <script>";
    await expenseReview(page, state);
    await expect(body(page).locator("dd").last()).toHaveText(state.reviewReason);
    await expect(body(page).locator("script")).toHaveCount(0);
    state.confirmFailures.push(503);
    const confirm = body(page).getByRole("button", { name: "Confirm accounting change", exact: true });
    await confirm.focus(); await page.keyboard.press("Enter");
    const notice = body(page).getByRole("status").filter({ hasText: "The confirmation result is unknown" });
    await expect(notice).toBeFocused();
    await expect(page.getByLabel("Actual expense amount", { exact: false })).toBeDisabled();
    await expect(body(page).getByRole("button", { name: "Review accounting change", exact: true })).toBeDisabled();
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: "html { font-size: 200%; }" });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const scan = await new AxeBuilder({ page }).include("#record-drawer")
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"]).analyze();
    expect(scan.violations).toEqual([]);
    const retry = body(page).getByRole("button", { name: "Retry the same accounting confirmation", exact: true });
    await retry.focus(); await page.keyboard.press("Enter");
    await expect(body(page)).toContainText("Journal lines");
    const proofs = state.calls.filter(c => c.path === "/sis/accounting/confirm/");
    expect(proofs).toHaveLength(2);
    expect(proofs[0].value).toEqual(proofs[1].value);
    expect(proofs.every(c => c.csrf === "fictional-test-token")).toBe(true);
    expect(state.reviewCount).toBe(1); expect(state.accepted.size).toBe(1);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});

for (const status of [409, 422]) test(`expense ${status} requires a fresh review while retaining the complete editable draft`, async ({ page }) => {
    const state = await fixture(page); await expenseReview(page, state);
    state.confirmFailures.push(status);
    await body(page).getByRole("button", { name: "Confirm accounting change", exact: true }).click();
    await expect(body(page).getByRole("status").filter({ hasText: "This review can no longer be confirmed" })).toBeFocused();
    await expect(page.getByLabel("Actual expense amount", { exact: false })).toHaveValue("1.50");
    await expect(page.getByLabel("Reason for this accounting decision")).toBeEnabled();
    await expect(body(page).getByRole("button", { name: "Confirm accounting change", exact: true })).toHaveCount(0);
    await expect(body(page).getByRole("button", { name: "Retry the same accounting confirmation", exact: true })).toHaveCount(0);
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await body(page).getByRole("button", { name: "Confirm accounting change", exact: true }).click();
    await expect(body(page)).toContainText("Journal lines");
    const proofs = state.calls.filter(c => c.path === "/sis/accounting/confirm/");
    expect(proofs[0].value.review_token).not.toBe(proofs[1].value.review_token);
    expect(state.errors).toEqual([]);
});

for (const status of [403, 404]) test(`expense ${status} removes private review and draft with local denial focus`, async ({ page }) => {
    const state = await fixture(page); await expenseReview(page, state);
    state.confirmFailures.push(status);
    await body(page).getByRole("button", { name: "Confirm accounting change", exact: true }).click();
    await expect(body(page).getByRole("status").filter({ hasText: "Accounting access is no longer available" })).toBeFocused();
    await expect(body(page)).toContainText("Accounting access is no longer available");
    await expect(body(page).locator("input, textarea, select, button, dd")).toHaveCount(0);
    await expect(body(page)).not.toContainText("Fictional actual statement charge");
    expect(state.errors).toEqual([]);
});

test("a failed replacement accounting review removes its earlier confirmation", async ({ page }) => {
    const state = await fixture(page); await expenseReview(page, state);
    state.reviewFailure = 503;
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await expect(body(page).getByRole("status").filter({ hasText: "The accounting review could not be loaded" })).toBeFocused();
    await expect(body(page).getByRole("button", { name: "Confirm accounting change", exact: true })).toHaveCount(0);
    await expect(page.getByLabel("Actual expense amount", { exact: false })).toHaveValue("1.50");
    expect(state.errors).toEqual([]);
});

for (const status of [200, 403, 503]) test(`a detached expense ${status} reply cannot replace the next accounting screen`, async ({ page }) => {
    const state = await fixture(page); await expenseReview(page, state);
    let release; state.holdConfirm = new Promise(resolve => { release = resolve; });
    if (status !== 200) state.confirmFailures.push(status);
    await body(page).getByRole("button", { name: "Confirm accounting change", exact: true }).click();
    await expect.poll(() => state.calls.some(c => c.path === "/sis/accounting/confirm/")).toBe(true);
    await body(page).getByRole("button", { name: "Back to accounting controls", exact: true }).click();
    await expect(body(page).getByRole("button", { name: "Refresh accounting controls", exact: true })).toBeVisible();
    release(); state.holdConfirm = null;
    await expect.poll(() => state.accepted.size || state.confirmFailures.length === 0).toBeTruthy();
    await expect(body(page).getByRole("button", { name: "Refresh accounting controls", exact: true })).toBeVisible();
    await expect(body(page)).not.toContainText("Journal lines");
    await expect(body(page)).not.toContainText("Accounting access is no longer available");
    expect(state.errors).toEqual([]);
});

for (const status of [403, 404]) test(`a ${status} accounting review removes its private draft with local focus`, async ({ page }) => {
    const state = await fixture(page);
    await body(page).getByRole("button", { name: "Review mapping setup", exact: true }).click();
    await page.getByLabel("Reason for this accounting decision").fill("Fictional private mapping reason.");
    state.reviewFailure = status;
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await expect(body(page).getByRole("status").filter({ hasText: "Accounting access is no longer available" })).toBeFocused();
    await expect(body(page).locator("input, textarea, select, button")).toHaveCount(0);
    await expect(body(page)).not.toContainText("Fictional private mapping reason");
    expect(state.errors).toEqual([]);
});

test("a denied late mapping review cannot erase a revised draft", async ({ page }) => {
    const state = await fixture(page);
    await body(page).getByRole("button", { name: "Review mapping setup", exact: true }).click();
    await page.getByLabel("Reason for this accounting decision").fill("Fictional original mapping.");
    let release; state.holdReview = new Promise(resolve => { release = resolve; });
    state.reviewFailure = 403;
    await body(page).getByRole("button", { name: "Review accounting change", exact: true }).click();
    await expect.poll(() => !!state.saved).toBe(true);
    await page.getByLabel("Reason for this accounting decision").fill("Fictional revised mapping.");
    release(); state.holdReview = null;
    await expect(body(page).getByRole("button", { name: "Review accounting change", exact: true })).toBeEnabled();
    await expect(page.getByLabel("Reason for this accounting decision")).toHaveValue("Fictional revised mapping.");
    await expect(body(page)).not.toContainText("Accounting access is no longer available");
    expect(state.errors).toEqual([]);
});

test("an expired accounting session follows the central sign-in boundary", async ({ page }) => {
    const state = await fixture(page); await expenseReview(page, state);
    state.confirmFailures.push(401);
    await page.route("**/login/**", route => route.fulfill({ contentType: "text/html", body: "<main>Fictional sign-in</main>" }));
    await body(page).getByRole("button", { name: "Confirm accounting change", exact: true }).click();
    await expect(page).toHaveURL(/\/login\//);
    await expect(page.getByRole("main")).toHaveText("Fictional sign-in");
    expect(state.errors).toEqual([]);
});
