const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const requestId = n => id(10 + n), studentId = n => id(n), documentId = n => id(30 + n);
const notice = page => page.getByRole('region', { name: 'Student directory privacy', exact: true });

async function fixture(page, limited = false) {
    const state = { calls: [], errors: [], sourceReads: 0, sourceFailure: null, sourceGate: null,
        sourceOverride: null, privacyFailure: null, privacyGate: null, reviewMismatch: false, status: 'ready' };
    const layout = { code: 'classic-letter', label: 'Classic · Letter', paper: 'letter', revision: 'a'.repeat(64) };
    const policy = { revision: 0, checks: [] };
    const metadata = n => ({ id: documentId(n), request_id: requestId(n), prepared_version: 1,
        created_at: '2026-11-20T12:00:00Z', pdf_hash: 'a'.repeat(64) });
    const snapshot = n => ({ presentation: layout, student: { name: `Historical ${n === 1 ? 'Alpha' : 'Beta'}`,
        institutional_id: `ORIGINAL-${n}` }, issuer: { name: 'Fictional institution' },
        program: { code: 'FICT', title: 'Fictional program' }, credits: [],
        totals: { attempted_milli: 0, completed_milli: 0, gpa_milli: null } });
    page.on('pageerror', error => state.errors.push(error.message));
    const handler = async route => {
        const request = route.request(), url = new URL(request.url()), path = url.pathname;
        const data = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json')) : null;
        state.calls.push({ path, data, method: request.method() });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/transcript-worklist/' || path === '/sis/ui/data/transcripts/') {
            // The worklist echoes the accepted filters, as TranscriptWorklistService::page does.
            if (path === '/sis/transcript-worklist/') Object.assign(result, { scope: url.searchParams.get('scope'),
                status: url.searchParams.get('status'), search: url.searchParams.get('search') ?? '',
                after: url.searchParams.get('after') || null });
            result.items = (path === '/sis/transcript-worklist/' && ['fulfilled', 'cancelled'].includes(state.status) ? [] : [2, 1])
                .map(n => ({ id: requestId(n), student_id: studentId(n), status: state.status,
                delivery: 'pickup', version: 1, requested_at: '2026-11-20T12:00:00Z', assignee_name: 'Unassigned' }));
        } else if (path.startsWith('/portal/api/transcripts/')) {
            const n = path.split('/')[4] === requestId(1) ? 1 : 2;
            state.sourceReads++;
            if (n === 1 && state.sourceGate) await state.sourceGate;
            if (n === 1 && state.sourceFailure) return route.fulfill({ status: state.sourceFailure,
                json: { error: 'Fictional private metadata detail' } });
            result = { id: requestId(n), student_id: studentId(n), status: state.status,
                delivery: 'pickup', recipient: '', version: 1, ...(state.sourceOverride || {}) };
        } else if (path.endsWith('/directory-privacy/')) {
            const student = path.split('/')[3], n = student === studentId(1) ? 1 : 2;
            if (n === 1 && state.privacyGate) await state.privacyGate;
            if (state.privacyFailure) return route.fulfill({ status: state.privacyFailure,
                json: { error: 'Fictional private privacy detail' } });
            result = { student_id: student, name: `Current ${n === 1 ? 'Alpha <script>' : 'Beta'}`,
                institutional_id: `CURRENT-${n}`, status: n === 1 ? 'restricted' : 'none_recorded',
                directory_sharing_restricted: false, as_of: '2026-11-20', timezone: 'UTC' };
        } else if (path === '/sis/transcript-policy/') result = policy;
        else if (path.startsWith('/sis/transcript-requests/')) {
            const n = path.split('/')[3] === requestId(1) ? 1 : 2;
            if (path.endsWith('/fulfillment/')) result = { request_id: requestId(n), status: state.status,
                version: 1, document: metadata(n) };
            else if (path.endsWith('/assignment/')) result = { request_id: requestId(n), version: 0, request_version: 1, status: state.status, can_assign: ['pending', 'ready'].includes(state.status), assignee_name: 'Unassigned', assignee_id: null, assignee_person_id: null, actor_id: id(11), actor_person_id: id(12) };
            else if (path.endsWith('/delivery-review/')) result = { operation_id: id(51),
                delivery: { ...data, request_id: requestId(n), document_id: documentId(n) },
                release_policy: policy, review_token: 'fictional-delivery-proof' };
            else if (path.endsWith('/review/')) result = { request_id: requestId(n),
                student_id: state.reviewMismatch ? studentId(2) : studentId(n), snapshot: snapshot(n),
                layout, layouts: [layout], release_policy: policy, operation_id: id(50),
                revision: 'f'.repeat(64), delivery: 'pickup', review_token: 'fictional-review-proof' };
            else if (path.endsWith('/deliver/')) { state.status = 'fulfilled'; result = { status: state.status }; }
            else if (path.includes('/documents/')) result = { ...metadata(n), snapshot: snapshot(n),
                is_latest: true, academic_check: 'verified', academic_changed: false, delivery: null };
        }
        return route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    };
    await page.route('**/sis/**', handler);
    await page.route('**/portal/api/transcripts/**', handler);
    await page.goto(limited ? '/admin/transcript-office-fixture/' : '/admin/');
    await page.locator('.workspace-nav-link[data-workspace="transcripts"]').click();
    return state;
}

