const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { start, facts, post, register } = require('./student-workflows-helpers.cjs');
const { recordAction } = require('./support/workspace-actions.cjs');
const password = 'Fictional student browser password only.';
const staffPassword = 'Fictional browser registrar password only.';
const cookieName = 'USERSESSID';

async function login(page, email = 'student@example.invalid', secret = password) {
    await page.goto('/login/');
    await page.getByRole('textbox', { name: 'Email address', exact: true }).fill(email);
    await page.getByLabel('Password', { exact: true }).fill(secret);
    await page.getByRole('button', { name: 'Login', exact: true }).click();
}
async function setup(page) {
    await page.goto('/fixture/invitation/');
    await expect.poll(() => new URL(page.url()).pathname === '/portal/password-setup/'
        && new URL(page.url()).hash === '').toBe(true);
    const token = await page.locator('#account-setup-token').inputValue();
    expect(/^[a-f0-9]{64}$/.test(token)).toBe(true);
    await accessible(page);
    await page.getByLabel('New password', { exact: true }).fill(password);
    await page.getByLabel('Confirm password', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Set password', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Your password is ready', exact: true })).toBeVisible();
    return token;
}
function observe(page) {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.status() >= 500) errors.push(`${response.status()} ${new URL(response.url()).pathname}`);
    });
    return errors;
}
async function otherBrowser(browser, page) {
    const context = await browser.newContext({ baseURL: new URL(page.url()).origin,
        reducedMotion: 'reduce', viewport: { width: 1280, height: 900 } });
    await context.addCookies((await page.context().cookies()).filter(cookie => cookie.name === 'etsis_student_fixture'));
    return { context, page: await context.newPage() };
}
async function openAccount(page) {
    await page.locator('.workspace-nav-link[data-workspace="people"]').click();
    await page.locator('#directory-search').fill('Browser Student');
    await page.locator('#directory-search').press('Enter');
    await page.getByRole('button', { name: 'Fictional Browser Student', exact: true }).click();
    await recordAction(page, 'Manage sign-in account');
}
async function changeSignIn(page, enabled) {
    await page.getByRole('button', { name: enabled ? 'Enable sign-in' : 'Disable sign-in', exact: true }).click();
    await page.getByRole('textbox', { name: 'Reason for sign-in change', exact: true })
        .fill(enabled ? 'Fictional reviewed restoration of sign-in.' : 'Fictional reviewed suspension of sign-in.');
    const submitted = page.waitForRequest(request => request.url().endsWith('/account/sign-in/')
        && request.method() === 'POST');
    await page.getByRole('button', { name: enabled ? 'Confirm enable sign-in' : 'Confirm disable sign-in', exact: true }).click();
    await expect(page.getByRole('button', { name: enabled ? 'Disable sign-in' : 'Enable sign-in', exact: true })).toBeVisible();
    return JSON.parse(new URLSearchParams((await submitted).postData()).get('_workspace_json'));
}
async function cookieHeader(page) {
    return (await page.context().cookies()).map(cookie => `${cookie.name}=${cookie.value}`).join('; ');
}
async function accessible(page) {
    const scan = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
    expect(scan.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
}

test('private password setup leads through real email sign-in to the same student registration and account', async ({ page }) => {
    const errors = observe(page);
    const ids = await start(page, '?authentication=1');
    const before = await facts(page);
    const anonymous = await page.request.get('/portal/api/me/');
    expect(anonymous.status()).toBe(401);
    await page.goto('/portal/student/');
    await expect(page).toHaveURL(/\/login\/$/);
    await page.setViewportSize({ width: 320, height: 900 });
    await accessible(page);
    await setup(page);
    await accessible(page);
    expect((await page.context().cookies()).some(cookie => cookie.name === cookieName)).toBe(false);
    await login(page);
    await expect(page).toHaveURL(/\/portal\/student\/$/);
    const signed = await page.request.get('/portal/api/me/');
    expect(signed.status()).toBe(200);
    expect(signed.headers()['cache-control']).toContain('no-store');
    const me = await signed.json();
    expect(me.person.id).toBe(ids.person);
    expect(me.students.map(student => student.id)).toEqual([ids.student]);
    const cookies = await page.context().cookies();
    const authenticated = cookies.find(cookie => cookie.name === cookieName);
    expect(authenticated).toBeTruthy();
    expect(authenticated.httpOnly).toBe(true);
    expect(authenticated.secure).toBe(true);
    expect(authenticated.sameSite).toBe('Lax');
    await page.goto('/admin/');
    await expect(page).toHaveURL(/\/portal\/student\/$/);
    const staffDenied = await page.request.get('/sis/ui/metrics/');
    expect(staffDenied.status()).toBe(403);
    expect((await page.request.get('/sis/ui/operation-id/')).status()).toBe(403);
    await register(page);
    expect(await facts(page)).toMatchObject({ persons: before.persons, students: 1, credits: 1, balance_minor: 10000 });
    await page.goto('/portal/student/accounts/');
    await expect(page.locator('main')).toContainText('$100.00');
    await accessible(page);
    expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
    expect(errors).toEqual([]);
});

test('a lost setup completion can continue to sign-in with the password already saved', async ({ page }) => {
    const ids = await start(page, '?authentication=1');
    const before = await facts(page);
    await page.goto('/fixture/invitation/');
    await expect(page.locator('#account-setup-token')).toHaveValue(/^[a-f0-9]{64}$/);
    await page.getByLabel('New password', { exact: true }).fill(password);
    await page.getByLabel('Confirm password', { exact: true }).fill(password);
    let submissions = 0;
    page.on('request', request => {
        if (request.method() === 'POST' && new URL(request.url()).pathname === '/portal/password-setup/') submissions++;
    });
    await page.route('**/portal/password-setup/', async route => {
        if (route.request().method() !== 'POST') return route.continue();
        const response = await route.fetch();
        expect(response.status()).toBe(200);
        expect(await response.text()).toContain('Your password is ready');
        await route.abort('failed');
    }, { times: 1 });
    const lost = page.waitForEvent('requestfailed', request =>
        request.method() === 'POST' && new URL(request.url()).pathname === '/portal/password-setup/');
    await page.getByRole('button', { name: 'Set password', exact: true }).press('Enter');
    await lost;
    expect(submissions).toBe(1);
    const afterSetup = await facts(page);
    expect(afterSetup).toEqual({ ...before, events: before.events + 1, history_digest: afterSetup.history_digest });
    expect(afterSetup.history_digest).not.toEqual(before.history_digest);
    const resumed = await page.context().newPage();
    await resumed.goto('/portal/password-setup/');
    await expect(resumed.locator('#account-setup-token')).toHaveValue('');
    await expect(resumed.getByRole('button', { name: 'Set password', exact: true })).toBeDisabled();
    await resumed.setViewportSize({ width: 320, height: 900 });
    await accessible(resumed);
    await resumed.getByRole('link', { name: 'Continue to sign in', exact: true }).press('Enter');
    await expect(resumed).toHaveURL(/\/login\/$/);
    await resumed.getByRole('textbox', { name: 'Email address', exact: true }).fill('student@example.invalid');
    await resumed.getByLabel('Password', { exact: true }).fill(password);
    await resumed.getByRole('button', { name: 'Login', exact: true }).press('Enter');
    await expect(resumed).toHaveURL(/\/portal\/student\/$/);
    const me = await (await resumed.request.get('/portal/api/me/')).json();
    expect(me.person.id).toBe(ids.person);
    expect(me.students.map(student => student.id)).toEqual([ids.student]);
    expect(await facts(resumed)).toEqual(afterSetup);
    expect(submissions).toBe(1);
    expect(await resumed.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
});

test('a real registrar disables and restores sign-in without reviving an old student session or changing charges', async ({ page, browser }) => {
    const errors = observe(page);
    const ids = await start(page, '?authentication=1');
    await setup(page); await login(page); await register(page);
    const originalCookies = await cookieHeader(page);
    const before = await facts(page);
    const staff = await otherBrowser(browser, page);
    const staffErrors = observe(staff.page);
    try {
        await login(staff.page, 'registrar@example.invalid', staffPassword);
        await expect(staff.page).toHaveURL(/\/admin\/$/);
        await openAccount(staff.page);
        const accountBase = `/sis/ui/people/${ids.person}/account/`;
        const denied = await post(page, `${accountBase}sign-in/`, { sign_in_enabled: false, version: 0,
            operation_id: ids.student, reason: 'Fictional owner cannot change staff sign-in controls.' });
        expect(denied.status()).toBe(403);
        expect(await facts(page)).toEqual(before);
        const disabled = await changeSignIn(staff.page, false);
        const afterDisable = await facts(page);
        expect(afterDisable.events).toBeGreaterThan(before.events);
        expect(afterDisable).toMatchObject({ enrollment_id: before.enrollment_id, credit_id: before.credit_id,
            financial_digest: before.financial_digest, balance_minor: 10000, persons: before.persons, students: 1 });
        const blocked = await page.request.get('/portal/api/me/');
        expect(blocked.status()).toBe(401);
        expect(blocked.headers()['cache-control']).toContain('no-store');
        await page.goto('/portal/student/accounts/');
        await expect(page).toHaveURL(/\/login\/$/);
        await login(page);
        await expect(page.locator('#campus-sign-in-error')).toBeVisible();
        await changeSignIn(staff.page, true);
        const afterEnable = await facts(page);
        const replay = await page.request.get('/portal/api/me/', { headers: { Cookie: originalCookies } });
        expect(replay.status()).toBe(401);
        const oldDisable = await post(staff.page, `${accountBase}sign-in/`, disabled);
        expect(oldDisable.status()).toBe(200);
        expect(await facts(page)).toEqual(afterEnable);
        const current = await staff.page.request.get(accountBase);
        expect((await current.json()).sign_in_enabled).toBe(true);
        await login(page);
        await expect(page).toHaveURL(/\/portal\/student\/$/);
        expect((await cookieHeader(page)) !== originalCookies).toBe(true);
        await page.goto('/portal/student/accounts/');
        await expect(page.locator('main')).toContainText('$100.00');
        expect(await facts(page)).toEqual(afterEnable);
        expect(await page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
        expect(await staff.page.evaluate(() => localStorage.length + sessionStorage.length)).toBe(0);
        expect([...errors, ...staffErrors]).toEqual([]);
    } finally {
        await staff.context.close();
    }
});

test('logout revokes the current genuine browser envelope while a second sign-in remains valid', async ({ page, browser }) => {
    const errors = observe(page);
    await start(page, '?authentication=1');
    const setupToken = await setup(page);
    await login(page);
    await expect(page).toHaveURL(/\/portal\/student\/$/);
    const originalCookies = await cookieHeader(page);
    const second = await otherBrowser(browser, page);
    const secondErrors = observe(second.page);
    try {
        await login(second.page);
        await expect(second.page).toHaveURL(/\/portal\/student\/$/);
        const before = await facts(page);
        await page.goto('/logout/');
        await page.getByRole('region', { name: 'See you soon.', exact: true })
            .getByRole('button', { name: 'Sign out', exact: true }).click();
        await expect(page).toHaveURL(/\/login\/$/);
        const replay = await page.request.get('/portal/api/me/', { headers: { Cookie: originalCookies } });
        expect(replay.status()).toBe(401);
        const active = await second.page.request.get('/portal/api/me/');
        expect(active.status()).toBe(200);
        expect(await facts(page)).toEqual(before);
        // A consumed invitation cannot change the password or invalidate the other actual sign-in.
        await page.goto('/portal/password-setup/');
        const csrf = await page.locator('#account-setup-form input[type="hidden"]').first().inputValue();
        const reused = await page.request.post('/portal/password-setup/', { form: { token: setupToken,
            password, confirm_password: password }, headers: { 'X-CSRF-Token': csrf } });
        expect(reused.status()).toBe(200);
        expect(await reused.text()).toContain('This link is unavailable or the passwords do not match.');
        expect((await second.page.request.get('/portal/api/me/')).status()).toBe(200);
        expect(await facts(page)).toEqual(before);
        expect([...errors, ...secondErrors]).toEqual([]);
    } finally {
        await second.context.close();
    }
});

test('real login and setup reject missing CSRF while a corrected private setup form can complete', async ({ page }) => {
    const errors = observe(page);
    await start(page, '?authentication=1');
    const before = await facts(page);
    await page.goto('/login/');
    const refusedLogin = await page.request.post('/auth/', { form: {
        email: 'registrar@example.invalid', password: staffPassword,
    }, maxRedirects: 0 });
    expect(refusedLogin.status()).toBe(403);
    expect(refusedLogin.headers()['cache-control']).toContain('no-store');
    expect((await page.context().cookies()).some(cookie => cookie.name === cookieName)).toBe(false);
    await page.goto('/fixture/invitation/');
    await expect(page.getByRole('button', { name: 'Set password', exact: true })).toBeEnabled();
    const token = await page.locator('#account-setup-token').inputValue();
    const refusedSetup = await page.request.post('/portal/password-setup/', { form: {
        token, password, confirm_password: password,
    }, maxRedirects: 0 });
    expect(refusedSetup.status()).toBe(403);
    expect(refusedSetup.headers()['cache-control']).toContain('no-store');
    expect(await facts(page)).toEqual(before);
    await page.getByLabel('New password', { exact: true }).fill(password);
    await page.getByLabel('Confirm password', { exact: true }).fill('Fictional different confirmation password.');
    await page.getByRole('button', { name: 'Set password', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('This link is unavailable or the passwords do not match.');
    await expect.poll(() => new URL(page.url()).hash === '').toBe(true);
    expect((await page.locator('#account-setup-token').inputValue()) === token).toBe(true);
    await expect(page.getByLabel('New password', { exact: true })).toHaveValue('');
    await expect(page.getByLabel('Confirm password', { exact: true })).toHaveValue('');
    expect(await facts(page)).toEqual(before);
    await page.setViewportSize({ width: 320, height: 900 });
    await accessible(page);
    await page.getByLabel('New password', { exact: true }).fill(password);
    await page.getByLabel('Confirm password', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Set password', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Your password is ready', exact: true })).toBeVisible();
    await login(page, 'student@example.invalid', 'Fictional incorrect password only.');
    await expect(page.locator('#campus-sign-in-error')).toBeVisible();
    await expect(page.getByLabel('Password', { exact: true })).toHaveValue('');
    await accessible(page);
    await login(page);
    await expect(page).toHaveURL(/\/portal\/student\/$/);
    expect(errors).toEqual([]);
});
