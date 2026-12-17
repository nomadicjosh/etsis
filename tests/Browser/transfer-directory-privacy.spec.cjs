const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const notice = page => page.getByRole('region', { name: 'Student directory privacy', exact: true });

async function fixture(page) {
    const state = { calls: [], errors: [], sourceGate: null, privacyGate: null, previewGate: null,
        sourceFailure: null, previewFailure: null, commitFailure: null, historyFailure: null,
        sourceOverride: {}, reviewOverride: {}, receiptOverride: {} };
    page.on('pageerror', error => state.errors.push(error.message));
    const record = n => ({ id: id(10 + n), student_id: id(n), equivalency_id: id(21),
        given_name: n === 1 ? 'Alpha <script>' : 'Beta', family_name: 'Example', institutional_id: `STUDENT-${n}`,
        institution_name: 'Fictional College', external_code: 'EXT.101', term_code: '26/FA', term_id: id(22),
        completed_on: '2026-05-01', academic_on: null, effective_on_default: '2026-08-10',
        grade_code: 'B', course_version_id: id(23), history_recorded: true, earlier_history_unknown: false,
        credit: { id: id(30 + n), course_id: id(24), course_code: 'MATH.101', course_title: 'Fictional algebra',
            attempted_milli: 3000, completed_milli: 3000, status: 'A', version: 0 } });
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        state.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null }, failure;
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/institutions/') result.items = [{ id: id(20), code: 'EXT', name: 'Fictional College' }];
        else if (path === `/sis/ui/transfer/institutions/${id(20)}/`) result = { id: id(20), code: 'EXT', name: 'Fictional College' };
        else if (path.endsWith('/children/')) result.items = path.includes('/institutions/')
            ? [{ id: id(19), code: 'EXT.101', title: 'Fictional external course' }]
            : [{ id: id(21), course_code: 'MATH.101', course_title: 'Fictional algebra', credits_milli: 3000 }];
        else if (path === `/sis/ui/transfer/external/${id(19)}/`) result = {
            id: id(19), institution_id: id(20), institution_code: 'EXT', institution_name: 'Fictional College',
            code: 'EXT.101', title: 'Fictional external course' };
        else if (path === `/sis/ui/transfer/equivalencies/${id(21)}/`) result = { id: id(21),
            institution_id: id(20), institution_code: 'EXT', institution_name: 'Fictional College',
            external_course_id: id(19), external_code: 'EXT.101', external_title: 'Fictional external course',
            course_id: id(24), course_code: 'MATH.101', course_title: 'Fictional algebra',
            starts_on: '2020-01-01', credits_milli: 3000, awarded_grade: 'B', minimum_grade_rank: 0 };
        else if (path.endsWith('/awards/')) result.items = [1, 2].map(n => ({ ...record(n),
            credits_milli: 3000, status: 'A' }));
        else if (path.endsWith('/directory-privacy/')) {
            const student = path.split('/')[3], n = student === id(1) ? 1 : 2;
            if (n === 1 && state.privacyGate) await state.privacyGate;
            result = { student_id: student, name: n === 1 ? 'Current Alpha <script>' : 'Current Beta',
                institutional_id: `STUDENT-${n}`, status: n === 1 ? 'restricted' : 'none_recorded',
                directory_sharing_restricted: false, as_of: '2026-08-10', timezone: 'UTC' };
        } else if (path.includes('/transfer-awards/')) {
            const n = path.split('/')[3] === id(1) ? 1 : 2;
            if (path.endsWith('/preview/')) {
                if (state.previewGate) await state.previewGate;
                failure = state.previewFailure;
                result = { record: record(n), request: data, before: record(n).credit,
                    after: { ...record(n).credit, grade_code: 'A' }, operation_id: id(40),
                    revision: 'a'.repeat(64), review_token: 'fictional-proof', ...state.reviewOverride };
            } else if (path.endsWith('/confirm/') || path.includes('/changes/')) {
                failure = state.commitFailure;
                result = { operation_id: id(40), award_id: id(10 + n), credit_id: record(n).credit.id, action: 'amend', version: 1,
                    ...state.receiptOverride };
            } else if (path.endsWith('/history/')) {
                failure = state.historyFailure;
                result = { student_id: id(n), award_id: id(10 + n), after: data.after, cursor: data.cursor,
                    items: [], next_after: null, next_cursor: null, earlier_history_unknown: false };
            } else {
                if (n === 1 && state.sourceGate) await state.sourceGate;
                failure = state.sourceFailure;
                result = { ...record(n), ...state.sourceOverride };
            }
        }
        await route.fulfill({ status: failure || 200,
            json: failure ? { error: 'Fictional private upstream message' } : result,
            headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/transfer-fixture/');
    await page.locator('.workspace-nav-link[data-workspace="institutions"]').click();
    await page.getByRole('button', { name: 'Fictional College', exact: true }).click();
    await page.getByRole('button', { name: 'Open external course', exact: true }).click();
    await page.getByRole('button', { name: 'Review equivalency', exact: true }).click();
    return state;
}
async function open(page, n = 1) {
    await page.getByRole('button', { name: 'Review award', exact: true }).nth(n - 1).click();
}
async function review(page) {
    await page.getByRole('button', { name: 'Correct credits or grade', exact: true }).click();
    await page.getByLabel('Credits awarded', { exact: false }).fill('3');
    await page.getByLabel('Awarded grade code', { exact: false }).fill('A');
    await page.getByLabel('Registrar reason', { exact: false }).fill('Fictional private correction reason.');
    await page.getByRole('button', { name: 'Review proposed correction', exact: true }).click();
}
async function cleared(page) {
    await expect(notice(page)).toContainText('Privacy status is unavailable');
    await expect(page.locator('#drawer-body')).not.toContainText('Current Alpha');
    await expect(page.locator('#drawer-body')).not.toContainText('Fictional private correction reason.');
    await expect(page.getByRole('button', { name: 'Confirm academic correction', exact: true })).toHaveCount(0);
}

test('posted transfer correction, exact retry, saved receipt and history retain the actual student notice', async ({ page }) => {
    const f = await fixture(page); await open(page);
    await expect(notice(page)).toContainText('Current Alpha <script>');
    await expect(notice(page)).toContainText('FERPA directory restriction recorded');
    await expect(notice(page).locator('script')).toHaveCount(0);
    await review(page);
    await expect(notice(page)).toContainText('STUDENT-1');
    await page.setViewportSize({ width: 320, height: 900 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect((await new AxeBuilder({ page }).include('#record-drawer')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    f.commitFailure = 503;
    await page.getByRole('button', { name: 'Confirm academic correction', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Retry original confirmation', exact: true })).toBeEnabled();
    await expect(notice(page)).toContainText('STUDENT-1');
    f.commitFailure = null;
    await page.getByRole('button', { name: 'Retry original confirmation', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Saved correction');
    await expect(notice(page)).toContainText('STUDENT-1');
    const commits = f.calls.filter(call => call.path.endsWith('/confirm/'));
    expect(commits).toHaveLength(2); expect(commits[0].data).toEqual(commits[1].data);
    expect(commits.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    await page.getByRole('button', { name: 'Correction history', exact: true }).click();
    await expect(notice(page)).toContainText('STUDENT-1');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.errors).toEqual([]);
});

for (const field of ['id', 'student_id']) test(`mismatched award ${field} clears inherited private context`, async ({ page }) => {
    const f = await fixture(page); f.sourceOverride[field] = id(99);
    await open(page); await cleared(page);
    expect(f.calls.some(call => call.path.endsWith('/preview/'))).toBe(false);
});

test('a denied context during correction entry removes the named notice and controls', async ({ page }) => {
    const f = await fixture(page); await open(page);
    await expect(notice(page)).toContainText('Current Alpha'); f.sourceFailure = 403;
    await page.getByRole('button', { name: 'Correct credits or grade', exact: true }).click();
    await cleared(page);
    await expect(page.getByLabel('Registrar reason', { exact: false })).toHaveCount(0);
});

test('a review for a different student cannot be displayed under the current student notice', async ({ page }) => {
    const f = await fixture(page); await open(page);
    f.reviewOverride.record = { id: id(11), student_id: id(2) };
    await review(page); await cleared(page);
    expect(f.calls.some(call => call.path.endsWith('/confirm/'))).toBe(false);
});

test('a saved receipt for another award clears private receipt context', async ({ page }) => {
    const f = await fixture(page); await open(page); await review(page);
    f.receiptOverride.award_id = id(12);
    await page.getByRole('button', { name: 'Confirm academic correction', exact: true }).click();
    await cleared(page);
});

test('a denied history clears the named notice and private history tasks', async ({ page }) => {
    const f = await fixture(page); await open(page); await review(page);
    await page.getByRole('button', { name: 'Confirm academic correction', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Saved correction');
    f.historyFailure = 403;
    await page.getByRole('button', { name: 'Correction history', exact: true }).click();
    await cleared(page);
});

test('a delayed award context cannot reopen a drawer after closing starts', async ({ page }) => {
    let release; const gate = new Promise(resolve => { release = resolve; });
    const f = await fixture(page); f.sourceGate = gate;
    const response = page.waitForResponse(reply => new URL(reply.url()).pathname
        === `/sis/students/${id(1)}/transfer-awards/${id(11)}/`);
    await open(page);
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    release();
    await (await response).finished();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    await expect(notice(page)).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('Alpha');
    expect(f.errors).toEqual([]);
});

test('a delayed privacy reply cannot replace the next award student notice', async ({ page }) => {
    let release; const gate = new Promise(resolve => { release = resolve; });
    const f = await fixture(page); f.privacyGate = gate;
    const response = page.waitForResponse(reply => new URL(reply.url()).pathname
        === `/sis/students/${id(1)}/directory-privacy/`);
    await open(page);
    await expect(page.getByRole('button', { name: 'Back to equivalency', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Back to equivalency', exact: true }).click();
    await open(page, 2);
    await expect(notice(page)).toContainText('Current Beta');
    release();
    await (await response).finished();
    await expect(notice(page)).toContainText('No current FERPA directory restriction is recorded');
    await expect(notice(page)).not.toContainText('Alpha');
    expect(f.errors).toEqual([]);
});
