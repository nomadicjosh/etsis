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
async function setup(page, interrupted = false, retainedLoad = false, directoryPrivacy = false) {
    const ids = await start(page, '?advising=1' + (retainedLoad ? '&advisor_retained_load=1' : '')
        + (directoryPrivacy ? '&advisor_directory_privacy=1' : ''));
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
        await recoverAssignment(page, lost);
    }
    await expect(page.locator('.advising-assignments')).toContainText('Advisor assignments saved.');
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
    const state = { pattern, command: null, receipt: null, lost: false, attempts: 0 };
    await page.route(pattern, async route => {
        state.attempts++;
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
async function recoverAssignment(page, saved) {
    const pattern = '**/sis/students/*/programs/*/advisors/';
    await page.route(pattern, route => route.fulfill({ status: 409, json: { error: 'Fictional PRIVATE required current assignment interruption.' } }));
    const retry = page.getByRole('button', { name: 'Retry original academic decision', exact: true });
    await retry.click(); await expect(page.locator('.advising-assignments')).toContainText('decision was saved, but current assignments could not be read');
    await expect(retry).toBeEnabled(); await page.unroute(pattern); await retry.press('Enter'); await expect(retry).toBeHidden(); await page.unroute(saved.pattern);
}

async function recoverCheckIn(page, saved) {
    const pattern = '**/checkins/list/';
    const panel = page.locator('.advising-checkins');
    const check = panel.getByRole('button', { name: 'Check saved check-in action', exact: true });
    await page.route(pattern, route => route.fulfill({ status: 409, json: { error: 'Fictional current read interruption.' } }));
    await expect(check).toBeEnabled();
    const accepted = page.waitForResponse(r => r.url().includes('/checkins/') && r.url().includes('/receipts/'));
    await check.press('Enter');
    const response = await accepted;
    expect(response.status()).toBe(200);
    expect(response.request().method()).toBe('POST');
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const receipt = await response.json();
    expect(receipt).toMatchObject({ ...saved.receipt, action: saved.command.action ?? 'record' });
    expect(Object.keys(receipt).sort()).toEqual(['action', 'id', 'recorded_at', 'status', 'version']);
    await expect(panel.getByRole('region', { name: 'Original check-in action', exact: true })).toBeVisible();
    await expect(panel).toContainText('The action was saved');
    await expect(panel.getByRole('button', { name: 'Retry original request', exact: true })).toBeHidden();
    await page.unroute(pattern);
    await panel.getByRole('button', { name: 'Refresh check-ins', exact: true }).last().press('Enter');
    await expect(panel).not.toHaveAttribute('data-private-confirmation-pending', '');
    expect(saved.attempts).toBe(1);
    await page.unroute(saved.pattern);
}

async function recoverAppointment(page, saved) {
    const pattern = '**/appointments/list/';
    await page.route(pattern, route => route.fulfill({ status: 409, json: { error: 'Fictional required current appointment interruption.' } }));
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
    await retry.click(); await expect(page.locator('.advising-appointments').last()).toContainText('action was saved'); await expect(retry).toBeEnabled();
    await page.unroute(pattern); await retry.press('Enter'); await expect(retry).toBeHidden(); await page.unroute(saved.pattern);
}


async function recoverAppointmentByReceipt(page, saved) {
    const pattern = '**/appointments/list/';
    const panel = page.locator('.advising-appointments').last();
    const check = panel.getByRole('button', { name: 'Check saved appointment action', exact: true });
    const original = panel.getByRole('region', { name: 'Original appointment action', exact: true });
    await page.route(pattern, route => route.fulfill({ status: 409, json: { error: 'Fictional interrupted current read.' } }));
    await expect(check).toBeEnabled();
    const response = page.waitForResponse(r => r.url().includes('/appointments/') && r.url().includes('/receipts/'));
    await check.press('Enter');
    const read = await response;
    expect(read.request().method()).toBe('POST');
    expect(JSON.parse(new URLSearchParams(read.request().postData()).get('_workspace_json'))).toEqual(saved.command);
    expect(read.status()).toBe(200);
    expect(read.headers()['cache-control']).toContain('no-store');
    expect(read.headers()['phpdebugbar-id']).toBeUndefined();
    const data = await read.json();
    expect(data).toMatchObject({ ...saved.receipt, action: saved.command.action ?? 'schedule',
        operation_id: saved.command.operation_id ?? saved.command.appointment_id });
    for (const privateField of ['message', 'actor_id', 'booking_policy', 'intent', 'host_user_id']) {
        expect(data).not.toHaveProperty(privateField);
    }
    await expect(original).toBeVisible();
    await expect(panel).toContainText('action was saved');
    await expect(panel.getByRole('button', { name: 'Retry original request', exact: true })).toBeHidden();
    await page.unroute(pattern);
    await panel.getByRole('button', { name: 'Refresh appointments', exact: true }).last().press('Enter');
    await expect(panel).not.toHaveAttribute('data-private-confirmation-pending', '');
    expect(saved.attempts).toBe(1);
    await page.unroute(saved.pattern);
}

async function recoverBooking(page, saved) {
    const pattern = '**/appointments/list/';
    await page.route(pattern, route => route.fulfill({ status: 409, json: { error: 'Fictional required current booking interruption.' } }));
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
    await retry.click(); await expect(page.locator('.advising-booking')).toContainText('booking was accepted'); await expect(retry).toBeEnabled();
    await page.unroute(pattern); await retry.press('Enter'); await expect(retry).toBeHidden(); await page.unroute(saved.pattern);
}


async function availabilityOffice(page) {
    await page.setExtraHTTPHeaders(staff); await page.goto('/admin/workspace/students/');
    await workspaceTool(page, 'Advisor availability'); await page.getByLabel('Find an advisor', { exact: true }).fill('Assigned Advisor');
    await drawer(page).getByRole('button', { name: 'Search advisors', exact: true }).click();
    await page.getByRole('button', { name: 'Manage availability', exact: true }).click();
}
async function recoverAvailability(page, original) {
    const pattern = '**/advising-availability/*/list/';
    await page.route(pattern, route => route.fulfill({ status: 409, json: { error: 'Fictional required current availability interruption.' } }));
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true });
    await retry.click(); await expect(page.locator('.advising-availability')).toContainText('action was saved'); await expect(retry).toBeEnabled();
    await page.unroute(pattern); await retry.press('Enter'); await expect(retry).toBeHidden(); await page.unroute(original.pattern);
}

async function ownerAppointments(page) {
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/progress/');
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.getByRole('button', { name: 'Advising appointments', exact: true }).click();
}
async function book(page, interrupted = true, afterLost = null, expectedStatus = 'Scheduled', receiptBase = null) {
    await ownerAppointments(page);
    await page.getByRole('button', { name: 'Book an available time', exact: true }).click();
    await page.getByLabel('Availability date', { exact: true }).fill('2026-08-11');
    await page.getByRole('button', { name: 'Find availability', exact: true }).click();
    await page.locator('.advising-booking article').filter({ hasText: '2026-08-11 13:00' })
        .getByRole('button', { name: 'View available times', exact: true }).click();
    await page.getByRole('button', { name: 'Choose this time · 13:00 – 13:30', exact: true }).click();
    const lost = interrupted ? await lose(page, '**/portal/api/students/*/programs/*/appointments/book/') : null;
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await page.getByRole('button', { name: 'Confirm booking', exact: true }).click();
    if (interrupted) {
        await expect(page.getByLabel('Availability date', { exact: true })).toBeDisabled();
        if (afterLost) await afterLost(lost);
        if (receiptBase) {
            const receiptPath = receiptBase + 'booking-receipts/' + lost.command.appointment_id + '/';
            await page.route('**' + receiptPath, route => route.fulfill({status:503,json:{}}), {times:1});
            const check = page.getByRole('button',{name:'Check saved advising booking',exact:true});
            await check.press('Enter');
            await expect(page.locator('.advising-booking').getByRole('alert')).toContainText('Could not read a saved advising booking');
            await expect(page.getByLabel('Availability date',{exact:true})).toBeDisabled();
            await check.press('Enter');
            await expect(page.getByRole('region',{name:'Saved advising booking',exact:true})).toContainText('2026-08-11 13:00');
            expect(lost.attempts).toBe(1);
            await page.unroute(lost.pattern);
        } else await recoverBooking(page, lost);
    }
    await expect(page.locator('main')).toContainText(receiptBase ? 'Your original booking was accepted.' : 'Your appointment is booked.');
    await expect(page.getByRole('region', { name: 'Current booked appointment', exact: true })).toContainText(expectedStatus);
    await page.getByRole('button', { name: 'Back to appointments', exact: true }).click();
    if (!afterLost) await expect(page.locator('main')).toContainText('2026-08-11 13:00');
    return lost;
}

