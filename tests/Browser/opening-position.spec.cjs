const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const drawer = page => page.locator('#drawer-body');
async function fixture(page) {
    const chart = [
        { id: id(2), code: 'REV', title: 'Fictional income', currency: 'USD' },
        { id: id(3), code: 'BANK', title: 'Fictional bank', currency: 'USD' },
        { id: id(4), code: 'OPEN', title: 'Fictional opening clearing', currency: 'USD' },
    ];
    page.setDefaultTimeout(5000);
    const state = { calls: [], errors: [], book: null, review: null, stale: false, denied: false };
    const position = { account_id: id(7), student_id: id(8), term_id: id(9), label: 'Alex Example <script>',
        term_code: '26/FA', account_position: 2, balance_minor: 12500, journal_id: id(10),
        posted_on: '2026-08-10', reference: 'FICTIONAL.REVIEW', counterpart: chart[2],
        receivable: { id: id(1), code: 'AR.USD', title: 'Student receivables' },
        charge: chart[0], payment: chart[1], refund: chart[1] };
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const request = route.request(), path = new URL(request.url()).pathname;
        const value = request.postData() ? JSON.parse(new URLSearchParams(request.postData()).get('_workspace_json') || '{}') : {};
        state.calls.push({ path, value, csrf: request.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/ledger/') result.items = chart;
        else if (path === '/sis/accounting/') result = { currency: 'USD', book: state.book, periods: [],
            next_after: null, default_date: '2026-08-10', default_timezone: 'America/Los_Angeles' };
        else if (path === '/sis/accounting/opening/') result = { currency: 'USD', book: state.book,
            account_count: 2, requires_conversion: !state.book, default_date: '2026-08-10', default_timezone: 'America/Los_Angeles' };
        else if (path === '/sis/accounting/opening/positions/') {
            if (state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access lost.' } });
            result = { currency: 'USD', after: state.wrongPosition ? id(25) : null, next_after: null,
                items: state.wrongPosition ? [] : [position] };
        } else if (path === `/sis/accounts/${id(7)}/directory-privacy/`) {
            expect(new URL(request.url()).searchParams.get('student_id')).toBe(id(8));
            result = { account_id: id(7), student_id: state.wrongStudent ? id(28) : id(8),
                person_id: id(22), name: state.wrongStudent ? 'Fictional other student' : 'Alex Example',
                institutional_id: 'FICT.007', directory_sharing_restricted: true, status: 'restricted',
                as_of: '2026-08-10', timezone: 'America/Los_Angeles' };
        } else if (path === '/sis/accounting/opening/start/review/') {
            state.review = { action: 'start', rows: [], definition: { currency: 'USD', timezone: value.timezone,
                receivable: { ...position.receivable, code: value.receivable_code, title: value.receivable_title },
                charge: chart[0], payment: chart[1], refund: chart[1],
                charge_sources: {}, payment_methods: {}, periods: [{ id: id(6), starts_on: value.starts_on, ends_on: value.ends_on }],
                conversion: { status: 'pending', counterpart: chart[2], posted_on: value.posted_on, period_id: id(6),
                    reference: value.reference, expected_accounts: 2, expected_debits: value.expected_debits,
                    expected_credits: value.expected_credits, cursor: null, accounts: 0, journals: 0,
                    debits: '0', credits: '0', digest: '0'.repeat(64) } },
                period: { book_id: id(5), label: value.period_label, starts_on: value.starts_on, ends_on: value.ends_on } };
            result = { ...state.review, review_token: 'fictional-opening-review' };
        } else if (path === '/sis/accounting/opening/page/review/') {
            const definition = structuredClone(state.book.definition);
            Object.assign(definition.conversion, { accounts: 2, journals: 1, debits: '12500', credits: '0', cursor: id(11) });
            state.review = { action: 'page', definition, rows: [position] };
            result = { ...state.review, review_token: 'fictional-opening-review' };
        } else if (path === '/sis/accounting/opening/totals/review/') {
            const definition = structuredClone(state.book.definition);
            Object.assign(definition.conversion, { expected_debits: value.expected_debits,
                expected_credits: value.expected_credits, reference: value.reference });
            state.review = { action: 'totals', definition, rows: [] };
            result = { ...state.review, review_token: 'fictional-opening-review' };
        } else if (path === '/sis/accounting/opening/activate/review/') {
            const definition = structuredClone(state.book.definition);
            definition.conversion.status = 'active';
            state.review = { action: 'activate', definition, rows: [] };
            result = { ...state.review, review_token: 'fictional-opening-review' };
        } else if (path === '/sis/accounting/opening/confirm/') {
            if (state.stale) {
                state.stale = false;
                return route.fulfill({ status: 409, json: { error: 'Fictional source changed. Review again.' } });
            }
            if (!state.originalConfirmation || state.originalConfirmation.review !== state.review) {
                state.book = { id: id(5), position: (state.book?.position || 0) + 1, definition: state.review.definition };
                state.originalConfirmation = { review: state.review, position: state.book.position };
            }
            result = { id: id(5), action: state.review.action, position: state.book.position,
                accounts: state.book.definition.conversion.accounts };
            if (state.wrongConfirmation) { state.wrongConfirmation = false; result.action = 'totals'; }
        } else if (path.endsWith('/reconcile/')) result = { items: [{ journal_id: id(10), reference: 'OPEN.FICTIONAL',
            posted_on: '2026-08-10', ar_effect_minor: 12500 }], checked: 1, total: 1, ar_net_minor: '12500',
            currency: 'USD', done: true, continuation: 'fictional-opening-scan' };
        else if (path === `/sis/accounts/${id(7)}/`) result = { id: id(7), currency: 'USD', balance_minor: 12500,
            position: 2, institutional_id: 'FICT.007', entries: [] };
        else if (request.method() !== 'GET' && !path.startsWith('/sis/ui/data/')) throw Error('Unexpected fictional mutation: ' + path);
        if (result.review_token) {
            result.reason = value.reason.trim();
            result.position = state.book?.position || 0;
            if (state.wrongReview) { state.wrongReview = false; result.action = 'page'; }
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'Accounting controls', exact: false }).click();
    await page.getByRole('button', { name: 'Opening-position conversion', exact: true }).click();
    return state;
}
async function setupForm(page) {
    await page.getByRole('button', { name: 'Review conversion setup', exact: true }).click();
    for (const [name, value] of [['Default charge counterpart', id(2)], ['Default payment counterpart', id(3)],
        ['Refund disbursement counterpart', id(3)], ['Opening balance counterpart', id(4)]])
        await page.getByRole('combobox', { name, exact: true }).selectOption(value);
    await page.getByLabel('Period label').fill('Fictional opening month');
    await page.getByLabel('Last accounting date').fill('2026-08-31');
    await page.getByLabel('Independently verified total amounts owed').fill('125.00');
    await page.getByLabel('Independently verified total credit balances').fill('0.00');
    await page.getByLabel('Reviewed source worksheet reference').fill('FICTIONAL.REVIEW');
    await page.getByLabel('I independently reviewed the complete account population', { exact: false }).check();
    await page.getByLabel('Reason for this accounting decision').fill('Fictional independent source reconciliation.');
}
async function reviewAndConfirm(page) {
    await page.getByRole('button', { name: 'Review accounting change', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm accounting change', exact: true }).click();
}
async function readyPage(page) {
    await setupForm(page); await reviewAndConfirm(page);
    await page.getByRole('button', { name: 'Review next accounts', exact: true }).click();
    await page.getByLabel('Reason for this accounting decision').fill('Fictional verified account page.');
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await drawer(page).evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBe(true);
}
test('reviewed setup, account pages, retained records and reconciliation lead to explicit activation', async ({ page }) => {
    const state = await fixture(page);
    await readyPage(page);
    await page.getByRole('button', { name: 'Review accounting change', exact: true }).click();
    const check = drawer(page).getByRole('button', { name: /^Check directory privacy for Alex Example/ });
    await expect(check).toBeVisible();
    expect(state.calls.filter(call => call.path.endsWith('/directory-privacy/'))).toHaveLength(0);
    await check.press('Enter');
    await expect(drawer(page)).toContainText('Alex Example · FICT.007');
    await drawer(page).getByRole('button', { name: 'Close privacy notice', exact: true }).press('Enter');
    await expect(check).toBeFocused();
    await page.setViewportSize({ width: 320, height: 850 });
    await accessible(page);
    await page.screenshot({ path: '/tmp/etsis-opening-phone.png' });
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.getByRole('button', { name: 'Confirm accounting change', exact: true }).click();
    await page.getByRole('button', { name: 'Recorded opening positions', exact: true }).click();
    await expect(drawer(page)).toContainText('Alex Example <script>');
    await expect(drawer(page).locator('script')).toHaveCount(0);
    state.wrongStudent = true;
    await check.click();
    await expect(drawer(page)).toContainText('Privacy status is unavailable');
    await expect(drawer(page)).not.toContainText('Fictional other student');
    await drawer(page).getByRole('button', { name: 'Close privacy notice', exact: true }).click();
    await page.getByRole('button', { name: 'Open student account', exact: true }).click();
    await expect(drawer(page)).toContainText('FICT.007');
    await expect(page.getByRole('button', { name: 'Back to opening positions', exact: true })
        .locator('.bi-arrow-left')).toHaveCount(1);
    await page.getByRole('button', { name: 'Back to opening positions', exact: true }).click();
    await page.getByRole('button', { name: 'Back to opening conversion', exact: true }).click();
    await page.getByRole('button', { name: 'Reconcile opening period', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review period closing', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review accounting activation', exact: true }).click();
    await page.getByLabel('Reason for this accounting decision').fill('Fictional verified activation.');
    await reviewAndConfirm(page);
    await expect(drawer(page)).toContainText('Completed and active');
    expect(state.book.definition.conversion.status).toBe('active');
    for (const call of state.calls.filter(call => call.path.startsWith('/sis/accounting/opening/') && call.path.endsWith('/review/')))
        expect(call.csrf).toBe('fictional-test-token');
    expect(state.errors).toEqual([]);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('recorded opening positions reject an empty page for another cursor', async ({ page }) => {
    const state = await fixture(page);
    await readyPage(page);
    await reviewAndConfirm(page);
    state.wrongPosition = true;
    await page.getByRole('button', { name: 'Recorded opening positions', exact: true }).click();
    await expect(drawer(page).getByRole('alert')).toBeFocused();
    await expect(drawer(page).getByRole('button', { name: 'Open student account', exact: true })).toHaveCount(0);
    expect(state.calls.filter(call => call.path.endsWith('/directory-privacy/'))).toHaveLength(0);
});

test('opening conversion refuses a substituted review and retries an unverified result with its original proof', async ({ page }) => {
    const state = await fixture(page);
    await setupForm(page);
    state.wrongReview = true;
    await page.getByRole('button', { name: 'Review accounting change', exact: true }).click();
    await expect(drawer(page)).toContainText('This review can no longer be confirmed');
    await expect(page.getByRole('button', { name: 'Confirm accounting change', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Reviewed source worksheet reference')).toHaveValue('FICTIONAL.REVIEW');
    state.wrongConfirmation = true;
    await reviewAndConfirm(page);
    const retry = page.getByRole('button', { name: 'Retry the same accounting confirmation', exact: true });
    await expect(retry).toBeEnabled();
    await expect(page.getByLabel('Reviewed source worksheet reference')).toBeDisabled();
    await retry.press('Enter');
    await expect(page.getByRole('button', { name: 'Review next accounts', exact: true })).toBeVisible();
    expect(state.book.position).toBe(1);
    expect(state.calls.filter(call => call.path.endsWith('/opening/confirm/')).map(call => call.value))
        .toEqual(Array(2).fill({ review_token: 'fictional-opening-review' }));
});
test('large totals remain exact and edits or stale confirmation require another review', async ({ page }) => {
    const state = await fixture(page); await setupForm(page);
    await page.getByLabel('Independently verified total amounts owed').fill('90071992547409.93');
    await page.getByRole('button', { name: 'Review accounting change', exact: true }).click();
    expect(state.calls.find(c => c.path.endsWith('/start/review/')).value.expected_debits).toBe('9007199254740993');
    await page.getByLabel('Independently verified total amounts owed').fill('125.00');
    await expect(page.getByRole('button', { name: 'Confirm accounting change', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review accounting change', exact: true }).click();
    state.stale = true;
    await page.getByRole('button', { name: 'Confirm accounting change', exact: true }).click();
    await expect(page.getByLabel('Reason for this accounting decision')).toHaveValue('Fictional independent source reconciliation.');
    await expect(page.getByRole('button', { name: 'Confirm accounting change', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});
test('white grouped setup and bounded review tables reflow with keyboard access', async ({ page }) => {
    const state = await fixture(page); await setupForm(page);
    await drawer(page).evaluate(e => { e.scrollTop = 0; });
    await page.screenshot({ path: '/tmp/etsis-opening-setup.png' });
    await page.setViewportSize({ width: 320, height: 850 });
    await accessible(page);
    await page.addStyleTag({ content: 'html{font-size:200%!important}' });
    await accessible(page);
    expect(state.errors).toEqual([]);
});
test('private review data clears immediately when current access is lost', async ({ page }) => {
    const state = await fixture(page); await readyPage(page); await reviewAndConfirm(page);
    state.denied = true;
    await page.getByRole('button', { name: 'Recorded opening positions', exact: true }).click();
    await expect(drawer(page)).toContainText('Accounting access is no longer available');
    await expect(drawer(page)).not.toContainText('Alex Example');
    expect(state.errors).toEqual([]);
});
