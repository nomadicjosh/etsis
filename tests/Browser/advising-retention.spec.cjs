const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;

const QUEUE = '01HZY3X5Q7R8S9T0V1W2X3Y4ZA';
const SECOND = '01HZY3X5Q7R8S9T0V1W2X3Y4ZB';
const OPERATION = '01HZY3X5Q7R8S9T0V1W2X3Y4ZC';
const STUDENT = '01HZY3X5Q7R8S9T0V1W2X3Y4ZD';
const HOLD = '01HZY3X5Q7R8S9T0V1W2X3Y4ZE';
const NEW_OPERATION = '01HZY3X5Q7R8S9T0V1W2X3Y4ZF';

function item(id, overrides = {}) {
    return {
        id, version: 2, student_id: STUDENT, name: 'Avery Fictional', institutional_id: 'FIC-1001',
        last_enrolled_on: '2026-12-15', latest_record_on: '2026-08-11', earliest_on: '2026-08-10',
        eligible_on: '2031-12-15', checkins: 3, appointments: 2, updates: 1, ...overrides,
    };
}
function pageData(state) {
    return {
        policy: { years: state.years, version: state.policyVersion, updated_at: null },
        can_decide: state.canDecide, can_hold: state.canHold,
        queue: state.canDecide ? state.queue : [], next: null, holds: state.holds, more_holds: false,
        max_keep_years: 10, today: '2032-01-10', new_operation: NEW_OPERATION,
    };
}

