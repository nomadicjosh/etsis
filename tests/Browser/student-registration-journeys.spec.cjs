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
    await page.setViewportSize({ width: 320, height: 900 });
    expect((await new AxeBuilder({ page }).include('#campus-dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect(registered.events).toBeGreaterThan(before.events);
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
    await retry.focus(); await office.keyboard.press('Enter');
    await expect(office.locator('#drawer-body')).toContainText('original accepted registration result');
    await expect(office.locator('#drawer-body')).toContainText(receipt.enrollment_id);
    expect(count).toBe(2); expect(await facts(page)).toEqual(withdrawn);
    await office.unroute('**/bypass/confirm/');
    expect(await json(office, base + 'bypass/confirm/', original, staff)).toEqual(receipt);
    expect(await facts(page)).toEqual(withdrawn);
    const history = await json(office, base + 'bypass/history/', undefined, staff);
    expect(history.items[0]).toMatchObject({ entry_id: entry.entry_id, enrollment_id: receipt.enrollment_id,
        reason: 'Fictional confidential reviewed priority exception.' });
    await office.getByRole('button', { name: 'Back to queue', exact: true }).click();
    await expect(office.locator('#drawer-body')).toContainText('Fictional Later Student');
    await expect(office.getByRole('button', { name: 'Review priority bypass', exact: true })).toHaveCount(0);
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
    await office.getByRole('button', { name: 'Retry original request', exact: true }).click();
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
    let original = null, accepted = null, lost = false;
    await page.route('**' + ownerBase + 'confirm/', async route => {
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
    await json(other, ownerBase + 'confirm/', cancellation);
    const staffBase = `/sis/sections/${ids.section}/waitlist/`;
    const later = await json(other, staffBase + 'review/', { student_id: ids.later_student, action: 'requested', entry_id: null }, staff);
    await json(other, staffBase + 'confirm/', { ...later, student_id: ids.later_student }, staff);
    const rejoin = await json(other, ownerBase + 'review/', { action: 'requested', entry_id: null });
    await json(other, ownerBase + 'confirm/', rejoin);
    const current = await json(other, ownerBase);
    expect(current.entry_id).not.toBe(first.entry_id); expect(current.rank).toBe(2);
    const preserved = await facts(other);
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('This is the original result.');
    await expect(page.getByRole('dialog')).toContainText(accepted.operation_id);
    expect(await facts(page)).toEqual(preserved);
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
    await page.setExtraHTTPHeaders(staff);
    await openReinstatement(page);
    await page.request.post('/fixture/reinstatement-authority/');
    await page.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Access to reinstatement changed.');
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
    await page.getByRole('button', { name: 'Confirm reinstatement', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Enrollment reinstated.');
    expect(await facts(page)).toMatchObject({ enrollment_id: original.enrollment_id, credit_id: original.credit_id,
        balance_minor: 10000, financial_digest: original.financial_digest });
    await page.setExtraHTTPHeaders({});
    await page.goto('/portal/student/registration/');
    await expect(page.getByRole('table', { name: 'Your course registrations' })).toContainText('Registered');
    const grades = await json(page, `/portal/api/students/${ids.student}/transcript/`);
    expect(grades.items[0].grade_code).toBeNull();
    await drop(page);
    const laterWithdrawal = await facts(page);
    await json(page, `${base}confirm/`, accepted, staff);
    expect(await facts(page)).toEqual(laterWithdrawal);
    const history = await json(page, `/sis/students/${ids.student}/registration-history/`, {}, staff);
    expect(history.items[0].items.map(item => item.action)).toEqual(['registered', 'late_drop', 'reinstated', 'late_drop']);
});