test('assigned advising connects offered booking, rescheduling, attendance and private student follow-up', async ({ page }) => {
    test.setTimeout(180000);
    const { ids, assigned } = await setup(page, true);
    const privacyPath = `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/directory-privacy/`;
    expect((await page.request.get(privacyPath, { headers: { ...advisor, Accept: 'application/json' } })).status()).toBe(403);
    const links = page.waitForResponse('**/portal/api/student-links/');
    const booking = await book(page);
    const owned = await links;
    expect(owned.status()).toBe(200);
    expect(owned.headers()['cache-control']).toContain('no-store');
    expect(owned.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await owned.json()).toEqual({ students: [{ id: ids.student }] });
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
    await recoverAppointmentByReceipt(page, moved);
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
    await expect(page.locator('.advising-appointments')).toContainText('Appointment change saved.');
    await page.getByRole('button', { name: 'Advising check-ins', exact: true }).click();
    await page.getByRole('button', { name: 'Record a check-in', exact: true }).click();
    await page.getByLabel('Held on', { exact: true }).fill('2026-08-12');
    await page.getByLabel('Follow-up due (optional)', { exact: true }).fill('2026-08-13');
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
    await expect(page.locator('main')).toContainText('The follow-up date has passed as of');
    await page.getByLabel('Your response', { exact: true }).fill('Fictional student response: course plan reviewed.');
    const response = await lose(page, '**/portal/api/students/*/programs/*/checkins/act/');
    await page.getByRole('button', { name: 'Send response', exact: true }).click();
    await expect(page.getByLabel('Your response', { exact: true })).toBeDisabled();
    await recoverCheckIn(page, response);
    await expect(page.locator('main')).toContainText('Your response was saved.');
    await expect(page.locator('main')).not.toContainText('The follow-up date has passed as of');
    await expect(page.locator('main')).toContainText('Follow-up due 2026-08-13');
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
    const finishedReads = [];
    const checkInList = '**/portal/api/students/*/programs/*/checkins/list/';
    await page.route(checkInList, async route => {
        const query = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (query.finished) {
            finishedReads.push(query);
            if (finishedReads.length === 1) return route.abort('failed');
        }
        await route.continue();
    });
    const finished = page.getByRole('button', { name: 'Finished check-ins', exact: true });
    await expect(finished).toBeEnabled();
    await finished.press('Enter');
    await expect(page.getByText('This check-in page could not be loaded. The previous page is still available.',
        { exact: true })).toBeFocused();
    await page.getByRole('button', { name: 'Retry check-in page', exact: true }).press('Enter');
    await expect(page.getByText('Check-in page loaded.', { exact: true })).toBeFocused();
    expect(finishedReads).toEqual([{ finished: true, after: null }, { finished: true, after: null }]);
    await page.unroute(checkInList);
    await expect(page.locator('main')).toContainText('Fictional follow-up complete: next term planned.');
    await expect(page.locator('main')).not.toContainText('Fictional office-only note.');
    expect(await facts(page)).toEqual(assigned);
    const updates = await (await page.request.get('/portal/api/advising-updates/?include_read=1', { headers: { Accept: 'application/json' } })).json();
    expect(updates.items).toHaveLength(1);
    await page.getByText('Find a saved check-in action', { exact: true }).press('Enter');
    await page.getByLabel('Check-in reference', { exact: true }).fill(response.command.checkin_id);
    await page.getByRole('button', { name: 'Check saved check-in action', exact: true }).press('Enter');
    const beforeClosure = page.getByRole('region', { name: 'Original check-in action', exact: true });
    await expect(beforeClosure).toContainText('Responded');
    await expect(beforeClosure).not.toContainText('Fictional student response');
    const responsePath = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/checkins/${response.command.checkin_id}/receipts/respond/`;
    const compared = page.waitForResponse(r => r.url().endsWith(responsePath + '?compare=1'));
    await beforeClosure.getByRole('button', { name: 'Check current follow-up' }).press('Enter');
    const check = await compared;
    expect(check.headers()['cache-control']).toContain('no-store');
    const latest = await check.json();
    expect(latest.current).toEqual({ id: response.command.checkin_id, student_id: ids.student,
        pursuit_id: ids.pursuit, status: 'closed', version: 2, updated_at: expect.any(String) });
    expect(JSON.stringify(latest)).not.toContain('Fictional');
    await expect(beforeClosure.getByRole('region', { name: 'Current follow-up' })).toContainText('Closed');
    await expect(beforeClosure).toContainText('Responded');
    expect((await post(page, responsePath, { ...response.command, message: 'Fictional different response.' })).status()).toBe(409);
    expect((await post(page, responsePath, response.command, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await page.request.get(responsePath, {
        headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' },
    })).status()).toBe(403);
    const selected = await post(page, `/portal/api/students/${ids.student}/programs/${ids.pursuit}/checkins/list/`, { checkin_id: note.command.checkin_id });
    expect(selected.status()).toBe(200); const exact = await selected.json(); expect(exact.items).toHaveLength(1);
    expect(exact.items[0].status).toBe('closed'); expect(exact.items[0]).not.toHaveProperty('private_note');
    const notice = updates.items[0];
    const readNotice = `**/portal/api/advising-updates/${notice.id}/read/`;
    await page.route(readNotice, async route => {
        const saved = await route.fetch();
        expect(saved.status()).toBe(200);
        expect(saved.headers()['cache-control']).toContain('no-store');
        await route.abort('failed');
    }, { times: 1 });
    await page.locator('#campus-notifications-open').click();
    const dialog = page.locator('.workspace-notification-dialog');
    await dialog.getByRole('button', { name: 'View check-in', exact: true }).press('Enter');
    const retryNotice = dialog.getByRole('button', { name: 'Retry opening this update' });
    await expect(retryNotice).toBeVisible();
    await expect(dialog).not.toContainText('Fictional follow-up complete');
    const readAgain = page.waitForResponse(readNotice);
    await retryNotice.press('Enter');
    expect(await (await readAgain).json()).toMatchObject({ notice_id: notice.id, checkin_id: note.command.checkin_id,
        student_id: ids.student, pursuit_id: ids.pursuit, revision: notice.revision, status: 'closed', unread: false });
    await expect(dialog).toContainText('Fictional follow-up complete: next term planned.');
    await expect(dialog).not.toContainText('Fictional office-only note.');
    await page.keyboard.press('Escape');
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
    test.setTimeout(180000);
    const { ids, assigned } = await setup(page, false, false, true);
    const booking = await book(page);
    await page.goto('/portal/student/profile/');
    const privacyChoice = page.getByRole('region', { name: 'Your directory-information choice' });
    await privacyChoice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await privacyChoice.getByRole('checkbox').check();
    await privacyChoice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(privacyChoice).toContainText('Your online directory-information restriction is recorded.');
    const checkinBase = `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/checkins/`;
    const checkins = await (await post(page, checkinBase + 'list/', {}, advisor)).json();
    const recorded = { checkin_id: checkins.new_id, held_on: '2026-08-10', due_on: null,
        next_step: 'Fictional follow-up awaiting later review.', private_note: 'Fictional scoped private note before relationship end.' };
    expect((await post(page, checkinBase + 'record/', recorded, advisor)).status()).toBe(200);
    const advisorPage = await page.context().newPage(); await advisorPage.setExtraHTTPHeaders(advisor);
    const privacyPath = `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/directory-privacy/`;
    const privacyReads = [];
    advisorPage.on('request', request => {
        if (new URL(request.url()).pathname === privacyPath) privacyReads.push(request);
    });
    await advisorPage.goto('/portal/student/advising/');
    const row = advisorPage.getByRole('article').filter({
        has: advisorPage.getByRole('heading', { name: 'Fictional Browser Student', exact: true }),
    });
    const rowCheck = row.getByText('Check directory privacy', { exact: true });
    await expect(rowCheck).toBeVisible();
    expect(privacyReads).toHaveLength(0);
    await rowCheck.press('Enter');
    await expect(row.getByRole('region', { name: 'Student directory privacy' })).toContainText('FERPA directory restriction recorded');
    await advisorPage.route('**/portal/api/advising/', route => route.abort('failed'), { times: 1 });
    await advisorPage.getByRole('button', { name: 'Refresh advisees', exact: true }).press('Enter');
    const retry = advisorPage.getByRole('button', { name: 'Retry advisee read', exact: true });
    await expect(retry).toBeVisible();
    await expect(advisorPage.getByRole('region', { name: 'Student directory privacy', exact: true })).toHaveCount(0);
    await retry.press('Enter');
    await row.getByRole('button', { name: 'Program and degree progress', exact: true }).click();
    const selected = advisorPage.getByRole('region', { name: 'Selected advisee', exact: true });
    await selected.getByText('Check directory privacy', { exact: true }).press('Enter');
    const notice = selected.getByRole('region', { name: 'Student directory privacy', exact: true });
    await expect(notice).toContainText('FERPA directory restriction recorded');
    expect(privacyReads).toHaveLength(2);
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
    await notice.getByRole('button', { name: 'Refresh privacy status', exact: true }).press('Enter');
    await expect(notice).toContainText('Student privacy status is no longer available to this account.');
    await expect(notice).not.toContainText('Fictional Browser Student');
    await advisorPage.getByRole('button', { name: 'Save follow-up outcome', exact: true }).click();
    await expect(advisorPage.locator('main')).toContainText('details have been cleared');
    await expect(advisorPage.locator('main')).not.toContainText('Fictional scoped private note');
    await expect(advisorPage.locator('main')).not.toContainText('Fictional unfinished advisor outcome'); await advisorPage.close();
    await student(page); await recordAction(page, 'Advising check-ins');
    await expect(drawer(page).getByRole('region', { name: 'Student directory privacy' })).toContainText('Fictional Browser Student');
    await page.getByLabel('Outcome type', { exact: true }).selectOption('cancel');
    await page.getByLabel('Outcome visible to the student', { exact: true }).fill('Fictional staff cancellation after ended advisor relationship.');
    const cancelledCheckin = await lose(page, '**/sis/students/*/programs/*/checkins/act/');
    await page.getByRole('button', { name: 'Save follow-up outcome', exact: true }).click(); await recoverCheckIn(page, cancelledCheckin);
    const endedReceipt = `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/checkins/${recorded.checkin_id}/receipts/record/`;
    expect((await page.request.get(endedReceipt, { headers: { ...advisor, Accept: 'application/json' } })).status()).toBe(403);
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
    await recoverAppointmentByReceipt(page, cancelled);
    await page.getByRole('button', { name: 'Check current appointment', exact: true }).press('Enter');
    const checked = page.getByRole('region', { name: 'Current appointment status' });
    await expect(checked.getByRole('heading')).toBeFocused();
    await expect(checked).toContainText('This is still the latest action.');
    await expect(checked).toContainText('Cancelled');
    await expect(checked).not.toContainText('Fictional owner cancellation.');
    const base = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    const savedAction = `${base}${cancelled.command.appointment_id}/receipts/`;
    const read = reference => page.request.get(savedAction + reference + '/', { headers: { Accept: 'application/json' } });
    expect((await read(cancelled.command.operation_id)).status()).toBe(200);
    expect((await read(booking.command.appointment_id)).status()).toBe(404);
    expect((await page.request.get(savedAction + cancelled.command.operation_id + '/', {
        headers: { Accept: 'application/json', 'X-Fictional-Outsider': '1' },
    })).status()).toBe(403);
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

test('office scheduling and attendance corrections recover original commands while lost authority and competing outcomes preserve later facts', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page);
    const open = async () => { await student(page); await recordAction(page, 'Advising appointments'); };
    const wording = page.getByLabel('Appointment details or reason visible to the student', { exact: true });
    await open(); await page.getByRole('button', { name: 'Schedule an appointment', exact: true }).click();
    await page.getByLabel('Starts at', { exact: true }).fill('2026-08-12T11:00');
    await page.getByLabel('Ends at', { exact: true }).fill('2026-08-12T11:30');
    await wording.fill('Fictional office appointment for actual attendance review.');
    const scheduled = await lose(page, '**/sis/students/*/programs/*/appointments/schedule/');
    await page.getByRole('button', { name: 'Save appointment', exact: true }).click(); await recoverAppointmentByReceipt(page, scheduled);
    const scheduleId = scheduled.command.appointment_id;
    const compare = `/sis/students/${ids.student}/programs/${ids.pursuit}/appointments/${scheduleId}/receipts/${scheduleId}/`;
    const mismatch = await post(page, compare, { ...scheduled.command, message: 'Fictional changed wording.' }, staff);
    expect(mismatch.status()).toBe(409);
    expect(mismatch.headers()['cache-control']).toContain('no-store');
    expect(await mismatch.text()).not.toContain(scheduled.command.message);
    const original = await page.request.get(compare, { headers: { ...staff, Accept: 'application/json' } });
    expect(original.status()).toBe(200);
    expect(await original.json()).toMatchObject(scheduled.receipt);
    await page.request.post('/fixture/advance/?phase=withdrawal'); await page.clock.setFixedTime(new Date('2026-08-20T17:00:00Z'));
    await open(); const accepted = [scheduled];
    for (const [label, reason] of [
        ['Record no-show', 'Fictional initial missed appointment observation.'],
        ['Correct attendance to held', 'Fictional verified attendance correction to held.'],
        ['Correct attendance to no-show', 'Fictional further evidence correcting attendance to no-show.'],
    ]) {
        await page.getByRole('button', { name: label, exact: true }).click(); await wording.fill(reason);
        const saved = await lose(page, '**/sis/students/*/programs/*/appointments/act/');
        await page.getByRole('button', { name: 'Save appointment change', exact: true }).click(); await recoverAppointmentByReceipt(page, saved); accepted.push(saved);
        if (label === 'Record no-show') await page.getByRole('button', { name: 'Finished appointments', exact: true }).click();
    }
    await open(); await page.getByRole('button', { name: 'Finished appointments', exact: true }).click();
    await page.getByText('Find a saved appointment action', { exact: true }).press('Enter');
    await page.getByLabel('Appointment identifier', { exact: true }).fill(scheduled.command.appointment_id);
    await page.getByLabel('Appointment action reference', { exact: true }).fill(accepted[2].command.operation_id);
    await page.getByRole('button', { name: 'Check saved appointment action', exact: true }).press('Enter');
    const proof = page.getByRole('region', { name: 'Original appointment action', exact: true });
    await expect(proof).toContainText('Held');
    await expect(proof).not.toContainText('Fictional verified attendance correction');
    const compareStatus = proof.getByRole('button', { name: 'Check current appointment', exact: true });
    const response = page.waitForResponse('**/receipts/*/?compare=1');
    await compareStatus.press('Enter');
    const latest = await response;
    expect(latest.headers()['cache-control']).toContain('no-store');
    expect(JSON.stringify(await latest.json())).not.toMatch(/message|reason|actor_id|host_user_id|booking_policy/);
    const comparison = page.getByRole('region', { name: 'Current appointment status' });
    await expect(comparison.getByRole('heading')).toBeFocused();
    await expect(comparison).toContainText('The appointment changed after this action.');
    await expect(comparison).toContainText('No-show');
    await expect(proof).toContainText('Held');
    await expect(drawer(page).locator('article')).toContainText('No-show');
    await page.getByRole('button', { name: 'Correct attendance to held', exact: true }).click(); await wording.fill('Fictional unfinished correction after duty revocation.');
    const privacy = drawer(page).getByRole('region', { name: 'Student directory privacy' });
    await expect(privacy).toContainText('Fictional Browser Student');
    await privacy.getByRole('button', { name: 'Refresh privacy status' }).click();
    await expect(privacy).toContainText('Fictional Browser Student');
    await expect(wording).toHaveValue('Fictional unfinished correction after duty revocation.');
    expect((await page.request.post('/fixture/appointment-correction-authority/')).status()).toBe(200);
    const correctionReceipt = `/sis/students/${ids.student}/programs/${ids.pursuit}/appointments/${scheduled.command.appointment_id}/receipts/${accepted[2].command.operation_id}/`;
    expect((await page.request.get(correctionReceipt, { headers: { ...staff, Accept: 'application/json' } })).status()).toBe(403);
    await page.getByRole('button', { name: 'Save appointment change', exact: true }).click();
    await expect(drawer(page)).toContainText('Appointment access is unavailable'); await expect(wording).toHaveCount(0);
    await expect(drawer(page)).not.toContainText('Fictional Browser Student');
    await expect(drawer(page).getByRole('button', { name: 'Back to programs', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(assigned);
    expect((await page.request.post('/fixture/appointment-correction-authority/?restore=1')).status()).toBe(200);
    await open(); await page.getByRole('button', { name: 'Finished appointments', exact: true }).click();
    await page.getByRole('button', { name: 'Correct attendance to held', exact: true }).click(); await wording.fill('Fictional stale correction retained for comparison.');
    const base = `/sis/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    const current = (await (await post(page, base + 'list/', { appointment_id: scheduled.command.appointment_id }, staff)).json()).items[0];
    const competing = { appointment_id: current.id, operation_id: current.new_operation, version: current.version, action: 'correct_held', message: 'Fictional competing verified held correction.' };
    expect((await post(page, base + 'act/', competing, staff)).status()).toBe(200);
    await page.getByRole('button', { name: 'Save appointment change', exact: true }).click(); await expect(drawer(page)).toContainText('Your draft is retained');
    await page.getByRole('button', { name: 'Refresh appointments', exact: true }).click();
    await expect(wording).toHaveValue('Fictional stale correction retained for comparison.');
    await expect(page.getByRole('button', { name: 'Save appointment change', exact: true })).toBeDisabled();
    page.once('dialog', dialog => dialog.accept()); await page.getByRole('button', { name: 'Keep appointment unchanged', exact: true }).click();
    await page.getByText('Appointment changes', { exact: true }).click();
    await expect(drawer(page)).toContainText('Fictional initial missed appointment observation.'); await expect(drawer(page)).toContainText(competing.message);
    for (const original of accepted) expect((await post(page, base + (original.command.action ? 'act/' : 'schedule/'), original.command, staff)).status()).toBe(200);
    const final = (await (await post(page, base + 'list/', { appointment_id: current.id }, staff)).json()).items[0];
    expect(final.status).toBe('held'); expect(final.version).toBe(4); expect(final.time).toEqual(current.time);
    expect((await post(page, `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/act/`, competing)).status()).toBe(403);
    expect((await post(page, base + 'act/', competing, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    await page.setExtraHTTPHeaders({}); await page.goto('/portal/timetable/');
    await page.getByLabel('Advising date', { exact: true }).fill('2026-08-12');
    await page.getByRole('button', { name: 'Refresh appointment calendar', exact: true }).click();
    await page.getByRole('button', { name: /^View appointment ·/ }).click();
    await expect(page.locator('main')).toContainText(competing.message);
    await expect(page.getByRole('button', { name: 'Correct attendance to no-show', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(assigned);
});

test('an accepted owner booking survives offer closure and later cancellation during recovery without changing registration or charges', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page);
    const base = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    const booked = await book(page, true, async original => {
        const windowBase = `/sis/advising-availability/${ids.advisor_person}/`;
        const windows = (await (await post(page, windowBase + 'list/', {}, staff)).json()).items;
        const offered = windows.find(item => item.id === original.command.window_id);
        expect(offered.status).toBe('open');
        expect((await post(page, windowBase + 'close/', { window_id: offered.id, version: offered.version, message: 'Fictional office closes the original offer after accepted booking.' }, staff)).status()).toBe(200);
        const current = (await (await post(page, base + 'list/', { appointment_id: original.command.appointment_id })).json()).items[0];
        expect(current.status).toBe('scheduled');
        const cancellation = { appointment_id: current.id, operation_id: current.new_operation, version: current.version, action: 'cancel', message: 'Fictional owner cancellation in a second authorized window.' };
        expect((await post(page, base + 'act/', cancellation)).status()).toBe(200);
        expect(await facts(page)).toEqual(assigned);
    }, 'Cancelled', base);
    const reads = [];
    const appointmentList = '**' + base + 'list/';
    await page.route(appointmentList, async route => {
        const query = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (query.finished) {
            reads.push(query);
            if (reads.length === 1) return route.abort('failed');
        }
        await route.continue();
    });
    const finished = page.getByRole('button', { name: 'Finished appointments', exact: true });
    await expect(finished).toBeEnabled();
    await finished.press('Enter');
    await expect(page.locator('.advising-appointments').getByRole('alert')).toBeFocused();
    await page.getByRole('button', { name: 'Retry appointment page', exact: true }).press('Enter');
    await expect(page.locator('main')).toContainText('Fictional owner cancellation in a second authorized window.');
    expect(reads).toEqual([{ finished: true, after: null }, { finished: true, after: null }]);
    await page.unroute(appointmentList);
    expect((await post(page, base + 'book/', booked.command)).status()).toBe(200);
    const current = (await (await post(page, base + 'list/', { appointment_id: booked.command.appointment_id })).json()).items[0];
    expect(current.status).toBe('cancelled'); expect(current.version).toBe(1);
    expect((await post(page, base + 'book/', booked.command, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect((await post(page, base + 'book/', booked.command, { 'X-CSRF-Token': '' })).status()).toBe(403);
    await ownerAppointments(page);
    await page.getByRole('button',{name:'Find your saved advising booking',exact:true}).click();
    const reference = page.getByRole('textbox',{name:'Advising booking reference',exact:true});
    await expect(reference).toBeFocused();
    await reference.fill('00000000000000000000000001');await reference.press('Enter');
    await expect(page.locator('.advising-booking').getByRole('alert')).toContainText('Could not read a saved advising booking');
    await reference.fill(booked.command.appointment_id);await reference.press('Enter');
    await expect(page.getByRole('heading',{name:'Saved advising booking',exact:true})).toBeFocused();
    await expect(page.getByRole('region',{name:'Saved advising booking',exact:true})).not.toContainText('Fictional owner cancellation');
    await page.addStyleTag({content:'html {font-size:200%}'});
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    const scan = await new AxeBuilder({page}).include('main').withTags(['wcag2a','wcag2aa','wcag21aa','wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    await page.getByRole('button',{name:'Read current booked appointment',exact:true}).click();
    await expect(page.getByRole('region',{name:'Current booked appointment',exact:true})).toContainText('Cancelled');
    const receipt = await page.request.get(base + `booking-receipts/${booked.command.appointment_id}/`,{headers:{Accept:'application/json'}});
    expect(receipt.status()).toBe(200);expect(receipt.headers()['cache-control']).toContain('no-store');
    expect(receipt.headers()['phpdebugbar-id']).toBeUndefined();
    const outsider = await page.request.get(base + `booking-receipts/${booked.command.appointment_id}/`,
        {headers:{'X-Fictional-Outsider':'1',Accept:'application/json'}});
    expect(outsider.status()).toBe(403);
    expect(await facts(page)).toEqual(assigned);
});

test('an actually occupied offered time refuses stale owner confirmation and requires a fresh explicit booking', async ({ page }) => {
    const { ids, assigned } = await setup(page);
    await ownerAppointments(page); await page.getByRole('button', { name: 'Book an available time', exact: true }).click();
    await page.getByLabel('Availability date', { exact: true }).fill('2026-08-11'); await page.getByRole('button', { name: 'Find availability', exact: true }).click();
    const gridResponse = page.waitForResponse(response => response.url().includes('/available-times/') && response.request().postData()?.includes('window_id'));
    await page.getByRole('button', { name: 'View available times', exact: true }).click(); const grid = await (await gridResponse).json();
    await page.getByRole('button', { name: 'Choose this time · 13:00 – 13:30', exact: true }).click();
    const base = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    const competingGrid = await (await post(page, base + 'available-times/', { window_id: grid.window.id })).json();
    const competing = { appointment_id: competingGrid.new_id, window_id: grid.window.id, window_version: grid.window.version, start: '2026-08-11T13:00' };
    expect((await post(page, base + 'book/', competing)).status()).toBe(200);
    await page.getByRole('button', { name: 'Confirm booking', exact: true }).click(); await expect(page.locator('.advising-booking')).toContainText('This booking changed or was refused.');
    await expect(page.getByRole('button', { name: 'Confirm booking', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Keep choosing', exact: true }).click(); await expect(page.getByRole('button', { name: 'Choose this time · 13:00 – 13:30', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Choose this time · 13:30 – 14:00', exact: true }).click();
    const saved = await lose(page, '**/portal/api/students/*/programs/*/appointments/book/');
    await page.getByRole('button', { name: 'Confirm booking', exact: true }).click(); await recoverBooking(page, saved);
    expect(saved.command.appointment_id).not.toBe(grid.new_id); expect(saved.command.start).toBe('2026-08-11T13:30');
    await expect(page.getByRole('region', { name: 'Current booked appointment', exact: true })).toContainText('13:30');
    const current = (await (await post(page, base + 'list/', {})).json()).items;
    expect(current).toHaveLength(2); expect(new Set(current.map(item => item.id)).size).toBe(2);
    expect((await post(page, base + 'book/', competing)).status()).toBe(200); expect((await post(page, base + 'book/', saved.command)).status()).toBe(200);
    expect(await facts(page)).toEqual(assigned);
});

test('dated offer creation and closure recover original commands while a genuine owner booking and charged registration remain unchanged', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page);
    await availabilityOffice(page); await page.getByRole('button', { name: 'Add availability', exact: true }).click();
    await page.getByLabel('Availability starts at', { exact: true }).fill('2026-08-11T15:00');
    await page.getByLabel('Availability ends at', { exact: true }).fill('2026-08-11T16:00');
    await page.getByLabel('Minutes per appointment', { exact: true }).fill('20');
    await page.getByLabel('Meeting instructions visible to students', { exact: true }).fill('Fictional additional dated offer after registration.');
    const created = await lose(page, '**/sis/advising-availability/*/create/');
    await page.getByRole('button', { name: 'Save availability', exact: true }).click(); await recoverAvailability(page, created);
    expect(await facts(page)).toEqual(assigned);
    const booking = await book(page);
    await availabilityOffice(page);
    const original = page.locator(`[data-availability-id="${booking.command.window_id}"]`);
    await original.getByText('Close availability', { exact: true }).click();
    await original.getByLabel('Reason for closing availability', { exact: true }).fill('Fictional closure of a booked offer preserves the appointment.');
    const closed = await lose(page, '**/sis/advising-availability/*/close/');
    await original.getByRole('button', { name: 'Confirm closure', exact: true }).click(); await recoverAvailability(page, closed);
    await page.getByRole('button', { name: 'Finished availability', exact: true }).click();
    await expect(drawer(page)).toContainText('Fictional closure of a booked offer preserves the appointment.');
    const base = `/sis/advising-availability/${ids.advisor_person}/`;
    expect((await post(page, base + 'create/', created.command, staff)).status()).toBe(200);
    expect((await post(page, base + 'close/', closed.command, staff)).status()).toBe(200);
    const finished = (await (await post(page, base + 'list/', { finished: true }, staff)).json()).items;
    expect(finished.find(item => item.id === booking.command.window_id)).toMatchObject({ status: 'closed', version: 1 });
    const open = (await (await post(page, base + 'list/', {}, staff)).json()).items;
    expect(open.filter(item => item.id === created.command.window_id)).toHaveLength(1);
    const appointmentBase = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    expect((await post(page, appointmentBase + 'book/', booking.command)).status()).toBe(200);
    const current = (await (await post(page, appointmentBase + 'list/', { appointment_id: booking.command.appointment_id })).json()).items[0];
    expect(current.status).toBe('scheduled'); expect(current.version).toBe(0);
    expect((await post(page, base + 'create/', created.command)).status()).toBe(403);
    expect((await post(page, base + 'close/', closed.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    await page.setExtraHTTPHeaders({}); await page.goto('/portal/timetable/');
    await page.getByLabel('Advising date', { exact: true }).fill('2026-08-11'); await page.getByRole('button', { name: 'Refresh appointment calendar', exact: true }).click();
    await page.getByRole('button', { name: /^View appointment ·/ }).click(); await expect(page.locator('main')).toContainText('Fictional advising room 101.');
    expect(await facts(page)).toEqual(assigned);
});

test('revoked dated-offer authority clears an unfinished draft and a competing closure retains the obsolete reason without changing appointments', async ({ page }) => {
    const { ids, assigned } = await setup(page);
    await availabilityOffice(page); await page.getByRole('button', { name: 'Add availability', exact: true }).click();
    await page.getByLabel('Availability starts at', { exact: true }).fill('2026-08-11T15:00'); await page.getByLabel('Availability ends at', { exact: true }).fill('2026-08-11T16:00');
    await page.getByLabel('Meeting instructions visible to students', { exact: true }).fill('Fictional unfinished offer after duty revocation.');
    expect((await page.request.post('/fixture/availability-authority/')).status()).toBe(200);
    await page.getByRole('button', { name: 'Save availability', exact: true }).click(); await expect(drawer(page)).toContainText('availability access is unavailable');
    await expect(page.getByLabel('Meeting instructions visible to students', { exact: true })).toHaveCount(0); expect(await facts(page)).toEqual(assigned);
    expect((await page.request.post('/fixture/availability-authority/?restore=1')).status()).toBe(200);
    await availabilityOffice(page); await page.getByText('Close availability', { exact: true }).click();
    await page.getByLabel('Reason for closing availability', { exact: true }).fill('Fictional obsolete unsent closure reason.');
    const base = `/sis/advising-availability/${ids.advisor_person}/`;
    const source = (await (await post(page, base + 'list/', {}, staff)).json()).items[0];
    const competing = { window_id: source.id, version: source.version, message: 'Fictional competing office closure.' };
    expect((await post(page, base + 'close/', competing, staff)).status()).toBe(200);
    await page.getByRole('button', { name: 'Confirm closure', exact: true }).click(); await expect(drawer(page)).toContainText('Your draft is retained');
    await page.getByRole('button', { name: 'Refresh availability', exact: true }).click();
    await expect(page.getByLabel('Unsent availability closure reason', { exact: true })).toHaveValue('Fictional obsolete unsent closure reason.');
    await expect(page.getByRole('button', { name: 'Confirm closure', exact: true })).toHaveCount(0);
    page.once('dialog', dialog => dialog.accept()); await page.getByRole('button', { name: 'Discard availability draft', exact: true }).click();
    await page.getByRole('button', { name: 'Finished availability', exact: true }).click(); await expect(drawer(page)).toContainText(competing.message);
    expect((await post(page, base + 'close/', competing, staff)).status()).toBe(200);
    const final = (await (await post(page, base + 'list/', { finished: true }, staff)).json()).items[0]; expect(final.status).toBe('closed'); expect(final.version).toBe(1);
    expect(await facts(page)).toEqual(assigned);
});

async function recurringOffice(page) {
    await availabilityOffice(page); await page.getByRole('button', { name: 'Recurring availability', exact: true }).click();
}
async function recurringOfferDraft(page) {
    await page.getByRole('button', { name: 'Add recurring availability', exact: true }).click();
    await page.getByLabel('First pattern date', { exact: true }).fill('2026-08-11'); await page.getByLabel('Last pattern date', { exact: true }).fill('2026-08-25');
    await page.getByLabel('Daily availability starts at', { exact: true }).fill('10:00'); await page.getByLabel('Daily availability ends at', { exact: true }).fill('11:00');
    await page.getByLabel('Tuesday', { exact: true }).check(); await page.getByLabel('Skipped availability dates', { exact: true }).fill('2026-08-18');
    await page.getByLabel('Meeting instructions visible to students', { exact: true }).fill('\u00a0Fictional reviewed recurring résumé – 行.\u00a0');
    await page.getByRole('button', { name: 'Review dated windows', exact: true }).click();
}
async function recoverRecurring(page, original) {
    const pattern = '**/advising-availability/*/series-view/';
    await page.route(pattern, route => route.fulfill({ status: 409, json: { error: 'Fictional required current recurring-offer interruption.' } }));
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await retry.click();
    await expect(page.locator('.advising-recurring')).toContainText('action was saved'); await expect(retry).toBeEnabled();
    await page.unroute(pattern); await retry.press('Enter'); await expect(retry).toBeHidden(); await page.unroute(original.pattern);
}

test('reviewed recurring offers and remaining closure recover original proofs while individual closures and genuine student bookings survive', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page); await recurringOffice(page); await recurringOfferDraft(page);
    const created = await lose(page, '**/sis/advising-availability/*/create-series/');
    await page.getByRole('button', { name: 'Confirm recurring offer', exact: true }).click(); await recoverRecurring(page, created);
    expect(created.command.window_ids).toHaveLength(2); expect(created.command.excluded_dates).toEqual(['2026-08-18']);
    const base = `/sis/advising-availability/${ids.advisor_person}/`;
    const priorClosure = { window_id: created.command.window_ids[1], version: 0, message: 'Fictional individual closure retained separately from the series outcome.' };
    expect((await post(page, base + 'close/', priorClosure, staff)).status()).toBe(200);
    await ownerAppointments(page); await page.getByRole('button', { name: 'Book an available time', exact: true }).click();
    await page.getByLabel('Availability date', { exact: true }).fill('2026-08-11'); await page.getByRole('button', { name: 'Find availability', exact: true }).click();
    await page.locator('.advising-booking article').filter({ hasText: '2026-08-11 10:00' }).getByRole('button', { name: 'View available times', exact: true }).click();
    await page.getByRole('button', { name: 'Choose this time · 10:00 – 10:30', exact: true }).click();
    const booking = await lose(page, '**/portal/api/students/*/programs/*/appointments/book/');
    await page.getByRole('button', { name: 'Confirm booking', exact: true }).click(); await recoverBooking(page, booking);
    await page.getByRole('button', { name: 'Back to appointments', exact: true }).click(); await expect(page.locator('main')).toContainText('2026-08-11 10:00');
    await recurringOffice(page); await page.getByRole('button', { name: 'View recurring offer', exact: true }).click();
    await page.getByLabel('Reason for closing availability', { exact: true }).fill('Fictional reasoned closure of the remaining booked window.');
    await page.getByRole('button', { name: 'Review remaining-window closure', exact: true }).click();
    await expect(page.locator('.advising-recurring .list-group-item')).toHaveCount(1);
    const closed = await lose(page, '**/sis/advising-availability/*/close-series/');
    await page.getByRole('button', { name: 'Close listed windows', exact: true }).click(); await recoverRecurring(page, closed);
    expect(closed.command.window_ids).toEqual([created.command.window_ids[0]]);
    expect((await post(page, base + 'create-series/', created.command, staff)).status()).toBe(200); expect((await post(page, base + 'close-series/', closed.command, staff)).status()).toBe(200);
    const final = await (await post(page, base + 'series-view/', { series_id: created.command.series_id }, staff)).json();
    expect(final.series.status).toBe('closed'); expect(final.series.version).toBe(1); expect(final.remaining_ids).toEqual([]);
    expect(final.windows[1].close_reason).toBe(priorClosure.message); expect(final.windows[0].close_reason).toBe(closed.command.message);
    const appointmentBase = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    expect((await post(page, appointmentBase + 'book/', booking.command)).status()).toBe(200);
    const appointment = (await (await post(page, appointmentBase + 'list/', { appointment_id: booking.command.appointment_id })).json()).items[0];
    expect(appointment.status).toBe('scheduled'); expect(appointment.message).toBe(created.command.message); expect(appointment.version).toBe(0);
    expect((await post(page, base + 'create-series/', created.command)).status()).toBe(403);
    expect((await post(page, base + 'close-series/', closed.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await facts(page)).toEqual(assigned);
});

test('revoked recurring authority clears reviewed work and a changed remaining set requires fresh reason-preserving closure review', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page); await recurringOffice(page); await recurringOfferDraft(page);
    expect((await page.request.post('/fixture/availability-authority/')).status()).toBe(200);
    await page.getByRole('button', { name: 'Confirm recurring offer', exact: true }).click(); await expect(drawer(page)).toContainText('availability access is unavailable');
    await expect(page.locator('.advising-recurring')).toHaveCount(0); expect(await facts(page)).toEqual(assigned);
    expect((await page.request.post('/fixture/availability-authority/?restore=1')).status()).toBe(200);
    await recurringOffice(page); await recurringOfferDraft(page);
    const created = await lose(page, '**/sis/advising-availability/*/create-series/');
    await page.getByRole('button', { name: 'Confirm recurring offer', exact: true }).click(); await recoverRecurring(page, created);
    await page.getByLabel('Reason for closing availability', { exact: true }).fill('Fictional retained closure after the remaining set changes.');
    await page.getByRole('button', { name: 'Review remaining-window closure', exact: true }).click();
    const base = `/sis/advising-availability/${ids.advisor_person}/`;
    const competing = { window_id: created.command.window_ids[1], version: 0, message: 'Fictional competing individual closure before series confirmation.' };
    expect((await post(page, base + 'close/', competing, staff)).status()).toBe(200);
    await page.getByRole('button', { name: 'Close listed windows', exact: true }).click(); await expect(drawer(page)).toContainText('This recurring action changed or was refused.');
    await expect(page.getByRole('button', { name: 'Close listed windows', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Keep editing', exact: true }).click();
    await expect(page.getByLabel('Reason for closing availability', { exact: true })).toHaveValue('Fictional retained closure after the remaining set changes.'); await expect(drawer(page)).toContainText(competing.message);
    await page.getByRole('button', { name: 'Review remaining-window closure', exact: true }).click(); await expect(page.locator('.advising-recurring .list-group-item')).toHaveCount(1);
    const closed = await lose(page, '**/sis/advising-availability/*/close-series/');
    await page.getByRole('button', { name: 'Close listed windows', exact: true }).click(); await recoverRecurring(page, closed);
    expect(closed.command.window_ids).toEqual([created.command.window_ids[0]]);
    expect((await post(page, base + 'create-series/', created.command, staff)).status()).toBe(200); expect((await post(page, base + 'close-series/', closed.command, staff)).status()).toBe(200);
    const final = await (await post(page, base + 'series-view/', { series_id: created.command.series_id }, staff)).json();
    expect(final.remaining_ids).toEqual([]); expect(final.series.version).toBe(1); expect(final.windows[1].close_reason).toBe(competing.message); expect(final.windows[0].close_reason).toBe(closed.command.message);
    expect(await facts(page)).toEqual(assigned);
});

async function bookingPolicyOffice(page) {
    await page.setExtraHTTPHeaders(staff); await page.goto('/admin/workspace/students/'); await workspaceTool(page, 'Appointment booking policy');
    await expect(page.getByLabel('Maximum active appointments per program pursuit', { exact: true })).toBeVisible();
}
async function recoverBookingPolicy(page, original) {
    const pattern = '**/sis/advising-booking-policy/view/';
    await page.route(pattern, route => route.fulfill({ status: 409, json: { error: 'Fictional required current booking-policy interruption.' } }));
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await retry.click();
    await expect(page.locator('.advising-booking-policy')).toContainText('change was accepted'); await expect(retry).toBeEnabled();
    await page.unroute(pattern); await retry.press('Enter'); await expect(retry).toBeHidden(); await page.unroute(original.pattern);
}

test('check a saved booking policy after a lost reply and open its reference in a new tab', async ({ page }) => {
    test.setTimeout(90000);
    const { assigned } = await setup(page);
    await page.request.post('/fixture/booking-policy-authority/?restore=1');
    await bookingPolicyOffice(page);
    const maximum = 'Maximum active appointments per program pursuit';
    const reason = 'Reason for this policy change';
    await page.getByLabel(maximum, { exact: true }).fill('3');
    await page.getByLabel(reason, { exact: true }).fill('Fictional private original booking policy.');
    await page.getByRole('button', { name: 'Review booking policy', exact: true }).click();
    const lost = await lose(page, '**/sis/advising-booking-policy/save/');
    await page.getByRole('button', { name: 'Confirm policy change', exact: true }).click();
    const check = page.getByRole('button', { name: 'Check saved booking policy change', exact: true });
    await expect(check).toBeEnabled();
    const base = '/sis/advising-booking-policy/';
    const proposal = { ...lost.command, maximum_active: 5, version: 1, reason: 'Fictional later booking policy.' };
    const review = await (await post(page, base + 'review/', proposal, staff)).json();
    const save = await post(page, base + 'save/', {
        ...review.rules, id: review.id, version: review.version, reason: review.reason, review_token: review.review_token,
    }, staff);
    expect(save.status()).toBe(200);
    await check.press('Enter');
    const heading = page.getByRole('heading', { name: 'Saved booking policy change', exact: true });
    await expect(heading).toBeFocused();
    await expect(drawer(page)).toContainText('Original rules · Policy revision 1');
    await expect(drawer(page)).toContainText('Current rules · Policy revision 2');
    await expect(drawer(page)).not.toContainText('private original booking policy');
    const reopened = await page.context().newPage();
    await bookingPolicyOffice(reopened);
    await reopened.getByLabel(reason, { exact: true }).fill('Fictional unsent policy draft.');
    await reopened.getByRole('button', { name: 'Find a saved booking policy change', exact: true }).click();
    const reference = reopened.getByLabel('Booking policy reference', { exact: true });
    await expect(reference).toBeFocused();
    await reference.fill(lost.command.id);
    await reference.press('Enter');
    await expect(reopened.getByRole('heading', { name: 'Saved booking policy change', exact: true })).toBeFocused();
    const receipt = await post(reopened, base + 'receipt/', { id: lost.command.id }, staff);
    expect(receipt.status()).toBe(200);
    expect(receipt.headers()['cache-control']).toContain('no-store');
    expect(await receipt.json()).toMatchObject({ publication_id: lost.command.id, rules: { maximum_active: 3 },
        current: { publication_id: review.id, rules: { maximum_active: 5 } } });
    const scan = await new AxeBuilder({ page: reopened }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    await reopened.getByRole('button', { name: 'Back to booking policy', exact: true }).click();
    await expect(reopened.getByLabel(reason, { exact: true })).toHaveValue('Fictional unsent policy draft.');
    expect(await facts(page)).toEqual(assigned);
});

test('reviewed booking limits recover the original policy proof while later restrictions preserve a genuine owner booking and charged registration', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page);
    expect((await page.request.post('/fixture/booking-policy-authority/?restore=1')).status()).toBe(200);
    await bookingPolicyOffice(page);
    await page.getByLabel('Maximum active appointments per program pursuit', { exact: true }).fill('3');
    await page.getByLabel('Minimum advance notice in minutes', { exact: true }).fill('60'); await page.getByLabel('Booking horizon in calendar days', { exact: true }).fill('30');
    await page.getByLabel('Published student class overlaps', { exact: true }).selectOption('block'); await page.getByLabel('Published advisor teaching overlaps', { exact: true }).selectOption('block');
    const reason = '\u00a0Fictional reviewed booking limits – résumé 行.\u00a0';
    await page.getByLabel('Reason for this policy change', { exact: true }).fill(reason); await page.getByRole('button', { name: 'Review booking policy', exact: true }).click();
    const saved = await lose(page, '**/sis/advising-booking-policy/save/'); await page.getByRole('button', { name: 'Confirm policy change', exact: true }).click(); await recoverBookingPolicy(page, saved);
    expect(saved.command.reason).toBe(reason); expect(await facts(page)).toEqual(assigned);
    const booking = await book(page);
    const appointmentBase = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    const booked = (await (await post(page, appointmentBase + 'list/', { appointment_id: booking.command.appointment_id })).json()).items[0];
    expect(booked.changes[0].booking_policy).toMatchObject({ publication_id: saved.command.id, revision: 1, rules: { maximum_active: 3, notice_minutes: 60, horizon_days: 30, student_class_mode: 'block', advisor_teaching_mode: 'block' } });
    await bookingPolicyOffice(page); await page.getByLabel('Maximum active appointments per program pursuit', { exact: true }).fill('1');
    await page.getByLabel('Minimum advance notice in minutes', { exact: true }).fill('0'); await page.getByLabel('Booking horizon in calendar days', { exact: true }).fill('1');
    await page.getByLabel('Reason for this policy change', { exact: true }).fill('Fictional later policy restricts fresh times and active capacity.');
    await page.getByRole('button', { name: 'Review booking policy', exact: true }).click(); await page.getByRole('button', { name: 'Confirm policy change', exact: true }).click(); await expect(drawer(page)).toContainText('Your policy change was accepted.');
    const base = '/sis/advising-booking-policy/';
    expect((await post(page, base + 'save/', saved.command, staff)).status()).toBe(200);
    const latest = await (await post(page, base + 'view/', {}, staff)).json(); expect(latest.current.revision).toBe(2); expect(latest.current.rules.maximum_active).toBe(1);
    expect((await post(page, appointmentBase + 'book/', booking.command)).status()).toBe(200);
    const original = (await (await post(page, appointmentBase + 'list/', { appointment_id: booking.command.appointment_id })).json()).items[0];
    expect(original.status).toBe('scheduled'); expect(original.changes[0].booking_policy).toEqual(booked.changes[0].booking_policy);
    const offer = await (await post(page, appointmentBase + 'available-times/', { window_id: booking.command.window_id })).json(); expect(offer.capacity_reached).toBe(true);
    const refused = await post(page, appointmentBase + 'book/', { appointment_id: offer.new_id, window_id: booking.command.window_id, window_version: 0, start: '2026-08-11T13:30' }); expect(refused.status()).toBe(422);
    await page.getByRole('button', { name: 'Booking policy history', exact: true }).click(); await expect(drawer(page)).toContainText(reason);
    const history = await (await post(page, base + 'history/', {}, staff)).json(); expect(history.items).toHaveLength(2); expect(history.items[1].reason).toBe(reason);
    expect((await post(page, base + 'view/', {})).status()).toBe(403); expect((await post(page, base + 'save/', saved.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await facts(page)).toEqual(assigned);
});

test('revoked policy authority and a genuine competing publication require a fresh reason-preserving policy review before student booking', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page); expect((await page.request.post('/fixture/booking-policy-authority/?restore=1')).status()).toBe(200);
    await bookingPolicyOffice(page); await page.getByLabel('Maximum active appointments per program pursuit', { exact: true }).fill('2');
    await page.getByLabel('Reason for this policy change', { exact: true }).fill('Fictional unfinished policy after authority revocation.'); await page.getByRole('button', { name: 'Review booking policy', exact: true }).click();
    expect((await page.request.post('/fixture/booking-policy-authority/')).status()).toBe(200); await page.getByRole('button', { name: 'Confirm policy change', exact: true }).click();
    await expect(drawer(page)).toContainText('Booking policy access is unavailable.'); await expect(page.locator('[data-policy-confirm]')).toHaveCount(0); expect(await facts(page)).toEqual(assigned);
    expect((await page.request.post('/fixture/booking-policy-authority/?restore=1')).status()).toBe(200); await bookingPolicyOffice(page);
    const reason = 'Fictional retained policy reason after competing publication.';
    await page.getByLabel('Maximum active appointments per program pursuit', { exact: true }).fill('2'); await page.getByLabel('Reason for this policy change', { exact: true }).fill(reason); await page.getByRole('button', { name: 'Review booking policy', exact: true }).click();
    const base = '/sis/advising-booking-policy/';
    const competingReview = await (await post(page, base + 'review/', { maximum_active: 5, notice_minutes: 0, horizon_days: 120, student_class_mode: 'allow', advisor_teaching_mode: 'block', reason: 'Fictional competing authorized booking policy.', version: 0 }, staff)).json();
    const competing = { id: competingReview.id, version: competingReview.version, ...competingReview.rules, reason: competingReview.reason, review_token: competingReview.review_token };
    expect((await post(page, base + 'save/', competing, staff)).status()).toBe(200);
    let stale;
    await page.route('**/sis/advising-booking-policy/save/', route => { stale = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')); return route.continue(); });
    await page.getByRole('button', { name: 'Confirm policy change', exact: true }).click(); await expect(drawer(page)).toContainText('Your draft is retained'); await page.unroute('**/sis/advising-booking-policy/save/');
    await expect(page.getByRole('button', { name: 'Confirm policy change', exact: true })).toBeDisabled(); await page.getByRole('button', { name: 'Keep editing', exact: true }).click();
    await expect(page.getByLabel('Maximum active appointments per program pursuit', { exact: true })).toHaveValue('2'); await expect(page.getByLabel('Reason for this policy change', { exact: true })).toHaveValue(reason);
    await expect(page.getByRole('complementary', { name: 'Current rules', exact: true })).toContainText('5');
    await page.getByRole('button', { name: 'Review booking policy', exact: true }).click(); const saved = await lose(page, '**/sis/advising-booking-policy/save/');
    await page.getByRole('button', { name: 'Confirm policy change', exact: true }).click(); await recoverBookingPolicy(page, saved); expect(saved.command.version).toBe(1); expect(saved.command.id).not.toBe(stale.id);
    const booking = await book(page); expect((await post(page, base + 'save/', competing, staff)).status()).toBe(200); expect((await post(page, base + 'save/', stale, staff)).status()).toBe(409);
    const latest = await (await post(page, base + 'view/', {}, staff)).json(); expect(latest.current.revision).toBe(2); expect(latest.current.rules.maximum_active).toBe(2);
    const appointment = (await (await post(page, `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/list/`, { appointment_id: booking.command.appointment_id })).json()).items[0];
    expect(appointment.changes[0].booking_policy.publication_id).toBe(saved.command.id); expect(appointment.status).toBe('scheduled'); expect(await facts(page)).toEqual(assigned);
});

async function advisingCalendarDownload(page) {
    const response = page.waitForResponse(result => result.url().endsWith('/advising-appointments/export/'));
    const arrival = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Download advising calendar (.ics)', exact: true }).click();
    const [reply, download] = await Promise.all([response, arrival]);
    expect(reply.status()).toBe(200); expect(reply.headers()['cache-control']).toContain('no-store');
    expect(reply.headers()['phpdebugbar-id']).toBeUndefined(); expect(reply.request().headers()['x-csrf-token']).toBeTruthy();
    const file = await require('node:fs/promises').readFile(await download.path(), 'utf8');
    expect(file).toBe((await reply.json()).calendar); expect(download.suggestedFilename()).toBe('my-advising-appointments.ics');
    const plain = file.replaceAll('\r\n ', '');
    expect(plain).toContain('CLASS:PRIVATE'); expect(plain).toContain('SUMMARY:Advising appointment');
    expect(plain).not.toMatch(/Fictional|ATTENDEE:|METHOD:|student_id|pursuit_id|BEGIN:VALARM/);
    expect(plain).toContain('LOCATION:\r\n'); expect(plain).toContain('DESCRIPTION:This calendar is a snapshot. Check My timetable for appointment changes.');
    const { revision, ...query } = JSON.parse(new URLSearchParams(reply.request().postData()).get('_workspace_json'));
    expect(revision).toMatch(/^[a-f0-9]{64}$/);
    return { file: plain, query, revision };
}

test('private advising calendar returns recover the exact period and export a genuine cancellation without changing charged registration', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page); const booking = await book(page);
    const base = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    await page.goto('/portal/timetable/');
    const calendar = page.locator('.advising-appointment-calendar');
    const selected = page.getByRole('button', { name: 'View appointment · Fictional Assigned Advisor', exact: true });
    await expect(selected).toBeVisible();
    await page.getByLabel('Appointment calendar view', { exact: true }).selectOption('month');
    await page.getByLabel('Show cancelled appointments', { exact: true }).check();
    await page.getByRole('button', { name: 'Refresh appointment calendar', exact: true }).click();
    const before = await advisingCalendarDownload(page);
    expect(before.query).toEqual({ date: '2026-08-01', view: 'month', include_cancelled: true });
    expect(before.file).toContain('STATUS:CONFIRMED');
    const stalePage = await page.context().newPage();
    await stalePage.goto('/portal/timetable/');
    const staleCalendar = stalePage.locator('.advising-appointment-calendar');
    await expect(staleCalendar.getByRole('button', { name: /View appointment · Fictional Assigned Advisor/ })).toBeVisible();
    await selected.click(); await expect(calendar).toContainText('Fictional advising room 101.');
    await page.getByRole('button', { name: 'Cancel appointment', exact: true }).click();
    await page.getByLabel('Appointment details or reason visible to the student', { exact: true }).fill('Fictional calendar cancellation after reviewing the booked time.');
    const cancelled = await lose(page, '**/portal/api/students/*/programs/*/appointments/act/');
    await page.getByRole('button', { name: 'Save appointment change', exact: true }).click(); await recoverAppointment(page, cancelled);
    const exportPath = '/portal/api/advising-appointments/export/';
    const stale = await post(page, exportPath, { ...before.query, revision: before.revision });
    expect(stale.status()).toBe(409);
    expect(await stale.text()).not.toContain('BEGIN:VCALENDAR');
    const staleExport = staleCalendar.getByRole('button', { name: 'Download advising calendar (.ics)', exact: true });
    await staleExport.click();
    await expect(staleCalendar.getByRole('alert')).toContainText('Appointments changed.');
    await expect(staleExport).toBeHidden();
    await staleCalendar.getByRole('button', { name: 'Retry calendar read', exact: true }).press('Enter');
    await expect(staleExport).toBeEnabled();
    await expect(staleCalendar.getByRole('button', { name: /View appointment ·/ })).toHaveCount(0);
    await stalePage.close();
    const pattern = '**/portal/api/advising-appointments/calendar/';
    let failedQuery;
    await page.route(pattern, route => {
        failedQuery = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        return route.fulfill({ status: 409, json: { error: 'Fictional PRIVATE interrupted calendar source.' } });
    });
    await page.getByRole('button', { name: 'Back to appointment calendar', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry calendar read', exact: true });
    await expect(retry).toBeEnabled(); await expect(calendar).not.toContainText('Fictional calendar cancellation');
    await expect(page.getByRole('button', { name: 'Download advising calendar (.ics)', exact: true })).toBeHidden();
    await expect(calendar).not.toContainText('PRIVATE'); expect(failedQuery).toEqual(before.query);
    await page.unroute(pattern); await retry.press('Enter'); await expect(selected).toBeFocused();
    await expect(page.getByLabel('Appointment calendar view', { exact: true })).toHaveValue('month');
    await expect(page.getByLabel('Show cancelled appointments', { exact: true })).toBeChecked();
    const after = await advisingCalendarDownload(page);
    expect(after.revision).not.toBe(before.revision);
    expect(after.query).toEqual(before.query); expect(after.file).toContain('STATUS:CANCELLED'); expect(after.file).toContain('TRANSP:TRANSPARENT');
    expect(after.file.match(/^UID:(.+)\r$/m)[1]).toBe(before.file.match(/^UID:(.+)\r$/m)[1]);
    expect(Number(after.file.match(/^SEQUENCE:(\d+)\r$/m)[1])).toBeGreaterThan(Number(before.file.match(/^SEQUENCE:(\d+)\r$/m)[1]));
    const original = await post(page, base + 'book/', booking.command); expect(await original.json()).toEqual(booking.receipt);
    const receipt = await post(page, base + 'act/', cancelled.command); expect(await receipt.json()).toEqual(cancelled.receipt);
    const current = (await (await post(page, base + 'list/', { appointment_id: booking.command.appointment_id })).json()).items[0];
    expect(current.status).toBe('cancelled'); expect(current.version).toBe(1); expect(current.changes[0].message).toBe('Fictional advising room 101.');
    expect((await post(page, exportPath, { ...after.query, revision: after.revision }, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, base + 'calendar/', after.query, { 'X-Fictional-Outsider': '1' })).status()).toBe(403);
    expect(await facts(page)).toEqual(assigned);
    await page.setViewportSize({ width: 320, height: 1100 });
    expect((await new AxeBuilder({ page }).include('.advising-appointment-calendar').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await calendar.evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
});

test('ended advisor calendar scope clears an exact private selection while owner exports and original booking receipts remain separate', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page); const booking = await book(page);
    const advisorPage = await page.context().newPage(); await advisorPage.setExtraHTTPHeaders(advisor);
    await advisorPage.goto('/portal/student/advising/');
    await advisorPage.getByRole('button', { name: 'Program and degree progress', exact: true }).click();
    await advisorPage.getByRole('button', { name: 'Advising appointments', exact: true }).click();
    await advisorPage.getByRole('button', { name: 'Appointment calendar', exact: true }).click();
    await expect(advisorPage.getByRole('button', { name: 'View appointment · Fictional Assigned Advisor', exact: true })).toBeVisible();
    await student(page); await recordAction(page, 'Academic advisors');
    await page.getByText('Fictional Assigned Advisor · Primary', { exact: false }).click();
    await page.getByLabel('Ends on', { exact: true }).fill('2026-08-09');
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional advisor scope ended before calendar selection.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click(); await expect(drawer(page)).toContainText('2026-08-09');
    const ended = await facts(page);
    expect(ended).toMatchObject({ financial_digest: assigned.financial_digest, enrollment_id: assigned.enrollment_id, credit_id: assigned.credit_id,
        persons: assigned.persons, students: assigned.students, credits: assigned.credits, balance_minor: assigned.balance_minor });
    await advisorPage.getByRole('button', { name: 'View appointment · Fictional Assigned Advisor', exact: true }).click();
    await expect(advisorPage.locator('.advising-workspace')).toContainText('selected private details have been cleared');
    await expect(advisorPage.locator('.advising-workspace')).not.toContainText('Fictional advising room 101.');
    await expect(advisorPage.getByRole('button', { name: /View appointment ·/ })).toHaveCount(0); await advisorPage.close();
    const query = { date: '2026-08-11', view: 'week', include_cancelled: false };
    const scoped = `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/appointments/calendar/`;
    expect((await post(page, scoped, query, advisor)).status()).toBe(403);
    const office = await post(page, `/sis/students/${ids.student}/programs/${ids.pursuit}/appointments/calendar/`, query, staff);
    expect(office.status()).toBe(200); expect((await office.json()).items).toHaveLength(1);
    const privileged = await post(page, '/portal/api/advising-appointments/calendar/', query, staff);
    expect(privileged.status()).toBe(200); expect((await privileged.json()).items).toEqual([]);
    const outsiders = { 'X-Fictional-Outsider': '1' };
    const outsiderView = await post(page, '/portal/api/advising-appointments/calendar/', query, outsiders);
    expect(outsiderView.status()).toBe(200);
    const { revision } = await outsiderView.json();
    const outsider = await post(page, '/portal/api/advising-appointments/export/', { ...query, revision }, outsiders);
    expect(outsider.status()).toBe(200); expect((await outsider.json()).calendar).not.toContain('BEGIN:VEVENT');
    await page.setExtraHTTPHeaders({}); await page.goto('/portal/timetable/');
    await expect(page.getByRole('button', { name: 'View appointment · Fictional Assigned Advisor', exact: true })).toBeVisible();
    const owner = await advisingCalendarDownload(page); expect(owner.file).toContain('STATUS:CONFIRMED');
    const base = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    expect(await (await post(page, base + 'book/', booking.command)).json()).toEqual(booking.receipt);
    expect((await (await post(page, base + 'list/', { appointment_id: booking.command.appointment_id })).json()).items[0].version).toBe(0);
    expect(await facts(page)).toEqual(ended);
});


test('original advisor-assignment recovery preserves a later relationship correction, private history and genuine charged booking', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page, true); const booking = await book(page);
    expect((await page.request.post('/fixture/advisor-assignment-history-authority/?restore=1')).status()).toBe(200);
    await student(page); await recordAction(page, 'Academic advisors');
    await page.getByText('Fictional Assigned Advisor · Primary', { exact: false }).click();
    await page.getByLabel('Ends on', { exact: true }).fill('2026-08-12');
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional original advisor end-date proposal.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    const original = await lose(page, '**/sis/students/*/programs/*/advisors/commit/');
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry original academic decision', exact: true })).toBeEnabled();
    const base = `/sis/students/${ids.student}/programs/${ids.pursuit}/advisors/`;
    const context = await (await page.request.get(base, { headers: staff })).json();
    const laterReview = await post(page, base + 'review/', { rows: context.rows.map(({ name, ...row }) => ({ ...row, ends_on: '2026-08-09' })),
        reason: 'Fictional later correction ends the advisor relationship yesterday.', revision: context.revision }, staff);
    expect(laterReview.status()).toBe(200); const later = await laterReview.json();
    expect((await post(page, base + 'commit/', { rows: later.rows, reason: later.reason, revision: later.revision, operation_id: later.operation_id, review_token: later.review_token }, staff)).status()).toBe(200);
    const corrected = await facts(page);
    expect(corrected).toMatchObject({ financial_digest: assigned.financial_digest, enrollment_id: assigned.enrollment_id, credit_id: assigned.credit_id,
        persons: assigned.persons, students: assigned.students, credits: assigned.credits, balance_minor: assigned.balance_minor });
    const receiptPath = base + 'receipts/' + original.command.operation_id + '/';
    await page.route('**' + receiptPath, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    const check = drawer(page).getByRole('button', { name: 'Check saved advisor assignment', exact: true });
    await check.press('Enter');
    await expect(drawer(page).getByRole('alert')).toContainText('Could not read a saved advisor assignment');
    await expect(drawer(page).getByRole('button', { name: 'Keep editing', exact: true })).toBeDisabled();
    await check.press('Enter');
    await expect(drawer(page).getByRole('heading', { name: 'Saved advisor assignment', exact: true })).toBeFocused();
    await expect(drawer(page)).toContainText('through 2026-08-12');
    await expect(drawer(page)).not.toContainText(original.command.reason);
    await page.setViewportSize({ width: 320, height: 900 });
    expect(await drawer(page).evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
    const accessibility = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    await page.setViewportSize({ width: 1280, height: 900 });
    expect(original.attempts).toBe(1);
    await page.unroute(original.pattern);
    await drawer(page).getByRole('button', { name: 'Read current advisor assignments', exact: true }).click();
    await expect(drawer(page)).toContainText('through 2026-08-09');
    await student(page); await recordAction(page, 'Academic advisors');
    await drawer(page).getByRole('button', { name: 'Find saved advisor assignment', exact: true }).click();
    const reference = drawer(page).getByRole('textbox', { name: 'Advisor assignment reference', exact: true });
    await reference.fill('00000000000000000000000001'); await reference.press('Enter');
    await expect(drawer(page).getByRole('alert')).toContainText('Could not read a saved advisor assignment');
    await reference.fill(original.command.operation_id); await reference.press('Enter');
    await expect(drawer(page).getByRole('heading', { name: 'Saved advisor assignment', exact: true })).toBeFocused();
    await expect(drawer(page)).toContainText('through 2026-08-12');
    const retained = await page.request.get(receiptPath, { headers: { ...staff, Accept: 'application/json' } });
    expect(retained.status()).toBe(200); expect(retained.headers()['cache-control']).toContain('no-store');
    expect(retained.headers()['phpdebugbar-id']).toBeUndefined();
    expect((await page.request.post('/fixture/advisor-assignment-authority/')).status()).toBe(200);
    expect((await page.request.get(receiptPath, { headers: { ...staff, Accept: 'application/json' } })).status()).toBe(403);
    expect((await page.request.post('/fixture/advisor-assignment-authority/?restore=1')).status()).toBe(200);
    await drawer(page).getByRole('button', { name: 'Read current advisor assignments', exact: true }).click();
    expect(await (await post(page, base + 'commit/', original.command, staff)).json()).toEqual(original.receipt);
    await page.getByRole('button', { name: 'Assignment history', exact: true }).click();
    await expect(page.locator('.advising-assignments')).toContainText('Fictional original advisor end-date proposal.');
    await expect(page.locator('.advising-assignments')).toContainText('Fictional later correction ends the advisor relationship yesterday.');
    await page.getByRole('button', { name: 'Back to assignments', exact: true }).click();
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue('');
    expect((await post(page, base + 'commit/', original.command)).status()).toBe(403);
    expect((await post(page, base + 'commit/', original.command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await post(page, `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/appointments/list/`, {}, advisor)).status()).toBe(403);
    await ownerAppointments(page); await expect(page.locator('main')).toContainText('Fictional advising room 101.');
    const ownerBase = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    expect(await (await post(page, ownerBase + 'book/', booking.command)).json()).toEqual(booking.receipt);
    expect((await (await post(page, ownerBase + 'list/', { appointment_id: booking.command.appointment_id })).json()).items[0].status).toBe('scheduled');
    expect(await facts(page)).toEqual(corrected);
});

test('revoked advisor-assignment authority clears a reviewed proposal and a competing decision requires a fresh retained review', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page); const booking = await book(page);
    expect((await page.request.post('/fixture/advisor-assignment-history-authority/?restore=1')).status()).toBe(200);
    await student(page); await recordAction(page, 'Academic advisors');
    await page.getByText('Fictional Assigned Advisor · Primary', { exact: false }).click();
    await page.getByLabel('Ends on', { exact: true }).fill('2026-08-12');
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional revoked advisor proposal.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    expect((await page.request.post('/fixture/advisor-assignment-authority/')).status()).toBe(200);
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    await expect(page.locator('.advising-assignments')).toContainText('Private academic decision details have been cleared');
    await expect(page.locator('#record-drawer')).not.toContainText('Fictional Browser Student');
    await expect(page.locator('.advising-assignments')).not.toContainText('Fictional revoked advisor proposal.'); expect(await facts(page)).toEqual(assigned);
    expect((await page.request.post('/fixture/advisor-assignment-authority/?restore=1')).status()).toBe(200);
    await student(page); await recordAction(page, 'Academic advisors');
    await page.getByText('Fictional Assigned Advisor · Primary', { exact: false }).click();
    const wording = '\u00a0Fictional résumé advisor correction – 行\u00a0';
    await page.getByLabel('Ends on', { exact: true }).fill('2026-08-12');
    await page.getByLabel('Reason for change', { exact: true }).fill(wording);
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    const base = `/sis/students/${ids.student}/programs/${ids.pursuit}/advisors/`;
    const context = await (await page.request.get(base, { headers: staff })).json();
    const competingReply = await post(page, base + 'review/', { rows: context.rows.map(({ name, ...row }) => ({ ...row, ends_on: '2026-08-13' })),
        reason: 'Fictional independent later advisor end date.', revision: context.revision }, staff);
    expect(competingReply.status()).toBe(200); const competing = await competingReply.json();
    expect((await post(page, base + 'commit/', { rows: competing.rows, reason: competing.reason, revision: competing.revision, operation_id: competing.operation_id, review_token: competing.review_token }, staff)).status()).toBe(200);
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm changes', exact: true })).toBeDisabled();
    await page.getByRole('button', { name: 'Keep editing', exact: true }).click();
    await expect(page.locator('.advising-assignments')).toContainText('Current recorded assignments');
    await expect(page.locator('.advising-assignments')).toContainText('through 2026-08-13');
    await page.locator('.advising-assignments summary').last().click();
    await expect(page.getByLabel('Ends on', { exact: true })).toHaveValue('2026-08-12');
    await expect(page.getByLabel('Reason for change', { exact: true })).toHaveValue(wording);
    await page.getByRole('button', { name: 'Review changes', exact: true }).click();
    const original = await lose(page, '**/sis/students/*/programs/*/advisors/commit/');
    await page.getByRole('button', { name: 'Confirm changes', exact: true }).click(); await recoverAssignment(page, original);
    expect(original.command.reason).toBe(wording); await expect(page.locator('.advising-assignments')).toContainText('through 2026-08-12');
    const completed = await facts(page);
    expect(completed).toMatchObject({ financial_digest: assigned.financial_digest, enrollment_id: assigned.enrollment_id, credit_id: assigned.credit_id,
        persons: assigned.persons, students: assigned.students, credits: assigned.credits, balance_minor: assigned.balance_minor });
    const history = await post(page, base + 'history/', {}, staff); expect(history.status()).toBe(200);
    const decisions = (await history.json()).items; expect(decisions).toHaveLength(3);
    expect(decisions.map(item => item.reason)).toContain(wording); expect(decisions.map(item => item.reason)).not.toContain('Fictional revoked advisor proposal.');
    expect(await (await post(page, base + 'commit/', original.command, staff)).json()).toEqual(original.receipt);
    await ownerAppointments(page);
    const ownerBase = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    expect(await (await post(page, ownerBase + 'book/', booking.command)).json()).toEqual(booking.receipt);
    expect((await (await post(page, ownerBase + 'list/', { appointment_id: booking.command.appointment_id })).json()).items[0].version).toBe(0);
    expect(await facts(page)).toEqual(completed);
});


test('assigned advisee reads recover independently while search guards unfinished follow-up and preserves a genuine charged booking', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page); const booking = await book(page);
    await page.setExtraHTTPHeaders(advisor);
    const listPattern = '**/portal/api/advising/', progressPattern = '**/portal/api/advising/students/*/programs/*/progress/';
    await page.route(listPattern, route => route.fulfill({ status: 503, json: { error: 'Fictional PRIVATE interrupted advisee read.' } }));
    let releaseCapability;
    const heldCapability = new Promise(resolve => { releaseCapability = resolve; });
    const capabilityPattern = '**/portal/api/advising-availability/context/';
    await page.route(capabilityPattern, async route => { const response = await route.fetch(); await heldCapability; await route.fulfill({ response }); });
    await page.goto('/portal/student/advising/');
    const root = page.locator('.advising-workspace'), selection = page.getByRole('region', { name: 'Selected advisee', exact: true });
    const retry = page.getByRole('button', { name: 'Retry advisee read', exact: true });
    await expect(retry).toBeVisible(); await expect(root).not.toContainText('PRIVATE'); await page.unroute(listPattern);
    const loaded = page.waitForResponse(response => response.url().endsWith('/portal/api/advising/'));
    await retry.press('Enter'); const listResponse = await loaded;
    expect(listResponse.status()).toBe(200); expect(listResponse.headers()['cache-control']).toContain('no-store'); expect(listResponse.headers()['phpdebugbar-id']).toBeUndefined();
    await expect(page.getByRole('heading', { name: 'Fictional Browser Student', exact: true })).toBeVisible();
    await expect(root).toContainText('Checking your availability access');
    const capabilityReply = page.waitForResponse(response => response.url().endsWith('/advising-availability/context/'));
    releaseCapability(); await capabilityReply; await page.unroute(capabilityPattern);
    await page.route(progressPattern, route => route.fulfill({ status: 409, json: { error: 'Fictional PRIVATE interrupted degree source.' } }));
    await page.getByRole('button', { name: 'Program and degree progress', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry degree progress', exact: true })).toBeVisible();
    await expect(selection).toContainText('No academic standing is recorded'); await expect(root).not.toContainText('PRIVATE');
    await page.unroute(progressPattern); const read = page.waitForResponse(response => response.url().includes('/advising/students/') && response.url().endsWith('/progress/'));
    await page.getByRole('button', { name: 'Retry degree progress', exact: true }).press('Enter'); const response = await read;
    expect(response.status()).toBe(200); expect(response.headers()['cache-control']).toContain('no-store'); expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    await expect(page.getByRole('button', { name: 'Refresh degree progress', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Advising check-ins', exact: true }).click();
    await page.getByRole('button', { name: 'Record a check-in', exact: true }).click();
    await page.getByLabel('Next step visible to the student', { exact: true }).fill('Fictional unsent plan remains with the selected student.');
    await page.getByLabel('Private advising note (optional)', { exact: true }).fill('Fictional unsent private note in selected context.');
    await page.getByLabel('Find an advisee by name, ID or program', { exact: true }).fill('Fictional');
    let questions = 0; const dismiss = async dialog => { questions++; await dialog.dismiss(); }; page.on('dialog', dismiss);
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.getByLabel('Private advising note (optional)', { exact: true })).toHaveValue('Fictional unsent private note in selected context.'); expect(questions).toBe(1); page.off('dialog', dismiss);
    page.once('dialog', dialog => dialog.accept()); await page.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.getByLabel('Private advising note (optional)', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Program and degree progress', exact: true }).click();
    await page.route(listPattern, route => route.fulfill({ status: 409, json: { error: 'Fictional interrupted current advisee return.' } }));
    await page.getByRole('button', { name: 'Back to advisees', exact: true }).click(); await expect(retry).toBeVisible();
    await page.unroute(listPattern); await retry.press('Enter'); await expect(page.getByRole('button', { name: 'Program and degree progress', exact: true })).toBeFocused();
    expect((await post(page, `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/progress/`, {}, { ...advisor, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await facts(page)).toEqual(assigned);
    await ownerAppointments(page);
    const base = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    expect(await (await post(page, base + 'book/', booking.command)).json()).toEqual(booking.receipt);
    expect((await (await post(page, base + 'list/', { appointment_id: booking.command.appointment_id })).json()).items[0].version).toBe(0);
    expect(await facts(page)).toEqual(assigned);
});

test('ending actual advisee scope clears nested private work and rejects a previously accepted late degree response', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page); const booking = await book(page);
    const checkinBase = `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/checkins/`;
    const context = await (await post(page, checkinBase + 'list/', {}, advisor)).json();
    expect((await post(page, checkinBase + 'record/', { checkin_id: context.new_id, held_on: '2026-08-10', due_on: null,
        next_step: 'Fictional actual follow-up before relationship end.', private_note: 'Fictional private retained advising source.' }, advisor)).status()).toBe(200);
    const advisorPage = await page.context().newPage(); await advisorPage.setExtraHTTPHeaders(advisor);
    let release, arrived;
    const held = new Promise(resolve => { release = resolve; }), started = new Promise(resolve => { arrived = resolve; });
    const pattern = '**/portal/api/advising/students/*/programs/*/progress/';
    let responseData; const extraReads = [];
    advisorPage.on('request', request => { if (request.url().includes('/load/')) extraReads.push(request.url()); });
    await advisorPage.route(pattern, async route => {
        const response = await route.fetch(); expect(response.status()).toBe(200); expect(response.headers()['cache-control']).toContain('no-store');
        responseData = await response.json(); arrived(); await held; await route.fulfill({ response });
    });
    await advisorPage.goto('/portal/student/advising/'); await advisorPage.getByRole('button', { name: 'Program and degree progress', exact: true }).click(); await started;
    await advisorPage.getByRole('button', { name: 'Advising check-ins', exact: true }).click();
    await expect(advisorPage.locator('.advising-workspace')).toContainText('Fictional private retained advising source.');
    await advisorPage.getByLabel('Outcome visible to the student', { exact: true }).fill('Fictional unfinished outcome before scope ends.');
    await student(page); await recordAction(page, 'Academic advisors'); await page.getByText('Fictional Assigned Advisor · Primary', { exact: false }).click();
    await page.getByLabel('Ends on', { exact: true }).fill('2026-08-09'); await page.getByLabel('Reason for change', { exact: true }).fill('Fictional dated scope ends before a delayed review returns.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click(); await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    await expect(page.locator('.advising-assignments')).toContainText('Advisor assignments saved.'); const ended = await facts(page);
    expect(ended).toMatchObject({ financial_digest: assigned.financial_digest, enrollment_id: assigned.enrollment_id, credit_id: assigned.credit_id,
        persons: assigned.persons, students: assigned.students, credits: assigned.credits, balance_minor: assigned.balance_minor });
    await advisorPage.getByRole('button', { name: 'Refresh check-ins', exact: true }).click();
    const root = advisorPage.locator('.advising-workspace'); await expect(root).toContainText('selected private details have been cleared');
    await expect(root).not.toContainText('Fictional private retained advising source.'); await expect(root).not.toContainText('Fictional unfinished outcome'); await expect(root).not.toContainText('Fictional Browser Student');
    const finished = advisorPage.waitForResponse(response => response.url().includes('/advising/students/') && response.url().endsWith('/progress/'));
    release(); await finished; expect(responseData.status).toBeTruthy(); await advisorPage.unroute(pattern);
    await expect(advisorPage.getByRole('button', { name: 'Refresh degree progress', exact: true })).toHaveCount(0); expect(extraReads).toEqual([]);
    await advisorPage.getByRole('button', { name: 'Refresh advisees', exact: true }).click(); await expect(root).toContainText('No current advisees match'); await advisorPage.close();
    expect((await post(page, `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/progress/`, {}, advisor)).status()).toBe(403);
    await ownerAppointments(page); await expect(page.locator('main')).toContainText('Fictional advising room 101.');
    const base = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    expect(await (await post(page, base + 'book/', booking.command)).json()).toEqual(booking.receipt);
    const checkin = (await (await post(page, `/portal/api/students/${ids.student}/programs/${ids.pursuit}/checkins/list/`, { checkin_id: context.new_id })).json()).items[0];
    expect(checkin.status).toBe('open'); expect(checkin).not.toHaveProperty('private_note'); expect(await facts(page)).toEqual(ended);
});

test('owned program reads recover independently while graduation and recorded-review navigation preserve original student follow-up', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page); const booking = await book(page);
    const checkins = `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/checkins/`;
    const checkinContext = await (await post(page, checkins + 'list/', {}, advisor)).json();
    expect((await post(page, checkins + 'record/', { checkin_id: checkinContext.new_id, held_on: '2026-08-10', due_on: null,
        next_step: 'Fictional owner follow-up before viewing academic history.', private_note: 'Fictional staff-only note must stay private.' }, advisor)).status()).toBe(200);
    const pursuits = '**/portal/api/students/*/degree-programs/';
    await page.route(pursuits, route => route.fulfill({ status: 503, json: { error: 'Fictional PRIVATE interrupted owned program read.' } }));
    await page.goto('/portal/student/progress/');
    const root = page.locator('.student-progress-workspace'), selected = page.getByRole('region', { name: 'Selected program pursuit', exact: true });
    const retryList = page.getByRole('button', { name: 'Retry program pursuit read', exact: true });
    await expect(retryList).toBeVisible(); await expect(root).not.toContainText('PRIVATE'); await page.unroute(pursuits);
    const listed = page.waitForResponse(response => response.url().endsWith('/degree-programs/'));
    await retryList.press('Enter'); const listResponse = await listed;
    expect(listResponse.status()).toBe(200); expect(listResponse.headers()['cache-control']).toContain('no-store'); expect(listResponse.headers()['phpdebugbar-id']).toBeUndefined();
    let releaseAdvisor;
    const heldAdvisor = new Promise(resolve => { releaseAdvisor = resolve; });
    const advisorPattern = '**/portal/api/students/*/programs/*/advisors/';
    await page.route(advisorPattern, async route => { const response = await route.fetch(); await heldAdvisor; await route.fulfill({ response }); });
    await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await expect(page.getByRole('button', { name: 'Refresh degree progress', exact: true })).toBeVisible();
    await expect(selected).toContainText('No academic standing is recorded'); await expect(selected).toContainText('Loading your recorded advisors');
    const advisorRead = page.waitForResponse(response => response.url().endsWith('/advisors/'));
    releaseAdvisor(); await advisorRead; await page.unroute(advisorPattern);
    await expect(selected).toContainText('Fictional Assigned Advisor');
    const checkIns = page.getByRole('button', { name: 'Review check-ins for this program', exact: true });
    const backToProgress = page.getByRole('button', { name: 'Return to degree progress', exact: true });
    await checkIns.press('Enter');
    await expect(backToProgress).toBeFocused();
    await page.getByLabel('Your response', { exact: true }).fill('Fictional student response retained across program views.');
    await backToProgress.press('Enter');
    await expect(checkIns).toBeFocused();
    await checkIns.press('Enter');
    await expect(page.getByLabel('Your response', { exact: true })).toHaveValue('Fictional student response retained across program views.');
    let questions = 0; const dismiss = async dialog => { questions++; await dialog.dismiss(); }; page.on('dialog', dismiss);
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    await expect(page.getByLabel('Your response', { exact: true })).toHaveValue('Fictional student response retained across program views.'); expect(questions).toBe(1); page.off('dialog', dismiss);
    const response = await lose(page, '**/portal/api/students/*/programs/*/checkins/act/');
    await page.getByRole('button', { name: 'Send response', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await page.getByRole('button', { name: /^Recorded reviews ·/ }).click(); await expect(retry).toBeVisible(); await recoverCheckIn(page, response);
    const graduationPattern = '**/portal/api/students/*/programs/*/graduation/';
    await page.route(graduationPattern, route => route.fulfill({ status: 503, json: { error: 'Fictional PRIVATE interrupted current graduation read.' } }));
    await page.getByRole('button', { name: 'Graduation & credentials', exact: true }).click();
    const retryView = page.getByRole('button', { name: 'Retry graduation record', exact: true }); await expect(retryView).toBeVisible(); await expect(root).not.toContainText('PRIVATE');
    await page.unroute(graduationPattern); const graduationRead = page.waitForResponse(result => result.url().endsWith('/graduation/'));
    await retryView.press('Enter'); const graduationResponse = await graduationRead;
    expect(graduationResponse.status()).toBe(200); expect(graduationResponse.headers()['cache-control']).toContain('no-store'); expect(graduationResponse.headers()['phpdebugbar-id']).toBeUndefined();
    await expect(selected).toContainText('No credential is recorded for this pursuit.');
    await expect(page.getByLabel('Your response', { exact: true })).toHaveCount(0);
    const recordedPattern = '**/portal/api/students/*/programs/*/degree-progress-records/page/';
    await page.route(recordedPattern, route => route.fulfill({ status: 409, json: { error: 'Fictional PRIVATE interrupted recorded progress read.' } }));
    await page.getByRole('button', { name: /^Recorded reviews ·/ }).click();
    const retryRecords = page.getByRole('button', { name: 'Retry recorded progress read', exact: true });
    await expect(retryRecords).toBeVisible(); await page.unroute(recordedPattern);
    await retryRecords.press('Enter'); await expect(selected).toContainText('No progress review has been recorded.'); await expect(root).not.toContainText('Fictional staff-only note');
    await page.getByRole('button', { name: 'Back to program pursuits', exact: true }).click(); await expect(page.getByRole('button', { name: /^Review progress ·/ })).toBeFocused();
    const ownerBase = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/`;
    expect((await post(page, ownerBase + 'degree-progress/', {}, { 'X-Fictional-Outsider': '1' })).status()).toBe(404);
    expect((await post(page, ownerBase + 'degree-progress/', {}, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await (await post(page, ownerBase + 'checkins/act/', response.command)).json()).toEqual(response.receipt);
    expect(await (await post(page, ownerBase + 'appointments/book/', booking.command)).json()).toEqual(booking.receipt);
    const current = (await (await post(page, ownerBase + 'checkins/list/', { checkin_id: checkinContext.new_id })).json()).items[0];
    expect(current.status).toBe('responded'); expect(current.response).toBe('Fictional student response retained across program views.'); expect(current).not.toHaveProperty('private_note');
    expect(await facts(page)).toEqual(assigned);
});

test('owner cancellation recovery precedes record switching and lost ownership rejects an earlier accepted degree response', async ({ page }) => {
    test.setTimeout(90000);
    const { ids, assigned } = await setup(page); const booking = await book(page);
    let release, arrived;
    const held = new Promise(resolve => { release = resolve; }), started = new Promise(resolve => { arrived = resolve; });
    const pattern = '**/portal/api/students/*/programs/*/degree-progress/'; const extraReads = [];
    page.on('request', request => { if (request.url().includes('/load/')) extraReads.push(request.url()); });
    await page.route(pattern, async route => { const response = await route.fetch(); expect(response.status()).toBe(200); arrived(); await held; await route.fulfill({ response }); });
    await page.goto('/portal/student/progress/'); await page.getByRole('button', { name: /^Review progress ·/ }).click(); await started;
    await page.getByRole('button', { name: 'Advising appointments', exact: true }).click(); await page.getByRole('button', { name: 'Cancel appointment', exact: true }).click();
    await page.getByLabel('Appointment details or reason visible to the student', { exact: true }).fill('Fictional owner cancellation before inspecting retained progress.');
    const cancellation = await lose(page, '**/portal/api/students/*/programs/*/appointments/act/');
    await page.getByRole('button', { name: 'Save appointment change', exact: true }).click();
    const retry = page.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await page.getByRole('button', { name: /^Recorded reviews ·/ }).click(); await expect(retry).toBeVisible(); await recoverAppointment(page, cancellation);
    await page.setExtraHTTPHeaders({ 'X-Fictional-Outsider': '1' }); await page.getByRole('button', { name: /^Recorded reviews ·/ }).click();
    const root = page.locator('.student-progress-workspace'); await expect(root).toContainText('pursuit choices and selected private details have been cleared');
    await expect(page.getByRole('button', { name: /^Review progress ·/ })).toHaveCount(0); await expect(root).not.toContainText('Fictional owner cancellation');
    const finished = page.waitForResponse(response => response.url().endsWith('/degree-progress/')); release(); await finished; await page.unroute(pattern);
    await expect(page.getByRole('button', { name: 'Refresh degree progress', exact: true })).toHaveCount(0); expect(extraReads).toEqual([]);
    await page.setExtraHTTPHeaders({}); await page.getByRole('button', { name: 'Refresh program pursuits', exact: true }).click();
    await expect(page.getByRole('button', { name: /^Review progress ·/ })).toBeVisible();
    const base = `/portal/api/students/${ids.student}/programs/${ids.pursuit}/appointments/`;
    expect(await (await post(page, base + 'act/', cancellation.command)).json()).toEqual(cancellation.receipt);
    expect(await (await post(page, base + 'book/', booking.command)).json()).toEqual(booking.receipt);
    const current = (await (await post(page, base + 'list/', { appointment_id: booking.command.appointment_id })).json()).items[0];
    expect(current.status).toBe('cancelled'); expect(current.version).toBe(1); expect(await facts(page)).toEqual(assigned);
});

test('advisor load recovery retires an accepted delayed read after the genuine dated advising relationship ends', async ({ page }) => {
    test.setTimeout(150000);
    const { ids, assigned } = await setup(page, false, true);
    const registrar = `/sis/students/${ids.student}/programs/${ids.pursuit}/load/`;
    const draft = { term_id: ids.term, reason: 'Fictional private load evidence.', policy_selection: null };
    const preview = await post(page, registrar + 'record-review/', draft, staff);
    expect(preview.status()).toBe(200);
    const { operation_id, revision, review_token } = await preview.json();
    const recorded = await post(page, registrar + 'record-confirm/', { ...draft, operation_id, revision, review_token }, staff);
    expect(recorded.status()).toBe(200);
    const exact = `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/load/terms/${ids.term}/determinations/${operation_id}/`;
    const advisorPage = await page.context().newPage(); await advisorPage.setExtraHTTPHeaders(advisor);
    await advisorPage.goto('/portal/student/advising/');
    await advisorPage.getByRole('button', { name: 'Program and degree progress', exact: true }).click();
    await advisorPage.getByRole('button', { name: 'Review enrollment load', exact: true }).click();
    await advisorPage.getByRole('button', { name: /^2026FA ·/ }).click();
    await expect(advisorPage.getByRole('region', { name: 'Enrollment load', exact: true })).toContainText('3 registered credits');
    await advisorPage.getByRole('button', { name: 'Recorded determinations for this term', exact: true }).click();
    const find = advisorPage.getByRole('button', { name: 'Find saved load determination', exact: true });
    await find.press('Enter');
    await advisorPage.getByLabel('Load determination reference', { exact: true }).fill(operation_id);
    const matching = advisorPage.waitForResponse(response => response.url().endsWith(exact));
    await advisorPage.getByRole('button', { name: 'Check saved load determination', exact: true }).press('Enter');
    const loaded = await matching;
    expect(loaded.status()).toBe(200);
    expect(loaded.headers()['cache-control']).toContain('no-store');
    const evidence = await loaded.json();
    expect(evidence).toMatchObject({ operation_id, item: { credits_milli: 3000 } });
    expect(evidence.item).not.toHaveProperty('items');
    expect(JSON.stringify(evidence)).not.toContain(draft.reason);
    await advisorPage.getByRole('button', { name: 'Return to recorded determinations', exact: true }).press('Enter');
    await expect(find).toBeFocused();
    await advisorPage.getByRole('button', { name: 'Back to current load review', exact: true }).press('Enter');

    let release, started; const held = new Promise(resolve => { release = resolve; }), pending = new Promise(resolve => { started = resolve; });
    const pattern = '**/portal/api/advising/students/*/programs/*/load/review/';
    await advisorPage.route(pattern, async route => {
        const response = await route.fetch(); expect(response.status()).toBe(200); started(); await held; await route.fulfill({ response });
    });
    await advisorPage.getByRole('button', { name: 'Refresh review', exact: true }).click(); await pending;
    await advisorPage.getByRole('button', { name: 'Back to load options', exact: true }).click();
    await student(page); await recordAction(page, 'Academic advisors');
    await page.getByText('Fictional Assigned Advisor · Primary', { exact: false }).click();
    await page.getByLabel('Ends on', { exact: true }).fill('2026-08-09');
    await page.getByLabel('Reason for change', { exact: true }).fill('Fictional dated advisor scope ends before a retired load read returns.');
    await page.getByRole('button', { name: 'Review changes', exact: true }).click(); await page.getByRole('button', { name: 'Confirm changes', exact: true }).click();
    await expect(page.locator('.advising-assignments')).toContainText('Advisor assignments saved.'); const ended = await facts(page);
    expect(ended).toMatchObject({ financial_digest: assigned.financial_digest, enrollment_id: assigned.enrollment_id, credit_id: assigned.credit_id, balance_minor: assigned.balance_minor });
    await advisorPage.getByRole('button', { name: 'Review enrollment load', exact: true }).click();
    const root = advisorPage.locator('.advising-workspace'); await expect(root).toContainText('selected private details have been cleared');
    const response = advisorPage.waitForResponse(r => r.url().endsWith('/load/review/')); release(); await (await response).finished();
    await advisorPage.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    await expect(root).not.toContainText('3 registered credits'); await expect(root).not.toContainText('Fictional Browser Student');
    await expect(advisorPage.getByRole('button', { name: 'Refresh review', exact: true })).toHaveCount(0);
    expect((await post(page, `/portal/api/advising/students/${ids.student}/programs/${ids.pursuit}/load/review/`, { term_id: ids.term }, advisor)).status()).toBe(403);
    expect((await advisorPage.request.get(exact)).status()).toBe(403);
    await page.setExtraHTTPHeaders({}); await page.goto('/portal/student/progress/'); await page.getByRole('button', { name: /^Review progress ·/ }).click();
    await page.getByRole('button', { name: 'Review enrollment load', exact: true }).click(); await page.getByRole('button', { name: /^2026FA ·/ }).click();
    await expect(page.getByRole('region', { name: 'Enrollment load', exact: true })).toContainText('3 registered credits');
    expect(await facts(page)).toEqual(ended); await advisorPage.close();
});
