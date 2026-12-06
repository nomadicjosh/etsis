const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction, workspaceTool } = require('./support/workspace-actions.cjs');
const staff = { 'X-Fictional-Staff': '1' }, advisor = { 'X-Fictional-Advisor': '1' };
const drawer = page => page.locator('#drawer-body');
test.use({ timezoneId: 'UTC' });

async function student(page) {
    await page.setExtraHTTPHeaders(staff);
    await page.goto('/admin/workspace/students/');
    await page.locator('#directory-search').fill('Fictional');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
}
async function setup(page, interrupted = false) {
    const ids = await start(page, '?advising=1');
    await page.clock.setFixedTime(new Date('2026-08-10T17:00:00Z'));
    await student(page);
    await recordAction(page, 'Academic advisors');
    await page.getByRole('button', { name: 'Add advisor', exact: true }).click();
    await page.getByLabel('Find a faculty or staff member', { exact: true }).fill('Assigned Advisor');
    await drawer(page).getByRole('button', { name: 'Search', exact: true }).click();
    await page.getByRole('button', { name: 'Choose advisor', exact: true }).click();
    await page.getByLabel('Starts on', { exact: true }).fill('2026-08-01');
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional actual advisor assignment.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    const before = await facts(page);
    const lost = interrupted ? await lose(page, '**/sis/students/*/programs/*/advisors/commit/') : null;
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    if (interrupted) {
        await expect(page.getByRole('button', { name: 'Keep editing', exact: true })).toBeDisabled();
        await page.getByRole('button', { name: 'Retry original academic decision', exact: true }).click();
        await page.unroute(lost.pattern);
    }
    await expect(drawer(page)).toContainText('Fictional Assigned Advisor');
    expect(await facts(page)).toMatchObject({ persons: before.persons, students: before.students, credits: 0, balance_minor: null });
    const assigned = await facts(page);
    await page.goto('/admin/workspace/students/');
    await workspaceTool(page, 'Advisor availability');
    await page.getByLabel('Find an advisor', { exact: true }).fill('Assigned Advisor');
    await drawer(page).getByRole('button', { name: 'Search advisors', exact: true }).click();
    await page.getByRole('button', { name: 'Manage availability', exact: true }).click();
    await page.getByRole('button', { name: 'Add availability', exact: true }).click();
    await page.getByLabel('Availability starts at', { exact: true }).fill('2026-08-11T13:00');
    await page.getByLabel('Availability ends at', { exact: true }).fill('2026-08-11T15:00');
    await page.getByLabel('Meeting instructions visible to students', { exact: true }).fill('Fictional advising room 101.');
    await page.getByRole('button', { name: 'Save availability', exact: true }).click();
    await expect(drawer(page)).toContainText('Availability saved.');
    expect(await facts(page)).toEqual(assigned);
    await page.setExtraHTTPHeaders({}); await register(page);
    const registered = await facts(page);
    expect(registered).toMatchObject({ persons: assigned.persons, students: assigned.students, credits: 1, balance_minor: 10000 });
    return { ids, assigned: registered };
}
async function lose(page, pattern) {
    const state = { pattern, command: null, receipt: null, lost: false };
    await page.route(pattern, async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!state.lost) {
            state.lost = true; state.command = command;
            const response = await route.fetch();
            expect(response.ok()).toBe(true); expect(response.headers()['cache-control']).toContain('no-store');
            expect(response.headers()['phpdebugbar-id']).toBeUndefined(); state.receipt = await response.json();
            return route.abort('failed');
        }
        expect(JSON.stringify(command) === JSON.stringify(state.command)).toBe(true);
        await route.continue();
    });
    return state;
}
async function recoverCheckIn(page, saved) {
    const pattern = '**/checkins/list/';
    await page.route(pattern, route => route.fulfill({ status: 409, json: { error: 'Fictional required current check-in interruption.' } }));
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
    await retry.click(); await expect(page.locator('.advising-checkins')).toContainText('The action was saved'); await expect(retry).toBeEnabled();
    await page.unroute(pattern); await retry.press('Enter'); await expect(retry).toBeHidden(); await page.unroute(saved.pattern);
}
async function ownerAppointments(page) {
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.getByRole('button', { name: 'Advising appointments', exact: true }).click();
}
async function book(page, interrupted = true) {
    await ownerAppointments(page);
    await page.getByRole('button', { name: 'Book an available time', exact: true }).click();
    await page.getByLabel('Availability date', { exact: true }).fill('2026-08-11');
    await page.getByRole('button', { name: 'Find availability', exact: true }).click();
    await page.getByRole('button', { name: 'View available times', exact: true }).click();
    await page.getByRole('button', { name: 'Choose this time · 13:00 – 13:30', exact: true }).click();
    const lost = interrupted ? await lose(page, '**/portal/api/students/*/programs/*/appointments/book/') : null;
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await page.getByRole('button', { name: 'Confirm booking', exact: true }).click();
    if (interrupted) {
        await expect(page.getByLabel('Availability date', { exact: true })).toBeDisabled();
        await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
        await page.unroute(lost.pattern);
    }
    await expect(page.locator('main')).toContainText('Your appointment is booked.');
    await page.getByRole('button', { name: 'Back to appointments', exact: true }).click();
    await expect(page.locator('main')).toContainText('2026-08-11 13:00');
    return lost;
}

