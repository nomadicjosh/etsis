const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const student = id(1), from = id(2), to = id(3), enrollment = id(4);
const gate = () => { let release; const pending = new Promise(resolve => { release = resolve; }); return { pending, release }; };
async function fixture(page, kind, owner, options = {}) {
    const calls = [], errors = [], saved = new Map();
    let reviews = 0, commits = 0, receipts = 0, choices = 0, checks = 0;
    page.on('pageerror', error => errors.push(error.message));
    const person = { id: student, person_id: id(5), given_name: 'Alex', family_name: 'Example', institutional_id: 'FICTIONAL', active: true,
        primary_program: { code: 'BA', title: 'Fictional program' }, entry_term: { code: '26/FA' } };
    const registered = { id: enrollment, section_id: from, course_code: 'MATH.101', section_code: 'MATH.101.A', status: 'A' };
    const financial = { currency: 'USD', credit_minor: 1000, new_charge_minor: 1500, net_change_minor: 500, problems: [] };
    const drop = operation => ({ student_id: student, section_id: from, enrollment_id: enrollment, version: 0, operation_id: operation,
        revision: 'a'.repeat(64), effective_on: '2026-08-10', section_code: registered.section_code, ...person, id: undefined,
        outcome: { delete_records: true, grade_code: null, counts_gpa: false, term_code: '26/FA', grace_ends_on: '2026-08-15' } });
    const change = (operation, target) => ({ from: { registered_milli: 3000, section_id: from, enrollment_id: enrollment, code: registered.section_code,
        effective_on: '2026-08-10', grace_ends_on: '2026-08-15' }, target: {
        section: { id: target, code: 'MATH.101.B', course_code: 'MATH.101', course_title: 'Private fictional <b>algebra</b>', credits_milli: 3000,
            seats_remaining: 12, active: true, prerequisite_courses: [], term_starts_on: '2026-08-01', term_ends_on: '2026-12-18' },
        students: [{ id: student, issues: [], readiness: [], enrollment_id: null, prerequisites: { status: 'not_required', course_statuses: [] },
            schedule: { status: 'clear', blocked: false, conflict_count: 0, unpublished_count: 0, conflicts: [] },
            charges: { currency: 'USD', total_minor: 1500, items: [], problems: [] } }],
    }, financial, can_confirm: true, operation_id: operation, revision: 'a'.repeat(64), review_token: 'fictional-change-' + reviews });
    await page.route(/\/(?:sis|portal\/api)\//, async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const raw = req.postData(), data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        const fail = status => route.fulfill({ status, json: { error: 'Fictional private upstream trace must stay hidden.' } });
        let result = { items: [], next_after: null };
        if (path.endsWith('/drop-review/') || path.endsWith('/section-changes/review/')) {
            reviews++;
            if (options.reviewGate && reviews === 1) await options.reviewGate.pending;
            if (options.reviewFail && reviews === 1) return fail(options.reviewFail);
            result = kind === 'drop' ? drop(id(40 + reviews)) : change(id(40 + reviews), data.to_section_id);
            if (kind === 'change') result.target.students[0].credits_milli = data.credits_milli;
            if (options.badReview) { if (kind === 'drop') result.enrollment_id = 'invalid'; else result.target.students[0].id = id(90); }
        } else if (path.endsWith('/section-changes/choices/')) {
            choices++;
            if (options.choiceGate && data.search === 'old') { await options.choiceGate.pending; return fail(403); }
            if (options.pageFail && data.after && choices === 2) return fail(409);
            result = { student_id: student, from_section_id: from, search: data.search, after: data.after,
                from_enrollment_id: enrollment, from_code: registered.section_code, grace_ends_on: '2026-08-15', next_after: data.after ? null : id(10),
                items: [{ id: data.after ? id(6) : to, code: data.after ? 'MATH.101.C' : 'MATH.101.B', capacity: 20, fee_minor: 1500, currency: 'USD',
                    student_selectable_credits: true, credits_milli: 3000, credit_policy: { minimum_milli: 1000, maximum_milli: 6000, increment_milli: 500 } }] };
            if (options.long) result.next_after = id(100 + choices);
            if (options.cycle && data.after) result.next_after = data.after;
            if (options.wrongChoicePage && data.after) Object.assign(result, { after: null, items: [], next_after: null });
        } else if (path === '/sis/registrations/drop/' || path === '/portal/api/drop/' || path.endsWith('/section-changes/commit/')) {
            commits++;
            if (options.refusal && commits === 1) return fail(options.refusal);
            result = kind === 'drop' ? { ...drop(data.operation_id), academic_records_removed: true, course_charge: 'reversed', cash_refund_issued: false } : {
                change_id: data.operation_id, student_id: student, from_section_id: from, to_section_id: data.to_section_id,
                registered_credits: { from_milli: 3000, to_milli: data.credits_milli ?? 3000 },
                removed_enrollment_id: enrollment, enrollment_id: id(8), effective_on: '2026-08-10', cash_refund_issued: false, financial };
            if (!options.unknown || commits > 1) saved.set(data.operation_id, structuredClone(result));
            if (options.commitGate) await options.commitGate.pending;
            if ((options.lose || options.unknown) && commits === 1) return route.abort('failed');
            if (options.badReceipt) result.student_id = id(90);
        } else if (path.includes('/course-drops/') || path.includes('/drop-receipts/')) {
            receipts++;
            if (options.receiptFail && receipts === 1) return fail(409);
            if (options.receiptDeny) return fail(options.receiptDeny);
            result = saved.get(path.split('/').at(-2));
            if (!result) return fail(404);
        } else if (path.endsWith('/degree-programs/')) {
            result = { student_id: student, after: data.after, next_after: null, items: [
                { id: id(7), program_code: 'BA', program_title: 'Fictional program', term_code: '26/FA', status: 'active' },
            ] };
        } else if (['/portal/api/student-links/', '/portal/api/registration-context/'].includes(path)) {
            checks++;
            if (options.accessDenied && checks > 1) return fail(404);
            result = { person: { id: id(5), given_name: 'Alex', family_name: 'Example' },
                students: [{ id: student, active: true, enrollments: [registered] }], applications: [], accounts: [], news: [], restrictions: [], transcript_requests: [] };
        } else if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/students/') result = { items: [person], next_after: null };
        else if (path.endsWith('/record/')) result = person;
        else if (path.includes('/context/enrollments/')) result = { items: [registered], next_after: null };
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    if (owner) await page.goto('/portal/student/registration/' + (options.theme ? '?theme=' + options.theme : ''));
    else {
        await page.goto('/admin/registration-plan-fixture/');
        await page.locator('.workspace-nav-link[data-workspace="students"]').click();
        await page.locator('#directory-search').fill('Alex'); await page.locator('#directory-search').press('Enter');
        await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    }
    await page.getByRole('button', { name: kind === 'drop' ? 'Drop / withdraw' : 'Change section', exact: true }).first().click();
    const root = page.locator('.registration-change');
    const confirm = page.getByRole('button', { name: kind === 'change' ? 'Confirm section change' : owner ? 'Confirm drop / withdrawal' : 'Confirm course drop', exact: true });
    const openReview = async () => { if (kind === 'change') await page.getByRole('button', { name: 'Review MATH.101.B', exact: true }).click(); };
    const commands = () => calls.filter(call => call.path === '/portal/api/drop/' || call.path === '/sis/registrations/drop/' || call.path.endsWith('/section-changes/commit/'));
    return { root, confirm, openReview, commands, calls, errors, counts: () => ({ reviews, commits, receipts, choices, checks }) };
}
const uncertain = page => page.getByRole('alert').filter({ hasText: 'The result is uncertain.' });
const retry = page => page.getByRole('button', { name: 'Retry original request', exact: true });
const denied = page => page.getByRole('alert').filter({ hasText: /Private .*details.*cleared/ }).last();
async function finished(page, owner) {
    if (owner) await expect(page.locator('#campus-dialog')).toBeHidden();
    else await expect(page.getByText(/Course removed\.|The original registration and replacement were saved together\./).first()).toBeVisible();
}

for (const kind of ['drop', 'change']) for (const owner of [false, true]) {
    const name = `${owner ? 'owner' : 'staff'} ${kind}`;
    test(`${name} recovers an unavailable review locally without exposing the failure`, async ({ page }) => {
        const f = await fixture(page, kind, owner, { reviewFail: 503 }); await f.openReview();
        await expect(f.root).toContainText('could not be read'); await expect(f.root).not.toContainText('upstream trace');
        await page.getByRole('button', { name: 'Refresh review', exact: true }).click();
        await expect(f.confirm).toBeEnabled(); expect(f.counts().reviews).toBe(2); expect(f.commands()).toHaveLength(0); expect(f.errors).toEqual([]);
    });
    test(`${name} locks an uncertain confirmation and retries its original private command`, async ({ page }) => {
        const f = await fixture(page, kind, owner, { lose: true }); await f.openReview(); await f.confirm.click();
        await expect(uncertain(page)).toBeFocused();
        await expect(page.getByRole('button', { name: 'Refresh review', exact: true })).toBeDisabled();
        await expect(page.getByRole('button', { name: kind === 'drop' ? 'Back to student' : 'Choose another section', exact: true })).toBeDisabled();
        await page.keyboard.press('Escape'); await expect(f.root).toBeVisible(); await expect(f.root).toContainText('Resolve the original registration change');
        await retry(page).click(); await finished(page, owner);
        expect(f.commands()).toHaveLength(2); expect(f.commands()[0].data).toEqual(f.commands()[1].data);
        expect(f.commands().every(call => call.csrf === 'fictional-test-token')).toBe(true);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0); expect(f.errors).toEqual([]);
    });
    test(`${name} requires a fresh explicit comparison after a definite refusal`, async ({ page }) => {
        const f = await fixture(page, kind, owner, { refusal: 409 }); await f.openReview(); await f.confirm.click();
        await expect(f.confirm).toBeDisabled(); await expect(page.getByRole('button', { name: 'Refresh review', exact: true })).toBeEnabled();
        await page.getByRole('button', { name: 'Refresh review', exact: true }).click(); await f.confirm.click(); await finished(page, owner);
        expect(f.commands()).toHaveLength(2); expect(f.commands()[0].data.operation_id).not.toBe(f.commands()[1].data.operation_id); expect(f.errors).toEqual([]);
    });
    for (const source of ['review', 'commit', 'mismatch']) test(`${name} clears a refused or mismatched ${source} and its retired controls`, async ({ page }) => {
        const f = await fixture(page, kind, owner, source === 'review' ? { reviewFail: 403 } : source === 'commit' ? { refusal: 403 } : { badReview: true });
        await f.openReview(); if (source === 'commit') await f.confirm.click();
        await expect(denied(page)).toBeVisible(); await expect(page.locator(owner ? '#campus-dialog-body' : '#drawer-body')).not.toContainText('Alex Example'); await expect(f.confirm).toHaveCount(0);
        if (!owner) {
            await expect(page.locator('#drawer-title')).toHaveText('Registration record unavailable');
            await expect(page.locator('#drawer-body .record-task-navigation')).toHaveCount(0);
        }
        expect(f.commands()).toHaveLength(source === 'commit' ? 1 : 0); expect(f.errors).toEqual([]);
    });
}