async function open(page, n = 1) {
    await page.getByRole('button', { name: `Open Record ${requestId(n).slice(-6)}`, exact: true }).click();
    await expect(notice(page)).toBeVisible();
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

test('independent transcript preparation, historical document and delivery screens show the current named restriction', async ({ page }) => {
    const state = await fixture(page);
    await open(page);
    await expect(notice(page)).toContainText('Current Alpha <script>');
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    await expect(notice(page).locator('script')).toHaveCount(0);
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    await accessible(page);
    await page.getByRole('button', { name: 'Review new revision', exact: true }).click();
    await expect(notice(page)).toContainText('Current Alpha');
    await expect(page.getByRole('region', { name: 'Reviewed academic transcript', exact: true })).toContainText('Historical Alpha');
    await expect(page.getByRole('button', { name: 'Prepare transcript', exact: true })).toBeDisabled();
    await accessible(page);
    await page.getByRole('button', { name: 'Back to request', exact: true }).click();
    await page.getByRole('button', { name: 'Review transcript', exact: true }).click();
    await expect(notice(page)).toContainText('CURRENT-1');
    await expect(page.locator('.transcript-document-identity')).toContainText('ORIGINAL-1');
    await accessible(page);
    await page.getByRole('button', { name: 'Record delivery', exact: true }).click();
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    await page.getByLabel('Actual delivery time').fill('2026-11-20T12:00');
    await page.getByLabel('Delivery evidence / institutional reference').fill('Fictional separately authorized pickup');
    await accessible(page);
    await page.getByRole('button', { name: 'Review delivery', exact: true }).click();
    await expect(notice(page)).toContainText('Current Alpha');
    await expect(page.getByRole('button', { name: 'Confirm delivery', exact: true })).toBeEnabled();
    await expect(notice(page)).toContainText('does not grant disclosure permission');
    await accessible(page);
    expect(state.sourceReads).toBe(6);
    expect(state.calls.some(call => call.path.endsWith('/prepare/') || call.path.endsWith('/deliver/'))).toBe(false);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(state.errors).toEqual([]);
    await page.locator('#drawer-body').evaluate(element => { element.scrollTop = 0; });
    await page.screenshot({ path: '/tmp/etsis-transcript-privacy-phone.png' });
});

test('request-only staff receive an unavailable notice without a student-status or academic read', async ({ page }) => {
    const state = await fixture(page, true); await open(page);
    await expect(notice(page)).toContainText('Privacy status is unavailable');
    await expect(page.locator('#drawer-body')).toContainText('requires student academic read permission');
    expect(state.calls.some(call => call.path.endsWith('/directory-privacy/') || call.path.endsWith('/fulfillment/'))).toBe(false);
    await accessible(page);
    expect(state.errors).toEqual([]);
});

for (const sourceFailure of [null, 403]) {
    test(`a delayed ${sourceFailure || 'successful'} transcript identity cannot select privacy after closing or switching requests`, async ({ page }) => {
        const state = await fixture(page);
        let release; state.sourceGate = new Promise(resolve => { release = resolve; });
        await open(page);
        await expect.poll(() => state.sourceReads).toBe(1);
        expect(state.calls.some(call => call.path.endsWith('/directory-privacy/'))).toBe(false);
        await page.getByRole('button', { name: 'Close record', exact: true }).click();
        await expect(page.locator('#drawer-body')).toBeEmpty();
        await open(page, 2);
        await expect(notice(page)).toContainText('Current Beta');
        const finished = page.waitForEvent('requestfinished', { predicate: request =>
            new URL(request.url()).pathname === `/portal/api/transcripts/${requestId(1)}/` });
        state.sourceFailure = sourceFailure; release(); await finished;
        await expect(notice(page)).toContainText('Current Beta');
        await expect(notice(page)).not.toContainText('Alpha');
        expect(state.calls.some(call => call.path === `/sis/students/${studentId(1)}/directory-privacy/`)).toBe(false);
        expect(state.errors).toEqual([]);
    });
}

test('a delayed privacy status cannot overwrite the next independently opened transcript request', async ({ page }) => {
    const state = await fixture(page);
    let release; state.privacyGate = new Promise(resolve => { release = resolve; });
    await open(page);
    await expect.poll(() => state.calls.some(call => call.path.endsWith('/directory-privacy/'))).toBe(true);
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    await expect(page.locator('#drawer-body')).toBeEmpty();
    await open(page, 2); await expect(notice(page)).toContainText('Current Beta');
    const finished = page.waitForEvent('requestfinished', { predicate: request =>
        new URL(request.url()).pathname === `/sis/students/${studentId(1)}/directory-privacy/` });
    release(); await finished;
    await expect(notice(page)).toContainText('Current Beta');
    await expect(notice(page)).not.toContainText('Alpha');
    expect(state.errors).toEqual([]);
});

for (const sourceOverride of [{ id: id(99) }, { student_id: studentId(2) }, { student_id: '<script>not-a-student</script>' }]) {
    test(`invalid request context ${JSON.stringify(sourceOverride)} shows no identity or processing controls`, async ({ page }) => {
        const state = await fixture(page); state.sourceOverride = sourceOverride; await open(page);
        await expect(notice(page)).toContainText('Privacy status is unavailable');
        await expect(notice(page)).not.toContainText('Alpha');
        await expect(page.getByRole('button', { name: 'Review transcript', exact: true })).toHaveCount(0);
        expect(state.calls.some(call => call.path.endsWith('/directory-privacy/') || call.path.endsWith('/fulfillment/'))).toBe(false);
        expect(state.errors).toEqual([]);
    });
}

test('a mismatched academic review clears the formerly verified privacy header and blocks preparation', async ({ page }) => {
    const state = await fixture(page); await open(page); await expect(notice(page)).toContainText('Current Alpha');
    state.reviewMismatch = true;
    await page.getByRole('button', { name: 'Review new revision', exact: true }).click();
    await expect(notice(page)).toContainText('Privacy status is unavailable');
    await expect(notice(page)).not.toContainText('Current Alpha');
    await expect(page.getByRole('button', { name: 'Prepare transcript', exact: true })).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('Historical Alpha');
    expect(state.errors).toEqual([]);
});

test('delivery cannot transfer its prior student context to changed request metadata', async ({ page }) => {
    const state = await fixture(page); await open(page);
    await page.getByRole('button', { name: 'Review transcript', exact: true }).click();
    await expect(notice(page)).toContainText('Current Alpha');
    state.sourceOverride = { student_id: studentId(2) };
    await page.getByRole('button', { name: 'Record delivery', exact: true }).click();
    await expect(notice(page)).toContainText('Privacy status is unavailable');
    await expect(page.getByRole('button', { name: 'Review delivery', exact: true })).toHaveCount(0);
    expect(state.calls.some(call => call.path === `/sis/students/${studentId(2)}/directory-privacy/`)).toBe(false);
    expect(state.errors).toEqual([]);
});

test('an unavailable privacy read does not become transcript release authorization or invent a hold', async ({ page }) => {
    const state = await fixture(page); state.privacyFailure = 503; await open(page);
    await expect(notice(page)).toContainText('Privacy status is unavailable');
    await expect(page.getByRole('button', { name: 'Review transcript', exact: true })).toBeVisible();
    await expect(notice(page)).toContainText('does not grant disclosure permission');
    expect(state.calls.some(call => call.path.endsWith('/prepare/') || call.path.endsWith('/deliver/'))).toBe(false);
    expect(state.errors).toEqual([]);
});

test('closing a drawer invalidates its context before the closing animation removes the content', async ({ page }) => {
    const state = await fixture(page);
    let release; state.sourceGate = new Promise(resolve => { release = resolve; });
    await open(page);
    await expect.poll(() => state.sourceReads).toBe(1);
    const finished = page.waitForEvent('requestfinished', { predicate: request =>
        new URL(request.url()).pathname === `/portal/api/transcripts/${requestId(1)}/` });
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    release(); await finished;
    await expect(page.locator('#drawer-body')).toBeEmpty();
    expect(state.calls.some(call => call.path.endsWith('/directory-privacy/') || call.path.endsWith('/fulfillment/'))).toBe(false);
    expect(state.errors).toEqual([]);
});

for (const sourceFailure of [401, 403, 404, 503]) test(`transcript context failure ${sourceFailure} clears identity without exposing upstream details`, async ({ page }) => {
    const state = await fixture(page); await open(page);
    await expect(notice(page)).toContainText('Current Alpha');
    state.sourceFailure = sourceFailure;
    await page.getByRole('button', { name: 'Review transcript', exact: true }).click();
    if (sourceFailure === 401) {
        await expect(page).toHaveURL(/\/login\/$/);
        await expect(page.locator('#drawer-body')).toHaveCount(0);
        await expect(page.getByRole('main')).not.toContainText('Alpha');
        expect(state.calls.some(call => call.path.includes('/documents/'))).toBe(false);
        expect(state.errors).toEqual([]);
        return;
    }
    await expect(notice(page)).toContainText('Privacy status is unavailable');
    await expect(page.locator('#drawer-body')).not.toContainText('Alpha');
    await expect(page.getByRole('button', { name: 'Record delivery', exact: true })).toHaveCount(0);
    expect(state.calls.some(call => call.path.includes('/documents/'))).toBe(false);
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional private metadata detail');
    expect(state.errors).toEqual([]);
});

for (const action of ['Review transcript', 'Review new revision']) {
    test(action + ' refuses replacement metadata before reading private academic records', async ({ page }) => {
        const state = await fixture(page);
        await open(page);
        await expect(notice(page)).toContainText('Current Alpha');
        state.sourceOverride = { student_id: studentId(2) };
        const before = state.calls.length;
        await page.getByRole('button', { name: action, exact: true }).click();
        await expect(notice(page)).toContainText('Privacy status is unavailable');
        await expect(page.locator('#drawer-body')).not.toContainText('Historical');
        expect(state.calls.slice(before).some(c => c.path.endsWith('/directory-privacy/')
            || c.path.includes('/documents/') || c.path.endsWith('/review/'))).toBe(false);
        expect(state.errors).toEqual([]);
    });
}

test('queue privacy reads only the chosen request and drops late replies when switching rows', async ({ page }) => {
    const state = await fixture(page);
    const directory = page.locator('#directory-results');
    const check = n => directory.getByRole('button', { name: 'Check directory privacy for transcript request ' + requestId(n).slice(-8) });
    await expect(check(1)).toBeVisible();
    expect(state.calls.some(c => c.path.endsWith('/directory-privacy/'))).toBe(false);
    let release;
    state.privacyGate = new Promise(resolve => { release = resolve; });
    await check(1).press('Enter');
    await expect.poll(() => state.calls.some(c => c.path.endsWith('/directory-privacy/'))).toBe(true);
    await check(2).press('Enter');
    await expect(notice(page)).toContainText('Current Beta');
    const finished = page.waitForEvent('requestfinished', { predicate: r =>
        new URL(r.url()).pathname === '/sis/students/' + studentId(1) + '/directory-privacy/' });
    release();
    await finished;
    await expect(notice(page)).toContainText('Current Beta');
    await expect(notice(page)).not.toContainText('Alpha');
    await directory.getByRole('button', { name: 'Close privacy notice' }).press('Enter');
    await expect(check(2)).toBeFocused();
    await expect(notice(page)).toHaveCount(0);
    expect(state.errors).toEqual([]);
});
