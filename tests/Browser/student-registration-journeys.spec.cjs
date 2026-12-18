const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const staff = { 'X-Fictional-Staff': '1' };
const diagnostics = new WeakMap();

test.beforeEach(async ({ page }) => {
    const errors = [];
    diagnostics.set(page, errors);
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        const path = new URL(response.url()).pathname;
        if (response.status() >= 500 && /^\/(?:portal|sis|admin)\//.test(path)) errors.push(path);
    });
});

test.afterEach(async ({ page }, info) => {
    if (info.status === info.expectedStatus) expect(diagnostics.get(page)).toEqual([]);
});

async function json(page, path, data = undefined, headers = {}, status = 200) {
    const response = data === undefined
        ? await page.request.get(path, { headers: { Accept: 'application/json', ...headers } })
        : await post(page, path, data, headers);
    expect(response.status(), path).toBe(status);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    return response.json();
}

async function staffDropReview(page, student, section) {
    const roster = await json(page, `/sis/ui/context/roster/${section}/`, {}, staff);
    const enrollment = roster.items.find(item => item.student_id === student);
    expect(enrollment).toBeTruthy();
    return json(page, `/sis/students/${student}/sections/${section}/drop-review/`, {
        enrollment_id: enrollment.id,
    }, staff);
}

async function drop(page) {
    await page.getByRole('button', { name: 'Drop / withdraw', exact: true }).click();
    const response = page.waitForResponse(response => response.url().endsWith('/portal/api/drop/') && response.request().method() === 'POST');
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm drop / withdrawal', exact: true }).click();
    const result = await response;
    expect(result.status()).toBe(200);
    await expect(page.getByRole('dialog')).toBeHidden();
    return result.json();
}

