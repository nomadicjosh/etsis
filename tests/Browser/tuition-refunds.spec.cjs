const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const drawer = page => page.locator('#drawer-body');
async function fixture(page) {
    const state = { calls: [], errors: [], stale: false, denied: false, review: null, status: 'pending' };
    const policy = { id: id(3), version: 1, definition: { name: 'Fictional refund policy',
        periods: [{ through_day: 30, basis_points: 5000 }], sources: ['term_tuition', 'section_fee'] } };
    const proposal = () => ({ id: id(1), bill_id: id(2), version: 5, status: state.status,
        student_label: 'Fictional Student', section_label: 'Fictional course <script>', term_label: 'Fictional August',
        effective_on: '2026-08-20', anchor_on: '2026-08-01', policy_name: policy.definition.name, currency: 'USD',
        basis_points: 5000, decision_minor: state.status === 'approved' ? 12500 : null,
        lines: [{ source_id: id(4), invoice_id: id(5), name: 'Fictional tuition', eligible_minor: 30000, minor: 15000 }] });
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        state.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/tuition/refunds/') {
            if (state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access changed.' } });
            result.items = [proposal()];
        } else if (path === `/sis/tuition/refunds/${id(1)}/`) result = proposal();
        else if (path === `/sis/tuition/invoices/${id(5)}/`) result = { reference: 'INV-FICTIONAL',
            recipient: { name: 'Fictional Student' }, term_label: 'Fictional August', currency: 'USD',
            issued_at: '2026-08-10T12:00:00Z', due_on: '2026-08-31', total_minor: 30000,
            lines: [{ name: 'Fictional tuition', minor: 30000 }] };
        else if (path === '/sis/tuition/refunds/policies/') result.items = [policy];
        else if (path.endsWith('/review/') && path.includes('/tuition/refunds/')) {
            state.review = data;
            if (state.hold) await state.hold;
            result = { definition: path.endsWith('/policy/review/') ? { name: data.name, periods: data.periods,
                sources: ['term_tuition', 'section_fee', 'credit_fee', 'term_fee'].filter(k => data[k]) } : data,
                reason: data.reason, review_token: 'fictional-proof' };
        } else if (path === '/sis/tuition/refunds/confirm/') {
            if (state.stale) { state.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional source changed.' } }); }
            if (state.review.action) state.status = state.review.action === 'approve' ? 'approved' : 'declined';
            else if (state.review.periods) {
                policy.definition = { name: state.review.name, periods: state.review.periods,
                    sources: ['term_tuition', 'section_fee', 'credit_fee', 'term_fee'].filter(k => state.review[k]) };
                policy.version++;
            }
            result = { id: id(1), kind: state.review.action ? 'credit' : 'policies' };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click();
    return state;
}
test('finance reviews a reduced pending credit and must review again after stale confirmation', async ({ page }) => {
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Tuition refund credits', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'View refund credit', exact: true }).click();
    await expect(drawer(page)).toContainText('Fictional course <script>');
    await expect(drawer(page).locator('script')).toHaveCount(0);
    await drawer(page).getByRole('button', { name: 'Review credit approval', exact: true }).click();
    await page.getByLabel('Amount to credit').fill('125.00');
    await page.getByLabel('Reason for this refund decision').fill('Fictional approved adjustment.');
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click();
    expect(state.review.lines[0].minor).toBe(12500);
    state.stale = true;
    await drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true }).click();
    await expect(page.getByLabel('Amount to credit')).toHaveValue('125.00');
    await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toHaveCount(0);
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true }).click();
    await expect(drawer(page)).toContainText('Credit approved');
    for (const call of state.calls.filter(c => c.path.endsWith('/review/') || c.path.endsWith('/confirm/')))
        expect(call.csrf).toBe('fictional-test-token');
    expect(state.errors).toEqual([]);
});

