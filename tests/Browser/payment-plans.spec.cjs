const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const id = n => String(n).padStart(26, '0');
const drawer = page => page.locator('#drawer-body');
const template = { id: id(3), version: 1, event_id: id(4), definition: { name: 'Fictional installments', currency: 'USD',
    sources: ['term_tuition'], periods: [{ due_day: 30, basis_points: 5000 }, { due_day: 60, basis_points: 5000 }] } };
const installments = [{ due_on: '2026-08-31', minor: 15000 }, { due_on: '2026-09-30', minor: 15000 }];
const definition = () => ({ bill_id: id(2), account_id: id(6), currency: 'USD', status: 'active', template,
    remaining_minor: 30000, sources: [{ invoice_id: id(5), name: 'Fictional tuition', minor: 30000 }], installments });
async function fixture(page) {
    const state = { calls: [], errors: [], review: null, status: 'pending', active: false, stale: false, denied: false };
    const detail = () => ({ bill_id: id(2), account_id: id(6), version: state.active ? 1 : 0, currency: state.currency || 'USD', student_label: 'Fictional Student',
        term_label: 'Fictional August', today: '2026-08-10', has_retained_template: state.active, request: { request_id: id(7), version: 1,
            status: state.status, installment_count: 3, first_due_on: '2026-08-31', note: 'Fictional note <script>', decision_note: '' },
        plan: state.active ? { status: 'active', name: template.definition.name, scheduled_minor: 30000, current_minor: 30000,
            outside_plan_minor: 0, unscheduled_minor: 0, installments: installments.map(i => ({ ...i, covered_minor: 0, outstanding_minor: i.minor, status: 'upcoming' })),
            sources: definition().sources } : null });
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), url = new URL(req.url()), path = url.pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        state.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] }); let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/tuition/plans/requests/') {
            if (state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional access changed.' } });
            result.items = state.status === 'pending' ? [{ bill_id: id(2), student_label: 'Fictional Student', term_label: 'Fictional August', installment_count: 3, first_due_on: '2026-08-31' }] : [];
        } else if (path === `/sis/tuition/plans/bills/${id(2)}/`) result = detail();
        else if (path.endsWith('/quote/')) result = { version: 0, definition: definition() };
        else if (path === '/sis/tuition/plans/templates/') result.items = [template];
        else if (path === `/sis/tuition/plans/templates/${id(3)}/`) result = template;
        else if (path === `/sis/tuition/plans/assignment/${id(9)}/`) result = { label: 'Fictional tuition', record: null };
        else if (path === '/sis/tuition/schedules/') result.items = [{ id: id(9), definition: { name: 'Fictional tuition', currency: 'USD' } }];
        else if (path === `/sis/tuition/invoices/${id(5)}/`) result = { id: id(5), bill_id: id(2), reference: 'INV-FICTIONAL', recipient: { name: 'Fictional Student' }, term_label: 'Fictional August', currency: 'USD',
            issued_at: '2026-08-10T12:00:00Z', due_on: '2026-08-31', total_minor: 30000, lines: [{ name: 'Fictional tuition', minor: 30000 }] };
        else if (path.includes('/tuition/plans/') && path.endsWith('/review/')) {
            state.review = { path, data }; if (state.hold) await state.hold;
            if (state.reviewUnavailable) return route.fulfill({ status: 503, json: { error: 'Fictional current review unavailable.' } });
            result = { definition: path.endsWith('/template/review/') ? { name: data.name, currency: data.currency, periods: data.periods, sources: ['term_tuition'] }
                : { ...definition(), installments: data.installments || installments }, reason: data.reason, review_token: 'fictional-proof' };
        } else if (path.endsWith('/decline/')) { state.review = { path, data }; result = { definition: { decision_note: data.reason }, reason: data.reason, review_token: 'fictional-proof' }; }
        else if (path === '/sis/tuition/plans/confirm/') {
            if (state.confirmHold) await state.confirmHold;
            if (state.stale) { state.stale = false; return route.fulfill({ status: 409, json: { error: 'Fictional source changed.' } }); }
            if (state.confirmDenied) return route.fulfill({ status: 403, json: { error: 'Fictional lost duty.' } });
            if (state.review.path.includes('/bills/')) { state.status = state.review.path.endsWith('/decline/') ? 'declined' : 'accepted'; state.active = state.status === 'accepted'; }
            if (state.confirmUncertain) return route.fulfill({ status: 503, json: { error: 'Fictional unknown reply.' } });
            result = { id: id(6), kind: 'plans', bill_id: id(2) };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/admin/workspace/accounts/');
    await page.getByRole('button', { name: 'Tuition and invoices', exact: false }).click(); return state;
}
async function openRequest(page) {
    await drawer(page).getByRole('button', { name: 'Payment plan requests', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'View payment plan', exact: true }).click();
}
async function arrangement(page) {
    await drawer(page).getByRole('button', { name: 'Review an arrangement for this request', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Load current eligible charges', exact: true }).click();
    await expect(drawer(page).getByRole('group', { name: 'Installment', exact: true })).toHaveCount(2);
    await page.getByLabel('Reason for this payment plan decision').fill('Fictional reviewed acceptance.');
}
test('staff accepts a request with an adjusted schedule and connected original invoice return', async ({ page }) => {
    const state = await fixture(page); await openRequest(page);
    await expect(drawer(page)).toContainText('Fictional note <script>'); await expect(drawer(page).locator('script')).toHaveCount(0);
    await arrangement(page);
    await page.getByRole('spinbutton', { name: 'Installment amount', exact: true }).first().fill('100.00');
    await page.getByRole('spinbutton', { name: 'Installment amount', exact: true }).last().fill('200.00');
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    expect(state.review.data.installments.map(r => r.minor)).toEqual([10000, 20000]); expect(state.review.data.request_id).toBe(id(7));
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page)).toContainText('Accepted');
    await drawer(page).getByRole('button', { name: 'Open original invoice', exact: true }).click();
    await expect(drawer(page)).toContainText('INV-FICTIONAL');
    await drawer(page).getByRole('button', { name: 'Back to payment plan', exact: true }).click();
    await expect(drawer(page)).toContainText('Active');
    expect(state.calls.filter(c => c.path.endsWith('/confirm/')).every(c => c.csrf === 'fictional-test-token')).toBeTruthy(); expect(state.errors).toEqual([]);
});
test('template builder supports precise percentages and accessible narrow-screen reflow', async ({ page }) => {
    const state = await fixture(page); await page.setViewportSize({ width: 320, height: 850 });
    await drawer(page).getByRole('button', { name: 'Payment plan templates', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Create payment plan template', exact: true }).click();
    await page.getByRole('textbox', { name: 'Plan name', exact: true }).fill('Fictional precise plan');
    await page.getByRole('spinbutton', { name: 'Installment percentage', exact: true }).first().fill('33.33');
    await page.getByRole('spinbutton', { name: 'Installment percentage', exact: true }).last().fill('66.67');
    await page.getByLabel('Reason for this payment plan decision').fill('Fictional dated plan.');
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toBeVisible();
    expect(state.review.data.periods.map(p => p.basis_points)).toEqual([3333, 6667]);
    await page.getByRole('textbox', { name: 'Plan name', exact: true }).fill('Fictional edited plan');
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0);
    expect(await page.locator('#record-drawer').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBeTruthy();
    const axe = await new AxeBuilder({ page }).include('#record-drawer').withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze(); expect(axe.violations).toEqual([]);
    if (process.env.ETSIS_PLAN_SCREENSHOT) await page.locator('#record-drawer').screenshot({ path: process.env.ETSIS_PLAN_SCREENSHOT }); expect(state.errors).toEqual([]);
});
test('stale confirmation requires a fresh review while preserving custom installment inputs', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click(); state.stale = true;
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0);
    await expect(page.getByRole('spinbutton', { name: 'Installment amount', exact: true }).first()).toHaveValue('150');
    expect(state.errors).toEqual([]);
});
test('staff declines with a student-facing reason and permission loss clears the queue', async ({ page }) => {
    const state = await fixture(page); await openRequest(page);
    await drawer(page).getByRole('button', { name: 'Decline payment plan request', exact: true }).click();
    await page.getByLabel('Explanation for the student').fill('Fictional explanation.');
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page)).toContainText('Declined');
    await drawer(page).getByRole('button', { name: 'Back', exact: true }).click();
    await drawer(page).getByRole('button', { name: 'Back', exact: true }).click(); state.denied = true;
    await drawer(page).getByRole('button', { name: 'Payment plan requests', exact: true }).click();
    await expect(drawer(page)).toContainText('Payment plan information is unavailable'); expect(state.errors).toEqual([]);
});
test('late review responses cannot confirm a changed arrangement', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    let release; state.hold = new Promise(resolve => { release = resolve; });
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect.poll(() => state.review).not.toBeNull();
    await page.getByLabel('Reason for this payment plan decision').fill('Fictional later intent.'); release();
    await expect(drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true })).toBeEnabled();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0); expect(state.errors).toEqual([]);
});
test('students request a plan and see pending status without activation or approval controls', async ({ page }) => {
    const errors = [], calls = []; let pending = false; page.on('pageerror', e => errors.push(e.message));
    const bill = { id: id(2), student_label: 'Fictional Student', term_label: 'Fictional August', currency: 'USD', pending_minor: 0, lines: [], invoices: [], next_invoice_after: null };
    await page.route('**/portal/api/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname; let result = { items: [], next_after: null };
        if (path === '/portal/api/me/') result = { person: { id: id(8), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], applications: [], restrictions: [], accounts: [], transcript_requests: [], news: [] };
        else if (path === '/portal/api/tuition/bills/') result.items = [bill];
        else if (path === `/portal/api/tuition/bills/${id(2)}/`) result = bill;
        else if (path === `/portal/api/tuition/plans/bills/${id(2)}/`) result = { ...bill, bill_id: bill.id, plan: null, version: 0, today: '2026-08-10',
            request_operation_id: id(7), can_request: !pending, request: pending ? { version: 1, request_id: id(7), status: 'pending', installment_count: 3, first_due_on: '2026-08-31', note: '', decision_note: '' } : null };
        else if (path.endsWith('/request/')) { pending = true; calls.push({ data: req.postData(), csrf: req.headers()['x-csrf-token'] }); result = { status: 'submitted' }; }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Review term bill', exact: true }).click();
    await page.getByRole('button', { name: 'Payment plan', exact: true }).click();
    await page.getByRole('button', { name: 'Request a payment plan', exact: true }).click();
    await page.getByLabel('Preferred first payment date', { exact: true }).fill('2026-08-31');
    await page.getByRole('button', { name: 'Send payment plan request', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('Awaiting staff review');
    await expect(page.getByRole('button', { name: 'Arrange installments', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0);
    expect(calls).toHaveLength(1); expect(calls[0].csrf).toBe('fictional-test-token'); expect(errors).toEqual([]);
});

test('three-decimal currencies retain precise individual installment amounts', async ({ page }) => {
    const state = await fixture(page); state.currency = 'KWD'; await openRequest(page); await arrangement(page);
    const amounts = page.getByRole('spinbutton', { name: 'Installment amount', exact: true });
    await expect(amounts.first()).toHaveAttribute('step', '0.001');
    await amounts.first().fill('10.001'); await amounts.last().fill('19.999');
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toBeVisible();
    expect(state.review.data.installments.map(r => r.minor)).toEqual([10001, 19999]); expect(state.errors).toEqual([]);
});

test('uncertain staff acceptance freezes the draft and retries its exact original proof', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    state.confirmUncertain = true;
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('alert')).toBeFocused();
    await expect(page.getByLabel('Reason for this payment plan decision')).toBeDisabled();
    await expect(drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true })).toBeDisabled();
    state.confirmUncertain = false;
    await drawer(page).getByRole('button', { name: 'Retry original payment plan decision', exact: true }).click();
    await expect(drawer(page)).toContainText('Accepted');
    const confirmations = state.calls.filter(call => call.path.endsWith('/confirm/'));
    expect(confirmations).toHaveLength(2);
    expect(confirmations[0].data).toEqual(confirmations[1].data);
    expect(confirmations.every(call => call.csrf === 'fictional-test-token')).toBe(true);
    expect(state.errors).toEqual([]);
});

test('denied staff confirmation clears private installment inputs and focuses its status', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    state.confirmDenied = true;
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('alert')).toBeFocused();
    await expect(drawer(page).locator('input, select, textarea')).toHaveCount(0);
    await expect(drawer(page)).not.toContainText('Fictional reviewed acceptance.');
    await expect(drawer(page).getByRole('button', { name: /Retry original/ })).toHaveCount(0);
    expect(state.active).toBe(false);
    expect(state.errors).toEqual([]);
});

