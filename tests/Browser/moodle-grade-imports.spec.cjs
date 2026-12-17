'use strict';
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const notificationPerson = require('./helpers/notification-person.cjs');
const id = n => String(n).padStart(26, '0');
const section = id(1), candidate = id(2), a = id(3), b = id(4), notice = id(5), operation = id(6);
const root = `/sis/moodle/grade-imports/${section}/`;
async function fixture(page, options = {}) {
    await notificationPerson(page);
    const state = { calls: [], errors: [], collected: options.collected !== false, accepted: false,
        dismissed: false, requested: false, writes: 0, lostReply: false, failedRead: false, job: null, notice: options.notice ? { id: notice, section_id: section,
            state: 'complete', processed: 1, ready: 1, revision: 1, unread: true, recorded_at: '2026-08-10T10:00:00Z' } : null };
    page.on('pageerror', e => state.errors.push(e.message));
    const final = () => state.accepted || state.dismissed || state.requested;
    const record = () => ({ id: candidate, section_id: section, student_id: id(7), revision: final() ? 2 : 1,
        identity: { name: 'Fictional <b>Learner</b>', institutional_id: 'S-FICTIONAL' },
        state: state.dismissed ? 'dismissed' : state.requested ? 'requested' : state.accepted ? 'accepted' : options.hidden ? 'unavailable' : 'pending',
        observed_at: '2026-08-10T10:00:00Z', grade: { state: options.hidden ? 'hidden' : 'available',
            grade: options.hidden ? null : '91.25000', minimum: '0.00000', maximum: '100.00000' },
        grade_change_request_id: state.requested ? operation : null,
        decision_operation_id: final() ? operation : null,
        disposition: state.accepted || state.dismissed || state.requested ? { reason: 'Fictional retained evaluation reason.', decided_at: '2026-08-10T10:00:00Z' } : null,
        choices: options.hidden || state.accepted || state.requested || state.dismissed ? null : {
            items: [{ id: a, code: 'A' }, { id: b, code: 'B' }], pursuits: [], effective_on_default: '2026-08-10', current_grade_code: null,
        } });
    await page.route('**/sis/**', async route => {
        const r = route.request(), path = new URL(r.url()).pathname;
        const data = r.postData() ? JSON.parse(new URLSearchParams(r.postData()).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, method: r.method(), data, csrf: r.headers()['x-csrf-token'] });
        let result;
        if (path === '/sis/moodle/status/') result = { enabled: true };
        else if (path === '/sis/moodle/installation/') result = { binding: { id: id(9), approved_at: '2026-08-10T10:00:00Z', site_fingerprint: 'a'.repeat(64), instance_fingerprint: 'b'.repeat(64) } };
        else if (path === '/sis/moodle/category-settings/') result = { source: null, version: 0 };
        else if (path === '/sis/moodle/sections/') result = { sync_enabled: true, items: [{ id: section, code: 'BIO.101.01', title: 'Fictional Biology', term_code: '26/FA', moodle_course_id: '42', issue: 'none', members_needing_setup: 0 }] };
        else if (path.endsWith('/record/')) result = { id: section, code: 'BIO.101.01', course_id: id(10), term_id: id(11), active: true, capacity: 20, revision: 'fictional' };
        else if (path === root + 'page/' && options.denied) return route.fulfill({ status: 403, json: { error: 'Fictional grade authority was withdrawn.' } });
        else if (path === root + 'page/') {
            if (data.after && state.pageFailure) {
                state.pageFailure = false;
                return route.fulfill({ status: 503, json: { error: 'Fictional page interruption.' } });
            }
            const items = data.after ? [{ ...record(), id: id(30), student_id: id(10),
                identity: { name: 'Fictional Next Student', institutional_id: 'S-NEXT' } }] : state.collected ? [record()] : [];
            if (options.paged && !data.after) {
                for (let position = 21; position < 30; position++) {
                    items.push({ ...record(), id: id(position), student_id: id(position + 40),
                        identity: { name: `Earlier fictional student ${position}`, institutional_id: `S-${position}` } });
                }
            }
            result = { section_id: data.after && state.wrongPageSection ? id(91) : section, after: data.after ?? null,
                section: { code: 'BIO.101.01', title: 'Fictional Biology' }, enabled: true, revision: 1, request_id: operation,
                job: state.job, items, next_after: options.paged && !data.after ? id(29) : null };
        }
        else if (path === root + 'request/') { state.job = { state: 'queued', processed: 0, ready: 0, issue: 'none' }; result = { request_id: operation, state: 'queued' }; }
        else if (path === root + 'cancel/') { state.job.state = 'cancelled'; result = { state: 'cancelled' }; }
        else if (path === `/sis/students/${id(7)}/directory-privacy/`) result = {
            student_id: id(7), name: 'Fictional Learner', institutional_id: 'S-FICTIONAL',
            status: 'restricted', directory_sharing_restricted: false, as_of: '2026-08-10', timezone: 'UTC',
        };
        else if (path === root + candidate + '/') {
            if (options.readDenied && state.accepted) {
                return route.fulfill({ status: 403, json: { error: 'Fictional withdrawn duty.' } });
            }
            if (options.readConflict && state.accepted && !state.failedRead) {
                state.failedRead = true;
                return route.fulfill({ status: 409, json: { error: 'Fictional current read conflict.' } });
            }
            result = { ...record(), ...(options.mismatchedStudent ? { student_id: id(8) } : {}) };
        }
        else if (path === root + candidate + '/review/') {
            if (state.reviewGate) await state.reviewGate;
            result = { record: record(), operation_id: operation, action: data.action, reason: data.reason,
                grade_review: data.action === 'dismiss' ? null : {
                    grade: { id: state.reviewGrade ?? data.grade_id, code: data.grade_id === a ? 'A' : 'B' },
                    student_id: id(7), section_id: section, operation_id: operation,
                    effective_at: '2026-08-10', requires_approval: !!options.approval,
                }, review_token: 'fictional-private-grade-proof' };
        }
        else if (path === root + candidate + '/confirm/') {
            if (options.stale) return route.fulfill({ status: 409, json: { error: 'The imported result changed. Review it again.' } });
            const review = state.calls.findLast(c => c.path.endsWith('/review/'));
            if (!state.accepted && !state.dismissed && !state.requested) {
                state.writes++;
                state.dismissed = review.data.action === 'dismiss';
                state.requested = !state.dismissed && !!options.approval;
                state.accepted = !state.dismissed && !state.requested;
            }
            if (options.lostReply && !state.lostReply) {
                state.lostReply = true;
                return route.abort('failed');
            }
            result = { candidate_id: candidate, operation_id: operation, state: state.dismissed ? 'dismissed' : state.requested ? 'requested' : 'accepted' };
        } else if (path === root + candidate + '/receipt/') {
            if (!final()) return route.fulfill({ status: 404, json: {} });
            result = { candidate_id: candidate, operation_id: state.receiptMismatch ? id(99) : operation,
                state: state.dismissed ? 'dismissed' : state.requested ? 'requested' : 'accepted' };
        } else if (path === root + candidate + '/receipt/find/') {
            if (!final() || data.operation_id !== operation) return route.fulfill({ status: 404, json: {} });
            result = { section_id: section, candidate_id: candidate, operation_id: operation,
                student_id: id(7), state: record().state, decided_at: '2026-08-10T10:00:00Z' };
        } else if (path === '/sis/moodle/grade-imports/notices/') result = { items: state.notice ? [state.notice] : [], next_after: null };
        else if (path === `/sis/moodle/grade-imports/notices/${notice}/read/`) { state.notice.unread = false; state.notice.revision++; result = { state: 'read' }; }
        else if (path === `/sis/moodle/grade-imports/notices/${notice}/delete/`) { state.notice = null; result = { state: 'deleted' }; }
        else return route.fallback();
        return route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    return state;
}
async function open(page) {
    await page.goto('/admin/');
    await page.getByRole('link', { name: 'Moodle integration', exact: true }).click();
    await page.getByLabel('Search by section code', { exact: true }).fill('BIO');
    await page.locator('#moodle-section-search-form button[type=submit]').click();
    await page.getByRole('button', { name: 'Review imported grades', exact: true }).click();
}
async function review(page) {
    await page.getByRole('button', { name: 'View imported result', exact: true }).click();
    await page.getByLabel('Published SIS grade', { exact: false }).selectOption(a);
    await page.getByLabel('Evaluation reason', { exact: false }).fill('Fictional reviewed academic conversion.');
    await page.getByRole('button', { name: 'Review SIS grade', exact: true }).click();
}
async function accessible(page) {
    await page.setViewportSize({ width: 320, height: 900 });
    const scan = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.locator('#drawer-body').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
}
test('queue submission returns immediately and status can refresh after server completion', async ({ page }) => {
    const state = await fixture(page, { collected: false }); await open(page);
    await page.getByLabel('Evaluation reason', { exact: false }).fill('Fictional background request.');
    await page.getByRole('button', { name: 'Start background intake', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Queued');
    expect(state.calls.some(c => c.path.includes('/run/'))).toBe(false);
    state.collected = true; state.job = { state: 'complete', processed: 1, ready: 1, issue: 'none' };
    await page.getByRole('button', { name: 'Refresh intake status', exact: true }).click();
    await expect(page.getByRole('button', { name: 'View imported result', exact: true })).toBeVisible();
    expect(state.calls.find(c => c.path === root + 'request/').csrf).toBe('fictional-test-token');
    expect(state.errors).toEqual([]);
});
test('review preserves explicit grade and reason and renders source text safely at narrow width', async ({ page }) => {
    const state = await fixture(page); await open(page);
    const notice = page.getByRole('region', { name: 'Student directory privacy', exact: true });
    await expect(notice).toHaveCount(0);
    const check = page.getByRole('button', { name: /^Check directory privacy for Fictional/ });
    await check.press('Enter');
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await page.getByRole('button', { name: 'Close privacy notice', exact: true }).press('Enter');
    await expect(check).toBeFocused();
    await review(page);
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await expect(page.locator('#drawer-body')).toContainText('Fictional <b>Learner</b>');
    await expect(page.locator('#drawer-body b')).toHaveCount(0);
    await page.getByRole('button', { name: 'Revise grade decision', exact: true }).click();
    await expect(page.getByLabel('Published SIS grade', { exact: false })).toHaveValue(a);
    await expect(page.getByLabel('Evaluation reason', { exact: false })).toHaveValue('Fictional reviewed academic conversion.');
    await page.getByRole('button', { name: 'Review SIS grade', exact: true }).click();
    await accessible(page);
    await page.getByRole('button', { name: 'Confirm grade decision', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('SIS grade recorded');
    await expect(page.locator('#drawer-body')).toContainText('Fictional retained evaluation reason.');
    await expect(page.getByRole('button', { name: 'Back to record', exact: true })).toBeVisible();
    expect(state.accepted).toBe(true);
    await page.getByRole('button', { name: 'Back to record', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Section roster', exact: true })).toBeVisible();
    expect(state.errors).toEqual([]);
});
test('a delayed or substituted Moodle review cannot replace the selected grade and reason', async ({ page }) => {
    const state = await fixture(page);
    await open(page);
    await page.getByRole('button', { name: 'View imported result', exact: true }).click();
    const grade = page.getByLabel('Published SIS grade', { exact: false });
    const reason = page.getByLabel('Evaluation reason', { exact: false });
    const preview = page.getByRole('button', { name: 'Review SIS grade', exact: true });
    await grade.selectOption(a);
    await reason.fill('Fictional earlier reason.');
    let release;
    state.reviewGate = new Promise(resolve => { release = resolve; });
    const requested = page.waitForRequest(request => request.url().endsWith(candidate + '/review/'));
    await preview.click();
    await requested;
    await grade.selectOption(b);
    await reason.fill('Fictional revised reason.');
    release();
    const status = page.locator('#drawer-body').getByText('The Moodle grade review could not be verified. Review the current draft again.', { exact: true });
    await expect(status).toBeVisible();
    await expect(page.getByRole('button', { name: 'Confirm grade decision', exact: true })).toHaveCount(0);
    await expect(reason).toHaveValue('Fictional revised reason.');
    state.reviewGrade = a;
    await preview.click();
    await expect(status).toBeVisible();
    await expect(grade).toHaveValue(b);
    await expect(page.getByRole('button', { name: 'Confirm grade decision', exact: true })).toHaveCount(0);
    expect(state.writes).toBe(0);
    state.reviewGrade = null;
    await preview.click();
    await page.getByRole('button', { name: 'Confirm grade decision', exact: true }).press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('SIS grade recorded');
    expect(state.writes).toBe(1);
    expect(state.errors).toEqual([]);
});

test('stale confirmation remains editable without claiming a grade was published', async ({ page }) => {
    const state = await fixture(page, { stale: true }); await open(page); await review(page);
    await page.getByRole('button', { name: 'Confirm grade decision', exact: true }).click();
    await expect(page.locator('#drawer-body').getByRole('alert')).toContainText('This review is no longer current.');
    await expect(page.getByRole('button', { name: 'Confirm grade decision', exact: true })).toBeDisabled();
    expect(state.accepted).toBe(false);
    await page.getByRole('button', { name: 'Revise grade decision', exact: true }).click();
    await expect(page.getByLabel('Published SIS grade', { exact: false })).toHaveValue(a);
    expect(state.errors).toEqual([]);
});
test('hidden total can be dismissed with a reason without choosing an SIS grade', async ({ page }) => {
    const state = await fixture(page, { hidden: true }); await open(page);
    await page.getByRole('button', { name: 'View imported result', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Moodle course total is hidden');
    await expect(page.getByLabel('Published SIS grade', { exact: false })).toHaveCount(0);
    await page.getByLabel('Evaluation reason', { exact: false }).fill('Fictional dismissal of unreleased total.');
    await page.getByRole('button', { name: 'Review dismissal', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm grade decision', exact: true }).click();
    expect(state.dismissed).toBe(true); expect(state.accepted).toBe(false); expect(state.errors).toEqual([]);
});
test('approval policy produces a correction-request handoff', async ({ page }) => {
    const state = await fixture(page, { approval: true }); await open(page); await review(page);
    await expect(page.locator('#drawer-body')).toContainText('independent approval');
    await page.getByRole('button', { name: 'Confirm grade decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review grade-correction request', exact: true })).toBeVisible();
    expect(state.requested).toBe(true); expect(state.accepted).toBe(false); expect(state.errors).toEqual([]);
});
test('completion notification is private and deletion uses the owned notification endpoint', async ({ page }) => {
    const state = await fixture(page, { notice: true }); await page.goto('/admin/');
    await page.locator('#workspace-notifications-open').click();
    await expect(page.getByRole('heading', { name: 'Moodle grade intake finished', exact: true })).toBeVisible();
    const card = page.locator('[data-update-id="' + notice + '"]');
    await card.getByRole('button', { name: 'Delete notification', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Moodle grade intake finished', exact: true })).toHaveCount(0);
    expect(state.notice).toBeNull(); expect(state.errors).toEqual([]);
});

test('completion notification marks itself read and opens the section intake', async ({ page }) => {
    const state = await fixture(page, { notice: true }); await page.goto('/admin/');
    await page.locator('#workspace-notifications-open').click();
    await page.getByRole('button', { name: 'Review imported grades', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Moodle grade intake', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'View imported result', exact: true })).toBeVisible();
    expect(state.notice.unread).toBe(false); expect(state.notice.revision).toBe(2);
    expect(state.errors).toEqual([]);
});
test('authority loss after opening a notification produces an accessible drawer error', async ({ page }) => {
    const state = await fixture(page, { notice: true, denied: true }); await page.goto('/admin/');
    await page.locator('#workspace-notifications-open').click();
    await page.getByRole('button', { name: 'Review imported grades', exact: true }).click();
    await expect(page.locator('#drawer-error')).toContainText('This task needs additional access.');
    await expect(page.getByRole('button', { name: 'View imported result', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});


test('a different student result leaves imported grade and privacy details unavailable', async ({ page }) => {
    const state = await fixture(page, { mismatchedStudent: true });
    await open(page);
    await page.getByRole('button', { name: 'View imported result', exact: true }).click();
    await expect(page.locator('#drawer-body').getByRole('alert')).toBeVisible();
    await expect(page.locator('#drawer-body')).not.toContainText('91.25000');
    await expect(page.getByRole('button', { name: 'Review SIS grade', exact: true })).toHaveCount(0);
    expect(state.calls.filter(c => c.path.endsWith('/directory-privacy/'))).toHaveLength(0);
});


for (const failure of ['lostReply', 'readConflict']) {
    test(`Moodle grade confirmation recovers the exact proof after ${failure}`, async ({ page }) => {
        const state = await fixture(page, { [failure]: true });
        await open(page);
        await review(page);
        await page.getByRole('button', { name: 'Confirm grade decision', exact: true }).click();
        const retry = page.getByRole('button', {
            name: failure === 'lostReply' ? 'Check saved Moodle grade decision' : 'Reload recorded Moodle grade result', exact: true,
        });
        await expect(retry).toBeEnabled();
        await expect(page.getByRole('button', { name: 'Revise grade decision', exact: true })).toBeDisabled();
        await page.keyboard.press('Escape');
        await expect(retry).toBeVisible();
        if (failure === 'lostReply') {
            state.receiptMismatch = true;
            await retry.press('Enter');
            await expect(page.getByRole('alert')).toContainText('The saved Moodle grade decision could not be verified.');
            state.receiptMismatch = false;
        }
        await retry.press('Enter');
        await expect(page.locator('#drawer-body')).toContainText('SIS grade recorded');
        const confirmations = state.calls.filter(call => call.path === root + candidate + '/confirm/');
        expect(confirmations).toHaveLength(1);
        const receipts = state.calls.filter(call => call.path === root + candidate + '/receipt/');
        expect(receipts).toHaveLength(failure === 'lostReply' ? 2 : 0);
        for (const receipt of receipts) {
            expect(receipt.data).toEqual(confirmations[0].data);
            expect(receipt.csrf).toBeTruthy();
        }
        expect(state.writes).toBe(1);
        expect(state.errors).toEqual([]);
    });
}


test('an original Moodle grade decision can be reopened by its reference after leaving the review', async ({ page }) => {
    const state = await fixture(page);
    await open(page);
    await review(page);
    const reference = candidate + '/' + operation;
    await expect(page.locator('#drawer-body')).toContainText(reference);
    await page.getByRole('button', { name: 'Confirm grade decision', exact: true }).press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('SIS grade recorded');
    await open(page);
    const finder = page.locator('details').filter({ hasText: 'Find a saved Moodle grade decision' });
    await finder.locator('summary').click();
    await expect(finder).toHaveAttribute('open', '');
    const input = finder.getByLabel('Moodle grade decision reference');
    await input.fill(reference.toLowerCase());
    await input.press('Enter');
    await expect(finder.getByRole('status')).toBeFocused();
    await expect(finder).toContainText('SIS grade recorded');
    await expect(finder).not.toContainText('Fictional retained evaluation reason.');
    await finder.getByRole('button', { name: 'View imported result', exact: true }).press('Enter');
    await expect(page.locator('#drawer-body')).toContainText('Fictional retained evaluation reason.');
    expect(state.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(1);
    expect(state.writes).toBe(1);
    expect(state.errors).toEqual([]);
});

test('withdrawn grade access after confirmation clears the source, proof and privacy notice', async ({ page }) => {
    const state = await fixture(page, { readDenied: true });
    await open(page);
    await review(page);
    await page.getByRole('button', { name: 'Confirm grade decision', exact: true }).click();
    const drawer = page.locator('#drawer-body');
    await expect(drawer.getByRole('alert')).toContainText('Private workflow details have been cleared');
    await expect(drawer).not.toContainText('91.25000');
    await expect(drawer.getByRole('region', { name: 'Student directory privacy', exact: true })).toHaveCount(0);
    await expect(drawer.getByRole('button', { name: 'Retry original request', exact: true })).toHaveCount(0);
    expect(state.writes).toBe(1);
});


test('loading more imported results clears the selected privacy notice', async ({ page }) => {
    const state = await fixture(page, { paged: true });
    await open(page);
    await page.getByRole('button', { name: /^Check directory privacy for Fictional/ }).press('Enter');
    const notice = page.getByRole('region', { name: 'Student directory privacy', exact: true });
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await page.getByRole('button', { name: /more imported results/i }).click();
    await expect(page.getByRole('heading', { name: 'Fictional Next Student', exact: true })).toBeVisible();
    await expect(notice).toHaveCount(0);
    expect(state.calls.filter(c => c.path.endsWith('/directory-privacy/'))).toHaveLength(1);
});

test('Moodle intake retries the selected cursor and clears a page for another section', async ({ page }) => {
    const state = await fixture(page, { paged: true });
    await open(page);
    const more = page.getByRole('button', { name: 'More imported results', exact: true });
    state.pageFailure = true;
    await more.press('Enter');
    await expect(page.getByText('The next page could not be loaded.', { exact: false })).toBeFocused();
    await expect(page.locator('#drawer-body')).toContainText('Fictional <b>Learner</b>');
    state.wrongPageSection = true;
    await more.press('Enter');
    const drawer = page.locator('#drawer-body');
    await expect(drawer.getByRole('alert')).toBeFocused();
    await expect(drawer).not.toContainText('Fictional <b>Learner</b>');
    await expect(drawer).not.toContainText('Fictional Next Student');
    expect(state.calls.filter(call => call.path === root + 'page/' && call.data.after).map(call => call.data.after))
        .toEqual([id(29), id(29)]);
    expect(state.errors).toEqual([]);
});
