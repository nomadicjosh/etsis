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
    const occupantBase = `/sis/students/${ids.occupant_student}/sections/${ids.section}`;
    const removal = await json(page, `${occupantBase}/drop-review/`, {}, staff);
    await json(page, '/sis/registrations/drop/', {
        ...removal, student_id: ids.occupant_student, section_id: ids.section,
    }, staff);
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
    const next = await json(page, '/sis/registrations/review/', {
        student_id: ids.later_student, section_id: ids.section, by_staff: true,
    }, staff);
    await json(page, '/sis/registrations/', {
        student_id: ids.later_student, section_id: ids.section, ...next, by_staff: true,
    }, staff, 201);
    const laterBase = `/sis/students/${ids.later_student}/sections/${ids.section}`;
    const laterDrop = await json(page, `${laterBase}/drop-review/`, {}, staff);
    await json(page, '/sis/registrations/drop/', {
        ...laterDrop, student_id: ids.later_student, section_id: ids.section,
    }, staff);
    await dialog.getByRole('button', { name: 'View current waitlist', exact: true }).click();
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
    expect(await facts(page)).toEqual(dropped);
});

async function ownerWaitlist(page) {
    const ids = await start(page, '?registration=waitlist');
    await page.goto('/portal/student/registration/');
    const base = `/sis/sections/${ids.section}/waitlist/`;
    const current = await json(page, base + 'policy/', undefined, staff);
    const review = await json(page, base + 'policy/review/', { policy: { ...current.policy, enabled: true },
        version: current.version, reason: 'Fictional waitlist recovery approval.' }, staff);
    await json(page, base + 'policy/confirm/', review, staff);
    return ids;
}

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
    await office.getByRole('row').filter({ hasText: 'Fictional Browser Student' }).getByRole('button', { name: 'Review removal', exact: true }).click();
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
    const reads = [];
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.pathname === historyPath || url.pathname === savedPath) reads.push(url.pathname + url.search);
    });
    await page.route('**' + historyPath, async route => {
        const response = await route.fetch();
        const first = await response.json();
        return route.fulfill({ response, json: { ...first,
            items: first.items.filter(row => row.entry_id !== originalEntry.entry_id), next_after: rejoined.entry_id } });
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
    expect(await facts(page)).toEqual(after);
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
    const removal = await json(page, `/sis/students/${ids.occupant_student}/sections/${ids.section}/drop-review/`, {}, staff);
    await json(page, '/sis/registrations/drop/', { ...removal, student_id: ids.occupant_student,
        section_id: ids.section }, staff);
    const office = await page.context().newPage(); await office.setExtraHTTPHeaders(staff);
    office.on('pageerror', error => diagnostics.get(page).push(error.message));
    await office.goto('/admin/workspace/sections/');
    await office.getByRole('button', { name: ids.course_code + '-01', exact: true }).click();
    await office.getByRole('button', { name: 'Section waitlist', exact: true }).click();
    await office.getByRole('button', { name: 'Review priority bypass', exact: true }).click();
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
    const finder = office.getByRole('button', { name: 'Find a saved waitlist bypass', exact: true });
    await finder.press('Enter');
    await office.getByLabel('Waitlist bypass reference', { exact: true }).fill(original.operation_id);
    await office.getByRole('button', { name: 'Check saved waitlist bypass', exact: true }).press('Enter');
    await expect(office.locator('#drawer-body')).toContainText(receipt.enrollment_id);
    await expect(office.locator('#drawer-body')).not.toContainText('Fictional confidential reviewed priority exception.');
    await office.getByRole('button', { name: 'Back to queue', exact: true }).click();
    await expect(finder).toBeFocused();
    expect((await page.request.get(base + 'bypass/receipts/' + original.operation_id + '/', {
        headers: { Accept: 'application/json' },
    })).status()).toBe(403);
    const ownerRequests = await json(page, `/portal/api/waitlists/${ids.student}/`);
    expect(JSON.stringify(ownerRequests)).not.toMatch(/confidential|priority_bypass|actor_id/);
    expect((await post(office, base + 'bypass/confirm/', original, { ...staff, 'X-CSRF-Token': '' })).status()).toBe(403);
    expect(await facts(page)).toEqual(withdrawn);
});

test('staff bypass recovery clears a genuinely revoked confirmation and preserves an accepted result on later revoked retry', async ({ page }) => {
    const { ids, base, office } = await staffBypass(page), before = await facts(page);
    await page.request.post('/fixture/waitlist-bypass-authority/');
    await office.getByRole('button', { name: 'Confirm bypass and register', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Private workflow details have been cleared');
    await expect(office.locator('#drawer-body')).not.toContainText('confidential'); expect(await facts(page)).toEqual(before);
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
        expect(await json(page, status)).toMatchObject({ status: 'dropped', new_registration_section_id: ids.section });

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
        .toEqual({ ...cancelled, section_id: ids.section });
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
    expect(await receipt.json()).toEqual({ ...saved, section_id: ids.section });
    await expect(dialog.getByRole('heading', { name: 'Waitlist change recorded.', exact: true })).toBeFocused();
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
    expect(await facts(page)).toEqual(later);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('staff reopen a protected archived registered-credit correction after a later registration', async ({ page }) => {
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
    const reopened = await openArchive(fresh);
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
    const denied = fresh.waitForResponse(response => response.url().endsWith(`/receipts/${operation}/`));
    await reopened.getByRole('button', { name: 'Check saved registered-credit correction', exact: true }).click();
    expect((await denied).status()).toBe(403);
    await expect(reopened).toContainText('Private workflow details have been cleared');
    await expect(reopened).not.toContainText('4.5');
    expect((await page.request.post('/fixture/registered-credit-authority/?restore=1')).ok()).toBe(true);
    const verification = await openArchive(await page.context().newPage());
    const verificationPage = verification.page();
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