for (const owner of [false, true]) {
    test(`${owner ? 'owner' : 'staff'} drop clears its proof when the required private receipt read is denied`, async ({ page }) => {
        const f = await fixture(page, 'drop', owner, { receiptDeny: 403 }); await f.confirm.click();
        await expect(denied(page)).toBeVisible(); await expect(f.confirm).toHaveCount(0); expect(f.commands()).toHaveLength(1);
    });
    for (const kind of ['drop', 'change']) test(`${owner ? 'owner' : 'staff'} ${kind} rejects an accepted receipt for a different student`, async ({ page }) => {
        const f = await fixture(page, kind, owner, { badReceipt: true }); await f.openReview(); await f.confirm.click();
        await expect(denied(page)).toBeVisible(); await expect(f.confirm).toHaveCount(0); expect(f.commands()).toHaveLength(1);
    });
    test(`${owner ? 'owner' : 'staff'} drop retains an accepted command through a failed required receipt read`, async ({ page }) => {
        const f = await fixture(page, 'drop', owner, { receiptFail: true }); await f.confirm.click(); await expect(uncertain(page)).toBeFocused();
        await retry(page).click(); await finished(page, owner); expect(f.commands()[0].data).toEqual(f.commands()[1].data); expect(f.counts().receipts).toBe(2);
    });
    test(`${owner ? 'owner' : 'staff'} drop checks missing receipts without replacing its unresolved original`, async ({ page }) => {
        const f = await fixture(page, 'drop', owner, { unknown: true }); await f.confirm.click(); await expect(uncertain(page)).toBeFocused();
        await page.getByRole('button', { name: 'Check saved drop', exact: true }).click(); await expect(f.root).toContainText('could not be verified');
        await expect(page.getByRole('button', { name: 'Refresh review', exact: true })).toBeDisabled(); await retry(page).click(); await finished(page, owner);
        expect(f.commands()[0].data).toEqual(f.commands()[1].data);
    });
    test(`${owner ? 'owner' : 'staff'} replacement paging retries the exact source and retains credit drafts on return`, async ({ page }) => {
        const f = await fixture(page, 'change', owner, { pageFail: true }); await page.getByLabel('MATH.101.B', { exact: true }).fill('2.5');
        await page.getByRole('button', { name: 'Next sections', exact: true }).click();
        await page.getByLabel('Find a section', { exact: true }).fill('unsubmitted search');
        await page.getByRole('button', { name: 'Retry replacement sections', exact: true }).click();
        await expect(page.getByLabel('Find a section', { exact: true })).toHaveValue('unsubmitted search');
        await page.getByRole('button', { name: 'Review MATH.101.C', exact: true }).click();
        await page.getByRole('button', { name: 'Choose another section', exact: true }).click(); await expect(page.getByLabel('MATH.101.C', { exact: true })).toHaveValue('3');
        await page.getByRole('button', { name: 'Previous sections', exact: true }).click(); await expect(page.getByLabel('MATH.101.B', { exact: true })).toHaveValue('2.5');
        await f.openReview(); await f.confirm.click(); await finished(page, owner);
        const reads = f.calls.filter(call => call.path.endsWith('/section-changes/choices/')); expect(reads[1].data).toEqual(reads[2].data);
        expect(f.commands()[0].data.credits_milli).toBe(2500); expect(f.errors).toEqual([]);
    });
    test(`${owner ? 'owner' : 'staff'} replacement paging rejects an empty reply for a different cursor`, async ({ page }) => {
        const f = await fixture(page, 'change', owner, { wrongChoicePage: true });
        await page.getByRole('button', { name: 'Next sections', exact: true }).click();
        await expect(denied(page)).toBeVisible();
        await expect(page.getByRole('button', { name: 'Review MATH.101.B', exact: true })).toHaveCount(0);
        expect(f.commands()).toHaveLength(0);
    });
}

