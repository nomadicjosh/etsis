const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

const QUEUE = '01HZY3X5Q7R8S9T0V1W2X3Y4ZA';
const SECOND = '01HZY3X5Q7R8S9T0V1W2X3Y4ZB';
const OPERATION = '01HZY3X5Q7R8S9T0V1W2X3Y4ZC';
const PERSON = '01HZY3X5Q7R8S9T0V1W2X3Y4ZD';

function item(id, overrides = {}) {
    return {
        id, version: 2, person_id: PERSON, name: 'Avery Fictional', institutional_id: 'FIC-1001', basis: 'applicant',
        last_enrolled_on: null, decided_on: '2026-09-01', latest_upload_on: '2026-08-10', earliest_upload_on: '2026-08-01',
        eligible_on: '2029-09-01', documents: 3, removable: 2, can_dispose: true, ...overrides,
    };
}
function pageData(state) {
    return {
        policy: { applicant_years: state.applicant, student_years: state.student, version: state.policyVersion, updated_at: null },
        queue: state.queue, next: null, max_keep_years: 10, today: '2029-10-01',
    };
}

async function setup(page, options = {}) {
    const calls = [], errors = [];
    const state = {
        applicant: 3, student: 5, policyVersion: 1,
        queue: options.queue ?? [item(QUEUE), item(SECOND, { name: 'Blake Example', basis: 'student', decided_on: null, last_enrolled_on: '2027-05-15', eligible_on: '2032-05-15' })],
    };
    let confirmFailures = options.confirmFailures ?? 0;
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        calls.push({ path, method: req.method(), data, csrf: req.headers()['x-csrf-token'] });
        if (path === '/sis/ui/document-retention/') {
            if (options.denied) return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            return route.fulfill({ json: pageData(state) });
        }
        if (path === '/sis/ui/document-retention/policy/') {
            state.applicant = data.applicant_years; state.student = data.student_years; state.policyVersion++;
            return route.fulfill({ json: pageData(state) });
        }
        const match = path.match(/^\/sis\/ui\/document-retention\/([0-9A-Z]{26})\/(review|confirm)\/$/);
        if (match) {
            const target = state.queue.find(q => q.id === match[1]);
            if (options.stale && match[2] === 'review') return route.fulfill({ status: 409, json: {} });
            if (options.separated && data.action === 'dispose') {
                state.queue = state.queue.map(q => q.id === match[1] ? { ...q, can_dispose: false } : q);
                return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            }
            if (match[2] === 'review') {
                return route.fulfill({ json: { operation_id: OPERATION, review_token: 'fictional-token', action: data.action, keep_years: data.keep_years ?? 0, item: target } });
            }
            if (confirmFailures > 0) { confirmFailures--; return route.abort('failed'); }
            state.queue = state.queue.filter(q => q.id !== match[1]);
            return route.fulfill({ json: { operation_id: OPERATION, queue_id: match[1], action: data.action, documents: 3, removed: data.action === 'dispose' ? 2 : 0, keep_years: data.keep_years ?? 0, recorded_at: '2029-10-01T17:00:00Z' } });
        }
        await route.fulfill({ json: path === '/sis/ui/metrics/' ? { cards: [], intake: [], pipeline: [], queue: [] } : {} });
    });
    await page.goto('/admin/workspace/documentretention/');
    await expect(page.getByRole('heading', { name: 'Document retention review', level: 1 })).toBeVisible();
    return { calls, errors };
}
async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    const layout = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    expect(layout.scroll).toBeLessThanOrEqual(layout.width);
}
const status = page => page.locator('#document-retention-status');
const writes = calls => calls.filter(call => call.method === 'POST');