test('flat term fee selection survives a conflict and is retained only after a fresh confirmed policy review', async ({ page }) => {
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Refund policies', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Edit refund policy', exact: true }).click();
    const fee = page.getByRole('checkbox', { name: 'Invoiced flat term fees (prorated by original credits)', exact: true });
    await expect(fee).not.toBeChecked();
    await fee.check();
    await page.getByLabel('Reason for this refund decision').fill('Fictional reviewed term fee scope.');
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click();
    expect(state.review.term_fee).toBe(true);
    expect(state.review.version).toBe(1);
    state.stale = true;
    await drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true }).click();
    await expect(fee).toBeChecked();
    await expect(page.getByLabel('Reason for this refund decision')).toHaveValue('Fictional reviewed term fee scope.');
    await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toHaveCount(0);
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Edit refund policy', exact: true }).click();
    await expect(fee).toBeChecked();
    expect(state.errors).toEqual([]);
});
test('policy periods use precise percentages and reflow accessibly at 320px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Refund policies', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Create refund policy', exact: true }).click();
    const flatFee = page.getByRole('checkbox', { name: 'Invoiced flat term fees (prorated by original credits)', exact: true });
    await expect(flatFee).not.toBeChecked();
    await flatFee.focus();
    await page.keyboard.press('Space');
    await expect(flatFee).toBeChecked();
    await page.getByRole('textbox', { name: 'Policy name', exact: true }).fill('Fictional policy');
    await page.getByLabel('Through day from term start (inclusive)').fill('14');
    await page.getByLabel('Credit percentage').fill('75.25');
    await page.getByLabel('Reason for this refund decision').fill('Fictional dated periods.');
    await drawer(page).getByRole('button', { name: 'Add period', exact: true }).click();
    await page.getByLabel('Through day from term start (inclusive)').last().fill('21');
    await page.getByLabel('Credit percentage').last().fill('50');
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toBeVisible();
    expect(state.review.periods).toEqual([{ through_day: 14, basis_points: 7525 }, { through_day: 21, basis_points: 5000 }]);
    expect(state.review.term_fee).toBe(true);
    await expect(drawer(page)).toContainText('Invoiced flat term fees (prorated by original credits)');
    await flatFee.uncheck();
    await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toHaveCount(0);
    await page.getByRole('textbox', { name: 'Policy name', exact: true }).fill('Fictional revised policy');
    await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toHaveCount(0);
    expect(await page.locator('#record-drawer').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBeTruthy();
    const results = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(results.violations).toEqual([]);
    if (process.env.ETSIS_REFUND_SCREENSHOT) await page.locator('#record-drawer').screenshot({ path: process.env.ETSIS_REFUND_SCREENSHOT });
    expect(state.errors).toEqual([]);
});
test('late policy reviews cannot approve an edited draft and denied queues clear private cards', async ({ page }) => {
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Refund policies', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Edit refund policy', exact: true }).click();
    await expect(page.getByRole('checkbox', { name: 'Invoiced flat term fees (prorated by original credits)', exact: true })).not.toBeChecked();
    await page.getByLabel('Reason for this refund decision').fill('Fictional held review.');
    let release; state.hold = new Promise(resolve => { release = resolve; });
    const started = page.waitForRequest(r => r.url().endsWith('/policy/review/'));
    await drawer(page).getByRole('button', { name: 'Review refund decision', exact: true }).click(); await started;
    await page.getByRole('textbox', { name: 'Policy name', exact: true }).fill('Fictional changed draft');
    release(); await expect(drawer(page).getByRole('button', { name: 'Confirm refund decision', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});


test('loss of access clears the refund queue', async ({ page }) => {
    const state = await fixture(page); state.denied = true;
    await drawer(page).getByRole('button', { name: 'Tuition refund credits', exact: true }).click();
    await expect(drawer(page)).toContainText('Refund information is unavailable');
    await expect(drawer(page).getByRole('button', { name: 'View refund credit', exact: true })).toHaveCount(0);
    expect(state.errors).toEqual([]);
});

test('student owners see approved credit status without finance controls', async ({ page }) => {
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    const proposal = { id: id(1), bill_id: id(2), version: 6, status: 'approved', student_label: 'Fictional Student',
        section_label: 'Fictional course', term_label: 'Fictional August', effective_on: '2026-08-20', anchor_on: '2026-08-01',
        policy_name: 'Fictional refund policy', currency: 'USD', basis_points: 5000, decision_minor: 12500,
        lines: [{ name: 'Fictional tuition', minor: 15000 }] };
    const bill = { id: id(2), student_label: proposal.student_label, term_label: proposal.term_label, currency: 'USD',
        pending_minor: 0, lines: [], invoices: [], next_invoice_after: null };
    await page.route('**/portal/api/**', async route => {
        const path = new URL(route.request().url()).pathname; let result = { items: [], next_after: null };
        if (path === '/portal/api/me/') result = { person: { id: id(8), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], applications: [], restrictions: [],
            accounts: [], transcript_requests: [], news: [] };
        else if (path === '/portal/api/tuition/bills/') result.items = [bill];
        else if (path === `/portal/api/tuition/bills/${id(2)}/`) result = bill;
        else if (path === '/portal/api/tuition/refunds/') result.items = [proposal];
        else if (path === `/portal/api/tuition/refunds/${id(1)}/`) result = proposal;
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    await page.getByRole('button', { name: 'Withdrawal credits', exact: true }).click();
    await page.getByRole('button', { name: 'View refund credit', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('Credit approved');
    await expect(page.locator('#campus-dialog-body')).toContainText('$125.00');
    await expect(page.getByRole('button', { name: 'Review credit approval', exact: true })).toHaveCount(0);
    expect(errors).toEqual([]);
});


test('finance can inspect the original invoice and return to the refund credit', async ({ page }) => {
    const state = await fixture(page);
    await drawer(page).getByRole('button', { name: 'Tuition refund credits', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'View refund credit', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Open original invoice', exact: true }).click();
    await expect(drawer(page)).toContainText('INV-FICTIONAL');
    await drawer(page).getByRole('button', { name: 'Back to refund credit', exact: true }).click();
    await expect(drawer(page)).toContainText('Awaiting finance review');
    expect(state.errors).toEqual([]);
});
