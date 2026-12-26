const { test, expect } = require("@playwright/test");
const AxeBuilder = require("@axe-core/playwright").default;
const id = (n) => String(n).padStart(26, "0");
async function openStudent(page) {
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('a');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole("button", { name: "Alex Example", exact: true }).click();
}
async function fixture(page, limited = false, archive = false, changeRule = null) {
    const calls = [],
        errors = [],
        student = id(1),
        cursor = id(2);
    const base = `/sis/students/${student}/sections/${id(20)}/enrollments/${cursor}/archived-registered-credits/`;
    const removedAt = '2026-08-11T07:00:00Z';
    const operation = id(99);
    let saved = null;
    page.on("pageerror", (e) => errors.push(e.message));
    await page.route("**/sis/**", async (route) => {
        const req = route.request(),
            path = new URL(req.url()).pathname;
        const data = req.postData()
            ? JSON.parse(new URLSearchParams(req.postData()).get("_workspace_json"))
            : {};
        calls.push({ path, data, csrf: req.headers()["x-csrf-token"] });
        let result = { items: [], next_after: null };
        if (path === "/sis/ui/metrics/") result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === "/sis/ui/data/students/")
            result = {
                items: [
                    {
                        id: student,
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
                person_id: id(35),
                given_name: "Alex",
                family_name: "Example",
                institutional_id: "FICTIONAL",
                active: true,
                primary_program: { code: "BA", title: "Fictional program" },
                entry_term: { code: "26/FA" },
            };
        else if (path === base + 'view/') result = { student_id: student, section_id: id(20), enrollment_id: cursor,
            registered_milli_at_removal: 3000,
            archived_registered_milli: saved?.registered_milli ?? 3000, expected_version: saved?.version ?? 0,
            removed_at: removedAt };
        else if (path === base + 'review/') result = { student_id: student, section_id: id(20), enrollment_id: cursor,
            expected_version: 0, operation_id: operation,
            previous_registered_milli: 3000, registered_milli: data.registered_milli,
            removed_at: removedAt, review_token: 'fictional-archive-proof' };
        else if (path === base + 'confirm/') {
            saved = { operation_id: operation, student_id: student, section_id: id(20), enrollment_id: cursor,
                version: 1, previous_registered_milli: 3000,
                registered_milli: data.registered_milli, effective_at: removedAt, recorded_at: '2026-08-14T12:00:00Z' };
            return route.abort();
        } else if (path === base + `receipts/${operation}/`) result = saved;
        else if (path === base + 'history/') result = {
            student_id: student, section_id: id(20), enrollment_id: cursor, cursor: data.cursor, items: saved ? [{
            version: saved.version, previous_registered_milli: saved.previous_registered_milli,
            registered_milli: saved.registered_milli, effective_at: saved.effective_at, recorded_at: saved.recorded_at,
        }] : [], next_cursor: null };
        else if (path.endsWith("/registration-history/"))
            result = {
                student_id: student, after: data.after || null, enrollment_id: data.enrollment_id || null,
                items: [
                    {
                        student_id: student, section_id: id(20), enrollment_id: data.after ? id(3) : cursor,
                        section_code: data.after ? "HIST.101" : "MATH.101 <img src=x onerror=alert(1)>",
                        term_code: "26/FA",
                        status: data.after ? "W" : "D",
                        current_records_removed: !data.after,
                        earlier_history_unknown: !!data.after,
                        prerequisites: data.after ? { status: 'not_recorded', required_course_count: null,
                            supporting_record_count: null } : { status: 'verified', required_course_count: 2,
                            supporting_record_count: 2, requirement_group_count: 2, required_group_count: 2,
                            coursework_requirements: [
                                { requirement: 1, required_count: 1, completed_count: 1, credit_origin: 'institutional', minimum_grade_points_milli: 2675 },
                                { requirement: 2, required_count: 1, completed_count: 1, credit_origin: 'transfer', minimum_grade_points_milli: null },
                            ], completion_requirements: [{
                                requirement: 1, met: true, window: { from: '2022-01-01', through: null, max_age_months: 60 },
                                anchor: { starts_on: '2026-08-31', earliest_completion_on: '2021-08-31' },
                            }] },
                        items: [
                            {
                                action: data.after ? "observed_existing" : "registered",
                                section_sequence: data.after ? null : 1,
                                effective_at: "2026-08-10T17:00:00Z",
                                recorded_at: "2026-08-10T17:00:00Z",
                            },
                            {
                                action: data.after ? "late_drop" : "early_drop",
                                section_sequence: data.after ? 6 : 3,
                                effective_at: "2026-08-11T07:00:00Z",
                                recorded_at: "2026-08-11T17:00:00Z",
                                ...(data.after ? {} : { closure_policy: { grace_ends_on: '2026-08-15', version: null } }),
                            },
                        ],
                    },
                ],
                next_after: data.after || data.enrollment_id ? null : cursor,
            };
        if (result.items?.[0]?.prerequisites?.coursework_requirements)
            changeRule?.(result.items[0].prerequisites.coursework_requirements);
        await route.fulfill({ json: result, headers: { "Cache-Control": "private, no-store" } });
    });
    await page.goto(limited ? "/admin/student-read-fixture/" : archive ? "/admin/removed-attempt-fixture/" : "/admin/registration-plan-fixture/");
    await openStudent(page);
    return { calls, errors, student, cursor, base, operation };
}
test("registrars read paged enrollment decisions and restricted early drops without exposing raw streams", async ({
    page,
}) => {
    const f = await fixture(page);
    await page.getByRole("button", { name: "Registration history", exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Institutional coursework only. Minimum grade points per passing course: 2.675.');
    await expect(page.locator('#drawer-body')).toContainText('Transfer coursework only. A passing grade was required.');
    await expect(page.locator('#drawer-body')).toContainText('Completion dates for requirement 1 at acceptance.');
    await expect(page.locator('#drawer-body')).toContainText('Completed on or after 2022-01-01.');
    await expect(page.locator('#drawer-body'))
        .toContainText('Section start: 2026-08-31. Earliest completion under the age limit: 2021-08-31.');
    await expect(page.locator("#drawer-body")).toContainText("Current records removed during add/drop");
    await expect(page.locator("#drawer-body")).toContainText("MATH.101 <img src=x onerror=alert(1)>");
    await expect(page.locator("#drawer-body img")).toHaveCount(0);
    await expect(
        page.getByRole("region", { name: "Recorded registration decisions", exact: true }),
    ).toContainText("Early drop");
    await expect(page.locator("#drawer-body")).toContainText("No published policy revision was recorded.");
    await page.getByRole("button", { name: "Next history page", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Earlier enrollment decisions are unknown");
    await expect(
        page.getByRole("region", { name: "Recorded registration decisions", exact: true }),
    ).toContainText("Late drop / withdrawal");
    await expect(page.locator("#drawer-body")).toContainText("The add/drop deadline at closure is not recorded.");
    expect(f.calls.filter((c) => c.path.endsWith("/registration-history/")).at(-1)).toMatchObject({
        data: { after: f.cursor },
        csrf: "fictional-test-token",
    });
    await page.setViewportSize({ width: 390, height: 844 });
    const scan = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
        .analyze();
    expect(scan.violations.map((v) => v.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole("button", { name: "Previous history page", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Current records removed during add/drop");
    await page.getByRole("button", { name: "Back to student", exact: true }).click();
    await expect(page.locator("#drawer-body")).toContainText("Primary program");
    expect(f.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});
test('an exact removed-attempt lookup returns to the second history page', async ({ page }) => {
    const f = await fixture(page);
    const drawer = page.locator('#drawer-body');
    await page.getByRole('button', { name: 'Registration history', exact: true }).click();
    await drawer.getByRole('button', { name: 'Next history page', exact: true }).click();
    await expect(drawer.locator(`[data-enrollment-history="${id(3)}"]`)).toBeVisible();
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
    await drawer.getByRole('button', { name: 'Find enrollment in history', exact: true }).press('Enter');
    await expect(drawer.locator(`[data-enrollment-history="${f.cursor}"]`)).toBeFocused();
    await drawer.getByRole('button', { name: 'Back to history page', exact: true }).press('Enter');
    await expect(drawer.locator(`[data-enrollment-history="${id(3)}"]`)).toBeFocused();
    expect(f.calls.filter(call => call.path.endsWith('/registration-history/')).map(call => call.data))
        .toEqual([{ after: '' }, { after: f.cursor }, { enrollment_id: f.cursor }, { after: f.cursor }]);
});
test('a registration history response for another lookup cannot appear under the selected attempt', async ({ page }) => {
    const f = await fixture(page);
    const drawer = page.locator('#drawer-body');
    await page.getByRole('button', { name: 'Registration history', exact: true }).click();
    await expect(drawer.locator(`[data-enrollment-history="${f.cursor}"]`)).toBeVisible();
    await page.route('**/registration-history/', route => route.fulfill({ json: {
        student_id: f.student, after: null, enrollment_id: id(3), items: [], next_after: null,
    } }));
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
    await drawer.getByRole('button', { name: 'Find enrollment in history', exact: true }).press('Enter');
    await expect(drawer.getByText(/Private workflow details have been cleared/)).toBeFocused();
    await expect(drawer.locator('[data-enrollment-history]')).toHaveCount(0);
});
test("ordinary academic readers do not receive restricted early-drop history controls", async ({ page }) => {
    const f = await fixture(page, true);
    await expect(page.getByRole("button", { name: "Registration history", exact: true })).toHaveCount(0);
    expect(f.calls.some((c) => c.path.endsWith("/registration-history/"))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('an early-removed attempt keeps its original quantity and recovers a saved archive correction', async ({ page }) => {
    const f = await fixture(page, false, true);
    const drawer = page.locator('#drawer-body');
    await page.getByRole('button', { name: 'Registration history', exact: true }).click();
    await expect(drawer.getByRole('button', { name: 'Correct archived registered credits', exact: true })).toHaveCount(0);
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
    await drawer.getByRole('button', { name: 'Find enrollment in history', exact: true }).click();
    await drawer.getByRole('button', { name: 'Correct archived registered credits', exact: true }).click();
    await expect(drawer).toContainText('Registered credits at removal: 3. Reviewed archive quantity: 3.');
    await drawer.getByLabel('Corrected registered credits', { exact: true }).fill('4.5');
    await drawer.getByLabel('Reason and institutional evidence', { exact: true }).fill('Fictional archived evidence.');
    await drawer.getByRole('checkbox', { name: /I verified the institutional registration evidence/ }).check();
    await drawer.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click();
    await page.setViewportSize({ width: 320, height: 840 });
    expect((await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze())
        .violations.map(item => item.id)).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await drawer.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click();
    await drawer.getByRole('button', { name: 'Check saved registered-credit correction', exact: true }).click();
    await expect(drawer).toContainText(f.operation);
    await drawer.getByRole('button', { name: 'Back to removed attempt history', exact: true }).click();
    await expect(drawer.getByRole('button', { name: 'Correct archived registered credits', exact: true })).toBeFocused();
    await drawer.getByRole('button', { name: 'Correct archived registered credits', exact: true }).click();
    await expect(drawer).toContainText('Registered credits at removal: 3. Reviewed archive quantity: 4.5.');
    await drawer.getByRole('button', { name: 'Archived registered-credit correction history', exact: true }).click();
    await expect(drawer.getByRole('heading', { name: 'Archived registered-credit correction history' })).toBeFocused();
    await expect(drawer).toContainText('2026-08-14T12:00:00Z');
    await page.setViewportSize({ width: 1280, height: 840 });
    await page.goto("/admin/removed-attempt-fixture/");
    await openStudent(page);
    await page.getByRole('button', { name: 'Registration history', exact: true }).click();
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
    await drawer.getByRole('button', { name: 'Find enrollment in history', exact: true }).click();
    await drawer.getByRole('button', { name: 'Correct archived registered credits', exact: true }).click();
    await drawer.getByRole('button', { name: 'Find saved registered-credit correction', exact: true }).click();
    await drawer.getByLabel('Registered-credit correction reference', { exact: true }).fill(f.operation);
    await drawer.getByRole('button', { name: 'Check saved registered-credit correction', exact: true }).click();
    await expect(drawer).toContainText(f.operation);
    await expect(drawer).toContainText('4.5');
    expect(f.calls.filter(call => call.path === f.base + 'confirm/')).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('archived credit history verifies the previous quantity across pages', async ({ page }) => {
    const f = await fixture(page, false, true);
    const drawer = page.locator('#drawer-body');
    const click = name => drawer.getByRole('button', { name, exact: true }).press('Enter');
    let inconsistent = false;
    await page.route('**/archived-registered-credits/history/', async route => {
        const body = new URLSearchParams(route.request().postData());
        const { cursor } = JSON.parse(body.get('_workspace_json'));
        const entry = {
            version: 1, previous_registered_milli: 3000, registered_milli: 4500,
            effective_at: '2026-08-11T07:00:00Z', recorded_at: '2026-08-14T12:00:00Z',
        };
        if (cursor) {
            entry.version = 2;
            entry.previous_registered_milli = inconsistent ? 3500 : 4500;
            entry.registered_milli = 5250;
        }
        await route.fulfill({ json: {
            student_id: f.student, section_id: id(20), enrollment_id: f.cursor,
            cursor, items: [entry], next_cursor: cursor ? null : 'second',
        } });
    });
    await page.getByRole('button', { name: 'Registration history', exact: true }).click();
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
    await click('Find enrollment in history');
    await click('Correct archived registered credits');
    await click('Archived registered-credit correction history');
    await click('More credit history');
    await expect(drawer).toContainText('5.25');
    await click('Previous credit history page');
    await expect(drawer).toContainText('4.5');
    inconsistent = true;
    await click('More credit history');
    await expect(drawer).toContainText('Private workflow details have been cleared');
    await expect(drawer).not.toContainText('5.25');
    expect(f.errors).toEqual([]);
});

for (const stage of ['history', 'view', 'review']) {
    test(`registration access loss clears the student navigation during ${stage}`, async ({ page }) => {
        const f = await fixture(page, false, true);
        const drawer = page.locator('#record-drawer');
        const click = name => drawer.getByRole('button', { name, exact: true }).click();
        const path = stage === 'history' ? '**/registration-history/' : '**/archived-registered-credits/' + stage + '/';
        await page.route(path, route => route.fulfill({ status: 403, json: { error: 'Private refusal' } }));
        await click('Registration history');
        if (stage !== 'history') {
            await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
            await click('Find enrollment in history');
            await click('Correct archived registered credits');
            if (stage === 'review') {
                await drawer.getByLabel('Corrected registered credits', { exact: true }).fill('4.5');
                await drawer.getByLabel('Reason and institutional evidence', { exact: true }).fill('Sensitive draft');
                await drawer.getByRole('checkbox', { name: /I verified the institutional registration evidence/ }).check();
                await click('Review registered-credit correction');
            }
        }
        await expect(page.locator('#drawer-title')).toHaveText('Registration record unavailable');
        await expect(drawer.getByText(/Private workflow details have been cleared/)).toBeFocused();
        await expect(drawer).not.toContainText(/Alex Example|MATH\.101|Sensitive draft|Private refusal/);
        await expect(drawer.locator('textarea')).toHaveCount(0);
        expect(f.errors).toEqual([]);
    });
}

test('an archived correction reference on a later history page preserves its cursor through an interrupted read', async ({ page }) => {
    const f = await fixture(page, false, true);
    const drawer = page.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    const find = button('Find an archived registered-credit correction by reference');
    const reads = [];
    await page.route('**/archived-registered-credits/receipt/', route => {
        reads.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
        if (reads.length === 1) return route.fulfill({ status: 503, json: { error: 'Private registrar details' } });
        const receipt = { student_id: f.student, operation_id: f.operation, enrollment_id: f.cursor, section_id: id(20),
            previous_registered_milli: 3000, registered_milli: 4500, version: 1,
            effective_at: '2026-08-11T07:00:00Z', recorded_at: '2026-08-20T07:00:00Z' };
        if (reads.length === 3) receipt.student_id = id(42);
        return route.fulfill({ json: receipt });
    });
    await button('Registration history').click();
    await button('Next history page').click();
    await expect(button('Previous history page')).toBeVisible();
    await find.press('Enter');
    const reference = drawer.getByLabel('Registered-credit correction reference', { exact: true });
    await expect(reference).toBeFocused();
    await reference.fill(f.operation);
    await reference.press('Enter');
    await expect(drawer.getByRole('alert')).toBeVisible();
    await expect(drawer).not.toContainText('Private registrar details');
    await expect(reference).toHaveValue(f.operation);
    await reference.press('Enter');
    await expect(drawer).toContainText('Original registered-credit correction verified.');
    expect(reads).toEqual([{ operation_id: f.operation }, { operation_id: f.operation }]);
    await expect(drawer).toContainText(f.cursor);
    await expect(drawer).toContainText('4.5');
    await page.setViewportSize({ width: 320, height: 840 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await button('Back to registration history').press('Enter');
    await expect(find).toBeFocused();
    await expect(button('Previous history page')).toBeVisible();
    expect(f.calls.filter(call => call.path.endsWith('/registration-history/')).at(-1).data.after).toBe(f.cursor);
    await find.press('Enter');
    await reference.fill(f.operation);
    await reference.press('Enter');
    await expect(drawer).toContainText('Private workflow details have been cleared');
    await expect(drawer).not.toContainText('4.5');
    expect(f.errors).toEqual([]);
});

test('retained marks keep the selected page, discard late scores and clear an unrelated position', async ({ page }) => {
    const f = await fixture(page, false, true);
    const drawer = page.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await page.getByRole('button', { name: 'Registration history', exact: true }).click();
    const path = '/sis/students/' + f.student + '/registration-history/' + f.cursor + '/marks/';
    const context = { student_id: f.student, enrollment_id: f.cursor, review_enrollment_id: f.cursor, section_id: id(20) };
    let release, entered, attempts = 0;
    const pending = new Promise(resolve => { entered = resolve; });
    const gate = new Promise(resolve => { release = resolve; });
    await page.route('**' + path + 'scores/', async route => {
        entered();
        await gate;
        await route.fulfill({ json: { ...context, kind: 'scores', after: null, next_after: null,
            items: [{ id: id(9), assignment_id: id(21), version: 2, earned_hundredths: 9100, excused: true }] } });
    });
    const requests = [];
    await page.route('**' + path + 'attendance/', route => {
        const request = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        requests.push(request);
        if (++attempts === 2) return route.fulfill({ status: 503, json: {} });
        const start = request.after ? 26 : 1;
        return route.fulfill({ json: { ...context, kind: 'attendance',
            after: attempts > 4 ? id(24) : request.after || null,
            items: Array.from({ length: request.after ? 1 : 25 }, (_, i) => ({
                id: id(start + i), version: 1, held_on: '2026-09-' + String(start + i).padStart(2, '0'), status: 'late',
            })), next_after: request.after ? null : id(25) } });
    });
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
    await button('Find enrollment in history').click();
    await button('View retained assignment scores').press('Enter');
    await pending;
    await button('View retained attendance').press('Enter');
    await expect(drawer).toContainText('2026-09-25 · Late');
    const late = page.waitForResponse(r => r.url().endsWith(path + 'scores/'));
    release();
    await late;
    await button('Next page of marks').click();
    await button('Retry this page').click();
    await expect(drawer).toContainText('2026-09-26 · Late');
    expect(requests.slice(1)).toEqual(Array(2).fill({ section_id: id(20), after: id(25) }));
    await button('Previous page of marks').press('Enter');
    await expect(drawer).toContainText('2026-09-01 · Late');
    await expect(drawer).not.toContainText('91.00');
    await button('Next page of marks').click();
    await expect(button('View retained attendance')).toHaveCount(0);
    await expect(drawer).not.toContainText('2026-09');
    await expect(drawer).not.toContainText(f.cursor);
    expect(f.errors).toEqual([]);
});

for (const mismatch of ['enrollment_id', 'review_enrollment_id', 'section_id', 'student_id', 'kind']) {
    test('unassigned marks reject a mismatched ' + mismatch, async ({ page }) => {
        const f = await fixture(page, false, true);
        const drawer = page.locator('#drawer-body');
        const button = name => drawer.getByRole('button', { name, exact: true });
        await page.getByRole('button', { name: 'Registration history', exact: true }).click();
        await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
        await button('Find enrollment in history').click();
        await page.route('**/marks/unassigned_scores/', route => route.fulfill({ json: {
            student_id: f.student, enrollment_id: null, review_enrollment_id: f.cursor,
            section_id: id(20), kind: 'unassigned_scores', after: null, next_after: null,
            items: [{ id: id(5), assignment_id: id(6), version: 2, earned_hundredths: 8900, excused: false }],
            [mismatch]: mismatch === 'kind' ? 'scores' : mismatch === 'enrollment_id' ? f.cursor : id(99),
        } }));
        await button('Review unassigned scores').press('Enter');
        await expect(button('View retained attendance')).toHaveCount(0);
        await expect(drawer).not.toContainText('89.00');
        await expect(drawer).not.toContainText(f.cursor);
        expect(f.errors).toEqual([]);
    });
}

for (const problem of ['reference', 'row', 'additional row', 'continuation']) {
    test('exact mark lookup clears a mismatched ' + problem, async ({ page }) => {
        const f = await fixture(page, false, true);
        const drawer = page.locator('#drawer-body');
        const button = name => drawer.getByRole('button', { name, exact: true });
        await page.getByRole('button', { name: 'Registration history', exact: true }).click();
        await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
        await button('Find enrollment in history').click();
        const mark = { id: id(5), version: 1, held_on: '2026-08-11', status: 'absent' };
        await page.route('**/marks/unassigned_attendance/', route => route.fulfill({ json: {
            student_id: f.student, enrollment_id: null, review_enrollment_id: f.cursor, section_id: id(20),
            kind: 'unassigned_attendance', after: null, mark_id: problem === 'reference' ? id(6) : mark.id,
            next_after: problem === 'continuation' ? mark.id : null,
            items: problem === 'additional row' ? [mark, { ...mark, id: id(6) }]
                : [{ ...mark, id: problem === 'row' ? id(6) : mark.id }],
        } }));
        await drawer.getByLabel('Which records should be checked?').selectOption('unassigned_attendance');
        await drawer.getByLabel('Mark reference', { exact: true }).fill(mark.id);
        await button('Find a mark by reference').press('Enter');
        await expect(button('View retained attendance')).toHaveCount(0);
        await expect(drawer).not.toContainText('2026-08-11 · Absent');
        await expect(drawer).not.toContainText(f.cursor);
        expect(f.errors).toEqual([]);
    });
}

for (const problem of ['date', 'source', 'attempt', 'unrequested current mark', 'unrequested removal', 'wrong removal', 'repeated mark', 'stale', 'revocation']) {
    test('working mark comparison clears unsafe results for ' + problem, async ({ page }) => {
        const f = await fixture(page, false, true);
        const drawer = page.locator('#drawer-body');
        const button = name => drawer.getByRole('button', { name, exact: true });
        await page.getByRole('button', { name: 'Registration history', exact: true }).click();
        await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
        await button('Find enrollment in history').click();
        const mark = { id: id(5), version: 2, held_on: '2026-08-11', status: 'absent' };
        const scope = { student_id: f.student, review_enrollment_id: f.cursor,
            section_id: id(20), kind: 'unassigned_attendance' };
        await page.route('**/marks/unassigned_attendance/', route => route.fulfill({ json: {
            ...scope, enrollment_id: null, mark_id: mark.id, items: [mark], after: null, next_after: null,
        } }));
        await page.route('**/marks/unassigned_attendance/compare/', route => route.fulfill({
            status: problem === 'stale' ? 409 : problem === 'revocation' ? 403 : 200,
            json: { ...scope, review_enrollment_id: problem === 'attempt' ? id(40) : f.cursor,
                current_enrollment_id: null, current: problem === 'unrequested current mark' ? mark : null,
                other_removed_enrollment_id: ['wrong removal', 'repeated mark'].includes(problem) ? id(90) : null,
                other_removed: ['unrequested removal', 'wrong removal', 'repeated mark'].includes(problem)
                    ? { ...mark, id: problem === 'repeated mark' ? id(7) : id(8),
                        enrollment_id: problem === 'wrong removal' ? id(89) : id(90) } : null,
                unassigned: problem === 'source' ? { ...mark, status: 'late' } : mark,
                removed: { ...mark, id: id(7), enrollment_id: f.cursor, held_on: problem === 'date' ? '2026-08-10' : mark.held_on, status: 'present' },
            },
        }));
        await drawer.getByLabel('Which records should be checked?').selectOption('unassigned_attendance');
        await drawer.getByLabel('Mark reference', { exact: true }).fill(mark.id);
        await button('Find a mark by reference').press('Enter');
        if (['wrong removal', 'repeated mark'].includes(problem)) {
            await drawer.getByLabel('Another removed enrollment reference (optional)').fill(id(90));
        }
        await button('Compare working marks').press('Enter');
        if (problem === 'stale') {
            await expect(button('Find a mark by reference')).toBeFocused();
            await expect(drawer).toContainText('look up the earlier mark again');
        } else await expect(button('View retained attendance')).toHaveCount(0);
        await expect(drawer).not.toContainText('2026-08-11 · Absent');
        await expect(drawer).not.toContainText('· Present');
        expect(f.errors).toEqual([]);
    });
}

test('long enrollment histories open at the latest decision and page within the selected attempt', async ({ page }) => {
    const f = await fixture(page);
    const drawer = page.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    let reads = 0;
    await page.route('**/registration-history/', route => {
        reads++;
        return route.fulfill({ json: { student_id: f.student, after: null, enrollment_id: null, next_after: null, items: [{
            student_id: f.student, enrollment_id: f.cursor, section_id: id(20), section_code: 'MATH.101', term_code: '26/FA',
            status: 'A', current_records_removed: false, earlier_history_unknown: false,
            items: Array.from({ length: 41 }, (_, index) => ({
                action: index === 0 ? 'registered' : index % 2 ? 'late_drop' : 'reinstated',
                section_sequence: index + 1, effective_at: '2026-08-10T17:00:00Z', recorded_at: '2026-08-10T17:00:00Z',
            })),
        }] } });
    });
    await page.getByRole('button', { name: 'Registration history', exact: true }).click();
    const earlier = button('Earlier registration decisions');
    const later = button('Later registration decisions');
    const timeline = drawer.getByRole('table', { name: 'Recorded registration decisions' });
    await expect(timeline.getByRole('row')).toHaveCount(2);
    await expect(timeline.getByRole('row').last()).toContainText('Withdrawal reinstated');
    await expect(later).toHaveCount(0);
    await earlier.press('Enter');
    await expect(drawer.getByText('Registration decisions 21–40 of 41')).toBeFocused();
    await expect(timeline.getByRole('row')).toHaveCount(21);
    await expect(drawer.getByRole('button', { name: /^View charge decision/ })).toHaveCount(0);
    await earlier.press('Enter');
    await expect(drawer.getByText('Registration decisions 1–20 of 41')).toBeFocused();
    await expect(earlier).toHaveCount(0);
    await later.press('Enter');
    await later.press('Enter');
    await expect(drawer.getByText('Registration decisions 41–41 of 41')).toBeFocused();
    await page.setViewportSize({ width: 360, height: 800 });
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    expect(reads).toBe(1);
    expect(f.errors).toEqual([]);
});

for (const problem of ['student', 'section', 'enrollment', 'original', 'cash', 'credit', 'late reply']) {
    test('early drop charge comparison protects against ' + problem, async ({ page }) => {
        const f = await fixture(page, false, true);
        const path = '/sis/students/' + f.student + '/registration-history/' + f.cursor + '/original-course-charge/';
        const original = { student_id: f.student, section_id: id(20), enrollment_id: f.cursor, effective_on: '2026-08-11',
            course_charge: 'none', academic_records_removed: true, cash_refund_issued: false };
        const later = { ...original, enrollment_id: id(8), course_charge: 'reversed' };
        await page.route('**' + path, route => route.fulfill({ json: original }));
        await page.getByRole('button', { name: 'Registration history', exact: true }).click();
        const drawer = page.locator('#drawer-body');
        await drawer.getByRole('button', { name: 'View original course charge decision', exact: true }).click();
        await expect(drawer).toContainText('no original course charge to reverse');
        const reference = drawer.getByLabel('Later removed enrollment reference', { exact: true });
        await reference.fill(later.enrollment_id);
        const pair = { original: { ...original }, later };
        if (problem === 'original') pair.original.course_charge = 'reversed';
        if (problem === 'cash') later.cash_refund_issued = true;
        if (problem === 'credit') later.withdrawal_credit = { minor: 300, currency: 'USD' };
        if (['student', 'section', 'enrollment'].includes(problem)) later[problem + '_id'] = id(456);
        await page.route('**' + path + 'compare/', async route => {
            if (problem === 'late reply') await reference.fill(id(9));
            await route.fulfill({ json: pair });
        });
        await reference.press('Enter');
        if (problem === 'late reply') {
            await expect(reference).toHaveValue(id(9));
            await expect(drawer.getByRole('button', { name: 'Compare early drop charges' })).toBeEnabled();
            await expect(drawer).not.toContainText('Later course charge decision');
            await expect(drawer).toContainText('no original course charge to reverse');
        } else {
            await expect(drawer).toContainText('Private workflow details have been cleared');
            await expect(reference).toHaveCount(0);
        }
        await expect(drawer).not.toContainText('recorded a reversal');
        expect(f.errors).toEqual([]);
    });
}

for (const fault of ['changed version', 'unassigned', 'missing original', 'other enrollment', 'other date', 'other withdrawal', 'unexpected withdrawal']) {
    test('retained attendance comparison clears an inconsistent response — ' + fault, async ({ page }) => {
        const f = await fixture(page, false, true);
        const drawer = page.locator('#drawer-body');
        const button = name => drawer.getByRole('button', { name, exact: true });
        await page.getByRole('button', { name: 'Registration history', exact: true }).click();
        await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
        await button('Find enrollment in history').click();
        const mark = { id: id(5), version: 2, held_on: '2026-08-11', status: 'late' };
        const scope = { student_id: f.student, review_enrollment_id: f.cursor, section_id: id(20), kind: 'attendance' };
        await page.route('**/marks/attendance/', route => route.fulfill({ json: {
            ...scope, enrollment_id: f.cursor, mark_id: mark.id, items: [mark], after: null, next_after: null,
        } }));
        const original = { ...mark, enrollment_id: f.cursor };
        if (fault === 'changed version') original.version++;
        if (fault === 'other enrollment') original.enrollment_id = id(12);
        await page.route('**/marks/attendance/compare/', route => route.fulfill({ json: {
            ...scope, current_enrollment_id: id(9), other_removed_enrollment_id: null, other_removed: null,
            ...(fault.includes('withdrawal') ? { withdrawal_sequence: 5 } : {}),
            unassigned: fault === 'unassigned' ? mark : null, removed: fault === 'missing original' ? null : original,
            current: { ...mark, id: id(6), enrollment_id: id(9), status: 'present',
                held_on: fault === 'other date' ? '2026-08-10' : mark.held_on },
        } }));
        await drawer.getByLabel('Which records should be checked?').selectOption('attendance');
        await drawer.getByLabel('Mark reference', { exact: true }).fill(mark.id);
        await button('Find a mark by reference').press('Enter');
        await drawer.getByLabel('Current enrollment reference (optional)').fill(id(9));
        if (fault === 'other withdrawal') await drawer.getByLabel('Section order of the latest withdrawal').fill('3');
        await button('Compare working marks').press('Enter');
        await expect(drawer).toContainText('Private workflow details have been cleared');
        await expect(drawer).not.toContainText('2026-08-11');
        expect(f.errors).toEqual([]);
    });
}

for (const sequence of [undefined, 2, 4]) {
    test('withdrawn attendance verifies the latest closure on retry — ' + (sequence ?? 'missing'), async ({ page }) => {
        const f = await fixture(page, false, true);
        const drawer = page.locator('#drawer-body');
        const button = name => drawer.getByRole('button', { name, exact: true });
        const scope = { student_id: f.student, enrollment_id: f.cursor, section_id: id(20) };
        await page.route('**/registration-history/', route => {
            const query = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
            return route.fulfill({ json: {
                student_id: f.student, after: null, enrollment_id: query.enrollment_id ?? null, next_after: null,
                items: [{
                    ...scope, section_code: 'MATH.101', term_code: '26/FA',
                    status: 'W', current_records_removed: false, earlier_history_unknown: false,
                    items: ['registered', 'late_drop', 'reinstated', 'late_drop'].map((action, i) => ({
                        action, section_sequence: i + 1, effective_at: '2026-08-10T17:00:00Z',
                        recorded_at: '2026-08-10T17:00:00Z',
                    })),
                }],
            } });
        });
        const requests = [];
        await page.route('**/marks/attendance/', route => {
            requests.push(JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')));
            if (requests.length === 1) return route.fulfill({ status: 503, json: {} });
            return route.fulfill({ json: { ...scope, review_enrollment_id: f.cursor, kind: 'attendance',
                withdrawal_sequence: sequence, after: null, next_after: null,
                items: [{ id: id(6), version: 1, held_on: '2026-08-11', status: 'late' }] } });
        });
        await page.getByRole('button', { name: 'Registration history', exact: true }).click();
        await drawer.getByLabel('Enrollment reference', { exact: true }).fill(f.cursor);
        await button('Find enrollment in history').click();
        await button('View retained attendance').press('Enter');
        await button('Retry this page').press('Enter');
        if (sequence === 4) {
            await expect(drawer).toContainText('2026-08-11 · Late');
            const sources = drawer.getByLabel('Which records should be checked?').locator('option');
            expect(await sources.evaluateAll(options => options.map(option => option.value)))
                .toEqual(['scores', 'attendance', 'unassigned_scores', 'unassigned_attendance']);
            await expect(button('Review unassigned scores')).toBeEnabled();
        } else {
            await expect(drawer).toContainText('Private workflow details have been cleared');
            await expect(drawer).not.toContainText('2026-08-11 · Late');
        }
        const query = { section_id: id(20), withdrawal_sequence: 4 };
        expect(requests).toEqual([query, query]);
        expect(f.errors).toEqual([]);
    });
}

for (const [problem, change] of [
    ['unrecognized origin', rows => { rows[0].credit_origin = 'foreign'; }],
    ['out-of-range grade', rows => { rows[0].minimum_grade_points_milli = 10001; }],
    ['duplicate requirement', rows => { rows[1].requirement = rows[0].requirement; }],
    ['unsupported qualifying count', rows => { rows[1].completed_count = 3; }],
]) {
    test('registration history clears a prerequisite summary with ' + problem, async ({ page }) => {
        const f = await fixture(page, false, false, change);
        await page.getByRole('button', { name: 'Registration history', exact: true }).press('Enter');
        const drawer = page.locator('#drawer-body');
        await expect(drawer.getByText(/Private workflow details have been cleared/)).toBeFocused();
        await expect(drawer.locator('[data-enrollment-history]')).toHaveCount(0);
        expect(f.errors).toEqual([]);
    });
}

test.describe('enrollment history times on a staff device in another time zone', () => {
    test.use({ timezoneId: 'Asia/Tokyo' });
    test('decision times name the institution zone and add the viewer\'s own time', async ({ page }) => {
        const f = await fixture(page);
        await page.getByRole('button', { name: 'Registration history', exact: true }).click();
        const decisions = page.getByRole('region', { name: 'Recorded registration decisions', exact: true });
        // 17:00 UTC is 10:00 AM in Los Angeles and 2:00 AM the next day in Tokyo; raw timestamps are not shown.
        await expect(decisions).toContainText(/Aug 10, 2026, 10:00\sAM Pacific Daylight Time \(Aug 11, 2026, 2:00\sAM Japan Standard Time your time\)/);
        // A recorded midnight stays an exact time rather than the end of the previous day.
        await expect(decisions).toContainText(/Aug 11, 2026, 12:00\sAM Pacific Daylight Time \(Aug 11, 2026, 4:00\sPM Japan Standard Time your time\)/);
        await expect(decisions).not.toContainText('2026-08-10T17:00:00Z');
        expect(f.errors).toEqual([]);
    });
});