async function openReinstatement(page) {
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.locator('#directory-search').fill('Browser Student');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await page.getByRole('button', { name: 'Registration history', exact: true }).click();
    await page.getByRole('button', { name: 'Reinstate this withdrawal', exact: true }).click();
    await page.getByLabel('Reason for reinstating this withdrawal').fill('Fictional registrar withdrawal correction.');
    await page.getByRole('button', { name: 'Review reinstatement', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm reinstatement', exact: true })).toBeEnabled();
}

test('a portal waitlist withdrawal and rejoin retain facts and respect accepted FIFO before one billed enrollment', async ({ page }) => {
    const ids = await start(page, '?registration=waitlist');
    await page.goto('/portal/student/registration/');
    const policyBase = `/sis/sections/${ids.section}/waitlist/`;
    const before = await facts(page);
    expect(before).toMatchObject({ student_credits: 0, enrollment_id: null, balance_minor: null });
    const policy = await json(page, `${policyBase}policy/`, undefined, staff);
    expect(policy.policy.enabled).toBe(false);
    const policyReview = await json(page, `${policyBase}policy/review/`, {
        policy: { ...policy.policy, enabled: true }, version: policy.version,
        reason: 'Fictional explicit section waitlist approval.',
    }, staff);
    await json(page, `${policyBase}policy/confirm/`, policyReview, staff);
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await dialog.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    const originalConfirmation = page.waitForRequest(request => request.url().endsWith(
        `/portal/api/waitlists/${ids.student}/sections/${ids.section}/confirm/`
    ));
    await dialog.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    const original = JSON.parse(new URLSearchParams((await originalConfirmation).postData()).get('_workspace_json'));
    await expect(dialog).toContainText('Waitlist change recorded.');
    const ownerBase = `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`;
    const first = await json(page, ownerBase);
    expect(first.rank).toBe(1);
    const later = await json(page, `${policyBase}review/`, {
        student_id: ids.later_student, action: 'requested', entry_id: null,
    }, staff);
    await json(page, `${policyBase}confirm/`, { ...later, student_id: ids.later_student }, staff);
    expect(await facts(page)).toMatchObject({ student_credits: 0, enrollment_id: null, balance_minor: null });
    await dialog.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await dialog.getByRole('button', { name: 'Withdraw waitlist request', exact: true }).click();
    await dialog.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(dialog).toContainText('Waitlist change recorded.');
    await dialog.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await dialog.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await dialog.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(dialog).toContainText('Waitlist change recorded.');
    const rejoined = await json(page, ownerBase);
    expect(rejoined.entry_id).not.toBe(first.entry_id);
    expect(rejoined.rank).toBe(2);
    const beforeRetry = await facts(page);
    await json(page, `${ownerBase}confirm/`, original);
    expect(await facts(page)).toEqual(beforeRetry);
    expect((await json(page, ownerBase)).entry_id).toBe(rejoined.entry_id);
    const removal = await staffDropReview(page, ids.occupant_student, ids.section);
    await json(page, '/sis/registrations/drop/', {
        ...removal, student_id: ids.occupant_student, section_id: ids.section,
    }, staff);
    await dialog.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await expect(dialog).toContainText('An earlier request has priority for registration.');
    await expect(dialog.getByRole('button', { name: 'Review registration and fees', exact: true })).toHaveCount(0);
    const blocked = await json(page, '/portal/api/registration/review/', {
        student_id: ids.student, section_id: ids.section,
    });
    expect(blocked.students[0].issues.length).toBeGreaterThan(0);
    const beforeBlocked = await facts(page);
    await json(page, '/portal/api/register/', {
        student_id: ids.student, section_id: ids.section,
        operation_id: blocked.operation_id, revision: blocked.revision, review_token: blocked.review_token,
    }, {}, 422);
    expect(await facts(page)).toEqual(beforeBlocked);
    const office = await waitlistOffice(page, ids);
    await office.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await office.getByRole('button', { name: 'Review registration for oldest request', exact: true }).click();
    await expect(office.getByRole('combobox', { name: 'Course section', exact: true })).toBeDisabled();
    await office.route('**/sis/registrations/review/', async route => {
        const response = await route.fetch();
        const review = await response.json();
        review.students[0].waitlist.entry_id = rejoined.entry_id;
        await route.fulfill({ response, json: review });
    }, { times: 1 });
    await office.getByRole('button', { name: 'Review registration', exact: true }).click();
    const staffConfirm = office.getByRole('button', { name: 'Confirm registration', exact: true });
    await expect(office.getByRole('alert')).toContainText('This request is no longer the active request');
    await expect(staffConfirm).toBeDisabled();
    await office.getByRole('button', { name: 'Refresh review', exact: true }).click();
    await expect(staffConfirm).toBeEnabled();
    const staffAccepted = office.waitForResponse(response => response.url().endsWith('/sis/registrations/'));
    await staffConfirm.click();
    expect((await staffAccepted).status()).toBe(201);
    const laterDrop = await staffDropReview(page, ids.later_student, ids.section);
    await json(page, '/sis/registrations/drop/', {
        ...laterDrop, student_id: ids.later_student, section_id: ids.section,
    }, staff);
    await dialog.getByRole('button', { name: 'Refresh waitlist', exact: true }).click();
    await dialog.getByRole('button', { name: 'Review registration and fees', exact: true }).click();
    await expect(dialog).toContainText('$100.00');
    await dialog.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(dialog).toBeHidden();
    const registered = await facts(page);
    expect(registered).toMatchObject({ student_credits: 1, balance_minor: 10000 });
    const history = await json(page, `/portal/api/waitlists/${ids.student}/`);
    expect(history.items.map(item => item.status).sort()).toEqual(['cancelled', 'registered']);
    await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    await expect(dialog).toContainText('Completed by registration');
    const requestPath = `/portal/api/waitlists/${ids.student}/requests/`;
    const oldRow = dialog.locator(`[data-waitlist-entry="${first.entry_id}"]`);
    const originalRequest = await json(page, requestPath + first.entry_id + '/');
    expect(originalRequest).toMatchObject({ status: 'cancelled', rank: null, section_id: ids.section, student_id: ids.student });
    expect(originalRequest).not.toHaveProperty('enrollment_id');
    expect(history.items.every(item => !Object.hasOwn(item, 'enrollment_id'))).toBe(true);
    await json(page, requestPath + later.entry_id + '/', undefined, {}, 404);
    await json(page, requestPath + first.entry_id + '/', undefined, { 'X-Fictional-Outsider': '1' }, 403);
    let reads = 0;
    await page.route('**' + requestPath + first.entry_id + '/', route => {
        if (++reads === 1) return route.fulfill({ status: 409, json: { error: 'Fictional private request failure.' } });
        return route.continue();
    });
    await oldRow.getByRole('button', { name: 'View request details', exact: true }).press('Enter');
    await dialog.getByRole('button', { name: 'Retry waitlist request read', exact: true }).press('Enter');
    await expect(dialog).toContainText('Withdrawn from waitlist');
    await expect(dialog).not.toContainText('Fictional private request failure.');
    await expect(dialog.getByRole('button', { name: 'Waitlist options', exact: true })).toHaveCount(0);
    expect(reads).toBe(2);
    await dialog.getByRole('button', { name: 'Back to your waitlist requests', exact: true }).press('Enter');
    await expect(oldRow.locator('h3')).toBeFocused();
    const completedRow = dialog.locator(`[data-waitlist-entry="${rejoined.entry_id}"]`);
    await completedRow.getByRole('button', { name: 'View request details', exact: true }).click();
    await expect(dialog).toContainText('Its enrollment status may have changed since then.');
    const completed = await json(page, requestPath + rejoined.entry_id + '/');
    expect(completed).toMatchObject({ status: 'registered', enrollment_id: registered.enrollment_id });
    expect(Object.keys(completed).sort()).toEqual(['course_code', 'enrollment_id', 'entry_id', 'rank', 'requested_at',
        'section_code', 'section_id', 'status', 'status_at', 'student_id']);
    expect(await facts(page)).toEqual(registered);
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('#campus-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(registered.events).toBeGreaterThan(before.events);
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click();
    await expect(dialog).toBeHidden();
    await page.setViewportSize({ width: 1280, height: 900 });
    const outcome = `/portal/student/${ids.student}/waitlists/${rejoined.entry_id}/`;
    await page.getByRole('region', { name: 'Your course registrations', exact: true })
        .getByRole('button', { name: /^View enrollment status for / }).press('Enter');
    const newTab = dialog.getByRole('link', { name: 'View original waitlist request in a new tab', exact: true });
    await expect(newTab).toHaveAttribute('href', outcome);
    await expect(newTab).toHaveAttribute('target', '_blank');
    const opened = page.waitForEvent('popup');
    await newTab.press('Enter');
    const waitlistTab = await opened;
    await expect(waitlistTab.locator('#campus-service-content')).toContainText('Completed by registration');
    await waitlistTab.close();
    await expect(dialog).toBeVisible();
    await dialog.getByRole('button', { name: 'Close details', exact: true }).click();

    const exact = requestPath + rejoined.entry_id + '/';
    const apiReads = [];
    const track = req => apiReads.push(new URL(req.url()).pathname);
    page.on('request', track);
    await page.locator('#campus-notifications-open').click();
    const feed = page.locator('.workspace-notification-dialog');
    const outcomeAction = feed.getByRole('button', { name: 'View waitlist outcome', exact: true });
    let readCount = 0;
    await page.route('**' + exact, route => ++readCount === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional private read error' } }) : route.continue());
    await outcomeAction.click();
    await expect(page).toHaveURL(new RegExp(outcome + '$'));
    const content = page.locator('#campus-service-content');
    await expect(content.getByRole('alert')).toContainText('could not be read');
    await content.getByRole('button', { name: 'Retry waitlist request read', exact: true }).press('Enter');
    await expect(content).toContainText('Completed by registration');
    await expect(content).toContainText('Its enrollment status may have changed since then.');
    expect(apiReads.filter(path => path === exact)).toHaveLength(2);
    expect(apiReads).not.toContain('/portal/api/me/');
    expect(apiReads).not.toContain(`/portal/api/waitlists/${ids.student}/`);
    page.off('request', track);
    await page.unroute('**' + exact);
    expect(await facts(page)).toEqual(registered);
    await page.locator('#campus-notifications-open').click();
    const reopened = page.waitForEvent('framenavigated', frame => frame === page.mainFrame() && frame.url().endsWith(outcome));
    await outcomeAction.click();
    await reopened;
    await expect(content).toContainText('Completed by registration');
    await page.locator('#campus-notifications-open').click();
    await feed.locator('.notification-feed-card').filter({ hasText: 'Registered from waitlist' })
        .getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(outcomeAction).toHaveCount(0);
    await page.goto('/portal/student/registration/');
    await drop(page);
    const dropped = await facts(page);
    expect(dropped).toMatchObject({ student_credits: 0, balance_minor: 0 });
    expect(await json(page, requestPath + rejoined.entry_id + '/')).toEqual(completed);
    const enrollmentPage = `/portal/student/${ids.student}/enrollments/${completed.enrollment_id}/`;
    const enrollmentRead = `/portal/api/students/${ids.student}/enrollment-outcomes/${completed.enrollment_id}/`;
    let enrollmentReads = 0;
    await page.route('**' + enrollmentRead, route => ++enrollmentReads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional private enrollment error' } }) : route.continue());
    await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    await completedRow.getByRole('button', { name: 'View request details', exact: true }).press('Enter');
    await dialog.getByRole('button', { name: 'View resulting enrollment', exact: true }).press('Enter');
    await expect(dialog.getByRole('alert')).toBeVisible();
    await expect(dialog).not.toContainText('Fictional private enrollment error');
    await dialog.getByRole('button', { name: 'Refresh enrollment status', exact: true }).press('Enter');
    await expect(dialog).toContainText('Course dropped');
    await expect(dialog.getByRole('heading', { level: 2 }).last()).toBeFocused();
    expect(enrollmentReads).toBe(2);
    await dialog.getByRole('button', { name: 'Back to waitlist request', exact: true }).press('Enter');
    await expect(dialog.getByRole('button', { name: 'View resulting enrollment', exact: true })).toBeFocused();
    await expect(dialog).toContainText('Completed by registration');
    await dialog.getByRole('button', { name: 'Back to your waitlist requests', exact: true }).press('Enter');
    await expect(completedRow.locator('h3')).toBeFocused();
    const shell = await page.goto(outcome);
    expect(shell.headers()['referrer-policy']).toBe('no-referrer');
    expect(shell.headers()['cache-control']).toContain('no-store');
    await expect(content).toContainText('Completed by registration');
    await expect(content.getByRole('button', { name: 'Review registration and fees', exact: true })).toHaveCount(0);
    const resultingEnrollment = content.getByRole('link', { name: 'View resulting enrollment', exact: true });
    await expect(resultingEnrollment).toHaveAttribute('href', enrollmentPage);
    await page.route('**' + enrollmentRead, route => route.fulfill({ status: 409, json: {} }), { times: 1 });
    await resultingEnrollment.press('Enter');
    await expect(content.getByRole('alert')).toBeFocused();
    const exactEnrollment = page.waitForResponse(response => new URL(response.url()).pathname === enrollmentRead);
    await content.getByRole('button', { name: 'Refresh enrollment status', exact: true }).press('Enter');
    expect(await (await exactEnrollment).json()).toMatchObject({ enrollment_id: completed.enrollment_id, status: 'dropped' });
    await expect(content).toContainText('Course dropped');
    await expect(page).toHaveURL(new RegExp(outcome + '$'));
    const back = content.getByRole('button', { name: 'Back to waitlist request', exact: true });
    const exactRequest = page.waitForResponse(response => new URL(response.url()).pathname === exact);
    await back.press('Enter');
    expect(await (await exactRequest).json()).toEqual(completed);
    await expect(resultingEnrollment).toBeFocused();
    let release, entered;
    const held = new Promise(resolve => { release = resolve; });
    const reached = new Promise(resolve => { entered = resolve; });
    await page.route('**' + enrollmentRead, async route => {
        const response = await route.fetch();
        entered();
        await held;
        return route.fulfill({ response });
    }, { times: 1 });
    await resultingEnrollment.press('Enter');
    await reached;
    await back.press('Enter');
    await expect(resultingEnrollment).toBeFocused();
    const late = page.waitForResponse(response => new URL(response.url()).pathname === enrollmentRead);
    release();
    await late;
    await expect(content).toContainText('Completed by registration');
    await expect(content).not.toContainText('Course dropped');
    await expect(resultingEnrollment).toBeFocused();

    const source = await json(page, enrollmentRead);
    expect(source).toMatchObject({ waitlist_entry_id: rejoined.entry_id, status: 'dropped' });
    expect(source.waitlist_entry_id).not.toBe(first.entry_id);
    await json(page, enrollmentRead, undefined, { 'X-Fictional-Outsider': '1' }, 403);
    await page.goto(enrollmentPage);
    const originalRequestLink = content.getByRole('link', { name: 'View original waitlist request', exact: true });
    await expect(originalRequestLink).toHaveAttribute('href', outcome);
    await originalRequestLink.press('Enter');
    await expect(page).toHaveURL(new RegExp(outcome + '$'));
    await expect(content).toContainText('Completed by registration');
    expect(await facts(page)).toEqual(dropped);
});

async function ownerWaitlist(page, query = '') {
    const ids = await start(page, '?registration=waitlist' + query);
    await page.goto('/portal/student/registration/');
    const base = `/sis/sections/${ids.section}/waitlist/`;
    const current = await json(page, base + 'policy/', undefined, staff);
    const review = await json(page, base + 'policy/review/', { policy: { ...current.policy, enabled: true },
        version: current.version, reason: 'Fictional waitlist recovery approval.' }, staff);
    await json(page, base + 'policy/confirm/', review, staff);
    return ids;
}

test('joining a waitlist from schedule review preserves the other selected section', async ({ page }) => {
    const ids = await ownerWaitlist(page, '&plan_waitlist=1');
    const base = `/sis/sections/${ids.section}/waitlist/`;
    const earlier = await json(page, base + 'review/', {
        student_id: ids.later_student, action: 'requested', entry_id: null,
    }, staff);
    await json(page, base + 'confirm/', { ...earlier, student_id: ids.later_student }, staff);
    const seat = await staffDropReview(page, ids.occupant_student, ids.section);
    await json(page, '/sis/registrations/drop/', { ...seat, student_id: ids.occupant_student, section_id: ids.section }, staff);
    await page.goto('/portal/student/registration/');
    for (const code of [ids.course_code + '-01', ids.replacement_section_code]) {
        await page.locator('.campus-course-card').filter({ hasText: code })
            .getByRole('button', { name: 'Add to schedule', exact: true }).click();
    }
    const cart = page.getByRole('region', { name: 'Your planned schedule', exact: true });
    const review = cart.getByRole('button', { name: 'Review schedule', exact: true });
    const dialog = page.getByRole('dialog');
    const before = await facts(page);
    const reviewPath = '/portal/api/registration-plan/review/';
    const selected = page.waitForRequest(request => new URL(request.url()).pathname === reviewPath);
    await review.click();
    await expect(dialog.getByRole('button', { name: 'Confirm schedule', exact: true })).toBeDisabled();
    const command = await selected;
    await page.route('**' + reviewPath, route => route.abort('failed'), { times: 1 });
    const refresh = dialog.getByRole('button', { name: 'Refresh schedule review', exact: true });
    await refresh.press('Enter');
    const unavailable = dialog.getByRole('alert').filter({ hasText: 'The schedule could not be reviewed.' });
    await expect(unavailable).toBeFocused();
    await expect(dialog.getByRole('button', { name: 'Confirm schedule', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
    const retried = page.waitForRequest(request => new URL(request.url()).pathname === reviewPath);
    await refresh.press('Enter');
    expect(new URLSearchParams((await retried).postData()).get('_workspace_json'))
        .toBe(new URLSearchParams(command.postData()).get('_workspace_json'));
    await expect(dialog.getByRole('heading', { name: 'Review your selected schedule', exact: true })).toBeFocused();
    await expect(dialog).toContainText(ids.replacement_section_code);
    await dialog.getByRole('button', { name: 'Waitlist options for ' + ids.course_code + '-01', exact: true }).press('Enter');
    await dialog.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await dialog.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(dialog).toContainText('Waitlist change recorded.');
    const joined = await json(page, `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`);
    expect(joined.rank).toBe(2);
    expect(await facts(page)).toMatchObject({ student_credits: 0, financial_digest: before.financial_digest });
    await dialog.getByRole('button', { name: 'Back to schedule review', exact: true }).press('Enter');
    await expect(dialog.getByRole('heading', { name: 'Review your selected schedule', exact: true })).toBeFocused();
    await expect(dialog).toContainText(ids.replacement_section_code);
    await expect(dialog).toContainText(ids.course_code + '-01');
    await dialog.getByRole('button', { name: 'Revise selection', exact: true }).click();
    await cart.getByRole('row').filter({ hasText: ids.course_code + '-01' })
        .getByRole('button', { name: 'Remove section', exact: true }).click();
    await expect(cart).toContainText('1 of 10 sections selected');
    await review.click();
    await dialog.getByRole('button', { name: 'Confirm schedule', exact: true }).click();
    await expect(dialog).toBeHidden();
    expect(await facts(page)).toMatchObject({ student_credits: 1, balance_minor: 10000 });
    expect((await json(page, `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`)).entry_id).toBe(joined.entry_id);
    const roster = await json(page, `/sis/ui/context/roster/${ids.planning_section}/`, {}, staff);
    expect(roster.items.some(item => item.student_id === ids.student)).toBe(true);
});

async function waitlistOffice(page, ids) {
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff);
    office.on('pageerror', error => diagnostics.get(page).push(error.message));
    await office.goto('/admin/workspace/sections/');
    await office.getByRole('button', { name: ids.course_code + '-01', exact: true }).click();
    return office;
}
async function joinOwnedWaitlist(page, ids) {
    const base = `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`;
    const review = await json(page, base + 'review/', { action: 'requested', entry_id: null });
    await json(page, base + 'confirm/', review);
    return json(page, base);
}

test('a registration review blocked by an earlier request returns from the same section waitlist', async ({ page }) => {
    const ids = await ownerWaitlist(page);
    const policyBase = `/sis/sections/${ids.section}/waitlist/`;
    const earlier = await json(page, policyBase + 'review/', {
        student_id: ids.later_student, action: 'requested', entry_id: null,
    }, staff);
    await json(page, policyBase + 'confirm/', { ...earlier, student_id: ids.later_student }, staff);
    const seat = await staffDropReview(page, ids.occupant_student, ids.section);
    await json(page, '/sis/registrations/drop/', { ...seat, student_id: ids.occupant_student, section_id: ids.section }, staff);
    const before = await facts(page);
    await page.goto(`/portal/student/registration/?section=${ids.section}`);
    const reviewRead = () => page.waitForRequest(request => new URL(request.url()).pathname === '/portal/api/registration/review/'
        && request.method() === 'POST');
    const firstReview = reviewRead();
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('Earlier accepted waitlist requests have priority.');
    const originalDraft = (await firstReview).postData();
    await expect(dialog.getByRole('button', { name: 'Confirm registration', exact: true })).toBeDisabled();
    const contextPath = `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`;
    const loaded = page.waitForResponse(response => new URL(response.url()).pathname === contextPath);
    await dialog.getByRole('button', { name: 'Waitlist options', exact: true }).press('Enter');
    expect((await loaded).status()).toBe(200);
    const waitlist = page.locator('.waitlist-requests');
    await expect(waitlist).toContainText('1 requests are waiting.');
    await waitlist.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    await waitlist.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(waitlist).toContainText('Waitlist change recorded.');
    const resumedReview = reviewRead();
    await waitlist.getByRole('button', { name: 'Back to registration review', exact: true }).press('Enter');
    const resumedDraft = (await resumedReview).postData();
    const fields = value => JSON.parse(new URLSearchParams(value).get('_workspace_json'));
    expect(fields(originalDraft)).toMatchObject({ section_id: ids.section, student_id: ids.student });
    expect(fields(resumedDraft)).toEqual(fields(originalDraft));
    await expect(dialog).toContainText('Earlier accepted waitlist requests have priority.');
    await expect(dialog.getByRole('button', { name: 'Confirm registration', exact: true })).toBeDisabled();
    expect(await json(page, contextPath)).toMatchObject({ student_id: ids.student, section_id: ids.section, rank: 2 });
    expect(await facts(page)).toMatchObject({
        student_credits: before.student_credits, enrollment_id: before.enrollment_id, financial_digest: before.financial_digest,
    });
});

test('an inactive student can withdraw the original waiting request and register after reactivation', async ({ page }) => {
    const ids = await ownerWaitlist(page);
    const accepted = await joinOwnedWaitlist(page, ids);
    await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    const root = page.locator('.waitlist-requests');
    await root.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await expect(root.getByRole('button', { name: 'Withdraw waitlist request', exact: true })).toBeEnabled();
    const student = `/sis/students/${ids.student}/`;
    async function setActivity(active) {
        const record = await json(page, student + 'record/', undefined, staff);
        const review = await json(page, student + 'activity/review/', {
            active, effective_on: '2026-08-10', reason: 'Fictional waitlist journey activity decision.',
            revision: record.revision,
        }, staff);
        await json(page, student + 'activity/commit/', { review_token: review.review_token }, staff);
    }
    await setActivity(false);
    const dropped = await staffDropReview(page, ids.occupant_student, ids.section);
    await json(page, '/sis/registrations/drop/', { ...dropped, student_id: ids.occupant_student, section_id: ids.section }, staff);
    const before = await facts(page);
    await root.getByRole('button', { name: 'Refresh waitlist', exact: true }).click();
    await expect(root).toContainText('This student record is inactive.');
    await expect(root).toContainText('Current place 1 of 1. 1 seats currently available.');
    await expect(root.getByRole('button', { name: 'Review registration and fees', exact: true })).toHaveCount(0);
    const base = `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`;
    expect((await json(page, base)).entry_id).toBe(accepted.entry_id);
    await root.getByRole('button', { name: 'Withdraw waitlist request', exact: true }).click();
    await root.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(root).toContainText('Waitlist change recorded.');
    expect(await facts(page)).toMatchObject({ enrollment_id: before.enrollment_id, credit_id: before.credit_id,
        financial_digest: before.financial_digest });

    await root.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await expect(root).toContainText('This student record is inactive.');
    await expect(root.getByRole('button', { name: 'Join section waitlist', exact: true })).toHaveCount(0);
    await setActivity(true);
    const earlier = await json(page, `/portal/api/waitlists/${ids.student}/requests/${accepted.entry_id}/`);
    expect(earlier.status).toBe('cancelled');
    expect(await json(page, base)).toMatchObject({ entry_id: null, student_access: 'open', seats_remaining: 1 });
    await root.getByRole('button', { name: 'Refresh waitlist', exact: true }).click();
    await root.getByRole('button', { name: 'Review registration and fees', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    expect(await facts(page)).toMatchObject({ student_credits: 1, balance_minor: 10000 });
    expect((await json(page, base)).student_access).toBe('enrolled');
    expect((await page.request.post('/fixture/advance/?phase=withdrawal')).status()).toBe(200);
    await drop(page);
    expect((await json(page, base)).student_access).toBe('prior_enrollment');
});

test('a full waitlist refuses an earlier join review and refreshes after staff remove the accepted request', async ({ page }) => {
    const ids = await ownerWaitlist(page);
    const staffBase = `/sis/sections/${ids.section}/waitlist/`;
    const ownerBase = `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`;
    const policy = await json(page, staffBase + 'policy/', undefined, staff);
    const limit = await json(page, staffBase + 'policy/review/', {
        policy: { ...policy.policy, maximum_active: 1 },
        version: policy.version,
        reason: 'Fictional capacity for one waiting request.',
    }, staff);
    await json(page, staffBase + 'policy/confirm/', limit, staff);

    const dialog = page.getByRole('dialog');
    const button = name => dialog.getByRole('button', { name, exact: true });
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await button('View waitlist options').click();
    await button('Join section waitlist').click();
    await expect(button('Confirm waitlist change')).toBeEnabled();
    const competing = await json(page, staffBase + 'review/', {
        student_id: ids.later_student, action: 'requested', entry_id: null,
    }, staff);
    const first = await json(page, staffBase + 'confirm/', { ...competing, student_id: ids.later_student }, staff);
    const before = await facts(page);
    const refused = page.waitForResponse('**' + ownerBase + 'confirm/');
    await button('Confirm waitlist change').click();
    expect((await refused).status()).toBe(422);
    expect(await facts(page)).toEqual(before);
    expect(await json(page, ownerBase)).toMatchObject({ entry_id: null, waiting_count: 1 });

    await button('Review waitlist change again').click();
    await expect(dialog).toContainText('This section’s waitlist has reached its request limit');
    await expect(button('Join section waitlist')).toHaveCount(0);
    const cancellation = await json(page, staffBase + 'review/', {
        student_id: ids.later_student, action: 'removed', entry_id: first.entry_id,
        reason: 'Fictional verified request to leave the queue.',
    }, staff);
    await json(page, staffBase + 'confirm/', { ...cancellation, student_id: ids.later_student,
        reason: 'Fictional verified request to leave the queue.' }, staff);
    await button('Refresh waitlist').click();
    await button('Join section waitlist').click();
    await button('Confirm waitlist change').click();
    await expect(dialog).toContainText('Waitlist change recorded.');
    expect(await json(page, ownerBase)).toMatchObject({ rank: 1, waiting_count: 1 });
    expect(await facts(page)).toMatchObject({ enrollment_id: null, student_credits: 0, balance_minor: null });
});

test('staff waitlist recovery preserves a later policy and accepted owner request after an original lost policy reply', async ({ page }) => {
    const ids = await ownerWaitlist(page), office = await waitlistOffice(page, ids);
    const base = `/sis/sections/${ids.section}/waitlist/policy/`;
    await office.getByRole('button', { name: 'Waitlist policy', exact: true }).click();
    await expect(office.getByLabel('Allow waitlisting for this section', { exact: true })).toBeVisible();
    let failRead = true;
    await office.route('**/waitlist/policy/', route => failRead ? (failRead = false, route.fulfill({ status: 409,
        json: { error: 'Fictional interrupted current policy.' } })) : route.continue());
    await office.getByLabel('Allow waitlisting for this section', { exact: true }).uncheck();
    await office.getByLabel('Maximum active requests').fill('25');
    await office.getByLabel('Reason for this section policy').fill('  Fictional confidential earlier policy.  ');
    await office.getByRole('button', { name: 'Reload section policy', exact: true }).click();
    await office.getByRole('button', { name: 'Retry section policy', exact: true }).click();
    await expect(office.getByLabel('Maximum active requests')).toHaveValue('25');
    await expect(office.getByLabel('Reason for this section policy')).toHaveValue('  Fictional confidential earlier policy.  ');
    await office.getByRole('button', { name: 'Review waitlist policy', exact: true }).click();
    let original, receipt, count = 0;
    await office.route('**/waitlist/policy/confirm/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++count === 1) {
            original = command; const response = await route.fetch(); expect(response.status()).toBe(200);
            receipt = await response.json(); return route.abort('failed');
        }
        expect(command).toEqual(original); return route.continue();
    });
    await office.getByRole('button', { name: 'Confirm waitlist policy', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    await expect(office.getByRole('button', { name: 'Revise policy', exact: true })).toBeDisabled();
    const current = await json(page, base, undefined, staff);
    const later = await json(page, base + 'review/', { version: current.version,
        policy: { ...current.policy, enabled: true, maximum_active: 40 }, reason: 'Fictional later institutional policy.' }, staff);
    await json(page, base + 'confirm/', later, staff);
    const joined = await joinOwnedWaitlist(page, ids), after = await facts(page);
    const proofResponse = office.waitForResponse(r => r.url().includes('/waitlist/policy/receipts/'));
    await office.getByRole('button', { name: 'Check saved waitlist policy', exact: true }).press('Enter');
    const proof = await proofResponse;
    expect(proof.status()).toBe(200);
    expect(proof.request().method()).toBe('GET');
    expect(proof.headers()['cache-control']).toContain('no-store');
    expect(proof.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await proof.json()).toEqual({ ...receipt, section_id: ids.section, policy: original.policy,
        recorded_at: expect.any(String) });
    await expect(office.locator('#drawer-body')).toContainText('original policy decision');
    expect(count).toBe(1); expect(await facts(page)).toEqual(after);
    expect((await json(page, base, undefined, staff)).policy).toMatchObject({ enabled: true, maximum_active: 40 });
    await office.getByRole('button', { name: 'View policy', exact: true }).click();
    await expect(office.getByLabel('Maximum active requests')).toHaveValue('40');
    await expect(office.getByLabel('Allow waitlisting for this section', { exact: true })).toBeChecked();
    await office.unroute('**/waitlist/policy/confirm/');
    const reopened = await waitlistOffice(page, ids);
    await reopened.getByRole('button', { name: 'Waitlist policy', exact: true }).click();
    await reopened.getByRole('button', { name: 'Find a saved waitlist policy decision', exact: true }).press('Enter');
    await reopened.getByLabel('Waitlist policy decision reference', { exact: true }).fill(original.operation_id);
    await reopened.getByRole('button', { name: 'Check saved waitlist policy', exact: true }).press('Enter');
    const saved = reopened.getByRole('region', { name: 'Original waitlist policy decision', exact: true });
    await expect(saved).toContainText('25');
    await expect(saved).not.toContainText('Fictional confidential earlier policy.');
    const address = base + 'receipts/' + original.operation_id + '/';
    expect((await page.request.get(address, { headers: { Accept: 'application/json' } })).status()).toBe(403);
    await page.request.post('/fixture/waitlist-authority/?kind=policy');
    await json(reopened, address, undefined, staff, 403); expect(await facts(page)).toEqual(after);
    await page.request.post('/fixture/waitlist-authority/?kind=policy&restore=1');
    expect(await json(office, base + 'confirm/', original, staff)).toEqual(receipt);
    const owned = await json(page, `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`);
    expect(owned).toMatchObject({ entry_id: joined.entry_id, rank: 1 }); expect(await facts(page)).toEqual(after);
});

test('staff waitlist recovery keeps a later rejoin and competing priority after the original accepted removal is retried', async ({ page }) => {
    const ids = await ownerWaitlist(page), originalEntry = await joinOwnedWaitlist(page, ids);
    const base = `/sis/sections/${ids.section}/waitlist/`;
    const competitor = await json(page, base + 'review/', { student_id: ids.later_student, action: 'requested', entry_id: null }, staff);
    await json(page, base + 'confirm/', { ...competitor, student_id: ids.later_student }, staff);
    const office = await waitlistOffice(page, ids);
    await office.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    const row = office.getByRole('row').filter({ hasText: 'Fictional Browser Student' });
    const privacy = office.getByRole('region', { name: 'Student directory privacy', exact: true });
    const privacyReads = [];
    office.on('request', request => {
        if (request.url().endsWith('/directory-privacy/')) privacyReads.push(new URL(request.url()).pathname);
    });
    await row.getByRole('button', { name: 'Check directory privacy', exact: true }).press('Enter');
    await expect(privacy).toContainText('Fictional Browser Student');
    await office.getByRole('button', { name: 'Back to queue', exact: true }).press('Enter');
    await expect(row.locator('[data-waitlist-entry]')).toBeFocused();
    await expect(privacy).toHaveCount(0);
    await row.getByRole('button', { name: 'Review removal', exact: true }).click();
    await expect(privacy).toContainText('Fictional Browser Student');
    expect(privacyReads).toEqual(Array(2).fill('/sis/students/' + ids.student + '/directory-privacy/'));
    await office.getByLabel('Reason for removing this request').fill('  Fictional confidential removal evidence.  ');
    await office.getByRole('button', { name: 'Review waitlist removal', exact: true }).click();
    const reference = await office.getByRole('region', { name: 'Waitlist removal reference' }).locator('code').textContent();
    const receiptPath = base + `removal-receipts/${reference}/`;
    await json(office, receiptPath, undefined, staff, 404);
    let original, receipt, count = 0;
    await office.route(`**/sections/${ids.section}/waitlist/confirm/`, async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++count === 1) {
            original = command; const response = await route.fetch(); expect(response.status()).toBe(200);
            receipt = await response.json(); return route.abort('failed');
        }
        expect(command).toEqual(original); return route.continue();
    });
    await office.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    const rejoined = await joinOwnedWaitlist(page, ids);
    expect(rejoined).toMatchObject({ rank: 2 }); expect(rejoined.entry_id).not.toBe(originalEntry.entry_id);
    const after = await facts(page);
    await office.route('**' + receiptPath, route => route.fulfill({ status: 404, json: {} }), { times: 1 });
    const check = office.getByRole('button', { name: 'Check saved waitlist removal', exact: true });
    await check.press('Enter');
    await expect(office.getByRole('alert').filter({ hasText: 'The saved removal could not be verified yet.' })).toBeFocused();
    await expect(office.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    const accepted = office.waitForResponse(response => new URL(response.url()).pathname === receiptPath);
    await check.press('Enter');
    const saved = await accepted;
    expect(saved.request().method()).toBe('GET');
    expect(await saved.json()).toEqual(receipt);
    await expect(office.locator('#drawer-body')).toContainText('original selected request');
    expect(original.entry_id).toBe(originalEntry.entry_id); expect(count).toBe(1); expect(await facts(page)).toEqual(after);
    await json(page, receiptPath, undefined, {}, 403);
    await office.unroute(`**/sections/${ids.section}/waitlist/confirm/`);
    expect(await json(office, base + 'confirm/', original, staff)).toEqual(receipt); expect(await facts(page)).toEqual(after);
    await office.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    const queue = await json(office, base, undefined, staff);
    expect(queue.items.map(item => item.student_id)).toEqual([ids.later_student, ids.student]);
    expect(queue.items[1].entry_id).toBe(rejoined.entry_id);
    await office.reload();
    await office.getByRole('button', { name: ids.course_code + '-01', exact: true }).click();
    await office.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    const finder = office.getByRole('button', { name: 'Find saved waitlist removal', exact: true });
    await finder.press('Enter');
    const field = office.getByLabel('Waitlist removal reference', { exact: true });
    await field.fill(reference);
    let removalReads = 0;
    await office.route('**' + receiptPath, route => ++removalReads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable removal receipt.' } }) : route.continue());
    await check.press('Enter');
    await expect(office.getByRole('alert').filter({ hasText: 'The saved removal could not be read.' })).toBeFocused();
    await expect(field).toHaveValue(reference);
    const lookup = office.waitForResponse(response => new URL(response.url()).pathname === receiptPath);
    await check.press('Enter');
    const result = await lookup;
    expect(result.headers()['cache-control']).toContain('no-store');
    expect(result.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await result.json()).toEqual(receipt);
    await expect(office.locator('#drawer-body')).toContainText(originalEntry.entry_id);
    await expect(office.locator('#drawer-body')).not.toContainText(rejoined.entry_id);
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional confidential removal evidence.');
    await office.getByRole('button', { name: 'View current waitlist', exact: true }).press('Enter');
    await expect(finder).toBeFocused();
    expect(removalReads).toBe(2);
    const owned = await json(page, `/portal/api/waitlists/${ids.student}/`);
    expect(owned.items.find(item => item.entry_id === originalEntry.entry_id).status).toBe('removed');
    expect(JSON.stringify(owned)).not.toMatch(/confidential|actor_id|review_token/);
    await page.locator('#campus-notifications-open').click();
    await page.getByRole('button', { name: 'View waitlist outcome', exact: true }).click();
    await expect(page).toHaveURL(new RegExp(`/waitlists/${originalEntry.entry_id}/$`));
    const exact = page.locator('#campus-service-content');
    await expect(exact).toContainText('Removed by registrar review');
    await expect(exact).toContainText('Any later request is a separate record.');
    await expect(exact).not.toContainText('Fictional confidential removal evidence.');
    await expect(exact.getByRole('button', { name: 'Withdraw waitlist request', exact: true })).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page }).include('#campus-service-content')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect((await post(office, base + 'confirm/', original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    await exact.getByRole('link', { name: 'Back to your waitlist requests', exact: true }).press('Enter');
    const historyDialog = page.getByRole('dialog');
    const removed = historyDialog.locator(`[data-waitlist-entry="${originalEntry.entry_id}"]`);
    const replacement = historyDialog.locator(`[data-waitlist-entry="${rejoined.entry_id}"]`);
    await expect(removed.getByRole('heading')).toBeFocused();
    await expect(removed.getByRole('button', { name: 'Waitlist options', exact: true })).toHaveCount(0);
    await expect(replacement.getByRole('button', { name: 'Waitlist options', exact: true })).toBeVisible();
    await expect(page).toHaveURL(/\/portal\/student\/registration\/$/);
    await historyDialog.getByRole('button', { name: 'Close details' }).press('Enter');
    await expect(page.getByRole('button', { name: 'Your waitlist requests', exact: true })).toBeFocused();
    await page.goto(`/portal/student/${ids.student}/waitlists/${originalEntry.entry_id}/`);
    await expect(exact).toContainText('Removed by registrar review');
    const historyPath = `/portal/api/waitlists/${ids.student}/`;
    const savedPath = `${historyPath}requests/${originalEntry.entry_id}/`;
    const ownerBase = historyPath + `sections/${ids.section}/`;
    let latest = rejoined;
    for (let i = 0; i < 9; i++) {
        const withdrawal = await json(page, ownerBase + 'review/', { action: 'cancelled', entry_id: latest.entry_id });
        await json(page, ownerBase + 'confirm/', withdrawal);
        latest = await joinOwnedWaitlist(page, ids);
        expect(latest.rank).toBe(2);
    }
    const first = await json(page, historyPath);
    expect(first.items).toHaveLength(10);
    expect(first.next_after).toBe(rejoined.entry_id);
    const older = await json(page, historyPath + '?after=' + first.next_after);
    expect(older.items.map(row => row.entry_id)).toEqual([originalEntry.entry_id]);
    const beforeReturn = await facts(page);
    const reads = [];
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.pathname === historyPath || url.pathname === savedPath) reads.push(url.pathname + url.search);
    });
    await exact.getByRole('link', { name: 'Back to your waitlist requests', exact: true }).press('Enter');
    const direct = historyDialog.getByRole('button', { name: 'Open the saved waitlist request', exact: true });
    await expect(direct).toBeVisible();
    expect(reads).toEqual([historyPath]);
    await page.route('**' + savedPath, route => route.fulfill({ status: 409, json: {} }), { times: 1 });
    await direct.press('Enter');
    await expect(historyDialog.getByRole('alert')).toBeFocused();
    await historyDialog.getByRole('button', { name: 'Retry waitlist request read', exact: true }).press('Enter');
    await expect(historyDialog).toContainText('Removed by registrar review');
    await expect(historyDialog.getByRole('button', { name: 'Waitlist options', exact: true })).toHaveCount(0);
    await historyDialog.getByRole('button', { name: 'Back to your waitlist requests', exact: true }).press('Enter');
    await expect(direct).toBeFocused();
    expect(reads).toEqual([historyPath, savedPath, savedPath, historyPath]);
    expect(await facts(page)).toEqual(beforeReturn);
});

test('staff waitlist recovery ignores a retired accepted queue after real read and removal authority is revoked', async ({ page }) => {
    const ids = await ownerWaitlist(page), joined = await joinOwnedWaitlist(page, ids), office = await waitlistOffice(page, ids);
    await office.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    const base = `/sis/sections/${ids.section}/waitlist/`;
    await expect(office.getByRole('button', { name: 'Refresh waitlist', exact: true })).toBeVisible();
    let release, arrive; const held = new Promise(resolve => { release = resolve; }), arrived = new Promise(resolve => { arrive = resolve; });
    let reads = 0;
    await office.route(`**/sections/${ids.section}/waitlist/`, async route => {
        if (++reads > 1) return route.continue();
        const response = await route.fetch(); expect(response.status()).toBe(200); arrive(); await held; return route.fulfill({ response });
    });
    await office.getByRole('button', { name: 'Refresh waitlist', exact: true }).click(); await arrived;
    await office.getByRole('button', { name: 'Back to section', exact: true }).click();
    const before = await facts(page); await page.request.post('/fixture/waitlist-authority/');
    await office.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    const returned = office.waitForResponse(response => new URL(response.url()).pathname === base); release(); await returned;
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional Browser Student');
    expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/waitlist-authority/?restore=1');
    await office.goto('/admin/workspace/sections/');
    await office.getByRole('button', { name: ids.course_code + '-01', exact: true }).click();
    await office.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await office.getByRole('button', { name: 'Review removal', exact: true }).click();
    await office.getByLabel('Reason for removing this request').fill('Fictional confidential refused removal.');
    await office.getByRole('button', { name: 'Review waitlist removal', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Confirm waitlist change', exact: true })).toBeEnabled();
    await page.request.post('/fixture/waitlist-authority/');
    await office.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    expect(await facts(page)).toEqual(before);
    const current = await json(page, `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`);
    expect(current.entry_id).toBe(joined.entry_id);
});

async function staffBypass(page, recoverReview = false) {
    const ids = await ownerWaitlist(page), base = `/sis/sections/${ids.section}/waitlist/`;
    const earlier = await json(page, base + 'review/', { student_id: ids.later_student,
        action: 'requested', entry_id: null }, staff);
    await json(page, base + 'confirm/', { ...earlier, student_id: ids.later_student }, staff);
    const ownerBase = `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`;
    const request = await json(page, ownerBase + 'review/', { action: 'requested', entry_id: null });
    await json(page, ownerBase + 'confirm/', request);
    const entry = await json(page, ownerBase);
    expect(entry.rank).toBe(2);
    const removal = await staffDropReview(page, ids.occupant_student, ids.section);
    await json(page, '/sis/registrations/drop/', { ...removal, student_id: ids.occupant_student,
        section_id: ids.section }, staff);
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff);
    office.on('pageerror', error => diagnostics.get(page).push(error.message));
    await office.goto('/admin/workspace/sections/');
    await office.getByRole('button', { name: ids.course_code + '-01', exact: true }).click();
    await office.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await office.getByRole('button', { name: 'Review priority bypass', exact: true }).click();
    await expect(office.getByRole('region', { name: 'Student directory privacy', exact: true }))
        .toContainText('Fictional Browser Student');
    await office.getByLabel('Institutional reason for this bypass').fill('  Fictional confidential reviewed priority exception.  ');
    if (recoverReview) {
        let first = true;
        await office.route('**/bypass/review/', route => first ? (first = false, route.fulfill({ status: 409,
            json: { error: 'Fictional interrupted source read.' } })) : route.continue());
    }
    await office.getByRole('button', { name: 'Review bypass and registration', exact: true }).click();
    if (recoverReview) {
        await expect(office.locator('#drawer-body')).toContainText('queue or registration details changed');
        await office.getByRole('button', { name: 'Refresh bypass review', exact: true }).click();
    }
    await expect(office.getByRole('button', { name: 'Confirm bypass and register', exact: true })).toBeEnabled();
    return { ids, base, ownerBase, entry, office };
}

test('staff bypass recovery retains an original billed registration after the owner later withdraws', async ({ page }) => {
    const { ids, base, ownerBase, entry, office } = await staffBypass(page, true);
    let original, receipt, count = 0;
    await office.route('**/bypass/confirm/', async route => {
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++count === 1) {
            original = command; const response = await route.fetch(); expect(response.status()).toBe(200);
            receipt = await response.json(); return route.abort('failed');
        }
        expect(command).toEqual(original); return route.continue();
    });
    await office.getByRole('button', { name: 'Confirm bypass and register', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true });
    await expect(retry).toBeEnabled(); await expect(office.getByRole('button', { name: 'Revise reason', exact: true })).toBeDisabled();
    const accepted = await facts(page);
    expect(accepted).toMatchObject({ balance_minor: 10000, enrollment_id: receipt.enrollment_id });
    expect((await json(page, `/portal/api/waitlists/${ids.student}/`)).items[0].status).toBe('registered');
    await page.goto('/portal/student/registration/'); await drop(page);
    const withdrawn = await facts(page); expect(withdrawn).not.toEqual(accepted);
    const proofResponse = office.waitForResponse(r => r.url().includes('/bypass/receipts/'));
    await office.getByRole('button', { name: 'Check saved waitlist bypass', exact: true }).press('Enter');
    const verified = await proofResponse;
    expect(verified.status()).toBe(200);
    expect(verified.request().method()).toBe('GET');
    expect(verified.headers()['cache-control']).toContain('no-store');
    expect(verified.headers()['phpdebugbar-id']).toBeUndefined();
    const recovered = await verified.json();
    expect(recovered).toEqual({ ...receipt, section_id: ids.section, student_id: ids.student });
    await expect(office.locator('#drawer-body')).toContainText('original accepted registration result');
    await expect(office.locator('#drawer-body')).toContainText(receipt.enrollment_id);
    expect(count).toBe(1); expect(await facts(page)).toEqual(withdrawn);
    await office.unroute('**/bypass/confirm/');
    expect(await json(office, base + 'bypass/confirm/', original, staff)).toEqual(receipt);
    expect(await facts(page)).toEqual(withdrawn);
    const history = await json(office, base + 'bypass/history/', undefined, staff);
    expect(history.items[0]).toMatchObject({ entry_id: entry.entry_id, enrollment_id: receipt.enrollment_id,
        reason: 'Fictional confidential reviewed priority exception.' });
    await office.getByRole('button', { name: 'Back to queue', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Fictional Later Student');
    await expect(office.getByRole('button', { name: 'Review priority bypass', exact: true })).toHaveCount(0);
    const privacy = office.getByRole('region', { name: 'Student directory privacy', exact: true });
    await office.getByRole('button', { name: 'Bypass decision history', exact: true }).press('Enter');
    const record = office.getByRole('article', { name: 'Fictional Browser Student', exact: true });
    await record.getByRole('button', { name: 'Check directory privacy', exact: true }).press('Enter');
    await expect(privacy).toContainText('Fictional Browser Student');
    await expect(office.locator('#drawer-body')).not.toContainText('confidential reviewed priority');
    const reread = office.waitForResponse(response =>
        response.url().endsWith(base + 'bypass/history/?through=' + history.through));
    await office.getByRole('button', { name: 'Back to bypass history', exact: true }).press('Enter');
    expect((await reread).status()).toBe(200);
    await expect(record).toBeFocused();
    await expect(privacy).toHaveCount(0);
    await record.getByRole('button', { name: 'Review this bypass in enrollment history' }).press('Enter');
    await expect(office.locator('[data-enrollment-history="' + receipt.enrollment_id + '"]')).toBeFocused();
    await expect(office.locator('#drawer-body')).not.toContainText('confidential reviewed priority');
    const reloaded = office.waitForResponse(r => r.url().endsWith(base + 'bypass/history/?through=' + history.through));
    await office.getByRole('button', { name: 'Back to bypass history', exact: true }).press('Enter');
    expect((await reloaded).status()).toBe(200);
    await expect(record).toBeFocused();
    await office.getByRole('button', { name: 'Back to queue', exact: true }).press('Enter');
    const finder = office.getByRole('button', { name: 'Find a saved waitlist bypass', exact: true });
    await finder.press('Enter');
    await office.getByLabel('Waitlist bypass reference', { exact: true }).fill(original.operation_id);
    await office.getByRole('button', { name: 'Check saved waitlist bypass', exact: true }).press('Enter');
    await expect(privacy).toContainText('Fictional Browser Student');
    await expect(office.locator('#drawer-body')).toContainText(receipt.enrollment_id);
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional confidential reviewed priority exception.');
    const trace = office.getByRole('button', { name: 'Review this bypass in enrollment history', exact: true });
    await trace.press('Enter');
    const attempt = office.locator('[data-enrollment-history="' + receipt.enrollment_id + '"]');
    await expect(attempt).toBeFocused();
    await expect(attempt.locator('..')).toContainText('Current records removed during add/drop');
    const originalPath = base + 'bypass/receipts/' + original.operation_id + '/';
    await office.route('**' + originalPath, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await office.getByRole('button', { name: 'Back to saved waitlist bypass' }).press('Enter');
    const reference = office.getByLabel('Waitlist bypass reference', { exact: true });
    await expect(reference).toHaveValue(original.operation_id);
    await expect(reference).toHaveJSProperty('readOnly', true);
    await expect(trace).toHaveCount(0);
    await office.getByRole('button', { name: 'Check saved waitlist bypass', exact: true }).press('Enter');
    await expect(trace).toBeFocused();
    await expect(privacy).toContainText('Fictional Browser Student');
    await office.getByRole('button', { name: 'Back to queue', exact: true }).click();
    await expect(finder).toBeFocused();
    expect((await page.request.get(base + 'bypass/receipts/' + original.operation_id + '/', {
        headers: { Accept: 'application/json' },
    })).status()).toBe(403);
    const ownerRequests = await json(page, `/portal/api/waitlists/${ids.student}/`);
    expect(JSON.stringify(ownerRequests)).not.toMatch(/confidential|priority_bypass|actor_id/);
    const result = await json(page, `/portal/api/students/${ids.student}/enrollment-outcomes/${receipt.enrollment_id}/`);
    expect(result).toMatchObject({ waitlist_entry_id: entry.entry_id, status: 'dropped' });
    expect(JSON.stringify(result)).not.toMatch(/confidential|priority_bypass|actor_id/);

    expect((await post(office, base + 'bypass/confirm/', original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await facts(page)).toEqual(withdrawn);
});

test('staff bypass recovery clears a genuinely revoked confirmation and preserves an accepted result on later revoked retry', async ({ page }) => {
    const { ids, base, office } = await staffBypass(page), before = await facts(page);
    await page.request.post('/fixture/waitlist-bypass-authority/');
    await office.getByRole('button', { name: 'Confirm bypass and register', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(office.locator('#drawer-body')).not.toContainText('confidential'); expect(await facts(page)).toEqual(before);
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional Browser Student');
    await expect(office.locator('#drawer-title')).toHaveText('Registration record unavailable');
    await page.request.post('/fixture/waitlist-bypass-authority/?restore=1');
    // Reopen the current queue; an earlier refused review cannot be revived by restoring a duty.
    await office.goto('/admin/workspace/sections/');
    await office.getByRole('button', { name: ids.course_code + '-01', exact: true }).click();
    await office.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await office.getByRole('button', { name: 'Review priority bypass', exact: true }).click();
    await office.getByLabel('Institutional reason for this bypass').fill('Fictional confidential fresh exception.');
    await office.getByRole('button', { name: 'Review bypass and registration', exact: true }).click();
    let original, receipt;
    await office.route('**/bypass/confirm/', async route => {
        original = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json();
        return route.abort('failed');
    });
    await office.getByRole('button', { name: 'Confirm bypass and register', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    const accepted = await facts(page); await office.unroute('**/bypass/confirm/');
    await page.request.post('/fixture/waitlist-bypass-authority/');
    await office.getByRole('button', { name: 'Check saved waitlist bypass', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(office.locator('#drawer-body')).not.toContainText('confidential'); expect(await facts(page)).toEqual(accepted);
    await page.request.post('/fixture/waitlist-bypass-authority/?restore=1');
    expect(await json(office, base + 'bypass/confirm/', original, staff)).toEqual(receipt);
    expect(await facts(page)).toEqual(accepted);
});

test('waitlist recovery preserves a later cancellation and rejoin when the original uncertain join is retried', async ({ page, context }) => {
    const ids = await ownerWaitlist(page), ownerBase = `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`;
    const before = await facts(page);
    await page.route(`**/portal/api/waitlists/${ids.student}/`, route => route.fulfill({ status: 409,
        json: { error: 'Fictional temporary request-page failure.' } }), { times: 1 });
    await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    await page.getByRole('button', { name: 'Retry request page', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('no recorded waitlist requests');
    await page.getByRole('button', { name: 'Back to registration', exact: true }).click();
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    let original = null, accepted = null, lost = false, writes = 0;
    await page.route('**' + ownerBase + 'confirm/', async route => {
        writes++;
        const command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (!lost) {
            lost = true; original = command;
            const response = await route.fetch(); expect(response.status()).toBe(200); accepted = await response.json(); return route.abort('failed');
        }
        expect(command).toEqual(original); return route.continue();
    });
    await page.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'The result is uncertain.' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Back to waitlist', exact: true })).toBeDisabled();
    await page.keyboard.press('Escape'); await expect(page.getByRole('dialog')).toBeVisible();
    expect(await facts(page)).toMatchObject({ persons: before.persons, students: before.students, student_credits: 0, balance_minor: null });
    const other = await context.newPage(); await other.goto('/portal/student/registration/');
    const first = await json(other, ownerBase);
    const cancellation = await json(other, ownerBase + 'review/', { action: 'cancelled', entry_id: first.entry_id });
    const cancelled = await json(other, ownerBase + 'confirm/', cancellation);
    const staffBase = `/sis/sections/${ids.section}/waitlist/`;
    const later = await json(other, staffBase + 'review/', { student_id: ids.later_student, action: 'requested', entry_id: null }, staff);
    await json(other, staffBase + 'confirm/', { ...later, student_id: ids.later_student }, staff);
    const rejoin = await json(other, ownerBase + 'review/', { action: 'requested', entry_id: null });
    await json(other, ownerBase + 'confirm/', rejoin);
    const current = await json(other, ownerBase);
    expect(current.entry_id).not.toBe(first.entry_id); expect(current.rank).toBe(2);
    const preserved = await facts(other);
    const receiptPath = ownerBase + `receipts/${accepted.operation_id}/`;
    await page.route('**' + receiptPath, route => route.fulfill({ status: 404, json: {} }), { times: 1 });
    const check = page.getByRole('button', { name: 'Check saved waitlist change', exact: true });
    await check.press('Enter');
    await expect(page.getByRole('alert').filter({ hasText: 'The saved waitlist change could not be verified yet.' })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    const savedRead = page.waitForResponse(response => new URL(response.url()).pathname === receiptPath);
    await check.press('Enter');
    const saved = await savedRead;
    expect(saved.request().method()).toBe('GET');
    expect(saved.headers()['cache-control']).toContain('no-store');
    expect(saved.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await saved.json()).toEqual(accepted);
    expect(writes).toBe(1);
    expect(await json(other, ownerBase + `receipts/${cancelled.operation_id}/`)).toEqual(cancelled);
    await json(page, receiptPath, undefined, { 'X-Fictional-Outsider': '1' }, 403);
    await expect(page.getByRole('dialog')).toContainText('This is the original result.');
    await expect(page.getByRole('dialog')).toContainText(accepted.operation_id);
    expect(await facts(page)).toEqual(preserved);
    const source = page.getByRole('button', { name: 'View the request from this confirmation', exact: true });
    const detailPath = `/portal/api/waitlists/${ids.student}/requests/${first.entry_id}/`;
    await page.route('**' + detailPath, route => route.fulfill({ status: 409, json: {} }), { times: 1 });
    await source.press('Enter');
    await expect(page.getByRole('dialog').getByRole('alert')).toBeFocused();
    const detailRead = page.waitForResponse(response => new URL(response.url()).pathname === detailPath);
    await page.getByRole('button', { name: 'Retry waitlist request read', exact: true }).press('Enter');
    expect(await (await detailRead).json()).toMatchObject({ entry_id: first.entry_id, status: 'cancelled' });
    await expect(page.getByRole('dialog').getByRole('button', { name: 'Waitlist options', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Back to saved waitlist change', exact: true }).press('Enter');
    await expect(source).toBeFocused();
    await page.getByRole('button', { name: 'View current waitlist', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Current place 2 of 2');
    expect(await json(page, ownerBase)).toMatchObject({ entry_id: current.entry_id, rank: 2 });
    expect(await json(page, ownerBase + 'confirm/', original)).toEqual(accepted); expect(await facts(page)).toEqual(preserved);
    await other.close();
});

test('waitlist recovery clears a genuinely refused owner context and ignores an older accepted request page', async ({ page, context }) => {
    const ids = await ownerWaitlist(page), ownerBase = `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`;
    const review = await json(page, ownerBase + 'review/', { action: 'requested', entry_id: null });
    const accepted = await json(page, ownerBase + 'confirm/', review);
    const before = await facts(page);
    let release, entered;
    const held = new Promise(resolve => { release = resolve; }), reached = new Promise(resolve => { entered = resolve; });
    await page.route(`**/portal/api/waitlists/${ids.student}/`, async route => {
        const response = await route.fetch(); expect(response.status()).toBe(200);
        expect((await response.json()).items[0].entry_id).toBe(accepted.entry_id);
        entered(); await held; return route.fulfill({ response });
    });
    await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click(); await reached;
    await page.getByRole('button', { name: 'Close details', exact: true }).click(); await expect(page.getByRole('dialog')).toBeHidden();
    await page.route('**' + ownerBase, async route => {
        const response = await route.fetch({ headers: { ...route.request().headers(), 'X-Fictional-Outsider': '1' } });
        expect(response.status()).toBe(403); return route.fulfill({ response });
    });
    await page.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await page.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    await expect(page.getByRole('alert').filter({ hasText: /Private .*details.*cleared/ }).last()).toBeVisible();
    const reply = page.waitForResponse(response => new URL(response.url()).pathname === `/portal/api/waitlists/${ids.student}/` && response.status() === 200);
    release(); await reply;
    await expect(page.locator('#campus-dialog-body')).not.toContainText(ids.course_code);
    await expect(page.locator('main')).not.toContainText(ids.course_code);
    expect(await facts(page)).toEqual(before);
    const fresh = await context.newPage(); await fresh.goto('/portal/student/registration/');
    expect(await json(fresh, ownerBase)).toMatchObject({ entry_id: accepted.entry_id, rank: 1 });
    expect(await json(fresh, ownerBase + 'confirm/', review)).toEqual(accepted); expect(await facts(fresh)).toEqual(before);
    await fresh.close();
});

async function withdrawnAttempt(page) {
    const ids = await start(page, '?registration=withdrawal'); await register(page);
    const original = await facts(page); await page.request.post('/fixture/advance/?phase=withdrawal');
    await page.reload(); await drop(page);
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff);
    office.on('pageerror', error => diagnostics.get(page).push(error.message));
    return { ids, original, office,
        base: `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${original.enrollment_id}/reinstatement/` };
}
async function openHistoryOnly(office) {
    await office.goto('/admin/workspace/students/');
    await office.locator('#directory-search').fill('Browser Student'); await office.locator('#directory-search').press('Enter');
    await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await office.getByRole('button', { name: 'Registration history', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Refresh registration history', exact: true })).toBeVisible();
}

for (const registrar of [false, true]) {
    test(`early-drop continuation makes a separate billed registration through the ${registrar ? 'registrar' : 'owner'} review`, async ({ page }) => {
        const ids = await start(page, '?registration=early-return');
        await register(page);
        const original = await facts(page);
        const dropped = await drop(page);
        expect(dropped).toMatchObject({ academic_records_removed: true, cash_refund_issued: false });
        const removed = await facts(page);
        expect(removed).toMatchObject({ enrollment_id: null, credit_id: null, balance_minor: 0 });
        const status = `/portal/api/students/${ids.student}/enrollment-outcomes/${original.enrollment_id}/`;
        const closure = status + 'closure-charge/';
        const ownerCharge = await json(page, closure);
        expect(ownerCharge).toMatchObject({ enrollment_id: original.enrollment_id, course_charge: 'reversed',
            academic_records_removed: true, cash_refund_issued: false });
        expect(ownerCharge).not.toHaveProperty('operation_id');
        await json(page, closure, undefined, { 'X-Fictional-Outsider': '1' }, 403);
        expect(await json(page, status)).toMatchObject({ status: 'dropped', new_registration_section_id: ids.section,
            label_source: 'accepted', course_code: ids.course_code });

        const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff);
        const findOriginal = async () => {
            await openHistoryOnly(office);
            await office.getByLabel('Enrollment reference', { exact: true }).fill(original.enrollment_id);
            await office.getByRole('button', { name: 'Find enrollment in history', exact: true }).click();
            await expect(office.locator(`[data-enrollment-history="${original.enrollment_id}"]`)).toBeFocused();
        };
        const finder = office.getByRole('button', { name: 'Start a new registration for this section', exact: true });
        const review = office.getByRole('button', { name: 'Review registration', exact: true });
        const confirm = office.getByRole('button', { name: 'Confirm registration', exact: true });
        if (registrar) {
            await findOriginal();
            await finder.press('Enter');
            await expect(office.getByRole('combobox', { name: 'Course section', exact: true })).toBeDisabled();
            await expect(office.locator('#drawer-body')).toContainText(original.enrollment_id);
            await office.getByRole('button', { name: 'Back to the dropped attempt', exact: true }).press('Enter');
            await expect(finder).toBeFocused();
            await finder.press('Enter');
            await review.click();
            await expect(confirm).toBeEnabled();
            expect(await facts(page)).toEqual(removed);
            let confirmations = 0;
            await office.route('**/sis/registrations/', async route => {
                confirmations++;
                const response = await route.fetch();
                expect(response.status()).toBe(201);
                return route.abort('failed');
            });
            await confirm.click();
            const check = office.getByRole('button', { name: 'Check saved registration', exact: true });
            await expect(check).toBeEnabled();
            await check.click();
            expect(confirmations).toBe(1);
            await expect(office.getByText('The original confirmation created this enrollment.', { exact: true })).toBeVisible();
            await office.getByRole('button', { name: 'Back to the dropped attempt', exact: true }).press('Enter');
            await expect(finder).toBeFocused();
        } else {
            const action = page.getByRole('link', { name: 'Find this section for a new registration', exact: true });
            await page.getByRole('button', { name: 'View dropped or withdrawn enrollment status', exact: true }).click();
            await expect(action).toHaveAttribute('href', `/portal/student/registration/?section=${ids.section}`);
            const disclosure = page.getByText('Original drop or withdrawal charge outcome', { exact: true });
            await disclosure.press('Enter');
            await expect(disclosure.locator('..')).toContainText('did not issue a cash refund');
            expect(await facts(page)).toEqual(removed);
            await action.click();
            await register(page);
        }
        const replacement = await facts(page);
        expect(replacement).toMatchObject({ student_credits: 1, balance_minor: original.balance_minor });
        expect(replacement.enrollment_id).not.toBe(original.enrollment_id);
        expect(replacement.credit_id).not.toBe(original.credit_id);
        const originalStatus = await json(page, status);
        expect(originalStatus.status).toBe('dropped');
        expect(await json(page, closure)).toEqual(ownerCharge);
        expect(originalStatus.new_registration_section_id).toBeUndefined();
        const replacementStatus = await json(page, `/portal/api/students/${ids.student}/enrollment-outcomes/${replacement.enrollment_id}/`);
        expect(replacementStatus.status).toBe('registered');
        await findOriginal();
        await expect(office.locator('#drawer-body')).toContainText('Early drop');
        const chargePath = `/sis/students/${ids.student}/registration-history/${original.enrollment_id}/original-course-charge/`;
        const originalCharge = await json(office, chargePath, undefined, staff);
        expect(originalCharge).toEqual({ student_id: ids.student, section_id: ids.section, enrollment_id: original.enrollment_id,
            effective_on: dropped.effective_on, academic_records_removed: true, course_charge: 'reversed', cash_refund_issued: false });
        await json(page, chargePath, undefined, {}, 403);
        await json(office, chargePath.replace(original.enrollment_id, replacement.enrollment_id), undefined, staff, 404);
        await office.route(`**${chargePath}`, route => route.fulfill({ status: 409, json: {} }), { times: 1 });
        await office.getByRole('button', { name: 'View original course charge decision', exact: true }).press('Enter');
        const charge = office.getByRole('region', { name: 'Original course charge decision', exact: true });
        await expect(charge).toContainText('Retry this attempt');
        await charge.getByRole('button', { name: 'Retry original course charge read', exact: true }).press('Enter');
        await expect(charge).toContainText('reversal of this attempt’s original course charge');
        await expect(charge).toContainText('did not issue a cash refund');
        await finder.click(); await review.click();
        await expect(office.locator('#drawer-body')).toContainText('No new registration is needed.');
        await expect(confirm).toBeDisabled();
        if (!registrar) {
            await findOriginal();
            await page.request.post('/fixture/registration-history-authority/?finance=1');
            await office.getByRole('button', { name: 'View original course charge decision', exact: true }).click();
            await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
            await json(office, chargePath, undefined, staff, 403);
        }
        expect(await facts(page)).toEqual(replacement);
    });
}

test('reinstatement recovery preserves a later withdrawal and newer restoration after its original accepted reply is lost', async ({ page }) => {
    const { ids, original, office, base } = await withdrawnAttempt(page); await openReinstatement(office);
    let command, receipt, count = 0;
    await office.route('**/reinstatement/confirm/', async route => {
        const current = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        if (++count === 1) { command = current; const response = await route.fetch(); expect(response.status()).toBe(200);
            receipt = await response.json(); return route.abort('failed'); }
        expect(current).toEqual(command); return route.continue();
    });
    await office.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    const retry = office.getByRole('button', { name: 'Retry original request', exact: true }); await expect(retry).toBeEnabled();
    await expect(office.getByRole('button', { name: 'Revise reason', exact: true })).toBeDisabled();
    await page.goto('/portal/student/registration/'); await drop(page); const withdrawn = await facts(page);
    expect(withdrawn).toMatchObject({ enrollment_status: 'W', credit_id: original.credit_id, financial_digest: original.financial_digest });
    const check = office.getByRole('button', { name: 'Check saved reinstatement', exact: true });
    const receiptPath = base + 'receipts/' + command.operation_id + '/';
    await json(page, receiptPath, undefined, {}, 403);
    await office.route('**/reinstatement/receipts/**', route => route.fulfill({ status: 404, json: {} }), { times: 1 });
    await check.press('Enter');
    await expect(office.locator('#drawer-body')).toContainText('The saved result could not be verified');
    await expect(retry).toBeEnabled();
    await check.press('Enter');
    await expect(office.locator('#drawer-body')).toContainText('original accepted reinstatement result');
    expect(count).toBe(1); expect(await facts(page)).toEqual(withdrawn);
    await office.unroute('**/reinstatement/confirm/');
    let failHistory = true;
    await office.route('**/registration-history/', route => failHistory ? (failHistory = false, route.fulfill({ status: 409,
        json: { error: 'Fictional interrupted current history.' } })) : route.continue());
    const exactHistory = office.waitForRequest(req => req.url().endsWith('/registration-history/'));
    await office.getByRole('button', { name: 'View reinstated attempt history', exact: true }).press('Enter');
    const query = await exactHistory;
    expect(JSON.parse(new URLSearchParams(query.postData()).get('_workspace_json')))
        .toEqual({ enrollment_id: original.enrollment_id });
    await office.getByRole('button', { name: 'Retry registration history page', exact: true }).click();
    await expect(office.locator(`[data-enrollment-history="${original.enrollment_id}"]`)).toBeFocused();
    await expect(office.locator('#drawer-body')).toContainText('Late drop / withdrawal');
    await expect(office.getByRole('button', { name: 'Reinstate this withdrawal', exact: true })).toHaveCount(0);
    await office.getByRole('button', { name: 'Back to saved reinstatement', exact: true }).press('Enter');
    await expect(office.getByRole('button', { name: 'View reinstated attempt history', exact: true })).toBeFocused();
    await office.getByRole('button', { name: 'View registration history', exact: true }).click();
    const history = await json(office, `/sis/students/${ids.student}/registration-history/`, {}, staff);
    expect(history.items[0].items.map(item => item.action)).toEqual(['registered', 'late_drop', 'reinstated', 'late_drop']);
    expect(await json(office, base + 'confirm/', command, staff)).toEqual(receipt); expect(await facts(page)).toEqual(withdrawn);
    await office.getByRole('button', { name: 'Reinstate this withdrawal', exact: true }).click();
    await office.getByLabel('Reason for reinstating this withdrawal').fill('Fictional later separately reviewed restoration.');
    await office.getByRole('button', { name: 'Review reinstatement', exact: true }).click();
    await office.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Enrollment reinstated.'); const later = await facts(page);
    expect(later).toMatchObject({ enrollment_id: original.enrollment_id, credit_id: original.credit_id,
        enrollment_status: original.enrollment_status, financial_digest: original.financial_digest });
    expect(await json(office, base + 'confirm/', command, staff)).toEqual(receipt); expect(await facts(page)).toEqual(later);
    expect(await json(office, receiptPath, undefined, staff)).toEqual(receipt);
    expect((await post(office, base + 'confirm/', command, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await facts(page)).toEqual(later);
});

test('reinstatement recovery reopens the original receipt after the confirmation tab is closed', async ({ page }) => {
    const { original, office, base } = await withdrawnAttempt(page);
    await openReinstatement(office);
    const referenceText = await office.getByText(/^Reinstatement reference: /).textContent();
    const operation = referenceText.split(' ').at(-1);
    const path = base + 'receipts/' + operation + '/';
    await json(office, path, undefined, staff, 404);
    let receipt;
    await office.route('**/reinstatement/confirm/', async route => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        receipt = await response.json();
        return route.abort('failed');
    });
    await office.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    expect(receipt.operation_id).toBe(operation);
    await office.close();

    await page.goto('/portal/student/registration/'); await drop(page);
    const withdrawn = await facts(page);
    expect(withdrawn).toMatchObject({ enrollment_status: 'W', credit_id: original.credit_id, financial_digest: original.financial_digest });
    const fresh = await page.context().newPage();
    await fresh.setExtraHTTPHeaders(staff);
    fresh.on('pageerror', error => diagnostics.get(page).push(error.message));
    let confirmations = 0;
    fresh.on('request', req => { if (req.url().endsWith('/reinstatement/confirm/')) confirmations++; });
    await openHistoryOnly(fresh);
    await fresh.getByLabel('Enrollment reference', { exact: true }).fill(original.enrollment_id);
    await fresh.getByRole('button', { name: 'Find enrollment in history', exact: true }).press('Enter');
    const finder = fresh.getByRole('button', { name: 'Find saved reinstatement', exact: true });
    await finder.press('Enter');
    const field = fresh.getByLabel('Reinstatement reference', { exact: true });
    await expect(field).toBeFocused();
    await field.fill(operation.toLowerCase());
    await fresh.route('**/reinstatement/receipts/**', route => route.fulfill({ status: 409, json: {} }), { times: 1 });
    const check = fresh.getByRole('button', { name: 'Check saved reinstatement', exact: true });
    await check.press('Enter');
    await expect(fresh.locator('#drawer-body')).toContainText('Check the same reference again');
    await expect(field).toHaveValue(operation);
    await check.press('Enter');
    const drawer = fresh.locator('#drawer-body');
    await expect(drawer).toContainText(operation);
    await expect(drawer).toContainText(original.enrollment_id);
    await expect(drawer).not.toContainText('Fictional registrar withdrawal correction.');
    const exact = fresh.getByRole('button', { name: 'View reinstated attempt history', exact: true });
    const backToReceipt = fresh.getByRole('button', { name: 'Back to saved reinstatement', exact: true });
    await exact.press('Enter');
    const reread = fresh.waitForResponse(response => response.url().endsWith(path));
    await backToReceipt.press('Enter');
    expect(await (await reread).json()).toEqual(receipt);
    await expect(exact).toBeFocused();
    await fresh.getByRole('button', { name: 'View registration history', exact: true }).press('Enter');
    await expect(finder).toBeFocused();
    await finder.press('Enter');
    await field.fill(operation);
    await page.request.post('/fixture/reinstatement-authority/');
    await check.press('Enter');
    await expect(drawer).toContainText('Private workflow details have been cleared');
    await expect(field).toHaveCount(0);
    expect(confirmations).toBe(0);
    expect(await facts(page)).toEqual(withdrawn);
});

test('reinstatement recovery retries a failed review and clears a genuinely revoked accepted-result retry', async ({ page }) => {
    const { office, base } = await withdrawnAttempt(page); await openReinstatement(office); const before = await facts(page);
    let first = true;
    await office.route('**/reinstatement/review/', route => first ? (first = false, route.fulfill({ status: 409,
        json: { error: 'Fictional interrupted review.' } })) : route.continue());
    await office.getByRole('button', { name: 'Refresh reinstatement review', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('The reinstatement details changed.');
    await office.getByRole('button', { name: 'Refresh reinstatement review', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Confirm reinstatement', exact: true })).toBeEnabled(); expect(await facts(page)).toEqual(before);
    let command, receipt;
    await office.route('**/reinstatement/confirm/', async route => {
        command = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const response = await route.fetch(); expect(response.status()).toBe(200); receipt = await response.json(); return route.abort('failed');
    });
    await office.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect(office.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    const accepted = await facts(page); await office.unroute('**/reinstatement/confirm/'); await page.request.post('/fixture/reinstatement-authority/');
    await office.getByRole('button', { name: 'Check saved reinstatement', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional registrar withdrawal correction.'); expect(await facts(page)).toEqual(accepted);
    await page.request.post('/fixture/reinstatement-authority/?restore=1');
    expect(await json(office, base + 'confirm/', command, staff)).toEqual(receipt); expect(await facts(page)).toEqual(accepted);
});

test('reinstatement recovery rejects an older accepted history after real registrar history access is revoked', async ({ page }) => {
    const { ids, office } = await withdrawnAttempt(page); await openHistoryOnly(office);
    const path = `/sis/students/${ids.student}/registration-history/`; let release, arrive, reads = 0;
    const held = new Promise(resolve => { release = resolve; }), arrived = new Promise(resolve => { arrive = resolve; });
    await office.route('**/registration-history/', async route => {
        if (++reads > 1) return route.continue();
        const response = await route.fetch(); expect(response.status()).toBe(200); arrive(); await held; return route.fulfill({ response });
    });
    await office.getByRole('button', { name: 'Refresh registration history', exact: true }).click(); await arrived;
    await office.getByRole('button', { name: 'Back to student', exact: true }).click(); const before = await facts(page);
    await page.request.post('/fixture/registration-history-authority/');
    await office.getByRole('button', { name: 'Registration history', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    const returned = office.waitForResponse(response => new URL(response.url()).pathname === path); release(); await returned;
    await expect(office.locator('#drawer-body')).not.toContainText('Late drop / withdrawal');
    await expect(office.getByRole('button', { name: 'Reinstate this withdrawal', exact: true })).toHaveCount(0); expect(await facts(page)).toEqual(before);
    await page.request.post('/fixture/registration-history-authority/?restore=1'); await openHistoryOnly(office);
    await expect(office.getByRole('button', { name: 'Reinstate this withdrawal', exact: true })).toBeVisible();
    await json(page, path, {}, {}, 403); expect(await facts(page)).toEqual(before);
});

test('a registrar reinstates the same late withdrawal with current duties, lost-response recovery and unchanged charges', async ({ page }) => {
    test.setTimeout(90000);
    const ids = await start(page, '?registration=withdrawal');
    await register(page);
    const original = await facts(page);
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await page.reload();
    const withdrawnReceipt = await drop(page);
    expect(withdrawnReceipt).toMatchObject({ academic_records_removed: false, cash_refund_issued: false, grade_code: 'W' });
    const withdrawn = await facts(page);
    expect(withdrawn).toMatchObject({ enrollment_id: original.enrollment_id, credit_id: original.credit_id,
        enrollment_status: 'W', student_credits: 1, balance_minor: 10000, financial_digest: original.financial_digest });
    const base = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/${original.enrollment_id}/reinstatement/`;
    await json(page, `${base}review/`, { reason: 'Fictional owner cannot reinstate.' }, {}, 403);
    const outcomePath = `/portal/student/${ids.student}/enrollments/${original.enrollment_id}/`;
    const outcomeApi = `/portal/api/students/${ids.student}/enrollment-outcomes/${original.enrollment_id}/`;
    const outcome = page.locator('#campus-service-content');
    const registrationTable = page.getByRole('table', { name: 'Your course registrations', exact: true });
    await expect(registrationTable.getByText('Withdrawn', { exact: true })).toBeVisible();
    const rowStatus = registrationTable.getByRole('button', { name: /^View enrollment status for / });
    const modal = page.getByRole('dialog');
    const affected = page.getByRole('button', { name: 'View dropped or withdrawn enrollment status', exact: true });
    await affected.press('Enter');
    await expect(modal).toContainText('Course withdrawal recorded');
    await expect(modal).toContainText('Course, section and term details are from this registration.');
    await modal.getByRole('button', { name: 'Close details', exact: true }).click();
    await expect(affected).toBeFocused();
    const unsent = page.getByLabel('Course code or title', { exact: true });
    await unsent.fill('Fictional unsent registration search');
    const modalReads = [];
    await page.route(`**${outcomeApi}`, route => {
        modalReads.push(new URL(route.request().url()).pathname);
        if (modalReads.length === 1) return route.fulfill({ status: 409, json: { error: 'Fictional private read diagnostic' } });
        return route.continue();
    });
    await rowStatus.press('Enter');
    await expect(modal.getByRole('alert')).toBeFocused();
    await modal.getByRole('button', { name: 'Refresh enrollment status', exact: true }).press('Enter');
    await expect(modal).toContainText('Course withdrawal recorded');
    await expect(modal).not.toContainText('Fictional private read diagnostic');
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('#campus-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await modal.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    await modal.getByRole('button', { name: 'Close details', exact: true }).press('Enter');
    await page.setViewportSize({ width: 1280, height: 900 });
    await expect(rowStatus).toBeFocused();
    await expect(unsent).toHaveValue('Fictional unsent registration search');
    expect(modalReads).toEqual([outcomeApi, outcomeApi]);
    await page.unroute(`**${outcomeApi}`);
    expect(await facts(page)).toEqual(withdrawn);
    await page.locator('#campus-notifications-open').click();
    await page.locator('.workspace-notification-dialog').getByRole('button', { name: 'View enrollment status' }).click();
    await expect(page).toHaveURL(new RegExp(outcomePath + '$'));
    await expect(outcome).toContainText('Course withdrawal recorded');
    await page.setExtraHTTPHeaders(staff);
    await openReinstatement(page);
    await page.request.post('/fixture/reinstatement-authority/');
    await page.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(page.getByLabel('Reason for reinstating this withdrawal')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm reinstatement', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(withdrawn);
    await page.request.post('/fixture/reinstatement-authority/?restore=1');
    await openReinstatement(page);
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    let accepted;
    await page.route(`**${base}confirm/`, async route => {
        accepted = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    }, { times: 1 });
    await page.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect.poll(async () => (await facts(page)).enrollment_status).toBe(original.enrollment_status);
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Enrollment reinstated.');
    expect(await facts(page)).toMatchObject({ enrollment_id: original.enrollment_id, credit_id: original.credit_id,
        balance_minor: 10000, financial_digest: original.financial_digest });
    await page.setExtraHTTPHeaders({});
    await page.goto(outcomePath);
    await expect(outcome).toContainText('Course registration reinstated');
    await expect(outcome).not.toContainText('Course withdrawal recorded');
    await outcome.getByRole('link', { name: 'Back to registration', exact: true }).press('Enter');
    await expect(page.getByRole('table', { name: 'Your course registrations' })).toContainText('Registered');
    await expect(rowStatus).toBeFocused();
    await rowStatus.press('Enter');
    await expect(modal).toContainText('Course registration reinstated');
    await modal.getByRole('button', { name: 'Close details', exact: true }).press('Enter');
    await expect(rowStatus).toBeFocused();
    const grades = await json(page, `/portal/api/students/${ids.student}/transcript/`);
    expect(grades.items[0].grade_code).toBeNull();
    await drop(page);
    const laterWithdrawal = await facts(page);
    await page.goto(outcomePath);
    await expect(outcome).toContainText('Course withdrawal recorded');
    await json(page, `${base}confirm/`, accepted, staff);
    expect(await facts(page)).toEqual(laterWithdrawal);
    const history = await json(page, `/sis/students/${ids.student}/registration-history/`, {}, staff);
    expect(history.items[0].items.map(item => item.action)).toEqual(['registered', 'late_drop', 'reinstated', 'late_drop']);
});

test('a retained waitlist detail cannot act on a genuine replacement request', async ({ page, context }) => {
    const ids = await ownerWaitlist(page);
    const first = await joinOwnedWaitlist(page, ids);
    const path = `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`;
    const dialog = page.getByRole('dialog');
    await page.getByRole('button', { name: 'Your waitlist requests', exact: true }).click();
    await dialog.getByRole('button', { name: 'View request details', exact: true }).click();
    await expect(dialog).toContainText('Waiting · current place 1');
    const other = await context.newPage();
    await other.goto('/portal/student/registration/');
    const withdrawal = await json(other,path+'review/',{action:'cancelled',entry_id:first.entry_id});
    await json(other,path+'confirm/',withdrawal);
    const replacement = await joinOwnedWaitlist(other,ids);
    expect(replacement.entry_id).not.toBe(first.entry_id);
    const before = await facts(other);
    await dialog.getByRole('button',{name:'Waitlist options',exact:true}).press('Enter');
    await expect(dialog.getByRole('alert')).toContainText('no longer the active request');
    await expect(dialog.getByRole('button',{name:'Withdraw waitlist request',exact:true})).toHaveCount(0);
    await dialog.getByRole('button',{name:'Back to waitlist',exact:true}).press('Enter');
    await expect(dialog).toContainText('Withdrawn from waitlist');
    await dialog.getByRole('button',{name:'Back to your waitlist requests',exact:true}).press('Enter');
    await expect(dialog.locator(`[data-waitlist-entry="${first.entry_id}"] h3`)).toBeFocused();
    await expect(dialog.locator(`[data-waitlist-entry="${replacement.entry_id}"]`)).toContainText('Waiting · current place 1');
    expect(await facts(page)).toEqual(before);
    await other.close();
});

test('owner reopens a waitlist change after tab loss and still reads the original request after rejoining', async ({ page, context }) => {
    const ids = await ownerWaitlist(page);
    const base = `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`;
    const changing = await context.newPage();
    await changing.goto('/portal/student/registration/');
    await changing.getByRole('button', { name: 'Waitlist options', exact: true }).click();
    await changing.getByRole('button', { name: 'View waitlist options', exact: true }).click();
    const reviewed = changing.waitForResponse(response => new URL(response.url()).pathname === base + 'review/');
    await changing.getByRole('button', { name: 'Join section waitlist', exact: true }).click();
    const review = await (await reviewed).json();
    const referencePanel = changing.getByRole('region', { name: 'Waitlist change reference' });
    const reference = await referencePanel.locator('code').textContent();
    expect(reference).toBe(review.operation_id);
    await expect(changing.getByRole('dialog')).not.toContainText(review.review_token);
    const path = `/portal/api/waitlists/${ids.student}/receipts/${reference}/`;
    await json(page, path, undefined, {}, 404);
    let saved, confirmations = 0;
    await changing.route('**' + base + 'confirm/', async route => {
        confirmations++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        saved = await response.json();
        await route.abort('failed');
    });
    await changing.getByRole('button', { name: 'Confirm waitlist change', exact: true }).click();
    await expect(changing.getByRole('button', { name: 'Retry original request', exact: true })).toBeEnabled();
    await changing.close();
    const cancellation = await json(page, base + 'review/', { action: 'cancelled', entry_id: saved.entry_id });
    const cancelled = await json(page, base + 'confirm/', cancellation);
    const replacement = await json(page, base + 'review/', { action: 'requested', entry_id: null });
    const rejoined = await json(page, base + 'confirm/', replacement);
    expect(rejoined.entry_id).not.toBe(saved.entry_id);
    const later = await facts(page);
    await json(page, path, undefined, { 'X-Fictional-Outsider': '1' }, 403);
    expect(await json(page, `/portal/api/waitlists/${ids.student}/receipts/${cancelled.operation_id}/`))
        .toEqual({ ...cancelled, section_id: ids.section, student_id: ids.student });
    await page.reload();
    await page.getByRole('button', { name: 'Find your saved waitlist change', exact: true }).click();
    const dialog = page.getByRole('dialog');
    const field = dialog.getByLabel('Waitlist change reference', { exact: true });
    await field.fill(reference);
    let reads = 0;
    await page.route('**' + path, route => ++reads === 1
        ? route.fulfill({ status: 409, json: { error: 'Fictional unavailable waitlist receipt.' } }) : route.continue());
    const check = dialog.getByRole('button', { name: 'Check saved waitlist change', exact: true });
    await check.press('Enter');
    await expect(dialog.getByRole('alert')).toBeFocused();
    await expect(field).toHaveValue(reference);
    const response = page.waitForResponse(reply => new URL(reply.url()).pathname === path);
    await check.press('Enter');
    const receipt = await response;
    expect(receipt.request().method()).toBe('GET');
    expect(receipt.headers()['cache-control']).toContain('no-store');
    expect(receipt.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await receipt.json()).toEqual({ ...saved, section_id: ids.section, student_id: ids.student });
    await expect(dialog.getByRole('heading', { name: 'Waitlist change recorded.', exact: true })).toBeFocused();
    const compare = dialog.getByRole('button', { name: 'Check current status of this request', exact: true });
    const exactRequest = `/portal/api/waitlists/${ids.student}/requests/${saved.entry_id}/`;
    await page.route('**' + exactRequest, route => route.fulfill({ status: 409, json: {} }), { times: 1 });
    await compare.press('Enter');
    await expect(dialog.getByRole('alert')).toBeFocused();
    await expect(dialog.getByRole('heading', { name: 'Waitlist change recorded.', exact: true })).toBeVisible();
    await compare.press('Enter');
    const current = dialog.getByRole('region', { name: 'Current status of this waitlist request', exact: true });
    await expect(current).toContainText('Withdrawn from waitlist');
    await expect(current).not.toContainText('position 1');
    const action = dialog.getByRole('button', { name: 'View the request from this confirmation', exact: true });
    const requestRead = page.waitForResponse(reply => new URL(reply.url()).pathname
        === `/portal/api/waitlists/${ids.student}/requests/${saved.entry_id}/`);
    await action.press('Enter');
    expect(await (await requestRead).json()).toMatchObject({ entry_id: saved.entry_id, status: 'cancelled' });
    await expect(dialog.getByRole('button', { name: 'Waitlist options', exact: true })).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Back to saved waitlist change', exact: true }).press('Enter');
    await expect(action).toBeFocused();
    expect(reads).toBe(2);
    expect(confirmations).toBe(1);
    expect(await json(page, base)).toMatchObject({ entry_id: rejoined.entry_id, rank: 1 });
    await page.route('**' + exactRequest, async route => {
        const real = await route.fetch();
        await route.fulfill({ response: real, json: { ...await real.json(), entry_id: rejoined.entry_id } });
    }, { times: 1 });
    await compare.press('Enter');
    await expect(dialog.getByRole('heading', { name: 'Waitlist change recorded.', exact: true })).toHaveCount(0);
    await expect(current).toHaveCount(0);
    expect(await facts(page)).toEqual(later);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('staff reopen a protected archived registered-credit correction after a later registration', async ({ page }) => {
    test.setTimeout(180000);
    const ids = await start(page, '?ceus=1');
    await register(page);
    const original = await facts(page);
    await drop(page);
    const removed = await facts(page);
    await page.request.post('/fixture/registered-credit-authority/?restore=1');

    const openArchive = async office => {
        await office.setExtraHTTPHeaders(staff);
        await openHistoryOnly(office);
        await office.getByLabel('Enrollment reference', { exact: true }).fill(original.enrollment_id);
        await office.getByRole('button', { name: 'Find enrollment in history', exact: true }).click();
        await office.getByRole('button', { name: 'Correct archived registered credits', exact: true }).click();
        return office.locator('#drawer-body');
    };
    const office = await page.context().newPage();
    const drawer = await openArchive(office);
    await drawer.getByLabel('Corrected registered credits', { exact: true }).fill('4.5');
    await drawer.getByLabel('Reason and institutional evidence', { exact: true }).fill('Fictional retained registration evidence.');
    await drawer.getByRole('checkbox', { name: /I verified the institutional registration evidence/ }).check();
    await drawer.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click();
    const archive = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/`
        + `${original.enrollment_id}/archived-registered-credits/`;
    const competing = { expected_version: 0, registered_milli: 4000, reason: 'Fictional separate registration evidence.' };
    const competingReview = await json(office, archive + 'review/', competing, staff);
    await json(office, archive + 'confirm/', {
        ...competing,
        operation_id: competingReview.operation_id,
        review_token: competingReview.review_token,
    }, staff);
    const stale = office.waitForResponse(response => response.url().endsWith(archive + 'confirm/'));
    await drawer.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click();
    expect((await stale).status()).toBe(409);
    await expect(drawer.getByRole('button', { name: 'Confirm registered-credit correction', exact: true })).toBeDisabled();
    await drawer.getByRole('button', { name: 'Revise correction', exact: true }).click();
    await expect(drawer).toContainText('Reviewed archive quantity: 4.');
    await expect(drawer.getByLabel('Corrected registered credits', { exact: true })).toHaveValue('4.5');
    await expect(drawer.getByLabel('Reason and institutional evidence', { exact: true }))
        .toHaveValue('Fictional retained registration evidence.');
    const acknowledgement = drawer.getByRole('checkbox', { name: /I verified the institutional registration evidence/ });
    await expect(acknowledgement).not.toBeChecked();
    await acknowledgement.check();
    await drawer.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click();
    const reference = await drawer.getByText(/^Registered-credit correction reference: /).textContent();
    const operation = reference.split(' ').at(-1);
    const confirmed = office.waitForResponse(response => response.url().endsWith('/archived-registered-credits/confirm/'));
    await drawer.getByRole('button', { name: 'Confirm registered-credit correction', exact: true }).click();
    expect((await confirmed).status()).toBe(200);
    await expect(drawer.getByRole('button', { name: 'Back to removed attempt history', exact: true })).toBeVisible();
    const corrected = await facts(page);
    expect(corrected).toMatchObject({
        enrollment_id: removed.enrollment_id,
        credit_id: removed.credit_id,
        financial_digest: removed.financial_digest,
        events: removed.events + 2,
    });
    await office.close();

    await register(page);
    const replacement = await facts(page);
    expect(replacement.enrollment_id).not.toBe(original.enrollment_id);
    const fresh = await page.context().newPage();
    await fresh.setExtraHTTPHeaders(staff);
    await openHistoryOnly(fresh);
    const directPath = `/sis/students/${ids.student}/archived-registered-credits/receipt/`;
    const directButton = fresh.getByRole('button', { name: 'Find an archived registered-credit correction by reference', exact: true });
    await directButton.press('Enter');
    const directInput = fresh.getByLabel('Registered-credit correction reference', { exact: true });
    await expect(directInput).toBeFocused();
    await directInput.fill(operation.toLowerCase());
    const directRead = fresh.waitForResponse(response => response.url().endsWith(directPath));
    await directInput.press('Enter');
    const directReceipt = await directRead;
    expect(directReceipt.status()).toBe(200);
    expect(directReceipt.headers()['cache-control']).toContain('no-store');
    expect(directReceipt.headers()['phpdebugbar-id']).toBeUndefined();
    const directBody = fresh.locator('#drawer-body');
    await expect(directBody).toContainText('Original registered-credit correction verified.');
    await expect(directBody).toContainText(original.enrollment_id);
    await expect(directBody).not.toContainText(replacement.enrollment_id);
    await expect(directBody).toContainText('4.5');
    await expect(directBody).not.toContainText('Fictional retained registration evidence.');
    await directBody.getByRole('button', { name: 'Back to registration history', exact: true }).press('Enter');
    await expect(directButton).toBeFocused();
    expect(await facts(page)).toEqual(replacement);
    const reopened = await openArchive(fresh);
    const compare = archive + 'compare/';
    const later = { later_enrollment_id: replacement.enrollment_id };
    await json(page, compare, later, {}, 403);
    await json(fresh, compare, { later_enrollment_id: original.enrollment_id }, staff, 404);
    const field = reopened.getByLabel('Later enrollment reference', { exact: true });
    await reopened.getByLabel('Reason and institutional evidence', { exact: true }).fill('Fictional unfinished draft.');
    await field.fill(original.enrollment_id);
    await field.press('Enter');
    await expect(reopened).toContainText('Enter a different 26-character enrollment reference.');
    await field.fill(replacement.enrollment_id.toLowerCase());
    await fresh.route('**/archived-registered-credits/compare/', route => route.abort('failed'), { times: 1 });
    await field.press('Enter');
    await expect(reopened).toContainText('The comparison could not be loaded.');
    const compared = fresh.waitForResponse(response => response.url().endsWith(compare));
    await field.press('Enter');
    const response = await compared;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await response.json()).toMatchObject({ ...later, enrollment_id: original.enrollment_id,
        archived_registered_milli: 4500, later_registered_milli: 3000, same_registration_pursuit: true });
    await expect(reopened).toContainText('Program pursuit at registration — same pursuit');
    await expect(reopened).toContainText('Later enrollment registered');
    await expect(reopened.getByRole('heading', { name: 'Later enrollment credits' })).toBeFocused();
    await expect(reopened).toContainText('Current quantity is 3.');
    await expect(reopened).toContainText('4.5');
    await expect(reopened.getByLabel('Reason and institutional evidence')).toHaveValue('Fictional unfinished draft.');
    await fresh.setViewportSize({ width: 360, height: 800 });
    expect((await new AxeBuilder({ page: fresh }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    await reopened.getByRole('button', { name: 'Clear enrollment comparison' }).click();
    await expect(field).toBeFocused();
    await expect(reopened).not.toContainText(replacement.enrollment_id);
    expect(await facts(page)).toEqual(replacement);
    const replacementReceipt = `/sis/students/${ids.student}/sections/${ids.section}/enrollments/`
        + `${replacement.enrollment_id}/archived-registered-credits/receipts/${operation}/`;
    await json(fresh, replacementReceipt, undefined, staff, 404);
    await reopened.getByRole('button', { name: 'Find saved registered-credit correction', exact: true }).click();
    await reopened.getByLabel('Registered-credit correction reference', { exact: true }).fill(operation.toLowerCase());
    await reopened.getByRole('button', { name: 'Check saved registered-credit correction', exact: true }).click();
    await expect(reopened).toContainText('4.5');
    await expect(reopened).toContainText(operation);
    await reopened.getByRole('button', { name: 'Back to removed attempt history', exact: true }).click();
    await reopened.getByRole('button', { name: 'Correct archived registered credits', exact: true }).click();
    await reopened.getByRole('button', { name: 'Archived registered-credit correction history', exact: true }).click();
    await expect(reopened.getByRole('heading', { name: 'Archived registered-credit correction history', exact: true }))
        .toBeFocused();
    await expect(reopened.getByRole('article').last()).toContainText('4.5');
    await reopened.getByRole('button', { name: 'Back to correction', exact: true }).click();
    await reopened.getByRole('button', { name: 'Find saved registered-credit correction', exact: true }).click();
    await reopened.getByLabel('Registered-credit correction reference', { exact: true }).fill(operation);
    expect((await page.request.post('/fixture/registered-credit-authority/')).ok()).toBe(true);
    await json(fresh, archive + 'history/', {}, staff, 403);
    const denied = fresh.waitForResponse(response => response.url().endsWith(`/receipts/${operation}/`));
    await reopened.getByRole('button', { name: 'Check saved registered-credit correction', exact: true }).click();
    expect((await denied).status()).toBe(403);
    await expect(reopened).toContainText('Private workflow details have been cleared');
    await expect(reopened).not.toContainText('4.5');
    expect((await page.request.post('/fixture/registered-credit-authority/?restore=1')).ok()).toBe(true);
    const verification = await openArchive(await page.context().newPage());
    const verificationPage = verification.page();
    await verification.getByRole('button', { name: 'Archived registered-credit correction history', exact: true }).click();
    await expect(verification.getByRole('article').last()).toContainText('4.5');
    await verification.getByRole('button', { name: 'Back to correction', exact: true }).click();
    await verification.getByLabel('Corrected registered credits', { exact: true }).fill('5');
    await verification.getByLabel('Reason and institutional evidence', { exact: true })
        .fill('Fictional evidence for a mismatched review response.');
    await verification.getByRole('checkbox', { name: /I verified the institutional registration evidence/ }).check();
    await verificationPage.route(`**${archive}review/`, async route => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        const plan = await response.json();
        await route.fulfill({ response, json: { ...plan, enrollment_id: replacement.enrollment_id } });
    }, { times: 1 });
    await verification.getByRole('button', { name: 'Review registered-credit correction', exact: true }).click();
    await expect(verification).toContainText('Private workflow details have been cleared');
    await expect(verification.getByRole('button', { name: 'Confirm registered-credit correction', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(replacement);
});

test('old drop links and refreshes cannot select a replacement enrollment', async ({ page, context }) => {
    const ids = await start(page);
    await register(page);
    const original = await facts(page);
    const path = '/portal/api/drop-review/';
    const data = { student_id: ids.student, section_id: ids.section };
    await json(page, path, data, {}, 422);
    const other = await context.newPage();
    await other.goto('/portal/student/registration/');
    const stale = await context.newPage();
    await stale.goto('/portal/student/registration/');
    const action = tab => tab.getByRole('button', { name: 'Drop / withdraw', exact: true });
    await expect(action(stale)).toBeVisible();
    await action(other).click();
    const confirm = tab => tab.getByRole('button', { name: 'Confirm drop / withdrawal', exact: true });
    await expect(confirm(other)).toBeEnabled();
    await drop(page);
    await register(page);
    const current = await facts(page);
    expect(current.enrollment_id).toBeTruthy();
    expect(current.enrollment_id).not.toBe(original.enrollment_id);
    for (const [tab, trigger] of [[other, other.getByRole('button', { name: 'Refresh review' })], [stale, action(stale)]]) {
        const result = tab.waitForResponse(response => response.url().endsWith(path));
        await trigger.press('Enter');
        const reply = await result;
        expect(reply.status()).toBe(409);
        expect(reply.headers()['cache-control']).toContain('no-store');
        expect(JSON.parse(new URLSearchParams(reply.request().postData()).get('_workspace_json')))
            .toMatchObject({ enrollment_id: original.enrollment_id });
        await expect(tab.getByRole('alert').filter({ hasText: 'This registration changed' })).toBeFocused();
        await expect(confirm(tab)).toHaveCount(0);
        expect(await reply.text()).not.toContain(current.enrollment_id);
    }
    const staffPath = `/sis/students/${ids.student}/sections/${ids.section}/drop-review/`;
    await json(page, staffPath, { enrollment_id: original.enrollment_id }, staff, 409);
    const fresh = await json(page, staffPath, { enrollment_id: current.enrollment_id }, staff);
    expect(fresh.enrollment_id).toBe(current.enrollment_id);
    expect(await facts(page)).toEqual(current);
});

test('an open replacement search cannot change a later enrollment in the same section', async ({ page, context }) => {
    const ids = await start(page, '?registration_change=1');
    await page.goto('/portal/student/registration/');
    const source = { student_id: ids.student, section_id: ids.section };
    async function registerSource() {
        const review = await json(page, '/portal/api/registration/review/', source);
        await json(page, '/portal/api/register/', { ...source, operation_id: review.operation_id,
            revision: review.revision, review_token: review.review_token });
        await page.reload();
        return facts(page);
    }
    const first = await registerSource();
    const old = await context.newPage();
    await old.goto('/portal/student/registration/');
    await old.getByRole('button', { name: 'Change section', exact: true }).click();
    const review = old.getByRole('button', { name: 'Review ' + ids.replacement_section_code, exact: true });
    await expect(review).toBeVisible();
    await drop(page);
    const later = await registerSource();
    expect(later.enrollment_id).not.toBe(first.enrollment_id);
    const endpoint = '/portal/api/section-changes/';
    const result = old.waitForResponse(response => response.url().endsWith(endpoint + 'review/'));
    await review.press('Enter');
    const refused = await result;
    expect(refused.status()).toBe(409);
    expect(refused.headers()['cache-control']).toContain('no-store');
    await expect(old.getByRole('alert').filter({ hasText: 'This registration changed' })).toBeFocused();
    await expect(old.getByRole('button', { name: 'Confirm section change' })).toHaveCount(0);
    const selection = { student_id: ids.student, from_section_id: ids.section, to_section_id: ids.replacement_section };
    for (const step of ['choices/', 'review/']) {
        await json(page, endpoint + step, selection, {}, 422);
        await json(page, endpoint + step, { ...selection, from_enrollment_id: first.enrollment_id }, {}, 409);
    }
    const current = await json(page, endpoint + 'review/', { ...selection, from_enrollment_id: later.enrollment_id });
    expect(current.from.enrollment_id).toBe(later.enrollment_id);
    expect(current.can_confirm).toBe(true);
    expect(await facts(page)).toEqual(later);
});

test('retained working marks stay with the exact removed enrollment through a later registration', async ({ page }) => {
    test.setTimeout(180000);
    const ids = await start(page, '?registration=early-return&allow_withdrawal=1');
    await register(page);
    const first = await facts(page);
    const base = '/sis/sections/' + ids.section + '/';
    const assignment = await json(page, base + 'assignments/', {
        title: 'Fictional working exam', possible_hundredths: 10000, due_on: '2026-09-01',
    }, staff, 201);
    const task = '/sis/assignments/' + assignment.id + '/';
    const { revision } = await json(page, task, undefined, staff);
    async function mark(enrollment, points, status) {
        const scope = { student_id: ids.student, enrollment_id: enrollment };
        await json(page, task + 'scores/', { ...scope, assignment_revision: revision, version: 0,
            earned_hundredths: points }, staff);
        await json(page, base + 'attendance/', { ...scope, held_on: '2026-08-11', status }, staff);
    }
    await mark(first.enrollment_id, 9250, 'late');
    await drop(page);
    await register(page);
    const second = await facts(page);
    await mark(second.enrollment_id, 0, 'excused');
    await drop(page);
    await register(page);
    const replacement = await facts(page);
    await mark(replacement.enrollment_id, 8000, 'present');
    const seeded = await page.request.post('/fixture/unassigned-marks/');
    expect(seeded.status()).toBe(200);
    const { reference } = await seeded.json();
    const before = await facts(page);
    const coursework = await json(page, `/portal/api/students/${ids.student}/sections/${ids.section}/scores/`, {
        enrollment_id: replacement.enrollment_id,
    });
    expect(coursework.enrollment_id).toBe(replacement.enrollment_id);
    expect(JSON.stringify(coursework)).not.toContain(reference);
    expect(JSON.stringify(coursework)).not.toContain('"earned_hundredths":6750');
    expect(JSON.stringify(coursework)).toContain('"earned_hundredths":8000');
    const path = '/sis/students/' + ids.student + '/registration-history/' + first.enrollment_id + '/marks/';
    const query = { section_id: ids.section };
    await json(page, path + 'unassigned_scores/', query, {}, 403);
    await json(page, path + 'scores/', query, {}, 403);
    await json(page, path.replace(first.enrollment_id, replacement.enrollment_id) + 'scores/', query, staff, 404);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await openHistoryOnly(office);
    const drawer = office.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    const scores = button('View retained assignment scores');
    const attendance = button('View retained attendance');
    await expect(scores).toHaveCount(0);
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(first.enrollment_id);
    await button('Find enrollment in history').click();
    await office.route('**' + path + 'scores/', route => route.fulfill({ status: 409, json: {} }), { times: 1 });
    await scores.press('Enter');
    await expect(button('Retry this page')).toBeVisible();
    const loaded = office.waitForResponse(r => new URL(r.url()).pathname === path + 'scores/');
    await button('Retry this page').press('Enter');
    const response = await loaded;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const saved = await response.json();
    expect(saved.items).toEqual([{ id: expect.any(String), version: 1, assignment_id: assignment.id,
        earned_hundredths: 9250, excused: false }]);
    await expect(drawer).toContainText('Recorded points: 92.50');
    await expect(drawer).not.toContainText('80.00');
    await expect(drawer).not.toContainText('Fictional working exam');
    await office.setViewportSize({ width: 360, height: 800 });
    expect((await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    await button('Close retained marks').press('Enter');
    await expect(scores).toBeFocused();
    const retainedDay = office.waitForResponse('**' + path + 'attendance/');
    await attendance.press('Enter');
    const retainedDayId = (await (await retainedDay).json()).items[0].id;
    await expect(drawer).toContainText('2026-08-11 · Late');
    await expect(drawer).not.toContainText('92.50');
    const earlier = button('Review unassigned scores');
    const loadedEarlier = office.waitForResponse(r => new URL(r.url()).pathname === path + 'unassigned_scores/');
    await earlier.press('Enter');
    const unassigned = await loadedEarlier;
    expect(unassigned.status()).toBe(200);
    expect(unassigned.headers()['cache-control']).toContain('no-store');
    expect(unassigned.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await unassigned.json()).toMatchObject({
        review_enrollment_id: first.enrollment_id, enrollment_id: null,
        items: [{ id: reference, version: 3, earned_hundredths: 6750 }],
    });
    await expect(drawer).toContainText('The enrollment is unknown');
    await expect(drawer).toContainText('Mark reference ' + reference);
    await expect(drawer).toContainText('Recorded points: 67.50');
    await expect(drawer).not.toContainText('2026-08-11 · Late');
    await expect(drawer).not.toContainText('92.50');
    await expect(drawer).not.toContainText('80.00');
    await button('Close unassigned marks').press('Enter');
    await expect(earlier).toBeFocused();
    const earlierAttendance = office.waitForResponse('**/marks/unassigned_attendance/');
    await button('Review unassigned attendance').press('Enter');
    const attendanceId = (await (await earlierAttendance).json()).items[0].id;
    await expect(drawer).toContainText('2026-08-11 · Absent');
    await expect(drawer).not.toContainText(reference);
    const markInput = drawer.getByLabel('Mark reference', { exact: true });
    const source = drawer.getByLabel('Which records should be checked?', { exact: true });
    const find = button('Find a mark by reference');
    await markInput.fill('INVALID');
    await find.press('Enter');
    await expect(markInput).toBeFocused();
    await expect(drawer).toContainText('Enter the full 26-character mark reference.');
    await markInput.fill(reference.toLowerCase());
    await find.press('Enter');
    await expect(drawer).toContainText('No matching mark was found in the selected records.');
    await expect(drawer).not.toContainText('67.50');
    await source.selectOption('unassigned_scores');
    await office.route('**' + path + 'unassigned_scores/', route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await find.press('Enter');
    const retry = button('Retry mark lookup');
    await expect(retry).toBeVisible();
    const found = office.waitForResponse(r => new URL(r.url()).pathname === path + 'unassigned_scores/');
    await retry.press('Enter');
    const exact = await found;
    expect(JSON.parse(new URLSearchParams(exact.request().postData()).get('_workspace_json')))
        .toEqual({ ...query, mark_id: reference });
    expect(await exact.json()).toMatchObject({ enrollment_id: null, mark_id: reference,
        items: [{ id: reference, version: 3, earned_hundredths: 6750 }], next_after: null });
    await expect(drawer).toContainText('Recorded points: 67.50');
    await expect(drawer).toContainText('The enrollment is unknown');
    const compare = button('Compare working marks');
    const other = drawer.getByLabel('Current enrollment reference (optional)', { exact: true });
    const additional = drawer.getByLabel('Another removed enrollment reference (optional)', { exact: true });
    const comparisonPath = path + 'unassigned_scores/compare/';
    const comparisonBody = { ...query, mark_id: reference, version: 3 };
    await json(page, comparisonPath, comparisonBody, {}, 403);
    await json(page, comparisonPath, { ...comparisonBody, version: 2 }, staff, 409);
    await compare.press('Enter');
    await expect(drawer).toContainText('Recorded points: 92.50');
    await expect(drawer).not.toContainText('80.00');
    await other.fill(first.enrollment_id);
    await expect(drawer).not.toContainText('92.50');
    await compare.press('Enter');
    await expect(other).toBeFocused();
    await additional.fill(second.enrollment_id.toLowerCase());
    await other.fill(second.enrollment_id);
    await compare.click();
    await expect(other).toBeFocused();
    await expect(other).toHaveAttribute('aria-invalid', 'true');
    await other.fill(replacement.enrollment_id.toLowerCase());
    await office.route('**' + comparisonPath, route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await compare.click();
    await expect(drawer).toContainText('Could not compare these marks.');
    const compared = office.waitForResponse('**' + comparisonPath);
    await compare.press('Enter');
    const comparison = await compared;
    expect(comparison.status()).toBe(200);
    expect(comparison.headers()['cache-control']).toContain('no-store');
    expect(comparison.headers()['phpdebugbar-id']).toBeUndefined();
    expect(JSON.parse(new URLSearchParams(comparison.request().postData()).get('_workspace_json')))
        .toEqual({ ...comparisonBody, current_enrollment_id: replacement.enrollment_id, other_removed_enrollment_id: second.enrollment_id });
    for (const points of ['67.50', '92.50', '0.00', '80.00']) await expect(drawer).toContainText('Recorded points: ' + points);
    await expect(drawer).toContainText('The earlier mark remains unassigned.');
    const attribute = button('Record verified attribution');
    await expect(attribute).toBeVisible();
    await drawer.getByLabel('Private evidence reference', { exact: true }).fill('Fictional register 42');
    await drawer.getByLabel('Reason for attribution', { exact: true }).fill('The fictional register names the removed enrollment.');
    await drawer.getByLabel('I verified evidence that identifies this exact enrollment.', { exact: true }).check();
    const attributionPath = path + 'unassigned_scores/attribute/';
    await office.route('**' + attributionPath, async route => {
        expect((await route.fetch()).status()).toBe(200);
        await route.fulfill({ status: 503, json: {} });
    }, { times: 1 });
    await attribute.press('Enter');
    await expect(drawer).toContainText('Check the saved decision or retry the same submission.');
    const attributionRead = office.waitForResponse('**' + attributionPath);
    await attribute.press('Enter');
    const originalAttribution = await attributionRead;
    expect(originalAttribution.headers()['cache-control']).toContain('no-store');
    const attributionReference = (await originalAttribution.json()).operation_id;
    await expect(drawer).toContainText('Archived mark attributed to enrollment ' + first.enrollment_id);
    await compare.press('Enter');
    await expect(drawer).toContainText('Archived mark attributed to enrollment ' + first.enrollment_id);
    await expect(attribute).toHaveCount(0);
    const voidAttribution = button('Void archived mark attribution');
    await drawer.getByLabel('Private evidence reference', { exact: true }).fill('Fictional archive correction 43');
    await drawer.getByLabel('Reason for voiding this attribution', { exact: true }).fill('The fictional register was superseded.');
    await drawer.getByLabel('I verified the evidence for voiding this attribution.', { exact: true }).check();
    const voided = office.waitForResponse('**' + attributionPath);
    await voidAttribution.press('Enter');
    expect(await (await voided).json()).toMatchObject({ status: 'voided', enrollment_id: first.enrollment_id });
    await expect(drawer).toContainText('Attribution voided.');
    await compare.press('Enter');
    await expect(attribute).toBeEnabled();
    await drawer.getByText('Find an archived attribution decision', { exact: true }).press('Enter');
    const attributionLookup = drawer.getByLabel('Attribution decision reference', { exact: true });
    await attributionLookup.fill('00000000000000000000000003');
    await button('Check archived attribution decision').press('Enter');
    await expect(drawer).toContainText('The archived attribution decision could not be verified.');
    await attributionLookup.fill(attributionReference.toLowerCase());
    const originalRead = office.waitForResponse('**' + attributionPath + 'receipt/');
    await button('Check archived attribution decision').press('Enter');
    const originalDecision = await originalRead;
    expect(originalDecision.headers()['cache-control']).toContain('no-store');
    expect(await originalDecision.json()).toMatchObject({ status: 'attributed', version: 1, current_version: 2 });
    await expect(drawer.getByText('Original attribution verified', { exact: true })).toBeFocused();
    await expect(drawer).toContainText('Compare the mark again to see the later decision.');
    expect((await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    expect(await office.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    const correctedOffice = await office.context().newPage();
    await correctedOffice.setExtraHTTPHeaders(staff);
    await openHistoryOnly(correctedOffice);
    const correctedDrawer = correctedOffice.locator('#drawer-body');
    const correctedButton = name => correctedDrawer.getByRole('button', { name, exact: true });
    await correctedDrawer.getByLabel('Enrollment reference', { exact: true }).fill(second.enrollment_id);
    await correctedButton('Find enrollment in history').press('Enter');
    await correctedDrawer.getByLabel('Which records should be checked?', { exact: true }).selectOption('unassigned_scores');
    await correctedDrawer.getByLabel('Mark reference', { exact: true }).fill(reference);
    await correctedButton('Find a mark by reference').press('Enter');
    await correctedButton('Compare working marks').press('Enter');
    await correctedDrawer.getByLabel('Private evidence reference', { exact: true }).fill('Fictional corrected register 44');
    await correctedDrawer.getByLabel('Reason for attribution', { exact: true }).fill('The corrected register names the second attempt.');
    await correctedDrawer.getByLabel('I verified evidence that identifies this exact enrollment.', { exact: true }).check();
    const correctedRead = correctedOffice.waitForResponse('**/marks/unassigned_scores/attribute/');
    await correctedButton('Record verified attribution').press('Enter');
    const correctedReceipt = await correctedRead;
    expect(correctedReceipt.status()).toBe(200);
    expect(await correctedReceipt.json()).toMatchObject({ enrollment_id: second.enrollment_id, status: 'attributed', version: 3 });
    await expect(correctedDrawer).toContainText('Archived mark attributed to enrollment ' + second.enrollment_id);
    await correctedOffice.close();
    await compare.press('Enter');
    await expect(drawer).toContainText('Archived mark attributed to enrollment ' + second.enrollment_id);
    await expect(button('Void archived mark attribution')).toHaveCount(0);
    await drawer.getByText('Find an archived attribution decision', { exact: true }).press('Enter');
    await attributionLookup.fill(attributionReference);
    const preservedRead = office.waitForResponse('**' + attributionPath + 'receipt/');
    await button('Check archived attribution decision').press('Enter');
    expect(await (await preservedRead).json()).toMatchObject({ enrollment_id: first.enrollment_id,
        status: 'attributed', version: 1, current_version: 3 });
    await source.selectOption('unassigned_attendance');
    await markInput.fill(attendanceId);
    await find.click();
    await additional.fill(second.enrollment_id);
    await other.fill(replacement.enrollment_id);
    await compare.press('Enter');
    for (const status of ['Absent', 'Late', 'Excused', 'Present']) await expect(drawer).toContainText('2026-08-11 · ' + status);
    await source.selectOption('scores');
    await expect(drawer).not.toContainText('67.50');
    await markInput.fill(saved.items[0].id);
    await markInput.press('Enter');
    await expect(drawer).toContainText('Recorded points: 92.50');
    await expect(drawer).not.toContainText('80.00');
    await compare.press('Enter');
    await expect(additional).toBeFocused();
    await additional.fill(second.enrollment_id);
    await other.fill(replacement.enrollment_id);
    const retainedPath = path + 'scores/compare/';
    const retainedBody = { ...query, mark_id: saved.items[0].id, version: 1, current_enrollment_id: replacement.enrollment_id };
    await json(page, retainedPath, retainedBody, {}, 403);
    await json(office, retainedPath, { ...retainedBody, version: 2 }, staff, 409);
    const retainedRead = office.waitForResponse('**' + retainedPath);
    await compare.press('Enter');
    const retainedResponse = await retainedRead;
    expect(retainedResponse.headers()['cache-control']).toContain('no-store');
    expect(retainedResponse.headers()['phpdebugbar-id']).toBeUndefined();
    expect(await retainedResponse.json()).toMatchObject({ unassigned: null, kind: 'scores',
        removed: { id: saved.items[0].id }, current: { enrollment_id: replacement.enrollment_id } });
    for (const points of ['92.50', '0.00', '80.00']) await expect(drawer).toContainText('Recorded points: ' + points);
    await expect(drawer).not.toContainText('67.50');
    await expect(drawer).toContainText('Each mark stays with its own enrollment.');
    await source.selectOption('attendance');
    await markInput.fill(retainedDayId);
    await markInput.press('Enter');
    await additional.fill(second.enrollment_id);
    await other.fill(replacement.enrollment_id);
    await compare.press('Enter');
    for (const status of ['Late', 'Excused', 'Present']) await expect(drawer).toContainText('2026-08-11 · ' + status);
    await expect(drawer).not.toContainText('2026-08-11 · Absent');
    const afterAttribution = await facts(page);
    expect(afterAttribution.history_digest).not.toBe(before.history_digest);
    expect(afterAttribution).toEqual({ ...before, events: before.events + 3, history_digest: afterAttribution.history_digest });
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await drop(page);
    const withdrawn = await facts(page);
    const history = await json(office, '/sis/students/' + ids.student + '/registration-history/',
        { enrollment_id: replacement.enrollment_id }, staff);
    const latest = history.items[0].items.at(-1);
    expect(latest.action).toBe('late_drop');
    const order = drawer.getByLabel('Section order of the latest withdrawal', { exact: false });
    await order.fill('0');
    await compare.press('Enter');
    await expect(order).toBeFocused();
    await order.fill(String(latest.section_sequence));
    const withdrawnRead = office.waitForResponse('**/marks/attendance/compare/');
    await compare.press('Enter');
    const checked = await withdrawnRead;
    expect(checked.status()).toBe(200);
    expect((await checked.json()).withdrawal_sequence).toBe(latest.section_sequence);
    await expect(drawer).toContainText('Withdrawn enrollment ' + replacement.enrollment_id);
    for (const status of ['Late', 'Excused', 'Present']) await expect(drawer).toContainText('2026-08-11 · ' + status);
    await button('Close retained marks').press('Enter');
    await expect(find).toBeFocused();
    expect((await page.request.post('/fixture/ceu-authority/?closed=1')).status()).toBe(200);
    const denied = office.waitForResponse(r => new URL(r.url()).pathname === path + 'scores/');
    await scores.press('Enter');
    expect((await denied).status()).toBe(403);
    await expect(drawer).not.toContainText('2026-08-11 · Late');
    await expect(drawer).not.toContainText('Fictional Browser Student');
    await expect(scores).toHaveCount(0);
    expect(await facts(page)).toEqual(withdrawn);
});

test('registration history shows the latest withdrawal and reinstatement beyond twenty decisions', async ({ page }) => {
    test.setTimeout(180000);
    const { ids, original, office, base } = await withdrawnAttempt(page);
    await office.goto('/admin/');
    const scope = { student_id: ids.student, section_id: ids.section, enrollment_id: original.enrollment_id };
    for (let i = 0; i < 10; i++) {
        const reason = 'Fictional protected timeline review ' + (i + 1);
        const { operation_id, revision, review_token } = await json(office, base + 'review/', { reason }, staff);
        await json(office, base + 'confirm/', { operation_id, revision, review_token, reason }, staff);
        const drop = await json(page, '/portal/api/drop-review/', scope);
        await json(page, '/portal/api/drop/', { ...scope, version: drop.version,
            operation_id: drop.operation_id, revision: drop.revision, effective_on: drop.effective_on });
    }
    const withdrawn = await facts(page);
    expect(withdrawn.enrollment_status).toBe('W');
    await openHistoryOnly(office);
    const drawer = office.locator('#drawer-body');
    const timeline = drawer.getByRole('table', { name: 'Recorded registration decisions' });
    await expect(drawer).toContainText('Registration decisions 21–22 of 22');
    await expect(timeline.getByRole('row')).toHaveCount(3);
    await expect(timeline.getByRole('row').last()).toContainText('Late drop / withdrawal');
    await expect(drawer).not.toContainText('Fictional protected timeline review');
    const charges = drawer.getByRole('button', { name: /^View charge decision for withdrawal / });
    await expect(charges).toHaveCount(1);
    await drawer.getByRole('button', { name: 'Earlier registration decisions' }).press('Enter');
    await expect(drawer.getByText('Registration decisions 1–20 of 22')).toBeFocused();
    await expect(charges).toHaveCount(10);
    await drawer.getByRole('button', { name: 'Later registration decisions' }).press('Enter');
    await expect(drawer.getByText('Registration decisions 21–22 of 22')).toBeFocused();
    await charges.press('Enter');
    await expect(drawer.getByRole('region', { name: /^Charge decision for withdrawal / })).toContainText('Withdrawal effective');
    expect(await facts(page)).toEqual(withdrawn);
    await drawer.getByRole('button', { name: 'Reinstate this withdrawal', exact: true }).click();
    await office.getByLabel('Reason for reinstating this withdrawal').fill('Fictional verified final restoration.');
    await drawer.getByRole('button', { name: 'Review reinstatement', exact: true }).click();
    await drawer.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await drawer.getByRole('button', { name: 'View reinstated attempt history', exact: true }).click();
    await expect(drawer).toContainText('Registration decisions 21–23 of 23');
    await expect(timeline.getByRole('row')).toHaveCount(4);
    await expect(timeline.getByRole('row').last()).toContainText('Withdrawal reinstated');
    expect(await facts(page)).toMatchObject({ enrollment_id: original.enrollment_id, credit_id: original.credit_id,
        enrollment_status: original.enrollment_status, financial_digest: original.financial_digest });
});

test('staff recover a registration window publication after response loss and later revision', async ({ page }) => {
    const ids = await start(page, '?registration=early-return');
    await register(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    const base = `/sis/terms/${ids.term}/registration-window/`;
    const open = async () => {
        await office.goto('/admin/workspace/terms/');
        await office.getByRole('button', { name: '2026FA', exact: true }).click();
        await office.getByRole('button', { name: 'Registration policy', exact: true }).click();
    };
    await open();
    await office.getByLabel('Registration opens').fill('2026-01-01T08:00');
    await office.getByLabel('Registration closes').fill('2026-01-01T08:00');
    await office.getByLabel('Maximum registered courses').fill('7');
    await office.getByLabel('Reason for publication').fill('Fictional term calendar approval.');
    const review = office.waitForResponse('**/registration-window/review/');
    await office.getByRole('button', { name: 'Review policy', exact: true }).click();
    const { publication_id, version, definition } = await (await review).json();
    const drawer = office.locator('#record-drawer');
    await expect(drawer).toContainText(publication_id);
    let sends = 0;
    office.on('request', request => { if (request.url().endsWith(base + 'publish/')) sends++; });
    await office.route('**/registration-window/publish/', async route => {
        expect((await route.fetch()).status()).toBe(200);
        await route.abort('failed');
    }, { times: 1 });
    await office.getByRole('button', { name: 'Publish policy', exact: true }).click();
    const check = office.getByRole('button', { name: 'Check saved publication' });
    await office.route('**/registration-window/receipt/', route => route.abort('failed'), { times: 1 });
    await check.click();
    await expect(drawer).toContainText('Could not verify this publication');
    await check.click();
    const saved = office.getByRole('heading', { name: 'Saved policy publication' });
    await expect(saved).toBeFocused();
    expect(sends).toBe(1);
    await json(page, base + 'receipt/', { publication_id }, {}, 403);
    const later = await json(page, base + 'review/', {
        opens_at: '2026-01-01T08:00:00+00:00', closes_at: '2026-12-31T17:00:00+00:00',
        course_limit: 4, version, reason: 'Fictional replacement calendar.',
    }, staff);
    await json(page, base + 'publish/', { review_token: later.review_token }, staff);
    const before = await facts(page);
    await office.setViewportSize({ width: 360, height: 800 });
    await open();
    await expect(office.getByLabel('Maximum registered courses')).toHaveValue('4');
    const field = office.getByLabel('Policy publication reference');
    await field.fill(publication_id.toLowerCase());
    const lookup = office.waitForResponse('**/registration-window/receipt/');
    await office.getByRole('button', { name: 'Find saved publication' }).click();
    expect(await (await lookup).json()).toEqual({ publication_id, version, definition, current: {
        publication_id: later.publication_id, version: later.version, definition: later.definition,
    } });
    await expect(saved).toBeFocused();
    await expect(drawer.getByRole('heading', { name: 'Current registration window publication', exact: true })).toBeVisible();
    await expect(drawer).toContainText(later.publication_id);
    await expect(drawer).not.toContainText('Fictional term calendar approval.');
    expect(await drawer.evaluate(element => element.scrollWidth <= element.clientWidth)).toBe(true);
    expect((await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
    await office.getByRole('button', { name: 'Clear publication receipt' }).click();
    await expect(saved).toHaveCount(0);
    await expect(field).toHaveValue('');
    await office.route('**/registration-window/page/', route => route.fulfill({ status: 503, json: {} }), { times: 1 });
    await office.getByRole('button', { name: 'Policy history', exact: true }).click();
    await expect(drawer).toContainText('The registration policy history page could not be loaded.');
    const historyResponse = office.waitForResponse('**/registration-window/page/');
    await office.getByRole('button', { name: 'Retry policy history page' }).press('Enter');
    expect(await (await historyResponse).json()).toMatchObject({ term_id: ids.term, cursor: null, through_version: 2 });
    await expect(drawer.getByRole('heading', { name: 'Revision 1', exact: true })).toBeVisible();
    await expect(drawer.getByRole('heading', { name: 'Revision 2', exact: true })).toBeVisible();
    await office.getByRole('button', { name: 'Back to policy' }).click();
    await expect(office.getByLabel('Maximum registered courses')).toHaveValue('4');
    await field.fill(publication_id);
    await office.route('**/registration-window/receipt/', route => route.fulfill({
        json: { publication_id, version, definition, current: {
            publication_id: later.publication_id, version: later.version, definition: { ...later.definition, term_id: ids.student },
        } },
    }), { times: 1 });
    await office.getByRole('button', { name: 'Find saved publication' }).click();
    await expect(drawer).toContainText('Could not verify this publication');
    await expect(saved).toHaveCount(0);
    await field.fill(publication_id);
    await office.route('**/registration-window/receipt/', route => route.fulfill({
        json: { publication_id, version, definition: { ...definition, term_id: ids.student } },
    }), { times: 1 });
    await office.getByRole('button', { name: 'Find saved publication' }).click();
    await expect(drawer).toContainText('Could not verify this publication');
    await expect(saved).toHaveCount(0);
    await office.getByLabel('Reason for publication').fill('Fictional private draft.');
    let release;
    const pending = new Promise(resolve => { release = resolve; });
    await office.route('**/registration-window/review/', async route => {
        const response = await route.fetch();
        await pending;
        await route.fulfill({ response });
    });
    await office.route('**/registration-window/receipt/', route => route.fulfill({
        status: 403, json: { error: 'Fictional expired access.' },
    }), { times: 1 });
    const requested = office.waitForRequest('**/registration-window/review/');
    await office.getByRole('button', { name: 'Review policy', exact: true }).click();
    await requested;
    const finished = office.waitForResponse('**/registration-window/review/');
    try {
        await office.getByRole('button', { name: 'Find saved publication' }).click();
        await expect(drawer).toContainText('Private workflow details have been cleared');
    } finally {
        release();
    }
    await (await finished).finished();
    await expect(drawer).not.toContainText('Fictional private draft.');
    await expect(drawer).not.toContainText(publication_id);
    await expect(office.getByRole('button', { name: 'Publish policy', exact: true })).toHaveCount(0);
    expect(await facts(page)).toEqual(before);
});

test('a registration opening reaches the selected term beyond the first hundred and keeps the actual charge', async ({ page }) => {
    const ids = await start(page, '?registration=early-return&later_terms=1');
    await page.goto('/portal/apply/?term=' + ids.term);
    await expect(page.getByLabel('When would you like to begin?')).toHaveValue(ids.term);
    await page.goto('/portal/courses/?term=' + ids.term);
    await expect(page.locator('#campus-term')).toHaveValue(ids.term);
    await expect(page.locator('#campus-course-results')).toContainText(ids.course_code);
    await page.goto('/portal/student/registration/');
    const picker = page.getByRole('combobox', { name: 'Academic term', exact: true });
    await expect(picker.locator('option')).toHaveCount(101);
    await expect(picker.locator('option[value="' + ids.term + '"]')).toHaveCount(0);
    const base = `/sis/terms/${ids.term}/registration-window/`;
    const source = await json(page, base, undefined, staff);
    const review = await json(page, base + 'review/', {
        version: source.version, opens_at: '2026-01-01T08:00:00+00:00', closes_at: '2026-12-31T17:00:00+00:00',
        course_limit: 7, reason: 'Fictional registration opening outside the current term list.',
    }, staff);
    await json(page, base + 'publish/', { review_token: review.review_token }, staff);
    await page.reload();
    await expect(page.getByRole("button", { name: "Review & register", exact: true })).toBeVisible();
    await page.locator('#campus-notifications-open').click();
    const link = page.locator('[data-update-id="' + ids.term + '"]').getByRole('link', { name: 'Find sections for this term' });
    const courses = page.waitForRequest(req => new URL(req.url()).pathname === '/portal/api/courses/');
    await link.press('Enter');
    expect(new URL((await courses).url()).searchParams.get('term')).toBe(ids.term);
    await expect(picker).toHaveValue(ids.term);
    await expect(picker.locator('option')).toHaveCount(102);
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Confirm registration', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    expect(await facts(page)).toMatchObject({ student_credits: 1, balance_minor: 10000 });
});

test('closing and reopening a published registration window preserves the original billed enrollment and gates its replacement', async ({ page }) => {
    const ids = await start(page, '?registration=early-return');
    await page.goto('/portal/student/registration/');
    const base = `/sis/terms/${ids.term}/registration-window/`;
    const source = await json(page, base, undefined, staff);
    async function publish(version, closesAt) {
        const plan = await json(page, base + 'review/', {
            version, opens_at: '2026-01-01T08:00:00+00:00', closes_at: closesAt,
            course_limit: 7, reason: 'Fictional approval of term registration dates.',
        }, staff);
        await json(page, base + 'publish/', { review_token: plan.review_token }, staff);
        return plan;
    }
    const openDate = '2026-12-31T17:00:00+00:00';
    const original = await publish(source.version, openDate);
    const accepted = page.waitForResponse('**/portal/api/register/');
    await register(page);
    const originalResponse = await accepted;
    const originalCommand = JSON.parse(new URLSearchParams(originalResponse.request().postData()).get('_workspace_json'));
    const originalReceipt = await originalResponse.json();
    const first = await facts(page);
    expect(first.balance_minor).toBe(10000);
    const closed = await publish(original.version, '2026-02-01T17:00:00+00:00');
    const stillEnrolled = await facts(page);
    expect(stillEnrolled).toMatchObject({
        enrollment_id: first.enrollment_id, credit_id: first.credit_id, financial_digest: first.financial_digest,
    });
    await page.reload();
    await drop(page);
    const removed = await facts(page);
    expect(removed).toMatchObject({ enrollment_id: null, balance_minor: 0 });
    const preview = page.waitForResponse('**/portal/api/registration/review/');
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    const readiness = await (await preview).json();
    expect(readiness.students[0].readiness).toContainEqual(expect.objectContaining({
        code: 'registration_window', status: 'blocked',
    }));
    await expect(page.getByRole('button', { name: 'Confirm registration', exact: true })).toBeDisabled();
    expect(await facts(page)).toEqual(removed);

    const reopened = await publish(closed.version, openDate);
    expect(reopened.publication_id).not.toBe(original.publication_id);
    await page.reload();
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    const confirm = page.getByRole('button', { name: 'Confirm registration', exact: true });
    await expect(confirm).toBeEnabled();
    const republished = await publish(reopened.version, openDate);
    const refused = page.waitForResponse('**/portal/api/register/');
    await confirm.click();
    expect((await refused).status()).toBe(409);
    const afterRefusal = await facts(page);
    expect(afterRefusal).toMatchObject({
        enrollment_id: null, balance_minor: 0, financial_digest: removed.financial_digest,
    });
    await register(page);
    const replacement = await facts(page);
    expect(replacement.enrollment_id).not.toBe(first.enrollment_id);
    expect(replacement.balance_minor).toBe(10000);
    expect(await json(page, '/portal/api/register/', originalCommand)).toEqual(originalReceipt);
    expect(await facts(page)).toEqual(replacement);
    expect(await json(page, base + 'receipt/', { publication_id: original.publication_id }, staff))
        .toEqual({ publication_id: original.publication_id, version: original.version, definition: original.definition });
    const historyPath = `/sis/students/${ids.student}/registration-history/`;
    for (const [enrollment, policy] of [[first, original], [replacement, republished]]) {
        const history = await json(page, historyPath, { enrollment_id: enrollment.enrollment_id }, staff);
        expect(history.items[0]).toMatchObject({
            enrollment_id: enrollment.enrollment_id,
            registration_window: { status: 'published', version: policy.version, course_limit: 7 },
        });
    }
});

test('a published course limit blocks an extra registration while permitting a replacement at that limit', async ({ page }) => {
    const ids = await start(page, '?registration=early-return&registration_change=1');
    await page.goto('/portal/student/registration/');
    const base = `/sis/terms/${ids.term}/registration-window/`;
    const source = await json(page, base, undefined, staff);
    const policy = await json(page, base + 'review/', {
        version: source.version, opens_at: '2026-01-01T08:00:00+00:00', closes_at: '2026-12-31T17:00:00+00:00',
        course_limit: 1, reason: 'Fictional one-course limit for this term.',
    }, staff);
    await json(page, base + 'publish/', { review_token: policy.review_token }, staff);
    const original = { student_id: ids.student, section_id: ids.section };
    const additional = { ...original, section_id: ids.replacement_section };
    const pending = await json(page, '/portal/api/registration/review/', additional);
    const initial = await json(page, '/portal/api/registration/review/', original);
    await json(page, '/portal/api/register/', { ...original, operation_id: initial.operation_id,
        revision: initial.revision, review_token: initial.review_token });
    await page.reload();
    const before = await facts(page);
    await json(page, '/portal/api/register/', { ...additional, operation_id: pending.operation_id,
        revision: pending.revision, review_token: pending.review_token }, {}, 409);
    const ownerReview = await json(page, '/portal/api/registration/review/', additional);
    const staffReview = await json(page, '/sis/registrations/review/', { ...additional, by_staff: true }, staff);
    for (const review of [ownerReview, staffReview]) {
        expect(review.students[0].readiness).toContainEqual(expect.objectContaining({
            code: 'course_limit', status: 'blocked',
            message: 'The term course limit has been reached. Term registrations counted: 1 of 1.',
        }));
    }
    expect(await facts(page)).toEqual(before);

    await page.getByRole('button', { name: 'Change section', exact: true }).click();
    await page.getByRole('button', { name: 'Review ' + ids.replacement_section_code, exact: true }).click();
    await expect(page.locator('.registration-change')).toContainText('Current registration carries 3 academic credits. Proposed replacement carries 3.');
    const confirm = page.getByRole('button', { name: 'Confirm section change', exact: true });
    await expect(confirm).toBeEnabled();
    const committed = page.waitForResponse(response => response.url().endsWith('/portal/api/section-changes/commit/'));
    await confirm.click();
    const response = await committed;
    expect(response.status()).toBe(200);
    const replacement = await response.json();
    await expect(page.getByRole('dialog')).toBeHidden();
    const history = `/sis/students/${ids.student}/registration-history/`;
    const first = await json(page, history, { enrollment_id: before.enrollment_id }, staff);
    expect(first.items[0]).toMatchObject({
        enrollment_id: before.enrollment_id,
        registration_window: { version: policy.version, course_limit: 1 },
    });
    const second = await json(page, history, { enrollment_id: replacement.enrollment_id }, staff);
    expect(second.items[0]).toMatchObject({
        enrollment_id: replacement.enrollment_id,
        registration_window: { version: policy.version, course_limit: 1, courses_before: 0 },
    });
    expect((await facts(page)).balance_minor).toBe(15000);
    await page.setExtraHTTPHeaders(staff);
    await openHistoryOnly(page);
    const accepted = page.locator(`[data-enrollment-history="${replacement.enrollment_id}"]`).locator('..');
    await expect(accepted).toContainText('Term registrations counted before acceptance: 0.');
});

test('term and section drop policy receipts stay distinct through restored inheritance and an owner drop', async ({ page }) => {
    const ids = await start(page, '?registration=early-return');
    await register(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    office.on('pageerror', error => diagnostics.get(page).push(error.message));
    const term = `/sis/terms/${ids.term}/drop-policy/`;
    const section = `/sis/terms/${ids.term}/sections/${ids.section}/drop-policy/`;
    const button = name => office.getByRole('button', { name, exact: true });
    const open = async base => {
        await office.goto(base === term ? '/admin/workspace/terms/' : '/admin/workspace/sections/');
        await button(base === term ? '2026FA' : ids.course_code + '-01').click();
        await button(base === term ? 'Drop / withdrawal policy' : 'Drop policy').click();
    };
    const saved = office.getByRole('heading', { name: 'Saved policy publication' });
    async function publish(base, mode) {
        await open(base);
        if (base === section) {
            await office.getByLabel('Policy source', { exact: true }).selectOption(mode);
            if (mode === 'override') await office.getByLabel('Section drop/add deadline').fill('2026-08-09');
        }
        await office.getByLabel('Reason for policy change').fill('Fictional publication ' + mode);
        const response = office.waitForResponse('**/drop-policy/review/');
        await button('Review policy').click();
        const review = await response;
        expect(review.status()).toBe(200);
        const { definition, publication_id, version } = await review.json();
        await expect(office.locator('#record-drawer')).toContainText(publication_id);
        await office.route('**/drop-policy/commit/', async route => {
            expect((await route.fetch()).status()).toBe(200);
            await route.abort('failed');
        }, { times: 1 });
        await button('Publish policy').click();
        await button('Check saved publication').click();
        await expect(saved).toBeFocused();
        await expect(office.locator('#record-drawer')).toContainText('Revision ' + (version + 1));
        return { definition, publication_id, version };
    }
    const parent = await publish(term, 'term');
    const override = await publish(section, 'override');
    expect(override.definition.grace_ends_on).toBe('2026-08-09');
    const inherited = await publish(section, 'inherit');
    expect(inherited.definition.uses_term_policy).toBe(true);
    await json(page, section + 'receipt/', { publication_id: parent.publication_id }, staff, 404);
    await json(page, term + 'receipt/', { publication_id: override.publication_id }, staff, 404);
    await json(page, section + 'receipt/', { publication_id: override.publication_id }, {}, 403);
    const before = await facts(page);
    await office.setViewportSize({ width: 360, height: 800 });
    for (const [base, original] of [[term, parent], [section, override]]) {
        await open(base);
        const input = office.getByLabel('Policy publication reference');
        await input.fill(original.publication_id);
        const found = office.waitForResponse('**/drop-policy/receipt/');
        await button('Find saved publication').click();
        const response = await found;
        expect(response.headers()['cache-control']).toContain('no-store');
        expect(response.headers()['phpdebugbar-id']).toBeUndefined();
        expect(await response.json()).toEqual(original);
        await expect(saved).toBeFocused();
        if (base === section) {
            await expect(office.getByLabel('Policy source', { exact: true })).toHaveValue('inherit');
            await expect(office.locator('#record-drawer')).toContainText('Drop/add ends 2026-08-09');
        }
        expect((await new AxeBuilder({ page: office }).include('#record-drawer')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations.map(v => v.id)).toEqual([]);
        await input.fill(ids.term);
        await expect(saved).toHaveCount(0);
        if (base === section) {
            await office.route('**/drop-policy/history/', route => route.fulfill({ status: 503, json: {} }), { times: 1 });
            await button('Policy history').click();
            await expect(office.locator('#record-drawer')).toContainText('The registration policy history page could not be loaded.');
            const result = office.waitForResponse('**/drop-policy/history/');
            await button('Retry policy history page').press('Enter');
            expect(await (await result).json()).toMatchObject({
                term_id: ids.term, section_id: ids.section, cursor: null, through_version: 2,
                items: [{ position: 1 }, { position: 2 }],
            });
            await expect(office.locator('#record-drawer')).toContainText('2 retained publications.');
            await button('Back to policy').click();
            await expect(office.getByLabel('Policy source', { exact: true })).toHaveValue('inherit');
        }
    }
    expect(await facts(page)).toEqual(before);
    expect(await drop(page)).toMatchObject({ academic_records_removed: true, cash_refund_issued: false });
    expect(await facts(page)).toMatchObject({ enrollment_id: null, credit_id: null, balance_minor: 0 });
});

test('a registrar compares two early removals without changing either archive or the third enrollment', async ({ page }) => {
    test.setTimeout(150000);
    const ids = await start(page, '?ceus=1');
    await register(page);
    const first = await facts(page);
    await drop(page);
    await register(page);
    const second = await facts(page);
    await drop(page);
    await register(page);
    await page.request.post('/fixture/registered-credit-authority/?restore=1');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await office.goto('/admin/workspace/students/');
    const archive = record => `/sis/students/${ids.student}/sections/${ids.section}/enrollments/`
        + `${record.enrollment_id}/archived-registered-credits/`;
    for (const [record, credits] of [[first, 4250], [second, 2500]]) {
        const input = { expected_version: 0, registered_milli: credits, reason: 'Fictional distinct archive evidence.' };
        const proof = await json(office, archive(record) + 'review/', input, staff);
        await json(office, archive(record) + 'confirm/', { ...input, operation_id: proof.operation_id,
            review_token: proof.review_token }, staff);
    }
    const before = await facts(page);
    await openHistoryOnly(office);
    const drawer = office.locator('#drawer-body');
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(first.enrollment_id);
    await drawer.getByRole('button', { name: 'Find enrollment in history', exact: true }).click();
    await drawer.getByRole('button', { name: 'Correct archived registered credits', exact: true }).click();
    await expect(drawer.getByLabel('Later enrollment reference', { exact: true })).toBeVisible({ timeout: 4500 });
    const later = drawer.getByLabel('Later enrollment reference', { exact: true });
    const type = drawer.getByLabel('Later enrollment record', { exact: true });
    const draft = drawer.getByLabel('Reason and institutional evidence', { exact: true });
    await draft.fill('Fictional separate draft.');
    await later.fill(second.enrollment_id);
    await later.press('Enter');
    await expect(drawer).toContainText('No verified later enrollment was found');
    await type.selectOption('removed');
    const path = archive(first) + 'compare/';
    const query = { later_enrollment_id: second.enrollment_id, later_removed: true };
    await json(page, path, query, {}, 403);
    await json(office, archive(second) + 'compare/', { ...query, later_enrollment_id: first.enrollment_id }, staff, 404);
    const response = office.waitForResponse('**' + path);
    await later.press('Enter');
    const compared = await response;
    expect(compared.status()).toBe(200);
    expect(compared.headers()['cache-control']).toContain('no-store');
    expect(compared.headers()['phpdebugbar-id']).toBeUndefined();
    const evidence = await compared.json();
    await expect(drawer).toContainText('Program pursuit at registration — same pursuit');
    await expect(drawer).toContainText('Later enrollment removed by early drop');
    expect(evidence).toMatchObject({ archived_registered_milli: 4250, same_registration_pursuit: true, later_archive: {
        enrollment_id: second.enrollment_id, archived_registered_milli: 2500, expected_version: 1 } });
    const heading = drawer.getByRole('heading', { name: 'Later removed enrollment credits' });
    await expect(heading).toBeFocused();
    await expect(drawer).toContainText('Reviewed archive quantity: 2.5.');
    await expect(drawer).toContainText('Reviewed archive quantity: 4.25.');
    await expect(drawer).not.toContainText('The award records');
    await expect(drawer).not.toContainText(before.enrollment_id);
    await expect(draft).toHaveValue('Fictional separate draft.');
    expect((await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await type.selectOption('retained');
    await expect(heading).toHaveCount(0);
    await type.selectOption('removed');
    await office.route('**' + path, route => route.fulfill({ json: { ...evidence, later_archive: {
        ...evidence.later_archive, enrollment_id: before.enrollment_id } } }), { times: 1 });
    await later.press('Enter');
    await expect(draft).toHaveCount(0);
    await expect(drawer).not.toContainText('Fictional Browser Student');
    expect(await facts(page)).toEqual(before);
});

test('finance compares two early drop charge decisions and clears them when access ends', async ({ page }) => {
    test.setTimeout(150000);
    const ids = await start(page, '?registration=early-return');
    await register(page);
    const first = await facts(page);
    await drop(page);
    await register(page);
    const second = await facts(page);
    await drop(page);
    await register(page);
    const active = await facts(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await openHistoryOnly(office);
    const drawer = office.locator('#drawer-body');
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(first.enrollment_id);
    await drawer.getByRole('button', { name: 'Find enrollment in history', exact: true }).click();
    await drawer.getByRole('button', { name: 'View original course charge decision', exact: true }).press('Enter');
    const charge = drawer.getByRole('region', { name: 'Original course charge decision', exact: true });
    const input = charge.getByLabel('Later removed enrollment reference', { exact: true });
    const path = '/sis/students/' + ids.student + '/registration-history/' + first.enrollment_id + '/original-course-charge/compare/';
    const query = { later_enrollment_id: second.enrollment_id };
    await json(page, path, query, {}, 403);
    await input.fill(first.enrollment_id);
    await input.press('Enter');
    await expect(charge).toContainText('Enter a different 26-character enrollment reference.');
    await input.fill(active.enrollment_id);
    await input.press('Enter');
    await expect(charge).toContainText('No verified later early drop charge decision was found.');
    await input.fill(second.enrollment_id.toLowerCase());
    await office.route('**' + path, route => route.abort('failed'), { times: 1 });
    await input.press('Enter');
    await expect(charge).toContainText('Retry this attempt.');
    const reply = office.waitForResponse('**' + path);
    await input.press('Enter');
    const response = await reply;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const pair = await response.json();
    expect(pair.original.enrollment_id).toBe(first.enrollment_id);
    expect(pair.later.enrollment_id).toBe(second.enrollment_id);
    const heading = charge.getByRole('heading', { name: 'Later course charge decision' });
    await expect(heading).toBeFocused();
    await expect(charge.getByText(/recorded a reversal/)).toHaveCount(2);
    await expect(charge.getByText(/did not issue a cash refund/)).toHaveCount(2);
    await expect(charge).not.toContainText(active.enrollment_id);
    expect((await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await charge.getByRole('button', { name: 'Clear charge comparison' }).press('Enter');
    await expect(input).toBeFocused();
    await expect(input).toHaveValue('');
    await expect(heading).toHaveCount(0);
    await input.fill(second.enrollment_id);
    await page.request.post('/fixture/registration-history-authority/?finance=1');
    await input.press('Enter');
    await expect(drawer).toContainText('Private workflow details have been cleared');
    await expect(drawer).not.toContainText(second.enrollment_id);
    await json(office, path, query, staff, 403);
    expect(await facts(page)).toEqual(active);
});

test('withdrawn marks retire on reinstatement and require the latest withdrawal for the same enrollment', async ({ page }) => {
    test.setTimeout(150000);
    const ids = await start(page, '?registration=withdrawal-marks');
    await register(page);
    const first = await facts(page);
    const scope = { student_id: ids.student, enrollment_id: first.enrollment_id };
    const base = '/sis/sections/' + ids.section + '/';
    const assignment = await json(page, base + 'assignments/', {
        title: 'Fictional archived work', possible_hundredths: 10000, due_on: '2026-09-01',
    }, staff, 201);
    const task = '/sis/assignments/' + assignment.id + '/';
    const { revision } = await json(page, task, undefined, staff);
    await json(page, task + 'scores/', { ...scope, assignment_revision: revision, version: 0, earned_hundredths: 0 }, staff);
    await json(page, base + 'attendance/', { ...scope, held_on: '2026-08-11', status: 'late' }, staff);
    const gradeTab = await page.context().newPage();
    await gradeTab.goto('/portal/student/grades/');
    const scoreButton = gradeTab.getByRole('button', { name: /assignment scores$/ });
    await expect(scoreButton).toBeVisible();
    const scorePath = '/portal/api/students/' + ids.student + '/sections/' + ids.section + '/scores/';
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await drop(page);
    const stale = gradeTab.waitForResponse('**' + scorePath);
    await scoreButton.press('Enter');
    expect((await stale).status()).toBe(403);
    await expect(gradeTab.getByRole('dialog')).toContainText('Private grade and coursework details have been cleared');
    await expect(gradeTab.locator('body')).not.toContainText('Fictional archived work');
    await gradeTab.keyboard.press('Escape');
    await expect(scoreButton).toHaveCount(0);
    const withdrawn = await facts(page);
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await openHistoryOnly(office);
    const drawer = office.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    const find = async () => {
        await drawer.getByLabel('Enrollment reference', { exact: true }).fill(first.enrollment_id);
        await button('Find enrollment in history').click();
        await expect(button('View retained assignment scores')).toBeVisible();
    };
    await find();
    await expect(button('Review unassigned scores')).toBeVisible();
    const path = '/sis/students/' + ids.student + '/registration-history/' + first.enrollment_id + '/marks/';
    const read = office.waitForResponse('**' + path + 'scores/');
    await button('View retained assignment scores').press('Enter');
    const response = await read;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    const saved = await response.json();
    const query = { section_id: ids.section, withdrawal_sequence: saved.withdrawal_sequence };
    expect(saved.withdrawal_sequence).toBeGreaterThan(0);
    await expect(drawer).toContainText('currently withdrawn enrollment');
    await expect(drawer).toContainText('Recorded points: 0.00');
    await json(page, path + 'scores/', query, {}, 403);
    await json(office, path + 'unassigned_scores/', query, staff, 404);
    await json(office, path + 'scores/', { section_id: ids.section }, staff, 404);
    const reference = drawer.getByLabel('Mark reference', { exact: true });
    await reference.fill(saved.items[0].id);
    await reference.press('Enter');
    await expect(drawer).toContainText('One matching mark found.');
    await expect(button('Compare working marks')).toHaveCount(0);
    await button('View retained attendance').press('Enter');
    await expect(drawer).toContainText('2026-08-11 · Late');
    expect((await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await facts(page)).toEqual(withdrawn);
    const registrar = await page.context().newPage();
    await registrar.setExtraHTTPHeaders(staff);
    await openReinstatement(registrar);
    await registrar.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect(registrar.locator('#drawer-body')).toContainText('Enrollment reinstated.');
    await gradeTab.getByRole('button', { name: 'Refresh grades and coursework' }).press('Enter');
    await scoreButton.press('Enter');
    await expect(gradeTab.getByRole('dialog')).toContainText('Fictional archived work');
    await expect(gradeTab.getByRole('dialog').getByRole('row', { name: /Fictional archived work/ }).getByRole('cell', { name: '0', exact: true })).toBeVisible();
    await gradeTab.close();
    await json(office, path + 'attendance/', query, staff, 404);
    const update = page.getByRole('button', { name: 'Refresh registered sections', exact: true });
    const receipt = page.locator('[data-enrollment-receipt]');
    const savedReceipt = await receipt.innerText();
    const updated = page.waitForResponse('**/portal/api/registration-context/');
    await update.press('Enter');
    const current = await updated;
    expect(current.status()).toBe(200);
    expect(current.headers()['cache-control']).toContain('no-store');
    expect(current.request().headers()['x-profile-person']).toBe(ids.person);
    await expect(page.getByText(/Registered sections updated/)).toBeFocused();
    await expect(page.getByRole('table', { name: 'Your course registrations' })).toContainText('Registered');
    expect(await receipt.innerText()).toBe(savedReceipt);
    await drop(page);
    await button('View retained assignment scores').press('Enter');
    await expect(drawer).toContainText('Private workflow details have been cleared');
    await expect(drawer).not.toContainText('2026-08-11 · Late');
    await openHistoryOnly(office);
    await find();
    const again = office.waitForResponse('**' + path + 'scores/');
    await button('View retained assignment scores').press('Enter');
    const latest = await (await again).json();
    expect(latest.withdrawal_sequence).toBeGreaterThan(saved.withdrawal_sequence);
    expect(latest.items).toEqual(saved.items);
    await expect(drawer).toContainText('Recorded points: 0.00');
});

test('registered sections beyond one hundred reopen from the status link and page without a new registration', async ({ page }) => {
    test.setTimeout(150000);
    const ids = await start(page, '?registration=early-return&registered_pages=1');
    const target = ids.earlier_enrollment;
    expect(target).toMatch(/^[0-9A-Z]{26}$/);
    const url = '/portal/student/registration/';
    const path = '/portal/api/registered-sections/';
    const before = await facts(page);
    const context = page.waitForResponse('**/portal/api/registration-context/');
    await page.goto(url);
    const startPage = await (await context).json();
    expect(startPage.students[0].enrollments).toHaveLength(100);
    const after = startPage.students[0].next_after;
    const scope = { person_id: ids.person, student_id: ids.student, after };
    const exact = { person_id: ids.person, enrollment_id: target };
    await json(page, path, { ...scope, enrollment_id: target }, {}, 422);
    await json(page, path, exact, { 'X-Profile-Person': ids.student }, 403);
    expect((await post(page, path, scope, { 'X-CSRF-Token': '' })).status()).toBe(403);
    expect((await json(page, path, { ...exact, enrollment_id: ids.section })).enrollments).toEqual([]);
    const button = name => page.getByRole('button', { name, exact: true });
    const table = page.getByRole('table', { name: 'Your course registrations' });
    await expect(table).not.toContainText(ids.course_code);
    await page.route('**' + path, route => route.abort('failed'), { times: 1 });
    await button('Older registered sections').press('Enter');
    await expect(page.getByRole('alert').filter({ hasText: 'Could not update your sections' })).toBeFocused();
    const read = page.waitForResponse('**' + path);
    await button('Older registered sections').press('Enter');
    const response = await read;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(JSON.parse(new URLSearchParams(response.request().postData()).get('_workspace_json'))).toEqual(scope);
    await expect(table).toContainText(ids.course_code);
    await expect(page.getByText(/Registered sections, page 2/)).toBeFocused();
    await button('Return to latest registered sections').press('Enter');
    await expect(table).not.toContainText(ids.course_code);
    const sameTab = page.waitForResponse('**' + path);
    await page.goto(url + '#enrollment-' + target);
    expect((await sameTab).status()).toBe(200);
    await expect(page.getByRole('button', { name: /^View enrollment status for / })).toBeFocused();
    await expect(page).toHaveURL(url);
    await button('Return to latest registered sections').press('Enter');
    await expect(table).not.toContainText(ids.course_code);
    const field = page.getByLabel('Enrollment reference', { exact: true });
    await field.fill(ids.section);
    await field.press('Enter');
    await expect(page.getByText('That enrollment is not in your current registration list.')).toBeFocused();
    await field.fill(target.toLowerCase());
    await button('Find registered section').press('Enter');
    await expect(table).toContainText(ids.course_code);
    await page.goto('about:blank');
    const hint = page.waitForResponse('**' + path);
    await page.goto(url + '#enrollment-' + target);
    const resolved = await hint;
    expect(JSON.parse(new URLSearchParams(resolved.request().postData()).get('_workspace_json'))).toEqual(exact);
    await expect(page.getByRole('button', { name: /^View enrollment status for / })).toBeFocused();
    await expect(page).toHaveURL(url);
    await page.keyboard.press('Enter');
    await expect(page.getByRole('dialog')).toContainText(ids.course_code);
    await page.getByRole('button', { name: 'Close details' }).click();
    await expect(button('Return to latest registered sections')).toBeVisible();
    expect(await facts(page)).toEqual(before);
});

test('older coursework opens scores for the selected active enrollment beyond one hundred choices', async ({ page }) => {
    test.setTimeout(120000);
    const ids = await start(page, '?registration=early-return&registered_pages=1&coursework_pages=1');
    const before = await facts(page);
    const path = '/portal/api/coursework-choices/';
    const context = page.waitForResponse('**/portal/api/grade-context/');
    await page.goto('/portal/student/grades/');
    const latest = (await (await context).json()).students[0];
    const scope = { person_id: ids.person, student_id: ids.student, after: latest.next_after };
    expect(latest.enrollments).toHaveLength(100);
    expect((await post(page, path, scope, { 'X-CSRF-Token': '' })).status()).toBe(403);
    await json(page, path, scope, { 'X-Profile-Person': ids.student }, 403);
    await json(page, path, { ...scope, after: ids.section }, {}, 409);
    const button = name => page.getByRole('button', { name, exact: true });
    const choices = page.getByRole('button', { name: /assignment scores$/ });
    await expect(choices).toHaveCount(100);
    const older = page.waitForResponse('**' + path);
    await button('Older coursework').press('Enter');
    const response = await older;
    expect(response.headers()['cache-control']).toContain('no-store');
    expect(response.headers()['phpdebugbar-id']).toBeUndefined();
    expect(JSON.parse(new URLSearchParams(response.request().postData()).get('_workspace_json'))).toEqual(scope);
    await expect(page.getByText('Coursework, page 2.')).toBeFocused();
    await expect(choices).toHaveCount(1);
    await expect(choices).toContainText(ids.course_code);
    const scores = page.waitForResponse('**/scores/');
    await choices.press('Enter');
    const result = await scores;
    expect(result.status()).toBe(200);
    expect(JSON.parse(new URLSearchParams(result.request().postData()).get('_workspace_json')))
        .toEqual({ enrollment_id: ids.earlier_enrollment });
    await page.keyboard.press('Escape');
    await expect(choices).toBeFocused();
    await button('Return to latest coursework').press('Enter');
    await expect(choices).toHaveCount(100);
    expect(await facts(page)).toEqual(before);
});

test('an older term can be found without a link across applications, public courses and registration', async ({ page }) => {
    const ids = await start(page, '?registration=early-return&later_terms=1');
    const original = await facts(page);
    await page.setViewportSize({ width: 375, height: 812 });
    for (const path of ['apply', 'courses', 'student/registration']) {
        await page.goto('/portal/' + path + '/');
        const picker = page.getByRole('combobox', { name: path === 'apply' ? /When would you like to begin/ : 'Academic term' });
        await expect(picker.locator('option[value="' + ids.term + '"]')).toHaveCount(0);
        await page.getByText('Search all academic terms', { exact: true }).click();
        const code = page.getByLabel('Full or partial term code');
        if (path === 'courses') {
            await code.fill('fa');
            await code.press('Enter');
            const more = page.getByRole('button', { name: 'Next matching terms' });
            await expect(more).toBeVisible();
            const first = await page.getByRole('button', { name: /^Choose \d+FA$/ }).first().innerText();
            await page.route('**/portal/api/terms/**', route => route.fulfill({ status: 429, json: {} }), { times: 1 });
            await more.press('Enter');
            await expect(page.getByText(/Could not load matching terms/)).toBeVisible();
            await more.press('Enter');
            await expect(page.getByRole('button', { name: /^Choose \d+FA$/ })).toHaveCount(20);
            await expect(page.getByRole('button', { name: first, exact: true })).toHaveCount(0);
            await expect(picker).toHaveValue('');
        }
        await code.fill('2026fa');
        await code.press('Enter');
        const choice = page.getByRole('button', { name: 'Choose 2026FA', exact: true });
        await expect(choice).toBeFocused();
        await choice.press('Enter');
        await expect(picker).toHaveValue(ids.term);
        await expect(picker).toBeFocused();
        if (path === 'apply') continue;
        const request = page.waitForRequest(r => new URL(r.url()).pathname === '/portal/api/courses/'
            && new URL(r.url()).searchParams.get('term') === ids.term);
        await page.getByRole('button', { name: path === 'courses' ? 'Find courses' : 'Find sections', exact: true }).click();
        await request;
        await expect(page.locator('.campus-course-card').first()).toContainText(ids.course_code);
    }
    expect(await facts(page)).toEqual(original);
});

test('staff recover a lost waitlist join and reopen the original after a later withdrawal', async ({ page }) => {
    const { recordAction } = require('./support/workspace-actions.cjs');
    const ids = await ownerWaitlist(page, '&selectable=1');
    const office = await page.context().newPage();
    office.on('pageerror', error => diagnostics.get(page).push(error.message));
    await office.setExtraHTTPHeaders(staff);
    async function student() {
        await office.goto('/admin/workspace/students/');
        await office.locator('#directory-search').fill('Browser Student');
        await office.locator('#directory-search').press('Enter');
        await office.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    }
    await student();
    await recordAction(office, 'Register for a section');
    const drawer = office.locator('#drawer-body');
    const button = name => drawer.getByRole('button', { name, exact: true });
    await drawer.getByRole('combobox', { name: 'Course section', exact: true }).selectOption(ids.section);
    await button('Review registration').click();
    const credit = drawer.getByRole('spinbutton');
    await credit.fill('4.5');
    await button('Waitlist options').click();
    await expect(credit).toHaveValue('4.5');
    await button('Join section waitlist').press('Enter');
    const panel = drawer.getByRole('region', { name: 'Waitlist change reference' });
    const reference = await panel.locator('code').textContent();
    const path = `/sis/students/${ids.student}/waitlist/receipts/${reference}/`;
    await json(office, path, undefined, staff, 404);
    const base = `/sis/sections/${ids.section}/waitlist/`;
    let saved, writes = 0;
    await office.route('**' + base + 'confirm/', async route => {
        writes++;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        saved = await response.json();
        await route.abort('failed');
    });
    await button('Confirm waitlist change').click();
    await expect(button('Check saved waitlist change')).toBeEnabled();
    await button('Check saved waitlist change').press('Enter');
    await expect(drawer).toContainText('Waitlist request accepted');
    await expect(drawer).toContainText(reference);
    expect(writes).toBe(1);
    await button('Back to registration review').click();
    await expect(credit).toHaveValue('4.5');
    await credit.fill('3');
    await button('Use waitlist credits (4.5)').press('Enter');
    await expect(credit).toHaveValue('4.5');
    await expect(button('Confirm registration')).toBeDisabled();
    await office.unroute('**' + base + 'confirm/');
    const withdrawal = await json(office, base + 'review/', {
        action: 'cancelled', entry_id: saved.entry_id, student_id: ids.student,
    }, staff);
    const cancelled = await json(office, base + 'confirm/', { ...withdrawal, student_id: ids.student }, staff);
    const after = await facts(page);
    await json(page, path, undefined, {}, 403);
    await json(page, `/portal/api/waitlists/${ids.student}/receipts/${reference}/`, undefined, {}, 404);
    expect(await json(office, path, undefined, staff)).toEqual({ ...saved, section_id: ids.section, student_id: ids.student });
    await student();
    await recordAction(office, 'Find a saved waitlist change');
    await expect(drawer.getByRole('region', { name: 'Student directory privacy' })).toContainText('Fictional Browser Student');
    const field = drawer.getByLabel('Waitlist change reference', { exact: true });
    await field.fill(reference.toLowerCase());
    const check = button('Check saved waitlist change');
    await check.press('Enter');
    await expect(drawer).toContainText('Waitlist request accepted');
    await button('Back to waitlist receipt lookup').click();
    await expect(field).toHaveValue(reference);
    await field.fill(cancelled.operation_id);
    await check.press('Enter');
    await expect(drawer).toContainText('Withdrawn from waitlist');
    await button('Back to waitlist receipt lookup').click();
    await page.request.post('/fixture/waitlist-authority/');
    await check.press('Enter');
    await expect(drawer).toContainText('Private workflow details have been cleared');
    await expect(field).toHaveCount(0);
    expect(await facts(page)).toEqual(after);
});

for (const byStaff of [false, true]) test(`${byStaff ? 'registrar' : 'student'} keeps credit choices after waitlisting one planned section`, async ({ page }) => {
    const ids = await ownerWaitlist(page, '&plan_waitlist=1&selectable=1');
    const work = byStaff ? await page.context().newPage() : page;
    const code = ids.course_code + '-01';
    const button = name => work.getByRole('button', { name, exact: true });
    if (byStaff) {
        await work.setExtraHTTPHeaders(staff);
        await work.goto('/admin/workspace/students/');
        await work.locator('#directory-search').fill('Browser Student');
        await work.locator('#directory-search').press('Enter');
        await button('Fictional Browser Student').click();
        await require('./support/workspace-actions.cjs').recordAction(work, 'Plan registration');
        for (const id of [ids.section, ids.planning_section]) {
            await work.getByRole('combobox', { name: 'Add a course section' }).selectOption(id);
            await button('Add section').click();
        }
    } else {
        const base = `/sis/sections/${ids.section}/waitlist/`;
        const earlier = await json(page, base + 'review/', {
            student_id: ids.later_student, action: 'requested', entry_id: null, credits_milli: 3000,
        }, staff);
        await json(page, base + 'confirm/', {
            ...earlier, student_id: ids.later_student, credits_milli: 3000,
        }, staff);
        const drop = await staffDropReview(page, ids.occupant_student, ids.section);
        await json(page, '/sis/registrations/drop/', {
            ...drop, student_id: ids.occupant_student, section_id: ids.section,
        }, staff);
        await work.reload();
        for (const label of [code, ids.replacement_section_code]) {
            await work.locator('.campus-course-card').filter({ hasText: label })
                .getByRole('button', { name: 'Add to schedule', exact: true }).click();
        }
    }
    const task = work.locator(byStaff ? '#drawer-body' : '#campus-dialog-body');
    await button('Review schedule').click();
    const credits = label => task.getByRole('spinbutton', { name: label, exact: true });
    await credits(code).fill('2.5');
    await credits(ids.replacement_section_code).fill('4.5');
    await button('Waitlist options for ' + code).press('Enter');
    await expect(task.getByRole('spinbutton')).toHaveValue('2.5');
    await button('Join section waitlist').click();
    await button('Confirm waitlist change').click();
    await expect(task).toContainText('Waitlist change recorded.');
    await button('Back to schedule review').press('Enter');
    await expect(credits(code)).toHaveValue('2.5');
    await credits(code).fill('3.5');
    const restore = button('Use waitlist credits (2.5)');
    await restore.press('Enter');
    await expect(credits(code)).toBeFocused();
    await expect(credits(code)).toHaveValue('2.5');
    await expect(button('Confirm schedule')).toBeDisabled();
    const refreshed = work.waitForRequest(r => r.url().endsWith(byStaff
        ? '/sis/registration-plans/review/' : '/portal/api/registration-plan/review/'));
    await button('Refresh schedule review').click();
    expect(JSON.parse(new URLSearchParams((await refreshed).postData()).get('_workspace_json')).credit_choices)
        .toEqual({ [ids.section]: 2500, [ids.planning_section]: 4500 });
    await expect(credits(ids.replacement_section_code)).toHaveValue('4.5');
    await button('Revise selection').click();
    const cart = byStaff ? task : page.getByRole('region', { name: 'Your planned schedule' });
    await cart.getByRole('row').filter({ hasText: code }).getByRole('button', { name: 'Remove section' }).click();
    const base = byStaff ? '/sis/registration-plans/' : '/portal/api/registration-plan/';
    const command = action => work.waitForRequest(r => new URL(r.url()).pathname === base + action + '/')
        .then(r => JSON.parse(new URLSearchParams(r.postData()).get('_workspace_json')));
    const review = command('review');
    await button('Review schedule').click();
    const retained = { [ids.planning_section]: 4500 };
    expect((await review).credit_choices).toEqual(retained);
    await expect(credits(ids.replacement_section_code)).toHaveValue('4.5');
    const commit = command('commit');
    await button('Confirm schedule').click();
    expect((await commit).credit_choices).toEqual(retained);
    await expect.poll(async () => (await facts(page)).balance_minor).toBe(10000);
    const context = await json(page, `/portal/api/waitlists/${ids.student}/sections/${ids.section}/`);
    expect(context).toMatchObject({ rank: byStaff ? 1 : 2, credits_milli: 2500 });
});

test('archive comparison distinguishes a later withdrawal and reinstatement on the same pursuit', async ({ page }) => {
    await start(page, '?registration=early-return&allow_withdrawal=1');
    await register(page);
    const original = await facts(page);
    await drop(page);
    await register(page);
    const later = await facts(page);
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await page.reload();
    await drop(page);
    const withdrawn = await facts(page);
    expect(withdrawn.enrollment_status).toBe('W');
    await page.request.post('/fixture/registered-credit-authority/?restore=1');
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await openHistoryOnly(office);
    await office.getByLabel('Enrollment reference', { exact: true }).fill(original.enrollment_id);
    await office.getByRole('button', { name: 'Find enrollment in history', exact: true }).click();
    await office.getByRole('button', { name: 'Correct archived registered credits', exact: true }).click();
    const drawer = office.locator('#drawer-body');
    const field = drawer.getByLabel('Later enrollment reference', { exact: true });
    await field.fill(later.enrollment_id);
    await field.press('Enter');
    await expect(drawer).toContainText('Later enrollment withdrawn');
    await expect(drawer).toContainText('Program pursuit at registration — same pursuit');
    await expect(drawer.locator('time[datetime="2026-08-20T07:00:00Z"]')).toHaveText('2026-08-20 07:00:00');
    expect(await facts(page)).toEqual(withdrawn);
    const registrar = await page.context().newPage();
    await registrar.setExtraHTTPHeaders(staff);
    await openReinstatement(registrar);
    await registrar.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect(registrar.locator('#drawer-body')).toContainText('Enrollment reinstated.');
    const restored = await facts(page);
    expect(restored).toMatchObject({ enrollment_id: later.enrollment_id, financial_digest: later.financial_digest });
    await field.press('Enter');
    await expect(drawer).toContainText('Later enrollment reinstated');
    await expect(drawer).not.toContainText('Later enrollment withdrawn');
    await expect(drawer).toContainText('Program pursuit at registration — same pursuit');
    expect(await facts(page)).toEqual(restored);
});

test('a student restores waitlist credits and reviews the fee before taking the open seat', async ({ page }) => {
    const ids = await ownerWaitlist(page, '&selectable=1');
    const base = `/sis/sections/${ids.section}/waitlist/`;
    const request = { student_id: ids.student, action: 'requested', entry_id: null, credits_milli: 4500 };
    const review = await json(page, base + 'review/', request, staff);
    await json(page, base + 'confirm/', { ...request, ...review }, staff);
    const seat = await staffDropReview(page, ids.occupant_student, ids.section);
    await json(page, '/sis/registrations/drop/', { ...seat, student_id: ids.occupant_student, section_id: ids.section }, staff);
    await page.goto(`/portal/student/registration/?section=${ids.section}`);
    await page.getByRole('button', { name: 'Review & register', exact: true }).click();
    const dialog = page.getByRole('dialog');
    const button = name => dialog.getByRole('button', { name, exact: true });
    const credits = dialog.getByRole('spinbutton');
    const confirm = button('Confirm registration');
    await expect(credits).toHaveValue('4.5');
    await expect(confirm).toBeEnabled();
    const before = await facts(page);
    await credits.fill('3');
    await button('Refresh review').click();
    await expect(dialog).toContainText('Keep the requested waitlist credits');
    await button('Use waitlist credits (4.5)').press('Enter');
    await expect(credits).toHaveValue('4.5');
    await expect(confirm).toBeDisabled();
    expect(await facts(page)).toEqual(before);
    await button('Refresh review').click();
    await expect(confirm).toBeEnabled();
    await expect(dialog).toContainText('$100.00');
    await confirm.click();
    await expect(dialog).toBeHidden();
    expect(await facts(page)).toMatchObject({ student_credits: 1, balance_minor: 10000 });
    const history = await json(page, `/portal/api/waitlists/${ids.student}/`);
    expect(history.items).toMatchObject([{ status: 'registered', credits_milli: 4500 }]);
});

test('staff can attribute an archived mark to a verified current enrollment without an early removal', async ({ page }) => {
    const ids = await start(page, '?registration=early-return&allow_withdrawal=1');
    await register(page);
    const registration = page.url();
    await page.goto('/portal/student/profile/');
    const choice = page.getByRole('region', { name: 'Your directory-information choice', exact: true });
    await choice.getByRole('button', { name: 'Request directory restriction', exact: true }).click();
    await choice.getByRole('checkbox').check();
    await choice.getByRole('button', { name: 'Confirm directory restriction', exact: true }).click();
    await expect(choice).toContainText('Your online directory-information restriction is recorded.');
    await page.goto(registration);
    const before = await facts(page);
    const base = '/sis/sections/' + ids.section + '/';
    const assignment = await json(page, base + 'assignments/', {
        title: 'Fictional archived comparison', possible_hundredths: 10000, due_on: '2026-09-01',
    }, staff, 201);
    const task = '/sis/assignments/' + assignment.id + '/';
    const { revision } = await json(page, task, undefined, staff);
    await json(page, task + 'scores/', {
        student_id: ids.student, enrollment_id: before.enrollment_id,
        assignment_revision: revision, version: 0, earned_hundredths: 8200,
    }, staff);
    const seeded = await page.request.post('/fixture/unassigned-marks/');
    expect(seeded.status()).toBe(200);
    const { reference } = await seeded.json();
    const office = await page.context().newPage();
    await office.setExtraHTTPHeaders(staff);
    await openHistoryOnly(office);
    const drawer = office.locator('#drawer-body');
    const privacy = drawer.getByRole('region', { name: 'Student directory privacy', exact: true });
    const button = name => drawer.getByRole('button', { name, exact: true });
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(before.enrollment_id);
    await button('Find enrollment in history').press('Enter');
    await expect(button('Review unassigned scores')).toBeEnabled();
    await expect(button('View retained assignment scores')).toHaveCount(0);
    await drawer.getByLabel('Which records should be checked?', { exact: true }).selectOption('unassigned_scores');
    await drawer.getByLabel('Mark reference', { exact: true }).fill(reference);
    await button('Find a mark by reference').press('Enter');
    await button('Compare working marks').press('Enter');
    await expect(drawer).toContainText('Selected enrollment ' + before.enrollment_id);
    await expect(drawer).toContainText('Recorded points: 82.00');
    await expect(privacy).toContainText('FERPA directory restriction recorded');
    await drawer.getByLabel('Private evidence reference', { exact: true }).fill('Fictional grade register for the active attempt');
    await drawer.getByLabel('Reason for attribution', { exact: true }).fill('The fictional records identify this exact enrollment.');
    await drawer.getByLabel('I verified evidence that identifies this exact enrollment.', { exact: true }).check();
    const reviewAccessibility = await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(reviewAccessibility.violations).toEqual([]);
    let saves = 0, checks = 0, operation;
    await office.route('**/marks/unassigned_scores/attribute/', async route => {
        saves++;
        operation = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json')).operation_id;
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.abort('failed');
    });
    await office.route('**/marks/unassigned_scores/attribute/receipt/', async route => {
        checks++;
        const body = JSON.parse(new URLSearchParams(route.request().postData()).get('_workspace_json'));
        expect(body).toEqual({ section_id: ids.section, mark_id: reference, operation_id: operation });
        if (checks === 1) return route.fulfill({ status: 503, json: { error: 'Fictional interrupted receipt read.' } });
        await route.continue();
    });
    await button('Record verified attribution').press('Enter');
    await expect(button('Check saved archived attribution')).toBeEnabled();
    await expect(drawer.getByLabel('Reason for attribution', { exact: true })).toBeDisabled();
    await button('Check saved archived attribution').press('Enter');
    await expect(drawer).toContainText('The archived attribution decision could not be verified');
    await button('Check saved archived attribution').press('Enter');
    await expect(drawer).toContainText('Archived mark attributed to enrollment ' + before.enrollment_id);
    const receiptAccessibility = await new AxeBuilder({ page: office }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(receiptAccessibility.violations).toEqual([]);
    expect(saves).toBe(1);
    expect(checks).toBe(2);
    const current = await json(page, `/portal/api/students/${ids.student}/sections/${ids.section}/scores/`, {
        enrollment_id: before.enrollment_id,
    });
    expect(current.items[0].earned_hundredths).toBe(8200);
    expect((await facts(page)).financial_digest).toBe(before.financial_digest);
    await page.request.post('/fixture/advance/?phase=withdrawal');
    await drop(page);
    const withdrawn = await facts(page);
    expect(withdrawn.enrollment_status).toBe('W');
    await openHistoryOnly(office);
    await drawer.getByLabel('Enrollment reference', { exact: true }).fill(before.enrollment_id);
    await button('Find enrollment in history').press('Enter');
    await expect(button('View retained assignment scores')).toBeEnabled();
    const attendance = office.waitForResponse('**/marks/unassigned_attendance/');
    await button('Review unassigned attendance').press('Enter');
    const { items } = await (await attendance).json();
    expect(items).toHaveLength(1);
    await button('Close unassigned marks').press('Enter');
    await drawer.getByLabel('Which records should be checked?', { exact: true }).selectOption('unassigned_attendance');
    await drawer.getByLabel('Mark reference', { exact: true }).fill(items[0].id);
    await button('Find a mark by reference').press('Enter');
    await button('Compare working marks').press('Enter');
    await drawer.getByLabel('Private evidence reference', { exact: true }).fill('Fictional archived attendance register');
    await drawer.getByLabel('Reason for attribution', { exact: true }).fill('The register confirms this exact enrollment.');
    await drawer.getByLabel('I verified evidence that identifies this exact enrollment.', { exact: true }).check();
    await button('Record verified attribution').press('Enter');
    await expect(drawer).toContainText('Archived mark attributed to enrollment ' + before.enrollment_id);
    const after = await facts(page);
    expect(after.history_digest).not.toBe(withdrawn.history_digest);
    expect(after).toEqual({ ...withdrawn, history_digest: after.history_digest, events: withdrawn.events + 1 });
    await expect(privacy).toContainText('FERPA directory restriction recorded');
    await office.route(`**/sis/students/${ids.student}/directory-privacy/`, async route => {
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        await route.fulfill({ response, json: { ...await response.json(), student_id: '00000000000000000000000001' } });
    });
    await privacy.getByRole('button', { name: 'Refresh privacy status', exact: true }).press('Enter');
    await expect(drawer).toContainText('Private workflow details have been cleared because access is unavailable.');
    await expect(drawer).not.toContainText('Fictional Browser Student');
    await expect(drawer).not.toContainText(before.enrollment_id);
    await expect(button('Record verified attribution')).toHaveCount(0);
    expect(await facts(page)).toEqual(after);
});
