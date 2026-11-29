const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { recordAction } = require('./support/workspace-actions.cjs');
const id = n => String(n).padStart(26, '0');
const token = `${id(1)}.${'a'.repeat(43)}`;
async function publicFixture(page, currency = 'USD', methods = ['card']) {
    const state = { calls: [], errors: [], phase: null, collection: 'card', methods, access: true, denied: false };
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/payer/api/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        state.calls.push({ path, data, csrf: req.headers()['x-csrf-token'] });
        if (state.denied) return route.fulfill({ status: 403, json: { error: 'Fictional expired access.' } });
        let result = { ready: true };
        if (path.endsWith('/state/')) result = { access_active: state.access, term_label: state.access ? 'Fictional past term' : null, currency,
            due_minor: state.access ? 12345 : null, available_minor: 12345, enabled: true, methods: state.methods, can_start: !state.phase && state.access,
            can_next: state.phase === 'paid' && state.access, can_resume: state.phase === 'open' && state.access, payment: state.phase ? { state: state.phase, collection: state.collection, authorized_minor: 3456, received_minor: state.phase === 'paid' ? 3456 : 0,
                can_verify: state.phase !== 'paid' } : null, receipts: state.phase === 'paid' ? [{ role: 'payer', status: 'queued' }] : [] };
        else if (path.endsWith('/checkout/')) { state.phase = 'open'; state.collection = data.collection || state.collection; result = { url: 'https://checkout.stripe.com/c/pay/fictional-payer' }; }
        else if (path.endsWith('/verify/')) { state.phase = 'paid'; result = { status: 'queued' }; }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store', 'Referrer-Policy': 'no-referrer' } });
    });
    await page.goto(`/payer/#${token}`); await expect(page.getByLabel('Payment amount', { exact: true })).toBeVisible(); return state;
}
test('a shared link is exchanged and stripped from history before a partial hosted checkout', async ({ page }) => {
    const state = await publicFixture(page); expect(new URL(page.url()).hash).toBe('');
    expect(await page.evaluate(() => localStorage.length)).toBe(0);
    await page.getByLabel('Payment amount', { exact: true }).fill('34.56');
    await page.getByLabel('Email a receipt to the payer', { exact: true }).check();
    await page.getByLabel('Payer receipt email', { exact: true }).fill('payer@example.invalid');
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    let referer;
    await page.route('https://checkout.stripe.com/**', route => { referer = route.request().headers().referer; return route.fulfill({ body: '<h1>Fictional secure provider</h1>', contentType: 'text/html' }); });
    await page.getByRole('button', { name: 'Continue to secure checkout', exact: true }).click();
    await expect(page).toHaveURL('https://checkout.stripe.com/c/pay/fictional-payer');
    const sent = state.calls.find(c => c.path.endsWith('/checkout/'));
    expect(sent.data).toMatchObject({ amount_minor: 3456, email_student: false, email_payer: true, payer_email: 'payer@example.invalid' });
    expect(sent.csrf).toBe('fictional-test-token'); expect(referer).toBeUndefined(); expect(state.errors).toEqual([]);
});
test('shared payers explicitly review one offered method and changing it clears the earlier review', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 950 });
    const state = await publicFixture(page, 'USD', ['card', 'ach']);
    const method = page.getByLabel('Payment method', { exact: true });
    await expect(method).toHaveValue('');
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Continue to secure checkout', exact: true })).toHaveCount(0);
    await expect(method).toBeFocused();
    await method.selectOption('card');
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    await expect(page.locator('#payer-content')).toContainText('Your card is authorized first.');
    await method.selectOption('ach');
    await expect(page.getByRole('button', { name: 'Continue to secure checkout', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    await expect(page.locator('#payer-content')).toContainText('Bank payments can take several business days.');
    await expect(page.getByRole('button', { name: 'Continue to secure checkout', exact: true })).toBeFocused();
    expect((await new AxeBuilder({ page }).include('#payer-main').withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('body').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBeTruthy();
    if (process.env.ETSIS_METHOD_PAYER_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_METHOD_PAYER_SCREENSHOT, fullPage: true });
    await page.route('https://checkout.stripe.com/**', route => route.fulfill({ body: '<h1>Fictional bank checkout</h1>', contentType: 'text/html' }));
    await page.getByRole('button', { name: 'Continue to secure checkout', exact: true }).click();
    await expect(page).toHaveURL('https://checkout.stripe.com/c/pay/fictional-payer');
    const sent = state.calls.find(c => c.path.endsWith('/checkout/'));
    expect(sent.data).toMatchObject({ amount_minor: 12345, collection: 'ach' });
    expect(sent.csrf).toBe('fictional-test-token');
    expect(state.errors).toEqual([]);
});
test('a payer cannot start another checkout when no offered method remains', async ({ page }) => {
    const state = await publicFixture(page);
    state.methods = [];
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(page.getByLabel('Payment method', { exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Payment amount', { exact: true })).toHaveCount(0);
    expect(state.calls.some(c => c.path.endsWith('/checkout/'))).toBe(false);
});
test('shared bank payments show delayed processing and actual return states accessibly', async ({ page }) => {
    const state = await publicFixture(page); state.collection = 'ach';
    await page.setViewportSize({ width: 320, height: 850 });
    for (const [phase, label] of [['reserved', 'Bank checkout reserved'], ['processing', 'Bank payment processing'],
        ['return_pending', 'Bank return verified'], ['returned', 'Bank payment returned']]) {
        state.phase = phase;
        await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
        await expect(page.locator('#payer-content')).toContainText(label);
        await expect(page.locator('#payer-content')).toContainText('Pending debits reserve this amount');
    }
    expect((await new AxeBuilder({ page }).include('#payer-main').withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    expect(await page.locator('body').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBeTruthy();
    expect(state.errors).toEqual([]);
});
test('owner checkout respects a pending bank debit and the remaining unreserved amount', async ({ page }) => {
    let pending = { amount_minor: 12345, collection: 'ach', state: 'processing', can_resume: false }, available = 0;
    await page.route('**/portal/api/**', async route => {
        const path = new URL(route.request().url()).pathname;
        let result = { items: [], next_after: null };
        if (path === '/portal/api/me/') result = { payment_id: id(4), person: { id: id(2), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], applications: [], restrictions: [], accounts: [{ id: id(1), term_id: id(3), balance_minor: 12345, currency: 'USD' }], transcript_requests: [], news: [] };
        else if (path.endsWith('/payments/status/')) result = { enabled: true, methods: ['card'], pending, available_minor: available };
        await route.fulfill({ json: result });
    });
    await page.goto('/portal/student/accounts/');
    await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('Bank payment processing');
    await expect(page.getByRole('button', { name: 'Continue to secure checkout', exact: true })).toHaveCount(0);
    await expect(page.getByLabel('Payment amount', { exact: true })).toHaveCount(0);
    pending = null; available = 3456;
    await page.reload();
    await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
    await expect(page.getByLabel('Payment amount', { exact: true })).toHaveValue('34.56');
});
test('editing the draft invalidates its preview and three-decimal amounts stay exact', async ({ page }) => {
    const state = await publicFixture(page, 'KWD');
    await page.getByLabel('Payment amount', { exact: true }).fill('3.456');
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Continue to secure checkout', exact: true })).toBeVisible();
    await page.getByLabel('Email a receipt to the student', { exact: true }).check();
    await expect(page.getByRole('button', { name: 'Continue to secure checkout', exact: true })).toHaveCount(0);
    expect(state.calls.some(c => c.path.endsWith('/checkout/'))).toBe(false); expect(state.errors).toEqual([]);
});
test('the payer screen reflows accessibly at 320px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 }); const state = await publicFixture(page);
    await page.getByLabel('Email a receipt to the payer', { exact: true }).check();
    await page.getByLabel('Payer receipt email', { exact: true }).fill('payer@example.invalid');
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    expect(await page.locator('body').evaluate(e => e.scrollWidth <= e.clientWidth + 1)).toBeTruthy();
    const axe = await new AxeBuilder({ page }).include('#payer-main').withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze(); expect(axe.violations).toEqual([]);
    if (process.env.ETSIS_PAYER_SCREENSHOT) await page.screenshot({ path: process.env.ETSIS_PAYER_SCREENSHOT, fullPage: true }); expect(state.errors).toEqual([]);
});
test('revoked grants can show only this browser’s earlier payment and verification outcome', async ({ page }) => {
    const state = await publicFixture(page); state.phase = 'open'; state.access = false;
    await page.getByRole('button', { name: 'Refresh payment status', exact: true }).click();
    await expect(page.locator('#payer-content')).toContainText('This link no longer permits new access');
    await expect(page.getByLabel('Payment amount', { exact: true })).toHaveCount(0);
    await expect(page.locator('#payer-content')).not.toContainText('Fictional past term');
    await page.getByRole('button', { name: 'Request payment verification', exact: true }).click();
    await expect(page.locator('#payer-content')).toContainText('Payment recorded');
    await expect(page.locator('#payer-content')).toContainText('Queued for email');
    await expect(page.getByRole('button', { name: 'Start another payment', exact: true })).toHaveCount(0); expect(state.errors).toEqual([]);
});
test('owner link management requires consent and rotation replaces the copied link', async ({ page }) => {
    const calls = [], errors = []; let active = false, version = 0;
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/portal/api/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        calls.push({ path, data }); let result = { items: [], next_after: null };
        if (path === '/portal/api/me/') result = { person: { id: id(2), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' }, contact: { preferred_name: '', phone: '', address: '', version: 0 },
            students: [], applications: [], restrictions: [], accounts: [{ id: id(1), term_id: id(3), balance_minor: 12345, currency: 'USD' }], transcript_requests: [], news: [] };
        else if (path.endsWith('/payer-link/')) result = { account_id: id(1), version, status: active ? 'active' : 'none', url: active ? `https://campus.example.invalid/payer/#${id(1)}.${String(version).repeat(43)}` : null };
        else if (path.endsWith('/payer-link/review/')) result = { action: data.action, review_token: data.action };
        else if (path.endsWith('/payer-link/confirm/')) { active = data.review_token !== 'revoke'; version++; result = { accepted: true }; }
        await route.fulfill({ json: result });
    });
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Share a payment link', exact: true }).click();
    await page.getByRole('button', { name: 'Create payer link', exact: true }).click();
    expect(calls.some(c => c.path.endsWith('/payer-link/review/'))).toBe(false);
    await page.getByLabel('I agree to share this limited term-account billing access.', { exact: true }).check();
    await page.getByRole('button', { name: 'Create payer link', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm link change', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Copy payment link', exact: true })).toBeVisible();
    const old = await page.getByRole('textbox', { name: 'Reusable payment link', exact: true }).inputValue();
    await page.getByLabel('I agree to share this limited term-account billing access.', { exact: true }).check();
    await page.getByRole('button', { name: 'Regenerate payer link', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm link change', exact: true }).click();
    await expect(page.getByRole('textbox', { name: 'Reusable payment link', exact: true })).not.toHaveValue(old);
    await page.getByRole('button', { name: 'Revoke payer link', exact: true }).click();
    await page.getByRole('button', { name: 'Confirm link change', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Copy payment link', exact: true })).toHaveCount(0); expect(errors).toEqual([]);
});

test('students choose a partial amount and receipt options before hosted checkout', async ({ page }) => {
    const calls = [], errors = []; page.on('pageerror', e => errors.push(e.message));
    await page.route('**/portal/api/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        calls.push({ path, data }); let result = { items: [], next_after: null };
        if (path === '/portal/api/me/') result = { payment_id: id(4), person: { id: id(2), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], applications: [], restrictions: [], accounts: [{ id: id(1), term_id: id(3), balance_minor: 12345, currency: 'USD' }], transcript_requests: [], news: [] };
        else if (path.endsWith('/payments/status/')) result = { enabled: true, methods: ['card', 'ach'] };
        else if (path.endsWith('/payments/checkout/')) result = { url: 'https://checkout.stripe.com/c/pay/fictional-student' };
        await route.fulfill({ json: result });
    });
    await page.route('https://checkout.stripe.com/**', route => route.fulfill({ body: '<h1>Fictional provider</h1>', contentType: 'text/html' }));
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
    await page.getByLabel('Payment method', { exact: true }).selectOption('card');
    await page.getByLabel('Payment amount', { exact: true }).fill('12.34'); await page.getByLabel('Email a receipt to the student', { exact: true }).check();
    await page.getByRole('button', { name: 'Review payment', exact: true }).click();
    await page.getByRole('button', { name: 'Continue to secure checkout', exact: true }).click();
    await expect(page).toHaveURL('https://checkout.stripe.com/c/pay/fictional-student');
    expect(calls.find(c => c.path.endsWith('/payments/checkout/')).data).toMatchObject({ account_id: id(1), amount_minor: 1234, email_student: true, email_payer: false, collection: 'card' }); expect(errors).toEqual([]);
});
test('staff reviews receipt resending and editing the reason removes the confirmation', async ({ page }) => {
    const errors = [], calls = []; page.on('pageerror', e => errors.push(e.message));
    await page.route('**/sis/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        calls.push({ path, data }); let result = { items: [], next_after: null };
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path === '/sis/ui/data/accounts/') result.items = [{ id: id(1), title: 'Fictional student', institutional_id: 'FICT.001', student_id: id(2), term_id: id(3), balance_minor: 1000, currency: 'USD' }];
        else if (path === `/sis/accounts/${id(1)}/`) result = { id: id(1), balance_minor: 1000, currency: 'USD', entries: [] };
        else if (path === `/sis/payment-activity/account/${id(1)}/`) result = { held_minor: 0, next_after: null, items: [{ id: id(4), currency: 'USD', authorized_minor: 1000, capture_minor: 1000, received_minor: 1000,
            state: 'paid', origin: 'payer', can_retry: false, receipts: [{ id: id(5), role: 'payer', status: 'uncertain', version: 2 }] }] };
        else if (path === `/sis/payment-receipts/${id(5)}/review/`) result = { role: 'payer', reason: data.reason, review_token: 'fictional-resend' };
        await route.fulfill({ json: result });
    });
    await page.goto('/admin/workspace/accounts/');
    await page.locator('.record-link').first().click();
    await recordAction(page, 'Payment activity');
    await expect(page.locator('#drawer-body')).toContainText('Delivery outcome needs review');
    await page.locator('#drawer-body').getByRole('button', { name: 'Review receipt resend', exact: true }).click();
    await page.getByLabel('Reason for resending this receipt', { exact: true }).fill('Fictional deliberate resend.');
    await page.locator('#drawer-body').getByRole('button', { name: 'Review receipt resend', exact: true }).click();
    await expect(page.locator('#drawer-body').getByRole('button', { name: 'Confirm receipt resend', exact: true })).toBeVisible();
    await page.getByLabel('Reason for resending this receipt', { exact: true }).fill('Fictional revised reason.');
    await expect(page.locator('#drawer-body').getByRole('button', { name: 'Confirm receipt resend', exact: true })).toHaveCount(0); expect(errors).toEqual([]);
});

test('reloading an open payer attempt resumes the same checkout without new payment choices', async ({ page }) => {
    const state = await publicFixture(page); state.phase = 'open';
    await page.reload();
    await expect(page.getByRole('button', { name: 'Resume original checkout', exact: true })).toBeVisible();
    await expect(page.getByLabel('Payment amount', { exact: true })).toHaveCount(0);
    await page.route('https://checkout.stripe.com/**', route => route.fulfill({ body: '<h1>Fictional original checkout</h1>', contentType: 'text/html' }));
    await page.getByRole('button', { name: 'Resume original checkout', exact: true }).click();
    await expect(page).toHaveURL('https://checkout.stripe.com/c/pay/fictional-payer');
    expect(state.calls.find(c => c.path.endsWith('/checkout/')).data).toEqual({ resume: true });
    expect(state.errors).toEqual([]);
});
test('the owner resumes an original partial checkout instead of replacing its amount', async ({ page }) => {
    const calls = [];
    await page.route('**/portal/api/**', async route => {
        const req = route.request(), path = new URL(req.url()).pathname;
        const data = req.postData() ? JSON.parse(new URLSearchParams(req.postData()).get('_workspace_json')) : {};
        calls.push({ path, data }); let result = { items: [], next_after: null };
        if (path === '/portal/api/me/') result = { payment_id: id(4), person: { id: id(2), given_name: 'Fictional', family_name: 'Student', institutional_id: 'FICT.001' },
            contact: { preferred_name: '', phone: '', address: '', version: 0 }, students: [], applications: [], restrictions: [], accounts: [{ id: id(1), term_id: id(3), balance_minor: 12345, currency: 'USD' }], transcript_requests: [], news: [] };
        else if (path.endsWith('/payments/status/')) result = { enabled: true, methods: ['card'], pending: { amount_minor: 1234 } };
        else if (path.endsWith('/payments/checkout/')) result = { url: 'https://checkout.stripe.com/c/pay/fictional-student' };
        await route.fulfill({ json: result });
    });
    await page.route('https://checkout.stripe.com/**', route => route.fulfill({ body: '<h1>Fictional original checkout</h1>', contentType: 'text/html' }));
    await page.goto('/portal/student/accounts/'); await page.getByRole('button', { name: 'Pay bill', exact: true }).click();
    await expect(page.locator('#campus-dialog-body')).toContainText('12.34');
    await expect(page.getByLabel('Payment amount', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Continue to secure checkout', exact: true }).click();
    await expect(page).toHaveURL('https://checkout.stripe.com/c/pay/fictional-student');
    expect(calls.find(c => c.path.endsWith('/payments/checkout/')).data).toEqual({ account_id: id(1), resume: true });
});
