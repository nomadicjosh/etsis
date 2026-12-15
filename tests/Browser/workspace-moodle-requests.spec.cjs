const { recordAction } = require('./support/workspace-actions.cjs');
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const person = '00000000000000000000000001';
const student = '00000000000000000000000005';
async function fixture(page, options = {}) {
    const calls = [], errors = [];
    let saved = options.saved || null;
    let link = options.link || null;
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/sis/**', async route => {
        const path = new URL(route.request().url()).pathname;
        const raw = route.request().postData();
        const data = raw ? JSON.parse(new URLSearchParams(raw).get('_workspace_json')) : null;
        calls.push({ path, data, method: route.request().method(), csrf: route.request().headers()['x-csrf-token'] });
        let result = {};
        if (path === '/sis/ui/metrics/') result = { cards: [], intake: [], pipeline: [], queue: [] };
        else if (path.startsWith('/sis/ui/data/people/')) result = { items: [{ id: person, given_name: 'Alex', family_name: 'Example', institutional_id: 'S-FICTIONAL' }], next_after: null };
        else if (path === `/sis/ui/people/${person}/`) result = { person: { id: { value: person }, givenName: 'Alex', familyName: 'Example', institutionalId: { value: 'S-FICTIONAL' }, ownerUserId: null },
            students: options.student ? [{ id: student, person_id: person, program_code: 'FICT', status: 'active' }] : [],
            applications: [], employees: [], accounts: [] };
        else if (path === `/sis/students/${student}/directory-privacy/`) result = {
            student_id: student, person_id: person, name: 'Alex Example', institutional_id: 'S-FICTIONAL',
            status: 'restricted', directory_sharing_restricted: false, as_of: '2026-11-12', timezone: 'UTC',
        };
        else if (path.endsWith('/moodle/account-request/')) result = { enabled: !options.disabled, installation_approved: true,
            processing_available: Boolean(options.processing), receipt_inspection_available: !options.connectionDisabled,
            request: saved, link, defaults: { username: 'alex_example', email: 'fictional@example.invalid' },
            person: { id: person, name: 'Alex Example', institutional_id: 'S-FICTIONAL' } };
        else if (path.endsWith('/account-request/resolution/review/')) result = {
            review_token: 'fictional-private-resolution-review', person_name: 'Alex Example', moodle_user_id: '123', reason: data.reason,
        };
        else if (path.endsWith('/account-request/resolution/confirm/')) {
            saved = { ...saved, state: 'completed', issue_code: 'email_resolved', issue: 'Staff recorded that access was resolved. No email was resent.' };
            if (options.resolutionInterrupted) { await route.fulfill({ status: 503, json: { error: 'Fictional interrupted resolution.' } }); return; }
            result = { state: 'completed' };
        }
        else if (path.endsWith('/account-request/receipt/')) {
            if (options.receiptFailed) { await route.fulfill({ status: 503, json: { error: 'Fictional receipt check failed.' } }); return; }
            const status = options.receiptStatus || 'recorded';
            result = { status, moodle_user_id: status === 'recorded' ? '123' : null,
                sign_in_status: status === 'recorded' ? 'email_review_required' : null, profile_changed: true,
                message: status === 'recorded' ? 'Moodle retained an account for the original request. This check does not link it or retry creation.' :
                    status === 'restricted' ? 'Receipt restricted. Ask a Moodle administrator to review it; do not create a replacement.' :
                        'No receipt observed. The outcome remains unknown; do not create a replacement account.' };
        }
        else if (path.endsWith('/account-request/recovery/review/')) result = {
            review_token: 'fictional-private-recovery-review', person_name: 'Alex Example', original_person_name: 'Alex Prior',
            original_username: 'alex_example', original_email: 'original@example.invalid', moodle_user_id: '123',
            profile_changed: true, sign_in_status: options.recoveryEmailReview ? 'email_review_required' : 'sso_ready', reason: data.reason,
        };
        else if (path.endsWith('/account-request/recovery/confirm/')) {
            if (options.recoveryChanged) { await route.fulfill({ status: 409, json: { error: 'Fictional stale receipt.' } }); return; }
            const state = options.recoveryEmailReview ? 'review_required' : 'completed';
            link = { id: '00000000000000000000000004', moodle_user_id: '123' };
            saved = { ...saved, state, issue_code: options.recoveryEmailReview ? 'email_delivery' : 'none',
                issue: options.recoveryEmailReview ? 'Account linked; setup email needs review.' : '' };
            if (options.recoveryInterrupted) { await route.fulfill({ status: 503, json: { error: 'Fictional interrupted recovery.' } }); return; }
            result = { state, link };
        }
        else if (path.endsWith('/account-request/review/')) result = { review_token: 'fictional-private-account-review', person_name: 'Alex Example',
            username: data.username, email: data.email, sign_in: data.sign_in, expires_at: 1794410000, processing_available: false };
        else if (path.endsWith('/account-request/confirm/')) {
            saved = { id: '00000000000000000000000002', binding_id: '00000000000000000000000003', requested_at: '2026-11-12T12:00:00Z', state: 'queued' };
            if (options.interrupted) { await route.fulfill({ status: 503, json: { error: 'Fictional interrupted response.' } }); return; }
            result = { request: saved, processing_available: false };
        }
        await route.fulfill({ json: result, headers: { 'Cache-Control': 'private, no-store' } });
    });
    await page.goto(options.denied ? '/admin/moodle-request-denied-fixture/' : options.recoveryDenied ? '/admin/moodle-recovery-denied-fixture/' : '/admin/');
    await page.locator('.workspace-nav-link[data-workspace="people"]').click();
    await page.locator('#directory-search').fill('Alex'); await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Alex Example', exact: true }).click();
    return { calls, errors };
}

const emailReview = {
    disabled: true,
    link: { moodle_user_id: '123' },
    saved: { id: '00000000000000000000000002', state: 'review_required', issue_code: 'email_delivery',
        issue: 'Account linked; setup email needs review. Use Moodle password recovery, keeping this account.' },
};

const uncertainRequest = {
    disabled: true,
    saved: { id: '00000000000000000000000002', state: 'review_required', issue_code: 'attempt_limit', issue: 'Reconcile the original operation first.' },
};

test('Moodle account status keeps current student privacy scoped to the verified person', async ({ page }) => {
    const f = await fixture(page, { student: true });
    const notice = page.getByRole('region', { name: 'Student directory privacy', exact: true });
    await expect(notice).toContainText('FERPA directory restriction recorded');
    await recordAction(page, 'Create a Moodle account');
    await expect(page.getByLabel('Account email address')).toBeVisible();
    await expect(notice).toContainText('FERPA directory restriction recorded');
    let reads = 0;
    await page.route('**/moodle/account-request/', async route => {
        if (++reads === 1) return route.fulfill({ status: 503, json: { error: 'Fictional unavailable status.' } });
        return route.fulfill({ json: { person: { id: student } } });
    });
    const refresh = page.getByRole('button', { name: 'Refresh request status', exact: true });
    await refresh.click();
    await expect(refresh).toBeFocused();
    await expect(notice).toHaveCount(0);
    await refresh.press('Enter');
    await expect(page.getByRole('alert').filter({ hasText: 'Student record unavailable' })).toBeFocused();
    await expect(page.getByLabel('Account email address')).toHaveCount(0);
    await expect(notice).not.toContainText('Alex Example');
    expect(f.calls.filter(call => call.path.endsWith('/directory-privacy/'))).toHaveLength(2);
});

