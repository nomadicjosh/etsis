const {historyCheckResult}=require('./history-check-contract.cjs');
'use strict';
const id = (n) => `01K${String(n).padStart(23, "0")}`;
const section = id(1),
    student = id(2),
    person = id(3),
    program = id(4),
    term = id(5),
    entry = id(6),
    operation = id(7);
const defaults = () => ({
    enabled: false,
    maximum_active: 50,
    ordering: "accepted_fifo",
    allocation: "oldest_may_register",
});
async function staffFixture(page, options = {}) {
    const calls = [],
        errors = [], waitlistPages = [], receipts = [], reads = [];
    let policy = defaults(),
        version = 0, reviews = 0, policyReviews = 0;
    page.on("pageerror", (e) => errors.push(e.stack || e.message));
    await page.route("**/sis/**", async (route) => {
        const path = new URL(route.request().url()).pathname;
        reads.push({ path, query: new URL(route.request().url()).search });
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get("_workspace_json")) : null;
        if (data) calls.push({ path, data, csrf: route.request().headers()["x-csrf-token"] });
        let result = {};
        if (path === `/sis/students/${student}/directory-privacy/`) {
            result = { student_id: student, name: 'Selected fictional student', institutional_id: 'STUDENT-1',
                status: 'restricted', directory_sharing_restricted: true, as_of: '2026-08-10', timezone: 'UTC' };
        } else if (path.includes('/history-checks/waitlist/')) {
            if (path.endsWith('/run/')) {
                if (options.delay) await options.delay();
                const status = options.outcome || 'verified';
                const receipt = { reference: operation, status, events_checked: 2,
                    checked_at: '2026-08-10T17:00:00Z' };
                receipts.push(receipt);
                result = { result: { status, events_checked: 2, position: 2,
                    records_checked: status === 'verified' ? 1 : null,
                    issues: status === 'unverified' ? ['waitlist_entry'] : [] }, receipt, event_limit: 200 };
            } else result = { items: receipts, next_after: null };
        }
        else if (path === "/sis/ui/metrics/")
            result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith("/sis/ui/data/"))
            result = {
                items: path.includes("/sections/")
                    ? [
                          {
                              id: section,
                              code: "HIST 101.A",
                              course_id: id(8),
                              term_id: term,
                              course_title: "Fictional history",
                              term_code: "26/FA",
                              capacity: 1,
                              active: 1,
                          },
                      ]
                    : [],
                next_after: null,
            };
        else if (path.endsWith("/waitlist/policy/")) result = { policy, version, waiting_count: 2 };
        else if (path.endsWith("/waitlist/policy/review/"))
            result = { ...data, reason: data.reason.trim(), waiting_count: 2, operation_id: id(1000 + ++policyReviews), review_token: `fictional-policy-proof-${policyReviews}` };
        else if (path.endsWith("/waitlist/policy/confirm/")) {
            policy = data.policy;
            version++;
            result = { status: "recorded", operation_id: data.operation_id, action: "policy", entry_id: null, accepted_position: data.version + 1 };
        } else if (path.endsWith("/waitlist/")) {
            waitlistPages.push(new URL(route.request().url()).searchParams.get('after'));
            result = {
                after: Number(waitlistPages.at(-1)), active_before_page: waitlistPages.at(-1) ? 1 : 0,
                section_id: section, section_code: "HIST 101.A",
                policy,
                waiting_count: 2,
                seats_remaining: 0,
                items: [
                    {
                        entry_id: new URL(route.request().url()).search ? id(600) : entry,
                        student_id: student,
                        current_name: "Alex <script>Example</script>",
                        current_institutional_id: "S-FICTIONAL",
                        accepted_position: new URL(route.request().url()).search ? 3 : 2,
                        rank: new URL(route.request().url()).search ? 2 : 1,
                    },
                ],
                next_after: new URL(route.request().url()).search ? null : 2,
            };
        } else if (path.endsWith("/waitlist/review/")) {
            ++reviews;
            if (options.reviewGate) await options.reviewGate;
            if (options.reviewStatus) return route.fulfill({ status: options.reviewStatus, json: { error: 'Fictional review failure.' } });
            result = { operation_id: id(700 + reviews), action: data.action, entry_id: data.entry_id,
                revision: "a".repeat(64), review_token: `fictional-removal-proof-${reviews}`, reason: data.reason?.trim() };
        } else if (path.endsWith("/waitlist/confirm/")) {
            if (options.confirmGate) await options.confirmGate;
            if (options.confirmStatus) return route.fulfill({ status: options.confirmStatus, json: { error: 'Fictional confirmation failure.' } });
            result = { status: "recorded", operation_id: data.operation_id, entry_id: data.entry_id, action: data.action, accepted_position: 10 };
        }
        if (path.endsWith('/bypass/history/')) {
            const query = new URL(route.request().url()).searchParams;
            result = { section_id: section, before: Number(query.get('before')) || null,
                section_code: 'HIST 101.A', through: Number(query.get('through') || 100),
                next_before: query.has('before') ? null : 90,
                items: [{ operation_id: id(900), entry_id: entry, student_id: student, actor_id: id(30), enrollment_id: id(99),
                    current_name: 'Fictional Private Student', current_institutional_id: 'S-FICTIONAL', reason: 'Fictional restricted priority evidence.',
                    effective_at: '2026-12-06T12:00:00+00:00', earlier_requests: 1, accepted_position: query.has('before') ? 80 : 90 }] };
        }
        if (options.result) result = options.result(result, path, data);
        await route.fulfill({ json: historyCheckResult(path,result), headers: { "Cache-Control": "private, no-store" } });
    });
    await page.goto(options.path || "/admin/");
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    await page.getByRole("link", { name: "Sections", exact: true }).click();
    await page.getByRole("button", { name: "HIST 101.A", exact: true }).click();
    return { calls, errors, waitlistPages, reads, section, student, entry };
}
module.exports = { staffFixture, defaults, id, section, student, entry };