test('assigned advising connects offered booking, rescheduling, attendance and private student follow-up', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page, true);
    const booking = await book(page);
    const base = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    const listed = await (await post(page, base + 'list/', {})).json();
    expect(listed.items).toHaveLength(1);
    expect(await facts(page)).toEqual(assigned);
    await page.setExtraHTTPHeaders(advisor);
    await page.goto('/portal/student/advising/');
    await page.getByRole('button', { name: 'Program and degree progress', exact: true }).click();
    await page.getByRole('button', { name: 'Advising appointments', exact: true }).click();
    await page.getByRole('button', { name: 'Reschedule appointment', exact: true }).click();
    await page.getByLabel('Starts at', { exact: true }).fill('2026-08-12T11:00');
    await page.getByLabel('Ends at', { exact: true }).fill('2026-08-12T11:30');
    await page.getByLabel('Appointment details or reason visible to the student', { exact: true }).fill('Fictional agreed revised time.');
    const moved = await lose(page, '**/portal/api/advising/students/*/programs/*/appointments/act/');
    await page.getByRole('button', { name: 'Save appointment change', exact: true }).click();
    await expect(page.getByLabel('Starts at', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await page.unroute(moved.pattern);
    await expect(page.locator('main')).toContainText('2026-08-12 11:00');
    expect((await page.request.get(`/sis/students/${ids.student}/record/`, { headers: { ...advisor, Accept: 'application/json' } })).status()).toBe(403);
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await page.clock.setFixedTime(new Date('2026-08-20T17:00:00Z'));
    await page.reload();
    await page.getByRole('button', { name: 'Program and degree progress', exact: true }).click();
    await page.getByRole('button', { name: 'Advising appointments', exact: true }).click();
    await page.getByRole('button', { name: 'Record as held', exact: true }).click();
    await page.getByLabel('Appointment details or reason visible to the student', { exact: true }).fill('Fictional actual completed meeting.');
    await page.getByRole('button', { name: 'Save appointment change', exact: true }).click();
    await page.getByRole('button', { name: 'Advising check-ins', exact: true }).click();
    await page.getByRole('button', { name: 'Record a check-in', exact: true }).click();
    await page.getByLabel('Held on', { exact: true }).fill('2026-08-12');
    await page.getByLabel('Next step visible to the student', { exact: true }).fill('Fictional next step: review the course plan.');
    await page.getByLabel('Private advising note (optional)', { exact: true }).fill('Fictional office-only note.');
    const note = await lose(page, '**/portal/api/advising/students/*/programs/*/checkins/record/');
    await page.getByRole('button', { name: 'Save check-in', exact: true }).click();
    await expect(page.getByLabel('Next step visible to the student', { exact: true })).toBeDisabled();
    await recoverCheckIn(page, note);
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.getByRole('button', { name: 'Advising check-ins', exact: true }).click();
    await expect(page.locator('main')).not.toContainText('Fictional office-only note.');
    await page.getByLabel('Your response', { exact: true }).fill('Fictional student response: course plan reviewed.');
    const response = await lose(page, '**/portal/api/students/*/programs/*/checkins/act/');
    await page.getByRole('button', { name: 'Send response', exact: true }).click();
    await expect(page.getByLabel('Your response', { exact: true })).toBeDisabled();
    await recoverCheckIn(page, response);
    await expect(page.locator('main')).toContainText('Your response was saved.');
    await page.setExtraHTTPHeaders(advisor);
    await page.goto('/portal/student/advising/');
    await page.getByRole('button', { name: 'Program and degree progress', exact: true }).click();
    await page.getByRole('button', { name: 'Advising check-ins', exact: true }).click();
    await expect(page.locator('main')).toContainText('Fictional student response: course plan reviewed.');
    await page.getByLabel('Outcome visible to the student', { exact: true }).fill('Fictional follow-up complete: next term planned.');
    const closed = await lose(page, '**/portal/api/advising/students/*/programs/*/checkins/act/');
    await page.getByRole('button', { name: 'Save follow-up outcome', exact: true }).click();
    await expect(page.getByLabel('Outcome type', { exact: true })).toBeDisabled();
    await recoverCheckIn(page, closed);
    await expect(page.locator('main')).toContainText('Follow-up outcome saved.');
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.getByRole('button', { name: 'Advising check-ins', exact: true }).click();
    await page.getByRole('button', { name: 'Finished check-ins', exact: true }).click();
    await expect(page.locator('main')).toContainText('Fictional follow-up complete: next term planned.');
    await expect(page.locator('main')).not.toContainText('Fictional office-only note.');
    expect(await facts(page)).toEqual(assigned);
    const updates = await (await page.request.get('/portal/api/advising-updates/?include_read=1', { headers: { Accept: 'application/json' } })).json();
    expect(updates.items).toHaveLength(1);
    const selected = await post(page, `/portal/api/students/${ids.student}/programs/${ids.pursuit}/checkins/list/`, { checkin_id: note.command.checkin_id });
    expect(selected.status()).toBe(200); const exact = await selected.json(); expect(exact.items).toHaveLength(1);
    expect(exact.items[0].status).toBe('closed'); expect(exact.items[0]).not.toHaveProperty('private_note');
    expect((await post(page, `/portal/api/advising-updates/${updates.items[0].id}/delete/`, { revision: updates.items[0].revision })).status()).toBe(200);
    const advisorCheckins = `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/checkins/`;
    expect((await post(page, advisorCheckins + 'record/', note.command, advisor)).status()).toBe(200);
    expect((await post(page, `/portal/api/students/${ids.student}/programs/${ids.pursuit}/checkins/act/`, response.command)).status()).toBe(200);
    expect((await post(page, advisorCheckins + 'act/', closed.command, advisor)).status()).toBe(200);
    expect((await (await page.request.get('/portal/api/advising-updates/?include_read=1', { headers: { Accept: 'application/json' } })).json()).items).toHaveLength(0);
    expect(await facts(page)).toEqual(assigned);
    expect((await post(page, base + 'book/', booking.command)).status()).toBe(200);
    expect((await (await post(page, base + 'list/', { finished: true })).json()).items[0].status).toBe('held');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('ending an advisor relationship removes scoped access while owner cancellation and original booking receipts remain safe', async ({ page }) => {
    const { ids, assigned } = await setup(page);
    const booking = await book(page);
    const checkinBase = `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/checkins/`;
    const checkins = await (await post(page, checkinBase + 'list/', {}, advisor)).json();
    const recorded = { checkin_id: checkins.new_id, held_on: '2026-08-10', due_on: null,
        next_step: 'Fictional follow-up awaiting later review.', private_note: 'Fictional scoped private note before relationship end.' };
    expect((await post(page, checkinBase + 'record/', recorded, advisor)).status()).toBe(200);
    const advisorPage = await page.context().newPage(); await advisorPage.setExtraHTTPHeaders(advisor);
    await advisorPage.goto('/portal/student/advising/'); await advisorPage.getByRole('button', { name: 'Program and degree progress', exact: true }).click();
    await advisorPage.getByRole('button', { name: 'Advising check-ins', exact: true }).click();
    await advisorPage.getByLabel('Outcome visible to the student', { exact: true }).fill('Fictional unfinished advisor outcome must be refused.');
    await student(page); await recordAction(page, 'Academic advisors');
    await page.getByText('Fictional Assigned Advisor · Primary', { exact: false }).click();
    await page.getByLabel('Ends on', { exact: true }).fill('2026-08-09');
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional relationship ended yesterday.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    await expect(drawer(page)).toContainText('2026-08-09');
    const ended = await facts(page);
    expect(ended).toMatchObject({ financial_digest: assigned.financial_digest, enrollment_id: assigned.enrollment_id, credit_id: assigned.credit_id });
    await advisorPage.getByRole('button', { name: 'Save follow-up outcome', exact: true }).click();
    await expect(advisorPage.locator('main')).toContainText('details have been cleared');
    await expect(advisorPage.locator('main')).not.toContainText('Fictional scoped private note');
    await expect(advisorPage.locator('main')).not.toContainText('Fictional unfinished advisor outcome'); await advisorPage.close();
    await student(page); await recordAction(page, 'Advising check-ins');
    await page.getByLabel('Outcome type', { exact: true }).selectOption('cancel');
    await page.getByLabel('Outcome visible to the student', { exact: true }).fill('Fictional staff cancellation after ended advisor relationship.');
    const cancelledCheckin = await lose(page, '**/sis/students/*/programs/*/checkins/act/');
    await page.getByRole('button', { name: 'Save follow-up outcome', exact: true }).click(); await recoverCheckIn(page, cancelledCheckin);
    expect(await facts(page)).toEqual(ended);
    expect(ended).toMatchObject({ credits: assigned.credits, balance_minor: assigned.balance_minor, persons: assigned.persons, students: assigned.students });
    const advisorPath = `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/appointments/list/`;
    expect((await post(page, advisorPath, {}, advisor)).status()).toBe(403);
    await ownerAppointments(page);
    await page.getByRole('button', { name: 'Cancel appointment', exact: true }).click();
    await page.getByLabel('Appointment details or reason visible to the student', { exact: true }).fill('Fictional owner cancellation.');
    const cancelled = await lose(page, '**/portal/api/students/*/programs/*/appointments/act/');
    await page.getByRole('button', { name: 'Save appointment change', exact: true }).click();
    await expect(page.getByLabel('Appointment details or reason visible to the student', { exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await page.unroute(cancelled.pattern);
    const base = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    expect((await post(page, base + 'book/', booking.command)).status()).toBe(200);
    const data = await (await post(page, base + 'list/', { finished: true })).json();
    expect(data.items).toHaveLength(1); expect(data.items[0].status).toBe('cancelled');
    expect((await post(page, base + 'list/', {}, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect((await post(page, base + 'act/', cancelled.command, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await facts(page)).toEqual(ended);
    const outcome = await post(page, `/portal/api/students/${ids.student}/programs/${ids.pursuit}/checkins/list/`, { checkin_id: recorded.checkin_id });
    expect(outcome.status()).toBe(200); const currentCheckin = (await outcome.json()).items[0];
    expect(currentCheckin.status).toBe('cancelled'); expect(currentCheckin).not.toHaveProperty('private_note');
    expect((await post(page, checkinBase + 'act/', { checkin_id: recorded.checkin_id, version: 0, action: 'close', message: 'Fictional revoked advisor attempt.' }, advisor)).status()).toBe(403);
    expect(await facts(page)).toEqual(ended);
});