for (const kind of ['drop', 'change']) for (const owner of [false, true]) test(`${owner ? 'owner' : 'staff'} ${kind} closure clears a delayed private review`, async ({ page }) => {
    const wait = gate(), f = await fixture(page, kind, owner, { reviewGate: wait }); await f.openReview();
    await expect.poll(() => f.counts().reviews).toBe(1);
    await page.locator(owner ? '#campus-dialog .btn-close' : '#record-drawer .btn-close').click();
    wait.release(); await expect(page.locator(owner ? '#campus-dialog' : '#record-drawer')).toBeHidden();
    await expect(f.confirm).toHaveCount(0); expect(f.commands()).toHaveLength(0); expect(f.errors).toEqual([]);
});

test('an unresolved missing drop receipt clears the owner view after a refused authority recheck', async ({ page }) => {
    const f = await fixture(page, 'drop', true, { unknown: true, accessDenied: true }); await f.confirm.click(); await expect(uncertain(page)).toBeFocused();
    await page.getByRole('button', { name: 'Check saved drop', exact: true }).click();
    await expect(denied(page)).toBeVisible(); await expect(retry(page)).toHaveCount(0); expect(f.commands()).toHaveLength(1);
});

for (const kind of ['drop', 'change']) for (const mode of ['hidden', 'detached', 'pagehide']) test(`${kind} ${mode} suppresses accepted late results and reattached confirmation controls`, async ({ page }) => {
    const wait = gate(), f = await fixture(page, kind, mode === 'pagehide', { commitGate: wait }); await f.openReview(); await f.confirm.click();
    await expect.poll(() => f.counts().commits).toBe(1);
    await f.confirm.evaluate((button, mode) => {
        window.retiredChange = button.parentElement;
        const root = button.closest('.registration-change');
        if (mode === 'pagehide') dispatchEvent(new Event('pagehide')); else if (mode === 'hidden') root.hidden = true; else root.remove();
    }, mode);
    wait.release(); await page.waitForTimeout(80);
    await page.evaluate(() => { document.body.append(window.retiredChange); window.retiredChange.querySelector('button').click(); });
    await page.waitForTimeout(80); await page.evaluate(() => window.retiredChange.remove());
    expect(f.counts().commits).toBe(1); expect(f.counts().receipts).toBe(0); expect(f.errors).toEqual([]);
});