async function recoveryReview(page) {
    await recordAction(page, 'Create a Moodle account');
    await page.getByRole('button', { name: 'Check original Moodle operation', exact: true }).click();
    await page.getByLabel('Reason for recovering this account link', { exact: true }).fill('Independently verified the original account identity.');
    await page.getByRole('button', { name: 'Review recovery link', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Review recovered account link', exact: true })).toBeFocused();
}

test('recover the original link with keyboard approval and accessible private review', async ({ page }) => {
    const f = await fixture(page, uncertainRequest);
    await recoveryReview(page);
    const save = page.getByRole('button', { name: 'Save recovered account link', exact: true });
    await expect(save).toBeDisabled();
    await expect(page.locator('#drawer-body')).toContainText('Alex Prior');
    await expect(page.locator('#drawer-body')).toContainText('original@example.invalid');
    await page.setViewportSize({ width: 375, height: 812 });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('checkbox').focus(); await page.keyboard.press('Space'); await page.keyboard.press('Tab');
    await expect(save).toBeFocused(); await page.keyboard.press('Enter');
    await expect(page.locator('[data-account-request-status]')).toContainText('Recovered account link saved');
    await expect(page.locator('[data-account-request-status]')).toBeFocused();
    await expect(page.getByRole('button', { name: 'Save recovered account link' })).toHaveCount(0);
    await expect(page.locator('#drawer-body')).not.toContainText('fictional-private-recovery-review');
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(f.calls.find(c => c.path.endsWith('/recovery/confirm/'))).toMatchObject({ data: { review_token: 'fictional-private-recovery-review' }, csrf: 'fictional-test-token' });
    await page.getByRole('button', { name: 'Refresh request status', exact: true }).click();
    await expect(page.locator('[data-account-request-status]')).toContainText('completed');
    await expect(page.locator('#drawer-body')).toContainText('Moodle account linked (ID 123)');
    expect(f.errors).toEqual([]);
});

test('recovered link preserves the separate setup-email task', async ({ page }) => {
    const f = await fixture(page, { ...uncertainRequest, recoveryEmailReview: true });
    await recoveryReview(page);
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Save recovered account link', exact: true }).click();
    await expect(page.locator('[data-account-request-status]')).toContainText('Setup email still needs review');
    await page.getByRole('button', { name: 'Refresh request status', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Resolve setup-email review' })).toBeVisible();
    expect(f.calls.filter(c => c.path.endsWith('/recovery/confirm/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('cancel recovery leaves the original request unchanged', async ({ page }) => {
    const f = await fixture(page, uncertainRequest);
    await recoveryReview(page);
    await page.getByRole('button', { name: 'Cancel recovery review', exact: true }).click();
    await expect(page.getByLabel('Reason for recovering this account link', { exact: true })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Check original Moodle operation', exact: true })).toBeEnabled();
    expect(f.calls.some(c => c.path.endsWith('/recovery/confirm/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('refresh recovers interrupted link confirmation without a repeated operation', async ({ page }) => {
    const f = await fixture(page, { ...uncertainRequest, recoveryInterrupted: true });
    await recoveryReview(page);
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Save recovered account link', exact: true }).click();
    await expect(page.locator('[data-account-request-status]')).toContainText('Refresh request status');
    await page.getByRole('button', { name: 'Refresh request status', exact: true }).click();
    await expect(page.locator('[data-account-request-status]')).toContainText('completed');
    expect(f.calls.filter(c => c.path.endsWith('/recovery/confirm/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('receipt-inspection authority does not expose recovery without link permission', async ({ page }) => {
    const f = await fixture(page, { ...uncertainRequest, recoveryDenied: true, student: true });
    await expect(page.getByRole('region', { name: 'Student directory privacy', exact: true })).toHaveCount(0);
    await recordAction(page, 'Create a Moodle account');
    await page.getByRole('button', { name: 'Check original Moodle operation', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Review recovery link', exact: true })).toHaveCount(0);
    expect(f.calls.some(c => c.path.endsWith('/directory-privacy/'))).toBe(false);
    expect(f.calls.some(c => c.path.includes('/recovery/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('active processing can inspect a receipt but cannot recover its link', async ({ page }) => {
    const f = await fixture(page, { ...uncertainRequest, saved: { ...uncertainRequest.saved, state: 'processing', issue_code: 'connection_uncertain' } });
    await recordAction(page, 'Create a Moodle account');
    await page.getByRole('button', { name: 'Check original Moodle operation', exact: true }).click();
    await expect(page.locator('#drawer-body')).toContainText('Processing has not stopped');
    await expect(page.getByRole('button', { name: 'Review recovery link', exact: true })).toHaveCount(0);
    expect(f.calls.some(c => c.path.includes('/recovery/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

for (const receiptStatus of ['recorded', 'not_observed', 'restricted']) {
    test(`inspect ${receiptStatus} original receipt without retrying creation or changing local status`, async ({ page }) => {
        const f = await fixture(page, { ...uncertainRequest, receiptStatus });
        await recordAction(page, 'Create a Moodle account');
        const check = page.getByRole('button', { name: 'Check original Moodle operation', exact: true });
        await expect(check).toBeEnabled();
        expect(f.calls.filter(c => c.path.endsWith('/receipt/'))).toHaveLength(0);
        await check.focus(); await page.keyboard.press('Enter');
        await expect(page.getByRole('heading', { name: 'Original operation check', exact: true })).toBeFocused();
        await expect(page.locator('#drawer-body')).toContainText(receiptStatus === 'recorded' ? 'Retained Moodle account ID: 123' : 'replacement');
        await expect(page.locator('#drawer-body')).toContainText('person or account defaults changed');
        await expect(page.locator('[data-account-request-status]')).toContainText('saved request is unchanged');
        expect(f.calls.find(c => c.path.endsWith('/receipt/'))).toMatchObject({ method: 'POST', data: {}, csrf: 'fictional-test-token' });
        expect(f.calls.some(c => c.path.endsWith('/confirm/'))).toBe(false);
        if (receiptStatus === 'recorded') {
            await page.setViewportSize({ width: 375, height: 812 });
            const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
            expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        }
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
        await page.getByRole('button', { name: 'Refresh request status', exact: true }).click();
        await expect(page.locator('[data-account-request-status]')).toContainText('review_required');
        expect(f.errors).toEqual([]);
    });
}

test('unavailable receipt read keeps the original operation and exposes no retry action', async ({ page }) => {
    const f = await fixture(page, { ...uncertainRequest, receiptFailed: true });
    await recordAction(page, 'Create a Moodle account');
    await page.getByRole('button', { name: 'Check original Moodle operation', exact: true }).click();
    await expect(page.locator('[data-account-request-status]')).toContainText('do not create a replacement');
    await expect(page.getByRole('heading', { name: 'Original operation check', exact: true })).toHaveCount(0);
    expect(f.calls.some(c => c.path.endsWith('/confirm/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('disabled connection makes no original-operation request', async ({ page }) => {
    const f = await fixture(page, { ...uncertainRequest, connectionDisabled: true });
    await recordAction(page, 'Create a Moodle account');
    await expect(page.getByRole('button', { name: 'Check original Moodle operation', exact: true })).toBeDisabled();
    expect(f.calls.some(c => c.path.endsWith('/receipt/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('resolve existing-account access with keyboard approval and accessible narrow layout while processing is disabled', async ({ page }) => {
    const f = await fixture(page, emailReview);
    await recordAction(page, 'Create a Moodle account');
    await expect(page.getByRole('heading', { name: 'Resolve setup-email review' })).toBeVisible();
    await expect(page.getByLabel('Moodle username', { exact: true })).toHaveCount(0);
    await page.getByLabel('How was account access resolved?', { exact: true }).fill('Confirmed access through institutional support.');
    await page.getByRole('button', { name: 'Review access resolution', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Review existing-account access resolution' })).toBeFocused();
    const save = page.getByRole('button', { name: 'Save access resolution', exact: true });
    await expect(save).toBeDisabled();
    await page.setViewportSize({ width: 375, height: 812 });
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByRole('checkbox').focus(); await page.keyboard.press('Space'); await page.keyboard.press('Tab');
    await expect(save).toBeFocused(); await page.keyboard.press('Enter');
    await expect(page.locator('[data-account-request-status]')).toContainText('Access resolution saved');
    await expect(page.locator('[data-account-request-status]')).toBeFocused();
    await expect(page.getByRole('button', { name: 'Save access resolution' })).toHaveCount(0);
    expect(f.calls.find(c => c.path.endsWith('/resolution/confirm/'))).toMatchObject({ data: { review_token: 'fictional-private-resolution-review' }, csrf: 'fictional-test-token' });
    expect(f.calls.filter(c => c.path.endsWith('/account-request/confirm/'))).toHaveLength(0);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    await expect(page.locator('#drawer-body')).not.toContainText('fictional-private-resolution-review');
    await page.getByRole('button', { name: 'Refresh request status', exact: true }).click();
    await expect(page.locator('[data-account-request-status]')).toContainText('completed');
    expect(f.errors).toEqual([]);
});

test('cancel access resolution saves nothing and restores focus', async ({ page }) => {
    const f = await fixture(page, emailReview);
    await recordAction(page, 'Create a Moodle account');
    await page.getByLabel('How was account access resolved?', { exact: true }).fill('Verified support outcome.');
    await page.getByRole('button', { name: 'Review access resolution', exact: true }).click();
    await page.getByRole('button', { name: 'Cancel resolution review', exact: true }).click();
    await expect(page.getByLabel('How was account access resolved?', { exact: true })).toBeFocused();
    expect(f.calls.some(c => c.path.endsWith('/resolution/confirm/'))).toBe(false);
    expect(f.errors).toEqual([]);
});

test('interrupted resolution confirmation recovers by refresh without a new operation', async ({ page }) => {
    const f = await fixture(page, { ...emailReview, resolutionInterrupted: true });
    await recordAction(page, 'Create a Moodle account');
    await page.getByLabel('How was account access resolved?', { exact: true }).fill('Verified support outcome.');
    await page.getByRole('button', { name: 'Review access resolution', exact: true }).click();
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Save access resolution', exact: true }).click();
    await expect(page.locator('[data-account-request-status]')).toContainText('Refresh request status');
    await page.getByRole('button', { name: 'Refresh request status', exact: true }).click();
    await expect(page.locator('[data-account-request-status]')).toContainText('completed');
    expect(f.calls.filter(c => c.path.endsWith('/resolution/confirm/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});

test('uncertain creation outcome has no email resolution action', async ({ page }) => {
    const f = await fixture(page, { ...emailReview, saved: { ...emailReview.saved, issue_code: 'attempt_limit', issue: 'Reconcile the original operation first.' } });
    await recordAction(page, 'Create a Moodle account');
    await expect(page.getByRole('button', { name: 'Review access resolution' })).toHaveCount(0);
    expect(f.calls.some(c => c.path.includes('/resolution/'))).toBe(false);
    expect(f.errors).toEqual([]);
});
for (const mode of ['sso', 'password_email']) {
    test(`review and queue ${mode} with explicit confirmation, transient private state and accessible controls`, async ({ page }) => {
        const f = await fixture(page);
        expect(f.calls.some(c => c.path.includes('account-request'))).toBe(false);
        await recordAction(page, 'Create a Moodle account');
        await expect(page.getByLabel('Moodle username', { exact: true })).toHaveValue('alex_example');
        await expect(page.getByLabel('Account email address', { exact: true })).toHaveValue('fictional@example.invalid');
        await expect(page.locator('[data-account-request-status]')).toContainText('will not create an account or send an email');
        await page.getByLabel(mode === 'sso' ? 'Institutional SSO' : 'Moodle password-setup email', { exact: true }).check();
        await page.getByLabel('Reason for account creation', { exact: true }).fill('Institution-approved access.');
        await page.getByRole('button', { name: 'Review account request', exact: true }).click();
        const body = page.locator('#drawer-body');
        await expect(body.getByRole('heading', { name: 'Review account creation request' })).toBeFocused();
        const save = page.getByRole('button', { name: 'Save reviewed creation request', exact: true });
        await expect(save).toBeDisabled();
        expect(f.calls.some(c => c.path.endsWith('/confirm/'))).toBe(false);
        await page.setViewportSize({ width: 375, height: 812 });
        const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
        expect(scan.violations.map(v => ({ id: v.id, targets: v.nodes.map(n => n.target) }))).toEqual([]);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        await body.getByRole('checkbox').focus(); await page.keyboard.press('Space'); await page.keyboard.press('Tab');
        await expect(save).toBeFocused(); await page.keyboard.press('Enter');
        await expect(body.locator('[data-account-request-status]')).toContainText('queued');
        await expect(body.locator('[data-account-request-status]')).toBeFocused();
        await expect(body).not.toContainText('fictional-private-account-review');
        await expect(body.getByLabel('Account email address', { exact: true })).toHaveCount(0);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
        expect(f.calls.find(c => c.path.endsWith('/review/'))).toMatchObject({ data: { sign_in: mode }, csrf: 'fictional-test-token' });
        expect(f.calls.find(c => c.path.endsWith('/confirm/'))).toMatchObject({ data: { review_token: 'fictional-private-account-review' }, csrf: 'fictional-test-token' });
        await page.getByRole('button', { name: 'Refresh request status', exact: true }).click();
        await expect(page.locator('[data-account-request-status]')).toContainText('queued');
        expect(f.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(1);
        expect(f.errors).toEqual([]);
    });
}
test('cancel preserves the person workflow without enqueueing', async ({ page }) => {
    const f = await fixture(page);
    await recordAction(page, 'Create a Moodle account');
    await page.getByLabel('Institutional SSO', { exact: true }).check();
    await page.getByLabel('Reason for account creation', { exact: true }).fill('Fictional request.');
    await page.getByRole('button', { name: 'Review account request', exact: true }).click();
    await page.getByRole('button', { name: 'Cancel account review', exact: true }).click();
    await expect(page.getByLabel('Moodle username', { exact: true })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Save reviewed creation request' })).toHaveCount(0);
    expect(f.calls.some(c => c.path.endsWith('/confirm/'))).toBe(false);
    expect(f.errors).toEqual([]);
});
test('refresh recovers an interrupted confirmation without a duplicate request', async ({ page }) => {
    const f = await fixture(page, { interrupted: true });
    await recordAction(page, 'Create a Moodle account');
    await page.getByLabel('Moodle password-setup email', { exact: true }).check();
    await page.getByLabel('Reason for account creation', { exact: true }).fill('Fictional request.');
    await page.getByRole('button', { name: 'Review account request', exact: true }).click();
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Save reviewed creation request', exact: true }).click();
    await expect(page.locator('[data-account-request-status]')).toContainText('Refresh request status');
    await page.getByRole('button', { name: 'Refresh request status', exact: true }).click();
    await expect(page.locator('[data-account-request-status]')).toContainText('queued');
    expect(f.calls.filter(c => c.path.endsWith('/confirm/'))).toHaveLength(1);
    expect(f.errors).toEqual([]);
});
test('disabled intake does not expose draft fields or run a review', async ({ page }) => {
    const f = await fixture(page, { disabled: true });
    await recordAction(page, 'Create a Moodle account');
    await expect(page.locator('[data-account-request-status]')).toContainText('intake is disabled');
    await expect(page.getByLabel('Moodle username', { exact: true })).toHaveCount(0);
    expect(f.calls.some(c => c.path.endsWith('/review/'))).toBe(false);
    expect(f.errors).toEqual([]);
});
test('existing-link permission alone does not expose creation action', async ({ page }) => {
    const f = await fixture(page, { denied: true });
    await expect(page.getByRole('button', { name: 'Create a Moodle account', exact: true, includeHidden: true })).toHaveCount(0);
    expect(f.calls.some(c => c.path.includes('account-request'))).toBe(false);
    expect(f.errors).toEqual([]);
});

for (const state of ['queued', 'completed', 'review_required']) {
    test(`enabled processing shows ${state} and retained link or actionable issue`, async ({ page }) => {
        const issue = state === 'review_required' ? 'Account linked; setup email needs review. Use Moodle password recovery, keeping this account.' : '';
        const f = await fixture(page, { processing: true,
            saved: { id: '00000000000000000000000002', state, issue },
            link: state === 'queued' ? null : { moodle_user_id: '123' } });
        await recordAction(page, 'Create a Moodle account');
        await expect(page.locator('[data-account-request-status]')).toContainText(state);
        const body = page.locator('#drawer-body');
        if (state === 'queued') await expect(body).toContainText('background worker will verify and process');
        else await expect(body).toContainText('Moodle account linked (ID 123)');
        if (issue) await expect(body).toContainText(issue);
        await expect(body).not.toContainText('Automatic processing is disabled');
        await expect(page.getByLabel('Moodle username', { exact: true })).toHaveCount(0);
        expect(f.calls.some(c => c.path.includes('account-request') && c.method === 'POST')).toBe(false);
        expect(f.errors).toEqual([]);
    });
}