async function setup(page, options = {}) {
    const calls = [], errors = [];
    const state = {
        years: 5, policyVersion: 1, canDecide: options.canDecide ?? true, canHold: options.canHold ?? true,
        queue: options.queue ?? [item(QUEUE), item(SECOND, { name: 'Blake Example', last_enrolled_on: null })],
        holds: options.holds ?? [],
    };
    let confirmFailures = options.confirmFailures ?? 0;
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : null;
        calls.push({ path, method: req.method(), data, csrf: req.headers()['x-csrf-token'] });
        if (path === '/sis/ui/advising-retention/') {
            if (options.denied) return route.fulfill({ status: 403, json: { error: 'FICTIONAL PRIVATE DETAIL' } });
            return route.fulfill({ json: pageData(state) });
        }
        if (path === '/sis/ui/advising-retention/policy/') {
            state.years = data.years; state.policyVersion++;
            return route.fulfill({ json: pageData(state) });
        }
        if (path === '/sis/ui/advising-retention/holds/') {
            if (data.institutional_id === 'MISSING') return route.fulfill({ status: 422, json: {} });
            state.holds = [{ id: HOLD, version: 1, name: 'Avery Fictional', institutional_id: data.institutional_id, placed_at: '2032-01-10T17:00:00Z' }];
            state.queue = state.queue.filter(q => q.id !== QUEUE);
            return route.fulfill({ json: pageData(state) });
        }
        if (path === `/sis/ui/advising-retention/holds/${HOLD}/release/`) {
            state.holds = [];
            return route.fulfill({ json: pageData(state) });
        }
        const match = path.match(/^\/sis\/ui\/advising-retention\/([0-9A-Z]{26})\/(review|confirm)\/$/);
        if (match) {
            const target = state.queue.find(q => q.id === match[1]);
            if (options.stale && match[2] === 'review') return route.fulfill({ status: 409, json: {} });
            if (match[2] === 'review') {
                return route.fulfill({ json: { operation_id: OPERATION, review_token: 'fictional-token', action: data.action, keep_years: data.keep_years ?? 0, item: target } });
            }
            if (confirmFailures > 0) { confirmFailures--; return route.abort('failed'); }
            state.queue = state.queue.filter(q => q.id !== match[1]);
            return route.fulfill({ json: { operation_id: OPERATION, queue_id: match[1], action: data.action, checkins: 3, appointments: 2, updates: 1, keep_years: data.keep_years ?? 0, recorded_at: '2032-01-10T17:00:00Z' } });
        }
        await route.fulfill({ json: path === '/sis/ui/metrics/' ? { cards: [], intake: [], pipeline: [], queue: [] } : {} });
    });
    await page.goto('/admin/workspace/advisingretention/');
    await expect(page.getByRole('heading', { name: 'Advising record retention', level: 1 })).toBeVisible();
    return { calls, errors };
}
async function accessible(page) {
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(result.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    const layout = await page.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    expect(layout.scroll).toBeLessThanOrEqual(layout.width);
}
const status = page => page.locator('#advising-retention-status');
const writes = calls => calls.filter(call => call.method === 'POST');

test('the queue shows dates and counts, never content, with the period and legal holds', async ({ page }) => {
    const f = await setup(page);
    const first = page.locator(`[data-queue="${QUEUE}"]`);
    await expect(first.getByRole('heading', { name: 'Avery Fictional' })).toBeVisible();
    await expect(first).toContainText('FIC-1001');
    await expect(first).toContainText('Check-ins: 3. Appointments: 2. Notices: 1.');
    await expect(page.locator(`[data-queue="${SECOND}"]`)).toContainText('No enrollment recorded');
    await expect(page.locator('#advising-retention-content')).toContainText('Records are kept 5 years after the last enrollment.');
    await expect(page.locator('#advising-retention-holds-empty')).toBeVisible();
    await accessible(page);
    expect(writes(f.calls)).toHaveLength(0);
    expect(f.errors).toEqual([]);
});

test('deletion is reviewed with a warning, confirmed once with CSRF and announced', async ({ page }) => {
    const f = await setup(page);
    await page.getByRole('button', { name: 'Delete advising records for Avery Fictional' }).click();
    await expect(page.getByRole('heading', { name: 'Delete these advising records' })).toBeFocused();
    await expect(page.locator('#advising-retention-task')).toContainText('for good, including their recovery copies');
    await page.getByRole('button', { name: 'Review' }).click();
    await expect(page.locator('#advising-retention-reason-error')).toHaveText('Give a reason of up to 500 characters.');
    await expect(page.locator('#advising-retention-reason')).toBeFocused();
    await page.locator('#advising-retention-reason').fill('  Fictional:   past the retention period. ');
    await page.getByRole('button', { name: 'Review' }).click();
    await expect(page.getByRole('button', { name: 'Confirm deletion' })).toBeFocused();
    await accessible(page);
    await page.getByRole('button', { name: 'Confirm deletion' }).click();
    await expect(status(page)).toContainText('The advising records were deleted.');
    await expect(status(page)).toContainText(OPERATION);
    await expect(page.locator(`[data-queue="${QUEUE}"]`)).toHaveCount(0);
    const posted = writes(f.calls);
    expect(posted.map(call => call.path.split('/').at(-2))).toEqual(['review', 'confirm']);
    expect(posted.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(posted[0].data).toEqual({ version: 2, action: 'dispose', reason: 'Fictional: past the retention period.' });
    expect(posted[1].data).toEqual({ ...posted[0].data, operation_id: OPERATION, review_token: 'fictional-token' });
    expect(f.errors).toEqual([]);
});

test('keeping longer picks the years, and a lost reply offers only the identical retry', async ({ page }) => {
    const f = await setup(page, { confirmFailures: 1 });
    await page.getByRole('button', { name: 'Keep advising records longer for Blake Example' }).click();
    await page.getByRole('combobox', { name: 'More years to keep them' }).selectOption('3');
    await page.locator('#advising-retention-reason').fill('Fictional: accreditation review.');
    await page.getByRole('button', { name: 'Review' }).click();
    await page.getByRole('button', { name: 'Confirm keep longer' }).click();
    await expect(status(page)).toHaveText(/could not confirm whether your decision was saved/);
    await page.getByRole('button', { name: 'Retry original request' }).click();
    await expect(status(page)).toContainText('The advising records will be kept longer.');
    const confirms = writes(f.calls).filter(call => call.path.endsWith('/confirm/'));
    expect(confirms).toHaveLength(2);
    expect(confirms[1].data).toEqual(confirms[0].data);
    expect(confirms[0].data.keep_years).toBe(3);
});

test('legal holds are placed and released with reasons, and errors are explained', async ({ page }) => {
    const f = await setup(page);
    await page.getByRole('button', { name: 'Place legal hold' }).click();
    await expect(page.locator('#advising-retention-student-error')).toHaveText("Enter the student's institutional ID.");
    await page.getByRole('textbox', { name: 'Student institutional ID' }).fill('MISSING');
    await page.locator('#advising-retention-hold-reason').fill('Fictional subpoena.');
    await page.getByRole('button', { name: 'Place legal hold' }).click();
    await expect(page.locator('#advising-retention-student-error')).toHaveText('Check the details and try again.');
    await page.getByRole('textbox', { name: 'Student institutional ID' }).fill('FIC-1001');
    await page.getByRole('button', { name: 'Place legal hold' }).click();
    await expect(status(page)).toHaveText('The legal hold was placed.');
    await expect(page.locator(`[data-hold="${HOLD}"]`)).toContainText('FIC-1001');
    await expect(page.locator(`[data-queue="${QUEUE}"]`)).toHaveCount(0);
    await accessible(page);
    await page.getByRole('button', { name: 'Release the legal hold for Avery Fictional' }).click();
    await expect(page.getByRole('heading', { name: 'Release this legal hold' })).toBeFocused();
    await page.locator('#advising-retention-release-reason').fill('Fictional: matter closed.');
    await page.locator('#advising-retention-task').getByRole('button', { name: 'Release hold' }).click();
    await expect(status(page)).toHaveText('The legal hold was released.');
    const holds = writes(f.calls).filter(call => call.path.includes('/holds/'));
    expect(holds.map(call => call.data.operation_id)).toEqual([NEW_OPERATION, NEW_OPERATION, NEW_OPERATION]);
    expect(holds[2].data).toEqual({ version: 1, reason: 'Fictional: matter closed.', operation_id: NEW_OPERATION });
});

test('the period is validated and saved, and a hold-only reader sees no queue', async ({ page }) => {
    const f = await setup(page);
    const years = page.getByRole('spinbutton', { name: 'Years after the last enrollment' });
    await years.fill('0');
    await page.getByRole('button', { name: 'Save retention period' }).click();
    await expect(page.locator('#advising-retention-years-error')).toHaveText('Choose a whole number of years from 1 to 50.');
    await expect(years).toHaveAttribute('aria-invalid', 'true');
    await years.fill('7');
    await page.getByRole('button', { name: 'Save retention period' }).click();
    await expect(status(page)).toHaveText('The retention period was saved.');
    await expect(page.locator('#advising-retention-content')).toContainText('Records are kept 7 years');
    expect(writes(f.calls)[0].data).toEqual({ years: 7, version: 1 });

    const holdOnly = await page.context().newPage();
    await setup(holdOnly, { canDecide: false });
    await expect(holdOnly.locator('#advising-retention-list')).toHaveCount(0);
    await expect(holdOnly.getByRole('button', { name: 'Save retention period' })).toHaveCount(0);
    await expect(holdOnly.getByRole('button', { name: 'Place legal hold' })).toBeVisible();

    const denied = await page.context().newPage();
    await setup(denied, { denied: true });
    await expect(denied.locator('#advising-retention-status')).toHaveText('You do not have access to advising record retention.');
    await expect(denied.locator('body')).not.toContainText('FICTIONAL PRIVATE DETAIL');

    const stale = await page.context().newPage();
    await setup(stale, { stale: true });
    await stale.getByRole('button', { name: 'Delete advising records for Avery Fictional' }).click();
    await stale.locator('#advising-retention-reason').fill('Fictional reason');
    await stale.getByRole('button', { name: 'Review' }).click();
    await expect(stale.locator('#advising-retention-status')).toHaveText(/changed since they were reviewed/);
});

test('cancel returns focus and the flow works by keyboard at 375px', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await setup(page);
    const remove = page.getByRole('button', { name: 'Delete advising records for Avery Fictional' });
    await remove.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Delete these advising records' })).toBeFocused();
    await page.getByRole('button', { name: 'Cancel' }).focus();
    await page.keyboard.press('Enter');
    await expect(remove).toBeFocused();
    await expect(page.locator('#advising-retention-task')).toHaveCount(0);
    await page.getByRole('button', { name: 'Keep advising records longer for Avery Fictional' }).click();
    await page.locator('#advising-retention-reason').focus();
    await page.keyboard.type('Fictional keyboard reason');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('button', { name: 'Confirm keep longer' })).toBeFocused();
    await accessible(page);
    await page.keyboard.press('Enter');
    await expect(status(page)).toContainText('The advising records will be kept longer.');
    await accessible(page);
});