for (const kind of ['drop', 'change']) for (const theme of ['campus-harbor', 'campus-quad', 'campus-horizon', 'staff']) test(`${kind} recovery ${theme} supports keyboard retry, doubled text and 320px reflow`, async ({ page }) => {
    const owner = theme !== 'staff', f = await fixture(page, kind, owner, { lose: true, theme }); await f.openReview(); await f.confirm.click();
    await expect(uncertain(page)).toBeFocused(); await page.setViewportSize({ width: 320, height: 950 });
    const original = await page.locator('html').evaluate(element => parseFloat(getComputedStyle(element).fontSize));
    await page.locator('html').evaluate((element, size) => element.style.setProperty('font-size', `${size}px`, 'important'), original * 2);
    await expect.poll(() => page.locator('html').evaluate(element => ({ font: getComputedStyle(element).fontSize,
        inline: element.style.cssText, transition: getComputedStyle(element).transition, animation: getComputedStyle(element).animationName })))
        .toMatchObject({ font: `${original * 2}px` });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    expect((await new AxeBuilder({ page }).include(owner ? '#campus-dialog' : '#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    if (kind === 'change' && theme === 'campus-quad') {
        await uncertain(page).scrollIntoViewIfNeeded(); await page.screenshot({ path: 'test-results/section-change-quad-320-double.png' });
    }
    const control = retry(page); await control.focus(); await page.keyboard.press('Enter'); await finished(page, owner);
    expect(f.commands()).toHaveLength(2); expect(f.errors).toEqual([]);
});

test('a superseded replacement choice refusal cannot erase the newer valid search', async ({ page }) => {
    const wait = gate(), f = await fixture(page, 'change', true, { choiceGate: wait });
    await page.getByLabel('Find a section', { exact: true }).fill('old'); await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.getByLabel('Find a section', { exact: true }).fill('current'); await page.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review MATH.101.B', exact: true })).toBeVisible(); wait.release(); await page.waitForTimeout(80);
    await expect(page.getByRole('button', { name: 'Review MATH.101.B', exact: true })).toBeVisible(); expect(f.errors).toEqual([]);
});
test('a cyclic replacement cursor is refused before presenting another partial choice', async ({ page }) => {
    const f = await fixture(page, 'change', true, { cycle: true }); await page.getByRole('button', { name: 'Next sections', exact: true }).click();
    await expect(denied(page)).toBeVisible(); await expect(page.getByRole('button', { name: 'Review MATH.101.C', exact: true })).toHaveCount(0); expect(f.commands()).toHaveLength(0);
});
test('replacement choices stop at fifty pages and allow a narrower search with retained credits', async ({ page }) => {
    const f = await fixture(page, 'change', true, { long: true }); await page.getByLabel('MATH.101.B', { exact: true }).fill('2.5');
    for (let n = 0; n < 49; n++) {
        await page.getByRole('button', { name: 'Next sections', exact: true }).click();
        await expect.poll(() => f.counts().choices).toBe(n + 2);
    }
    await page.getByRole('button', { name: 'Next sections', exact: true }).click(); await expect(f.root).toContainText('page limit was reached');
    expect(f.counts().choices).toBe(50);
    await page.getByLabel('Find a section', { exact: true }).fill('MATH.101.B'); await page.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.getByLabel('MATH.101.B', { exact: true })).toHaveValue('2.5'); expect(f.counts().choices).toBe(51); expect(f.commands()).toHaveLength(0);
});