test('a delayed payment plan review cannot restore confirmation after closing begins', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    let release; state.hold = new Promise(resolve => { release = resolve; });
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/review/'));
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect.poll(() => state.review).not.toBeNull();
    await page.addStyleTag({ content: '#record-drawer { transition-duration: 1s !important; }' });
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    release(); await (await response).finished();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0);
    expect(state.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0);
    expect(state.errors).toEqual([]);
});

test('a delayed accepted payment plan cannot reopen the drawer after closing begins', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    let release; state.confirmHold = new Promise(resolve => { release = resolve; });
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/confirm/'));
    await drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true }).click();
    await page.addStyleTag({ content: '#record-drawer { transition-duration: 1s !important; }' });
    await page.getByRole('button', { name: 'Close record', exact: true }).click();
    release(); await (await response).finished();
    await expect(page.locator('#record-drawer')).not.toHaveClass(/show/);
    expect(state.calls.filter(call => call.path.endsWith(`/bills/${id(2)}/`))).toHaveLength(1);
    expect(state.errors).toEqual([]);
});

test('starting a fresh review removes the earlier proof even when that new review fails', async ({ page }) => {
    const state = await fixture(page); await openRequest(page); await arrangement(page);
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toBeVisible();
    let release; state.hold = new Promise(resolve => { release = resolve; }); state.reviewUnavailable = true;
    const response = page.waitForResponse(r => new URL(r.url()).pathname.endsWith('/review/'));
    await drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true }).click();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0);
    release(); await (await response).finished();
    await expect(drawer(page).getByRole('button', { name: 'Review payment plan decision', exact: true })).toBeEnabled();
    await expect(drawer(page).getByRole('button', { name: 'Confirm payment plan decision', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Reason for this payment plan decision')).toHaveValue('Fictional reviewed acceptance.');
    expect(state.calls.filter(call => call.path.endsWith('/confirm/'))).toHaveLength(0);
    expect(state.errors).toEqual([]);
});