test('the list shows what retention is measured from and counts, never file names', async ({ page }) => {
    const f = await setup(page);
    const first = page.locator(`[data-queue="${QUEUE}"]`);
    await expect(first.getByRole('heading', { name: 'Avery Fictional' })).toBeVisible();
    await expect(first).toContainText('Applicant who never enrolled');
    await expect(first).toContainText('Latest admissions decision');
    await expect(first).toContainText('Documents kept: 3. Ready to remove: 2.');
    const second = page.locator(`[data-queue="${SECOND}"]`);
    await expect(second).toContainText('Last enrollment ended');
    await expect(second).not.toContainText('Latest admissions decision');
    await expect(page.locator('#document-retention-content')).toContainText('Applicants who never enrolled: 3 years after the decision. Students: 5 years after the last enrollment.');
    await expect(page.locator('#document-retention-content')).toContainText('Document preservation');
    await accessible(page);
    expect(writes(f.calls)).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('removal is reviewed with a warning, confirmed once with CSRF and announced', async ({ page }) => {
    const f = await setup(page);
    await page.getByRole('button', { name: 'Remove documents for Avery Fictional' }).click();
    await expect(page.getByRole('heading', { name: 'Remove these documents' })).toBeFocused();
    await expect(page.locator('#document-retention-task')).toContainText('Protected files stay.');
    await page.getByRole('button', { name: 'Review' }).click();
    await expect(page.locator('#document-retention-reason-error')).toHaveText('Give a reason of up to 500 characters.');
    await expect(page.locator('#document-retention-reason')).toBeFocused();
    await page.locator('#document-retention-reason').fill('  Fictional:   past the retention period. ');
    await page.getByRole('button', { name: 'Review' }).click();
    await expect(page.getByRole('button', { name: 'Confirm removal' })).toBeFocused();
    await accessible(page);
    await page.getByRole('button', { name: 'Confirm removal' }).click();
    await expect(status(page)).toContainText('Removal was approved.');
    await expect(status(page)).toContainText(OPERATION);
    await expect(page.locator(`[data-queue="${QUEUE}"]`)).toHaveCount(0);
    const posted = writes(f.calls);
    expect(posted.map(call => call.path.split('/').at(-2))).toEqual(['review', 'confirm']);
    expect(posted.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(posted[0].data).toEqual({ version: 2, action: 'dispose', reason: 'Fictional: past the retention period.' });
    expect(posted[1].data).toEqual({ ...posted[0].data, operation_id: OPERATION, review_token: 'fictional-token' });
    expect(f.errors).toEqual([]);
});

test('an unconfirmed removal retries the identical request and keep longer sends the years', async ({ page }) => {
    const f = await setup(page, { confirmFailures: 1 });
    await page.getByRole('button', { name: 'Remove documents for Avery Fictional' }).click();
    await page.locator('#document-retention-reason').fill('Fictional removal.');
    await page.getByRole('button', { name: 'Review' }).click();
    await page.getByRole('button', { name: 'Confirm removal' }).click();
    await expect(status(page)).toHaveText('We could not confirm whether your decision was saved. Retry the original request.');
    await page.getByRole('button', { name: 'Retry original request' }).click();
    await expect(status(page)).toContainText('Removal was approved.');
    const confirms = writes(f.calls).filter(call => call.path.endsWith('/confirm/'));
    expect(confirms).toHaveLength(2);
    expect(confirms[0].data).toEqual(confirms[1].data);

    await page.getByRole('button', { name: 'Keep documents longer for Blake Example' }).click();
    await page.getByLabel('More years to keep them').selectOption('3');
    await page.locator('#document-retention-reason').fill('Fictional accreditation visit.');
    await page.getByRole('button', { name: 'Review' }).click();
    await page.getByRole('button', { name: 'Confirm keep longer' }).click();
    await expect(status(page)).toContainText('The documents will be kept longer.');
    expect(writes(f.calls).at(-1).data).toMatchObject({ action: 'keep', keep_years: 3 });
    expect(f.errors).toEqual([]);
});

test('periods are validated and saved, a stale review refreshes, denial hides details, and it reflows at 320px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const f = await setup(page, { stale: true });
    await page.getByLabel('Years after the decision, for applicants who never enrolled').fill('0');
    await page.getByRole('button', { name: 'Save retention periods' }).click();
    await expect(page.locator('#document-retention-applicant-years-error')).toHaveText('Choose a whole number of years from 1 to 50.');
    await page.getByLabel('Years after the decision, for applicants who never enrolled').fill('4');
    await page.getByLabel('Years after the last enrollment, for students').fill('6');
    await page.getByRole('button', { name: 'Save retention periods' }).click();
    await expect(status(page)).toHaveText('The retention periods were saved.');
    expect(writes(f.calls)[0].data).toEqual({ applicant_years: 4, student_years: 6, version: 1 });
    await accessible(page);
    await page.getByRole('button', { name: 'Remove documents for Avery Fictional' }).click();
    await page.locator('#document-retention-reason').fill('Fictional removal.');
    await page.getByRole('button', { name: 'Review' }).click();
    await expect(status(page)).toHaveText('These documents changed since they were reviewed. The list was refreshed.');
    expect(f.errors).toEqual([]);

    const denied = await page.context().newPage();
    const g = { errors: [] };
    denied.on('pageerror', e => g.errors.push(e.message));
    await denied.route('**/sis/**', route => route.request().url().includes('/sis/ui/document-retention/')
        ? route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } })
        : route.fulfill({ json: {} }));
    await denied.goto('/admin/workspace/documentretention/');
    await expect(denied.locator('#document-retention-status')).toHaveText('You do not have access to document retention review.');
    await expect(denied.locator('#document-retention')).not.toContainText('FICTIONAL PRIVATE DETAIL');
    expect(g.errors).toEqual([]);
});

test('whoever released a hold sees only Keep longer with the reason, and a late refusal refreshes the list', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const f = await setup(page, { queue: [item(QUEUE, { can_dispose: false }), item(SECOND, { name: 'Blake Example' })], separated: true });
    const first = page.locator(`[data-queue="${QUEUE}"]`);
    await expect(first.getByRole('button', { name: 'Remove documents for Avery Fictional' })).toHaveCount(0);
    await expect(first).toContainText('You released a document hold for this person, so another person must approve removing the documents.');
    const keep = first.getByRole('button', { name: 'Keep documents longer for Avery Fictional' });
    await expect(keep).toHaveAttribute('aria-describedby', `document-retention-${QUEUE}-separated`);
    await accessible(page);
    // A hold released after the list loaded: the server refuses and the refreshed list explains why.
    await page.getByRole('button', { name: 'Remove documents for Blake Example' }).click();
    await page.locator('#document-retention-reason').fill('Fictional removal.');
    await page.getByRole('button', { name: 'Review' }).click();
    await expect(status(page)).toContainText('another person must approve removing the documents');
    await expect(page.getByRole('button', { name: 'Remove documents for Blake Example' })).toHaveCount(0);
    await expect(page.locator('#document-retention')).not.toContainText('FICTIONAL PRIVATE DETAIL');
    expect(writes(f.calls).map(call => call.data.action)).toEqual(['dispose']);
    expect(f.errors).toEqual([]);
});
