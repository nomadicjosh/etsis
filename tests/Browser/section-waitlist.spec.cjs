const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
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
async function accessible(page) {
    const result = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(
        result.violations.map((v) => ({ id: v.id, targets: v.nodes.map((n) => n.target) })),
    ).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(
        true,
    );
}
const { staffFixture } = require('./support/staff-waitlist-fixture.cjs');
test("each section has an explicit disabled default and a reviewed policy with a preserved edit draft", async ({
    page,
}) => {
    const { calls, errors } = await staffFixture(page);
    await page.getByRole("button", { name: "Waitlist policy", exact: true }).click();
    await expect(
        page.getByLabel("Allow waitlisting for this section", { exact: true }),
    ).not.toBeChecked();
    await page.getByLabel("Allow waitlisting for this section", { exact: true }).check();
    await page.getByLabel("Maximum active requests").fill("25");
    await page.getByLabel("Reason for this section policy").fill("Fictional department approval.");
    await page.getByRole("button", { name: "Review waitlist policy", exact: true }).click();
    await expect(
        page.getByText(/Existing requests retain their priority/, { exact: false }).first(),
    ).toBeVisible();
    expect(calls.filter((c) => c.path.endsWith("/confirm/"))).toHaveLength(0);
    await page.getByRole("button", { name: "Revise policy", exact: true }).click();
    await expect(page.getByLabel("Maximum active requests")).toHaveValue("25");
    await page.getByRole("button", { name: "Review waitlist policy", exact: true }).click();
    await page.getByRole("button", { name: "Confirm waitlist policy", exact: true }).click();
    await expect(
        page.getByText("Section waitlist policy recorded.", { exact: true }),
    ).toBeVisible();
    expect(calls.at(-1).data.policy).toEqual({ ...defaults(), enabled: true, maximum_active: 25 });
    expect(calls.every((c) => c.csrf === "fictional-test-token")).toBe(true);
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(errors).toEqual([]);
});
test("staff queue removal reviews the selected accepted request and keeps current labels escaped", async ({
    page,
}) => {
    const { calls, errors } = await staffFixture(page);
    await page.getByRole("button", { name: "Section waitlist", exact: true }).click();
    await expect(
        page.getByRole("region", { name: "Accepted waitlist order", exact: true }),
    ).toContainText("Alex <script>Example</script>");
    expect(await page.locator("#drawer-body script").count()).toBe(0);
    await page.getByRole("button", { name: "Review removal", exact: true }).click();
    await page.getByLabel("Reason for removing this request").fill("Fictional registrar review.");
    await page.getByRole("button", { name: "Review waitlist removal", exact: true }).click();
    expect(calls.at(-1).data.entry_id).toBe(entry);
    expect(calls.filter((c) => c.path.endsWith("/confirm/"))).toHaveLength(0);
    await page.getByRole("button", { name: "Confirm waitlist change", exact: true }).click();
    await expect(page.getByText("Waitlist change recorded.", { exact: true })).toBeVisible();
    expect(calls.at(-1).data.reason).toBe("Fictional registrar review.");
    expect(errors).toEqual([]);
});
async function ownerFixture(page, variable = false, options = {}) {
    const calls = [],
        errors = [];
    let active = false,
        seats = 0,
        sectionAccess = 'open',
        completed = false, reviews = 0, confirms = 0, historyReads = 0, contextReads = 0, detailReads = 0, chosenCredits = null;
    const saved = new Map();
    page.on("pageerror", (e) => errors.push(e.message));
    const course = {
        id: section,
        course_code: "HIST 101",
        title: "Fictional history",
        section_code: "HIST 101.A",
        term_code: "26/FA",
        term_id: term,
        capacity: 1,
        enrolled: options.fullReview ? 0 : 1,
        web_registration: 1,
        credits_milli: 3000,
        fee_minor: 10000,
        currency: "USD",
    };
    await page.route("**/portal/api/**", async (route) => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get("_workspace_json")) : null;
        if (data) calls.push({ path, data, csrf: route.request().headers()["x-csrf-token"] });
        let result = {};
        if (["/portal/api/me/", "/portal/api/registration-context/"].includes(path))
            result = {
                person: {
                    id: person,
                    given_name: "Alex",
                    family_name: "Example",
                    institutional_id: "S-FICTIONAL",
                },
                students: [
                    {
                        id: student,
                        primary_program_id: program,
                        entry_term_id: term,
                        active: 1,
                        enrollments: [],
                    },
                ],
                contact: { version: 0 },
                applications: [],
                restrictions: [],
                accounts: [],
                news: [],
                transcript_requests: [],
            };
        else if (path === "/portal/api/programs/")
            result = {
                items: [{ id: program, code: "BA.HIST", title: "History" }],
                next_after: null,
            };
        else if (path.endsWith('/degree-programs/')) result = { student_id: path.split('/')[4], after: null, items: [{ id: id(11), program_code: 'BA.HIST',
            program_title: 'History', term_code: '26/FA', status: 'active' }], next_after: null };
        else if (path === "/portal/api/courses/") result = { items: [course], next_after: null };
        else if (path === "/portal/api/payments/status/") result = { enabled: false };
        else if (path.endsWith("/waitlists/" + student + "/")) {
            historyReads++;
            if (options.historyFailures && historyReads <= options.historyFailures)
                return route.fulfill({ status: 503, json: { error: 'Fictional private list trace.' } });
            const after = new URL(route.request().url()).searchParams.get('after');
            if (options.historyPage) return route.fulfill({ json: { student_id: student, after, ...options.historyPage(after) } });
            result = {
                student_id:student, after,
                items: active
                    ? [
                          {
                              entry_id: entry,
                              section_id: section,
                              course_code: "HIST 101",
                              section_code: "HIST 101.A",
                              status: "active",
                              requested_at: "2026-08-10T10:00:00-07:00",
                              rank: 1,
                              ...(options.offer ? { offer: options.offer } : {}),
                          },
                      ]
                    : [],
                next_after: null,
            };
        } else if (path.includes(`/waitlists/${student}/requests/`)) {
            detailReads++;
            if (options.detailStatus) return route.fulfill({ status: options.detailStatus, json: { error: 'Fictional private detail trace.' } });
            if (options.detailGate) await options.detailGate;
            const selected = path.split('/').filter(Boolean).at(-1);
            result = {student_id:student,entry_id:selected,section_id:section,course_code:'HIST 101',
                section_code:'HIST 101.A',status:'registered',rank:null,credits_milli:0,
                requested_at:'2026-08-10T10:00:00-07:00',status_at:'2026-08-12T13:30:00-07:00',...options.detail};
            if (result.status === 'registered') result.enrollment_id = id(610);
        } else if (path.includes("/waitlists/") && path.endsWith("/review/")) {
            ++reviews;
            if (options.reviewGate) await options.reviewGate;
            if (options.reviewStatus) return route.fulfill({ status: options.reviewStatus, json: { error: 'Fictional owner review failure.' } });
            result = { operation_id: id(700 + reviews), entry_id: data.entry_id || entry, action: data.action,
                revision: "a".repeat(64), review_token: `fictional-owner-proof-${reviews}`, credits_milli: data.credits_milli };
        } else if (path.includes("/waitlists/") && path.endsWith("/confirm/")) {
            confirms++;
            if (options.confirmStatus) return route.fulfill({ status: options.confirmStatus, json: { error: 'Fictional owner confirmation failure.' } });
            result = saved.get(data.operation_id);
            if (!result) {
                active = data.action === 'requested'; chosenCredits = data.credits_milli;
                result = { status: 'recorded', operation_id: data.operation_id, entry_id: data.entry_id, action: data.action, accepted_position: reviews };
                saved.set(data.operation_id, structuredClone(result));
            }
            if (options.confirmGate) await options.confirmGate;
            if (confirms === (options.loseAt || (options.lose ? 1 : -1))) return route.abort('failed');
            if (options.badReceipt) result = { ...result, [options.badReceipt]: options.badReceipt === 'action' ? 'removed' : id(99) };
        } else if (path.includes("/waitlists/")) {
            contextReads++;
            if (options.contextStatus || options.contextFailures && contextReads <= options.contextFailures)
                return route.fulfill({ status: options.contextStatus || 409, json: { error: 'Fictional private context trace.' } });
            result = {
                student_id: options.contextStudent || student,
                section_id: section,
                section_code: "HIST 101.A",
                course_code: "HIST 101",
                ...(variable ? { student_selectable_credits: true, credits_milli: active ? chosenCredits : 3000, credit_policy: { minimum_milli: 1000, maximum_milli: 6000, increment_milli: 500 } } : {}),
                policy: { ...defaults(), enabled: true, maximum_active: options.maximumActive ?? 50, ...options.policy },
                waiting_count: active ? 1 : options.waitingCount ?? 0,
                ...(active && options.offer ? { offer: options.offer } : {}),
                ...(options.seatsHeld ? { seats_held: options.seatsHeld } : {}),
                ...(options.requestHistoryLimit ? { request_history_limit_reached: true } : {}),
                entry_id: active ? options.contextEntry || entry : null,
                rank: active ? 1 : null,
                next_in_line: options.nextInLine ?? (active ? !options.offer : (options.waitingCount ?? 0) === 0),
                seats_remaining: seats,
                section_access: sectionAccess,
                student_access: options.studentAccess || 'open',
                ...(options.lottery ? { lottery: options.lottery } : {}),
                ...(active && options.priorityGroup ? { priority_group: options.priorityGroup } : {}),
            };
        } else if (path === "/portal/api/registration/review/")
            result = {
                operation_id: id(9),
                review_token: "fictional-registration-proof",
                revision: "b".repeat(64),
                section: {
                    id: section,
                    code: "HIST 101.A",
                    course_code: "HIST 101",
                    course_title: "Fictional history",
                    credits_milli: 3000,
                    fee_minor: 10000,
                    currency: "USD",
                    seats_remaining: options.fullReview ? 0 : 1,
                    active: true,
                    ...(options.fullReview ? { student_selectable_credits: true,
                        credit_policy: { minimum_milli: 1000, maximum_milli: 6000, increment_milli: 500 } } : {}),
                },
                can_commit: true,
                students: [
                    {
                        id: student,
                        assignment_id: id(11),
                        given_name: "Alex",
                        family_name: "Example",
                        active: true,
                        enrollment_id: null,
                        enrollment_status: null,
                        waitlist: { entry_id: options.registrationEntry || (active ? entry : null),
                            enabled: Boolean(options.fullReview) },
                        ...(options.fullReview ? { credits_milli: data.credits_milli ?? 3000 } : {}),
                        issues: [],
                        prerequisites: { status: "met", course_statuses: [], missing_count: 0 },
                        readiness: [
                            {
                                code: "waitlist",
                                label: "Waitlist priority",
                                status: "met",
                                message: "Your request is the oldest accepted request.",
                                next_step: null,
                            },
                        ],
                        charges: { total_minor: 10000, currency: "USD", items: [], problems: [] },
                        schedule: { status: "clear", blocked: false, conflicts: [] },
                    },
                ],
            };
        else if (path === "/portal/api/register/") {
            completed = true;
            active = false;
            result = { batch_id: data.operation_id, section_id: section, created: 1, existing: 0,
                registrations: [{ student_id: student, enrollment_id: id(610), created: true, status: 'N' }] };
        }
        await route.fulfill({ json: result, headers: { "Cache-Control": "private, no-store" } });
    });
    return {
        calls,
        errors,
        seat: (count = 1) => {
            seats = count;
        },
        sectionAccess: value => { sectionAccess = value; },
        completed: () => completed,
        counts: () => ({ reviews, confirms, historyReads, contextReads, detailReads }),
    };
}
test("student joins and withdraws with review, then registers the oldest request through eligibility and fees", async ({
    page,
}) => {
    const f = await ownerFixture(page);
    await page.goto("/portal/student/registration/");
    await page.getByRole("button", { name: "Waitlist options", exact: true }).click();
    await page.getByRole("button", { name: "View waitlist options", exact: true }).click();
    await page.getByRole("button", { name: "Join section waitlist", exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toBeEnabled();
    expect(f.calls.at(-1).data.entry_id).toBeNull();
    expect(f.calls.filter((c) => c.path === "/portal/api/register/")).toHaveLength(0);
    await page.getByRole("button", { name: "Confirm waitlist change", exact: true }).click();
    await page.getByRole("button", { name: "View current waitlist", exact: true }).click();
    await expect(page.getByText(/Current place 1 of 1/)).toBeVisible();
    await expect(page.getByText('All seats are currently taken.', { exact: false })).toBeVisible();
    await page.getByRole("button", { name: "Close details", exact: true }).click();
    await page.getByRole("button", { name: "Your waitlist requests", exact: true }).click();
    await expect(page.locator("#campus-dialog-body")).toContainText("Waiting · current place 1");
    await page
        .locator("#campus-dialog-body")
        .getByRole("button", { name: "Waitlist options", exact: true })
        .click();
    await page.getByRole("button", { name: "Withdraw waitlist request", exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toBeEnabled();
    expect(f.calls.at(-1).data.entry_id).toBe(entry);
    await page.getByRole("button", { name: "Confirm waitlist change", exact: true }).click();
    await page.getByRole("button", { name: "View current waitlist", exact: true }).click();
    await page.getByRole("button", { name: "Join section waitlist", exact: true }).click();
    await page.getByRole("button", { name: "Confirm waitlist change", exact: true }).click();
    f.seat();
    await page.getByRole("button", { name: "View current waitlist", exact: true }).click();
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    await page.getByRole("button", { name: "Review registration and fees", exact: true }).click();
    await page
        .locator("#campus-dialog-body summary")
        .filter({ hasText: "Registration checks" })
        .click();
    await expect(page.locator("#campus-dialog-body")).toContainText("Waitlist priority: Passed");
    await expect(page.locator("#campus-dialog-body")).toContainText("$100.00");
    await page.getByRole("button", { name: "Confirm registration", exact: true }).click();
    await expect.poll(f.completed).toBe(true);
    expect(f.calls.at(-1).data.review_token).toBe("fictional-registration-proof");
    expect(f.calls.every((c) => c.csrf === "fictional-test-token")).toBe(true);
    expect(f.errors).toEqual([]);
});

test('a closed self-service channel keeps an accepted request withdrawable and refresh restores registration', async ({ page }) => {
    const f = await ownerFixture(page);
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    f.seat();
    f.sectionAccess('window_closed');
    await page.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Self-service registration is closed for this term.');
    await expect(page.getByRole('button', { name: 'Review registration and fees', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Withdraw waitlist request', exact: true })).toBeEnabled();
    f.sectionAccess('open');
    await page.getByRole('button', { name: 'Refresh waitlist', exact: true }).press('Enter');
    await expect(page.getByRole('button', { name: 'Review registration and fees', exact: true })).toBeEnabled();
    expect(f.counts().confirms).toBe(1);
});

async function allocationFixture(page, failure = 'stale') {
    const base = await staffFixture(page);
    const waiting = [student, id(22)];
    const requests = [];
    let reviews = 0, commits = 0, registered = false;
    let finishReview = null;
    const receipt = () => ({batch_id: id(50 + reviews), section_id: section, created: 2, existing: 0,
        registrations: waiting.map((value, index) => ({student_id: value, enrollment_id: id(70 + index), created: true, status: 'A'}))});
    await page.route('**/sis/**', async route => {
        const url = new URL(route.request().url());
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        if (data) requests.push({path: url.pathname, data, csrf: route.request().headers()['x-csrf-token']});
        let result;
        if (url.pathname.endsWith('/waitlist/')) result = {section_id: section, section_code: 'HIST 101.A', policy: defaults(),
            after: 0, active_before_page: 0, waiting_count: registered ? 0 : 2, seats_remaining: registered ? 0 : 2,
            items: registered ? [] : waiting.map((value, index) => ({entry_id: id(80 + index), student_id: value,
                current_name: index ? 'Jordan <img> Fictional' : 'Alex Fictional', current_institutional_id: `S-FICTIONAL-${index}`,
                accepted_position: index + 2, rank: index + 1})), next_after: null};
        else if (url.pathname.endsWith('/registration-batches/review/')) {
            reviews++;
            if (failure === 'delayed') await new Promise(resolve => { finishReview = resolve; });
            result = {operation_id: id(50 + reviews), revision: String(reviews).repeat(64), review_token: `fictional-group-${reviews}`,
                section: {id: section, code: 'HIST 101.A', course_code: 'HIST 101', course_title: 'Fictional history',
                    active: true, credits_milli: 3000, seats_remaining: 2, fee_minor: 1000, currency: 'USD', prerequisite_courses: []},
                students: data.student_ids.map((value, index) => ({id: value, given_name: index ? 'Jordan <img>' : 'Alex',
                    family_name: 'Fictional', institutional_id: `S-FICTIONAL-${index}`, active: true,
                    enrollment_id: null, enrollment_status: null, issues: [],
                    readiness: [{code: 'waitlist', label: 'Waitlist priority', status: 'met',
                        message: index ? 'Every earlier waiting request is selected in this group and will register first.' : 'Your request is the oldest accepted request.'}],
                    waitlist: {queue_version: 3, rank: index + 1, can_register: true, selected_predecessors: index > 0},
                    schedule: {status: 'clear', blocked: false, conflict_count: 0, unpublished_count: 0, conflicts: []},
                    charges: {total_minor: 1000, currency: 'USD', items: [], problems: []},
                    prerequisites: {status: 'not_required', missing_count: 0, course_statuses: []}, corequisites: {status: 'not_required'}}))};
        } else if (url.pathname.endsWith('/registration-batches/commit/')) {
            commits++;
            if (failure === 'denied') return route.fulfill({status: 403, json: {error: 'Access denied.'}});
            if (failure === 'stale' && commits === 1) return route.fulfill({status: 409, json: {error: 'The waitlist changed. Refresh the review.'}});
            registered = true;
            result = receipt();
        } else return route.fallback();
        return route.fulfill({json: result, headers: {'Cache-Control': 'private, no-store'}});
    });
    await page.getByRole('button', {name: 'Section waitlist', exact: true}).click();
    return {...base, waiting, requests, release: () => finishReview?.(), pending: () => !!finishReview};
}

async function chooseOldestGroup(page) {
    await page.getByLabel('Number of oldest requests', {exact: true}).fill('2');
    await page.getByRole('button', {name: 'Review oldest requests together', exact: true}).click();
    await expect(page.getByRole('region', {name: 'Selected students', exact: true})).toContainText('2 selected students');
    await expect(page.getByRole('combobox', {name: /^Course section/})).toHaveValue(section);
}

test('staff review consecutive oldest requests with stale drafts and returns through the shared group workflow', async ({page}) => {
    const f = await allocationFixture(page);
    await page.getByLabel('Number of oldest requests', {exact: true}).fill('3');
    await page.getByRole('button', {name: 'Review oldest requests together', exact: true}).click();
    await expect(page.getByLabel('Number of oldest requests', {exact: true})).toBeVisible();
    await chooseOldestGroup(page);
    await page.getByRole('button', {name: 'Review selected group', exact: true}).click();
    await expect(page.locator('#drawer-body')).toContainText('Waiting students are processed in accepted queue order.');
    await expect(page.locator('#drawer-body img')).toHaveCount(0);
    await page.getByRole('button', {name: 'Change selection', exact: true}).click();
    await expect(page.getByRole('region', {name: 'Selected students', exact: true})).toContainText('2 selected students');
    await page.getByRole('button', {name: 'Review selected group', exact: true}).click();
    await page.getByRole('button', {name: 'Confirm group registration', exact: true}).click();
    await expect(page.getByRole('alert').filter({ hasText: 'This batch review is no longer current.' })).toBeFocused();
    await expect(page.locator('#drawer-body .registration-reference')).toHaveCount(0);
    await expect(page.getByRole('button', {name: 'Retry original batch', exact: true})).toHaveCount(0);
    await expect(page.getByRole('region', {name: 'Reviewed registration group', exact: true})).toContainText('Jordan <img> Fictional');
    await page.getByRole('button', {name: 'Refresh review', exact: true}).click();
    await page.setViewportSize({width: 320, height: 812});
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    await accessible(page);
    await page.getByRole('button', {name: 'Confirm group registration', exact: true}).click();
    await expect(page.locator('#drawer-body')).toContainText('2 registrations created.');
    await page.getByRole('button', {name: 'Back to waitlist', exact: true}).click();
    await expect(page.locator('#drawer-body')).toContainText('No active waitlist requests.');
    const reviews = f.requests.filter(item => item.path.endsWith('/registration-batches/review/'));
    expect(reviews.every(item => JSON.stringify(item.data.student_ids) === JSON.stringify(f.waiting))).toBe(true);
    expect(f.requests.every(item => item.csrf === 'fictional-test-token')).toBe(true);
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('lost group authority clears private review details and further confirmation controls', async ({page}) => {
    const f = await allocationFixture(page, 'denied');
    await chooseOldestGroup(page);
    await page.getByRole('button', {name: 'Review selected group', exact: true}).click();
    await page.getByRole('button', {name: 'Confirm group registration', exact: true}).click();
    await expect(page.locator('#drawer-body')).toContainText('Private batch details were cleared because current access could not be verified.');
    await expect(page.locator('#drawer-body')).not.toContainText('Alex Fictional');
    await expect(page.getByRole('region', {name: 'Reviewed registration group', exact: true})).toHaveCount(0);
    await expect(page.getByRole('button', {name: 'Confirm group registration', exact: true})).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('a delayed group review cannot replace the queue after returning to the record', async ({page}) => {
    const f = await allocationFixture(page, 'delayed');
    await chooseOldestGroup(page);
    await page.getByRole('button', {name: 'Review selected group', exact: true}).click();
    await expect.poll(f.pending).toBe(true);
    await page.getByRole('button', {name: 'Back to waitlist', exact: true}).click();
    await expect(page.getByLabel('Number of oldest requests', {exact: true})).toBeVisible();
    f.release();
    await expect(page.getByRole('button', {name: 'Review selected group', exact: true})).toHaveCount(0);
    await expect(page.getByRole('region', {name: 'Reviewed registration group', exact: true})).toHaveCount(0);
    expect(f.errors).toEqual([]);
});


test('selected waitlist support check preserves the queue page and is private and accessible', async ({ page }) => {
    const { calls, errors, waitlistPages } = await staffFixture(page);
    await page.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Next waitlist page', exact: true }).click();
    await page.getByRole('button', { name: 'Check waitlist request history', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true }))
        .toContainText('FERPA directory restriction recorded');
    expect(calls.some(c => c.path.includes('/history-checks/') && c.path.endsWith('/run/'))).toBe(false);
    const run = page.getByRole('button', { name: 'Run history check', exact: true });
    await expect(page.locator('#record-drawer')).toHaveClass(/\bshow\b/);
    await expect(page.locator('#record-drawer')).not.toHaveClass(/\bshowing\b/);
    await run.scrollIntoViewIfNeeded();
    await run.focus();
    await expect(run).toBeFocused();
    await page.keyboard.press('Enter');
    const result = page.getByRole('region', { name: 'Current check result', exact: true });
    await expect(result).toContainText('Retained requests checked: 1');
    await expect(result).toContainText('maximum 200');
    await expect(result).not.toContainText('Alex');
    await expect(page.getByRole('region', { name: 'Previous history checks', exact: true })).toContainText(operation);
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    await page.locator('#record-drawer').evaluate(el => { el.style.fontSize = '200%'; });
    await accessible(page);
    await page.screenshot({ path: '/tmp/etsis-waitlist-support-phone.png', fullPage: true });
    expect(calls.filter(c => c.path.includes('/history-checks/')).every(c => c.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Section waitlist');
    expect(waitlistPages.at(-1)).toBe('2');
    expect(errors).toEqual([]);
});

test('waitlist support access loss clears results and queue-only staff have no support action', async ({ page }) => {
    const { errors } = await staffFixture(page, { outcome: 'unverified' });
    await page.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Check waitlist request history', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true }))
        .toContainText('FERPA directory restriction recorded');
    await page.getByRole('button', { name: 'Run history check', exact: true }).click();
    const result = page.getByRole('region', { name: 'Current check result', exact: true });
    await expect(result).toContainText('Retained request, queue projection and protected history');
    await expect(result).not.toContainText('Retained requests checked:');
    await page.route('**/sis/history-checks/**', route => route.fulfill({ status: 403, json: { error: 'Current support authority is required.' } }));
    await page.getByRole('button', { name: 'Refresh previous checks', exact: true }).click();
    await expect(result).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('Selected fictional student');
    await expect(page.getByRole('region', { name: 'Previous history checks', exact: true })).toHaveCount(0);
    await page.unroute('**/sis/history-checks/**');
    await page.goto('/admin/waitlist-office-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="courses"]').click();
    await page.getByRole('link', { name: 'Sections', exact: true }).click();
    await page.getByRole('button', { name: 'HIST 101.A', exact: true }).click();
    await page.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review removal', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Check waitlist request history', exact: true })).toHaveCount(0);
    expect(errors).toEqual([]);
});

test('returning from a pending waitlist check discards its detached response', async ({ page }) => {
    let signal, release;
    const started = new Promise(resolve => { signal = resolve; });
    const pending = new Promise(resolve => { release = resolve; });
    const { errors } = await staffFixture(page, { delay: async () => { signal(); await pending; } });
    await page.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Check waitlist request history', exact: true }).click();
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true }))
        .toContainText('FERPA directory restriction recorded');
    await page.getByRole('button', { name: 'Run history check', exact: true }).click();
    await started;
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    const reply = page.waitForResponse(response => response.url().includes('/history-checks/') && response.url().endsWith('/run/'));
    release(); await reply;
    await expect(page.locator('#drawer-title')).toHaveText('Section waitlist');
    await expect(page.getByRole('region', { name: 'Current check result', exact: true })).toHaveCount(0);
    expect(errors).toEqual([]);
});


test('student reviews an exact waitlist credit request before confirming', async ({ page }) => {
    const f = await ownerFixture(page, true);
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await page.locator('[data-credit-choice] input').fill('2.5');
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('Academic credits for this registration: 2.5');
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    const calls = f.calls.filter(call => call.path.endsWith('/review/') || call.path.endsWith('/confirm/'));
    expect(calls.map(call => call.data.credits_milli)).toEqual([2500, 2500]);
    expect(f.errors).toEqual([]);
});

async function removalReview(page) {
    await page.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Review removal', exact: true }).click();
    await page.getByLabel('Reason for removing this request', { exact: true }).fill('  Fictional retained removal evidence.  ');
    await page.getByRole('button', { name: 'Review waitlist removal', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toBeVisible();
}

for (const status of [409, 422]) test(`stale removal ${status} requires a new review and retains the selected request and normalized reason`, async ({ page }) => {
    const options = { confirmStatus: status };
    const f = await staffFixture(page, options);
    await removalReview(page);
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    const error = page.getByRole('alert').filter({ hasText: 'This review is no longer current.' });
    await expect(error).toBeFocused();
    await expect(page.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toBeDisabled();
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200% !important; }' });
    await accessible(page);
    await page.getByRole('button', { name: 'Revise reason', exact: true }).click();
    await expect(page.getByLabel('Reason for removing this request', { exact: true })).toHaveValue('Fictional retained removal evidence.');
    await expect(page.getByLabel('Reason for removing this request', { exact: true })).toBeFocused();
    options.confirmStatus = null;
    await page.getByRole('button', { name: 'Review waitlist removal', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Waitlist change recorded.');
    const confirms = f.calls.filter(c => c.path.endsWith('/waitlist/confirm/'));
    expect(confirms).toHaveLength(2);
    expect(confirms[0].data.operation_id).not.toBe(confirms[1].data.operation_id);
    expect(confirms.map(c => c.data.entry_id)).toEqual([entry, entry]);
    expect(confirms.map(c => c.data.reason)).toEqual(Array(2).fill('Fictional retained removal evidence.'));
    expect(f.errors).toEqual([]);
});

test('an uncertain removal reply retries the exact same accepted operation and proof', async ({ page }) => {
    const options = { confirmStatus: 503 };
    const f = await staffFixture(page, options);
    await removalReview(page);
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'The result is uncertain.' })).toBeFocused();
    options.confirmStatus = null;
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Waitlist change recorded.');
    const confirms = f.calls.filter(c => c.path.endsWith('/waitlist/confirm/'));
    expect(confirms.map(c => c.data)).toEqual([confirms[0].data, confirms[0].data]);
    expect(f.calls.filter(c => c.path.endsWith('/waitlist/review/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

for (const status of [401, 403, 404]) test(`denied removal ${status} clears private context through the current access boundary`, async ({ page }) => {
    const f = await staffFixture(page, { confirmStatus: status });
    await removalReview(page);
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    if (status === 401) {
        await expect(page).toHaveURL(/\/login\/$/);
        await expect(page.locator('body')).not.toContainText('Fictional retained removal evidence.');
    } else {
        await expect(page.getByRole('alert').filter({ hasText: 'Private workflow details have been cleared' })).toBeFocused();
        await expect(page.locator('#drawer-body')).not.toContainText('Fictional retained removal evidence.');
    }
    await expect(page.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('a failed removal review retains the draft and a pending old review cannot replace a revised reason', async ({ page }) => {
    const options = { reviewStatus: 503 }, f = await staffFixture(page, options);
    await page.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Review removal', exact: true }).click();
    const reason = page.getByLabel('Reason for removing this request', { exact: true });
    await reason.fill('Fictional retained draft.');
    await page.getByRole('button', { name: 'Review waitlist removal', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('This waitlist review could not be read.');
    await page.getByRole('button', { name: 'Revise reason', exact: true }).click();
    await expect(reason).toHaveValue('Fictional retained draft.');
    let release; options.reviewStatus = null;
    options.reviewGate = new Promise(resolve => { release = resolve; });
    await page.getByRole('button', { name: 'Review waitlist removal', exact: true }).click();
    const settled = page.waitForResponse(response => response.url().endsWith('/waitlist/review/'));
    await page.getByRole('button', { name: 'Revise reason', exact: true }).click();
    await reason.fill('Fictional newer draft.'); release(); await settled;
    await expect(reason).toHaveValue('Fictional newer draft.');
    await expect(page.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toHaveCount(0);
    options.reviewGate = null;
    await page.getByRole('button', { name: 'Review waitlist removal', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Fictional newer draft.');
    expect(f.errors).toEqual([]);
});

test('late removal confirmation failure cannot erase the queue after navigation', async ({ page }) => {
    const options = { confirmStatus: 403 };
    let release;
    options.confirmGate = new Promise(resolve => { release = resolve; });
    const f = await staffFixture(page, options);
    await removalReview(page);
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect.poll(() => f.calls.filter(c => c.path.endsWith('/waitlist/confirm/')).length).toBe(1);
    await expect(page.getByRole('button', { name: 'Back to queue', exact: true })).toBeDisabled();
    await page.locator('.registration-change').evaluate(element => { element.hidden = true; });
    await expect(page.locator('[data-private-confirmation-pending]')).toHaveCount(0);
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(page.locator('#record-drawer')).toBeHidden();
    await page.getByRole('button', { name: 'HIST 101.A', exact: true }).click();
    await page.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    const settled = page.waitForResponse(response => response.url().endsWith('/waitlist/confirm/'));
    release();
    await settled;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(page.getByRole('region', { name: 'Accepted waitlist order', exact: true })).toBeVisible();
    await expect(page.getByText('Access to this waitlist changed.', { exact: false })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

test('owner stale joining preserves the exact selected credits for a fresh review', async ({ page }) => {
    const options = { confirmStatus: 409 };
    const f = await ownerFixture(page, true, options);
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await page.locator('[data-credit-choice] input').fill('2.5');
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Review waitlist change again', exact: true }).click();
    await expect(page.locator('[data-credit-choice] input')).toHaveValue('2.5');
    options.confirmStatus = null;
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('Waitlist change recorded.');
    const confirms = f.calls.filter(c => c.path.endsWith('/confirm/'));
    expect(confirms.map(c => c.data.credits_milli)).toEqual([2500, 2500]);
    expect(confirms[0].data.operation_id).not.toBe(confirms[1].data.operation_id);
    expect(confirms.every(c => c.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => Object.keys(localStorage).filter(k => /waitlist/i.test(k)))).toEqual([]);
    expect(f.errors).toEqual([]);
});

test('a full queue hides the credit control and restores the draft after a place opens', async ({ page }) => {
    const options = { maximumActive: 1 };
    const { root } = await openOwnerOptions(page, options);
    const input = root.locator('[data-credit-choice] input');
    const refresh = root.getByRole('button', { name: 'Refresh waitlist', exact: true });
    await input.fill('2.5');
    options.waitingCount = 1;
    await refresh.click();
    await expect(root).toContainText('This section’s waitlist has reached its request limit');
    await expect(input).toHaveCount(0);
    options.waitingCount = 0;
    await refresh.click();
    await expect(input).toHaveValue('2.5');
});

test('a seat lost before review carries the reviewed credit choice into waitlist review', async ({ page }) => {
    const f = await ownerFixture(page, true, { fullReview: true });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    const dialog = page.getByRole('dialog');
    const credit = dialog.locator('[data-credit-choice] input');
    const options = dialog.getByRole('button', { name: 'Waitlist options', exact: true });
    await expect(options).toBeVisible();
    await credit.fill('2.5');
    await expect(options).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Refresh review', exact: true }).click();
    await options.press('Enter');
    await expect(credit).toHaveValue('2.5');
    await joinOwnerRequest(page);
    await expect(dialog).toContainText('Waitlist change recorded.');
    expect(f.calls.find(call => call.path.includes('/waitlists/') && call.path.endsWith('/confirm/')).data.credits_milli)
        .toBe(2500);
    expect(f.calls.some(call => call.path === '/portal/api/register/')).toBe(false);
});

test('the history limit closes new requests and keeps the existing withdrawal action', async ({ page }) => {
    const options = {};
    const { root } = await openOwnerOptions(page, options);
    await joinOwnerRequest(page);
    options.requestHistoryLimit = true;
    await root.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await root.getByRole('button', { name: 'Withdraw waitlist request', exact: true }).click();
    await root.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await root.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await expect(root).toContainText('This waitlist is closed to new requests');
    await expect(root.getByRole('button', { name: 'Join section waitlist', exact: true })).toHaveCount(0);
    await expect(root.locator('[data-credit-choice] input')).toHaveCount(0);
});

test('owner denied join review clears the selected private credits without a confirmation', async ({ page }) => {
    const f = await ownerFixture(page, true, { reviewStatus: 404 });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await page.locator('[data-credit-choice] input').fill('2.5');
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: /Private .*details.*cleared/ }).last()).toBeVisible();
    await expect(page.locator('[data-credit-choice] input')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toHaveCount(0);
    expect(f.errors).toEqual([]);
});

const requestGate = () => { let release; const pending = new Promise(resolve => { release = resolve; }); return { pending, release }; };
const requestRow = (number, rank = 1) => ({ entry_id: id(number), section_id: section, course_code: 'HIST 101',
    section_code: rank === 1 ? 'HIST 101.A' : 'HIST 101.B', status: 'active',
    requested_at: '2026-08-10T10:00:00-07:00', rank, credits_milli: 0 });
const requestPage = after => ({ items: after ? [requestRow(590, 2)]
    : Array.from({ length: 10 }, (_, index) => requestRow(600 - index)),
    next_after: after ? null : id(591) });
test('a waitlist return keeps manual paging without automatically scanning for an older request', async ({ page }) => {
    const f = await ownerFixture(page, false, { historyPage: requestPage });
    await page.goto(`/portal/student/registration/#waitlist-${student}-${id(590)}`);
    const root = page.locator('.waitlist-requests');
    await expect(root.getByRole('status').filter({ hasText: 'The original request is not on this page.' })).toBeFocused();
    expect(f.counts().historyReads).toBe(1);
    await expect(root.locator(`[data-waitlist-entry="${id(600)}"] h3`)).not.toBeFocused();
    await root.getByRole('button', { name: 'Next request page', exact: true }).press('Enter');
    await expect(root.locator(`[data-waitlist-entry="${id(590)}"] h3`)).toBeFocused();
    expect(f.counts().historyReads).toBe(2);
    expect(f.counts().detailReads).toBe(0);
    await page.getByRole('button', { name: 'Close details', exact: true }).press('Enter');
    await expect(page.getByRole('button', { name: 'Your waitlist requests', exact: true })).toBeFocused();
});

test('an exact waitlist shortcut cannot open a later active request', async ({ page }) => {
    const f = await ownerFixture(page, false, { historyPage: requestPage,
        detail: { status: 'active', rank: 1, status_at: '2026-08-10T10:00:00-07:00' } });
    await page.goto(`/portal/student/registration/#waitlist-${student}-${id(590)}`);
    const root = page.locator('.waitlist-requests');
    await root.getByRole('button', { name: 'Open the saved waitlist request', exact: true }).press('Enter');
    await expect(page.getByRole('alert').filter({ hasText: /Private .*details.*cleared/ }).last()).toBeFocused();
    await expect(root.getByRole('button', { name: 'Waitlist options', exact: true })).toHaveCount(0);
    expect(f.counts().historyReads).toBe(1);
    expect(f.counts().detailReads).toBe(1);
    expect(f.counts().confirms).toBe(0);
});

test('a foreign student waitlist return does not open or read a history', async ({ page }) => {
    const f = await ownerFixture(page, false, { historyPage: requestPage });
    await page.goto(`/portal/student/registration/#waitlist-${id(990)}-${id(590)}`);
    await expect(page.getByRole('status').filter({ hasText: 'The original request is not listed on this page.' })).toBeFocused();
    await expect(page.getByRole('dialog')).toBeHidden();
    expect(f.counts().historyReads).toBe(0);
    expect(f.counts().detailReads).toBe(0);
});
const pendingRequest = page => page.getByRole('alert').filter({ hasText: 'The result is uncertain.' });
const retryRequest = page => page.getByRole('button', { name: 'Retry original request', exact: true });
const requestDenied = page => page.getByRole('alert').filter({ hasText: /Private .*details.*cleared/ }).last();
async function openOwnerOptions(page, options = {}, variable = true, theme = 'campus-harbor') {
    const f = await ownerFixture(page, variable, options);
    await page.goto('/portal/student/registration/?theme=' + theme);
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    return { ...f, root: page.locator('.waitlist-requests') };
}
async function joinOwnerRequest(page) {
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toBeEnabled();
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
}

test('owner request-list recovery retries its exact cursor and restores the selected row on return', async ({ page }) => {
    const options = { historyFailures: 1, historyPage: requestPage, contextEntry: id(590) }, f = await ownerFixture(page, true, options);
    const reads = []; page.on('request', req => { if (new URL(req.url()).pathname === `/portal/api/waitlists/${student}/`) reads.push(new URL(req.url()).search); });
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'could not be read' })).toBeFocused();
    await page.getByRole('button', { name: 'Retry request page', exact: true }).click();
    await expect(page.locator('.waitlist-requests')).toContainText('Academic credits for this registration: 0');
    await page.getByRole('button', { name: 'Next request page', exact: true }).click();
    await page.locator('.waitlist-requests').getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'Back to waitlist', exact: true }).click();
    await expect(page.locator(`[data-waitlist-entry="${id(590)}"] h3`)).toBeFocused();
    expect(reads).toEqual(['', '', '?after=' + id(591), '?after=' + id(591)]);
    await page.getByRole('button', { name: 'Previous request page', exact: true }).click();
    await expect(page.locator(`[data-waitlist-entry="${id(600)}"]`)).toBeVisible(); expect(f.errors).toEqual([]);
});

test('owner options recovery retains an unsubmitted credit draft through a failed refresh', async ({ page }) => {
    const options = { contextFailures: 1 }, f = await openOwnerOptions(page, options);
    await page.getByRole('button', { name: 'Retry waitlist options', exact: true }).click(); await page.locator('[data-credit-choice] input').fill('2.5');
    options.contextStatus = 503; await page.getByRole('button', { name: 'Refresh waitlist', exact: true }).click();
    await expect(f.root).toContainText('credit draft is retained'); await expect(f.root).not.toContainText('private context trace');
    options.contextStatus = null; await page.getByRole('button', { name: 'Retry waitlist options', exact: true }).click();
    await expect(page.locator('[data-credit-choice] input')).toHaveValue('2.5'); expect(f.counts().reviews).toBe(0); expect(f.errors).toEqual([]);
});

for (const action of ['requested', 'cancelled']) test(`owner ${action} recovery locks the original proof and preserves exact retries`, async ({ page }) => {
    const options = { loseAt: action === 'requested' ? 1 : 2 }, f = await openOwnerOptions(page, options);
    await page.locator('[data-credit-choice] input').fill('2.5'); await joinOwnerRequest(page);
    if (action === 'cancelled') {
        await page.getByRole('button', { name: 'View current waitlist', exact: true }).click();
        await page.getByRole('button', { name: 'Withdraw waitlist request', exact: true }).click();
        await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    }
    await expect(pendingRequest(page)).toBeFocused(); await expect(page.getByRole('button', { name: 'Review waitlist change again', exact: true })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Back to waitlist', exact: true })).toBeDisabled();
    await page.keyboard.press('Escape'); await expect(f.root).toBeVisible(); await expect(f.root).toContainText('Resolve the original waitlist confirmation');
    await retryRequest(page).click(); await expect(f.root).toContainText('This is the original result.');
    const commands = f.calls.filter(call => call.path.endsWith('/confirm/') && call.data.action === action);
    expect(commands).toHaveLength(2); expect(commands[0].data).toEqual(commands[1].data);
    expect(commands.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
});

test('owner withdrawal refusal cannot turn its old proof into a withdrawal of the new request', async ({ page }) => {
    const options = {}, f = await openOwnerOptions(page, options); await joinOwnerRequest(page);
    await page.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Withdraw waitlist request', exact: true }).click();
    options.confirmStatus = 409; await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toBeDisabled();
    options.contextEntry = id(88); options.confirmStatus = null;
    await page.getByRole('button', { name: 'Review waitlist change again', exact: true }).click();
    expect(f.counts().reviews).toBe(2);
    await page.getByRole('button', { name: 'Withdraw waitlist request', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(f.root).toContainText('Waitlist change recorded.');
    expect(f.calls.filter(call => call.path.endsWith('/review/') && call.data.action === 'cancelled').map(call => call.data.entry_id)).toEqual([entry, id(88)]);
});

for (const source of ['context', 'history']) for (const status of [401, 403, 404]) test(`owner ${source} ${status} clears or exits the private waitlist parent`, async ({ page }) => {
    const f = await ownerFixture(page);
    await page.route(source === 'context' ? `**/portal/api/waitlists/${student}/sections/${section}/` : `**/portal/api/waitlists/${student}/`,
        route => route.fulfill({ status, json: { error: 'Fictional private source must not be displayed.' } }));
    await page.goto('/portal/student/registration/');
    if (source === 'context') {
        await page.getByRole('button', { name: 'Waitlist options', exact: true }).click(); await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    } else await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    if (status === 401) await expect(page).toHaveURL(/\/login\/$/); else {
        await expect(requestDenied(page)).toBeVisible(); await expect(page.locator('#campus-dialog-body')).not.toContainText('HIST 101');
        await expect(page.locator('main')).not.toContainText('Fictional history');
    }
    expect(f.counts().confirms).toBe(0); expect(f.errors).toEqual([]);
});

for (const badReceipt of ['operation_id', 'entry_id', 'action']) test(`owner recovery refuses a mismatched ${badReceipt} in an accepted waitlist result`, async ({ page }) => {
    const f = await openOwnerOptions(page, { badReceipt }); await joinOwnerRequest(page);
    await expect(requestDenied(page)).toBeVisible(); await expect(retryRequest(page)).toHaveCount(0); expect(f.counts().confirms).toBe(1);
});

test('owner request-list recovery refuses repeated cursors without rendering a partial next page', async ({ page }) => {
    await ownerFixture(page, false, { historyPage: after => ({ ...requestPage(after), next_after: id(591) }) });
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    await page.getByRole('button', { name: 'Next request page', exact: true }).click(); await expect(requestDenied(page)).toBeVisible();
    await expect(page.locator('[data-waitlist-entry]')).toHaveCount(0);
});

test('waitlist history refuses an earlier entry even when the continuation cursor matches', async ({ page }) => {
    const f = await ownerFixture(page, false, { historyPage: after => after
        ? { items: [requestRow(600), requestRow(590)], next_after: null } : requestPage(after) });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    await page.getByRole('button', { name: 'Next request page', exact: true }).click();
    await expect(requestDenied(page)).toBeVisible();
    await expect(page.locator('[data-waitlist-entry]')).toHaveCount(0);
    expect(f.counts().historyReads).toBe(2);
});

for (const mode of ['pagehide', 'hidden', 'detached']) test(`owner waitlist ${mode} clears late confirmations and reattached controls`, async ({ page }) => {
    const wait = requestGate(), f = await openOwnerOptions(page, { confirmGate: wait.pending }); await joinOwnerRequest(page);
    await expect.poll(() => f.counts().confirms).toBe(1);
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).evaluate((button, mode) => {
        window.retiredWaitlist = button.parentElement; const root = button.closest('.waitlist-requests');
        if (mode === 'pagehide') dispatchEvent(new Event('pagehide')); else if (mode === 'hidden') root.hidden = true; else root.remove();
    }, mode);
    wait.release(); await page.waitForTimeout(80);
    await page.evaluate(() => { document.body.append(window.retiredWaitlist); window.retiredWaitlist.querySelector('button').click(); });
    await page.waitForTimeout(80); await page.evaluate(() => window.retiredWaitlist.remove());
    expect(f.counts().confirms).toBe(1); await expect(page.locator('#campus-dialog-body')).not.toContainText('Academic credits for this registration:'); expect(f.errors).toEqual([]);
});

for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon']) test(`owner waitlist ${theme} supports keyboard recovery, doubled text and 320px reflow`, async ({ page }) => {
    const f = await openOwnerOptions(page, { lose: true }, true, theme); await page.locator('[data-credit-choice] input').fill('2.5'); await joinOwnerRequest(page);
    await expect(pendingRequest(page)).toBeFocused(); await page.setViewportSize({ width: 320, height: 950 });
    const original = await page.locator('html').evaluate(element => parseFloat(getComputedStyle(element).fontSize));
    await page.locator('html').evaluate((element, size) => element.style.setProperty('font-size', `${size}px`, 'important'), original * 2);
    await expect.poll(() => page.locator('html').evaluate(element => parseFloat(getComputedStyle(element).fontSize))).toBe(original * 2);
    await accessible(page); await retryRequest(page).focus(); await page.keyboard.press('Enter'); await expect(f.root).toContainText('This is the original result.');
    await accessible(page);
    if (theme === 'campus-quad') { await f.root.getByRole('heading').scrollIntoViewIfNeeded(); await page.screenshot({ path: 'test-results/waitlist-quad-320-double.png' }); }
    expect(f.errors).toEqual([]);
});

for (const status of ['cancelled', 'removed', 'registered']) test(`owner request history preserves the meaning of ${status} without offering another mutation`, async ({ page }) => {
    await ownerFixture(page, false, { historyPage: () => ({ items: [{ ...requestPage(null).items[0], status, rank: null,
        credits_milli: status === 'cancelled' ? 0 : null }], next_after: null }) });
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    const root = page.locator('.waitlist-requests');
    await expect(root).toContainText({ cancelled: 'Withdrawn from waitlist', removed: 'Removed by registrar review', registered: 'Completed by registration' }[status]);
    await expect(root.getByRole('button', { name: 'Waitlist options', exact: true })).toHaveCount(0);
    if (status === 'cancelled') await expect(root).toContainText('Academic credits for this registration: 0');
    else await expect(root).not.toContainText('Academic credits for this registration:');
});

test('an obsolete owner context read cannot start a review after returning to current options', async ({ page }) => {
    const f = await openOwnerOptions(page), wait = requestGate(); await page.locator('[data-credit-choice] input').fill('2.5');
    let held = false;
    await page.route(`**/portal/api/waitlists/${student}/sections/${section}/`, async route => {
        if (held) return route.fallback(); held = true; await wait.pending;
        return route.fulfill({ json: { student_id: student, section_id: section, section_code: 'HIST 101.A', course_code: 'HIST 101', policy: { ...defaults(), enabled: true },
            waiting_count: 0, entry_id: null, rank: null, next_in_line: true, seats_remaining: 0, section_access: 'open', student_access: 'open',
            student_selectable_credits: true, credits_milli: 3000,
            credit_policy: { minimum_milli: 1000, maximum_milli: 6000, increment_milli: 500 } } });
    });
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Back to waitlist', exact: true }).click();
    await expect(page.locator('[data-credit-choice] input')).toHaveValue('2.5'); wait.release(); await page.waitForTimeout(80);
    expect(f.counts().reviews).toBe(0); await expect(page.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toHaveCount(0);
});

test('owner request history bounds manual paging without an automatic background scan', async ({ page }) => {
    const f = await ownerFixture(page, false, { historyPage: after => {
        const first = after ? Number(after.slice(3)) - 1 : 600;
        return { items: Array.from({ length: 10 }, (_, index) => requestRow(first - index)), next_after: id(first - 9) };
    } });
    await page.goto('/portal/student/registration/'); await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    for (let n = 0; n < 49; n++) { await page.getByRole('button', { name: 'Next request page', exact: true }).click(); await expect.poll(() => f.counts().historyReads).toBe(n + 2); }
    await page.getByRole('button', { name: 'Next request page', exact: true }).click();
    await expect(page.locator('.waitlist-requests')).toContainText('request page limit was reached'); expect(f.counts().historyReads).toBe(50);
    await page.getByRole('button', { name: 'Previous request page', exact: true }).click(); await expect.poll(() => f.counts().historyReads).toBe(51);
    expect(f.counts().confirms).toBe(0);
});

test('owner request detail retries the exact request on a continuation and restores its row', async ({ page }) => {
    const options = { historyPage: requestPage, detailStatus: 503 };
    const f = await ownerFixture(page, false, options);
    const reads = [];
    page.on('request', req => {
        if (req.url().includes('/waitlists/') && req.url().includes('/requests/')) reads.push(new URL(req.url()).pathname);
    });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    const root = page.locator('.waitlist-requests');
    await root.getByRole('button', { name: 'Next request page', exact: true }).click();
    await root.getByRole('button', { name: 'View request details', exact: true }).press('Enter');
    await expect(root.getByRole('alert')).toContainText('Retry this same request');
    await expect(root).not.toContainText('Fictional private detail trace.');
    delete options.detailStatus;
    await root.getByRole('button', { name: 'Retry waitlist request read', exact: true }).press('Enter');
    await expect(root.getByRole('heading', { name: 'Waitlist request details', exact: true })).toBeFocused();
    await expect(root).toContainText('Its enrollment status may have changed since then.');
    expect(await root.locator('time').evaluateAll(items => items.map(item => item.dateTime)))
        .toEqual(['2026-08-10T10:00:00-07:00', '2026-08-12T13:30:00-07:00']);
    await expect(root.getByRole('button', { name: 'Waitlist options', exact: true })).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.locator('html').evaluate(el => el.style.setProperty('font-size', '200%', 'important'));
    expect((await new AxeBuilder({ page }).include('#campus-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await root.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await root.getByRole('button', { name: 'Back to your waitlist requests', exact: true }).press('Enter');
    await expect(root.locator(`[data-waitlist-entry="${id(590)}"] h3`)).toBeFocused();
    expect(reads).toEqual(Array(2).fill(`/portal/api/waitlists/${student}/requests/${id(590)}/`));
    expect(f.counts().confirms).toBe(0); expect(f.errors).toEqual([]);
});

test('owner detail cannot redirect active options to a replacement request', async ({ page }) => {
    const f = await ownerFixture(page, false, { historyPage: requestPage,
        detail: { status:'active', rank:1, status_at:'2026-08-10T10:00:00-07:00' } });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    const root = page.locator('.waitlist-requests');
    await root.locator(`[data-waitlist-entry="${id(600)}"]`).getByRole('button', { name: 'View request details', exact: true }).click();
    await root.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await expect(root.getByRole('alert')).toContainText('no longer the active request');
    await expect(root.getByRole('button', { name: 'Join section waitlist', exact: true })).toHaveCount(0);
    await expect(root.getByRole('button', { name: 'Withdraw waitlist request', exact: true })).toHaveCount(0);
    await expect(root.getByRole('button', { name: 'Review registration and fees', exact: true })).toHaveCount(0);
    expect(f.counts().reviews).toBe(0); expect(f.errors).toEqual([]);
});

test('mismatched owner request detail clears private history without exposing another request', async ({ page }) => {
    const f = await ownerFixture(page,false,{historyPage:requestPage, detail:{student_id:id(999),course_code:'Fictional foreign course'}});
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    const root = page.locator('.waitlist-requests');
    await root.locator(`[data-waitlist-entry="${id(600)}"]`).getByRole('button', { name: 'View request details', exact: true }).click();
    await expect(requestDenied(page)).toBeVisible();
    await expect(page.locator('#campus-dialog-body')).not.toContainText('Fictional foreign course');
    await expect(root.locator('time')).toHaveCount(0); expect(f.errors).toEqual([]);
});

test('a delayed waitlist detail cannot fill the list after the student returns',async ({page}) => {
    const gate = requestGate(), f = await ownerFixture(page,false,{historyPage:requestPage,detailGate:gate.pending});
    await page.goto('/portal/student/registration/');
    await page.getByRole('button',{name:'Your waitlist requests',exact:true}).click();
    const root = page.locator('.waitlist-requests');
    await root.locator(`[data-waitlist-entry="${id(600)}"]`).getByRole('button',{name:'View request details',exact:true}).click();
    await expect.poll(() => f.counts().detailReads).toBe(1);
    await root.getByRole('button',{name:'Back to your waitlist requests',exact:true}).click();
    const selected = root.locator(`[data-waitlist-entry="${id(600)}"] h3`);
    await expect(selected).toBeFocused();
    const completed = page.waitForResponse(response => response.url().includes('/requests/'));
    gate.release();
    await completed;
    await expect(selected).toBeFocused();
    await expect(root.getByRole('heading',{name:'Waitlist request details',exact:true})).toHaveCount(0);
});

test('waitlist options clear when a context response belongs to another student', async ({ page }) => {
    const f = await openOwnerOptions(page, { contextStudent: id(999) });
    await expect(requestDenied(page)).toBeVisible();
    await expect(page.getByRole('button', { name: 'Join section waitlist', exact: true })).toHaveCount(0);
    expect(f.counts().reviews).toBe(0);
});

test('registration opened from a waitlist request refuses a replacement request', async ({ page }) => {
    const f = await openOwnerOptions(page, { registrationEntry: id(999) }, false);
    await joinOwnerRequest(page);
    await expect(page.locator('#campus-dialog-body')).toContainText('Waitlist change recorded.');
    f.seat();
    await page.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Review registration and fees', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('This request is no longer the active request for this section.');
    await expect(page.getByRole('button', { name: 'Confirm registration', exact: true })).toBeDisabled();
    expect(f.calls.some(call => call.path === '/portal/api/register/')).toBe(false);
    expect(f.errors).toEqual([]);
});

test('a ranked waitlist shows the student only their own group and the pending lottery, with no registration', async ({ page }) => {
    const lottery = { draw_at: '2027-01-15T17:30:00Z', drawn: false, timezone: 'America/Los_Angeles' };
    const options = { lottery, priorityGroup: { rank: 1, of: 3, label: 'Psychology majors' },
        policy: { ordering: 'ranked', within: 'lottery', lottery_draw_at: lottery.draw_at, priority_groups: [
            { label: 'Psychology majors', program_ids: [id(41)] }, { label: 'Sixty credits', minimum_earned_credits_milli: 60000 }] } };
    const f = await ownerFixture(page, false, options);
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    f.seat();
    await page.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    const body = page.locator('#campus-dialog-body');
    await expect(body).toContainText('Your priority group: Psychology majors');
    await expect(body).not.toContainText('Sixty credits');
    await expect(body).toContainText('Your place is decided by the lottery draw.');
    await expect(body.locator('time[datetime="2027-01-15T17:30:00Z"]')).toContainText(/9:30/);
    await expect(body).toContainText('Nobody registers from this waitlist until the lottery is drawn.');
    await expect(page.getByRole('button', { name: /^Register|review registration/ })).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    lottery.drawn = true;
    await page.getByRole('button', { name: 'Refresh waitlist', exact: true }).click();
    await expect(body).toContainText('This waitlist’s lottery was drawn. Places follow the recorded draw.');
    await expect(body).toContainText('Current place 1 of 1.');
    expect(f.errors).toEqual([]);
});

test('an offered seat shows its institution-time deadline with accept and decline reviews', async ({ page }) => {
    const offer = { expires_at: '2026-08-12T17:00:00Z', open: true, timezone: 'America/Los_Angeles' };
    const f = await ownerFixture(page, false, { offer, policy: { allocation: 'timed_offer', offer_hours: 48 } });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    f.seat();
    await page.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    const body = page.locator('#campus-dialog-body');
    await expect(body).toContainText('A seat is held for you.');
    const deadline = body.locator('time[datetime="2026-08-12T17:00:00Z"]');
    await expect(deadline).toContainText(/10:00/);
    await expect(deadline).toContainText(/Pacific Daylight Time|GMT-07:00/);
    await expect(page.getByRole('button', { name: 'Accept seat offer: review registration and fees', exact: true })).toBeVisible();
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    await page.getByRole('button', { name: 'Decline seat offer', exact: true }).click();
    await expect(page.getByText('Review declining this seat offer', { exact: true })).toBeVisible();
    await expect(body).toContainText('The seat is offered to the next request.');
    expect(f.calls.at(-1).data.action).toBe('cancelled');
    expect(f.calls.at(-1).data.entry_id).toBe(entry);
    await accessible(page);
    expect(f.errors).toEqual([]);
});
// Midnight at the institution is a different moment for a student studying from another time zone.
const openOwnWaitlist = async (page, options) => {
    const f = await ownerFixture(page, false, options);
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    f.seat();
    await page.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    return { f, body: page.locator('#campus-dialog-body') };
};
const timedOffer = expires => ({ offer: { expires_at: expires, open: true, timezone: 'America/Los_Angeles' },
    policy: { allocation: 'timed_offer', offer_hours: 48 } });
test.describe('waitlist times on a device in the institution time zone', () => {
    test.use({ timezoneId: 'America/Los_Angeles' });
    test('a midnight offer deadline ends the previous day with the zone named and no second time', async ({ page }) => {
        const { f, body } = await openOwnWaitlist(page, timedOffer('2026-08-31T07:00:00Z'));
        await expect(body).toContainText('Register by the end of Aug 30, 2026 (midnight Pacific Daylight Time)');
        await expect(body.locator('time[datetime="2026-08-31T07:00:00Z"]')).toHaveText('Aug 30, 2026 (midnight Pacific Daylight Time)');
        await expect(body).not.toContainText('your time');
        expect(f.errors).toEqual([]);
    });
});
test.describe('waitlist times on a device in another time zone', () => {
    test.use({ timezoneId: 'Asia/Tokyo' });
    test('an offer deadline adds the student\'s own time beside the institution time', async ({ page }) => {
        const { f, body } = await openOwnWaitlist(page, timedOffer('2026-08-12T17:00:00Z'));
        await expect(body.locator('time[datetime="2026-08-12T17:00:00Z"]')).toContainText(/10:00\sAM\sPacific Daylight Time/);
        await expect(body).toContainText(/Pacific Daylight Time \(Aug 13, 2026, 2:00\sAM\sJapan Standard Time your time\)/);
        await page.setViewportSize({ width: 320, height: 812 });
        await accessible(page);
        expect(f.errors).toEqual([]);
    });
    test('a midnight offer deadline names the institution zone and the student\'s own time', async ({ page }) => {
        const { f, body } = await openOwnWaitlist(page, timedOffer('2026-08-31T07:00:00Z'));
        await expect(body).toContainText(/Register by the end of Aug 30, 2026 \(midnight Pacific Daylight Time\) \(Aug 31, 2026, 4:00\sPM\sJapan Standard Time your time\)/);
        expect(f.errors).toEqual([]);
    });
    test('the recorded request time names the institution zone and adds the student\'s own time', async ({ page }) => {
        const f = await ownerFixture(page, true, { historyPage: requestPage });
        await page.goto('/portal/student/registration/');
        await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
        const row = page.locator(`[data-waitlist-entry="${id(600)}"]`);
        // The page gives the institution's zone; 10:00 AM in Los Angeles is 2:00 AM the next day in Tokyo.
        expect(JSON.parse(await page.locator('#campus-time-config').textContent()).timezone).toBe('America/Los_Angeles');
        await expect(row.locator('time[datetime="2026-08-10T10:00:00-07:00"]')).toContainText(/Aug 10, 2026, 10:00\sAM\sPacific Daylight Time/);
        await expect(row).toContainText(/Pacific Daylight Time \(Aug 11, 2026, 2:00\sAM\sJapan Standard Time your time\)/);
        await accessible(page);
        expect(f.errors).toEqual([]);
    });
    test('a lottery draw time adds the student\'s own time', async ({ page }) => {
        const lottery = { draw_at: '2027-01-15T17:30:00Z', drawn: false, timezone: 'America/Los_Angeles' };
        const { f, body } = await openOwnWaitlist(page, { lottery, priorityGroup: { rank: 1, of: 3, label: 'Psychology majors' },
            policy: { ordering: 'ranked', within: 'lottery', lottery_draw_at: lottery.draw_at, priority_groups: [
                { label: 'Psychology majors', program_ids: [id(41)] },
                { label: 'Sixty credits', minimum_earned_credits_milli: 60000 }] } });
        await expect(body.locator('time[datetime="2027-01-15T17:30:00Z"]')).toContainText(/9:30\sAM\sPacific Standard Time/);
        await expect(body).toContainText(/Pacific Standard Time \(Jan 16, 2027, 2:30\sAM\sJapan Standard Time your time\)/);
        await accessible(page);
        expect(f.errors).toEqual([]);
    });
});
test('a lapsed offer and seats held for others hide registration until the queue moves on', async ({ page }) => {
    const offer = { expires_at: '2026-08-12T17:00:00Z', open: false, timezone: 'America/Los_Angeles' };
    const f = await ownerFixture(page, false, { offer, policy: { allocation: 'timed_offer', offer_hours: 48 } });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    f.seat();
    await page.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('Your seat offer deadline has passed.');
    await expect(page.getByRole('button', { name: /Review registration and fees/ })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Withdraw waitlist request', exact: true })).toBeVisible();
    expect(f.errors).toEqual([]);
});
for (const [open, registers] of [[2, true], [1, false]]) test(`an open offer holds only its own seat: ${open} open seat${open === 1 ? '' : 's'} with one held ${registers ? 'leaves one to register' : 'leaves none'}`, async ({ page }) => {
    const f = await ownerFixture(page, false, { seatsHeld: 1, policy: { allocation: 'timed_offer', offer_hours: 48 } });
    await page.goto('/portal/student/registration/');
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    f.seat(open);
    await page.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    const body = page.locator('#campus-dialog-body');
    await expect(page.getByRole('button', { name: 'Withdraw waitlist request', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Review registration and fees', exact: true })).toHaveCount(registers ? 1 : 0);
    if (registers) {
        await expect(body).toContainText('A seat is available.');
        await expect(body).not.toContainText('Every open seat is held');
    } else await expect(body).toContainText('Every open seat is held for a student with an active seat offer.');
    expect(f.errors).toEqual([]);
});

test('staff choose a timed offer policy and see held offers with a send-now action', async ({ page }) => {
    const offer = { expires_at: '2026-08-12T17:00:00Z', open: true, timezone: 'America/Los_Angeles' };
    let queue = null;
    const { calls, errors } = await staffFixture(page, {
        result: (result, path) => {
            if (path.endsWith('/waitlist/') && result.items) {
                queue = { ...result, policy: { ...defaults(), enabled: true, allocation: 'timed_offer', offer_hours: 72 },
                    seats_remaining: 1, seats_held: 1, items: result.items.map(item => ({ ...item, offer })) };
                return queue;
            }
            if (path.endsWith('/waitlist/offers/')) return queue;
            return result;
        },
    });
    await page.getByRole('button', { name: 'Waitlist policy', exact: true }).click();
    await page.getByLabel('Allow waitlisting for this section', { exact: true }).check();
    await expect(page.getByLabel('Seat offer window (hours)')).toBeHidden();
    await page.getByLabel('Offer open seats with a deadline', { exact: true }).check();
    await expect(page.getByLabel('Seat offer window (hours)')).toHaveValue('48');
    await page.getByLabel('Seat offer window (hours)').fill('72');
    await page.getByLabel('Reason for this section policy').fill('Fictional timed offer approval.');
    await page.getByRole('button', { name: 'Review waitlist policy', exact: true }).click();
    await expect(page.getByText(/72-hour seat offers/).first()).toBeVisible();
    await page.getByRole('button', { name: 'Confirm waitlist policy', exact: true }).click();
    await expect(page.getByText('Section waitlist policy recorded.', { exact: true })).toBeVisible();
    expect(calls.at(-1).data.policy).toEqual({ ...defaults(), enabled: true, allocation: 'timed_offer', offer_hours: 72 });
    await page.getByRole('button', { name: 'Back to section', exact: true }).click();
    await page.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    const region = page.getByRole('region', { name: 'Accepted waitlist order', exact: true });
    await expect(region).toContainText('Seat offered until');
    await expect(region).toContainText(/10:00/);
    await expect(page.getByText('1 open seats are held by active seat offers.', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Review registration for offered seat', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Review registration for oldest request', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Send due seat offers now', exact: true }).click();
    await expect(page.getByText('Due seat offers were recorded. The queue shows current offers.', { exact: true })).toBeVisible();
    expect(calls.filter(c => c.path.endsWith('/waitlist/offers/'))).toHaveLength(1);
    expect(calls.every(c => c.csrf === 'fictional-test-token')).toBe(true);
    await page.setViewportSize({ width: 320, height: 812 });
    await accessible(page);
    expect(errors).toEqual([]);
});
