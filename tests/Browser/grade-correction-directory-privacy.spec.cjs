const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const requestId = n => id(10 + n), studentId = n => id(n);
const notice = page => page.getByRole('region', { name: 'Student directory privacy', exact: true });
const drawer = page => page.locator('#drawer-body');

async function fixture(page, { paged = false } = {}) {
    const state = { calls: [], errors: [], sourceFailure: null, reviewFailure: null, commitFailure: null,
        sourceGate: null, reviewGate: null, commitGate: null, privacyGate: null, privacyFailure: null,
        sourceOverride: {}, reviewOverride: {}, resolved: false };
    const decisions = new Map();
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        const data = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : null;
        state.calls.push({ path, data, csrf: request.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null }, failure;
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/grade-changes/') {
            result.items = (state.resolved || data.after ? [2] : paged ? [1] : [1, 2]).map(n => ({
                id: requestId(n), student_id: studentId(n), institutional_id: `STUDENT-${n}`,
                course_code: `FICT.${n}`, before: 'B', proposed: 'A',
            }));
            if (paged && !data.after && !state.resolved) result.next_after = requestId(1);
        }
        else if (path === '/sis/grade-change-policy/') result = { mode: 'approval', revision: 1 };
        else if (path.endsWith('/directory-privacy/')) {
            const student = path.split('/')[3], n = student === studentId(1) ? 1 : 2;
            if (n === 1 && state.privacyGate) await state.privacyGate;
            failure = state.privacyFailure;
            result = { student_id: student, name: `Current ${n === 1 ? 'Alpha <script>' : 'Beta'}`,
                institutional_id: `STUDENT-${n}`, status: n === 1 ? 'restricted' : 'none_recorded',
                directory_sharing_restricted: false, as_of: '2026-11-20', timezone: 'UTC' };
        } else if (path.startsWith('/sis/grade-changes/')) {
            const n = path.split('/')[3] === requestId(1) ? 1 : 2;
            if (path.endsWith('/review/')) {
                if (n === 1 && state.reviewGate) await state.reviewGate;
                failure = state.reviewFailure;
                decisions.set(n, data.outcome);
                result = { request_id: requestId(n), student_id: studentId(n), ...data, operation_id: id(60 + n), version: 3,
                    before: { code: 'B' }, grade: { code: 'A' }, review_token: 'fictional-original-proof',
                    ...state.reviewOverride };
            } else if (path.endsWith('/commit/')) {
                if (n === 1 && state.commitGate) await state.commitGate;
                failure = state.commitFailure;
                if (!failure) state.resolved = true;
                result = { operation_id: id(60 + n), first_version: 3, last_version: 3 };
            } else {
                if (n === 1 && state.sourceGate) await state.sourceGate;
                failure = state.sourceFailure;
                result = { id: requestId(n), student_id: studentId(n), institutional_id: `STUDENT-${n}`,
                    course_code: `FICT.${n}`, status: state.resolved && n === 1 ? decisions.get(n) : 'pending',
                    before: { code: 'B' }, grade: { code: 'A' },
                    reason: `Private fictional request ${n}`, effective_at: '2026-11-20T12:00:00Z',
                    can_approve: true, can_reject: true, can_cancel: false, ...state.sourceOverride };
            }
        }
        return route.fulfill({ status: failure || 200,
            json: failure ? { error: 'Fictional protected upstream detail' } : result,
            headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/');
    await page.locator('.workspace-nav-link[data-workspace="students"]').click();
    await page.getByRole('button', { name: 'Review requested grade corrections', exact: true }).click();
    return state;
}
async function open(page, n = 1, wait = true) {
    await page.getByRole('button', { name: 'Review request', exact: true }).nth(n - 1).click();
    if (wait) await expect(notice(page)).toBeVisible();
}
async function review(page) {
    await page.getByRole('textbox', { name: 'Reason for decision', exact: true }).fill('Private fictional independent review.');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm decision', exact: true })).toBeVisible();
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}
async function cleared(page) {
    await expect(notice(page)).toContainText('Privacy status is unavailable');
    await expect(drawer(page)).not.toContainText('Current Alpha');
    await expect(drawer(page)).not.toContainText('Private fictional');
    await expect(page.getByRole('textbox', { name: 'Reason for decision', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm decision', exact: true })).toHaveCount(0);
}

test('pending grade corrections check only the selected student and clear the notice on paging', async ({ page }) => {
    const state = await fixture(page, { paged: true });
    const first = page.getByRole('button', { name: 'Check directory privacy for STUDENT-1' });
    await expect(first).toBeVisible();
    expect(state.calls.filter(call => call.path.endsWith('/directory-privacy/'))).toHaveLength(0);
    await first.press('Enter');
    await expect(notice(page)).toContainText('STUDENT-1');
    await page.getByRole('button', { name: 'Close privacy notice' }).click();
    await expect(first).toBeFocused();
    await first.click();
    await expect(notice(page)).toContainText('STUDENT-1');
    await page.getByRole('button', { name: 'Next page' }).click();
    const second = page.getByRole('button', { name: 'Check directory privacy for STUDENT-2' });
    await expect(second).toBeVisible();
    await expect(notice(page)).toHaveCount(0);
    await second.click();
    await expect(notice(page)).toContainText('STUDENT-2');
    await page.getByRole('button', { name: 'Review request', exact: true }).click();
    await expect(drawer(page)).toContainText('Private fictional request 2');
    await expect(notice(page)).toContainText('STUDENT-2');
    expect(state.errors).toEqual([]);
});

test('independent grade review, revised decisions and exact retry retain the correct current privacy notice', async ({ page }) => {
    const state = await fixture(page); await open(page);
    await expect(notice(page)).toContainText('Current Alpha <script>');
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    await expect(notice(page).locator('script')).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await accessible(page);
    await review(page); await expect(notice(page)).toContainText('STUDENT-1');
    await accessible(page);
    await page.getByRole('button', { name: 'Change review', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Reason for decision', exact: true })).toHaveValue('Private fictional independent review.');
    await expect(notice(page)).toContainText('Current Alpha');
    await page.getByRole('combobox', { name: 'Decision', exact: true }).selectOption('rejected');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm decision', exact: true })).toBeVisible();
    await expect(notice(page)).toContainText('Current Alpha');
    state.commitFailure = 503;
    await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
    await expect(drawer(page)).toContainText('The result is uncertain');
    await expect(page.getByRole('button', { name: 'Change review', exact: true })).toBeDisabled();
    await expect(notice(page)).toContainText('Current Alpha');
    state.commitFailure = null;
    await page.getByRole('button', { name: 'Retry original request', exact: true }).click();
    await expect(page.locator('#drawer-title')).toHaveText('Grade corrections');
    await expect(notice(page)).toHaveCount(0);
    const commits = state.calls.filter(call => call.path.endsWith('/commit/'));
    expect(commits).toHaveLength(2);
    expect(commits[0].data).toEqual({ review_token: 'fictional-original-proof' });
    expect(commits[1].data).toEqual(commits[0].data);
    expect(commits.every(call => !!call.csrf)).toBe(true);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
});

for (const stage of ['source', 'review', 'commit']) for (const status of [401, 403, 404]) {
    test(`${status} during ${stage} removes the grade request, decision and named privacy context`, async ({ page }) => {
        const state = await fixture(page);
        if (stage === 'source') state.sourceFailure = status;
        await open(page, 1, !(stage === 'source' && status === 401));
        if (stage !== 'source') {
            await expect(notice(page)).toContainText('Current Alpha');
            if (stage === 'review') {
                state.reviewFailure = status;
                await page.getByRole('textbox', { name: 'Reason for decision', exact: true }).fill('Private fictional decision');
                await page.getByRole('button', { name: 'Review decision', exact: true }).click();
            } else {
                await review(page); state.commitFailure = status;
                await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
            }
        }
        if (status === 401) {
            await expect(page).toHaveURL(/\/login\//);
            await expect(page.locator('#record-drawer')).toHaveCount(0);
            await expect(page.locator('body')).not.toContainText('Private fictional');
        } else await cleared(page);
        if (stage === 'source') expect(state.calls.some(call => call.path.endsWith('/directory-privacy/'))).toBe(false);
        expect(state.errors).toEqual([]);
    });
}

for (const sourceOverride of [{ id: id(99) }, { student_id: studentId(2) }, { student_id: '<script>not-a-student</script>' }]) {
    test(`invalid correction context ${JSON.stringify(sourceOverride)} selects no student privacy or controls`, async ({ page }) => {
        const state = await fixture(page); state.sourceOverride = sourceOverride; await open(page);
        await cleared(page);
        expect(state.calls.some(call => call.path.endsWith('/directory-privacy/'))).toBe(false);
        expect(state.errors).toEqual([]);
    });
}
for (const reviewOverride of [{ request_id: requestId(2) }, { student_id: studentId(2) },
    { outcome: 'rejected' }, { reason: 'A different private reason' }, { grade: { code: 'B' } }]) {
    test(`mismatched decision context ${JSON.stringify(reviewOverride)} invalidates the earlier identity`, async ({ page }) => {
        const state = await fixture(page); await open(page); state.reviewOverride = reviewOverride;
        await page.getByRole('textbox', { name: 'Reason for decision', exact: true }).fill('Private fictional decision');
        await page.getByRole('button', { name: 'Review decision', exact: true }).click();
        await cleared(page);
        expect(state.calls.some(call => call.path.endsWith('/commit/'))).toBe(false);
        expect(state.errors).toEqual([]);
    });
}

for (const stage of ['source', 'review', 'commit', 'privacy']) for (const failure of [null, 403]) {
    test(`a delayed ${stage} ${failure || 'success'} cannot restore a closed request or another student's notice`, async ({ page }) => {
        const state = await fixture(page);
        let release; const gate = new Promise(resolve => { release = resolve; });
        if (stage === 'source') state.sourceGate = gate;
        if (stage === 'privacy') state.privacyGate = gate;
        await open(page);
        let pending = `/sis/grade-changes/${requestId(1)}/`;
        if (stage === 'commit') {
            await review(page); state.commitGate = gate;
            pending += 'commit/';
            await page.getByRole('button', { name: 'Confirm decision', exact: true }).click();
        } else if (stage === 'review') {
            await expect(notice(page)).toContainText('Current Alpha');
            state.reviewGate = gate;
            pending += 'review/';
            await page.getByRole('textbox', { name: 'Reason for decision', exact: true }).fill('Private fictional decision');
            await page.getByRole('button', { name: 'Review decision', exact: true }).click();
        } else if (stage === 'privacy') pending = `/sis/students/${studentId(1)}/directory-privacy/`;
        await expect.poll(() => state.calls.some(call => call.path === pending)).toBe(true);
        await page.getByRole('button', { name: 'Close record', exact: true }).click();
        if (stage === 'commit') {
            await expect(page.locator('#record-drawer')).toBeVisible();
            // Independent task replacement must still discard delayed results.
            await drawer(page).evaluate(element => element.replaceChildren());
            await page.getByRole('button', { name: 'Close record', exact: true }).click();
            await expect(page.locator('#record-drawer')).not.toBeVisible();
        }
        await expect(drawer(page)).toBeEmpty();
        await page.getByRole('button', { name: 'Review requested grade corrections', exact: true }).click();
        await open(page, 2); await expect(notice(page)).toContainText('Current Beta');
        const finished = page.waitForEvent('requestfinished', { predicate: request => new URL(request.url()).pathname === pending });
        if (stage === 'source') state.sourceFailure = failure;
        if (stage === 'review') state.reviewFailure = failure;
        if (stage === 'commit') state.commitFailure = failure;
        if (stage === 'privacy') state.privacyFailure = failure;
        release(); await finished;
        await expect(notice(page)).toContainText('Current Beta');
        await expect(drawer(page)).not.toContainText('Private fictional request 1');
        await expect(page.getByRole('button', { name: 'Confirm decision', exact: true })).toHaveCount(0);
        expect(state.errors).toEqual([]);
    });
}

test('closing invalidates a pending review before its connected drawer finishes the closing animation', async ({ page }) => {
    const state = await fixture(page); await open(page);
    let release; state.reviewGate = new Promise(resolve => { release = resolve; });
    await page.getByRole('textbox', { name: 'Reason for decision', exact: true }).fill('Private fictional decision');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect.poll(() => state.calls.some(call => call.path.endsWith('/review/'))).toBe(true);
    await page.locator('#record-drawer').evaluate(element => element.dispatchEvent(new Event('hide.bs.offcanvas')));
    expect(await drawer(page).evaluate(element => element.isConnected)).toBe(true);
    const finished = page.waitForEvent('requestfinished', { predicate: request => request.url().endsWith('/review/') });
    release(); await finished;
    await expect(page.getByRole('button', { name: 'Review decision', exact: true })).toBeEnabled();
    await expect(page.getByRole('button', { name: 'Confirm decision', exact: true })).toHaveCount(0);
    await expect(notice(page)).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('editing a decision while its review is pending keeps the new draft and requires a new review', async ({ page }) => {
    const state = await fixture(page); await open(page);
    let release; state.reviewGate = new Promise(resolve => { release = resolve; });
    await page.getByRole('textbox', { name: 'Reason for decision', exact: true }).fill('Private fictional original decision');
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect.poll(() => state.calls.some(call => call.path.endsWith('/review/'))).toBe(true);
    await page.getByRole('textbox', { name: 'Reason for decision', exact: true }).fill('Private fictional newer draft');
    const finished = page.waitForEvent('requestfinished', { predicate: request => request.url().endsWith('/review/') });
    release(); await finished;
    await expect(page.getByRole('textbox', { name: 'Reason for decision', exact: true })).toHaveValue('Private fictional newer draft');
    await expect(page.getByRole('button', { name: 'Confirm decision', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Review decision', exact: true })).toBeEnabled();
    state.reviewGate = null;
    await page.getByRole('button', { name: 'Review decision', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Confirm decision', exact: true })).toBeVisible();
    await expect(drawer(page)).toContainText('Private fictional newer draft');
    expect(state.errors).toEqual([]);
});

test('an unavailable privacy read grants no disclosure permission and does not invent an academic hold', async ({ page }) => {
    const state = await fixture(page); state.privacyFailure = 503; await open(page);
    await expect(notice(page)).toContainText('Privacy status is unavailable');
    await expect(notice(page)).toContainText('does not grant disclosure permission');
    await review(page);
    await expect(notice(page)).toContainText('Privacy status is unavailable');
    expect(state.calls.some(call => call.path.endsWith('/commit/'))).toBe(false);
    expect(state.errors).toEqual([]);
});
